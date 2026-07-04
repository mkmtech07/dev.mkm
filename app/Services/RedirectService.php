<?php

namespace App\Services;

use App\Models\BrokenLink;
use App\Models\Redirect;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class RedirectService
{
    private const MAX_CHAIN_LENGTH = 10;

    public function normalizeSourcePath(?string $value): string
    {
        $value = trim((string) $value);
        $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?: '';

        if (preg_match('/^[a-z][a-z0-9+.-]*:\/\//i', $value)) {
            $parts = parse_url($value);
            $value = (string) ($parts['path'] ?? '/');
        } else {
            $value = preg_split('/[?#]/', $value, 2)[0] ?? '';
        }

        $value = rawurldecode($value);
        $value = str_replace('\\', '/', $value);
        $value = '/'.ltrim($value, '/');
        $value = preg_replace('#/+#', '/', $value) ?: '/';

        if ($value !== '/') {
            $value = rtrim($value, '/');
        }

        return $value;
    }

    public function normalizeTargetUrl(?string $value): string
    {
        $value = trim((string) $value);
        $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?: '';

        if ($this->isExternalUrl($value)) {
            return $this->sanitizeExternalUrl($value);
        }

        $parts = parse_url($value);
        $path = (string) ($parts['path'] ?? $value);
        $query = isset($parts['query']) && is_string($parts['query']) ? $this->sanitizeQuery($parts['query']) : null;
        $normalized = $this->normalizeSourcePath($path);

        return $query ? $normalized.'?'.$query : $normalized;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createRedirect(array $data, ?Authenticatable $user = null): Redirect
    {
        $prepared = $this->prepareRedirectData($data, $user);

        return Redirect::create($prepared);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateRedirect(Redirect $redirect, array $data, ?Authenticatable $user = null): Redirect
    {
        $prepared = $this->prepareRedirectData($data, $user, $redirect);
        $redirect->update($prepared);

        return $redirect->fresh();
    }

    public function findRedirectForPath(string $path): ?Redirect
    {
        if (! Schema::hasTable('redirects')) {
            return null;
        }

        $path = $this->normalizeSourcePath($path);
        if (! $this->validateInternalPath($path)) {
            return null;
        }

        return Redirect::query()
            ->active()
            ->where('source_path', $path)
            ->first();
    }

    public function recordRedirectHit(Redirect $redirect): void
    {
        if (! Schema::hasTable('redirects')) {
            return;
        }

        Redirect::query()
            ->whereKey($redirect->id)
            ->update([
                'hits_count' => DB::raw('hits_count + 1'),
                'last_hit_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * @return array{ok: bool, message: string, status_code: int, target_url: string}
     */
    public function testRedirect(Redirect $redirect): array
    {
        if (! $redirect->is_active) {
            return [
                'ok' => false,
                'message' => 'Redirect is inactive.',
                'status_code' => $redirect->status_code,
                'target_url' => $redirect->target_url,
            ];
        }

        if ($this->detectRedirectLoop($redirect->source_path, $redirect->target_url, $redirect->id)) {
            return [
                'ok' => false,
                'message' => 'Redirect loop detected.',
                'status_code' => $redirect->status_code,
                'target_url' => $redirect->target_url,
            ];
        }

        return [
            'ok' => true,
            'message' => 'Redirect is valid.',
            'status_code' => $redirect->status_code,
            'target_url' => $redirect->target_url,
        ];
    }

    public function detectRedirectLoop(string $sourcePath, string $targetUrl, ?int $ignoreRedirectId = null): bool
    {
        $sourcePath = $this->normalizeSourcePath($sourcePath);
        $targetUrl = $this->normalizeTargetUrl($targetUrl);

        if (! $this->isInternalTarget($targetUrl)) {
            return false;
        }

        $nextPath = $this->internalPathFromTarget($targetUrl);
        if ($nextPath === $sourcePath) {
            return true;
        }

        $visited = [$sourcePath => true];
        for ($index = 0; $index < self::MAX_CHAIN_LENGTH; $index++) {
            if (isset($visited[$nextPath])) {
                return true;
            }

            $visited[$nextPath] = true;

            if (! Schema::hasTable('redirects')) {
                return false;
            }

            $query = Redirect::query()
                ->active()
                ->where('source_path', $nextPath);

            if ($ignoreRedirectId) {
                $query->whereKeyNot($ignoreRedirectId);
            }

            $redirect = $query->first();
            if (! $redirect || ! $this->isInternalTarget($redirect->target_url)) {
                return false;
            }

            $nextPath = $this->internalPathFromTarget($redirect->target_url);
        }

        return true;
    }

    public function validateInternalPath(string $path): bool
    {
        $path = trim($path);

        if ($path === '' || strlen($path) > 255) {
            return false;
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:\/\//i', $path)) {
            return false;
        }

        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return false;
        }

        if (str_contains($path, '\\') || preg_match('/[\x00-\x1F\x7F]/u', $path)) {
            return false;
        }

        if (preg_match('#(?:^|/)\.\.(?:/|$)#', $path)) {
            return false;
        }

        return ! $this->isExcludedPath($path);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createFromBrokenLink(BrokenLink $brokenLink, array $data, ?Authenticatable $user = null): Redirect
    {
        $redirect = $this->createRedirect([
            ...$data,
            'source_path' => $brokenLink->path,
            'type' => Redirect::TYPE_BROKEN_LINK_FIX,
        ], $user);

        $brokenLink->update([
            'status' => BrokenLink::STATUS_FIXED,
            'fixed_redirect_id' => $redirect->id,
        ]);

        return $redirect;
    }

    public function createFromSlugChange(
        string $oldPath,
        string $newPath,
        string $type,
        ?Authenticatable $user = null,
    ): ?Redirect {
        try {
            $oldPath = $this->normalizeSourcePath($oldPath);
            $newPath = $this->normalizeTargetUrl($newPath);

            if ($oldPath === $this->internalPathFromTarget($newPath)) {
                return null;
            }

            if (! $this->validateInternalPath($oldPath) || ! $this->isInternalTarget($newPath)) {
                return null;
            }

            if (! $this->validateInternalPath($this->internalPathFromTarget($newPath))) {
                return null;
            }

            if ($this->detectRedirectLoop($oldPath, $newPath)) {
                return null;
            }

            if (Schema::hasTable('redirects') && Redirect::withTrashed()->where('source_path', $oldPath)->exists()) {
                return null;
            }

            return $this->createRedirect([
                'source_path' => $oldPath,
                'target_url' => $newPath,
                'status_code' => 301,
                'type' => in_array($type, Redirect::TYPES, true) ? $type : Redirect::TYPE_SYSTEM,
                'description' => 'Automatically created after a CMS slug changed.',
                'is_active' => true,
            ], $user);
        } catch (Throwable $exception) {
            Log::warning('Automatic slug-change redirect was skipped.', [
                'old_path' => $oldPath,
                'new_path' => $newPath,
                'exception' => $exception::class,
            ]);

            return null;
        }
    }

    public function redirectResponseForRequest(Request $request): ?RedirectResponse
    {
        $redirect = $this->findRedirectForPath($request->getPathInfo());
        if (! $redirect) {
            return null;
        }

        if ($this->detectRedirectLoop($redirect->source_path, $redirect->target_url, $redirect->id)) {
            return null;
        }

        $this->recordRedirectHit($redirect);

        if ($this->isExternalUrl($redirect->target_url)) {
            return redirect()->away($redirect->target_url, $redirect->status_code);
        }

        return redirect($redirect->target_url, $redirect->status_code);
    }

    public function isExternalUrl(string $value): bool
    {
        if (! filter_var($value, FILTER_VALIDATE_URL)) {
            return false;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }

    public function isInternalTarget(string $targetUrl): bool
    {
        return str_starts_with($targetUrl, '/') && ! str_starts_with($targetUrl, '//');
    }

    public function internalPathFromTarget(string $targetUrl): string
    {
        $parts = parse_url($targetUrl);
        $path = (string) ($parts['path'] ?? $targetUrl);

        return $this->normalizeSourcePath($path);
    }

    public function isExcludedPath(string $path): bool
    {
        $path = $this->normalizeSourcePath($path);

        foreach ((array) config('redirects.excluded_paths', []) as $excluded) {
            $excluded = trim((string) $excluded);
            if ($excluded === '') {
                continue;
            }

            $excluded = '/'.trim($excluded, '/');
            $isWildcard = str_ends_with($excluded, '/*');
            $excluded = rtrim($excluded, '*');
            $excluded = rtrim($excluded, '/');

            if ($path === $excluded || ($isWildcard || ! str_contains(basename($excluded), '.')) && Str::startsWith($path, $excluded.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function prepareRedirectData(array $data, ?Authenticatable $user, ?Redirect $existing = null): array
    {
        $sourcePath = $this->normalizeSourcePath((string) ($data['source_path'] ?? ''));
        $targetUrl = $this->normalizeTargetUrl((string) ($data['target_url'] ?? ''));
        $statusCode = (int) ($data['status_code'] ?? 301);
        $type = (string) ($data['type'] ?? Redirect::TYPE_MANUAL);

        if (! $this->validateInternalPath($sourcePath)) {
            throw new InvalidArgumentException('The source path is not allowed.');
        }

        if (! in_array($statusCode, Redirect::STATUS_CODES, true)) {
            throw new InvalidArgumentException('The redirect status code is not allowed.');
        }

        if ($this->isInternalTarget($targetUrl)) {
            $targetPath = $this->internalPathFromTarget($targetUrl);
            if (! $this->validateInternalPath($targetPath)) {
                throw new InvalidArgumentException('The target path is not allowed.');
            }
            if ($sourcePath === $targetPath) {
                throw new InvalidArgumentException('The source and target paths must be different.');
            }
        } elseif (! $this->isExternalUrl($targetUrl)) {
            throw new InvalidArgumentException('The target URL is not valid.');
        }

        if ($this->detectRedirectLoop($sourcePath, $targetUrl, $existing?->id)) {
            throw new InvalidArgumentException('The redirect would create a loop.');
        }

        $userId = $user?->getAuthIdentifier();

        return [
            'source_path' => $sourcePath,
            'target_url' => $targetUrl,
            'status_code' => $statusCode,
            'type' => in_array($type, Redirect::TYPES, true) ? $type : Redirect::TYPE_MANUAL,
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'is_active' => array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : (bool) ($existing?->is_active ?? true),
            'updated_by' => $userId,
            ...($existing ? [] : ['created_by' => $userId]),
        ];
    }

    private function sanitizeExternalUrl(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new InvalidArgumentException('The target URL is not valid.');
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Only HTTP and HTTPS target URLs are allowed.');
        }

        $path = isset($parts['path']) ? preg_replace('#/+#', '/', (string) $parts['path']) : '';
        $query = isset($parts['query']) && is_string($parts['query']) ? $this->sanitizeQuery($parts['query']) : null;
        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';

        return $scheme.'://'.$parts['host'].$port.$path.($query ? '?'.$query : '');
    }

    private function sanitizeQuery(string $query): ?string
    {
        parse_str($query, $params);

        foreach (array_keys($params) as $key) {
            if (preg_match('/(?:password|passwd|token|secret|key|auth|session|credential)/i', (string) $key)) {
                unset($params[$key]);
            }
        }

        $query = http_build_query($params);

        return $query !== '' ? Str::limit($query, 500, '') : null;
    }
}
