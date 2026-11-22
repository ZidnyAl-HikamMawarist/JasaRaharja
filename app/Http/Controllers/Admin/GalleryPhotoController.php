<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GalleryCategory;
use App\Models\GalleryPhoto;
use App\Services\ImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GalleryPhotoController extends Controller
{
    public function __construct(private readonly ImageService $images) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'integer', 'exists:gallery_categories,id'],
        ]);

        $photos = GalleryPhoto::query()
            ->with('category')
            ->when($filters['q'] ?? null, function ($q, $term) {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string) $term);
                $like = '%'.$escaped.'%';

                return $q->where(function ($sub) use ($like) {
                    $sub->where('title', 'like', $like)
                        ->orWhere('caption', 'like', $like);
                });
            })
            ->when($filters['kategori'] ?? null, fn ($q, $id) => $q->where('gallery_category_id', $id))
            ->orderByDesc('taken_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (GalleryPhoto $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'caption' => $p->caption,
                'image' => $this->images->url($p->image_path),
                'thumb' => $this->images->thumbUrl($p->image_path),
                'is_published' => $p->is_published,
                'taken_at' => $p->taken_at?->format('d M Y'),
                'category' => $p->category?->name,
            ]);

        $agg = GalleryPhoto::query()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN is_published = 1 THEN 1 ELSE 0 END) as published, SUM(CASE WHEN is_published = 0 THEN 1 ELSE 0 END) as draft')
            ->first();

        $summary = [
            'total' => (int) ($agg?->total ?? 0),
            'published' => (int) ($agg?->published ?? 0),
            'draft' => (int) ($agg?->draft ?? 0),
            'categories' => GalleryCategory::count(),
        ];

        return Inertia::render('admin/GalleryIndex', array_merge($this->adminShell('galeri', 'Kelola Galeri Foto'), [
            'photos' => $photos,
            'summary' => $summary,
            'filters' => [
                'q' => $filters['q'] ?? '',
                'kategori' => $filters['kategori'] ?? null,
            ],
            'categories' => $this->categoryOptions(),
        ]));
    }

    public function create(): Response
    {
        return Inertia::render('admin/GalleryForm', array_merge($this->adminShell('galeri', 'Upload Foto Galeri'), [
            'photo' => null,
            'categories' => $this->categoryOptions(),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['is_published'] = $request->boolean('is_published', true);

        $newImage = $this->images->store($request->file('image'), 'galeri');
        try {
            $photo = GalleryPhoto::create([
                ...$data,
                'image_path' => $newImage,
            ]);
        } catch (\Throwable $e) {
            $this->images->delete($newImage);

            throw $e;
        }

        return redirect()->route('admin.galeri.index')
            ->with('success', 'Foto "'.$photo->title.'" berhasil diunggah.');
    }

    public function edit(GalleryPhoto $photo): Response
    {
        return Inertia::render('admin/GalleryForm', array_merge($this->adminShell('galeri', 'Ubah Foto Galeri'), [
            'photo' => [
                'id' => $photo->id,
                'title' => $photo->title,
                'caption' => $photo->caption,
                'taken_at' => $photo->taken_at?->toDateString(),
                'is_published' => $photo->is_published,
                'gallery_category_id' => $photo->gallery_category_id,
                'image' => $this->images->url($photo->image_path),
            ],
            'categories' => $this->categoryOptions(),
        ]));
    }

    public function update(Request $request, GalleryPhoto $photo): RedirectResponse
    {
        $data = $this->validated($request, false);
        $data['is_published'] = $request->boolean('is_published');

        $oldImage = $photo->image_path;
        $newImage = null;

        if ($request->hasFile('image')) {
            $newImage = $this->images->store($request->file('image'), 'galeri');
            $data['image_path'] = $newImage;
        }

        try {
            $photo->update($data);
        } catch (\Throwable $e) {
            if ($newImage !== null) {
                $this->images->delete($newImage);
            }

            throw $e;
        }

        if ($newImage !== null && filled($oldImage)) {
            $this->images->delete($oldImage);
        }

        return redirect()->route('admin.galeri.index')->with('success', 'Data foto berhasil diperbarui.');
    }

    public function destroy(GalleryPhoto $photo): RedirectResponse
    {
        $this->images->delete($photo->image_path);
        $photo->delete();

        return back()->with('success', 'Foto telah dihapus dari galeri.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $imageRequired = true): array
    {
        $rules = [
            'title' => ['nullable', 'string', 'max:150'],
            'caption' => ['nullable', 'string', 'max:500'],
            'taken_at' => ['nullable', 'date'],
            'gallery_category_id' => ['nullable', 'integer', 'exists:gallery_categories,id'],
            'is_published' => ['nullable', 'boolean'],
            'image' => [$imageRequired ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];

        $data = $request->validate($rules, [
            'image.required' => 'Foto wajib diunggah.',
            'image.image' => 'Berkas harus berupa gambar.',
            'image.mimes' => 'Format harus JPG, PNG, atau WebP.',
            'image.max' => 'Ukuran foto maksimal 4 MB.',
        ], [
            'title' => 'judul foto',
            'caption' => 'keterangan',
            'taken_at' => 'tanggal dokumentasi',
            'gallery_category_id' => 'kategori galeri',
            'image' => 'foto',
        ]);

        return [
            'title' => $data['title'] ?? null,
            'caption' => $data['caption'] ?? null,
            'taken_at' => $data['taken_at'] ?? null,
            'gallery_category_id' => ! empty($data['gallery_category_id'])
                ? (int) $data['gallery_category_id']
                : null,
        ];
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function categoryOptions(): array
    {
        return GalleryCategory::orderBy('sort_order')->get()
            ->map(fn (GalleryCategory $c) => ['id' => $c->id, 'name' => $c->name])
            ->all();
    }
}
