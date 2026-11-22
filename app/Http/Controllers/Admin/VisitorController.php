<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VisitorLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class VisitorController extends Controller
{
    /**
     * Display a listing of visitor logs and analytics.
     */
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'device' => ['nullable', 'in:all,mobile,desktop,tablet,bot'],
            'date' => ['nullable', 'in:all,today,yesterday,7days,30days'],
        ]);

        $filters = [
            'q' => $validated['q'] ?? '',
            'device' => $validated['device'] ?? 'all',
            'date' => $validated['date'] ?? 'all',
        ];

        $visitors = VisitorLog::query()
            ->filter($filters)
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (VisitorLog $v) => [
                'id' => $v->id,
                'ip_address' => $v->ip_address,
                'url' => $v->url,
                'method' => $v->method,
                'device_type' => $v->device_type,
                'platform' => $v->platform ?? 'Unknown',
                'browser' => $v->browser ?? 'Unknown',
                'country' => $v->country ?? 'ID',
                'referer' => $v->referer,
                'created_at' => $v->created_at?->format('d M Y, H:i:s'),
                'time_ago' => $v->created_at?->diffForHumans(),
            ]);

        $allStats = VisitorLog::query()
            ->selectRaw("
                COUNT(*) as total_visits,
                COUNT(DISTINCT ip_address) as unique_ips,
                SUM(CASE WHEN device_type = 'mobile' THEN 1 ELSE 0 END) as mobile_count,
                SUM(CASE WHEN device_type = 'desktop' THEN 1 ELSE 0 END) as desktop_count,
                SUM(CASE WHEN device_type = 'tablet' THEN 1 ELSE 0 END) as tablet_count
            ")
            ->first();

        $todayStats = VisitorLog::today()
            ->selectRaw('COUNT(*) as today_visits, COUNT(DISTINCT ip_address) as today_unique')
            ->first();

        // Top 5 Visited Pages
        $topPages = VisitorLog::query()
            ->select('url', DB::raw('count(*) as count'))
            ->groupBy('url')
            ->orderByDesc('count')
            ->limit(5)
            ->get();

        return Inertia::render('admin/VisitorIndex', array_merge(
            $this->adminShell('pengunjung', 'Data Pengunjung Web'),
            [
                'visitors' => $visitors,
                'filters' => $filters,
                'metrics' => [
                    'total_visits' => (int) ($allStats?->total_visits ?? 0),
                    'unique_ips' => (int) ($allStats?->unique_ips ?? 0),
                    'today_visits' => (int) ($todayStats?->today_visits ?? 0),
                    'today_unique' => (int) ($todayStats?->today_unique ?? 0),
                    'device_stats' => [
                        'mobile' => (int) ($allStats?->mobile_count ?? 0),
                        'desktop' => (int) ($allStats?->desktop_count ?? 0),
                        'tablet' => (int) ($allStats?->tablet_count ?? 0),
                    ],
                ],
                'topPages' => $topPages,
            ]
        ));
    }

    /**
     * Delete a single visitor log record.
     */
    public function destroy(VisitorLog $visitor): RedirectResponse
    {
        $visitor->delete();

        return back()->with('success', 'Catatan log pengunjung berhasil dihapus.');
    }

    /**
     * Clear all visitor log records.
     */
    public function clear(): RedirectResponse
    {
        VisitorLog::truncate();

        return back()->with('success', 'Seluruh riwayat log pengunjung telah dibersihkan.');
    }
}
