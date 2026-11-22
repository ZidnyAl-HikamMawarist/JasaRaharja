<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Services\HtmlSanitizer;
use App\Services\ImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ArticleController extends Controller
{
    public function __construct(private readonly ImageService $images) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:published,draft'],
            'kategori' => ['nullable', 'integer', 'exists:article_categories,id'],
        ]);

        $articles = Article::query()
            ->with(['category', 'author'])
            ->search($filters['q'] ?? null)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['kategori'] ?? null, fn ($q, $id) => $q->where('article_category_id', $id))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Article $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'slug' => $a->slug,
                'image' => $a->image_path ? asset('storage/'.$a->image_path) : null,
                'status' => $a->status,
                'is_featured' => $a->is_featured,
                'views' => $a->views,
                'category' => $a->category?->name,
                'category_color' => $a->category?->color,
                'author' => $a->author?->name,
                'published_at' => $a->published_at?->format('d M Y'),
            ]);

        $agg = Article::query()
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published, SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft, COALESCE(SUM(views), 0) as views")
            ->first();

        $summary = [
            'total' => (int) ($agg?->total ?? 0),
            'published' => (int) ($agg?->published ?? 0),
            'draft' => (int) ($agg?->draft ?? 0),
            'views' => (int) ($agg?->views ?? 0),
        ];

        return Inertia::render('admin/ArticleIndex', array_merge($this->adminShell('berita', 'Kelola Berita'), [
            'articles' => $articles,
            'summary' => $summary,
            'filters' => [
                'q' => $filters['q'] ?? '',
                'status' => $filters['status'] ?? '',
                'kategori' => $filters['kategori'] ?? null,
            ],
            'categories' => $this->categoryOptions(),
        ]));
    }

    public function create(): Response
    {
        return Inertia::render('admin/ArticleForm', array_merge($this->adminShell('berita', 'Tulis Berita Baru'), [
            'article' => null,
            'categories' => $this->categoryOptions(),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $newImage = null;
        try {
            if ($request->hasFile('image')) {
                $newImage = $this->images->store($request->file('image'), 'berita');
            }

            DB::transaction(function () use ($data, $request, $newImage) {
                if ($data['is_featured']) {
                    Article::where('is_featured', true)->update(['is_featured' => false]);
                }

                Article::create([
                    ...$data,
                    'author_id' => $request->user()->id,
                    'published_at' => $data['published_at'] ?? now()->toDateString(),
                    'image_path' => $newImage,
                ]);
            });
        } catch (\Throwable $e) {
            if ($newImage !== null) {
                $this->images->delete($newImage);
            }

            throw $e;
        }

        return redirect()->route('admin.berita.index')->with(
            'success',
            $data['status'] === 'published'
                ? 'Berita berhasil disimpan dan tayang.'
                : 'Berita berhasil disimpan sebagai draft.'
        );
    }

    public function edit(Article $article): Response
    {
        return Inertia::render('admin/ArticleForm', array_merge($this->adminShell('berita', 'Ubah Berita'), [
            'article' => [
                'id' => $article->id,
                'title' => $article->title,
                'slug' => $article->slug,
                'excerpt' => $article->excerpt,
                'content' => $article->content,
                'status' => $article->status,
                'is_featured' => $article->is_featured,
                'published_at' => $article->published_at?->toDateString(),
                'article_category_id' => $article->article_category_id,
                'image' => $article->image_path ? asset('storage/'.$article->image_path) : null,
            ],
            'categories' => $this->categoryOptions(),
        ]));
    }

    public function update(Request $request, Article $article): RedirectResponse
    {
        $data = $this->validated($request, $article);

        if (blank($data['published_at'])) {
            unset($data['published_at']);
        }
        if (blank($data['slug'])) {
            unset($data['slug']);
        }

        $oldImage = $article->image_path;
        $newImage = null;
        $deleteOld = false;

        try {
            if ($request->hasFile('image')) {
                $newImage = $this->images->store($request->file('image'), 'berita');
                $deleteOld = filled($oldImage);
            } elseif ($request->boolean('hapus_gambar')) {
                $deleteOld = filled($oldImage);
            }

            DB::transaction(function () use ($article, $data, $request, $newImage) {
                if ($data['is_featured']) {
                    Article::whereKeyNot($article->id)
                        ->where('is_featured', true)
                        ->update(['is_featured' => false]);
                }

                $article->fill($data);

                if ($newImage !== null) {
                    $article->image_path = $newImage;
                } elseif ($request->boolean('hapus_gambar')) {
                    $article->image_path = null;
                }

                $article->save();
            });
        } catch (\Throwable $e) {
            if ($newImage !== null) {
                $this->images->delete($newImage);
            }

            throw $e;
        }

        if ($deleteOld) {
            $this->images->delete($oldImage);
        }

        return redirect()->route('admin.berita.index')->with('success', 'Berita berhasil diperbarui.');
    }

    public function destroy(Article $article): RedirectResponse
    {
        $this->images->delete($article->image_path);
        $article->delete();

        return back()->with('success', 'Berita "'.$article->title.'" telah dihapus.');
    }

    public function toggle(Article $article): RedirectResponse
    {
        $article->update(['status' => $article->status === 'published' ? 'draft' : 'published']);

        return back()->with('success', $article->status === 'published'
            ? 'Berita dipublikasikan.'
            : 'Berita disimpan sebagai draft.');
    }

    public function feature(Article $article): RedirectResponse
    {
        $target = ! $article->is_featured;

        DB::transaction(function () use ($article, $target) {
            if ($target) {
                Article::whereKeyNot($article->id)
                    ->where('is_featured', true)
                    ->update(['is_featured' => false]);
            }
            $article->update(['is_featured' => $target]);
        });

        return back()->with('success', $target ? 'Berita dijadikan sorotan utama.' : 'Sorotan utama dilepas.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Article $article = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^[a-z0-9\-]*$/',
                Rule::unique('articles', 'slug')->ignore($article?->id),
            ],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'min:20'],
            'status' => ['required', 'in:published,draft'],
            'is_featured' => ['nullable', 'boolean'],
            'published_at' => ['nullable', 'date'],
            'article_category_id' => ['nullable', 'integer', 'exists:article_categories,id'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'image.max' => 'Ukuran gambar maksimal 4 MB.',
        ], [
            'title' => 'judul berita',
            'content' => 'isi berita',
            'image' => 'gambar sampul',
        ]);

        return [
            'title' => $data['title'],
            'slug' => filled($data['slug'] ?? null) ? Str::slug($data['slug']) : null,
            'excerpt' => $data['excerpt'] ?? null,
            'content' => HtmlSanitizer::clean($data['content']),
            'status' => $data['status'],
            'is_featured' => $request->boolean('is_featured'),
            'published_at' => $data['published_at'] ?? null,
            'article_category_id' => ! empty($data['article_category_id'])
                ? (int) $data['article_category_id']
                : null,
        ];
    }

    /**
     * @return array<int, array{id: int, name: string, color: string}>
     */
    private function categoryOptions(): array
    {
        return ArticleCategory::orderBy('sort_order')->get()
            ->map(fn (ArticleCategory $c) => ['id' => $c->id, 'name' => $c->name, 'color' => $c->color])
            ->all();
    }
}
