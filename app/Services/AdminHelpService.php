<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class AdminHelpService
{
    /** @return Collection<int, array<string, mixed>> */
    public function getAllDocs(?User $user = null): Collection
    {
        return collect(config('admin_help.docs', []))
            ->map(fn (array $doc): array => $this->normalizeDoc($doc, $user))
            ->values();
    }

    /** @return array<string, mixed>|null */
    public function getDocBySlug(string $slug, ?User $user = null): ?array
    {
        $slug = Str::slug($slug);

        return $this->getAllDocs($user)->first(
            fn (array $doc): bool => $doc['slug'] === $slug || in_array($slug, $doc['aliases'], true)
        );
    }

    /** @return array<int, array<string, string>> */
    public function getRelatedLinks(string $slug, ?User $user = null): array
    {
        $doc = collect(config('admin_help.docs', []))->firstWhere('slug', Str::slug($slug));
        if (! $doc) {
            return [];
        }

        return $this->relatedLinks($doc['related'] ?? [], $user);
    }

    public function moduleRouteExists(string $routeName): bool
    {
        return Route::has($routeName);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function filterDocsByExistingModules(?User $user = null): Collection
    {
        return $this->getAllDocs($user)
            ->filter(fn (array $doc): bool => $doc['related_links'] !== [] || empty($doc['related']))
            ->values();
    }

    /** @return array<string, mixed> */
    public function quickStart(): array
    {
        return (array) config('admin_help.quick_start', []);
    }

    /** @return array<int, string> */
    public function warnings(): array
    {
        return array_values((array) config('admin_help.warnings', []));
    }

    /** @return Collection<int, array<string, mixed>> */
    public function popularDocs(?User $user = null): Collection
    {
        $popular = collect(config('admin_help.popular', []))->map(fn (string $slug): string => Str::slug($slug));
        $docs = $this->getAllDocs($user)->keyBy('slug');

        return $popular
            ->map(fn (string $slug) => $docs->get($slug))
            ->filter()
            ->values();
    }

    /** @return array<int, array<string, string>> */
    public function quickLinks(?User $user = null): array
    {
        $links = [
            ['label' => 'Website Settings', 'route' => 'admin.website.settings.edit', 'permission' => 'website_settings.view'],
            ['label' => 'Menu Builder', 'route' => 'admin.menus.index', 'permission' => 'menus.view'],
            ['label' => 'Media Library', 'route' => 'admin.website.media-library.index', 'permission' => 'media_library.view'],
            ['label' => 'Pages', 'route' => 'admin.pages.index', 'permission' => 'pages.view'],
            ['label' => 'Leads', 'route' => 'admin.leads.index', 'permission' => 'leads.view'],
            ['label' => 'Backups', 'route' => 'admin.backups.index', 'permission' => 'backups.view'],
            ['label' => 'Import / Restore', 'route' => 'admin.restore.index', 'permission' => 'restore.view'],
            ['label' => 'Health Check', 'route' => 'admin.system-health.dashboard', 'permission' => 'system_health.view'],
            ['label' => 'Cache Tools', 'route' => 'admin.maintenance-tools.index', 'permission' => 'maintenance_tools.view'],
        ];

        return $this->relatedLinks($links, $user);
    }

    /** @param array<string, mixed> $doc @return array<string, mixed> */
    private function normalizeDoc(array $doc, ?User $user): array
    {
        $doc['slug'] = Str::slug((string) ($doc['slug'] ?? $doc['title'] ?? 'help'));
        $doc['title'] = (string) ($doc['title'] ?? Str::headline($doc['slug']));
        $doc['description'] = (string) ($doc['description'] ?? '');
        $doc['icon'] = (string) ($doc['icon'] ?? 'bi-question-circle');
        $doc['keywords'] = array_values((array) ($doc['keywords'] ?? []));
        $doc['aliases'] = collect((array) ($doc['aliases'] ?? []))
            ->map(fn (string $alias): string => Str::slug($alias))
            ->filter()
            ->values()
            ->all();
        $doc['sections'] = array_values((array) ($doc['sections'] ?? []));
        $doc['warnings'] = array_values((array) ($doc['warnings'] ?? []));
        $doc['tips'] = array_values((array) ($doc['tips'] ?? []));
        $doc['related'] = array_values((array) ($doc['related'] ?? []));
        $doc['related_links'] = $this->relatedLinks($doc['related'], $user);
        $doc['url'] = route('admin.help.show', $doc['slug']);

        return $doc;
    }

    /**
     * @param array<int, array<string, string>> $links
     * @return array<int, array<string, string>>
     */
    private function relatedLinks(array $links, ?User $user): array
    {
        return collect($links)
            ->filter(function (array $link) use ($user): bool {
                $route = $link['route'] ?? null;
                if (! is_string($route) || ! Route::has($route)) {
                    return false;
                }

                $permission = $link['permission'] ?? null;

                return ! $permission || (bool) $user?->hasPermission($permission);
            })
            ->map(fn (array $link): array => [
                'label' => (string) ($link['label'] ?? Str::headline((string) $link['route'])),
                'url' => route($link['route']),
                'route' => (string) $link['route'],
            ])
            ->values()
            ->all();
    }
}
