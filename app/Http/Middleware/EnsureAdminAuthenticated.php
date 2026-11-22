<?php

namespace App\Http\Middleware;

use App\Models\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsureAdminAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sesi berakhir, silakan masuk kembali.'], 401);
            }

            return redirect()
                ->guest(route('login'))
                ->with('error', 'Silakan masuk untuk mengakses dashboard.');
        }

        // Single-admin policy: only the first (primary) account may access /admin.
        $primary = User::query()->orderBy('id')->value('id');
        if ((int) Auth::id() !== (int) $primary) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akun ini tidak memiliki akses dashboard.'], 403);
            }

            return redirect()->route('login')->with('error', 'Akun ini tidak memiliki akses dashboard.');
        }

        $lastActivity = $request->session()->get('last_activity');
        if ($lastActivity) {
            $idleMinutes = (int) config('session.lifetime');

            try {
                $expired = Carbon::parse($lastActivity)->lt(now()->subMinutes($idleMinutes));
            } catch (Throwable) {
                $expired = true;
            }

            if ($expired) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Sesi berakhir karena tidak ada aktivitas selama '.$idleMinutes.' menit.',
                    ], 401);
                }

                return redirect()->route('login')->with('error', 'Sesi berakhir karena tidak ada aktivitas selama '.$idleMinutes.' menit.');
            }
        }

        $request->session()->put('last_activity', now()->toDateTimeString());

        return $next($request);
    }
}
