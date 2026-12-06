<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Media;
use App\Models\Post;
use App\Support\HtmlSanitizer;
use App\Support\Text;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Impor artikel blog dari file Markdown (frontend lama berbasis .md) beserta gambarnya.
 *
 *  - discover(): cari file .md (di folder en/ atau zh/) dan gambar di sebuah folder
 *  - plan():     pratinjau, tidak menulis apa pun
 *  - run():      unggah gambar ke storage (S3) lalu simpan artikel + kategori ke database
 *
 * Dipakai oleh halaman "Impor Blog" (lewat yifang:import-run di latar belakang) dan perintah yifang:import-markdown.
 */
class BlogImporter
{
    public const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];

    private const SLUG = '/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/';

    private int $createdCategories = 0;

    public function __construct(
        private CategoryService $categories,
        private ImageProcessor $images,
        private MediaStorage $storage
    ) {}

    // ------------------------------------------------------------------ discover

    /**
     * @return array{items: array{en: array, zh: array}, images: array<string,string>, warnings: string[]}
     */
    public function discover(string $root): array
    {
        $items = ['en' => [], 'zh' => []];
        $images = [];
        $warnings = [];
        $root = rtrim(str_replace('\\', '/', $root), '/');

        if (! is_dir($root)) {
            return ['items' => $items, 'images' => $images, 'warnings' => ["Folder tidak ditemukan: {$root}"]];
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            $rel = ltrim(substr($path, strlen($root)), '/');
            $name = $file->getFilename();
            if (str_contains($rel, '__MACOSX/') || str_starts_with($name, '.')) {
                continue;
            }

            $ext = strtolower($file->getExtension());
            if ($ext === 'md') {
                $lang = $this->langFromPath($rel);
                if (! $lang) {
                    $warnings[] = __('Dilewati (tidak berada di folder en/ atau zh/): :path', ['path' => $rel]);

                    continue;
                }
                $slug = pathinfo($rel, PATHINFO_FILENAME);
                if (! preg_match(self::SLUG, $slug)) {
                    $warnings[] = __('Dilewati (nama file bukan slug valid): :path', ['path' => $rel]);

                    continue;
                }
                $parsed = $this->parse($this->readUtf8($path));
                if (isset($parsed['error'])) {
                    $warnings[] = __('Dilewati (:error): :path', ['error' => $parsed['error'], 'path' => $rel]);

                    continue;
                }
                $items[$lang][$slug] = $parsed;
            } elseif (in_array($ext, self::IMAGE_EXT, true)) {
                $images[$this->imageKey($name)] = $path;
            }
        }

        ksort($items['en']);
        ksort($items['zh']);

        return ['items' => $items, 'images' => $images, 'warnings' => $warnings];
    }

    /** Daftar gambar di sebuah folder (rekursif): nama-file-huruf-kecil => path. */
    public function indexImages(string $dir): array
    {
        $out = [];
        if (! is_dir($dir)) {
            return $out;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), self::IMAGE_EXT, true) && ! str_starts_with($file->getFilename(), '.')) {
                $out[$this->imageKey($file->getFilename())] = str_replace('\\', '/', $file->getPathname());
            }
        }

        return $out;
    }

    private function langFromPath(string $rel): ?string
    {
        foreach (array_reverse(explode('/', dirname($rel))) as $segment) {
            $s = strtolower($segment);
            if ($s === 'en' || $s === 'zh') {
                return $s;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ plan

    /**
     * Pratinjau: apa yang akan diimpor. Tidak menulis apa pun.
     *
     * @return array{rows: array, selected: array, refs: array, counts: array}
     */
    public function plan(array $disc, bool $overwrite): array
    {
        $existing = Post::withTrashed()->get(['lang', 'slug'])
            ->mapWithKeys(fn ($p) => ["{$p->lang}/{$p->slug}" => true])->all();

        $rows = [];
        $selected = ['en' => [], 'zh' => []];
        $existingCount = 0;

        foreach (['en', 'zh'] as $lang) {
            foreach ($disc['items'][$lang] as $slug => $it) {
                $exists = isset($existing["{$lang}/{$slug}"]);
                $existingCount += $exists ? 1 : 0;
                if (! $exists || $overwrite) {
                    $selected[$lang][$slug] = $it;
                }
                $rows[] = [
                    'lang' => $lang,
                    'slug' => $slug,
                    'title' => $it['title'],
                    'exists' => $exists,
                    'image' => $it['image'],
                    'image_found' => $it['image'] ? isset($disc['images'][$this->imageKey($it['image'])]) : null,
                    'has_pair' => isset($disc['items'][$lang === 'en' ? 'zh' : 'en'][$slug]),
                ];
            }
        }

        $hasArticles = (bool) ($disc['items']['en'] || $disc['items']['zh']);
        $refs = $hasArticles ? $this->collectImageRefs($selected) : $this->collectUploadedImages($disc['images']);
        $found = count(array_filter(array_keys($refs), fn ($p) => isset($disc['images'][$this->imageKey($p)])));

        return [
            'rows' => $rows,
            'selected' => $selected,
            'refs' => $refs,
            'counts' => [
                'mode' => $hasArticles ? 'articles' : 'images',
                'en' => count($disc['items']['en']),
                'zh' => count($disc['items']['zh']),
                'pairs' => count(array_intersect_key($disc['items']['en'], $disc['items']['zh'])),
                'existing' => $existingCount,
                'images_referenced' => count($refs),
                'images_found' => $found,
                'images_missing' => count($refs) - $found,
                'images_in_upload' => count($disc['images']),
            ],
        ];
    }

    // ------------------------------------------------------------------ run

    /**
     * @param  array{overwrite?:bool, upload_images?:bool, status?:string, map_file?:string}  $opts
     * @param  callable(string, array, ?array): void  $report  ($stage, $counters, [$level, $text]|null)
     * @return array<string,int>  counters akhir
     */
    public function run(array $disc, array $opts, callable $report): array
    {
        $overwrite = (bool) ($opts['overwrite'] ?? false);
        $uploadImages = (bool) ($opts['upload_images'] ?? true);
        $status = ($opts['status'] ?? 'published') === 'draft' ? 'draft' : 'published';

        $plan = $this->plan($disc, $overwrite);
        $selected = $plan['selected'];
        $total = count($selected['en']) + count($selected['zh']);

        $c = [
            'posts_total' => $total,
            'posts_done' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => count($plan['rows']) - $total,
            'categories' => 0,
            'images_total' => 0,
            'images_done' => 0,
            'images_failed' => 0,
        ];
        $this->createdCategories = 0;

        $cachedImages = $plan['refs'] ? $this->cachedImages($plan['refs']) : [];
        $imageTotal = $uploadImages ? count($plan['refs']) : count($cachedImages);
        $scope = $total > 0
            ? "{$total} artikel".($imageTotal ? " dan {$imageTotal} gambar" : '')
            : "{$imageTotal} gambar";
        $report('start', $c, ['info', $c['skipped']
            ? __('Memulai impor: :scope, :count artikel dilewati (sudah ada).', ['scope' => $scope, 'count' => $c['skipped']])
            : __('Memulai impor: :scope.', ['scope' => $scope])]);

        // 1) gambar -> storage (di luar transaksi database; hasil dicatat agar bisa dilanjutkan bila terputus)
        $imageMap = [];
        if ($uploadImages && $plan['refs']) {
            $imageMap = $this->uploadImages($plan['refs'], $disc['images'], $opts['map_file'] ?? null, $c, $report);
        } elseif ($cachedImages) {
            $imageMap = $cachedImages;
            $c['images_total'] = count($cachedImages);
            $c['images_done'] = count($cachedImages);
            $report('images', $c, ['info', __('Menggunakan :count gambar yang sudah ada di penyimpanan.', ['count' => count($cachedImages)])]);
        }
        if ($imageMap) {
            $this->registerImages($imageMap, $plan['refs']);
            if (! empty($opts['map_file'])) {
                File::ensureDirectoryExists(dirname($opts['map_file']));
                file_put_contents($opts['map_file'], json_encode($imageMap, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            }
        }

        // 2) artikel + kategori
        $converter = new GithubFlavoredMarkdownConverter(['html_input' => 'allow', 'allow_unsafe_links' => false]);

        DB::transaction(function () use ($selected, $disc, $converter, $imageMap, $status, &$c, $report) {
            $enCats = [];

            foreach (['en', 'zh'] as $lang) {
                foreach ($selected[$lang] as $slug => $it) {
                    $pairedEn = $lang === 'zh' ? ($disc['items']['en'][$slug] ?? null) : null;

                    // kategori: tag ke-N versi EN dan ZH digabung menjadi satu kategori dua bahasa
                    $cats = [];
                    foreach (array_values($it['tags']) as $i => $tag) {
                        $cat = $lang === 'en'
                            ? $this->categoryByName('name_en', $tag)
                            : $this->zhCategory($tag, $pairedEn ? ($enCats[$slug][$i] ?? null) : null);
                        if ($cat && ! in_array($cat->id, array_map(fn ($x) => $x->id, $cats), true)) {
                            $cats[] = $cat;
                        }
                        if ($lang === 'en') {
                            $enCats[$slug][$i] = $cat;
                        }
                    }

                    $html = HtmlSanitizer::clean((string) $converter->convert($it['body']));
                    $html = $this->rewriteBodyImages($html, $imageMap);
                    $html = $this->removeMissingBodyImages($html, $imageMap);
                    $coverUrl = $it['image'];
                    if ($coverUrl && str_starts_with($coverUrl, '/images/blogs/') && ! isset($imageMap[$coverUrl])) {
                        $coverUrl = null;
                    }

                    $attrs = [
                        'translation_key' => $lang === 'en' || $pairedEn ? $slug : 'zh-'.strtolower(substr(md5($slug), 0, 8)),
                        'title' => $it['title'],
                        'description' => $it['description'],
                        'body' => $html,
                        'format' => 'html',
                        'content_lang' => $lang,
                        'status' => $status,
                        'pub_date' => $it['pub_date'],
                        'author_name' => $it['author'],
                        'cover_url' => $coverUrl,
                        'cover_alt' => null,
                        'cover_srcset' => null,
                        'cover_og_url' => null,
                        'og_url' => null,
                    ];
                    if ($it['image'] && isset($imageMap[$it['image']])) {
                        $m = $imageMap[$it['image']];
                        $attrs['cover_url'] = $m['url'];
                        $attrs['cover_alt'] = $it['title'];
                        $attrs['cover_srcset'] = $m['srcset'] ?? null;
                        $attrs['cover_og_url'] = $m['og_url'] ?? null;
                        $attrs['og_url'] = $m['og_url'] ?: $m['url'];
                    }
                    if (! $attrs['og_url'] && $coverUrl) {
                        $attrs['og_url'] = $coverUrl;
                    }
                    if (! $attrs['og_url'] && $imageMap) {
                        $firstImage = reset($imageMap);
                        $attrs['og_url'] = $firstImage['og_url'] ?: ($firstImage['inline_url'] ?: $firstImage['url']);
                    }

                    $existing = Post::withTrashed()->where('lang', $lang)->where('slug', $slug)->first();
                    if ($existing) {
                        $existing->restore();
                        $existing->update($attrs);
                        $post = $existing;
                        $c['updated']++;
                        $verb = __('diperbarui');
                    } else {
                        $post = Post::create($attrs + ['lang' => $lang, 'slug' => $slug]);
                        $c['created']++;
                        $verb = __('dibuat');
                    }

                    $sync = [];
                    foreach ($cats as $i => $cat) {
                        $sync[$cat->id] = ['position' => $i];
                    }
                    $post->categories()->sync($sync);

                    $c['posts_done']++;
                    $c['categories'] = $this->createdCategories;
                    $warn = mb_strlen($it['description']) > 300 ? ' '.__('(deskripsi >300 karakter, perlu dipersingkat saat diedit)') : '';
                    $report('posts', $c, [$warn ? 'warn' : 'info', strtoupper($lang)."/{$slug}: {$verb}{$warn}"]);
                }
            }
        });

        $c['categories'] = $this->createdCategories;
        $imagesOk = $c['images_done'] - $c['images_failed'];
        $summary = $total > 0
            ? __(':created artikel baru, :updated diperbarui, :skipped dilewati, :categories kategori baru, :images gambar berhasil diproses', [
                'created' => $c['created'], 'updated' => $c['updated'], 'skipped' => $c['skipped'],
                'categories' => $c['categories'], 'images' => $imagesOk,
            ])
            : __(':images gambar berhasil diproses ke perpustakaan media', ['images' => $imagesOk]);
        $report('done', $c, ['success', __('Selesai: :summary.', ['summary' => $summary])]);

        return $c;
    }

    // ------------------------------------------------------------------ gambar

    public function imageKey(string $path): string
    {
        $base = html_entity_decode(basename(str_replace('\\', '/', $path)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $name = strtolower(rawurldecode($base));
        $name = preg_replace_callback(
            '/#u([0-9a-f]{4})/i',
            fn (array $m) => mb_chr((int) hexdec($m[1]), 'UTF-8'),
            $name
        ) ?? $name;

        return class_exists(\Normalizer::class) ? (\Normalizer::normalize($name, \Normalizer::FORM_C) ?: $name) : $name;
    }

    /**
     * Semua gambar /images/blogs/... yang dirujuk artikel terpilih.
     *
     * @return array<string, array{kind:string, base:string, alt:string, base_name?:string}>
     */
    private function collectImageRefs(array $selected): array
    {
        $refs = [];
        foreach (['en', 'zh'] as $lang) {
            foreach ($selected[$lang] as $slug => $it) {
                if ($it['image'] && str_starts_with($it['image'], '/images/blogs/')) {
                    // sampul: bila gambar yang sama dipakai juga di isi, tetap diproses sebagai "cover" (ada varian OG)
                    $refs[$this->canonicalImageRef($it['image'])] = ['kind' => 'cover', 'base' => $slug, 'alt' => $it['title']];
                }
            }
        }
        foreach (['en', 'zh'] as $lang) {
            foreach ($selected[$lang] as $slug => $it) {
                if (preg_match_all('~(?:!\[([^\]]*)\]\(|src=["\'])(/images/blogs/[^)"\'\s]+)~', $it['body'], $mm, PREG_SET_ORDER)) {
                    foreach ($mm as $m) {
                        $ref = $this->canonicalImageRef($m[2]);
                        $refs[$ref] ??= ['kind' => 'inline', 'base' => $slug, 'alt' => trim($m[1]) !== '' ? trim($m[1]) : $it['title']];
                    }
                }
            }
        }

        return $refs;
    }

    /**
     * Mode gambar saja: semua gambar valid diunggah ke perpustakaan media.
     *
     * @param  array<string,string>  $images  nama-file-huruf-kecil => path lokal
     * @return array<string, array{kind:string, base:string, alt:string, base_name:string}>
     */
    private function collectUploadedImages(array $images): array
    {
        $refs = [];
        foreach ($images as $file) {
            $stem = pathinfo(basename($file), PATHINFO_FILENAME);
            $alt = Text::cleanName(str_replace(['-', '_'], ' ', $stem)) ?: $stem;
            $refs['/images/blogs/'.basename(str_replace('\\', '/', $file))] = [
                'kind' => 'inline',
                'base' => $stem,
                'alt' => $alt,
                'base_name' => Text::slugify($stem, 70) ?: 'gambar',
            ];
        }

        return $refs;
    }

    /**
     * Unggah ke storage lewat pipeline yang sama dengan panel (WebP + varian + OG).
     *
     * @param  array<string,string>  $index  nama-file-huruf-kecil => path lokal
     * @param  array<string, array{kind:string, base:string, alt:string, base_name?:string}>  $refs
     * @return array<string, array<string, mixed>>  path lama => info gambar baru
     */
    private function uploadImages(array $refs, array $index, ?string $mapFile, array &$c, callable $report): array
    {
        $map = $this->cachedImages($refs);
        if ($mapFile && is_file($mapFile)) {
            $saved = json_decode((string) file_get_contents($mapFile), true) ?: [];
            $normalized = [];
            foreach ($saved as $path => $image) {
                $normalized[$this->canonicalImageRef($path)] = $image;
            }
            $map = array_merge($map, $normalized);
        }
        if ($mapFile) {
            File::ensureDirectoryExists(dirname($mapFile));
        }

        $c['images_total'] = count($refs);
        $target = config('yifang.media.disk') === 's3' ? 'AWS S3' : 'penyimpanan lokal (public/uploads)';
        $report('images', $c, ['info', __('Mengunggah :count gambar ke :target …', ['count' => $c['images_total'], 'target' => $target])]);

        foreach ($refs as $path => $ref) {
            $c['images_done']++;

            if (isset($map[$path])) {
                $report('images', $c, null);

                continue; // sudah pernah diunggah pada impor sebelumnya
            }

            $file = $index[$this->imageKey($path)] ?? null;
            if (! $file || ! is_file($file)) {
                $c['images_failed']++;
                $report('images', $c, ['warn', __('Gambar tidak ada di berkas yang diunggah: :path', ['path' => $path])]);

                continue;
            }

            try {
                $baseName = $ref['base_name'] ?? Text::imageBaseName(
                    $ref['base'],
                    $ref['kind'],
                    $ref['kind'] === 'inline' ? $ref['alt'] : ''
                );
                $r = $this->images->process(
                    (string) file_get_contents($file),
                    $baseName,
                    $ref['kind'],
                    $ref['alt'],
                    null
                );
            } catch (\Throwable $e) {
                $c['images_failed']++;
                $message = $e instanceof \Illuminate\Validation\ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
                $report('images', $c, ['error', __('Gagal mengunggah :path: :message', ['path' => $path, 'message' => $message])]);

                continue;
            }

            $map[$path] = [
                'url' => $r['url'],
                'srcset' => $r['srcset'] ?? null,
                'og_url' => $r['og_url'] ?? null,
                'inline_url' => $r['inline_url'],
                'inline_srcset' => $r['inline_srcset'] ?? null,
                'inline_width' => $r['inline_width'] ?? null,
                'inline_height' => $r['inline_height'] ?? null,
            ];
            if ($mapFile) {
                file_put_contents($mapFile, json_encode($map, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            }
            $report('images', $c, ['info', __('Gambar: :name', ['name' => basename($path)])]);
        }

        $this->saveImageCatalog(array_merge($this->loadImageCatalog(), $map));

        return $map;
    }

    private function canonicalImageRef(string $path): string
    {
        if (str_starts_with($path, '/images/blogs/')) {
            return $path;
        }

        return '/images/blogs/'.basename(str_replace('\\', '/', $path));
    }

    /** @return array<string,array<string,mixed>> */
    private function cachedImages(array $refs): array
    {
        return array_intersect_key($this->loadImageCatalog(), $refs);
    }

    /** @return array<string,array<string,mixed>> */
    private function loadImageCatalog(): array
    {
        $file = storage_path('app/private/image-catalog.json');
        $catalog = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];

        if (! $catalog) {
            foreach (File::glob(storage_path('app/private/imports/*/images-map.json')) ?: [] as $mapFile) {
                $saved = json_decode((string) file_get_contents($mapFile), true) ?: [];
                foreach ($saved as $path => $image) {
                    $catalog[$this->canonicalImageRef($path)] = $image;
                }
            }
            if ($catalog) {
                $this->saveImageCatalog($catalog);
            }
        }

        return $catalog;
    }

    private function saveImageCatalog(array $catalog): void
    {
        $file = storage_path('app/private/image-catalog.json');
        File::ensureDirectoryExists(dirname($file));
        file_put_contents($file, json_encode($catalog, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    private function registerImages(array $images, array $refs): void
    {
        foreach ($images as $ref => $image) {
            $key = $this->storage->keyFromUrl($image['url'] ?? null);
            if (! $key && is_string($image['url'] ?? null)) {
                $key = ltrim((string) parse_url($image['url'], PHP_URL_PATH), '/');
            }
            if (! $key) {
                continue;
            }

            $media = Media::withTrashed()->updateOrCreate(
                ['storage_key' => $key],
                [
                    'url' => $image['url'],
                    'kind' => ($refs[$ref]['kind'] ?? null) === 'cover' ? 'cover' : 'inline',
                    'alt' => $refs[$ref]['alt'] ?? basename($ref),
                    'width' => $image['inline_width'] ?? null,
                    'height' => $image['inline_height'] ?? null,
                    'srcset' => $image['inline_srcset'] ?? $image['srcset'] ?? null,
                    'og_url' => $image['og_url'] ?? null,
                    'variants' => [],
                ]
            );
            if ($media->trashed()) {
                $media->restore();
            }
        }
    }

    /** Ganti src gambar lokal di isi artikel dengan URL storage (+ srcset/ukuran bila ada). */
    private function rewriteBodyImages(string $html, array $map): string
    {
        if (! $map) {
            return $html;
        }

        return preg_replace_callback('~<img\b[^>]*>~i', function ($m) use ($map) {
            $tag = $m[0];
            if (! preg_match('~\ssrc="([^"]+)"~', $tag, $src) || ! isset($map[html_entity_decode($src[1])])) {
                return $tag;
            }
            $e = $map[html_entity_decode($src[1])];
            $tag = str_replace($src[0], ' src="'.htmlspecialchars($e['inline_url'], ENT_QUOTES).'"', $tag);
            $extra = '';
            if (! empty($e['inline_srcset'])) {
                $extra .= ' srcset="'.htmlspecialchars($e['inline_srcset'], ENT_QUOTES).'" sizes="(max-width: 768px) 100vw, 800px"';
            }
            if (! str_contains($tag, ' width=') && ! empty($e['inline_width'])) {
                $extra .= ' width="'.(int) $e['inline_width'].'" height="'.(int) $e['inline_height'].'"';
            }

            return rtrim(substr($tag, 0, -1), '/ ').$extra.'>';
        }, $html) ?? $html;
    }

    /** Referensi gambar lokal yang tetap tidak ditemukan dihapus agar tidak menjadi broken link. */
    private function removeMissingBodyImages(string $html, array $map): string
    {
        return preg_replace_callback('~<img\b[^>]*>~i', function ($m) use ($map) {
            $tag = $m[0];
            if (! preg_match('~\ssrc="([^"]+)"~', $tag, $src)) {
                return $tag;
            }

            $url = html_entity_decode($src[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return str_starts_with($url, '/images/blogs/') && ! isset($map[$url]) ? '' : $tag;
        }, $html) ?? $html;
    }

    // ------------------------------------------------------------------ parsing & kategori

    /**
     * Baca satu file .md: frontmatter (title, description, pubDate, image, author, tags) + isi.
     * Pembaca frontmatter dibuat sendiri (tanpa paket YAML) agar tidak bergantung pada dependensi tambahan.
     *
     * @return array{title:string, description:string, pub_date:string, image:?string, author:string, tags:string[], body:string}|array{error:string}
     */
    private function parse(string $raw): array
    {
        $raw = (string) preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (! preg_match('/\A---[ \t]*(?:\r\n|\n|\r)(.*?)(?:\r\n|\n|\r)---[ \t]*(?:\r\n|\n|\r|\z)(.*)\z/su', $raw, $m)) {
            return ['error' => __('tidak ada blok frontmatter (--- ... ---) di awal file')];
        }

        $fm = $this->parseFrontmatter($m[1]);

        $title = trim((string) ($fm['title'] ?? ''));
        $pub = trim((string) ($fm['pubDate'] ?? ''));
        if ($title === '') {
            return ['error' => __('frontmatter tidak punya "title"')];
        }
        if ($pub === '') {
            return ['error' => __('frontmatter tidak punya "pubDate"')];
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})/u', $pub, $d)) {
            $date = $d[1];
        } elseif (($ts = strtotime($pub)) !== false) {
            $date = date('Y-m-d', $ts);
        } else {
            return ['error' => __('pubDate tidak dikenali: :date', ['date' => $pub])];
        }

        $tags = $fm['tags'] ?? [];
        $tags = is_array($tags) ? $tags : [$tags];

        return [
            'title' => $title,
            'description' => trim((string) ($fm['description'] ?? '')),
            'pub_date' => $date,
            'image' => ! empty($fm['image']) ? (string) $fm['image'] : null,
            'author' => trim((string) ($fm['author'] ?? '')) ?: 'Yifang Admin',
            'tags' => array_values(array_filter(array_map(fn ($t) => Text::cleanName($t), $tags))),
            'body' => ltrim($m[2], "\r\n"),
        ];
    }

    /** Frontmatter sederhana: "kunci: nilai", nilai berkutip, daftar [a, "b"], atau daftar blok "- item". */
    private function parseFrontmatter(string $block): array
    {
        $out = [];
        $listKey = null;

        // 1) gabungkan baris lanjutan (nilai panjang yang dilipat ke beberapa baris, seperti YAML)
        $logical = [];
        foreach (preg_split('/\r\n|\n|\r/u', $block) ?: [] as $line) {
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            if ($logical && preg_match('/^[ \t]/u', $line)) {
                $prev = $logical[count($logical) - 1];
                $isItem = (bool) preg_match('/^[ \t]*-([ \t]|$)/u', $line);
                $listContext = preg_match('/^[A-Za-z0-9_-]+:[ \t]*$/u', $prev) || preg_match('/^[ \t]*-([ \t]|$)/u', $prev);
                if ($isItem && $listContext) {
                    $logical[] = $line; // item daftar blok baru

                    continue;
                }
                $logical[count($logical) - 1] = rtrim($prev).' '.trim($line);

                continue;
            }
            $logical[] = $line;
        }

        // 2) baca baris logis
        foreach ($logical as $line) {
            if ($listKey !== null && preg_match('/^[ \t]*-(?:[ \t]+(.*))?$/u', $line, $m)) {
                $out[$listKey][] = $this->scalar($m[1] ?? '');

                continue;
            }
            if (! preg_match('/^([A-Za-z0-9_-]+):[ \t]*(.*)$/u', $line, $m)) {
                continue;
            }

            $key = $m[1];
            $value = trim($m[2]);
            $listKey = null;

            if ($value === '') {
                $out[$key] = [];
                $listKey = $key; // mungkin daftar blok di baris berikutnya
            } elseif ($value[0] === '[' && str_ends_with($value, ']')) {
                $out[$key] = $this->flowList(substr($value, 1, -1));
            } else {
                $out[$key] = $this->scalar($value);
            }
        }

        // kunci kosong yang ternyata bukan daftar menjadi string kosong
        foreach ($out as $k => $v) {
            if ($v === [] && in_array($k, ['title', 'description', 'pubDate', 'image', 'author'], true)) {
                $out[$k] = '';
            }
        }

        return $out;
    }

    private function scalar(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if ($raw[0] === '"' && preg_match('/^"((?:[^"\\\\]|\\\\.)*)"/su', $raw, $m)) {
            return $this->unescape($m[1]);
        }
        if ($raw[0] === "'" && preg_match("/^'((?:[^']|'')*)'/u", $raw, $m)) {
            return str_replace("''", "'", $m[1]);
        }

        return trim(preg_replace('/[ \t]+#.*$/u', '', $raw) ?? $raw); // tanpa kutip: buang komentar akhir baris
    }

    private function unescape(string $s): string
    {
        return preg_replace_callback('/\\\\(u[0-9a-fA-F]{4}|.)/su', function ($m) {
            $c = $m[1];
            if ($c[0] === 'u' && strlen($c) === 5) {
                return mb_chr((int) hexdec(substr($c, 1)), 'UTF-8');
            }

            return match ($c) {
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                default => $c, // \" \\ \/ dan lainnya
            };
        }, $s) ?? $s;
    }

    /** @return string[] */
    private function flowList(string $inner): array
    {
        $items = [];
        $buf = '';
        $quote = null;
        $chars = preg_split('//u', $inner, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($chars);

        for ($i = 0; $i < $count; $i++) {
            $ch = $chars[$i];
            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === '\\' && $quote === '"' && $i + 1 < $count) {
                    $buf .= $chars[++$i];
                } elseif ($ch === $quote) {
                    $quote = null;
                }

                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $buf .= $ch;
            } elseif ($ch === ',') {
                $items[] = $buf;
                $buf = '';
            } else {
                $buf .= $ch;
            }
        }
        $items[] = $buf;

        return array_values(array_filter(array_map(fn ($x) => $this->scalar($x), $items), fn ($x) => $x !== ''));
    }

    /** Baca file sebagai UTF-8; file berenkode Windows-1252 dikonversi agar tidak merusak JSON/database. */
    private function readUtf8(string $path): string
    {
        $raw = (string) file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw; // buang BOM

        return mb_check_encoding($raw, 'UTF-8') ? $raw : mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }

    private function categoryByName(string $col, string $name): ?Category
    {
        if ($name === '') {
            return null;
        }
        $cat = Category::where($col, $name)->first();
        if (! $cat) {
            $cat = Category::create(['slug' => $this->categories->uniqueSlug($name), $col => $name]);
            $this->createdCategories++;
        }

        return $cat;
    }

    /** Kategori versi Simplified Chinese: pakai pasangan EN bila ada; selain itu cari/buat berdasarkan nama ZH. */
    private function zhCategory(string $name, ?Category $enCat): ?Category
    {
        if ($name === '') {
            return null;
        }
        if ($enCat) {
            if ($enCat->name_zh !== $name) {
                $enCat->update(['name_zh' => $name]);
            }

            return $enCat;
        }

        $byName = Category::where('name_zh', $name)->first();
        if ($byName) {
            return $byName;
        }

        return $this->categoryByName('name_zh', $name);
    }
}
