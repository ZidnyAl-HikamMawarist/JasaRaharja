<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\GalleryPhoto;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $counts = Asset::query()
            ->selectRaw('condition_status, COUNT(*) as total')
            ->groupBy('condition_status')
            ->pluck('total', 'condition_status');

        $totalAssets = (int) $counts->sum();
        $baik = (int) ($counts['baik'] ?? 0);
        $servis = (int) ($counts['servis'] ?? 0);
        $rusak = (int) ($counts['rusak'] ?? 0);

        $byCategory = AssetCategory::query()
            ->withCount('assets')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (AssetCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'count' => $c->assets_count,
                'bar' => $c->assets_count,
            ]);

        $recentArticles = Article::query()
            ->with('category')
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Article $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'status' => $a->status,
                'is_featured' => $a->is_featured,
                'published_at' => $a->published_at?->format('d M Y'),
                'views' => $a->views,
            ]);

        $articleAgg = Article::query()
            ->selectRaw("SUM(CASE WHEN status = 'published' AND published_at <= ? THEN 1 ELSE 0 END) as published_count, SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_count", [now()->toDateString()])
            ->first();

        $galleryAgg = GalleryPhoto::query()
            ->selectRaw('COUNT(*) as total_count, SUM(CASE WHEN is_published = 0 THEN 1 ELSE 0 END) as draft_count')
            ->first();

        $startMonth = now()->subMonths(11)->startOfMonth();

        $rawArticlesByMonth = Article::query()
            ->where('status', 'published')
            ->where('published_at', '>=', $startMonth)
            ->get(['published_at'])
            ->groupBy(fn (Article $a) => $a->published_at->format('Y-m'))
            ->map->count();

        $chartLabels = [];
        $chartFullLabels = [];
        $chartValues = [];

        for ($i = 0; $i < 12; $i++) {
            $month = $startMonth->copy()->addMonths($i);
            $key = $month->format('Y-m');
            $chartLabels[] = $month->translatedFormat('M');
            $chartFullLabels[] = $month->translatedFormat('M Y');
            $chartValues[] = (int) ($rawArticlesByMonth[$key] ?? 0);
        }

        return Inertia::render('admin/Dashboard', array_merge($this->adminShell('dashboard', 'Ringkasan Dashboard'), [
            'cards' => [
                [
                    'label' => 'Total Aset Tetap',
                    'value' => $totalAssets,
                    'hint' => $byCategory->count().' kategori aset',
                    'tone' => 'blue',
                ],
                [
                    'label' => 'Aset Kondisi Baik',
                    'value' => $baik,
                    'hint' => 'Siap digunakan',
                    'tone' => 'emerald',
                ],
                [
                    'label' => 'Perlu Servis',
                    'value' => $servis,
                    'hint' => 'Butuh perbaikan ringan',
                    'tone' => 'amber',
                ],
                [
                    'label' => 'Rusak Berat',
                    'value' => $rusak,
                    'hint' => 'Perlu tindakan segera',
                    'tone' => 'rose',
                ],
                [
                    'label' => 'Artikel Terbit',
                    'value' => (int) ($articleAgg?->published_count ?? 0),
                    'hint' => (int) ($articleAgg?->draft_count ?? 0).' draft',
                    'tone' => 'sky',
                ],
                [
                    'label' => 'Foto Galeri',
                    'value' => (int) ($galleryAgg?->total_count ?? 0),
                    'hint' => (int) ($galleryAgg?->draft_count ?? 0).' belum publik',
                    'tone' => 'indigo',
                ],
            ],
            'conditionBreakdown' => [
                ['label' => 'Baik', 'value' => $baik, 'color' => '#10b981'],
                ['label' => 'Perlu Servis', 'value' => $servis, 'color' => '#f59e0b'],
                ['label' => 'Rusak Berat', 'value' => $rusak, 'color' => '#ef4444'],
            ],
            'byCategory' => $byCategory,
            'recentArticles' => $recentArticles,
            'chart' => [
                'labels' => $chartLabels,
                'fullLabels' => $chartFullLabels,
                'values' => $chartValues,
            ],
        ]));
    }
}
