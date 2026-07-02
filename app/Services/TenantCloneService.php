<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantCloneLog;
use App\Models\TenantTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TenantCloneService
{
    /** @var array<string, array{label: string, tables: array<int, string>, method: string}> */
    private const MODULES = [
        'website_settings' => [
            'label' => 'Website Settings',
            'tables' => ['website_settings'],
            'method' => 'cloneWebsiteSettings',
        ],
        'theme_settings' => [
            'label' => 'Theme Settings',
            'tables' => ['theme_settings'],
            'method' => 'cloneThemeSettings',
        ],
        'media_files' => [
            'label' => 'Media Files',
            'tables' => ['media_files'],
            'method' => 'cloneMedia',
        ],
        'homepage_sections' => [
            'label' => 'Homepage Sections',
            'tables' => ['homepage_sections'],
            'method' => 'cloneHomepageSections',
        ],
        'hero_sliders' => [
            'label' => 'Hero Sliders',
            'tables' => ['hero_sliders'],
            'method' => 'cloneHeroSliders',
        ],
        'pages' => [
            'label' => 'Pages and Page Blocks',
            'tables' => ['pages', 'page_blocks'],
            'method' => 'clonePagesAndBlocks',
        ],
        'services' => [
            'label' => 'Services',
            'tables' => ['services'],
            'method' => 'cloneServices',
        ],
        'gallery' => [
            'label' => 'Gallery',
            'tables' => ['galleries'],
            'method' => 'cloneGallery',
        ],
        'testimonials' => [
            'label' => 'Testimonials',
            'tables' => ['testimonials'],
            'method' => 'cloneTestimonials',
        ],
        'faq' => [
            'label' => 'FAQ',
            'tables' => ['faqs'],
            'method' => 'cloneFaqs',
        ],
        'blog' => [
            'label' => 'Blog Categories and Posts',
            'tables' => ['blog_categories', 'blogs'],
            'method' => 'cloneBlog',
        ],
        'menus' => [
            'label' => 'Menus and Menu Items',
            'tables' => ['menus', 'menu_items'],
            'method' => 'cloneMenus',
        ],
        'footer' => [
            'label' => 'Footer Builder',
            'tables' => ['footer_settings', 'footer_sections', 'footer_links', 'footer_social_links'],
            'method' => 'cloneFooter',
        ],
        'seo' => [
            'label' => 'SEO Pages and Schema Markups',
            'tables' => ['seo_pages', 'schema_markups'],
            'method' => 'cloneSeo',
        ],
    ];

    /** @var array<int, string> */
    private const CLONE_ORDER = [
        'website_settings',
        'theme_settings',
        'media_files',
        'homepage_sections',
        'hero_sliders',
        'pages',
        'services',
        'gallery',
        'testimonials',
        'faq',
        'blog',
        'menus',
        'footer',
        'seo',
    ];

    /** @var array<string, array<int, string>> */
    private const CLEAR_TABLES = [
        'website_settings' => ['website_settings'],
        'theme_settings' => ['theme_settings'],
        'media_files' => ['media_files'],
        'homepage_sections' => ['homepage_sections'],
        'hero_sliders' => ['hero_sliders'],
        'pages' => ['page_blocks', 'pages'],
        'services' => ['services'],
        'gallery' => ['galleries'],
        'testimonials' => ['testimonials'],
        'faq' => ['faqs'],
        'blog' => ['blogs', 'blog_categories'],
        'menus' => ['menu_items', 'menus'],
        'footer' => ['footer_links', 'footer_social_links', 'footer_sections', 'footer_settings'],
        'seo' => ['schema_markups', 'seo_pages'],
    ];

    /** @var array<int, string> */
    private const SINGLETON_TABLES = [
        'website_settings',
        'theme_settings',
        'footer_settings',
    ];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly AdminNotificationService $notifications,
    ) {
    }

    /**
     * @return array<string, array{key: string, label: string, tables: array<int, string>}>
     */
    public function getCloneableModules(): array
    {
        $modules = [];

        foreach (self::MODULES as $key => $module) {
            $tablesReady = collect($module['tables'])->every(
                fn (string $table) => $this->moduleExists($table) && Schema::hasColumn($table, 'tenant_id')
            );

            if (! $tablesReady) {
                continue;
            }

            $modules[$key] = [
                'key' => $key,
                'label' => $module['label'],
                'tables' => $module['tables'],
            ];
        }

        return $modules;
    }

    public function moduleExists(string $tableOrModel): bool
    {
        $table = $tableOrModel;

        if (class_exists($tableOrModel) && is_a($tableOrModel, Model::class, true)) {
            $table = (new $tableOrModel())->getTable();
        }

        return Schema::hasTable($table);
    }

    /**
     * @param array<int, string> $modules
     * @return array<string, mixed>
     */
    public function previewClone(
        int $templateId,
        int $targetTenantId,
        array $modules,
        string $mode = 'replace',
        string $mediaMode = 'reuse',
    ): array {
        $template = TenantTemplate::query()
            ->with('sourceTenant')
            ->active()
            ->findOrFail($templateId);

        if (! $template->source_tenant_id) {
            throw new RuntimeException('The selected template does not have a source tenant.');
        }

        $sourceTenant = Tenant::withTrashed()->findOrFail($template->source_tenant_id);
        $targetTenant = Tenant::query()->findOrFail($targetTenantId);
        $this->guardClone($sourceTenant, $targetTenant, $template);

        $selectedModules = $this->normalizeModules($modules);

        return [
            'template' => $template,
            'sourceTenant' => $sourceTenant,
            'targetTenant' => $targetTenant,
            'modules' => $this->moduleLabels($selectedModules),
            'source_counts' => $this->tenantModuleCounts($sourceTenant->id, $selectedModules),
            'target_counts' => $this->tenantModuleCounts($targetTenant->id, $selectedModules),
            'clone_mode' => $this->normalizeMode($mode),
            'media_mode' => $this->normalizeMediaMode($mediaMode),
            'warnings' => $this->previewWarnings($selectedModules, $this->normalizeMode($mode)),
        ];
    }

    /**
     * @param array<int, string> $modules
     * @return array<string, array{label: string, tables: array<string, int>, total: int}>
     */
    public function tenantModuleCounts(int $tenantId, array $modules): array
    {
        $counts = [];

        foreach ($this->normalizeModules($modules) as $module) {
            $tableCounts = [];
            $total = 0;

            foreach (self::MODULES[$module]['tables'] as $table) {
                $count = $this->countForTable($table, $tenantId);
                $tableCounts[$table] = $count;
                $total += $count;
            }

            $counts[$module] = [
                'label' => self::MODULES[$module]['label'],
                'tables' => $tableCounts,
                'total' => $total,
            ];
        }

        return $counts;
    }

    /**
     * @param array<int, string> $modules
     */
    public function cloneTemplateToTenant(
        int $templateId,
        int $targetTenantId,
        array $modules,
        string $mode = 'replace',
        string $mediaMode = 'reuse',
    ): TenantCloneLog {
        $template = TenantTemplate::query()
            ->with('sourceTenant')
            ->active()
            ->findOrFail($templateId);

        if (! $template->source_tenant_id) {
            throw new RuntimeException('The selected template does not have a source tenant.');
        }

        return $this->cloneTenantToTenant(
            $template->source_tenant_id,
            $targetTenantId,
            $modules,
            $mode,
            $mediaMode,
            $template,
        );
    }

    /**
     * @param array<int, string> $modules
     */
    public function cloneTenantToTenant(
        int $sourceTenantId,
        int $targetTenantId,
        array $modules,
        string $mode = 'replace',
        string $mediaMode = 'reuse',
        ?TenantTemplate $template = null,
    ): TenantCloneLog {
        $sourceTenant = Tenant::withTrashed()->findOrFail($sourceTenantId);
        $targetTenant = Tenant::query()->findOrFail($targetTenantId);
        $this->guardClone($sourceTenant, $targetTenant, $template);

        $selectedModules = $this->normalizeModules($modules);
        if ($selectedModules === []) {
            throw new RuntimeException('Select at least one cloneable module.');
        }

        $mode = $this->normalizeMode($mode);
        $mediaMode = $this->normalizeMediaMode($mediaMode);

        $log = TenantCloneLog::query()->create([
            'tenant_template_id' => $template?->id,
            'source_tenant_id' => $sourceTenant->id,
            'target_tenant_id' => $targetTenant->id,
            'clone_type' => $template ? TenantCloneLog::TYPE_TEMPLATE_TO_TENANT : TenantCloneLog::TYPE_TENANT_TO_TENANT,
            'status' => TenantCloneLog::STATUS_PROCESSING,
            'selected_modules' => $selectedModules,
            'message' => 'Clone started.',
            'started_at' => now(),
            'created_by' => Auth::id(),
        ]);

        $this->logger->log(
            'clone_started',
            'tenant_cloner',
            "Started cloning {$sourceTenant->name} into {$targetTenant->name}.",
            $log,
            null,
            ['modules' => $selectedModules, 'mode' => $mode, 'media_mode' => $mediaMode],
        );

        try {
            [$counts, $messages] = DB::transaction(function () use ($sourceTenant, $targetTenant, $selectedModules, $mode, $mediaMode): array {
                $context = [
                    'source_tenant_id' => $sourceTenant->id,
                    'target_tenant_id' => $targetTenant->id,
                    'target_tenant_slug' => $targetTenant->slug,
                    'mode' => $mode,
                    'media_mode' => $mediaMode,
                    'maps' => [],
                    'slug_maps' => [],
                    'messages' => [],
                ];

                if ($mode === 'replace') {
                    foreach (array_reverse($selectedModules) as $module) {
                        $this->clearTargetModuleData($module, $targetTenant->id);
                    }
                }

                $counts = [];
                foreach ($selectedModules as $module) {
                    $method = self::MODULES[$module]['method'];
                    $counts[$module] = $this->{$method}($context);
                }

                return [$counts, $context['messages']];
            });

            $log->update([
                'status' => TenantCloneLog::STATUS_COMPLETED,
                'cloned_counts' => $counts,
                'message' => $messages === [] ? 'Clone completed successfully.' : implode(' ', array_unique($messages)),
                'completed_at' => now(),
            ]);

            $this->forgetTargetCaches($selectedModules, $targetTenant->id);
            $this->logger->log(
                'clone_completed',
                'tenant_cloner',
                "Completed cloning {$sourceTenant->name} into {$targetTenant->name}.",
                $log->fresh(),
                null,
                ['counts' => $counts],
            );
            $this->notifications->notifyAllAdmins(
                'Site clone completed',
                "{$sourceTenant->name} was cloned into {$targetTenant->name}.",
                'success',
                'tenant_cloner',
                $this->logUrl($log),
                ['clone_log_id' => $log->id, 'target_tenant_id' => $targetTenant->id],
            );
        } catch (Throwable $exception) {
            $message = Str::limit(strip_tags($exception->getMessage()), 1000, '');

            $log->update([
                'status' => TenantCloneLog::STATUS_FAILED,
                'message' => $message ?: 'The site clone failed.',
                'completed_at' => now(),
            ]);

            $this->logger->log(
                'clone_failed',
                'tenant_cloner',
                "Failed cloning {$sourceTenant->name} into {$targetTenant->name}.",
                $log->fresh(),
                null,
                ['error' => $message],
                'failed',
            );
            $this->notifications->notifyAllAdmins(
                'Site clone failed',
                "The clone into {$targetTenant->name} failed.",
                'danger',
                'tenant_cloner',
                $this->logUrl($log),
                ['clone_log_id' => $log->id, 'target_tenant_id' => $targetTenant->id],
            );
        }

        return $log->fresh(['tenantTemplate', 'sourceTenant', 'targetTenant']);
    }

    /** @return array<string, int> */
    public function cloneWebsiteSettings(array &$context): array
    {
        return ['website_settings' => $this->copyTable('website_settings', $context)];
    }

    /** @return array<string, int> */
    public function cloneThemeSettings(array &$context): array
    {
        return ['theme_settings' => $this->copyTable('theme_settings', $context)];
    }

    /** @return array<string, int> */
    public function cloneMenus(array &$context): array
    {
        $menuCount = $this->copyTable('menus', $context);
        $itemCount = 0;
        $sourceItems = $this->tenantRows('menu_items', $context['source_tenant_id']);

        foreach ($sourceItems as $item) {
            $newId = $this->safeCopyRecord('menu_items', $item, $context['target_tenant_id'], $context, function (array $data, array $source, array &$context): ?array {
                $menuId = $this->mappedId($context, 'menus', $source['menu_id'] ?? null);
                if (! $menuId) {
                    return null;
                }

                $data['menu_id'] = $menuId;
                $data['parent_id'] = null;
                $data['page_id'] = $this->mappedIdOrNull($context, 'pages', $source['page_id'] ?? null);
                $data['blog_id'] = $this->mappedIdOrNull($context, 'blogs', $source['blog_id'] ?? null);
                $data['blog_category_id'] = $this->mappedIdOrNull($context, 'blog_categories', $source['blog_category_id'] ?? null);

                return $data;
            });

            if ($newId) {
                $itemCount++;
            }
        }

        foreach ($sourceItems as $item) {
            $source = (array) $item;
            $newItemId = $this->mappedId($context, 'menu_items', $source['id'] ?? null);
            $newParentId = $this->mappedId($context, 'menu_items', $source['parent_id'] ?? null);

            if ($newItemId && $newParentId) {
                DB::table('menu_items')->where('id', $newItemId)->update([
                    'parent_id' => $newParentId,
                    'updated_at' => now(),
                ]);
            }
        }

        return ['menus' => $menuCount, 'menu_items' => $itemCount];
    }

    /** @return array<string, int> */
    public function cloneFooter(array &$context): array
    {
        $settings = $this->copyTable('footer_settings', $context);
        $sections = $this->copyTable('footer_sections', $context);
        $links = $this->copyTable('footer_links', $context, function (array $data, array $source, array &$context): array {
            $data['footer_section_id'] = $this->mappedIdOrNull($context, 'footer_sections', $source['footer_section_id'] ?? null);

            return $data;
        });
        $social = $this->copyTable('footer_social_links', $context);

        return [
            'footer_settings' => $settings,
            'footer_sections' => $sections,
            'footer_links' => $links,
            'footer_social_links' => $social,
        ];
    }

    /** @return array<string, int> */
    public function cloneHomepageSections(array &$context): array
    {
        return ['homepage_sections' => $this->copyTable('homepage_sections', $context)];
    }

    /** @return array<string, int> */
    public function cloneHeroSliders(array &$context): array
    {
        return ['hero_sliders' => $this->copyTable('hero_sliders', $context)];
    }

    /** @return array<string, int> */
    public function clonePagesAndBlocks(array &$context): array
    {
        $pages = $this->copyTable('pages', $context);
        $blocks = $this->copyTable('page_blocks', $context, function (array $data, array $source, array &$context): array {
            $data['page_id'] = $this->mappedIdOrNull($context, 'pages', $source['page_id'] ?? null);

            return $data;
        });

        return ['pages' => $pages, 'page_blocks' => $blocks];
    }

    /** @return array<string, int> */
    public function cloneServices(array &$context): array
    {
        return ['services' => $this->copyTable('services', $context)];
    }

    /** @return array<string, int> */
    public function cloneGallery(array &$context): array
    {
        return ['galleries' => $this->copyTable('galleries', $context)];
    }

    /** @return array<string, int> */
    public function cloneTestimonials(array &$context): array
    {
        return ['testimonials' => $this->copyTable('testimonials', $context)];
    }

    /** @return array<string, int> */
    public function cloneFaqs(array &$context): array
    {
        return ['faqs' => $this->copyTable('faqs', $context)];
    }

    /** @return array<string, int> */
    public function cloneBlog(array &$context): array
    {
        $categories = $this->copyTable('blog_categories', $context);
        $blogs = $this->copyTable('blogs', $context, function (array $data, array $source, array &$context): array {
            $data['blog_category_id'] = $this->mappedIdOrNull($context, 'blog_categories', $source['blog_category_id'] ?? null);

            return $data;
        });

        return ['blog_categories' => $categories, 'blogs' => $blogs];
    }

    /** @return array<string, int> */
    public function cloneSeo(array &$context): array
    {
        $pages = $this->copyTable('seo_pages', $context, function (array $data, array $source, array &$context): array {
            $type = (string) ($source['page_type'] ?? '');
            $relatedId = $source['related_id'] ?? null;
            $table = $this->seoRelatedTable($type);

            if ($relatedId && $table) {
                $mappedId = $this->mappedId($context, $table, $relatedId);
                $data['related_id'] = $mappedId;

                $newSlug = $mappedId ? ($context['slug_maps'][$table][(int) $relatedId] ?? null) : null;
                if ($newSlug) {
                    $data['route_path'] = $this->seoRoutePath($type, $newSlug, $source['route_path'] ?? null);
                }
            }

            return $data;
        });
        $schema = $this->copyTable('schema_markups', $context);

        return ['seo_pages' => $pages, 'schema_markups' => $schema];
    }

    /** @return array<string, int> */
    public function cloneMedia(array &$context): array
    {
        if (($context['media_mode'] ?? 'reuse') === 'duplicate') {
            $context['messages'][] = 'Media duplicate mode copied media database records and reused existing physical files.';
        }

        return ['media_files' => $this->copyTable('media_files', $context)];
    }

    public function clearTargetModuleData(string $module, int $targetTenantId): int
    {
        $deleted = 0;

        foreach (self::CLEAR_TABLES[$module] ?? [] as $table) {
            if (! $this->tableIsTenantAware($table)) {
                continue;
            }

            $query = DB::table($table)->where('tenant_id', $targetTenantId);
            if (Schema::hasColumn($table, 'deleted_at')) {
                $updates = ['deleted_at' => now()];
                if (Schema::hasColumn($table, 'updated_at')) {
                    $updates['updated_at'] = now();
                }

                $deleted += (clone $query)->whereNull('deleted_at')->update($updates);
                continue;
            }

            $deleted += $query->delete();
        }

        return $deleted;
    }

    public function replaceTenantId(array $data, int $targetTenantId): array
    {
        if (array_key_exists('tenant_id', $data)) {
            $data['tenant_id'] = $targetTenantId;
        }

        return $data;
    }

    public function mapOldIdToNewId(array &$context, string $table, int|string|null $oldId, int|string|null $newId): void
    {
        if (! $oldId || ! $newId) {
            return;
        }

        $context['maps'][$table][(int) $oldId] = (int) $newId;
    }

    public function safeCopyRecord(
        string $table,
        array|object $record,
        int $targetTenantId,
        array &$context,
        ?callable $mutator = null,
    ): ?int {
        if (! $this->tableIsTenantAware($table)) {
            $context['messages'][] = "Skipped {$table}: the table is not available or is not tenant-aware.";

            return null;
        }

        $source = (array) $record;
        $oldId = $source['id'] ?? null;
        $data = $source;
        unset($data['id']);

        $data = $this->replaceTenantId($data, $targetTenantId);

        if (Schema::hasColumn($table, 'deleted_at')) {
            $data['deleted_at'] = null;
        }
        if (Schema::hasColumn($table, 'created_at')) {
            $data['created_at'] = now();
        }
        if (Schema::hasColumn($table, 'updated_at')) {
            $data['updated_at'] = now();
        }
        if (Schema::hasColumn($table, 'slug') && isset($data['slug'])) {
            $data['slug'] = $this->uniqueColumnValue($table, 'slug', $data['slug'], $targetTenantId);
        }

        if ($mutator) {
            $data = $mutator($data, $source, $context);
            if ($data === null) {
                return null;
            }
        }

        $newId = (int) DB::table($table)->insertGetId($data);
        $this->mapOldIdToNewId($context, $table, $oldId, $newId);

        if (isset($source['slug'], $data['slug'])) {
            $context['slug_maps'][$table][(int) $oldId] = (string) $data['slug'];
        }

        return $newId;
    }

    private function copyTable(string $table, array &$context, ?callable $mutator = null): int
    {
        if (! $this->tableIsTenantAware($table)) {
            $context['messages'][] = "Skipped {$table}: the table is not available or is not tenant-aware.";

            return 0;
        }

        if (($context['mode'] ?? 'replace') === 'append'
            && in_array($table, self::SINGLETON_TABLES, true)
            && $this->countForTable($table, $context['target_tenant_id']) > 0) {
            $context['messages'][] = "Skipped {$table} in append mode because the target already has settings.";

            return 0;
        }

        $count = 0;
        foreach ($this->tenantRows($table, $context['source_tenant_id']) as $row) {
            if ($this->safeCopyRecord($table, $row, $context['target_tenant_id'], $context, $mutator)) {
                $count++;
            }
        }

        return $count;
    }

    private function countForTable(string $table, int $tenantId): int
    {
        if (! $this->tableIsTenantAware($table)) {
            return 0;
        }

        return $this->tenantQuery($table, $tenantId)->count();
    }

    private function tenantRows(string $table, int $tenantId): iterable
    {
        if (! $this->tableIsTenantAware($table)) {
            return [];
        }

        return $this->tenantQuery($table, $tenantId)
            ->orderBy('id')
            ->get();
    }

    private function tenantQuery(string $table, int $tenantId): \Illuminate\Database\Query\Builder
    {
        $query = DB::table($table)->where('tenant_id', $tenantId);

        if (Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $query;
    }

    private function tableIsTenantAware(string $table): bool
    {
        return Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id');
    }

    /**
     * @param array<int, string> $modules
     * @return array<int, string>
     */
    private function normalizeModules(array $modules): array
    {
        $allowed = array_keys($this->getCloneableModules());
        $order = array_flip(self::CLONE_ORDER);

        return collect($modules)
            ->map(fn (mixed $module) => (string) $module)
            ->unique()
            ->filter(fn (string $module) => in_array($module, $allowed, true))
            ->sortBy(fn (string $module) => $order[$module] ?? 999)
            ->values()
            ->all();
    }

    /**
     * @param array<int, string> $modules
     * @return array<string, string>
     */
    private function moduleLabels(array $modules): array
    {
        return collect($modules)
            ->mapWithKeys(fn (string $module) => [$module => self::MODULES[$module]['label']])
            ->all();
    }

    /**
     * @param array<int, string> $modules
     * @return array<int, string>
     */
    private function previewWarnings(array $modules, string $mode): array
    {
        $warnings = [];

        if ($mode === 'replace') {
            $warnings[] = 'Replace mode can remove existing target tenant content for selected modules.';
        }

        if (array_intersect($modules, ['pages', 'blog', 'services'])) {
            $warnings[] = 'Slug fields may receive a target-specific suffix when existing records already use the same slug.';
        }

        return $warnings;
    }

    private function normalizeMode(string $mode): string
    {
        return in_array($mode, ['replace', 'append'], true) ? $mode : 'replace';
    }

    private function normalizeMediaMode(string $mediaMode): string
    {
        return in_array($mediaMode, ['reuse', 'duplicate'], true) ? $mediaMode : 'reuse';
    }

    private function guardClone(Tenant $sourceTenant, Tenant $targetTenant, ?TenantTemplate $template = null): void
    {
        if ($sourceTenant->trashed()) {
            throw new RuntimeException('The source tenant has been deleted.');
        }

        if ($targetTenant->trashed()) {
            throw new RuntimeException('The target tenant has been deleted.');
        }

        if ($sourceTenant->id === $targetTenant->id) {
            throw new RuntimeException('The source tenant and target tenant must be different.');
        }

        if ($template && ! $template->status) {
            throw new RuntimeException('The selected template is inactive.');
        }
    }

    private function mappedId(array $context, string $table, int|string|null $oldId): ?int
    {
        if (! $oldId) {
            return null;
        }

        return $context['maps'][$table][(int) $oldId] ?? null;
    }

    private function mappedIdOrNull(array $context, string $table, int|string|null $oldId): ?int
    {
        return $this->mappedId($context, $table, $oldId);
    }

    private function uniqueColumnValue(string $table, string $column, mixed $value, int $targetTenantId): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $base = Str::slug($value) ?: 'item';
        if (! $this->columnValueExists($table, $column, $base)) {
            return $base;
        }

        $tenantSlug = Tenant::withTrashed()->whereKey($targetTenantId)->value('slug') ?: "tenant-{$targetTenantId}";
        $suffix = '-'.$tenantSlug;
        $candidate = Str::limit($base, max(1, 255 - strlen($suffix)), '').$suffix;

        if (! $this->columnValueExists($table, $column, $candidate)) {
            return $candidate;
        }

        for ($i = 2; $i < 10000; $i++) {
            $suffix = "-{$tenantSlug}-{$i}";
            $candidate = Str::limit($base, max(1, 255 - strlen($suffix)), '').$suffix;

            if (! $this->columnValueExists($table, $column, $candidate)) {
                return $candidate;
            }
        }

        return Str::uuid()->toString();
    }

    private function columnValueExists(string $table, string $column, string $value): bool
    {
        return DB::table($table)->where($column, $value)->exists();
    }

    private function seoRelatedTable(string $type): ?string
    {
        return match ($type) {
            'page' => 'pages',
            'blog' => 'blogs',
            'blog_category' => 'blog_categories',
            'service' => 'services',
            'gallery' => 'galleries',
            default => null,
        };
    }

    private function seoRoutePath(string $type, string $slug, mixed $fallback): ?string
    {
        return match ($type) {
            'page' => '/'.$slug,
            'blog' => '/blog/'.$slug,
            'blog_category' => '/blog?category='.rawurlencode($slug),
            default => $fallback ? (string) $fallback : null,
        };
    }

    /**
     * @param array<int, string> $modules
     */
    private function forgetTargetCaches(array $modules, int $targetTenantId): void
    {
        if (! in_array('menus', $modules, true)) {
            return;
        }

        foreach (['header', 'footer', 'sidebar'] as $location) {
            Cache::forget("frontend.menu.{$targetTenantId}.{$location}");
        }
    }

    private function logUrl(TenantCloneLog $log): ?string
    {
        try {
            return route('admin.tenant-cloner.logs.show', $log, false);
        } catch (Throwable) {
            return null;
        }
    }
}
