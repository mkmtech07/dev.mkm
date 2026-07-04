<?php

namespace App\Services;

use App\Models\BrokenLink;
use App\Models\Redirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class BrokenLinkService
{
    public function __construct(private readonly RedirectService $redirects)
    {
    }

    public function shouldLogBrokenLink(Request $request, ?string $publicPath = null): bool
    {
        if (! config('redirects.log_404', true) || ! Schema::hasTable('broken_links')) {
            return false;
        }

        if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        $path = $this->normalizeBrokenPath($publicPath ?? $request->getPathInfo());
        if ($path === null || ! $this->redirects->validateInternalPath($path)) {
            return false;
        }

        return ! $this->looksLikeStaticAsset($path);
    }

    public function normalizeBrokenPath(Request|string|null $value): ?string
    {
        if ($value instanceof Request) {
            $value = $value->getPathInfo();
        }

        $path = $this->redirects->normalizeSourcePath((string) $value);

        if ($path === '' || strlen($path) > 255) {
            return null;
        }

        return $path;
    }

    public function logBrokenLink(Request $request, ?string $publicPath = null): ?BrokenLink
    {
        if (! $this->shouldLogBrokenLink($request, $publicPath)) {
            return null;
        }

        try {
            $path = $this->normalizeBrokenPath($publicPath ?? $request->getPathInfo());
            if ($path === null) {
                return null;
            }

            $brokenLink = BrokenLink::withTrashed()->firstOrNew(['path' => $path]);
            if ($brokenLink->exists && $brokenLink->trashed()) {
                $brokenLink->restore();
            }

            $brokenLink->fill([
                'path' => $path,
                'full_url' => $this->safeFullUrl($request),
                'referrer' => $this->safeReferrer($request),
                'user_agent' => Str::limit((string) $request->userAgent(), 2000, ''),
                'ip_hash' => $this->hashIp($request),
                'hits_count' => $brokenLink->exists ? $brokenLink->hits_count + 1 : 1,
                'status' => $brokenLink->exists ? $brokenLink->status : BrokenLink::STATUS_OPEN,
                'last_seen_at' => now(),
            ]);
            $brokenLink->save();

            return $brokenLink;
        } catch (Throwable $exception) {
            Log::warning('Broken link logging failed.', ['exception' => $exception::class]);

            return null;
        }
    }

    public function ignoreBrokenLink(BrokenLink $brokenLink): BrokenLink
    {
        $brokenLink->update(['status' => BrokenLink::STATUS_IGNORED]);

        return $brokenLink->fresh();
    }

    public function markFixed(BrokenLink $brokenLink, ?Redirect $redirect = null): BrokenLink
    {
        $brokenLink->update([
            'status' => BrokenLink::STATUS_FIXED,
            'fixed_redirect_id' => $redirect?->id ?? $brokenLink->fixed_redirect_id,
        ]);

        return $brokenLink->fresh();
    }

    public function clearIgnored(): int
    {
        return BrokenLink::query()
            ->where('status', BrokenLink::STATUS_IGNORED)
            ->delete();
    }

    public function clearOldLogs(int $days = 90): int
    {
        return BrokenLink::query()
            ->where('last_seen_at', '<', now()->subDays(max(1, $days)))
            ->delete();
    }

    private function looksLikeStaticAsset(string $path): bool
    {
        return (bool) preg_match('/\.(?:css|js|map|jpg|jpeg|png|gif|webp|svg|ico|woff2?|ttf|eot|pdf|zip)$/i', $path);
    }

    private function safeFullUrl(Request $request): string
    {
        return Str::limit($request->getSchemeAndHttpHost().$request->getPathInfo(), 2048, '');
    }

    private function safeReferrer(Request $request): ?string
    {
        $referrer = trim((string) $request->headers->get('referer', ''));
        if ($referrer === '') {
            return null;
        }

        $parts = parse_url($referrer);
        if (! is_array($parts)) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '/');
        if (! empty($parts['scheme']) && ! empty($parts['host'])) {
            $value = strtolower((string) $parts['scheme']).'://'.$parts['host'].$path;
        } else {
            $value = $this->redirects->normalizeSourcePath($path);
        }

        return Str::limit($value, 2048, '');
    }

    private function hashIp(Request $request): ?string
    {
        $ip = $request->ip();
        if (! $ip) {
            return null;
        }

        return hash_hmac('sha256', $ip, (string) config('app.key', 'billsoft'));
    }
}
