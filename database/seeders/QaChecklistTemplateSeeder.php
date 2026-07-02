<?php

namespace Database\Seeders;

use App\Models\QaChecklistTemplate;
use App\Services\QaChecklistService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QaChecklistTemplateSeeder extends Seeder
{
    public function run(): void
    {
        if (QaChecklistTemplate::query()->exists()) {
            return;
        }

        $service = app(QaChecklistService::class);
        $defaultItems = $service->getDefaultTemplateItems();

        $templates = [
            [
                'name' => 'Business Website Final QA',
                'project_type' => 'business_website',
                'description' => 'Complete final QA checklist for business websites before delivery.',
                'items' => $defaultItems,
            ],
            [
                'name' => 'CMS Website Final QA',
                'project_type' => 'cms_website',
                'description' => 'CMS-focused QA checklist covering admin, content, media, SEO, and delivery readiness.',
                'items' => array_values(array_merge($defaultItems, [
                    ['category' => 'CMS Checks', 'title' => 'Admin can create and edit pages', 'description' => null, 'priority' => 'high', 'sort_order' => 500, 'is_required' => true],
                    ['category' => 'CMS Checks', 'title' => 'Media Library upload and selection works', 'description' => null, 'priority' => 'high', 'sort_order' => 501, 'is_required' => true],
                    ['category' => 'CMS Checks', 'title' => 'Role-based admin access is verified', 'description' => null, 'priority' => 'critical', 'sort_order' => 502, 'is_required' => true],
                ])),
            ],
            [
                'name' => 'Landing Page QA',
                'project_type' => 'landing_page',
                'description' => 'Focused checklist for landing pages, forms, mobile layout, SEO, and final launch checks.',
                'items' => array_values(array_filter($defaultItems, fn (array $item) => in_array($item['category'], [
                    'Frontend Pages',
                    'Header / Footer',
                    'Forms / Leads',
                    'SEO',
                    'Responsive Design',
                    'Performance / Cache',
                    'Security Basics',
                    'Backup / Delivery',
                ], true))),
            ],
            [
                'name' => 'SEO QA',
                'project_type' => 'seo',
                'description' => 'SEO-only checklist for metadata, sitemap, robots, Open Graph, and index readiness.',
                'items' => [
                    ['category' => 'SEO', 'title' => 'Meta title works', 'description' => null, 'priority' => 'high', 'sort_order' => 0, 'is_required' => true],
                    ['category' => 'SEO', 'title' => 'Meta description works', 'description' => null, 'priority' => 'high', 'sort_order' => 1, 'is_required' => true],
                    ['category' => 'SEO', 'title' => 'Sitemap opens', 'description' => null, 'priority' => 'high', 'sort_order' => 2, 'is_required' => true],
                    ['category' => 'SEO', 'title' => 'Robots.txt opens if available', 'description' => null, 'priority' => 'medium', 'sort_order' => 3, 'is_required' => true],
                    ['category' => 'SEO', 'title' => 'OG image/meta works if available', 'description' => null, 'priority' => 'medium', 'sort_order' => 4, 'is_required' => true],
                    ['category' => 'SEO', 'title' => 'Canonical URL is correct', 'description' => null, 'priority' => 'medium', 'sort_order' => 5, 'is_required' => true],
                    ['category' => 'SEO', 'title' => 'Public pages are indexable when expected', 'description' => null, 'priority' => 'high', 'sort_order' => 6, 'is_required' => true],
                ],
            ],
        ];

        DB::transaction(function () use ($templates): void {
            foreach ($templates as $index => $templateData) {
                $template = QaChecklistTemplate::create([
                    'name' => $templateData['name'],
                    'slug' => Str::slug($templateData['name']),
                    'description' => $templateData['description'],
                    'project_type' => $templateData['project_type'],
                    'status' => true,
                    'sort_order' => $index,
                ]);

                foreach ($templateData['items'] as $itemIndex => $item) {
                    $template->items()->create([
                        'category' => $item['category'],
                        'title' => $item['title'],
                        'description' => $item['description'] ?? null,
                        'priority' => $item['priority'] ?? 'medium',
                        'sort_order' => $item['sort_order'] ?? $itemIndex,
                        'is_required' => (bool) ($item['is_required'] ?? true),
                    ]);
                }
            }
        });
    }
}
