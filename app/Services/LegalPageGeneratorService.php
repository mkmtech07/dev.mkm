<?php

namespace App\Services;

use App\Models\FooterLink;
use App\Models\FooterSection;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\SeoPage;
use App\Models\WebsiteSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LegalPageGeneratorService
{
    public const LEGAL_TEMPLATE_NOTE = 'This is a general template. Please review and customize it according to your business and legal requirements.';

    /** @var array<string, array{label: string, title: string, slug: string}> */
    private const PAGE_TYPES = [
        'privacy_policy' => [
            'label' => 'Privacy Policy',
            'title' => 'Privacy Policy',
            'slug' => 'privacy-policy',
        ],
        'terms_conditions' => [
            'label' => 'Terms & Conditions',
            'title' => 'Terms & Conditions',
            'slug' => 'terms-and-conditions',
        ],
        'refund_policy' => [
            'label' => 'Refund Policy',
            'title' => 'Refund Policy',
            'slug' => 'refund-policy',
        ],
        'disclaimer' => [
            'label' => 'Disclaimer',
            'title' => 'Disclaimer',
            'slug' => 'disclaimer',
        ],
        'shipping_policy' => [
            'label' => 'Shipping Policy',
            'title' => 'Shipping Policy',
            'slug' => 'shipping-policy',
        ],
        'cancellation_policy' => [
            'label' => 'Cancellation Policy',
            'title' => 'Cancellation Policy',
            'slug' => 'cancellation-policy',
        ],
        'return_policy' => [
            'label' => 'Return Policy',
            'title' => 'Return Policy',
            'slug' => 'return-policy',
        ],
        'cookie_policy' => [
            'label' => 'Cookie Policy',
            'title' => 'Cookie Policy',
            'slug' => 'cookie-policy',
        ],
    ];

    /** @return array<int, string> */
    public static function pageTypeKeys(): array
    {
        return array_keys(self::PAGE_TYPES);
    }

    /** @return array<string, array{label: string, title: string, slug: string}> */
    public function getPageTypes(): array
    {
        return self::PAGE_TYPES;
    }

    public function defaultType(): string
    {
        return array_key_first(self::PAGE_TYPES);
    }

    public function isValidType(?string $type): bool
    {
        return is_string($type) && array_key_exists($type, self::PAGE_TYPES);
    }

    public function defaultTitle(string $type): string
    {
        return self::PAGE_TYPES[$type]['title'] ?? 'Legal Page';
    }

    public function defaultSlug(string $type): string
    {
        return self::PAGE_TYPES[$type]['slug'] ?? Str::slug($this->defaultTitle($type));
    }

    public function typeLabel(string $type): string
    {
        return self::PAGE_TYPES[$type]['label'] ?? Str::headline($type);
    }

    /** @return array<int, string> */
    public function legalSlugs(): array
    {
        return array_values(array_column(self::PAGE_TYPES, 'slug'));
    }

    public function typeForSlug(?string $slug): ?string
    {
        $slug = trim((string) $slug);

        foreach (self::PAGE_TYPES as $type => $config) {
            if ($config['slug'] === $slug) {
                return $type;
            }
        }

        return null;
    }

    public function typeForPage(Page $page): ?string
    {
        if (is_string($page->template) && str_starts_with($page->template, 'legal:')) {
            $type = Str::after($page->template, 'legal:');

            if ($this->isValidType($type)) {
                return $type;
            }
        }

        return $this->typeForSlug($page->slug);
    }

    public function pageAlreadyExists(string $type): ?Page
    {
        return Page::query()
            ->where('template', $this->templateForType($type))
            ->orWhere('slug', $this->defaultSlug($type))
            ->latest('updated_at')
            ->first();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function getExistingLegalPages(string $search = '', string $status = ''): Collection
    {
        $templates = collect(self::PAGE_TYPES)
            ->keys()
            ->map(fn (string $type) => $this->templateForType($type))
            ->all();

        $pages = Page::query()
            ->where(function ($query) use ($templates) {
                $query->whereIn('slug', $this->legalSlugs())
                    ->orWhereIn('template', $templates);
            })
            ->latest('updated_at')
            ->get()
            ->values();

        return collect(self::PAGE_TYPES)
            ->map(function (array $config, string $type) use ($pages) {
                $page = $pages->first(fn (Page $page) => $this->typeForPage($page) === $type);

                return [
                    'type' => $type,
                    'label' => $config['label'],
                    'expected_title' => $config['title'],
                    'expected_slug' => $config['slug'],
                    'page' => $page,
                    'status' => $this->statusFromPage($page),
                ];
            })
            ->filter(function (array $item) use ($search, $status) {
                $page = $item['page'];
                $haystack = strtolower(implode(' ', array_filter([
                    $item['type'],
                    $item['label'],
                    $item['expected_title'],
                    $item['expected_slug'],
                    $page?->title,
                    $page?->slug,
                ])));

                if ($search !== '' && ! str_contains($haystack, strtolower($search))) {
                    return false;
                }

                return $status === '' || $item['status'] === $status;
            })
            ->values();
    }

    public function statusFromPage(?Page $page): string
    {
        if (! $page) {
            return 'not_generated';
        }

        return $page->status ? 'published' : 'draft';
    }

    public function publicUrl(Page $page): string
    {
        $tenant = app(TenantManager::class)->current();

        if ($tenant) {
            return $tenant->publicUrl($page->slug);
        }

        return url($page->slug);
    }

    /** @return array<string, ?string> */
    public function getDefaultBusinessInfo(): array
    {
        $settings = WebsiteSetting::query()
            ->where('status', true)
            ->latest('updated_at')
            ->first()
            ?? WebsiteSetting::query()->latest('updated_at')->first();

        $tenant = app(TenantManager::class)->current();
        $siteName = $settings?->site_name ?: config('app.name', 'CMS Website');
        $websiteUrl = $tenant?->publicUrl() ?: rtrim((string) config('app.url'), '/');

        return [
            'site_name' => $siteName,
            'business_name' => $siteName,
            'company_name' => $siteName,
            'website_url' => $websiteUrl ?: url('/'),
            'contact_email' => $settings?->email,
            'support_email' => $settings?->email,
            'email' => $settings?->email,
            'phone' => $settings?->phone,
            'address' => $settings?->address,
            'whatsapp' => $settings?->whatsapp,
            'country' => null,
            'state' => null,
            'effective_date' => now()->toDateString(),
            'last_updated_date' => now()->toDateString(),
        ];
    }

    /** @return array<string, ?string> */
    public function businessInfoFromData(array $data): array
    {
        $defaults = $this->getDefaultBusinessInfo();

        $businessName = $this->clean($data['business_name'] ?? null)
            ?: $defaults['business_name']
            ?: config('app.name', 'CMS Website');

        return [
            'site_name' => $this->clean($defaults['site_name']) ?: $businessName,
            'business_name' => $businessName,
            'company_name' => $businessName,
            'website_url' => $this->clean($data['website_url'] ?? null) ?: $defaults['website_url'],
            'contact_email' => $this->clean($data['contact_email'] ?? null) ?: $defaults['contact_email'],
            'support_email' => $this->clean($data['contact_email'] ?? null) ?: $defaults['support_email'],
            'email' => $this->clean($data['contact_email'] ?? null) ?: $defaults['email'],
            'phone' => $this->clean($data['phone'] ?? null) ?: $defaults['phone'],
            'address' => $this->clean($data['address'] ?? null) ?: $defaults['address'],
            'whatsapp' => $defaults['whatsapp'],
            'country' => $this->clean($data['country'] ?? null),
            'state' => $this->clean($data['state'] ?? null),
            'effective_date' => $this->clean($data['effective_date'] ?? null) ?: $defaults['effective_date'],
            'last_updated_date' => $this->clean($data['last_updated_date'] ?? null) ?: $defaults['last_updated_date'],
        ];
    }

    public function generateContent(string $type, array $businessInfo): string
    {
        $info = $this->businessInfoFromData($businessInfo);
        $business = $this->esc($info['business_name'] ?: 'our business');
        $website = $this->esc($info['website_url'] ?: 'our website');
        $contact = $this->contactLine($info);
        $effectiveDate = $this->displayDate($info['effective_date']);
        $lastUpdatedDate = $this->displayDate($info['last_updated_date']);
        $stateCountry = trim(implode(', ', array_filter([$info['state'], $info['country']])));
        $location = $this->esc($stateCountry ?: 'the applicable business location');
        $note = $this->esc(self::LEGAL_TEMPLATE_NOTE);

        $intro = <<<HTML
<p><strong>Important note:</strong> {$note}</p>
<p><strong>Effective date:</strong> {$effectiveDate}<br><strong>Last updated:</strong> {$lastUpdatedDate}</p>
HTML;

        return match ($type) {
            'privacy_policy' => $intro.$this->privacyPolicy($business, $website, $contact),
            'terms_conditions' => $intro.$this->termsConditions($business, $website, $contact),
            'refund_policy' => $intro.$this->refundPolicy($business, $contact),
            'disclaimer' => $intro.$this->disclaimer($business, $website, $contact),
            'shipping_policy' => $intro.$this->shippingPolicy($business, $contact, $location),
            'cancellation_policy' => $intro.$this->cancellationPolicy($business, $contact),
            'return_policy' => $intro.$this->returnPolicy($business, $contact),
            'cookie_policy' => $intro.$this->cookiePolicy($business, $website, $contact),
            default => $intro.$this->disclaimer($business, $website, $contact),
        };
    }

    public function previewContent(string $type, array $businessInfo): string
    {
        return $this->generateContent($type, $businessInfo);
    }

    /** @return array{meta_title: string, meta_description: string} */
    public function generateSeoData(string $type, array $businessInfo, ?string $title = null): array
    {
        $info = $this->businessInfoFromData($businessInfo);
        $siteName = $info['site_name'] ?: $info['business_name'] ?: config('app.name', 'CMS Website');
        $title = $title ?: $this->defaultTitle($type);
        $business = $info['business_name'] ?: $siteName;

        return [
            'meta_title' => Str::limit($title.' - '.$siteName, 255, ''),
            'meta_description' => Str::limit('Read the '.$title.' for '.$business.', including general information about website use, policies, and contact details.', 500, ''),
        ];
    }

    public function sanitizeContent(?string $content): string
    {
        $content = trim((string) $content);

        if ($content === '') {
            return '';
        }

        return PageBlock::sanitizeCustomHtml($content);
    }

    /** @return array{page: Page, created: bool, old_values: ?array<string, mixed>, new_values: array<string, mixed>, footer_link: ?FooterLink, footer_link_created: bool, seo_page: ?SeoPage} */
    public function createOrUpdatePage(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $type = (string) $data['page_type'];
            $businessInfo = $this->businessInfoFromData($data);
            $title = $this->clean($data['title'] ?? null) ?: $this->defaultTitle($type);
            $slug = Str::slug($data['slug'] ?? $title) ?: $this->defaultSlug($type);
            $seo = $this->generateSeoData($type, $businessInfo, $title);
            $content = $this->sanitizeContent($data['content'] ?? null);

            if ($content === '') {
                $content = $this->generateContent($type, $businessInfo);
            }

            $page = $this->resolveExistingPage($data);
            $created = ! $page;

            $pageData = [
                'title' => $title,
                'slug' => $slug,
                'meta_title' => $this->clean($data['meta_title'] ?? null) ?: $seo['meta_title'],
                'meta_description' => $this->clean($data['meta_description'] ?? null) ?: $seo['meta_description'],
                'featured_image' => $page?->featured_image,
                'content' => $content,
                'page_type' => 'page',
                'template' => $this->templateForType($type),
                'status' => $this->publishedStatus($data['status'] ?? 'draft'),
                'show_in_menu' => (bool) ($page?->show_in_menu ?? false),
                'sort_order' => (int) ($page?->sort_order ?? 0),
            ];

            $oldValues = $page?->getAttributes();

            if ($page) {
                $page->update($pageData);
            } else {
                $page = Page::create($pageData);
            }

            $seoPage = $this->updateCmsPageSeo($page);
            $footer = $this->linkToFooterIfRequested($page, (bool) ($data['add_to_footer'] ?? false));

            return [
                'page' => $page->fresh(),
                'created' => $created,
                'old_values' => $oldValues,
                'new_values' => $page->fresh()->getAttributes(),
                'footer_link' => $footer['link'],
                'footer_link_created' => $footer['created'],
                'seo_page' => $seoPage,
            ];
        });
    }

    public function createCmsPage(array $data): Page
    {
        return $this->createOrUpdatePage($data)['page'];
    }

    public function updateCmsPage(Page $page, array $data): Page
    {
        $data['existing_page_id'] = $page->id;

        return $this->createOrUpdatePage($data)['page'];
    }

    /** @return array{link: ?FooterLink, created: bool} */
    public function linkToFooterIfRequested(Page $page, bool $requested): array
    {
        if (! $requested) {
            return ['link' => null, 'created' => false];
        }

        return $this->linkPageToFooter($page);
    }

    /** @return array{link: ?FooterLink, created: bool} */
    public function linkPageToFooter(Page $page): array
    {
        if (! Schema::hasTable('footer_sections') || ! Schema::hasTable('footer_links')) {
            return ['link' => null, 'created' => false];
        }

        $url = '/'.ltrim($page->slug, '/');
        $existing = FooterLink::query()
            ->where(function ($query) use ($url) {
                $query->where('url', $url)
                    ->orWhere('url', ltrim($url, '/'));
            })
            ->first();

        if ($existing) {
            return ['link' => $existing, 'created' => false];
        }

        $section = $this->footerSection();
        $sortOrder = ((int) FooterLink::query()
            ->where('footer_section_id', $section->id)
            ->max('sort_order')) + 1;

        $link = FooterLink::create([
            'footer_section_id' => $section->id,
            'title' => $page->title,
            'url' => $url,
            'icon' => null,
            'target' => '_self',
            'status' => true,
            'sort_order' => $sortOrder,
        ]);

        return ['link' => $link, 'created' => true];
    }

    public function updateCmsPageSeo(Page $page): ?SeoPage
    {
        if (! Schema::hasTable('seo_pages')) {
            return null;
        }

        $seoPage = SeoPage::query()
            ->where('page_type', 'page')
            ->where('related_id', $page->id)
            ->first()
            ?? SeoPage::query()
                ->where('page_type', 'page')
                ->where('route_path', '/'.$page->slug)
                ->first()
            ?? new SeoPage(['page_type' => 'page', 'related_id' => $page->id]);

        $seoPage->fill([
            'page_key' => 'legal_'.$this->typeForPage($page),
            'page_type' => 'page',
            'related_id' => $page->id,
            'route_path' => '/'.$page->slug,
            'title' => $page->title,
            'meta_title' => $page->meta_title,
            'meta_description' => $page->meta_description,
            'robots_index' => (bool) $page->status,
            'robots_follow' => true,
            'priority' => 0.3,
            'change_frequency' => 'yearly',
            'status' => (bool) $page->status,
        ]);
        $seoPage->save();

        app(SeoManager::class)->forgetSitemapCache();

        return $seoPage;
    }

    public function publishedStatus(?string $status): bool
    {
        return $status === 'published';
    }

    /** @return array<int, string> */
    public function statusOptions(): array
    {
        return ['draft', 'published', 'hidden'];
    }

    private function resolveExistingPage(array $data): ?Page
    {
        $pageId = (int) ($data['existing_page_id'] ?? 0);

        if ($pageId <= 0) {
            return null;
        }

        $page = Page::query()->find($pageId);
        if (! $page) {
            return null;
        }

        $type = (string) ($data['page_type'] ?? '');
        $existingType = $this->typeForPage($page);
        if (! $this->isValidType($type) || ($existingType !== null && $existingType !== $type)) {
            throw ValidationException::withMessages([
                'existing_page_id' => 'The selected CMS page is not the requested legal page type.',
            ]);
        }

        if ($existingType === null && $page->slug !== $this->defaultSlug($type)) {
            throw ValidationException::withMessages([
                'existing_page_id' => 'Only existing CMS pages that match this legal page slug can be updated.',
            ]);
        }

        return $page;
    }

    private function templateForType(string $type): string
    {
        return 'legal:'.$type;
    }

    private function footerSection(): FooterSection
    {
        $sections = FooterSection::query()
            ->where('type', 'links')
            ->whereIn('title', ['Legal', 'Policies', 'Useful Links'])
            ->get();

        $section = $sections->firstWhere('title', 'Legal')
            ?? $sections->firstWhere('title', 'Policies')
            ?? $sections->firstWhere('title', 'Useful Links');

        if ($section) {
            return $section;
        }

        $sortOrder = ((int) FooterSection::query()->max('sort_order')) + 1;

        return FooterSection::create([
            'title' => 'Legal',
            'type' => 'links',
            'content' => null,
            'status' => true,
            'sort_order' => $sortOrder,
        ]);
    }

    private function privacyPolicy(string $business, string $website, string $contact): string
    {
        return <<<HTML
<h2>Introduction</h2>
<p>{$business} respects your privacy. This Privacy Policy explains how information may be collected, used, and protected when you visit {$website} or contact us.</p>
<h2>Information We Collect</h2>
<p>We may collect information that you voluntarily provide, such as your name, email address, phone number, message details, order details, and other information submitted through forms or direct communication.</p>
<h2>How We Use Information</h2>
<p>We use collected information to respond to enquiries, provide services, process requests, improve our website, communicate updates, and maintain basic business records.</p>
<h2>Cookies</h2>
<p>Our website may use cookies or similar technologies to improve browsing, remember preferences, understand website usage, and support analytics or marketing tools where applicable.</p>
<h2>Data Protection</h2>
<p>We take reasonable steps to protect information from unauthorized access, misuse, loss, or disclosure. No online system can be guaranteed to be completely secure.</p>
<h2>Third-Party Links</h2>
<p>Our website may contain links to third-party websites or services. We are not responsible for the privacy practices or content of those third-party websites.</p>
<h2>Contact Information</h2>
<p>For privacy-related questions or requests, please contact us at {$contact}.</p>
HTML;
    }

    private function termsConditions(string $business, string $website, string $contact): string
    {
        return <<<HTML
<h2>Introduction</h2>
<p>These Terms & Conditions describe general rules for using {$website} and engaging with {$business}. By using this website, you agree to use it responsibly and lawfully.</p>
<h2>Website Usage</h2>
<p>You agree not to misuse the website, attempt unauthorized access, disrupt website functionality, copy content without permission, or use the website for unlawful purposes.</p>
<h2>Services</h2>
<p>Service details, pricing, timelines, deliverables, and support terms may vary by project, order, package, or written agreement. Any specific written agreement will take priority over this general template.</p>
<h2>Payment Terms</h2>
<p>Where payments apply, invoices, due dates, taxes, refunds, and late-payment terms should be reviewed in the relevant order, proposal, invoice, or agreement.</p>
<h2>User Responsibilities</h2>
<p>You are responsible for providing accurate information, maintaining your account or communication security, and ensuring that submitted content does not violate the rights of others.</p>
<h2>Limitation of Liability</h2>
<p>To the extent allowed by applicable law, {$business} is not responsible for indirect, incidental, or consequential losses arising from use of the website or services.</p>
<h2>Changes to Terms</h2>
<p>We may update these Terms & Conditions from time to time. Updates should be reviewed by visitors and customers when using the website or services.</p>
<h2>Contact Information</h2>
<p>For questions about these terms, please contact us at {$contact}.</p>
HTML;
    }

    private function refundPolicy(string $business, string $contact): string
    {
        return <<<HTML
<h2>Eligibility</h2>
<p>Refund eligibility depends on the product, service, project stage, package, subscription, or written agreement connected with the purchase.</p>
<h2>Non-Refundable Items or Services</h2>
<p>Completed services, customized work, digital deliverables, consultation time, setup charges, third-party fees, and discounted or promotional items may be non-refundable unless otherwise agreed in writing.</p>
<h2>Refund Request Process</h2>
<p>To request a refund, contact {$business} with your order or project details, payment reference, reason for the request, and any supporting information.</p>
<h2>Processing Time</h2>
<p>Approved refunds are generally processed within a reasonable business timeframe. The final credit date may depend on the payment provider, bank, or payment method.</p>
<h2>Contact Information</h2>
<p>For refund-related questions, please contact us at {$contact}.</p>
HTML;
    }

    private function disclaimer(string $business, string $website, string $contact): string
    {
        return <<<HTML
<h2>General Information</h2>
<p>The information provided on {$website} is for general informational purposes only. While {$business} aims to keep information accurate and current, errors or omissions may occur.</p>
<h2>No Professional or Legal Guarantee</h2>
<p>Website content should not be treated as legal, financial, medical, technical, or other professional advice unless clearly stated in a signed agreement with a qualified professional.</p>
<h2>External Links</h2>
<p>This website may link to external websites. We do not control external content and are not responsible for third-party accuracy, availability, products, services, or policies.</p>
<h2>Limitation of Responsibility</h2>
<p>{$business} is not responsible for losses, damages, or decisions made based on general website content, except where responsibility cannot be excluded under applicable law.</p>
<h2>Contact Information</h2>
<p>For questions about this disclaimer, please contact us at {$contact}.</p>
HTML;
    }

    private function shippingPolicy(string $business, string $contact, string $location): string
    {
        return <<<HTML
<h2>Applicability</h2>
<p>This Shipping Policy applies only when {$business} sells and ships physical products. It may not apply to digital products, services, subscriptions, or custom project work.</p>
<h2>Shipping Time</h2>
<p>Estimated shipping and delivery timelines may vary based on product availability, order processing time, courier service, destination, holidays, and conditions in {$location}.</p>
<h2>Delivery Charges</h2>
<p>Delivery charges, taxes, and handling fees should be shown during checkout, invoice creation, or order confirmation where applicable.</p>
<h2>Delivery Issues</h2>
<p>If an order is delayed, damaged, missing, or incorrectly delivered, please contact us with your order details so we can review the issue and coordinate the next step where possible.</p>
<h2>Contact Information</h2>
<p>For shipping-related questions, please contact us at {$contact}.</p>
HTML;
    }

    private function cancellationPolicy(string $business, string $contact): string
    {
        return <<<HTML
<h2>Cancellation Request Process</h2>
<p>To request cancellation, contact {$business} as soon as possible with your order, booking, subscription, or project details.</p>
<h2>Service or Project Cancellation</h2>
<p>Cancellation eligibility may depend on whether work has started, project resources have been allocated, third-party costs have been incurred, or deliverables have already been provided.</p>
<h2>Refund Relation</h2>
<p>If cancellation is approved, any refund or credit will be handled according to the applicable refund terms, invoice, service agreement, or project agreement.</p>
<h2>Contact Information</h2>
<p>For cancellation-related questions, please contact us at {$contact}.</p>
HTML;
    }

    private function returnPolicy(string $business, string $contact): string
    {
        return <<<HTML
<h2>Return Eligibility</h2>
<p>Returns may be accepted only for eligible physical products and only when the item meets the return conditions stated at the time of purchase or in a written agreement.</p>
<h2>Return Time Window</h2>
<p>Return requests should be submitted within the stated return window. If no return window is stated, contact {$business} as soon as possible after receiving the product.</p>
<h2>Condition of Product</h2>
<p>Returned products may need to be unused, undamaged, complete with original packaging, and accompanied by proof of purchase.</p>
<h2>Return Process</h2>
<p>Before sending any product back, contact us for return instructions. Unauthorized returns may not be accepted or processed.</p>
<h2>Contact Information</h2>
<p>For return-related questions, please contact us at {$contact}.</p>
HTML;
    }

    private function cookiePolicy(string $business, string $website, string $contact): string
    {
        return <<<HTML
<h2>What Cookies Are</h2>
<p>Cookies are small text files stored on your device by websites. They help websites remember information and support basic functionality, analytics, preferences, or marketing features.</p>
<h2>How Cookies Are Used</h2>
<p>{$business} may use cookies on {$website} to improve website performance, understand visitor activity, remember preferences, secure forms, and support third-party tools where applicable.</p>
<h2>Managing Cookies</h2>
<p>You can usually manage, block, or delete cookies through your browser settings. Some website features may not work properly if cookies are disabled.</p>
<h2>Third-Party Cookies</h2>
<p>Third-party services, such as analytics, embedded content, advertising, maps, videos, or payment tools, may set their own cookies according to their own policies.</p>
<h2>Contact Information</h2>
<p>For cookie-related questions, please contact us at {$contact}.</p>
HTML;
    }

    private function contactLine(array $info): string
    {
        $parts = [];

        if ($info['contact_email']) {
            $parts[] = '<a href="mailto:'.$this->esc($info['contact_email']).'">'.$this->esc($info['contact_email']).'</a>';
        }

        if ($info['phone']) {
            $parts[] = $this->esc($info['phone']);
        }

        if ($info['address']) {
            $parts[] = $this->esc($info['address']);
        }

        return $parts ? implode(', ', $parts) : 'the contact details listed on this website';
    }

    private function displayDate(?string $date): string
    {
        if (! $date) {
            return $this->esc(now()->toFormattedDateString());
        }

        try {
            return $this->esc(\Illuminate\Support\Carbon::parse($date)->toFormattedDateString());
        } catch (\Throwable) {
            return $this->esc($date);
        }
    }

    private function clean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : Str::limit(strip_tags($value), 500, '');
    }

    private function esc(?string $value): string
    {
        return e($value ?? '');
    }
}
