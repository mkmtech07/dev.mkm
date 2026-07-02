<?php

namespace App\Services;

use App\Models\RestoreLog;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

class ContentRestoreService
{
    public const DISK = 'local';

    public const DIRECTORY = 'imports';

    /** @var array<string, array{label: string, tables: array<int, string>, method: string}> */
    private const MODULES = [
        'website_settings' => [
            'label' => 'Website Settings',
            'tables' => ['website_settings'],
            'method' => 'restoreWebsiteSettings',
        ],
        'theme_settings' => [
            'label' => 'Theme Settings',
            'tables' => ['theme_settings'],
            'method' => 'restoreThemeSettings',
        ],
        'media_files' => [
            'label' => 'Media Files',
            'tables' => ['media_files'],
            'method' => 'restoreMediaFiles',
        ],
        'homepage_sections' => [
            'label' => 'Homepage Sections',
            'tables' => ['homepage_sections'],
            'method' => 'restoreHomepageSections',
        ],
        'hero_sliders' => [
            'label' => 'Hero Sliders',
            'tables' => ['hero_sliders'],
            'method' => 'restoreHeroSliders',
        ],
        'pages' => [
            'label' => 'Pages and Page Blocks',
            'tables' => ['pages', 'page_blocks'],
            'method' => 'restorePagesAndBlocks',
        ],
        'services' => [
            'label' => 'Services',
            'tables' => ['services'],
            'method' => 'restoreServices',
        ],
        'gallery' => [
            'label' => 'Gallery',
            'tables' => ['galleries'],
            'method' => 'restoreGallery',
        ],
        'testimonials' => [
            'label' => 'Testimonials',
            'tables' => ['testimonials'],
            'method' => 'restoreTestimonials',
        ],
        'faqs' => [
            'label' => 'FAQ',
            'tables' => ['faqs'],
            'method' => 'restoreFaqs',
        ],
        'blog' => [
            'label' => 'Blog Categories and Posts',
            'tables' => ['blog_categories', 'blogs'],
            'method' => 'restoreBlog',
        ],
        'menus' => [
            'label' => 'Menus and Menu Items',
            'tables' => ['menus', 'menu_items'],
            'method' => 'restoreMenus',
        ],
        'footer' => [
            'label' => 'Footer Builder',
            'tables' => ['footer_settings', 'footer_sections', 'footer_links', 'footer_social_links'],
            'method' => 'restoreFooter',
        ],
        'seo' => [
            'label' => 'SEO Pages and Schema Markups',
            'tables' => ['seo_pages', 'schema_markups'],
            'method' => 'restoreSeo',
        ],
    ];

    /** @var array<int, string> */
    private const RESTORE_ORDER = [
        'website_settings',
        'theme_settings',
        'media_files',
        'homepage_sections',
        'hero_sliders',
        'pages',
        'services',
        'gallery',
        'testimonials',
        'faqs',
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
        'faqs' => ['faqs'],
        'blog' => ['blogs', 'blog_categories'],
        'menus' => ['menu_items', 'menus'],
        'footer' => ['footer_links', 'footer_social_links', 'footer_sections', 'footer_settings'],
        'seo' => ['schema_markups', 'seo_pages'],
    ];

    /** @var array<string, string> */
    private const MODULE_ALIASES = [
        'menu_items' => 'menus',
        'menu_builder' => 'menus',
        'footer_settings' => 'footer',
        'footer_sections' => 'footer',
        'footer_links' => 'footer',
        'footer_social_links' => 'footer',
        'page_blocks' => 'pages',
        'pages_and_blocks' => 'pages',
        'galleries' => 'gallery',
        'faq' => 'faqs',
        'blog_categories' => 'blog',
        'blogs' => 'blog',
        'blog_posts' => 'blog',
        'seo_pages' => 'seo',
        'schema_markups' => 'seo',
        'media' => 'media_files',
        'media_library' => 'media_files',
    ];

    /** @var array<string, string> */
    private const TABLE_ALIASES = [
        'gallery' => 'galleries',
        'blog_posts' => 'blogs',
    ];

    /** @var array<int, string> */
    private const SINGLETON_TABLES = [
        'website_settings',
        'theme_settings',
        'footer_settings',
    ];

    /** @var array<int, string> */
    private const BLOCKED_TABLES = [
        'users',
        'roles',
        'permissions',
        'permission_role',
        'role_user',
        'activity_logs',
        'admin_notifications',
        'backup_records',
        'mail_settings',
        'email_templates',
        'email_automation_settings',
        'mail_logs',
        'contact_messages',
        'leads',
        'lead_notes',
        'newsletter_subscribers',
        'visitor_sessions',
        'page_views',
        'subscription_plans',
        'tenant_subscriptions',
        'tenant_payments',
        'tenant_invoices',
        'tenant_templates',
        'tenant_clone_logs',
        'restore_logs',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
    ];

    /** @var array<int, string> */
    private const ALLOWED_MEDIA_EXTENSIONS = [
        'jpg',
        'jpeg',
        'png',
        'webp',
        'gif',
        'svg',
        'pdf',
        'doc',
        'docx',
        'xls',
        'xlsx',
        'txt',
        'csv',
    ];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly AdminNotificationService $notifications,
        private readonly TenantManager $tenants,
    ) {
    }

    /**
     * @return array<string, array{key: string, label: string, tables: array<int, string>}>
     */
    public function getImportableModules(): array
    {
        $modules = [];

        foreach (self::MODULES as $key => $module) {
            $tablesReady = collect($module['tables'])->every(fn (string $table) => $this->tableExists($table));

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

    /**
     * @return array{file_name: string, file_type: string, file_size: int}
     */
    public function validateImportFile(UploadedFile|string $file): array
    {
        [$path, $fileName, $extension, $size] = $this->fileInfo($file);

        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The import file could not be read.');
        }

        if (! in_array($extension, ['json', 'zip'], true)) {
            throw new RuntimeException('Only JSON and ZIP import files are supported.');
        }

        if ($size <= 0 || $size > 51200 * 1024) {
            throw new RuntimeException('The import file is empty or larger than the 50 MB limit.');
        }

        if ($extension === 'zip' && ! class_exists(ZipArchive::class)) {
            throw new RuntimeException('ZIP support is unavailable. Enable the PHP zip extension before importing ZIP files.');
        }

        return [
            'file_name' => $fileName,
            'file_type' => $extension,
            'file_size' => $size,
        ];
    }

    /** @return array<string, mixed> */
    public function parseImportFile(UploadedFile|string $file): array
    {
        [$path, $fileName, $extension] = $this->fileInfo($file);
        $this->validateImportFile($file);

        if ($extension === 'json') {
            $payload = $this->decodeJson((string) File::get($path));

            return $this->normalizeImportPayload($payload, [
                'type' => 'json',
                'path' => $path,
                'file_name' => $fileName,
            ]);
        }

        return $this->parseZipImport($path, $fileName);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, string> $modules
     * @return array<string, mixed>
     */
    public function previewRestore(array $data, array $modules, int|string|null $tenantId = null): array
    {
        $data = $this->ensureNormalized($data);
        $selectedModules = $this->normalizeModules($modules);
        $targetTenantId = $this->resolveTargetTenantId($tenantId);
        $selected = $this->moduleLabels($selectedModules);
        $fileCounts = [];
        $targetCounts = [];
        $modulesFound = [];
        $modulesNotFound = [];
        $skippedModules = [];

        foreach ($selectedModules as $module) {
            if (! $this->moduleExists($module)) {
                $skippedModules[$module] = 'One or more required tables are not available.';
                continue;
            }

            $tableCounts = [];
            $targetTableCounts = [];
            $total = 0;
            $targetTotal = 0;
            $found = false;

            foreach (self::MODULES[$module]['tables'] as $table) {
                $count = count($this->tableRows($data, $table));
                $tableCounts[$table] = $count;
                $total += $count;
                $found = $found || array_key_exists($table, $data['tables']);

                $targetCount = $this->targetRecordCount($table, $targetTenantId);
                $targetTableCounts[$table] = $targetCount;
                $targetTotal += $targetCount;
            }

            $fileCounts[$module] = [
                'label' => self::MODULES[$module]['label'],
                'tables' => $tableCounts,
                'total' => $total,
            ];
            $targetCounts[$module] = [
                'label' => self::MODULES[$module]['label'],
                'tables' => $targetTableCounts,
                'total' => $targetTotal,
            ];

            if ($found) {
                $modulesFound[$module] = self::MODULES[$module]['label'];
            } else {
                $modulesNotFound[$module] = self::MODULES[$module]['label'];
            }
        }

        return [
            'meta' => $data['meta'],
            'source' => $data['source'],
            'selected_modules' => $selected,
            'modules_found' => $modulesFound,
            'modules_not_found' => $modulesNotFound,
            'file_counts' => $fileCounts,
            'target_counts' => $targetCounts,
            'skipped_modules' => $skippedModules + ($data['skipped_tables'] ?? []),
            'found_tables' => array_keys($data['tables']),
            'warnings' => $this->previewWarnings($selectedModules),
            'target_tenant_id' => $targetTenantId,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, string> $modules
     */
    public function restoreContent(
        array $data,
        array $modules,
        int|string|null $tenantId = null,
        string $mode = RestoreLog::MODE_APPEND,
        ?RestoreLog $log = null,
    ): RestoreLog {
        $data = $this->ensureNormalized($data);
        $selectedModules = $this->normalizeModules($modules);
        $mode = in_array($mode, [RestoreLog::MODE_APPEND, RestoreLog::MODE_REPLACE], true)
            ? $mode
            : RestoreLog::MODE_APPEND;
        $targetTenantId = $this->resolveTargetTenantId($tenantId);

        if ($selectedModules === []) {
            throw new RuntimeException('Select at least one importable module.');
        }

        $log ??= $this->createRestoreLog([
            'restore_type' => RestoreLog::TYPE_CONTENT_IMPORT,
            'mode' => $mode,
            'target_tenant_id' => $targetTenantId,
            'selected_modules' => $selectedModules,
            'created_by' => Auth::id(),
        ]);

        $this->updateRestoreLog($log, [
            'status' => RestoreLog::STATUS_PROCESSING,
            'mode' => $mode,
            'target_tenant_id' => $targetTenantId,
            'selected_modules' => $selectedModules,
            'message' => 'Restore started.',
            'started_at' => now(),
            'completed_at' => null,
        ]);

        $this->logger->log(
            'restore_started',
            'restore',
            'Started safe content restore.',
            $log->fresh(),
            null,
            ['modules' => $selectedModules, 'mode' => $mode, 'target_tenant_id' => $targetTenantId],
        );

        try {
            [$counts, $skipped, $messages] = DB::transaction(function () use ($data, $selectedModules, $mode, $targetTenantId): array {
                $context = [
                    'data' => $data,
                    'mode' => $mode,
                    'target_tenant_id' => $targetTenantId,
                    'maps' => [],
                    'slug_maps' => [],
                    'messages' => [],
                    'skipped' => [],
                ];

                if ($mode === RestoreLog::MODE_REPLACE) {
                    foreach (array_reverse($selectedModules) as $module) {
                        $deleted = $this->clearTargetModuleData($module, $targetTenantId);
                        if ($deleted > 0) {
                            $context['messages'][] = "Cleared {$deleted} existing {$this->moduleLabel($module)} records.";
                        }
                    }
                }

                $counts = [];
                foreach ($selectedModules as $module) {
                    if (! $this->moduleExists($module)) {
                        $context['skipped'][$module] = 'Module tables are not available.';
                        continue;
                    }

                    $method = self::MODULES[$module]['method'];
                    $counts[$module] = $this->{$method}($context);
                }

                return [$counts, $context['skipped'], $context['messages']];
            });

            $this->forgetCaches($selectedModules, $targetTenantId);
            $this->updateRestoreLog($log, [
                'status' => RestoreLog::STATUS_COMPLETED,
                'restored_counts' => $counts,
                'skipped_modules' => $skipped,
                'message' => $messages === [] ? 'Restore completed successfully.' : implode(' ', array_unique($messages)),
                'completed_at' => now(),
            ]);

            $this->logger->log(
                'restore_completed',
                'restore',
                'Completed safe content restore.',
                $log->fresh(),
                null,
                ['counts' => $counts, 'skipped' => $skipped],
            );
            $this->notifications->notifyAllAdmins(
                'Restore completed',
                'Safe content import completed successfully.',
                'success',
                'restore',
                $this->logUrl($log),
                ['restore_log_id' => $log->id, 'status' => RestoreLog::STATUS_COMPLETED],
            );
        } catch (Throwable $exception) {
            $message = Str::limit(strip_tags($exception->getMessage()), 1000, '');
            Log::warning('Content restore failed.', [
                'restore_log_id' => $log->id,
                'exception' => $exception::class,
            ]);
            $this->updateRestoreLog($log, [
                'status' => RestoreLog::STATUS_FAILED,
                'message' => $message ?: 'The content restore failed.',
                'completed_at' => now(),
            ]);
            $this->logger->log(
                'restore_failed',
                'restore',
                'Safe content restore failed.',
                $log->fresh(),
                null,
                ['message' => $message],
                'failed',
            );
            $this->notifications->notifyAllAdmins(
                'Restore failed',
                'Safe content import failed. Review the restore log.',
                'danger',
                'restore',
                $this->logUrl($log),
                ['restore_log_id' => $log->id, 'status' => RestoreLog::STATUS_FAILED],
            );
        }

        return $log->fresh(['targetTenant', 'creator']);
    }

    /** @return array<string, int> */
    public function restoreWebsiteSettings(array &$context): array
    {
        return ['website_settings' => $this->copyTable('website_settings', $context)];
    }

    /** @return array<string, int> */
    public function restoreThemeSettings(array &$context): array
    {
        return ['theme_settings' => $this->copyTable('theme_settings', $context)];
    }

    /** @return array<string, int> */
    public function restoreMenus(array &$context): array
    {
        $menus = $this->copyTable('menus', $context);
        $items = 0;
        $sourceItems = $this->tableRows($context['data'], 'menu_items');

        foreach ($sourceItems as $item) {
            $newId = $this->safeInsertOrUpdate('menu_items', $item, $context, function (array $data, array $source, array &$context): ?array {
                $menuId = $this->mappedId($context, 'menus', $source['menu_id'] ?? null);
                if (! $menuId) {
                    $context['skipped']['menu_items'] = 'Skipped menu items whose parent menu was not imported.';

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
                $items++;
            }
        }

        foreach ($sourceItems as $item) {
            $newItemId = $this->mappedId($context, 'menu_items', $item['id'] ?? null);
            $newParentId = $this->mappedId($context, 'menu_items', $item['parent_id'] ?? null);

            if ($newItemId && $newParentId) {
                DB::table('menu_items')->where('id', $newItemId)->update([
                    'parent_id' => $newParentId,
                    'updated_at' => now(),
                ]);
            }
        }

        return ['menus' => $menus, 'menu_items' => $items];
    }

    /** @return array<string, int> */
    public function restoreFooter(array &$context): array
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
    public function restoreHomepageSections(array &$context): array
    {
        return ['homepage_sections' => $this->copyTable('homepage_sections', $context)];
    }

    /** @return array<string, int> */
    public function restoreHeroSliders(array &$context): array
    {
        return ['hero_sliders' => $this->copyTable('hero_sliders', $context)];
    }

    /** @return array<string, int> */
    public function restorePagesAndBlocks(array &$context): array
    {
        $pages = $this->copyTable('pages', $context);
        $blocks = $this->copyTable('page_blocks', $context, function (array $data, array $source, array &$context): ?array {
            $pageId = $this->mappedIdOrNull($context, 'pages', $source['page_id'] ?? null);
            if (($source['page_id'] ?? null) && ! $pageId) {
                $context['skipped']['page_blocks'] = 'Skipped page blocks whose parent page was not imported.';

                return null;
            }

            $data['page_id'] = $pageId;

            return $data;
        });

        return ['pages' => $pages, 'page_blocks' => $blocks];
    }

    /** @return array<string, int> */
    public function restoreServices(array &$context): array
    {
        return ['services' => $this->copyTable('services', $context)];
    }

    /** @return array<string, int> */
    public function restoreGallery(array &$context): array
    {
        return ['galleries' => $this->copyTable('galleries', $context)];
    }

    /** @return array<string, int> */
    public function restoreTestimonials(array &$context): array
    {
        return ['testimonials' => $this->copyTable('testimonials', $context)];
    }

    /** @return array<string, int> */
    public function restoreFaqs(array &$context): array
    {
        return ['faqs' => $this->copyTable('faqs', $context)];
    }

    /** @return array<string, int> */
    public function restoreBlog(array &$context): array
    {
        $categories = $this->copyTable('blog_categories', $context);
        $blogs = $this->copyTable('blogs', $context, function (array $data, array $source, array &$context): array {
            $data['blog_category_id'] = $this->mappedIdOrNull($context, 'blog_categories', $source['blog_category_id'] ?? null);
            if (array_key_exists('views', $data)) {
                $data['views'] = 0;
            }

            return $data;
        });

        return ['blog_categories' => $categories, 'blogs' => $blogs];
    }

    /** @return array<string, int> */
    public function restoreSeo(array &$context): array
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
    public function restoreMediaFiles(array &$context): array
    {
        $extracted = $this->extractMediaFiles($context);
        $records = $this->copyTable('media_files', $context, function (array $data): ?array {
            $filePath = $this->safeMediaFilePath($data['file_path'] ?? null);
            if (! $filePath) {
                return null;
            }

            $data['file_path'] = $filePath;
            $data['uploaded_by'] = Auth::id();
            if (array_key_exists('file_url', $data)) {
                $data['file_url'] = Storage::disk('media_library')->url($filePath);
            }

            return $data;
        });

        return ['media_files' => $records, 'media_files_extracted' => $extracted];
    }

    public function moduleExists(string $module): bool
    {
        $module = $this->canonicalModuleKey($module);

        if (! $module || ! isset(self::MODULES[$module])) {
            return false;
        }

        return collect(self::MODULES[$module]['tables'])->every(fn (string $table) => $this->tableExists($table));
    }

    public function tableExists(string $table): bool
    {
        return Schema::hasTable($table);
    }

    public function clearTargetModuleData(string $module, int|string|null $targetTenantId = null): int
    {
        $module = $this->canonicalModuleKey($module);
        if (! $module) {
            return 0;
        }

        $deleted = 0;
        foreach (self::CLEAR_TABLES[$module] ?? [] as $table) {
            if (! $this->tableExists($table)) {
                continue;
            }

            $query = $this->targetQuery($table, $targetTenantId, includeDeleted: false);
            if (Schema::hasColumn($table, 'deleted_at')) {
                $updates = ['deleted_at' => now()];
                if (Schema::hasColumn($table, 'updated_at')) {
                    $updates['updated_at'] = now();
                }

                $deleted += (clone $query)->update($updates);
                continue;
            }

            $deleted += $query->delete();
        }

        return $deleted;
    }

    public function mapOldIdToNewId(array &$context, string $table, int|string|null $oldId, int|string|null $newId): void
    {
        if (! $oldId || ! $newId) {
            return;
        }

        $context['maps'][$table][(int) $oldId] = (int) $newId;
    }

    public function createRestoreLog(array $attributes): RestoreLog
    {
        return RestoreLog::query()->create([
            'restore_type' => RestoreLog::TYPE_CONTENT_IMPORT,
            'status' => RestoreLog::STATUS_PENDING,
            'created_by' => Auth::id(),
            ...$attributes,
        ]);
    }

    public function updateRestoreLog(RestoreLog $log, array $attributes): RestoreLog
    {
        $log->update($attributes);

        return $log->fresh();
    }

    /**
     * @param array<int, string> $modules
     * @return array<int, string>
     */
    public function normalizeModules(array $modules): array
    {
        $allowed = array_keys($this->getImportableModules());
        $order = array_flip(self::RESTORE_ORDER);

        return collect($modules)
            ->map(fn (mixed $module) => $this->canonicalModuleKey((string) $module))
            ->filter()
            ->unique()
            ->filter(fn (string $module) => in_array($module, $allowed, true))
            ->sortBy(fn (string $module) => $order[$module] ?? 999)
            ->values()
            ->all();
    }

    public function moduleLabel(string $module): string
    {
        $module = $this->canonicalModuleKey($module);

        return $module && isset(self::MODULES[$module])
            ? self::MODULES[$module]['label']
            : RestoreLog::label($module);
    }

    /**
     * @param array<int, string> $modules
     * @return array<string, string>
     */
    public function moduleLabels(array $modules): array
    {
        return collect($this->normalizeModules($modules))
            ->mapWithKeys(fn (string $module) => [$module => $this->moduleLabel($module)])
            ->all();
    }

    public function targetTenantId(int|string|null $tenantId = null): ?int
    {
        return $this->resolveTargetTenantId($tenantId);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    public function safeInsertOrUpdate(
        string $table,
        array|object $record,
        array &$context,
        ?callable $mutator = null,
    ): ?int {
        if (! $this->tableExists($table)) {
            $context['skipped'][$table] = "Skipped {$table}: the table is not available.";

            return null;
        }

        $source = (array) $record;
        $oldId = $source['id'] ?? null;
        $data = $source;
        unset($data['id']);

        $targetTenantId = $context['target_tenant_id'] ?? null;
        if (Schema::hasColumn($table, 'tenant_id')) {
            if ($targetTenantId) {
                $data['tenant_id'] = $targetTenantId;
            } else {
                unset($data['tenant_id']);
            }
        }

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

        $data = $this->filterWritableData($table, $data);
        if ($data === []) {
            return null;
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
        if (! $this->tableExists($table)) {
            $context['skipped'][$table] = "Skipped {$table}: the table is not available.";

            return 0;
        }

        if (! array_key_exists($table, $context['data']['tables'])) {
            $context['skipped'][$table] = "Skipped {$table}: no records were found in the import file.";

            return 0;
        }

        if (($context['mode'] ?? RestoreLog::MODE_APPEND) === RestoreLog::MODE_APPEND
            && in_array($table, self::SINGLETON_TABLES, true)
            && $this->targetRecordCount($table, $context['target_tenant_id'] ?? null) > 0) {
            $context['skipped'][$table] = "Skipped {$table} in append mode because the target already has settings.";

            return 0;
        }

        $count = 0;
        foreach ($this->tableRows($context['data'], $table) as $row) {
            if ($this->safeInsertOrUpdate($table, $row, $context, $mutator)) {
                $count++;
            }
        }

        return $count;
    }

    /** @return array<string, mixed> */
    private function parseZipImport(string $path, string $fileName): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The ZIP import file could not be opened.');
        }

        try {
            $candidates = $this->jsonCandidates($zip);

            foreach ($candidates as $candidate) {
                $contents = $zip->getFromName($candidate);
                if (! is_string($contents) || trim($contents) === '') {
                    continue;
                }

                try {
                    $normalized = $this->normalizeImportPayload($this->decodeJson($contents), [
                        'type' => 'zip',
                        'path' => $path,
                        'file_name' => $fileName,
                        'json_path' => $candidate,
                    ]);
                } catch (Throwable) {
                    continue;
                }

                if (($normalized['tables'] ?? []) !== []) {
                    return $normalized;
                }
            }
        } finally {
            $zip->close();
        }

        throw new RuntimeException('The ZIP file does not contain a supported JSON content export.');
    }

    /** @return array<int, string> */
    private function jsonCandidates(ZipArchive $zip): array
    {
        $preferred = [
            'content/content-export.json',
            'content-export.json',
            'database/database-export.json',
        ];
        $candidates = [];

        foreach ($preferred as $name) {
            if ($zip->locateName($name, ZipArchive::FL_NODIR) !== false || $zip->locateName($name) !== false) {
                $candidates[] = $name;
            }
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if ($this->safeArchivePath($name) && str_ends_with(strtolower($name), '.json')) {
                $candidates[] = $name;
            }
        }

        return array_values(array_unique($candidates));
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $source
     * @return array<string, mixed>
     */
    private function normalizeImportPayload(array $payload, array $source = []): array
    {
        $tables = [];
        $skipped = [];

        if (isset($payload['modules']) && is_array($payload['modules'])) {
            foreach ($payload['modules'] as $key => $rows) {
                $this->collectImportRows((string) $key, $rows, $tables, $skipped);
            }
        }

        if (isset($payload['tables']) && is_array($payload['tables'])) {
            foreach ($payload['tables'] as $key => $rows) {
                $this->collectImportRows((string) $key, $rows, $tables, $skipped);
            }
        }

        if ($tables === []) {
            foreach ($payload as $key => $rows) {
                if (! is_string($key) || in_array($key, ['export_version', 'cms', 'exported_at', 'generated_at', 'database_driver'], true)) {
                    continue;
                }
                $this->collectImportRows($key, $rows, $tables, $skipped);
            }
        }

        $foundModules = collect(array_keys($tables))
            ->map(fn (string $table) => $this->tableModuleKey($table))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'meta' => [
                'export_version' => $payload['export_version'] ?? null,
                'cms' => $payload['cms'] ?? null,
                'exported_at' => $payload['exported_at'] ?? ($payload['generated_at'] ?? null),
                'database_driver' => $payload['database_driver'] ?? null,
            ],
            'source' => $source,
            'tables' => $tables,
            'found_modules' => $foundModules,
            'skipped_tables' => $skipped,
        ];
    }

    /**
     * @param array<string, array<int, array<string, mixed>>> $tables
     * @param array<string, string> $skipped
     */
    private function collectImportRows(string $key, mixed $rows, array &$tables, array &$skipped): void
    {
        $normalizedKey = $this->normalizeKey($key);

        if (is_array($rows) && ! array_is_list($rows) && ! $this->looksLikeRecord($rows)) {
            foreach ($rows as $nestedKey => $nestedRows) {
                if (is_string($nestedKey)) {
                    $this->collectImportRows($nestedKey, $nestedRows, $tables, $skipped);
                }
            }

            return;
        }

        $table = $this->canonicalTableKey($normalizedKey);
        if (! $table) {
            if (in_array($normalizedKey, self::BLOCKED_TABLES, true)) {
                $skipped[$normalizedKey] = 'Sensitive or private data is intentionally not importable.';
            }

            return;
        }

        $records = $this->normalizeRows($rows);
        if ($records === []) {
            $tables[$table] ??= [];

            return;
        }

        $tables[$table] = array_values(array_merge($tables[$table] ?? [], $records));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function normalizeRows(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        if (! array_is_list($rows)) {
            $rows = $this->looksLikeRecord($rows) ? [$rows] : [];
        }

        return collect($rows)
            ->map(fn (mixed $row) => is_object($row) ? (array) $row : $row)
            ->filter(fn (mixed $row) => is_array($row))
            ->map(fn (array $row) => collect($row)->map(fn (mixed $value) => is_object($value) ? (array) $value : $value)->all())
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function ensureNormalized(array $data): array
    {
        if (isset($data['tables']) && is_array($data['tables']) && isset($data['source'])) {
            return $data;
        }

        return $this->normalizeImportPayload($data);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<int, array<string, mixed>>
     */
    private function tableRows(array $data, string $table): array
    {
        $rows = $data['tables'][$table] ?? [];
        if (! is_array($rows)) {
            return [];
        }

        usort($rows, fn (array $left, array $right) => ((int) ($left['id'] ?? 0)) <=> ((int) ($right['id'] ?? 0)));

        return $rows;
    }

    private function targetRecordCount(string $table, int|string|null $targetTenantId): int
    {
        if (! $this->tableExists($table)) {
            return 0;
        }

        return $this->targetQuery($table, $targetTenantId)->count();
    }

    private function targetQuery(string $table, int|string|null $targetTenantId, bool $includeDeleted = false): \Illuminate\Database\Query\Builder
    {
        $query = DB::table($table);

        if ($targetTenantId && Schema::hasColumn($table, 'tenant_id')) {
            $query->where('tenant_id', (int) $targetTenantId);
        }

        if (! $includeDeleted && Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $query;
    }

    private function resolveTargetTenantId(int|string|null $tenantId = null): ?int
    {
        if (! Schema::hasTable('tenants')) {
            return null;
        }

        if ($tenantId && Tenant::query()->whereKey($tenantId)->exists()) {
            return (int) $tenantId;
        }

        return $this->tenants->selectedTenant()?->id
            ?? $this->tenants->defaultTenant()?->id;
    }

    /**
     * @return array<int, mixed>
     */
    private function fileInfo(UploadedFile|string $file): array
    {
        if ($file instanceof UploadedFile) {
            $path = (string) $file->getRealPath();
            $fileName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
            $extension = strtolower($file->getClientOriginalExtension());
            $size = (int) $file->getSize();

            return [$path, $fileName, $extension, $size];
        }

        $path = $file;
        $fileName = basename(str_replace('\\', '/', $file));
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $size = is_file($path) ? (int) filesize($path) : 0;

        return [$path, $fileName, $extension, $size];
    }

    /** @return array<string, mixed> */
    private function decodeJson(string $json): array
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new RuntimeException('The import JSON could not be parsed.');
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('The import JSON must contain an object.');
        }

        return $decoded;
    }

    private function canonicalModuleKey(string $module): ?string
    {
        $key = $this->normalizeKey($module);

        if (isset(self::MODULES[$key])) {
            return $key;
        }

        if (isset(self::MODULE_ALIASES[$key])) {
            return self::MODULE_ALIASES[$key];
        }

        return $this->tableModuleKey($key);
    }

    private function canonicalTableKey(string $key): ?string
    {
        $key = self::TABLE_ALIASES[$key] ?? $key;

        if (in_array($key, $this->safeTables(), true)) {
            return $key;
        }

        $module = $this->canonicalModuleKey($key);
        if ($module && count(self::MODULES[$module]['tables']) === 1) {
            return self::MODULES[$module]['tables'][0];
        }

        return null;
    }

    private function tableModuleKey(string $table): ?string
    {
        $table = self::TABLE_ALIASES[$table] ?? $table;

        foreach (self::MODULES as $module => $definition) {
            if (in_array($table, $definition['tables'], true)) {
                return $module;
            }
        }

        return null;
    }

    /** @return array<int, string> */
    private function safeTables(): array
    {
        static $tables = null;

        if ($tables === null) {
            $tables = collect(self::MODULES)
                ->flatMap(fn (array $module) => $module['tables'])
                ->unique()
                ->values()
                ->all();
        }

        return $tables;
    }

    private function normalizeKey(string $key): string
    {
        return Str::of($key)->lower()->replace(['-', ' '], '_')->toString();
    }

    private function looksLikeRecord(array $value): bool
    {
        return array_key_exists('id', $value)
            || array_key_exists('created_at', $value)
            || array_key_exists('updated_at', $value);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function filterWritableData(string $table, array $data): array
    {
        $columns = array_flip(Schema::getColumnListing($table));
        unset($columns['id']);

        $filtered = [];
        foreach ($data as $key => $value) {
            if (! array_key_exists($key, $columns) || $this->sensitiveColumn($key)) {
                continue;
            }

            if (is_array($value) || is_object($value)) {
                $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            }

            $filtered[$key] = $value;
        }

        return $filtered;
    }

    private function sensitiveColumn(string $column): bool
    {
        return (bool) preg_match('/(?:password|passwd|remember_token|api_?key|secret|credential|authorization|access_?token|refresh_?token|unsubscribe_token|smtp|mail_password|payment|card|token)/i', $column);
    }

    private function uniqueColumnValue(string $table, string $column, mixed $value, int|string|null $targetTenantId): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $base = Str::slug($value) ?: 'item';
        if (! $this->columnValueExists($table, $column, $base)) {
            return $base;
        }

        $tenantSlug = $targetTenantId && Schema::hasTable('tenants')
            ? (Tenant::withTrashed()->whereKey($targetTenantId)->value('slug') ?: "tenant-{$targetTenantId}")
            : 'import';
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
            'service' => '/services/'.$slug,
            default => $fallback ? (string) $fallback : null,
        };
    }

    /** @param array<int, string> $modules */
    private function previewWarnings(array $modules): array
    {
        $warnings = [
            'Only safe CMS content tables are importable. Users, roles, permissions, private logs, mail settings, leads, subscribers, analytics, and payments are skipped.',
        ];

        if (array_intersect($modules, ['pages', 'blog', 'services'])) {
            $warnings[] = 'Slug fields may receive a suffix when the target already uses the same slug.';
        }

        return $warnings;
    }

    private function extractMediaFiles(array &$context): int
    {
        $source = $context['data']['source'] ?? [];
        if (($source['type'] ?? null) !== 'zip' || empty($source['path']) || ! is_file((string) $source['path'])) {
            return 0;
        }

        $zip = new ZipArchive;
        if ($zip->open((string) $source['path']) !== true) {
            return 0;
        }

        $extracted = 0;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if (! $this->safeArchivePath($name) || str_ends_with($name, '/')) {
                    continue;
                }

                $contents = $zip->getFromIndex($i);
                if (! is_string($contents) || ! $this->safeMediaContents($name, $contents)) {
                    continue;
                }

                if (str_starts_with($name, 'uploads/media-library/')) {
                    $relative = 'media-library/'.ltrim(substr($name, strlen('uploads/media-library/')), '/');
                    if ($this->safeRelativePath($relative) && ! Storage::disk('media_library')->exists($relative)) {
                        Storage::disk('media_library')->put($relative, $contents);
                        $extracted++;
                    }
                    continue;
                }

                if (str_starts_with($name, 'uploads/storage/')) {
                    $relative = ltrim(substr($name, strlen('uploads/storage/')), '/');
                    if ($this->safeRelativePath($relative) && ! Storage::disk('public')->exists($relative)) {
                        Storage::disk('public')->put($relative, $contents);
                        $extracted++;
                    }
                    continue;
                }

                if (str_starts_with($name, 'uploads/public-assets/images/')) {
                    $relative = ltrim(substr($name, strlen('uploads/public-assets/images/')), '/');
                    if ($this->safeRelativePath($relative)) {
                        $destination = public_path('assets/images/'.$relative);
                        if (! File::exists($destination)) {
                            File::ensureDirectoryExists(dirname($destination));
                            File::put($destination, $contents);
                            $extracted++;
                        }
                    }
                }
            }
        } finally {
            $zip->close();
        }

        if ($extracted > 0) {
            $context['messages'][] = "Extracted {$extracted} safe media files from the ZIP archive.";
        }

        return $extracted;
    }

    private function safeMediaFilePath(mixed $path): ?string
    {
        $path = str_replace('\\', '/', trim((string) $path));
        $path = preg_replace('#^/?storage/#', '', $path) ?: $path;

        if (! $this->safeRelativePath($path)) {
            return null;
        }

        return $path;
    }

    private function safeArchivePath(string $path): bool
    {
        return $this->safeRelativePath($path)
            && ! str_starts_with($path, '/')
            && ! preg_match('/^[A-Za-z]:\//', $path);
    }

    private function safeRelativePath(string $path): bool
    {
        return $path !== ''
            && ! str_contains($path, "\0")
            && ! str_contains($path, '../')
            && ! str_contains($path, '..\\')
            && ! str_starts_with($path, '../')
            && ! str_starts_with($path, '..\\');
    }

    private function safeMediaContents(string $path, string $contents): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($extension, self::ALLOWED_MEDIA_EXTENSIONS, true)) {
            return false;
        }

        if ($extension === 'svg') {
            return ! preg_match('~<script|<foreignObject|\bon\w+\s*=|javascript:|<!ENTITY|<!DOCTYPE~i', $contents);
        }

        return true;
    }

    /** @param array<int, string> $modules */
    private function forgetCaches(array $modules, int|string|null $targetTenantId): void
    {
        if (in_array('menus', $modules, true)) {
            foreach (['header', 'footer', 'sidebar'] as $location) {
                Cache::forget('frontend.menu.'.($targetTenantId ?: 'global').'.'.$location);
            }
        }

        if (array_intersect($modules, ['seo', 'pages', 'blog', 'services'])) {
            Cache::forget('seo.sitemap.xml.tenant.'.($targetTenantId ?: 'global'));
        }
    }

    private function logUrl(RestoreLog $log): ?string
    {
        try {
            return route('admin.restore.logs.show', $log, false);
        } catch (Throwable) {
            return null;
        }
    }
}
