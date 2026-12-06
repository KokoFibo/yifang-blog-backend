<?php

namespace App\Http\Requests;

use App\Rules\AllowedImageUrl;
use App\Support\HtmlSanitizer;
use App\Support\Text;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi form artikel (buat & ubah). Hasil validated() sudah bersih dan siap disimpan. */
class PostRequest extends FormRequest
{
    private const SLUG_EN = '/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/';

    private const SLUG_ZH = '/^[\p{Han}A-Za-z0-9]+(?:-[\p{Han}A-Za-z0-9]+)*$/u';

    public function authorize(): bool
    {
        return true; // izin dicek di controller / middleware
    }

    /** Bahasa artikel: pada pengubahan, bahasa tidak bisa diganti. */
    public function lang(): string
    {
        $existing = $this->route('post');

        return $existing ? $existing->lang : (string) $this->input('lang');
    }

    protected function prepareForValidation(): void
    {
        $tags = collect((array) $this->input('tags', []))
            ->map(fn ($t) => Text::cleanName($t))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $this->merge([
            'lang' => $this->lang(),
            'slug' => trim((string) $this->input('slug', '')),
            'title' => trim((string) $this->input('title', '')),
            'description' => trim((string) $this->input('description', '')),
            'author_name' => trim((string) $this->input('author_name', '')) ?: 'Yifang Admin',
            'translation_key' => $this->filled('translation_key') ? trim((string) $this->input('translation_key')) : null,
            'format' => $this->input('format') === 'md' ? 'md' : 'html',
            'status' => $this->input('status') === 'published' ? 'published' : 'draft',
            'tags' => $tags,
        ]);
    }

    public function rules(): array
    {
        $published = $this->input('status') === 'published';
        $zh = $this->input('lang') === 'zh';

        return [
            'lang' => ['required', Rule::in(['en', 'zh'])],
            'slug' => [
                'required', 'string',
                function (string $attr, mixed $value, \Closure $fail) use ($zh) {
                    $len = mb_strlen((string) $value);
                    $ok = $zh
                        ? $len <= 60 && preg_match(self::SLUG_ZH, $value)
                        : $len <= 160 && preg_match(self::SLUG_EN, $value);
                    if (! $ok) {
                        $fail($zh
                            ? __('Slug hanya boleh karakter Chinese, huruf, angka, dan tanda hubung (maks 60 karakter)')
                            : __('Slug hanya boleh huruf, angka, dan tanda hubung'));
                    }
                },
            ],
            'translation_key' => ['nullable', 'string', 'max:160', 'regex:'.self::SLUG_EN],
            'title' => ['required', 'string', $published ? 'min:5' : 'min:1', 'max:200'],
            'description' => $published
                ? ['required', 'string', 'min:20', 'max:300']
                : ['nullable', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:600000'],
            'format' => ['required', Rule::in(['md', 'html'])],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'pub_date' => ['required', 'date_format:Y-m-d'],
            'author_name' => ['required', 'string', 'max:100'],
            'tags' => ['array', 'max:8', $published ? 'min:1' : 'min:0'],
            'tags.*' => ['string', 'max:40'],
            'cover_url' => ['nullable', 'string', new AllowedImageUrl(__('Gambar sampul'))],
            'cover_alt' => ['nullable', 'string', 'max:250'],
            'cover_srcset' => ['nullable', 'string', 'max:1500', function (string $attr, mixed $value, \Closure $fail) {
                if ($value === null || $value === '') {
                    return;
                }
                $parts = preg_split('/,\s*/', (string) $value) ?: [];
                $storage = app(\App\Services\MediaStorage::class);
                $ok = count($parts) <= 6;
                foreach ($parts as $p) {
                    if (! preg_match('/^(\S+) \d{2,4}w$/', $p, $m) || ! $storage->isAllowedImageUrl($m[1])) {
                        $ok = false;
                    }
                }
                if (! $ok) {
                    $fail(__('srcset sampul tidak valid'));
                }
            }],
            'cover_og_url' => ['nullable', 'string', new AllowedImageUrl(__('Gambar OG sampul'))],
            'og_url' => ['nullable', 'string', new AllowedImageUrl(__('Gambar OG'))],
        ];
    }

    public function messages(): array
    {
        return [
            'title.min' => __('Judul minimal :min karakter untuk diterbitkan', ['min' => 5]),
            'title.max' => __('Judul maksimal :max karakter', ['max' => 200]),
            'description.required' => __('Deskripsi wajib diisi (minimal 20 karakter) untuk diterbitkan'),
            'description.min' => __('Deskripsi minimal :min karakter untuk diterbitkan', ['min' => 20]),
            'tags.min' => __('Pilih minimal 1 kategori untuk diterbitkan'),
            'tags.max' => __('Maksimal 8 kategori'),
            'pub_date.date_format' => __('Tanggal terbit tidak valid'),
            'translation_key.regex' => __('Kunci terjemahan tidak valid (harus slug Latin)'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->has('body')) {
                return;
            }
            if ($this->input('status') === 'published') {
                $text = trim(strip_tags((string) $this->input('body', '')));
                if (mb_strlen($text) < 50) {
                    $v->errors()->add('body', __('Isi artikel terlalu pendek untuk diterbitkan'));
                }
            }
        });
    }

    /** Data bersih: isi HTML disaring, kolom opsional kosong menjadi null. */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();

        $body = (string) ($data['body'] ?? '');
        $data['body'] = str_replace("\r\n", "\n", $data['format'] === 'html' ? HtmlSanitizer::clean($body) : $body);
        $data['description'] = $data['description'] ?? '';
        foreach (['cover_url', 'cover_alt', 'cover_srcset', 'cover_og_url', 'og_url', 'translation_key'] as $f) {
            $data[$f] = ($data[$f] ?? '') === '' ? null : $data[$f];
        }
        $data['tags'] = array_values($data['tags'] ?? []);

        return $key ? data_get($data, $key, $default) : $data;
    }
}
