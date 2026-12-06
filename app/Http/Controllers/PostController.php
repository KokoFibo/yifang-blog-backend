<?php

namespace App\Http\Controllers;

use App\Http\Requests\PostRequest;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Services\AiService;
use App\Services\AuditLogger;
use App\Services\BuildService;
use App\Services\MediaStorage;
use App\Services\PostService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
    public function __construct(
        private PostService $posts,
        private AuditLogger $audit,
        private MediaStorage $media
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [5, 10], true) ? $perPage : 10;
        $sort = in_array($request->query('sort'), ['title', 'pub_date', 'updated_at', 'status', 'lang'], true)
            ? $request->query('sort') : 'pub_date';
        $order = $request->query('order') === 'asc' ? 'asc' : 'desc';

        $query = Post::query()
            ->select(['id', 'lang', 'slug', 'translation_key', 'title', 'status', 'pub_date', 'cover_url', 'created_by', 'updated_by', 'updated_at'])
            ->with(['categories', 'creator:id,name', 'updater:id,name']);

        if (in_array($request->query('lang'), ['en', 'zh'], true)) {
            $query->where('lang', $request->query('lang'));
        }
        if (in_array($request->query('status'), ['draft', 'published'], true)) {
            $query->where('status', $request->query('status'));
        }
        $category = filter_var($request->query('category'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($category !== false) {
            $query->whereHas('categories', fn ($relation) => $relation->where('categories.id', $category));
        }
        $pubDate = trim((string) $request->query('pub_date', ''));
        $date = $pubDate !== '' ? \DateTimeImmutable::createFromFormat('!Y-m-d', $pubDate) : false;
        if ($date && $date->format('Y-m-d') === $pubDate) {
            $query->whereDate('pub_date', $pubDate);
        } else {
            $pubDate = '';
        }
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('slug', 'like', $like));
        }
        if (! $user->hasPermission('posts.view_all')) {
            $query->where('created_by', $user->id);
        }

        $page = $query->orderBy($sort, $order)->orderByDesc('id')->paginate($perPage)->withQueryString();

        // Ada pasangan terjemahan? Satu query untuk seluruh halaman.
        $keys = $page->getCollection()->pluck('translation_key')->unique()->all();
        $pairs = Post::whereIn('translation_key', $keys)->get(['translation_key', 'lang'])->groupBy('translation_key');

        $items = $page->getCollection()->map(function (Post $p) use ($user, $pairs) {
            $hasPair = $pairs->get($p->translation_key, collect())->contains(fn ($x) => $x->lang !== $p->lang);

            return [
                'id' => $p->id,
                'lang' => $p->lang,
                'slug' => $p->slug,
                'translation_key' => $p->translation_key,
                'title' => $p->title,
                'status' => $p->status,
                'pub_date' => $p->pub_date?->format('Y-m-d'),
                'cover_url' => $this->media->signedUrl($p->cover_url),
                'category' => $p->categories->first()?->nameFor($p->lang),
                'creator' => $p->creator?->name,
                'updater' => $p->updater?->name,
                'updated_at' => $p->updated_at?->toIso8601String(),
                'has_pair' => $hasPair,
                'can_edit' => $this->canEdit($user, $p),
                'can_delete' => $user->hasPermission('posts.delete') && $this->canEdit($user, $p),
            ];
        })->all();

        return Inertia::render('Posts/Index', [
            'posts' => ['data' => $items, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()],
            'categories' => Category::query()
                ->orderBy('name_en')
                ->get(['id', 'name_en', 'name_zh']),
            'filters' => [
                'q' => (string) $request->query('q', ''),
                'lang' => (string) $request->query('lang', ''),
                'status' => (string) $request->query('status', ''),
                'category' => $category !== false ? (string) $category : '',
                'pub_date' => $pubDate,
                'sort' => $sort,
                'order' => $order,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $lang = $request->query('lang') === 'zh' ? 'zh' : 'en';
        $key = (string) $request->query('key', '');
        $key = preg_match('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/', $key) ? $key : '';

        $sibling = null;
        if ($key !== '') {
            $other = Post::where('translation_key', $key)->where('lang', '<>', $lang)->first();
            $sibling = $other ? $this->siblingDto($other) : null;
        }

        return $this->editor($request, null, [
            'lang' => $lang,
            'slug' => $lang === 'en' ? $key : '',
            'translation_key' => $lang === 'zh' ? $key : '',
            'author_name' => $user->name,
            'pub_date' => PostService::today(),
        ], $sibling);
    }

    public function store(PostRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $this->assertPublishAllowed($user, $data['status'], null);

        $post = $this->posts->create($data, $user);
        $this->audit->log($user, $post->status === 'published' ? 'post.publish' : 'post.create', 'post', $post->id, $post->title);

        return redirect()->route('posts.edit', $post)->with('toast', Toast::success(
            $post->status === 'published' ? 'Artikel diterbitkan.' : 'Draf artikel disimpan.'
        ));
    }

    public function edit(Request $request, Post $post): Response
    {
        $this->authorizeEdit($request->user(), $post);
        $post->load('categories');
        $sibling = $post->sibling();

        return $this->editor($request, $post, [], $sibling ? $this->siblingDto($sibling) : null);
    }

    public function update(PostRequest $request, Post $post): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeEdit($user, $post);

        $data = $request->validated();
        $this->assertPublishAllowed($user, $data['status'], $post);
        $wasPublished = $post->status === 'published';

        $this->posts->update($post, $data, $user);

        $action = match (true) {
            ! $wasPublished && $data['status'] === 'published' => 'post.publish',
            $wasPublished && $data['status'] === 'draft' => 'post.unpublish',
            default => 'post.update',
        };
        $this->audit->log($user, $action, 'post', $post->id, $post->title);

        return redirect()->route('posts.edit', $post)->with('toast', Toast::success(match ($action) {
            'post.publish' => 'Artikel diterbitkan.',
            'post.unpublish' => 'Artikel dikembalikan ke draf.',
            default => 'Perubahan disimpan.',
        }));
    }

    public function destroy(Request $request, Post $post): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeEdit($user, $post);

        $title = $post->title;
        $this->posts->delete($post, $user);
        $this->audit->log($user, 'post.delete', 'post', $post->id, $title);

        return redirect()->route('posts.index')->with('toast', Toast::success('Artikel dihapus.'));
    }

    // ----------------------------------------------------------------- helper

    private function editor(Request $request, ?Post $post, array $defaults, ?array $sibling): Response
    {
        $user = $request->user();
        $ai = app(AiService::class);

        return Inertia::render('Posts/Editor', [
            'post' => $post ? $this->postDto($post) : null,
            'defaults' => $defaults,
            'sibling' => $sibling,
            'translated' => $request->boolean('translated'),
            'categories' => Category::orderBy('name_en')->get(['id', 'slug', 'name_en', 'name_zh'])->all(),
            'abilities' => [
                'publish' => $user->hasPermission('posts.publish'),
                'upload' => $user->hasAnyPermission(['media.upload', 'media.manage']),
                'ai' => $user->hasPermission('ai.use') && $ai->configured(),
                'ai_configured' => $ai->configured(),
                'rebuild' => $user->hasPermission('site.rebuild') && app(BuildService::class)->enabled(),
                'delete' => $user->hasPermission('posts.delete'),
            ],
        ]);
    }

    private function postDto(Post $p): array
    {
        return [
            'id' => $p->id,
            'lang' => $p->lang,
            'slug' => $p->slug,
            'translation_key' => $p->translation_key,
            'title' => $p->title,
            'description' => $p->description,
            'body' => $p->body,
            'format' => $p->format,
            'status' => $p->status,
            'pub_date' => $p->pub_date?->format('Y-m-d'),
            'updated_date' => $p->updated_date?->format('Y-m-d'),
            'author_name' => $p->author_name,
            'cover_url' => $p->cover_url,
            'cover_preview_url' => $this->media->signedUrl($p->cover_url),
            'cover_preview_srcset' => $this->media->signedSrcset($p->cover_srcset),
            'cover_alt' => $p->cover_alt,
            'cover_srcset' => $p->cover_srcset,
            'cover_og_url' => $p->cover_og_url,
            'cover_og_preview_url' => $this->media->signedUrl($p->cover_og_url),
            'og_url' => $p->og_url,
            'og_preview_url' => $this->media->signedUrl($p->og_url),
            'tags' => $p->tagNames(),
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
    }

    private function siblingDto(Post $p): array
    {
        return [
            'id' => $p->id,
            'lang' => $p->lang,
            'slug' => $p->slug,
            'title' => $p->title,
            'status' => $p->status,
            'translation_key' => $p->translation_key,
        ];
    }

    private function canEdit(User $user, Post $post): bool
    {
        return $user->hasPermission('posts.edit_all')
            || ($user->hasPermission('posts.edit_own') && $post->created_by === $user->id);
    }

    private function authorizeEdit(User $user, Post $post): void
    {
        abort_unless($this->canEdit($user, $post), 403, __('Anda tidak boleh mengedit artikel ini.'));
    }

    /** Tanpa izin "posts.publish": tidak boleh menerbitkan, dan tidak boleh mengubah artikel yang sudah terbit. */
    private function assertPublishAllowed(User $user, string $status, ?Post $existing): void
    {
        if ($user->hasPermission('posts.publish')) {
            return;
        }
        if ($status === 'published' || $existing?->status === 'published') {
            throw ValidationException::withMessages([
                'status' => __('Anda tidak punya izin menerbitkan atau mengubah artikel yang sudah terbit. Simpan sebagai draf.'),
            ]);
        }
    }
}
