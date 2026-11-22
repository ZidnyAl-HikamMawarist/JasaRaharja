<?php

namespace App\Http\Middleware;

use App\Models\VisitorLog;
use App\Services\AgentDetector;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TrackVisitor
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Only track successful GET requests for public pages
        if ($request->isMethod('GET') && $response->isSuccessful() && $this->shouldTrack($request)) {
            $this->logVisitor($request);
        }

        return $response;
    }

    /**
     * Determine if the request should be logged.
     */
    private function shouldTrack(Request $request): bool
    {
        // Don't track admin backend, auth endpoints, or asset routes
        if ($request->is(
            'admin*',
            'login*',
            'logout*',
            'build*',
            'images*',
            'storage*',
            'favicon*',
            'robots.txt',
            'up',
            'api*'
        )) {
            return false;
        }

        return true;
    }

    /**
     * Record visitor details into database.
     */
    private function logVisitor(Request $request): void
    {
        try {
            $remoteAddr = (string) $request->server('REMOTE_ADDR', '');
            $trustedProxy = $request->isFromTrustedProxy() || in_array($remoteAddr, ['127.0.0.1', '::1'], true);

            $rawIp = null;
            if ($trustedProxy) {
                $rawIp = $request->header('cf-connecting-ip')
                    ?? $request->header('x-real-ip')
                    ?? $request->header('x-forwarded-for');

                if ($rawIp !== null && str_contains($rawIp, ',')) {
                    $rawIp = trim(explode(',', $rawIp)[0]);
                }
            }

            $rawIp = trim((string) $rawIp);
            $ip = filter_var($rawIp, FILTER_VALIDATE_IP) ? $rawIp : ($request->ip() ?: '0.0.0.0');
            $ip = substr($ip, 0, 45);
            $url = '/'.ltrim($request->path(), '/');

            // Debounce: don't log duplicate refresh of identical URL from same IP within 15 seconds
            $recent = VisitorLog::query()
                ->where('ip_address', $ip)
                ->where('url', $url)
                ->where('created_at', '>=', now()->subSeconds(15))
                ->exists();

            if ($recent) {
                return;
            }

            $userAgent = $request->userAgent();
            $detected = AgentDetector::parse($userAgent);

            $headerCountry = $trustedProxy ? trim((string) $request->header('cf-ipcountry')) : '';
            $country = preg_match('/^[A-Za-z]{2,10}$/', $headerCountry) ? strtoupper($headerCountry) : null;

            if ($country === null) {
                $country = in_array($ip, ['127.0.0.1', '::1'], true) ? 'Local' : 'ID';
            }

            VisitorLog::create([
                'ip_address' => $ip,
                'url' => substr($url, 0, 255),
                'method' => 'GET',
                'referer' => substr((string) $request->header('referer'), 0, 500) ?: null,
                'user_agent' => $userAgent,
                'device_type' => $detected['device_type'],
                'platform' => $detected['platform'],
                'browser' => $detected['browser'],
                'country' => substr($country, 0, 10),
                'city' => null,
            ]);
        } catch (Throwable) {
            // Silently ignore logging exceptions to never disrupt user experience
        }
    }
}
