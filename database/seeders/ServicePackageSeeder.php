<?php

namespace Database\Seeders;

use App\Models\ServicePackage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ServicePackageSeeder extends Seeder
{
    public function run(): void
    {
        if (ServicePackage::query()->exists()) {
            return;
        }

        foreach ($this->packages() as $index => $package) {
            ServicePackage::create([
                ...$package,
                'slug' => Str::slug($package['name']),
                'currency' => 'INR',
                'button_text' => 'Book Free Demo',
                'button_url' => '/book-demo',
                'status' => true,
                'sort_order' => $index + 1,
                'features' => collect($package['features'])->map(fn ($feature) => ['text' => $feature, 'included' => true])->all(),
                'deliverables' => $package['deliverables'],
                'requirements' => ['Logo', 'Business details', 'Images', 'Content', 'Domain/hosting access if available'],
            ]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function packages(): array
    {
        return [
            [
                'name' => 'Starter Website Package',
                'type' => 'website',
                'short_description' => 'A clean starter website for small businesses that need a quick online presence.',
                'price_label' => 'Rs. 4,999 - Rs. 7,999',
                'starting_price' => 4999,
                'max_price' => 7999,
                'billing_cycle' => 'one_time',
                'timeline' => '3-5 days',
                'support_period' => '7 days',
                'features' => ['5 pages website', 'Mobile responsive design', 'Contact form', 'Basic SEO setup', 'Basic admin content edit', 'WhatsApp/contact button'],
                'deliverables' => ['Responsive website', 'Contact form', 'Basic SEO setup', 'Launch support'],
            ],
            [
                'name' => 'Business Website Package',
                'type' => 'website',
                'short_description' => 'A dynamic business website with content sections, leads, SEO, and admin controls.',
                'price_label' => 'Rs. 9,999 - Rs. 14,999',
                'starting_price' => 9999,
                'max_price' => 14999,
                'billing_cycle' => 'one_time',
                'timeline' => '7-10 days',
                'support_period' => '15 days',
                'is_featured' => true,
                'features' => ['10 pages dynamic website', 'Admin panel', 'Services, gallery, FAQ, testimonials', 'Lead enquiry system', 'SEO setup', 'Dynamic menu/footer', 'Backup/export'],
                'deliverables' => ['Dynamic website', 'Admin panel', 'Lead enquiry system', 'SEO setup', 'Backup/export setup'],
            ],
            [
                'name' => 'CMS + Admin Panel Package',
                'type' => 'cms',
                'short_description' => 'A full CMS and admin system for businesses that need editable pages and growth tools.',
                'price_label' => 'Rs. 19,999 - Rs. 49,999',
                'starting_price' => 19999,
                'max_price' => 49999,
                'billing_cycle' => 'one_time',
                'timeline' => '15-30 days',
                'support_period' => '30 days',
                'is_featured' => true,
                'features' => ['Full dynamic CMS', 'Page builder', 'Media library', 'SEO tools', 'Lead management', 'Newsletter', 'Backup/import/restore', 'Client demo setup', 'Admin dashboard'],
                'deliverables' => ['CMS admin panel', 'Page builder', 'Media library', 'SEO tools', 'Backup/import/restore'],
            ],
            [
                'name' => 'Ecommerce Website Package',
                'type' => 'ecommerce',
                'short_description' => 'Product catalog and enquiry-focused ecommerce website for simple online selling.',
                'price_label' => 'Rs. 14,999 - Rs. 39,999',
                'starting_price' => 14999,
                'max_price' => 39999,
                'billing_cycle' => 'one_time',
                'timeline' => '15-25 days',
                'support_period' => '30 days',
                'features' => ['Product catalog', 'Product enquiry', 'Admin product management', 'Basic order enquiry flow', 'SEO setup', 'WhatsApp order CTA'],
                'deliverables' => ['Product catalog', 'Product enquiry forms', 'Admin product management', 'SEO setup'],
            ],
            [
                'name' => 'Billing Software Package',
                'type' => 'billing',
                'short_description' => 'Custom billing software for sales, customers, payments, invoice print, and reports.',
                'price_label' => 'Rs. 24,999 - Rs. 79,999',
                'starting_price' => 24999,
                'max_price' => 79999,
                'billing_cycle' => 'one_time',
                'timeline' => '20-45 days',
                'support_period' => '30 days',
                'features' => ['Sales billing', 'Customer management', 'Product/inventory', 'Payment tracking', 'Print invoice', 'Reports'],
                'deliverables' => ['Billing application', 'Customer management', 'Invoice print', 'Reports'],
            ],
            [
                'name' => 'Maintenance Package',
                'type' => 'maintenance',
                'short_description' => 'Monthly support for content updates, backups, bug fixes, and basic maintenance.',
                'price_label' => 'Rs. 499 - Rs. 1,999/month',
                'starting_price' => 499,
                'max_price' => 1999,
                'billing_cycle' => 'monthly',
                'timeline' => 'Monthly',
                'support_period' => 'Monthly',
                'features' => ['Content update support', 'Backup check', 'Bug fixing support', 'Minor design changes', 'Security/basic maintenance'],
                'deliverables' => ['Monthly content support', 'Backup checks', 'Minor fixes', 'Maintenance report'],
            ],
        ];
    }
}
