<?php

use App\Http\Controllers\Admin\AboutSectionController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AdminHelpController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AccountingController;
use App\Http\Controllers\Admin\FinancialReportController;
use App\Services\Accounting\FinancialReports;
use App\Http\Controllers\Admin\OperatingDocumentController;
use App\Http\Controllers\Admin\Api\AdminNotificationApiController;
use App\Http\Controllers\Admin\Api\MediaPickerController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\BrokenLinkController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BusinessBranchController;
use App\Http\Controllers\Admin\Billing\BillingSettingsController;
use App\Http\Controllers\Admin\Billing\CatalogController;
use App\Http\Controllers\Admin\Billing\SalesInvoiceController;
use App\Http\Controllers\Admin\Billing\SalesLedgerController;
use App\Http\Controllers\Admin\Billing\SalesReportController;
use App\Http\Controllers\Admin\Inventory\InventoryDirectoryController;
use App\Http\Controllers\Admin\Inventory\InventoryReportController;
use App\Http\Controllers\Admin\Inventory\PurchaseController;
use App\Http\Controllers\Admin\Inventory\StockController;
use App\Http\Controllers\Admin\Pos\HistoryController as PosHistoryController;
use App\Http\Controllers\Admin\Pos\RegisterController as PosRegisterController;
use App\Http\Controllers\Admin\Pos\SellingController as PosSellingController;
use App\Http\Controllers\Admin\BusinessCustomerController;
use App\Http\Controllers\Admin\BusinessPlanController;
use App\Http\Controllers\Admin\BusinessMemberController;
use App\Http\Controllers\Admin\BusinessSettingsController;
use App\Http\Controllers\Admin\BusinessWorkspaceController;
use App\Http\Controllers\Admin\QuotationController;
use App\Http\Controllers\Admin\ClientHandoverNoteController;
use App\Http\Controllers\Admin\ClientProjectController;
use App\Http\Controllers\Admin\ClientRequirementController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\CustomErrorPageController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DemoSetupController;
use App\Http\Controllers\Admin\EmailAutomationSettingController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\FollowUpMessageTemplateController;
use App\Http\Controllers\Admin\GalleryController;
use App\Http\Controllers\Admin\HeroSliderController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\LeadNoteController;
use App\Http\Controllers\Admin\LegalPageGeneratorController;
use App\Http\Controllers\Admin\MailLogController;
use App\Http\Controllers\Admin\MailSettingController;
use App\Http\Controllers\Admin\MaintenanceToolController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\MenuItemController;
use App\Http\Controllers\Admin\NewsletterSubscriberController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\PortfolioCategoryController;
use App\Http\Controllers\Admin\PortfolioController;
use App\Http\Controllers\Admin\QaChecklistRunController;
use App\Http\Controllers\Admin\QaChecklistTemplateController;
use App\Http\Controllers\Admin\ProposalController;
use App\Http\Controllers\Admin\RedirectController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\RestoreController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\ServicePackageController;
use App\Http\Controllers\Admin\SubscriptionDashboardController;
use App\Http\Controllers\Admin\SubscriptionPlanController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\TenantClonerController;
use App\Http\Controllers\Admin\TenantInvoiceController;
use App\Http\Controllers\Admin\TenantPaymentController;
use App\Http\Controllers\Admin\TenantSettingController;
use App\Http\Controllers\Admin\TenantSubscriptionController;
use App\Http\Controllers\Admin\TenantTemplateController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\TeamMemberController;
use App\Http\Controllers\Admin\UserRoleController;
use App\Http\Controllers\Admin\Website\FooterLinkController;
use App\Http\Controllers\Admin\Website\FooterSectionController;
use App\Http\Controllers\Admin\Website\FooterSettingController;
use App\Http\Controllers\Admin\Website\FooterSocialLinkController;
use App\Http\Controllers\Admin\Website\HomepageSectionController;
use App\Http\Controllers\Admin\Website\MediaLibraryController;
use App\Http\Controllers\Admin\Website\MaintenanceSettingController;
use App\Http\Controllers\Admin\Website\SchemaMarkupController;
use App\Http\Controllers\Admin\Website\PageBlockController;
use App\Http\Controllers\Admin\Website\SeoPageController;
use App\Http\Controllers\Admin\Website\SeoSettingController;
use App\Http\Controllers\Admin\Website\ThemeSettingController;
use App\Http\Controllers\Admin\Website\WebsiteSettingController;
use App\Http\Controllers\Frontend\BlogController as FrontendBlogController;
use App\Http\Controllers\Frontend\ContactMessageController as FrontendContactMessageController;
use App\Http\Controllers\Frontend\FooterController as FrontendFooterController;
use App\Http\Controllers\Frontend\HomepageSectionController as FrontendHomepageSectionController;
use App\Http\Controllers\Frontend\MaintenanceStatusController as FrontendMaintenanceStatusController;
use App\Http\Controllers\Frontend\MenuController as FrontendMenuController;
use App\Http\Controllers\Frontend\ThemeSettingController as FrontendThemeSettingController;
use App\Http\Controllers\Frontend\WebsiteSettingController as FrontendWebsiteSettingController;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicAnalyticsController;
use App\Http\Controllers\Public\ClientRequirementFormController;
use App\Http\Controllers\Public\PortfolioController as PublicPortfolioController;
use App\Http\Controllers\PublicLeadController;
use App\Http\Controllers\PublicNewsletterSubscriberController;
use App\Http\Controllers\PublicSeoController;
use App\Http\Controllers\Admin\ModuleManagerController;
use App\Http\Middleware\RequireBusinessModule;
use App\Http\Middleware\RequireSelectedBusiness;
use App\Models\AboutSection;
use App\Models\Blog;
use App\Models\Faq;
use App\Models\Gallery;
use App\Models\HeroSlider;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Portfolio;
use App\Models\PortfolioCategory;
use App\Models\Service;
use App\Services\BrokenLinkService;
use App\Services\RedirectService;
use App\Services\ServicePackageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use App\Models\Testimonial;
use App\Models\TeamMember;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', [PublicSeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/robots.txt', [PublicSeoController::class, 'robots'])->name('seo.robots');
Route::get('/api/maintenance-status', [FrontendMaintenanceStatusController::class, 'show'])
    ->name('frontend.maintenance-status.show');
Route::get('/api/seo', [PublicSeoController::class, 'show'])->name('seo.show');
Route::get('/api/seo/schema', [PublicSeoController::class, 'schema'])->name('seo.schema');
Route::post('/api/leads', [PublicLeadController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('frontend.leads.store');
Route::post('/api/newsletter/subscribe', [PublicNewsletterSubscriberController::class, 'subscribe'])
    ->middleware('throttle:6,1')
    ->name('frontend.newsletter.subscribe');
Route::post('/api/newsletter/unsubscribe', [PublicNewsletterSubscriberController::class, 'unsubscribe'])
    ->middleware('throttle:10,1')
    ->name('frontend.newsletter.unsubscribe');
Route::post('/api/analytics/track', [PublicAnalyticsController::class, 'track'])
    ->middleware('throttle:60,1')
    ->name('api.analytics.track');

Route::prefix('install')
    ->name('installer.')
    ->middleware('throttle:10,1')
    ->group(function (): void {
        Route::get('/', [InstallerController::class, 'index'])->name('welcome');
        Route::post('/', [InstallerController::class, 'store'])->name('run');
    });

Route::get('/api/hero-sliders', function () {
    $sliders = HeroSlider::query()
        ->where('status', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get()
        ->map(fn (HeroSlider $slider) => [
            'id' => $slider->id,
            'title' => $slider->title,
            'subtitle' => $slider->subtitle,
            'button_text' => $slider->button_text,
            'button_url' => $slider->button_url,
            'image_url' => $slider->image ? asset($slider->image) : null,
        ]);

    return response()->json(['data' => $sliders]);
})->name('frontend.hero-sliders.index');

Route::get('/api/services', function () {
    $services = Service::query()
        ->where('status', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get()
        ->map(fn (Service $service) => [
            'id' => $service->id,
            'title' => $service->title,
            'slug' => $service->slug,
            'short_description' => $service->short_description,
            'description' => $service->description,
            'icon' => $service->icon,
            'image_url' => $service->image ? asset($service->image) : null,
        ]);

    return response()->json(['data' => $services]);
})->name('frontend.services.index');

Route::get('/api/service-packages', function (ServicePackageService $service) {
    if (! Schema::hasTable('service_packages')) {
        return response()->json(['data' => []]);
    }

    return response()->json(['data' => $service->pricingPlans()]);
})->name('frontend.service-packages.index');

Route::get('/api/about-section', function () {
    $aboutSection = AboutSection::query()
        ->where('status', true)
        ->latest('updated_at')
        ->first();

    if (! $aboutSection) {
        return response()->json(['data' => null]);
    }

    return response()->json([
        'data' => [
            'id' => $aboutSection->id,
            'title' => $aboutSection->title,
            'subtitle' => $aboutSection->subtitle,
            'description' => $aboutSection->description,
            'image_url' => $aboutSection->image ? asset($aboutSection->image) : null,
            'mission' => $aboutSection->mission,
            'vision' => $aboutSection->vision,
            'years_of_experience' => $aboutSection->years_of_experience,
            'projects_completed' => $aboutSection->projects_completed,
            'clients_served' => $aboutSection->clients_served,
            'team_members' => $aboutSection->team_members,
        ],
    ]);
})->name('frontend.about-section.show');

Route::get('/api/gallery', function () {
    $gallery = Gallery::query()
        ->where('status', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get()
        ->map(fn (Gallery $item) => [
            'id' => $item->id,
            'title' => $item->title,
            'category' => $item->category,
            'image_url' => asset($item->image),
            'alt_text' => $item->alt_text,
        ]);

    return response()->json(['data' => $gallery]);
})->name('frontend.gallery.index');

Route::get('/api/testimonials', function () {
    $testimonials = Testimonial::query()
        ->where('status', true)
        ->orderByDesc('featured')
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get()
        ->map(fn (Testimonial $testimonial) => [
            'id' => $testimonial->id,
            'client_name' => $testimonial->client_name,
            'company' => $testimonial->company,
            'designation' => $testimonial->designation,
            'review' => $testimonial->review,
            'rating' => $testimonial->rating,
            'image_url' => $testimonial->image ? asset($testimonial->image) : null,
            'featured' => $testimonial->featured,
        ]);

    return response()->json(['data' => $testimonials]);
})->name('frontend.testimonials.index');

Route::get('/api/team-members', function () {
    $teamMembers = TeamMember::query()
        ->where('status', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get()
        ->map(fn (TeamMember $teamMember) => [
            'id' => $teamMember->id,
            'name' => $teamMember->name,
            'designation' => $teamMember->designation,
            'bio' => $teamMember->bio,
            'image_url' => $teamMember->image ? asset($teamMember->image) : null,
            'email' => $teamMember->email,
            'phone' => $teamMember->phone,
            'facebook_url' => $teamMember->facebook_url,
            'linkedin_url' => $teamMember->linkedin_url,
            'twitter_url' => $teamMember->twitter_url,
        ]);

    return response()->json(['data' => $teamMembers]);
})->name('frontend.team-members.index');

Route::get('/api/faqs', function () {
    $faqs = Faq::query()
        ->where('status', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get(['id', 'question', 'answer', 'category']);

    return response()->json(['data' => $faqs]);
})->name('frontend.faqs.index');

Route::get('/api/menus/header', [FrontendMenuController::class, 'header'])
    ->name('frontend.menus.header');
Route::get('/api/menus/footer', [FrontendMenuController::class, 'footer'])
    ->name('frontend.menus.footer');

Route::get('/api/footer', [FrontendFooterController::class, 'show'])
    ->name('frontend.footer.show');

Route::get('/api/website-settings', [FrontendWebsiteSettingController::class, 'show'])
    ->name('frontend.website-settings.show');
Route::get('/api/theme-settings', [FrontendThemeSettingController::class, 'show'])
    ->name('frontend.theme-settings.show');

Route::get('/api/homepage-sections', [FrontendHomepageSectionController::class, 'index'])
    ->name('frontend.homepage-sections.index');

Route::get('/api/blogs', [FrontendBlogController::class, 'index'])
    ->name('frontend.blogs.index');
Route::get('/api/blogs/{slug}', [FrontendBlogController::class, 'show'])
    ->where('slug', '[A-Za-z0-9-]+')
    ->name('frontend.blogs.show');
Route::get('/api/portfolios', [PublicPortfolioController::class, 'index'])
    ->name('frontend.portfolios.index');
Route::get('/api/portfolios/featured', [PublicPortfolioController::class, 'featured'])
    ->name('frontend.portfolios.featured');
Route::get('/api/portfolio-categories', [PublicPortfolioController::class, 'categories'])
    ->name('frontend.portfolio-categories.index');
Route::get('/api/portfolios/{slug}', [PublicPortfolioController::class, 'show'])
    ->where('slug', '[A-Za-z0-9-]+')
    ->name('frontend.portfolios.show');

Route::get('/proposal/{proposalNo}/{token}', [ProposalController::class, 'publicShow'])
    ->where('proposalNo', '[A-Za-z0-9-]+')
    ->name('proposals.public.show');
Route::get('/client-requirement/{token}', [ClientRequirementFormController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('client-requirements.public.show');
Route::post('/client-requirement/{token}', [ClientRequirementFormController::class, 'submit'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:5,1')
    ->name('client-requirements.public.submit');
Route::get('/handover/{handoverNo}/{token}', [ClientHandoverNoteController::class, 'publicShow'])
    ->where('handoverNo', '[A-Za-z0-9-]+')
    ->where('token', '[A-Za-z0-9]+')
    ->name('client-handover-notes.public.show');

Route::get('/contact-messages/csrf-token', function (Request $request) {
    return response()->json(['token' => $request->session()->token()])
        ->header('Cache-Control', 'no-store, private');
})->name('frontend.contact-messages.csrf-token');

Route::post('/contact-messages', [FrontendContactMessageController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('frontend.contact-messages.store');

Route::get('/api/pages/{slug}', function (string $slug) {
    $page = Page::query()
        ->where('slug', $slug)
        ->where('status', true)
        ->first();

    if (! $page) {
        app(BrokenLinkService::class)->logBrokenLink(request(), '/'.$slug);

        return response()->json(['message' => 'Page not found.'], 404);
    }

    return response()->json([
        'data' => [
            'title' => $page->title,
            'slug' => $page->slug,
            'content' => $page->content,
            'meta_title' => $page->meta_title,
            'meta_description' => $page->meta_description,
            'featured_image' => $page->featured_image ? asset($page->featured_image) : null,
        ],
    ]);
})->where('slug', '[A-Za-z0-9-]+')->name('frontend.pages.show');

Route::get('/api/pages/{slug}/blocks', function (string $slug) {
    $page = Page::query()
        ->where('slug', $slug)
        ->where('status', true)
        ->first();

    if (! $page) {
        return response()->json(['message' => 'Page not found.'], 404);
    }

    $packagePlans = Schema::hasTable('service_packages')
        ? app(ServicePackageService::class)->pricingPlans()
        : [];
    $featuredPackagePlans = Schema::hasTable('service_packages')
        ? app(ServicePackageService::class)->pricingPlans(6, true)
        : [];
    $packageOptions = collect($packagePlans)
        ->map(fn (array $package) => [
            'id' => $package['id'],
            'name' => $package['name'],
            'type' => $package['type'],
            'price_label' => $package['price_label'],
        ])
        ->values()
        ->all();

    $blocks = $page->activeBlocks()
        ->get()
        ->map(function (PageBlock $block) use ($packagePlans, $featuredPackagePlans, $packageOptions) {
            $settings = $block->settings ?: [];

            if ($block->type === 'pricing' && $packagePlans !== []) {
                $settings['plans'] = $block->block_key === 'sales-pricing-preview'
                    ? $featuredPackagePlans
                    : $packagePlans;
            }

            if ($block->type === 'contact_form' && data_get($settings, 'form_type') === 'demo_request' && $packageOptions !== []) {
                $settings['packages'] = $packageOptions;
                $settings['requirements'] = collect($packageOptions)->pluck('name')->values()->all();
            }

            return [
                'title' => $block->title,
                'subtitle' => $block->subtitle,
                'block_key' => $block->block_key,
                'type' => $block->type,
                'content' => $block->publicContent(),
                'image' => $block->image ? asset($block->image) : null,
                'background_image' => $block->background_image ? asset($block->background_image) : null,
                'button_text' => $block->button_text,
                'button_url' => $block->button_url,
                'secondary_button_text' => $block->secondary_button_text,
                'secondary_button_url' => $block->secondary_button_url,
                'background_color' => $block->background_color,
                'text_color' => $block->text_color,
                'settings' => $settings ?: new stdClass(),
            ];
        });

    return response()->json(['blocks' => $blocks]);
})->where('slug', '[A-Za-z0-9-]+')->name('frontend.pages.blocks.index');

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'permission:dashboard.view'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [BusinessWorkspaceController::class, 'home'])->name('index');
        Route::get('/dashboard', DashboardController::class)->middleware('permission:dashboard.view')->name('dashboard');

        Route::prefix('business')->name('business.')->group(function (): void {
            Route::get('/', [BusinessWorkspaceController::class, 'dashboard'])->name('dashboard');
            Route::post('/switch', [BusinessWorkspaceController::class, 'switch'])->name('switch');

            Route::prefix('{tenant}')->scopeBindings()->middleware(RequireSelectedBusiness::class)->group(function (): void {
                require __DIR__.'/business_ecommerce.php';
                require __DIR__.'/business_crm.php';
                require __DIR__.'/business_hr.php';
                require __DIR__.'/business_payroll.php';
                require __DIR__.'/business_erp.php';

                Route::post('/branch/switch', [BusinessWorkspaceController::class, 'switchBranch'])->name('branch.switch');
                Route::middleware(RequireBusinessModule::class.':branches')->group(function (): void {
                    Route::middleware('can:manageBusinessBranches,tenant')->group(function (): void {
                        Route::resource('branches', BusinessBranchController::class)->only(['create', 'store', 'edit', 'update']);
                        Route::patch('/branches/{branch}/status', [BusinessBranchController::class, 'changeStatus'])->name('branches.status');
                        Route::patch('/branches/{branch}/primary', [BusinessBranchController::class, 'makePrimary'])->name('branches.primary');
                    });
                    Route::resource('branches', BusinessBranchController::class)->only(['index', 'show']);
                });

                Route::middleware(RequireBusinessModule::class.':customers')->where(['customer' => '[0-9]+'])->group(function (): void {
                    Route::resource('customers', BusinessCustomerController::class)->except('destroy');
                    Route::patch('/customers/{customer}/status', [BusinessCustomerController::class, 'changeStatus'])->name('customers.status');
                });
                Route::get('/plan', BusinessPlanController::class)->can('viewBusinessPlan', 'tenant')->name('plan');

                Route::prefix('billing')->name('billing.')->middleware(RequireBusinessModule::class.':billing')
                    ->where(['item' => '[0-9]+', 'invoice' => '[0-9]+', 'payment' => '[0-9]+', 'credit' => '[0-9]+', 'format' => 'print|pdf'])
                    ->group(function (): void {
                        Route::resource('items', CatalogController::class)->only(['index', 'create', 'store', 'edit', 'update']);
                        Route::resource('invoices', SalesInvoiceController::class)->except('destroy');
                        Route::post('invoices/{invoice}/issue', [SalesInvoiceController::class, 'issue'])->name('invoices.issue');
                        Route::get('invoices/{invoice}/document/{format}', [SalesInvoiceController::class, 'document'])->name('invoices.document');
                        Route::get('payments', [SalesLedgerController::class, 'payments'])->name('payments.index');
                        Route::post('invoices/{invoice}/payments', [SalesLedgerController::class, 'payment'])->name('payments.store');
                        Route::post('invoices/{invoice}/payments/{payment}/reverse', [SalesLedgerController::class, 'reverse'])->name('payments.reverse');
                        Route::get('payments/{payment}/document/{format}', [SalesLedgerController::class, 'receipt'])->name('payments.document');
                        Route::get('credit-notes', [SalesLedgerController::class, 'credits'])->name('credits.index');
                        Route::post('invoices/{invoice}/credit-notes', [SalesLedgerController::class, 'credit'])->name('credits.store');
                        Route::get('credit-notes/{credit}/document/{format}', [SalesLedgerController::class, 'creditDocument'])->name('credits.document');
                        Route::get('reports', [SalesReportController::class, 'index'])->name('reports.index');
                        Route::get('reports/export', [SalesReportController::class, 'export'])->name('reports.export');
                        Route::get('settings', [BillingSettingsController::class, 'edit'])->name('settings');
                        Route::put('settings', [BillingSettingsController::class, 'update'])->name('settings.update');
                    });

                Route::prefix('inventory')->name('inventory.')->middleware(RequireBusinessModule::class.':inventory')
                    ->where(['record' => '[0-9]+', 'item' => '[0-9]+'])->group(function (): void {
                        Route::resource('items', CatalogController::class)->only(['index', 'create', 'store', 'edit', 'update']);
                        foreach (['stock', 'movements', 'reports'] as $page) {
                            Route::get($page, [InventoryReportController::class, 'index'])->name($page.'.index');
                            Route::get($page.'/export', [InventoryReportController::class, 'export'])->name($page.'.export');
                        }
                        Route::get('warehouses/{record?}', [InventoryDirectoryController::class, 'warehouses'])->name('warehouses.show');
                        Route::post('warehouses', [InventoryDirectoryController::class, 'saveWarehouse'])->name('warehouses.store');
                        Route::put('warehouses/{record}', [InventoryDirectoryController::class, 'saveWarehouse'])->name('warehouses.update');
                        Route::get('adjustments', [StockController::class, 'adjustments'])->name('adjustments.index');
                        Route::post('adjustments', [StockController::class, 'adjust'])->name('adjustments.store');
                        Route::get('transfers/{record?}', [StockController::class, 'transfers'])->name('transfers.show');
                        Route::post('transfers', [StockController::class, 'draftTransfer'])->name('transfers.store');
                        Route::post('transfers/{record}/{action}', [StockController::class, 'transferAction'])
                            ->whereIn('action', ['dispatch', 'receive', 'cancel'])->name('transfers.action');
                        Route::post('sales-invoices/{record}/returns', [StockController::class, 'restock'])
                            ->middleware(RequireBusinessModule::class.':billing')->name('sales-returns.store');
                    });
                Route::prefix('purchases')->name('purchases.')->middleware(RequireBusinessModule::class.':purchases')
                    ->where(['record' => '[0-9]+'])->group(function (): void {
                        Route::get('suppliers/{record?}', [InventoryDirectoryController::class, 'suppliers'])->name('suppliers.show');
                        Route::post('suppliers', [InventoryDirectoryController::class, 'saveSupplier'])->name('suppliers.store');
                        Route::put('suppliers/{record}', [InventoryDirectoryController::class, 'saveSupplier'])->name('suppliers.update');
                        Route::get('reports', [InventoryReportController::class, 'index'])->name('reports.index');
                        Route::get('reports/export', [InventoryReportController::class, 'export'])->name('reports.export');
                        Route::get('{section}/{record}', [PurchaseController::class, 'index'])
                            ->whereIn('section', array_keys(PurchaseController::SECTIONS))->name('documents.show');
                        Route::get('{section}', [PurchaseController::class, 'index'])
                            ->whereIn('section', array_keys(PurchaseController::SECTIONS))->name('documents.index');
                        Route::post('orders', [PurchaseController::class, 'order'])->name('orders.store');
                        Route::post('orders/{record}/receive', [PurchaseController::class, 'receive'])->name('receipts.store');
                        Route::post('orders/{record}/{action}', [PurchaseController::class, 'orderAction'])->whereIn('action', ['confirm', 'cancel'])->name('orders.action');
                        Route::post('receipts/{record}/returns', [PurchaseController::class, 'returnGoods'])->name('returns.store');
                        Route::post('invoices', [PurchaseController::class, 'invoice'])->name('invoices.store');
                        Route::get('invoices/{record}/print', [PurchaseController::class, 'print'])->name('invoices.print');
                        Route::post('invoices/{record}/payments', [PurchaseController::class, 'payment'])->name('payments.store');
                    });

                Route::prefix('accounting')->name('accounting.')->middleware(RequireBusinessModule::class.':accounting')
                    ->where(['record' => '[0-9]+'])->group(function (): void {
                        Route::get('/', [FinancialReportController::class, 'show'])->name('dashboard');
                        Route::get('reports/{report}', [FinancialReportController::class, 'show'])->whereIn('report', array_keys(FinancialReportController::PAGES))->name('report');
                        Route::get('reports/{report}/export', [FinancialReportController::class, 'export'])->whereIn('report', array_keys(FinancialReportController::PAGES))->name('export');
                        Route::post('reconcile/{record}', [FinancialReportController::class, 'reconcile'])->name('reconcile');
                        Route::post('reconciliation/catch-up', [AccountingController::class, 'catchUp'])->name('catch-up');
                        Route::get('reconciliation/history/{table}', [FinancialReportController::class, 'historical'])
                            ->whereIn('table', array_keys(FinancialReports::HISTORICAL))->name('historical');
                        Route::post('reconciliation/{record}/historical', [AccountingController::class, 'acknowledge'])->name('acknowledge');
                        Route::post('reconciliation/{record}/drawer-variance', [AccountingController::class, 'variance'])->name('variance');
                        Route::get('settings', [AccountingController::class, 'settings'])->name('settings');
                        Route::post('settings/prepare', [AccountingController::class, 'setup'])->name('prepare');
                        Route::post('settings/initialize', [AccountingController::class, 'initialize'])->name('initialize');
                        Route::post('settings/preview', [AccountingController::class, 'preview'])->name('preview');
                        Route::post('settings/limits', [AccountingController::class, 'limits'])->name('limits');
                        Route::post('settings/years', [AccountingController::class, 'year'])->name('years.store');
                        Route::post('settings/years/{record}', [AccountingController::class, 'closeYear'])->whereNumber('record')->name('years.update');
                        Route::post('settings/periods/{record}', [AccountingController::class, 'period'])->name('periods.update');
                        Route::post('settings/mappings', [AccountingController::class, 'mapping'])->name('mappings.store');
                        Route::get('accounts/{record?}', [AccountingController::class, 'accounts'])->name('accounts');
                        Route::post('accounts/{record?}', [AccountingController::class, 'saveAccount'])->name('accounts.store');
                        Route::get('journals', [AccountingController::class, 'index'])->name('journals');
                        Route::get('journals/create', [AccountingController::class, 'form'])->name('journal.create');
                        Route::get('journals/{record}', [AccountingController::class, 'journal'])->name('journal');
                        Route::get('journals/{record}/edit', [AccountingController::class, 'form'])->name('journal.edit');
                        Route::get('journals/{record}/attachment', [AccountingController::class, 'download'])->name('journal.attachment');
                        Route::post('journals/{record?}', [AccountingController::class, 'saveJournal'])->name('journal.store');
                        Route::post('journals/{record}/{action}', [AccountingController::class, 'journalAction'])->whereIn('action', ['post', 'reverse'])->name('journal.action');
                    });
                Route::prefix('expenses')->name('expenses.')->middleware(RequireBusinessModule::class.':expenses')
                    ->where(['kind' => 'expense|income', 'record' => '[0-9]+'])->group(function (): void {
                        Route::get('{kind}', [OperatingDocumentController::class, 'index'])->name('index');
                        Route::get('{kind}/export', [OperatingDocumentController::class, 'export'])->name('export');
                        Route::post('{kind}/categories', [OperatingDocumentController::class, 'category'])->name('categories.store');
                        Route::get('{kind}/create', [OperatingDocumentController::class, 'form'])->name('create');
                        Route::post('{kind}/{record?}', [OperatingDocumentController::class, 'save'])->name('store');
                        Route::get('{kind}/{record}', [OperatingDocumentController::class, 'show'])->name('show');
                        Route::get('{kind}/{record}/edit', [OperatingDocumentController::class, 'form'])->name('edit');
                        Route::get('{kind}/{record}/attachment', [OperatingDocumentController::class, 'download'])->name('attachment');
                        Route::post('{kind}/{record}/payments/{payment}/reverse', [OperatingDocumentController::class, 'reversePayment'])
                            ->whereNumber('payment')->name('payment.reverse');
                        Route::post('{kind}/{record}/{action}', [OperatingDocumentController::class, 'action'])
                            ->whereIn('action', ['approve', 'pay', 'reverse', 'cancel'])->name('action');
                    });

                Route::prefix('quotations')->name('quotations.')->middleware(RequireBusinessModule::class.':quotations')
                    ->where(['quotation' => '[0-9]+'])->group(function (): void {
                        Route::get('/', [QuotationController::class, 'index'])->name('index');
                        Route::get('create', [QuotationController::class, 'form'])->name('create');
                        Route::post('/', [QuotationController::class, 'save'])->name('store');
                        Route::get('reports', [QuotationController::class, 'report'])->name('reports');
                        Route::get('reports/export', [QuotationController::class, 'export'])->name('export');
                        Route::get('settings', [QuotationController::class, 'settings'])->name('settings');
                        Route::put('settings', [QuotationController::class, 'saveSettings'])->name('settings.update');
                        Route::get('lookup/{directory}', [QuotationController::class, 'lookup'])->whereIn('directory', ['items', 'customers'])->name('lookup');
                        Route::post('customers', [QuotationController::class, 'createCustomer'])->name('customers.store');
                        Route::post('preview', [QuotationController::class, 'preview'])->name('preview');
                        Route::get('{quotation}', [QuotationController::class, 'show'])->name('show');
                        Route::get('{quotation}/edit', [QuotationController::class, 'form'])->name('edit');
                        Route::put('{quotation}', [QuotationController::class, 'save'])->name('update');
                        Route::get('{quotation}/document/{format}', [QuotationController::class, 'document'])->whereIn('format', ['print', 'pdf'])->name('document');
                        Route::post('{quotation}/{action}', [QuotationController::class, 'action'])
                            ->whereIn('action', ['finalize', 'send', 'accept', 'reject', 'cancel', 'expire', 'duplicate', 'revise', 'convert'])->name('action');
                    });

                Route::prefix('pos')->name('pos.')->where(['record' => '[0-9]+'])->group(function (): void {
                    // Shift recovery remains reachable after entitlement expiry.
                    Route::get('shifts', [PosRegisterController::class, 'shifts'])->name('shifts.index');
                    Route::get('shifts/{record}', [PosRegisterController::class, 'shift'])->name('shifts.show');
                    Route::post('shifts/{record}/close', [PosRegisterController::class, 'close'])->name('shifts.close');

                    Route::middleware(RequireBusinessModule::class.':pos')->group(function (): void {
                        Route::get('/', [PosSellingController::class, 'sell'])->name('sell');
                        Route::get('products', [PosSellingController::class, 'products'])->name('products');
                        Route::get('barcode', [PosSellingController::class, 'barcode'])->name('barcode');
                        Route::get('customers', [PosSellingController::class, 'customers'])->name('customers');
                        Route::post('customers', [PosSellingController::class, 'createCustomer'])->name('customers.store');
                        Route::post('quote', [PosSellingController::class, 'quote'])->name('quote');
                        Route::post('checkout', [PosSellingController::class, 'complete'])->name('checkout');

                        Route::get('counters', [PosRegisterController::class, 'counters'])->name('counters.index');
                        Route::get('counters/create', [PosRegisterController::class, 'counterForm'])->name('counters.create');
                        Route::post('counters', [PosRegisterController::class, 'saveCounter'])->name('counters.store');
                        Route::get('counters/{record}', [PosRegisterController::class, 'counter'])->name('counters.show');
                        Route::get('counters/{record}/edit', [PosRegisterController::class, 'counterForm'])->name('counters.edit');
                        Route::put('counters/{record}', [PosRegisterController::class, 'saveCounter'])->name('counters.update');
                        Route::post('shifts', [PosRegisterController::class, 'open'])->name('shifts.open');
                        Route::get('shifts/{record}/print', [PosRegisterController::class, 'printShift'])->name('shifts.print');
                        Route::post('shifts/{record}/movements', [PosRegisterController::class, 'movement'])->name('shifts.movements');

                        Route::get('held-bills', [PosSellingController::class, 'heldBills'])->name('holds.index');
                        Route::post('held-bills', [PosSellingController::class, 'hold'])->name('holds.save');
                        Route::get('held-bills/{record}', [PosSellingController::class, 'resume'])->name('holds.resume');
                        Route::post('held-bills/{record}/cancel', [PosSellingController::class, 'cancel'])->name('holds.cancel');
                        Route::get('discount-approvals', [PosSellingController::class, 'approvals'])->name('approvals.index');
                        Route::post('discount-approvals', [PosSellingController::class, 'requestApproval'])->name('approval.request');
                        Route::post('discount-approvals/{record}', [PosSellingController::class, 'approve'])->name('approvals.approve');

                        Route::get('transactions', [PosHistoryController::class, 'transactions'])->name('transactions.index');
                        Route::get('transactions/{record}', [PosHistoryController::class, 'transaction'])->name('transactions.show');
                        Route::get('transactions/{record}/receipt', [PosHistoryController::class, 'receipt'])->name('transactions.receipt');
                        Route::post('transactions/{record}/returns', [PosHistoryController::class, 'recordReturn'])->name('transactions.returns');
                        Route::post('transactions/{record}/refunds', [PosHistoryController::class, 'refund'])->name('transactions.refunds');
                        Route::get('reports', [PosHistoryController::class, 'report'])->name('reports.index');
                        Route::get('reports/export', [PosHistoryController::class, 'export'])->name('reports.export');
                        Route::get('settings', [PosRegisterController::class, 'settings'])->name('settings.edit');
                        Route::put('settings', [PosRegisterController::class, 'saveSettings'])->name('settings.update');
                    });
                });

                Route::get('/settings', [BusinessSettingsController::class, 'edit'])
                    ->can('manageBusinessSettings', 'tenant')->name('settings.edit');
                Route::put('/settings', [BusinessSettingsController::class, 'update'])
                    ->can('manageBusinessSettings', 'tenant')->name('settings.update');
                Route::resource('members', BusinessMemberController::class)
                    ->only(['index', 'store', 'edit', 'update'])
                    ->parameters(['members' => 'membership'])
                    ->middleware('can:manageBusinessMembers,tenant');
            });
        });

        Route::get('/help', [AdminHelpController::class, 'index'])
            ->middleware('permission:admin_help.view')
            ->name('help.index');
        Route::get('/help/{slug}', [AdminHelpController::class, 'show'])
            ->middleware('permission:admin_help.view')
            ->where('slug', '[A-Za-z0-9-]+')
            ->name('help.show');

        Route::prefix('system-health')->name('system-health.')->group(function () {
            Route::get('/', [SystemHealthController::class, 'dashboard'])
                ->middleware('permission:system_health.view')
                ->name('dashboard');
            Route::post('/run', [SystemHealthController::class, 'run'])
                ->middleware('permission:system_health.run')
                ->name('run');
            Route::get('/report', [SystemHealthController::class, 'report'])
                ->middleware('permission:system_health.view')
                ->name('report');
            Route::post('/cache-clear', [SystemHealthController::class, 'clearCache'])
                ->middleware('permission:system_health.fix')
                ->name('cache.clear');
            Route::post('/storage-link', [SystemHealthController::class, 'storageLink'])
                ->middleware('permission:system_health.fix')
                ->name('storage.link');
        });

        Route::prefix('maintenance-tools')->name('maintenance-tools.')->group(function () {
            Route::get('/', [MaintenanceToolController::class, 'index'])
                ->middleware('permission:maintenance_tools.view')
                ->name('index');
            Route::post('/clear-cache', [MaintenanceToolController::class, 'clearCache'])
                ->middleware('permission:maintenance_tools.run')
                ->name('clear-cache');
            Route::post('/clear-config', [MaintenanceToolController::class, 'clearConfig'])
                ->middleware('permission:maintenance_tools.run')
                ->name('clear-config');
            Route::post('/clear-route', [MaintenanceToolController::class, 'clearRoute'])
                ->middleware('permission:maintenance_tools.run')
                ->name('clear-route');
            Route::post('/clear-view', [MaintenanceToolController::class, 'clearView'])
                ->middleware('permission:maintenance_tools.run')
                ->name('clear-view');
            Route::post('/optimize-clear', [MaintenanceToolController::class, 'optimizeClear'])
                ->middleware('permission:maintenance_tools.run')
                ->name('optimize-clear');
            Route::post('/clear-compiled', [MaintenanceToolController::class, 'clearCompiled'])
                ->middleware('permission:maintenance_tools.run')
                ->name('clear-compiled');
            Route::post('/check-storage', [MaintenanceToolController::class, 'checkStorage'])
                ->middleware('permission:maintenance_tools.run')
                ->name('check-storage');
            Route::post('/storage-link', [MaintenanceToolController::class, 'createStorageLink'])
                ->middleware('permission:maintenance_tools.run')
                ->name('storage-link');
            Route::post('/config-cache', [MaintenanceToolController::class, 'rebuildConfigCache'])
                ->middleware('permission:maintenance_tools.run')
                ->name('config-cache');
            Route::post('/route-cache', [MaintenanceToolController::class, 'rebuildRouteCache'])
                ->middleware('permission:maintenance_tools.run')
                ->name('route-cache');
            Route::post('/view-cache', [MaintenanceToolController::class, 'rebuildViewCache'])
                ->middleware('permission:maintenance_tools.run')
                ->name('view-cache');
            Route::get('/logs', [MaintenanceToolController::class, 'logs'])
                ->middleware('permission:maintenance_tools.logs')
                ->name('logs');
        });

        Route::prefix('custom-error-pages')->name('custom-error-pages.')->group(function () {
            Route::get('/', [CustomErrorPageController::class, 'index'])
                ->middleware('permission:custom_error_pages.view')
                ->name('index');
            Route::get('/{customErrorPage}/edit', [CustomErrorPageController::class, 'edit'])
                ->middleware('permission:custom_error_pages.edit')
                ->where('customErrorPage', '[0-9]{3}')
                ->name('edit');
            Route::put('/{customErrorPage}', [CustomErrorPageController::class, 'update'])
                ->middleware('permission:custom_error_pages.edit')
                ->where('customErrorPage', '[0-9]{3}')
                ->name('update');
            Route::get('/{customErrorPage}/preview', [CustomErrorPageController::class, 'preview'])
                ->middleware('permission:custom_error_pages.preview')
                ->where('customErrorPage', '[0-9]{3}')
                ->name('preview');
            Route::post('/{customErrorPage}/reset', [CustomErrorPageController::class, 'reset'])
                ->middleware('permission:custom_error_pages.reset')
                ->where('customErrorPage', '[0-9]{3}')
                ->name('reset');
            Route::patch('/{customErrorPage}/toggle-status', [CustomErrorPageController::class, 'toggleStatus'])
                ->middleware('permission:custom_error_pages.edit')
                ->where('customErrorPage', '[0-9]{3}')
                ->name('toggle-status');
        });

        Route::middleware('permission:module_manager.manage')->group(function (): void {
            Route::get('/modules', [ModuleManagerController::class, 'index'])->name('modules.index');
            Route::put('/tenants/{tenant}/modules', [ModuleManagerController::class, 'updateBusiness'])->name('tenants.modules.update');
            Route::get('/subscription-plans/{subscriptionPlan}/modules', [ModuleManagerController::class, 'editPlan'])->name('subscription-plans.modules.edit');
            Route::put('/subscription-plans/{subscriptionPlan}/modules', [ModuleManagerController::class, 'updatePlan'])->name('subscription-plans.modules.update');
        });

        Route::get('/subscriptions', SubscriptionDashboardController::class)
            ->middleware('permission:subscriptions.dashboard')
            ->name('subscriptions.dashboard');
        Route::patch('/subscription-plans/{subscriptionPlan}/toggle-status', [SubscriptionPlanController::class, 'toggleStatus'])
            ->middleware('permission:subscription_plans.edit')
            ->name('subscription-plans.toggle-status');
        Route::resource('/subscription-plans', SubscriptionPlanController::class)
            ->parameters(['subscription-plans' => 'subscriptionPlan'])
            ->middlewareFor(['index', 'show'], 'permission:subscription_plans.view')
            ->middlewareFor(['create', 'store'], 'permission:subscription_plans.create')
            ->middlewareFor(['edit', 'update'], 'permission:subscription_plans.edit')
            ->middlewareFor('destroy', 'permission:subscription_plans.delete');
        Route::post('/tenant-subscriptions/{tenantSubscription}/renew', [TenantSubscriptionController::class, 'renew'])
            ->middleware('permission:tenant_subscriptions.renew')
            ->name('tenant-subscriptions.renew');
        Route::resource('/tenant-subscriptions', TenantSubscriptionController::class)
            ->parameters(['tenant-subscriptions' => 'tenantSubscription'])
            ->middlewareFor(['index', 'show'], 'permission:tenant_subscriptions.view')
            ->middlewareFor(['create', 'store'], 'permission:tenant_subscriptions.create')
            ->middlewareFor(['edit', 'update'], 'permission:tenant_subscriptions.edit')
            ->middlewareFor('destroy', 'permission:tenant_subscriptions.delete');
        Route::resource('/tenant-payments', TenantPaymentController::class)
            ->parameters(['tenant-payments' => 'tenantPayment'])
            ->middlewareFor(['index', 'show'], 'permission:tenant_payments.view')
            ->middlewareFor(['create', 'store'], 'permission:tenant_payments.create')
            ->middlewareFor(['edit', 'update'], 'permission:tenant_payments.edit')
            ->middlewareFor('destroy', 'permission:tenant_payments.delete');
        Route::get('/tenant-invoices/{tenantInvoice}/print', [TenantInvoiceController::class, 'printView'])
            ->middleware('permission:tenant_invoices.print')
            ->name('tenant-invoices.print');
        Route::resource('/tenant-invoices', TenantInvoiceController::class)
            ->parameters(['tenant-invoices' => 'tenantInvoice'])
            ->middlewareFor(['index', 'show'], 'permission:tenant_invoices.view')
            ->middlewareFor(['create', 'store'], 'permission:tenant_invoices.create')
            ->middlewareFor(['edit', 'update'], 'permission:tenant_invoices.edit')
            ->middlewareFor('destroy', 'permission:tenant_invoices.delete');

        Route::get('/proposals/{proposal}/print', [ProposalController::class, 'print'])
            ->middleware('permission:proposals.print')
            ->name('proposals.print');
        Route::post('/proposals/{proposal}/duplicate', [ProposalController::class, 'duplicate'])
            ->middleware('permission:proposals.create')
            ->name('proposals.duplicate');
        Route::get('/proposals/{proposal}/follow-up', [FollowUpMessageTemplateController::class, 'useForProposal'])
            ->middleware(['permission:follow_up_templates.use', 'permission:proposals.view'])
            ->name('proposals.follow-up');
        Route::patch('/proposals/{proposal}/mark-sent', [ProposalController::class, 'markSent'])
            ->middleware('permission:proposals.status')
            ->name('proposals.mark-sent');
        Route::patch('/proposals/{proposal}/mark-accepted', [ProposalController::class, 'markAccepted'])
            ->middleware('permission:proposals.status')
            ->name('proposals.mark-accepted');
        Route::patch('/proposals/{proposal}/mark-rejected', [ProposalController::class, 'markRejected'])
            ->middleware('permission:proposals.status')
            ->name('proposals.mark-rejected');
        Route::patch('/proposals/{proposal}/toggle-public', [ProposalController::class, 'togglePublic'])
            ->middleware('permission:proposals.edit')
            ->name('proposals.toggle-public');
        Route::patch('/proposals/{proposal}/regenerate-token', [ProposalController::class, 'regenerateToken'])
            ->middleware('permission:proposals.edit')
            ->name('proposals.regenerate-token');
        Route::resource('/proposals', ProposalController::class)
            ->middlewareFor(['index', 'show'], 'permission:proposals.view')
            ->middlewareFor(['create', 'store'], 'permission:proposals.create')
            ->middlewareFor(['edit', 'update'], 'permission:proposals.edit')
            ->middlewareFor('destroy', 'permission:proposals.delete');
        Route::get('/client-requirements/{clientRequirement}/print', [ClientRequirementController::class, 'print'])
            ->middleware('permission:client_requirements.view')
            ->name('client-requirements.print');
        Route::post('/client-requirements/{clientRequirement}/copy-link', [ClientRequirementController::class, 'copyLink'])
            ->middleware('permission:client_requirements.edit')
            ->name('client-requirements.copy-link');
        Route::patch('/client-requirements/{clientRequirement}/toggle-public', [ClientRequirementController::class, 'togglePublic'])
            ->middleware('permission:client_requirements.edit')
            ->name('client-requirements.toggle-public');
        Route::patch('/client-requirements/{clientRequirement}/mark-reviewed', [ClientRequirementController::class, 'markReviewed'])
            ->middleware('permission:client_requirements.status')
            ->name('client-requirements.mark-reviewed');
        Route::patch('/client-requirements/{clientRequirement}/mark-completed', [ClientRequirementController::class, 'markCompleted'])
            ->middleware('permission:client_requirements.status')
            ->name('client-requirements.mark-completed');
        Route::get('/client-requirements/{clientRequirement}/files/{file}/download', [ClientRequirementController::class, 'downloadFile'])
            ->middleware('permission:client_requirements.files')
            ->name('client-requirements.files.download');
        Route::resource('/client-requirements', ClientRequirementController::class)
            ->parameters(['client-requirements' => 'clientRequirement'])
            ->middlewareFor(['index', 'show'], 'permission:client_requirements.view')
            ->middlewareFor(['create', 'store'], 'permission:client_requirements.create')
            ->middlewareFor(['edit', 'update'], 'permission:client_requirements.edit')
            ->middlewareFor('destroy', 'permission:client_requirements.delete');
        Route::get('/client-projects/{clientProject}/print', [ClientProjectController::class, 'print'])
            ->middleware('permission:client_projects.print')
            ->name('client-projects.print');
        Route::patch('/client-projects/{clientProject}/change-stage', [ClientProjectController::class, 'changeStage'])
            ->middleware('permission:client_projects.status')
            ->name('client-projects.change-stage');
        Route::patch('/client-projects/{clientProject}/mark-completed', [ClientProjectController::class, 'markCompleted'])
            ->middleware('permission:client_projects.status')
            ->name('client-projects.mark-completed');
        Route::patch('/client-projects/{clientProject}/cancel', [ClientProjectController::class, 'cancel'])
            ->middleware('permission:client_projects.status')
            ->name('client-projects.cancel');
        Route::post('/client-projects/{clientProject}/tasks', [ClientProjectController::class, 'addTask'])
            ->middleware('permission:client_projects.tasks')
            ->name('client-projects.add-task');
        Route::patch('/client-projects/{clientProject}/tasks/{task}', [ClientProjectController::class, 'updateTask'])
            ->middleware('permission:client_projects.tasks')
            ->name('client-projects.update-task');
        Route::delete('/client-projects/{clientProject}/tasks/{task}', [ClientProjectController::class, 'deleteTask'])
            ->middleware('permission:client_projects.tasks')
            ->name('client-projects.delete-task');
        Route::post('/client-projects/{clientProject}/notes', [ClientProjectController::class, 'addNote'])
            ->middleware('permission:client_projects.notes')
            ->name('client-projects.add-note');
        Route::delete('/client-projects/{clientProject}/notes/{note}', [ClientProjectController::class, 'deleteNote'])
            ->middleware('permission:client_projects.notes')
            ->name('client-projects.delete-note');
        Route::resource('/client-projects', ClientProjectController::class)
            ->parameters(['client-projects' => 'clientProject'])
            ->middlewareFor(['index', 'show'], 'permission:client_projects.view')
            ->middlewareFor(['create', 'store'], 'permission:client_projects.create')
            ->middlewareFor(['edit', 'update'], 'permission:client_projects.edit')
            ->middlewareFor('destroy', 'permission:client_projects.delete');
        Route::get('/client-handover-notes/{clientHandoverNote}/print', [ClientHandoverNoteController::class, 'print'])
            ->middleware('permission:client_handover_notes.print')
            ->name('client-handover-notes.print');
        Route::post('/client-handover-notes/{clientHandoverNote}/duplicate', [ClientHandoverNoteController::class, 'duplicate'])
            ->middleware('permission:client_handover_notes.create')
            ->name('client-handover-notes.duplicate');
        Route::patch('/client-handover-notes/{clientHandoverNote}/mark-ready', [ClientHandoverNoteController::class, 'markReady'])
            ->middleware('permission:client_handover_notes.status')
            ->name('client-handover-notes.mark-ready');
        Route::patch('/client-handover-notes/{clientHandoverNote}/mark-delivered', [ClientHandoverNoteController::class, 'markDelivered'])
            ->middleware('permission:client_handover_notes.status')
            ->name('client-handover-notes.mark-delivered');
        Route::patch('/client-handover-notes/{clientHandoverNote}/mark-accepted', [ClientHandoverNoteController::class, 'markAccepted'])
            ->middleware('permission:client_handover_notes.status')
            ->name('client-handover-notes.mark-accepted');
        Route::patch('/client-handover-notes/{clientHandoverNote}/toggle-public', [ClientHandoverNoteController::class, 'togglePublic'])
            ->middleware('permission:client_handover_notes.public_link')
            ->name('client-handover-notes.toggle-public');
        Route::patch('/client-handover-notes/{clientHandoverNote}/regenerate-token', [ClientHandoverNoteController::class, 'regenerateToken'])
            ->middleware('permission:client_handover_notes.public_link')
            ->name('client-handover-notes.regenerate-token');
        Route::resource('/client-handover-notes', ClientHandoverNoteController::class)
            ->parameters(['client-handover-notes' => 'clientHandoverNote'])
            ->middlewareFor(['index', 'show'], 'permission:client_handover_notes.view')
            ->middlewareFor(['create', 'store'], 'permission:client_handover_notes.create')
            ->middlewareFor(['edit', 'update'], 'permission:client_handover_notes.edit')
            ->middlewareFor('destroy', 'permission:client_handover_notes.delete');
        Route::post('/qa-checklist-templates/{qaChecklistTemplate}/duplicate', [QaChecklistTemplateController::class, 'duplicate'])
            ->middleware('permission:qa_templates.create')
            ->name('qa-checklist-templates.duplicate');
        Route::patch('/qa-checklist-templates/{qaChecklistTemplate}/toggle-status', [QaChecklistTemplateController::class, 'toggleStatus'])
            ->middleware('permission:qa_templates.edit')
            ->name('qa-checklist-templates.toggle-status');
        Route::resource('/qa-checklist-templates', QaChecklistTemplateController::class)
            ->parameters(['qa-checklist-templates' => 'qaChecklistTemplate'])
            ->middlewareFor(['index', 'show'], 'permission:qa_templates.view')
            ->middlewareFor(['create', 'store'], 'permission:qa_templates.create')
            ->middlewareFor(['edit', 'update'], 'permission:qa_templates.edit')
            ->middlewareFor('destroy', 'permission:qa_templates.delete');
        Route::get('/qa-checklist-runs/{qaChecklistRun}/print', [QaChecklistRunController::class, 'print'])
            ->middleware('permission:qa_runs.print')
            ->name('qa-checklist-runs.print');
        Route::patch('/qa-checklist-runs/{qaChecklistRun}/items/{item}', [QaChecklistRunController::class, 'updateItem'])
            ->middleware('permission:qa_runs.edit')
            ->name('qa-checklist-runs.update-item');
        Route::patch('/qa-checklist-runs/{qaChecklistRun}/mark-passed', [QaChecklistRunController::class, 'markPassed'])
            ->middleware('permission:qa_runs.status')
            ->name('qa-checklist-runs.mark-passed');
        Route::patch('/qa-checklist-runs/{qaChecklistRun}/mark-needs-fix', [QaChecklistRunController::class, 'markNeedsFix'])
            ->middleware('permission:qa_runs.status')
            ->name('qa-checklist-runs.mark-needs-fix');
        Route::patch('/qa-checklist-runs/{qaChecklistRun}/approve', [QaChecklistRunController::class, 'approve'])
            ->middleware('permission:qa_runs.approve')
            ->name('qa-checklist-runs.approve');
        Route::resource('/qa-checklist-runs', QaChecklistRunController::class)
            ->parameters(['qa-checklist-runs' => 'qaChecklistRun'])
            ->middlewareFor(['index', 'show'], 'permission:qa_runs.view')
            ->middlewareFor(['create', 'store'], 'permission:qa_runs.create')
            ->middlewareFor(['edit', 'update'], 'permission:qa_runs.edit')
            ->middlewareFor('destroy', 'permission:qa_runs.delete');
        Route::post('/portfolios/sort', [PortfolioController::class, 'sort'])
            ->middleware('permission:portfolios.edit')
            ->name('portfolios.sort');
        Route::post('/portfolios/{portfolio}/duplicate', [PortfolioController::class, 'duplicate'])
            ->middleware('permission:portfolios.create')
            ->name('portfolios.duplicate');
        Route::patch('/portfolios/{portfolio}/toggle-status', [PortfolioController::class, 'toggleStatus'])
            ->middleware('permission:portfolios.status')
            ->name('portfolios.toggle-status');
        Route::patch('/portfolios/{portfolio}/toggle-featured', [PortfolioController::class, 'toggleFeatured'])
            ->middleware('permission:portfolios.status')
            ->name('portfolios.toggle-featured');
        Route::resource('/portfolios', PortfolioController::class)
            ->middlewareFor(['index', 'show'], 'permission:portfolios.view')
            ->middlewareFor(['create', 'store'], 'permission:portfolios.create')
            ->middlewareFor(['edit', 'update'], 'permission:portfolios.edit')
            ->middlewareFor('destroy', 'permission:portfolios.delete');
        Route::resource('/portfolio-categories', PortfolioCategoryController::class)
            ->parameters(['portfolio-categories' => 'portfolioCategory'])
            ->except('show')
            ->middlewareFor('index', 'permission:portfolio_categories.view')
            ->middlewareFor(['create', 'store'], 'permission:portfolio_categories.create')
            ->middlewareFor(['edit', 'update'], 'permission:portfolio_categories.edit')
            ->middlewareFor('destroy', 'permission:portfolio_categories.delete');
        Route::post('/service-packages/sort', [ServicePackageController::class, 'sort'])
            ->middleware('permission:service_packages.edit')
            ->name('service-packages.sort');
        Route::post('/service-packages/{servicePackage}/duplicate', [ServicePackageController::class, 'duplicate'])
            ->middleware('permission:service_packages.create')
            ->name('service-packages.duplicate');
        Route::patch('/service-packages/{servicePackage}/toggle-status', [ServicePackageController::class, 'toggleStatus'])
            ->middleware('permission:service_packages.status')
            ->name('service-packages.toggle-status');
        Route::resource('/service-packages', ServicePackageController::class)
            ->parameters(['service-packages' => 'servicePackage'])
            ->middlewareFor(['index', 'show'], 'permission:service_packages.view')
            ->middlewareFor(['create', 'store'], 'permission:service_packages.create')
            ->middlewareFor(['edit', 'update'], 'permission:service_packages.edit')
            ->middlewareFor('destroy', 'permission:service_packages.delete');
        Route::post('/follow-up-templates/render', [FollowUpMessageTemplateController::class, 'render'])
            ->middleware('permission:follow_up_templates.use')
            ->name('follow-up-templates.render');
        Route::get('/follow-up-templates/{followUpTemplate}/preview', [FollowUpMessageTemplateController::class, 'preview'])
            ->middleware('permission:follow_up_templates.preview')
            ->name('follow-up-templates.preview');
        Route::post('/follow-up-templates/{followUpTemplate}/duplicate', [FollowUpMessageTemplateController::class, 'duplicate'])
            ->middleware('permission:follow_up_templates.create')
            ->name('follow-up-templates.duplicate');
        Route::patch('/follow-up-templates/{followUpTemplate}/toggle-status', [FollowUpMessageTemplateController::class, 'toggleStatus'])
            ->middleware('permission:follow_up_templates.edit')
            ->name('follow-up-templates.toggle-status');
        Route::resource('/follow-up-templates', FollowUpMessageTemplateController::class)
            ->parameters(['follow-up-templates' => 'followUpTemplate'])
            ->middlewareFor(['index', 'show'], 'permission:follow_up_templates.view')
            ->middlewareFor(['create', 'store'], 'permission:follow_up_templates.create')
            ->middlewareFor(['edit', 'update'], 'permission:follow_up_templates.edit')
            ->middlewareFor('destroy', 'permission:follow_up_templates.delete');

        Route::get('/tenants', [TenantController::class, 'index'])
            ->middleware('permission:tenants.view')
            ->name('tenants.index');
        Route::get('/tenants/create', [TenantController::class, 'create'])
            ->middleware('permission:tenants.create')
            ->name('tenants.create');
        Route::post('/tenants', [TenantController::class, 'store'])
            ->middleware('permission:tenants.create')
            ->name('tenants.store');
        Route::post('/tenants/switch', [TenantController::class, 'switch'])
            ->middleware('permission:tenants.switch')
            ->name('tenants.switch');
        Route::get('/tenants/{tenant}', [TenantController::class, 'show'])
            ->middleware('permission:tenants.view')
            ->name('tenants.show');
        Route::get('/tenants/{tenant}/edit', [TenantController::class, 'edit'])
            ->middleware('permission:tenants.edit')
            ->name('tenants.edit');
        Route::put('/tenants/{tenant}', [TenantController::class, 'update'])
            ->middleware('permission:tenants.edit')
            ->name('tenants.update');
        Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy'])
            ->middleware('permission:tenants.delete')
            ->name('tenants.destroy');
        Route::get('/tenants/{tenant}/settings', [TenantSettingController::class, 'edit'])
            ->middleware('permission:tenants.settings')
            ->name('tenants.settings.edit');
        Route::put('/tenants/{tenant}/settings', [TenantSettingController::class, 'update'])
            ->middleware('permission:tenants.settings')
            ->name('tenants.settings.update');
        Route::prefix('tenants/{tenant}')->name('tenants.')->scopeBindings()->group(function (): void {
            Route::resource('members', BusinessMemberController::class)
                ->only(['index', 'store', 'edit', 'update'])
                ->parameters(['members' => 'membership'])
                ->middleware('permission:tenants.edit');
        });

        Route::get('/demo-setup', [DemoSetupController::class, 'index'])
            ->middleware('permission:demo_setup.view')
            ->name('demo-setup.index');
        Route::get('/demo-setup/create', [DemoSetupController::class, 'create'])
            ->middleware('permission:demo_setup.view')
            ->name('demo-setup.create');
        Route::post('/demo-setup', [DemoSetupController::class, 'store'])
            ->middleware('permission:demo_setup.run')
            ->name('demo-setup.store');
        Route::get('/demo-setup/logs', [DemoSetupController::class, 'logs'])
            ->middleware('permission:demo_setup.logs')
            ->name('demo-setup.logs');
        Route::get('/demo-setup/logs/{demoSetupLog}', [DemoSetupController::class, 'showLog'])
            ->middleware('permission:demo_setup.logs')
            ->name('demo-setup.logs.show');

        Route::resource('/tenant-templates', TenantTemplateController::class)
            ->parameters(['tenant-templates' => 'tenantTemplate'])
            ->middlewareFor(['index', 'show'], 'permission:tenant_templates.view')
            ->middlewareFor(['create', 'store'], 'permission:tenant_templates.create')
            ->middlewareFor(['edit', 'update'], 'permission:tenant_templates.edit')
            ->middlewareFor('destroy', 'permission:tenant_templates.delete');
        Route::get('/tenant-cloner', [TenantClonerController::class, 'create'])
            ->middleware('permission:tenant_cloner.view')
            ->name('tenant-cloner.create');
        Route::post('/tenant-cloner/preview', [TenantClonerController::class, 'preview'])
            ->middleware('permission:tenant_cloner.view,tenant_cloner.clone')
            ->name('tenant-cloner.preview');
        Route::post('/tenant-cloner/clone', [TenantClonerController::class, 'clone'])
            ->middleware('permission:tenant_cloner.clone')
            ->name('tenant-cloner.clone');
        Route::get('/tenant-cloner/logs', [TenantClonerController::class, 'logs'])
            ->middleware('permission:tenant_clone_logs.view')
            ->name('tenant-cloner.logs');
        Route::get('/tenant-cloner/logs/{tenantCloneLog}', [TenantClonerController::class, 'showLog'])
            ->middleware('permission:tenant_clone_logs.view')
            ->name('tenant-cloner.logs.show');

        Route::prefix('api/notifications')->name('api.notifications.')->group(function () {
            Route::get('/', [AdminNotificationApiController::class, 'index'])
                ->middleware('permission:notifications.view')->name('index');
            Route::get('/unread-count', [AdminNotificationApiController::class, 'unreadCount'])
                ->middleware('permission:notifications.view')->name('unread-count');
            Route::post('/mark-all-as-read', [AdminNotificationApiController::class, 'markAllRead'])
                ->middleware('permission:notifications.mark_read')->name('mark-all-read');
            Route::post('/{notification}/mark-as-read', [AdminNotificationApiController::class, 'markRead'])
                ->middleware('permission:notifications.mark_read')->name('mark-read');
            Route::delete('/{notification}', [AdminNotificationApiController::class, 'destroy'])
                ->middleware('permission:notifications.delete')->name('destroy');
        });
        Route::get('/api/media-picker', [MediaPickerController::class, 'index'])
            ->middleware('permission:media_library.view,media_picker.use')
            ->name('api.media-picker.index');
        Route::get('/api/media-picker/{mediaFile}', [MediaPickerController::class, 'show'])
            ->middleware('permission:media_library.view,media_picker.use')
            ->name('api.media-picker.show');
        Route::post('/notifications/mark-all-as-read', [NotificationController::class, 'markAllRead'])
            ->middleware('permission:notifications.mark_read')->name('notifications.mark-all-read');
        Route::post('/notifications/{notification}/mark-as-read', [NotificationController::class, 'markRead'])
            ->middleware('permission:notifications.mark_read')->name('notifications.mark-read');
        Route::delete('/notifications/bulk-delete', [NotificationController::class, 'bulkDestroy'])
            ->middleware('permission:notifications.delete')->name('notifications.bulk-destroy');
        Route::resource('/notifications', NotificationController::class)
            ->only(['index', 'show', 'destroy'])
            ->middlewareFor(['index', 'show'], 'permission:notifications.view')
            ->middlewareFor('destroy', 'permission:notifications.delete');
        Route::get('/email-templates/{emailTemplate}/preview', [EmailTemplateController::class, 'preview'])
            ->middleware('permission:email_templates.preview')->name('email-templates.preview');
        Route::patch('/email-templates/{emailTemplate}/toggle-status', [EmailTemplateController::class, 'toggleStatus'])
            ->middleware('permission:email_templates.edit')->name('email-templates.toggle-status');
        Route::resource('/email-templates', EmailTemplateController::class)
            ->parameters(['email-templates' => 'emailTemplate'])
            ->middlewareFor(['index', 'show'], 'permission:email_templates.view')
            ->middlewareFor(['create', 'store'], 'permission:email_templates.create')
            ->middlewareFor(['edit', 'update'], 'permission:email_templates.edit')
            ->middlewareFor('destroy', 'permission:email_templates.delete');
        Route::get('/email-automation', [EmailAutomationSettingController::class, 'edit'])
            ->middleware('permission:email_automation.view')->name('email-automation.edit');
        Route::put('/email-automation', [EmailAutomationSettingController::class, 'update'])
            ->middleware('permission:email_automation.edit')->name('email-automation.update');
        Route::get('/mail-settings', [MailSettingController::class, 'edit'])
            ->middleware('permission:mail_settings.view')->name('mail-settings.edit');
        Route::put('/mail-settings', [MailSettingController::class, 'update'])
            ->middleware('permission:mail_settings.edit')->name('mail-settings.update');
        Route::post('/mail-settings/test', [MailSettingController::class, 'test'])
            ->middleware('permission:mail_settings.test')->name('mail-settings.test');
        Route::resource('/mail-logs', MailLogController::class)
            ->parameters(['mail-logs' => 'mailLog'])
            ->only(['index', 'show', 'destroy'])
            ->middlewareFor(['index', 'show'], 'permission:mail_logs.view')
            ->middlewareFor('destroy', 'permission:mail_logs.delete');
        Route::get('/settings', [WebsiteSettingController::class, 'edit'])
            ->middleware('permission:website_settings.view')->name('settings.edit');
        Route::put('/settings', [WebsiteSettingController::class, 'update'])
            ->middleware('permission:website_settings.edit')->name('settings.update');
        Route::get('/website/settings', [WebsiteSettingController::class, 'edit'])
            ->middleware('permission:website_settings.view')->name('website.settings.edit');
        Route::put('/website/settings', [WebsiteSettingController::class, 'update'])
            ->middleware('permission:website_settings.edit')->name('website.settings.update');
        Route::get('/website/theme-settings', [ThemeSettingController::class, 'edit'])
            ->middleware('permission:theme_settings.view')->name('website.theme-settings.edit');
        Route::put('/website/theme-settings', [ThemeSettingController::class, 'update'])
            ->middleware('permission:theme_settings.edit')->name('website.theme-settings.update');
        Route::post('/website/theme-settings/reset', [ThemeSettingController::class, 'reset'])
            ->middleware('permission:theme_settings.edit')->name('website.theme-settings.reset');
        Route::get('/website/maintenance', [MaintenanceSettingController::class, 'edit'])
            ->middleware('permission:maintenance.view')->name('website.maintenance.edit');
        Route::put('/website/maintenance', [MaintenanceSettingController::class, 'update'])
            ->middleware('permission:maintenance.edit')->name('website.maintenance.update');
        Route::patch('/website/homepage-sections/{homepageSection}/toggle-status', [HomepageSectionController::class, 'toggleStatus'])
            ->middleware('permission:homepage_sections.edit')
            ->name('website.homepage-sections.toggle-status');
        Route::resource('/website/homepage-sections', HomepageSectionController::class)
            ->parameters(['homepage-sections' => 'homepageSection'])
            ->except('show')
            ->names('website.homepage-sections')
            ->middlewareFor('index', 'permission:homepage_sections.view')
            ->middlewareFor(['create', 'store'], 'permission:homepage_sections.create')
            ->middlewareFor(['edit', 'update'], 'permission:homepage_sections.edit')
            ->middlewareFor('destroy', 'permission:homepage_sections.delete');
        Route::patch('/website/page-blocks/{pageBlock}/toggle-status', [PageBlockController::class, 'toggleStatus'])
            ->middleware('permission:page_blocks.edit')
            ->name('website.page-blocks.toggle-status');
        Route::resource('/website/page-blocks', PageBlockController::class)
            ->parameters(['page-blocks' => 'pageBlock'])
            ->names('website.page-blocks')
            ->middlewareFor(['index', 'show'], 'permission:page_blocks.view')
            ->middlewareFor(['create', 'store'], 'permission:page_blocks.create')
            ->middlewareFor(['edit', 'update'], 'permission:page_blocks.edit')
            ->middlewareFor('destroy', 'permission:page_blocks.delete');
        Route::patch('/website/media-library/{mediaFile}/toggle-status', [MediaLibraryController::class, 'toggleStatus'])
            ->middleware('permission:media_library.edit')
            ->name('website.media-library.toggle-status');
        Route::resource('/website/media-library', MediaLibraryController::class)
            ->parameters(['media-library' => 'mediaFile'])
            ->names('website.media-library')
            ->middlewareFor(['index', 'show'], 'permission:media_library.view')
            ->middlewareFor(['create', 'store'], 'permission:media_library.create')
            ->middlewareFor(['edit', 'update'], 'permission:media_library.edit')
            ->middlewareFor('destroy', 'permission:media_library.delete');
        Route::patch('/leads/{lead}/status', [LeadController::class, 'updateStatus'])
            ->middleware('permission:leads.edit')->name('leads.status.update');
        Route::get('/leads/{lead}/follow-up', [FollowUpMessageTemplateController::class, 'useForLead'])
            ->middleware(['permission:follow_up_templates.use', 'permission:leads.view'])
            ->name('leads.follow-up');
        Route::post('/leads/{lead}/notes', [LeadNoteController::class, 'store'])
            ->middleware('permission:leads.edit')->name('leads.notes.store');
        Route::delete('/leads/{lead}/notes/{leadNote}', [LeadNoteController::class, 'destroy'])
            ->middleware('permission:leads.edit')
            ->name('leads.notes.destroy');
        Route::resource('/leads', LeadController::class)
            ->middlewareFor(['index', 'show'], 'permission:leads.view')
            ->middlewareFor(['create', 'store'], 'permission:leads.create')
            ->middlewareFor(['edit', 'update'], 'permission:leads.edit')
            ->middlewareFor('destroy', 'permission:leads.delete');
        Route::get('/backups/{backup}/download', [BackupController::class, 'download'])
            ->middleware('permission:backups.download')->name('backups.download');
        Route::resource('/backups', BackupController::class)
            ->only(['index', 'create', 'store', 'show', 'destroy'])
            ->middlewareFor(['index', 'show'], 'permission:backups.view')
            ->middlewareFor(['create', 'store'], 'permission:backups.create')
            ->middlewareFor('destroy', 'permission:backups.delete');
        Route::get('/restore', [RestoreController::class, 'index'])
            ->middleware('permission:restore.view')
            ->name('restore.index');
        Route::get('/restore/create', [RestoreController::class, 'create'])
            ->middleware('permission:restore.create')
            ->name('restore.create');
        Route::post('/restore/preview', [RestoreController::class, 'preview'])
            ->middleware('permission:restore.create')
            ->name('restore.preview');
        Route::post('/restore/process', [RestoreController::class, 'process'])
            ->middleware('permission:restore.process')
            ->name('restore.process');
        Route::get('/restore/logs', [RestoreController::class, 'logs'])
            ->middleware('permission:restore.logs')
            ->name('restore.logs');
        Route::get('/restore/logs/{restoreLog}', [RestoreController::class, 'showLog'])
            ->middleware('permission:restore.logs')
            ->name('restore.logs.show');
        Route::resource('/activity-logs', ActivityLogController::class)
            ->parameters(['activity-logs' => 'activityLog'])
            ->only(['index', 'show'])
            ->middleware('permission:activity_logs.view');
        Route::prefix('analytics')->name('analytics.')->group(function () {
            Route::get('/', [AnalyticsController::class, 'dashboard'])
                ->middleware('permission:analytics.view')
                ->name('dashboard');
            Route::get('/visitors', [AnalyticsController::class, 'visitors'])
                ->middleware('permission:analytics.visitors')
                ->name('visitors');
            Route::get('/page-views', [AnalyticsController::class, 'pageViews'])
                ->middleware('permission:analytics.page_views')
                ->name('page-views');
            Route::get('/top-pages', [AnalyticsController::class, 'topPages'])
                ->middleware('permission:analytics.view')
                ->name('top-pages');
            Route::get('/referrers', [AnalyticsController::class, 'referrers'])
                ->middleware('permission:analytics.view')
                ->name('referrers');
            Route::get('/devices', [AnalyticsController::class, 'devices'])
                ->middleware('permission:analytics.view')
                ->name('devices');
        });
        Route::get('/newsletter-subscribers/export', [NewsletterSubscriberController::class, 'export'])
            ->middleware('permission:newsletter.view')
            ->name('newsletter-subscribers.export');
        Route::patch('/newsletter-subscribers/{newsletterSubscriber}/status', [NewsletterSubscriberController::class, 'updateStatus'])
            ->middleware('permission:newsletter.edit')
            ->name('newsletter-subscribers.status.update');
        Route::resource('/newsletter-subscribers', NewsletterSubscriberController::class)
            ->parameters(['newsletter-subscribers' => 'newsletterSubscriber'])
            ->middlewareFor(['index', 'show'], 'permission:newsletter.view')
            ->middlewareFor(['create', 'store'], 'permission:newsletter.create')
            ->middlewareFor(['edit', 'update'], 'permission:newsletter.edit')
            ->middlewareFor('destroy', 'permission:newsletter.delete');
        Route::prefix('website/seo')->name('website.seo.')->group(function () {
            Route::patch('/pages/{seoPage}/toggle-status', [SeoPageController::class, 'toggleStatus'])
                ->middleware('permission:seo.edit')
                ->name('pages.toggle-status');
            Route::resource('/pages', SeoPageController::class)
                ->parameters(['pages' => 'seoPage'])
                ->except('show')
                ->names('pages')
                ->middlewareFor('index', 'permission:seo.view')
                ->middlewareFor(['create', 'store'], 'permission:seo.create')
                ->middlewareFor(['edit', 'update'], 'permission:seo.edit')
                ->middlewareFor('destroy', 'permission:seo.delete');
            Route::get('/settings', [SeoSettingController::class, 'edit'])
                ->middleware('permission:seo.view')->name('settings.edit');
            Route::put('/settings', [SeoSettingController::class, 'update'])
                ->middleware('permission:seo.edit')->name('settings.update');
            Route::patch('/schema/{schemaMarkup}/toggle-status', [SchemaMarkupController::class, 'toggleStatus'])
                ->middleware('permission:seo.edit')
                ->name('schema.toggle-status');
            Route::resource('/schema', SchemaMarkupController::class)
                ->parameters(['schema' => 'schemaMarkup'])
                ->except('show')
                ->names('schema')
                ->middlewareFor('index', 'permission:seo.view')
                ->middlewareFor(['create', 'store'], 'permission:seo.create')
                ->middlewareFor(['edit', 'update'], 'permission:seo.edit')
                ->middlewareFor('destroy', 'permission:seo.delete');
        });
        Route::patch('/redirects/{redirect}/toggle-status', [RedirectController::class, 'toggleStatus'])
            ->middleware('permission:redirects.status')
            ->name('redirects.toggle-status');
        Route::post('/redirects/{redirect}/test', [RedirectController::class, 'test'])
            ->middleware('permission:redirects.view')
            ->name('redirects.test');
        Route::resource('/redirects', RedirectController::class)
            ->middlewareFor(['index', 'show'], 'permission:redirects.view')
            ->middlewareFor(['create', 'store'], 'permission:redirects.create')
            ->middlewareFor(['edit', 'update'], 'permission:redirects.edit')
            ->middlewareFor('destroy', 'permission:redirects.delete');
        Route::delete('/broken-links/clear-ignored', [BrokenLinkController::class, 'clearIgnored'])
            ->middleware('permission:broken_links.delete')
            ->name('broken-links.clear-ignored');
        Route::get('/broken-links/{brokenLink}/create-redirect', [BrokenLinkController::class, 'createRedirect'])
            ->middleware(['permission:broken_links.edit', 'permission:redirects.create'])
            ->name('broken-links.create-redirect');
        Route::patch('/broken-links/{brokenLink}/ignore', [BrokenLinkController::class, 'ignore'])
            ->middleware('permission:broken_links.edit')
            ->name('broken-links.ignore');
        Route::patch('/broken-links/{brokenLink}/mark-fixed', [BrokenLinkController::class, 'markFixed'])
            ->middleware('permission:broken_links.edit')
            ->name('broken-links.mark-fixed');
        Route::resource('/broken-links', BrokenLinkController::class)
            ->parameters(['broken-links' => 'brokenLink'])
            ->only(['index', 'show', 'destroy'])
            ->middlewareFor(['index', 'show'], 'permission:broken_links.view')
            ->middlewareFor('destroy', 'permission:broken_links.delete');
        Route::resource('/hero-sliders', HeroSliderController::class)->except('show')
            ->middlewareFor('index', 'permission:hero_sliders.view')
            ->middlewareFor(['create', 'store'], 'permission:hero_sliders.create')
            ->middlewareFor(['edit', 'update'], 'permission:hero_sliders.edit')
            ->middlewareFor('destroy', 'permission:hero_sliders.delete');
        Route::resource('/services', ServiceController::class)->except('show')
            ->middlewareFor('index', 'permission:services.view')
            ->middlewareFor(['create', 'store'], 'permission:services.create')
            ->middlewareFor(['edit', 'update'], 'permission:services.edit')
            ->middlewareFor('destroy', 'permission:services.delete');
        Route::resource('/about', AboutSectionController::class)
            ->parameters(['about' => 'aboutSection'])
            ->except('show')
            ->middlewareFor('index', 'permission:about.view')
            ->middlewareFor(['create', 'store'], 'permission:about.create')
            ->middlewareFor(['edit', 'update'], 'permission:about.edit')
            ->middlewareFor('destroy', 'permission:about.delete');
        Route::patch('/gallery/{gallery}/toggle-status', [GalleryController::class, 'toggleStatus'])
            ->middleware('permission:gallery.edit')
            ->name('gallery.toggle-status');
        Route::resource('/gallery', GalleryController::class)->except('show')
            ->middlewareFor('index', 'permission:gallery.view')
            ->middlewareFor(['create', 'store'], 'permission:gallery.create')
            ->middlewareFor(['edit', 'update'], 'permission:gallery.edit')
            ->middlewareFor('destroy', 'permission:gallery.delete');
        Route::patch('/testimonials/{testimonial}/toggle-status', [TestimonialController::class, 'toggleStatus'])
            ->middleware('permission:testimonials.edit')
            ->name('testimonials.toggle-status');
        Route::resource('/testimonials', TestimonialController::class)->except('show')
            ->middlewareFor('index', 'permission:testimonials.view')
            ->middlewareFor(['create', 'store'], 'permission:testimonials.create')
            ->middlewareFor(['edit', 'update'], 'permission:testimonials.edit')
            ->middlewareFor('destroy', 'permission:testimonials.delete');
        Route::patch('/team-members/{teamMember}/toggle-status', [TeamMemberController::class, 'toggleStatus'])
            ->middleware('permission:team_members.edit')
            ->name('team-members.toggle-status');
        Route::resource('/team-members', TeamMemberController::class)
            ->parameters(['team-members' => 'teamMember'])
            ->except('show')
            ->middlewareFor('index', 'permission:team_members.view')
            ->middlewareFor(['create', 'store'], 'permission:team_members.create')
            ->middlewareFor(['edit', 'update'], 'permission:team_members.edit')
            ->middlewareFor('destroy', 'permission:team_members.delete');
        Route::patch('/pages/{page}/toggle-status', [PageController::class, 'toggleStatus'])
            ->middleware('permission:pages.edit')
            ->name('pages.toggle-status');
        Route::resource('/pages', PageController::class)->except('show')
            ->middlewareFor('index', 'permission:pages.view')
            ->middlewareFor(['create', 'store'], 'permission:pages.create')
            ->middlewareFor(['edit', 'update'], 'permission:pages.edit')
            ->middlewareFor('destroy', 'permission:pages.delete');
        Route::prefix('legal-pages')->name('legal-pages.')->group(function () {
            Route::get('/', [LegalPageGeneratorController::class, 'index'])
                ->middleware('permission:legal_pages.view')
                ->name('index');
            Route::get('/create', [LegalPageGeneratorController::class, 'create'])
                ->middleware('permission:legal_pages.create,legal_pages.edit')
                ->name('create');
            Route::post('/preview', [LegalPageGeneratorController::class, 'preview'])
                ->middleware('permission:legal_pages.create,legal_pages.edit')
                ->name('preview');
            Route::post('/', [LegalPageGeneratorController::class, 'store'])
                ->middleware('permission:legal_pages.create,legal_pages.edit')
                ->name('store');
            Route::get('/{page}/preview', [LegalPageGeneratorController::class, 'show'])
                ->middleware('permission:legal_pages.view')
                ->whereNumber('page')
                ->name('show');
            Route::get('/{page}/edit', [LegalPageGeneratorController::class, 'edit'])
                ->middleware('permission:legal_pages.edit')
                ->whereNumber('page')
                ->name('edit');
            Route::get('/{page}/regenerate', [LegalPageGeneratorController::class, 'regenerate'])
                ->middleware('permission:legal_pages.edit')
                ->whereNumber('page')
                ->name('regenerate');
            Route::patch('/{page}/toggle-status', [LegalPageGeneratorController::class, 'toggleStatus'])
                ->middleware('permission:legal_pages.publish')
                ->whereNumber('page')
                ->name('toggle-status');
            Route::post('/{page}/link-footer', [LegalPageGeneratorController::class, 'linkFooter'])
                ->middleware('permission:legal_pages.edit')
                ->whereNumber('page')
                ->name('link-footer');
        });
        Route::patch('/menus/{menu}/toggle-status', [MenuController::class, 'toggleStatus'])
            ->middleware('permission:menus.edit')
            ->name('menus.toggle-status');
        Route::patch('/menus/{menu}/items/{menuItem}/toggle-status', [MenuItemController::class, 'toggleStatus'])
            ->scopeBindings()
            ->middleware('permission:menus.edit')
            ->name('menus.items.toggle-status');
        Route::resource('menus.items', MenuItemController::class)
            ->parameters(['items' => 'menuItem'])
            ->scoped()
            ->only(['index', 'store', 'edit', 'update', 'destroy'])
            ->middlewareFor('index', 'permission:menus.view')
            ->middlewareFor('store', 'permission:menus.create')
            ->middlewareFor(['edit', 'update'], 'permission:menus.edit')
            ->middlewareFor('destroy', 'permission:menus.delete');
        Route::resource('/menus', MenuController::class)->except('show')
            ->middlewareFor('index', 'permission:menus.view')
            ->middlewareFor(['create', 'store'], 'permission:menus.create')
            ->middlewareFor(['edit', 'update'], 'permission:menus.edit')
            ->middlewareFor('destroy', 'permission:menus.delete');
        Route::prefix('website/footer')->name('website.footer.')->group(function () {
            Route::get('/settings', [FooterSettingController::class, 'edit'])
                ->middleware('permission:footer.view')->name('settings.edit');
            Route::put('/settings', [FooterSettingController::class, 'update'])
                ->middleware('permission:footer.edit')->name('settings.update');
            Route::patch('/sections/{footerSection}/toggle-status', [FooterSectionController::class, 'toggleStatus'])
                ->middleware('permission:footer.edit')
                ->name('sections.toggle-status');
            Route::resource('/sections', FooterSectionController::class)
                ->parameters(['sections' => 'footerSection'])
                ->except('show')
                ->middlewareFor('index', 'permission:footer.view')
                ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:footer.edit');
            Route::patch('/links/{footerLink}/toggle-status', [FooterLinkController::class, 'toggleStatus'])
                ->middleware('permission:footer.edit')
                ->name('links.toggle-status');
            Route::resource('/links', FooterLinkController::class)
                ->parameters(['links' => 'footerLink'])
                ->except('show')
                ->middlewareFor('index', 'permission:footer.view')
                ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:footer.edit');
            Route::patch('/social/{footerSocialLink}/toggle-status', [FooterSocialLinkController::class, 'toggleStatus'])
                ->middleware('permission:footer.edit')
                ->name('social.toggle-status');
            Route::resource('/social', FooterSocialLinkController::class)
                ->parameters(['social' => 'footerSocialLink'])
                ->except('show')
                ->middlewareFor('index', 'permission:footer.view')
                ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:footer.edit');
        });
        Route::patch('/faqs/{faq}/toggle-status', [FaqController::class, 'toggleStatus'])
            ->middleware('permission:faq.edit')
            ->name('faqs.toggle-status');
        Route::resource('/faqs', FaqController::class)->except('show')
            ->middlewareFor('index', 'permission:faq.view')
            ->middlewareFor(['create', 'store'], 'permission:faq.create')
            ->middlewareFor(['edit', 'update'], 'permission:faq.edit')
            ->middlewareFor('destroy', 'permission:faq.delete');
        Route::delete('/blog-categories/bulk-delete', [BlogCategoryController::class, 'bulkDelete'])
            ->middleware('permission:blog_categories.delete')
            ->name('blog-categories.bulk-delete');
        Route::patch('/blog-categories/{blogCategory}/restore', [BlogCategoryController::class, 'restore'])
            ->withTrashed()
            ->middleware('permission:blog_categories.edit')
            ->name('blog-categories.restore');
        Route::patch('/blog-categories/{blogCategory}/toggle-status', [BlogCategoryController::class, 'toggleStatus'])
            ->middleware('permission:blog_categories.edit')
            ->name('blog-categories.toggle-status');
        Route::resource('/blog-categories', BlogCategoryController::class)
            ->parameters(['blog-categories' => 'blogCategory'])
            ->except('show')
            ->middlewareFor('index', 'permission:blog_categories.view')
            ->middlewareFor(['create', 'store'], 'permission:blog_categories.create')
            ->middlewareFor(['edit', 'update'], 'permission:blog_categories.edit')
            ->middlewareFor('destroy', 'permission:blog_categories.delete');
        Route::patch('/blogs/{blog}/toggle-status', [BlogController::class, 'toggleStatus'])
            ->middleware('permission:blog.edit')
            ->name('blogs.toggle-status');
        Route::patch('/blogs/{blog}/toggle-featured', [BlogController::class, 'toggleFeatured'])
            ->middleware('permission:blog.edit')
            ->name('blogs.toggle-featured');
        Route::resource('/blogs', BlogController::class)->except('show')
            ->middlewareFor('index', 'permission:blog.view')
            ->middlewareFor(['create', 'store'], 'permission:blog.create')
            ->middlewareFor(['edit', 'update'], 'permission:blog.edit')
            ->middlewareFor('destroy', 'permission:blog.delete');
        Route::patch('/contact-messages/{contactMessage}/toggle-read', [ContactMessageController::class, 'toggleRead'])
            ->middleware('permission:contact_messages.view')
            ->name('contact-messages.toggle-read');
        Route::post('/contact-messages/{contactMessage}/convert-to-lead', [ContactMessageController::class, 'convertToLead'])
            ->middleware('permission:leads.create')
            ->name('contact-messages.convert-to-lead');
        Route::resource('/contact-messages', ContactMessageController::class)
            ->parameters(['contact-messages' => 'contactMessage'])
            ->only(['index', 'show', 'update', 'destroy'])
            ->middlewareFor(['index', 'show', 'update'], 'permission:contact_messages.view')
            ->middlewareFor('destroy', 'permission:contact_messages.delete');

        Route::patch('/roles/{role}/toggle-status', [RoleController::class, 'toggleStatus'])
            ->middleware('permission:roles.edit')->name('roles.toggle-status');
        Route::resource('/roles', RoleController::class)
            ->middlewareFor(['index', 'show'], 'permission:roles.view')
            ->middlewareFor(['create', 'store'], 'permission:roles.create')
            ->middlewareFor(['edit', 'update'], 'permission:roles.edit')
            ->middlewareFor('destroy', 'permission:roles.delete');
        Route::patch('/permissions/{permission}/toggle-status', [PermissionController::class, 'toggleStatus'])
            ->middleware('permission:permissions.edit')->name('permissions.toggle-status');
        Route::resource('/permissions', PermissionController::class)
            ->except('show')
            ->middlewareFor('index', 'permission:permissions.view')
            ->middlewareFor(['create', 'store'], 'permission:permissions.create')
            ->middlewareFor(['edit', 'update'], 'permission:permissions.edit')
            ->middlewareFor('destroy', 'permission:permissions.delete');
        Route::resource('/user-roles', UserRoleController::class)
            ->parameters(['user-roles' => 'user'])
            ->only(['index', 'edit', 'update'])
            ->middleware('permission:users.roles.manage');
    });
});

require __DIR__.'/auth.php';
require __DIR__.'/shop.php';

$frontendStaticPaths = [
    '/',
    '/about',
    '/services',
    '/gallery',
    '/blog',
    '/contact',
    '/portfolio',
];

Route::get('/{any?}', function (Request $request, RedirectService $redirects, BrokenLinkService $brokenLinks) use ($frontendStaticPaths) {
    if ($response = $redirects->redirectResponseForRequest($request)) {
        return $response;
    }

    $path = $redirects->normalizeSourcePath($request->getPathInfo());

    if (in_array($path, $frontendStaticPaths, true)) {
        return view('frontend.app');
    }

    if (preg_match('#^/blog/([A-Za-z0-9-]+)$#', $path, $matches)) {
        if (Schema::hasTable('blogs') && Blog::query()->active()->published()->where('slug', $matches[1])->exists()) {
            return view('frontend.app');
        }

        $brokenLinks->logBrokenLink($request, $path);

        abort(404);
    }

    if (preg_match('#^/portfolio/category/([A-Za-z0-9-]+)$#', $path, $matches)) {
        if (Schema::hasTable('portfolio_categories') && PortfolioCategory::query()->active()->where('slug', $matches[1])->exists()) {
            return view('frontend.app');
        }

        $brokenLinks->logBrokenLink($request, $path);

        abort(404);
    }

    if (preg_match('#^/portfolio/([A-Za-z0-9-]+)$#', $path, $matches)) {
        if (Schema::hasTable('portfolios') && Portfolio::query()->published()->where('slug', $matches[1])->exists()) {
            return view('frontend.app');
        }

        $brokenLinks->logBrokenLink($request, $path);

        abort(404);
    }

    if (preg_match('#^/([A-Za-z0-9-]+)$#', $path, $matches)) {
        if (Schema::hasTable('pages') && Page::query()->where('slug', $matches[1])->where('status', true)->exists()) {
            return view('frontend.app');
        }
    }

    $brokenLinks->logBrokenLink($request, $path);

    abort(404);
})->where('any', '^(?!admin(?:/|$)|install(?:/|$)|api(?:/|$)|storage(?:/|$)|assets(?:/|$)|build(?:/|$)|vendor(?:/|$)|uploads(?:/|$)|login$|register$|dashboard$|logout$|profile(?:/|$)|password(?:/|$)|favicon\.ico$|robots\.txt$|sitemap\.xml$).*$');
