<?php

namespace App\Providers;

use App\Models\AdminNotification;
use App\Models\ActivityLog;
use App\Models\CustomErrorPage;
use App\Models\EmailAutomationSetting;
use App\Models\MailLog;
use App\Models\MailSetting;
use App\Models\MaintenanceSetting;
use App\Models\Permission;
use App\Models\ProposalItem;
use App\Models\Role;
use App\Models\ThemeSetting;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Models\WebsiteSetting;
use App\Models\SeoSetting;
use App\Services\ActivityLogger;
use App\Services\AdminNotificationService;
use App\Services\BusinessWorkspace;
use App\Services\Billing\BillingAccess;
use App\Services\Inventory\InventoryAccess;
use App\Services\Hr\HrAccess;
use App\Services\Ecommerce\StoreAccess;
use App\Services\ModuleEntitlements;
use App\Services\Pos\PosAccess;
use App\Services\Quotations\QuotationAccess;
use App\Services\Accounting\AccountingAccess;
use App\Services\TenantManager;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(\App\Services\Ecommerce\RetailPaymentProvider::class, \App\Services\Ecommerce\ManualPaymentProvider::class);
        $this->app->singleton(ActivityLogger::class);
        $this->app->singleton(TenantManager::class);
    }

    public function boot(): void
    {
        $this->registerActivityListeners();

        View::composer('layouts.admin', function ($view): void {
            $request = request();
            $workspace = app(BusinessWorkspace::class);
            $businessWorkspace = $request->routeIs('admin.business.*');
            $membership = $businessWorkspace ? $workspace->selected($request, selectDefault: false) : null;
            $view->with('businessWorkspace', $businessWorkspace)
                ->with('businessMemberships', $workspace->available($request))
                ->with('currentBusinessMembership', $membership);

            if ($businessWorkspace) {
                $context = $workspace->dataContext($request);
                $modules = app(ModuleEntitlements::class)->forContext($context);
                $billing = app(BillingAccess::class);
                $pos = app(PosAccess::class);
                $quotation = app(QuotationAccess::class);
                $accounting = app(AccountingAccess::class);
                $hr = app(HrAccess::class);
                $payroll = app(\App\Services\Payroll\PayrollAccess::class);
                $payrollEnabled = $payroll->allows($context, 'operate', $modules);
                $payrollHistory = ! $payrollEnabled && $payroll->allows($context, 'historical', $modules)
                    && ($payroll->scoped($context, 'payroll_statements')->whereNotNull('finalized_at')->exists()
                        || $payroll->scoped($context, 'payroll_financing')->where('status', 'disbursed')->exists());
                $hrEnabled = ($modules[ModuleEntitlements::HR]['enabled'] ?? false) && Schema::hasTable('hr_settings');
                $financeRead = $accounting->allows($context, 'read', $modules);
                $expenseRead = $accounting->allows($context, 'documents', $modules);
                $quotesEnabled = $modules['quotations']['enabled'] ?? false;
                $posEnabled = ($modules['pos']['enabled'] ?? false) && $pos->allows($context, 'read');
                $posRecovery = ! $posEnabled && $pos->allows($context, 'close') && Schema::hasTable('pos_shifts')
                    && $pos->cashierRecords($context, 'pos_shifts')->whereNull('closed_at')->exists();
                $view->with('websiteSettings', new WebsiteSetting(['site_name' => 'MKM Suite']))
                    ->with('erpNavigation', app(\App\Services\Erp\EnterpriseAccess::class)->navigation($context, $modules))
                    ->with('currentBranch', $workspace->selectedBranch($request, $membership))
                    ->with('availableBranches', $membership ? $workspace->availableBranches($request, $membership) : collect())
                    ->with('canViewBranches', $modules[ModuleEntitlements::BRANCHES]['enabled'] ?? false)
                    ->with('canViewCustomers', ($modules[ModuleEntitlements::CUSTOMERS]['enabled'] ?? false)
                        && Gate::allows('viewAny', [TenantCustomer::class, $context]))
                    ->with('billingContext', ($modules['billing']['enabled'] ?? false) && $billing->allows($context, 'invoices') ? $context : null)
                    ->with('inventoryContext', ($modules['inventory']['enabled'] ?? false) && app(InventoryAccess::class)->allows($context, 'stock') ? $context : null)
                    ->with('showEcommerce', app(StoreAccess::class)->visible($context, $modules['ecommerce']['enabled'] ?? false))
                    ->with('showCrm', app(\App\Services\Crm\CrmAccess::class)->visible($context, $modules['crm']['enabled'] ?? false))
                    ->with('configureCrm', ($modules['crm']['enabled'] ?? false) && $context?->membership->hasBusinessWideAccess())
                    ->with('showCrmSupport', app(\App\Services\Crm\SupportAccess::class)->visible($context))
                    ->with('showHr', $hrEnabled && $hr->allows($context, 'directory'))
                    ->with('manageHr', $hrEnabled && $hr->allows($context, 'manage'))
                    ->with('showEmployeePortal', $hrEnabled && $hr->allows($context, 'personal'))
                    ->with('showPayroll', $payrollEnabled)
                    ->with('managePayroll', $payroll->allows($context, 'manage', $modules))
                    ->with('showPayrollCommissions', $payrollEnabled && app(\App\Services\Payroll\CommissionReview::class)->allows($context))
                    ->with('showPayrollHistory', $payrollHistory)
                    ->with('showPersonalPayroll', $payroll->allows($context, 'personal', $modules))
                    ->with('configureCrmSupport', ($modules['crm']['enabled'] ?? false) && $context?->membership->hasBusinessWideAccess()
                        && \Illuminate\Support\Facades\Schema::hasTable('crm_support_settings'))
                    ->with('posContext', $posEnabled || $posRecovery ? $context : null)
                    ->with('posEnabled', $posEnabled)
                    ->with('quotationContext', $quotation->allows($context, 'read', $quotesEnabled) ? $context : null)
                    ->with('financialContext', $financeRead || $expenseRead ? $context : null)
                    ->with('financeRead', $financeRead)
                    ->with('expenseRead', $expenseRead)
                    ->with('financeManage', $accounting->allows($context, 'settings', $modules))
                    ->with('purchasesEnabled', $modules['purchases']['enabled'] ?? false);

                return;
            }

            $notifications = app(AdminNotificationService::class);
            $user = Auth::user();
            $view->with('websiteSettings', $this->websiteSettings())
                ->with('adminNotificationUnreadCount', $notifications->unreadCount($user))
                ->with('adminHeaderNotifications', $notifications->latestUnread($user, 5))
                ->with('adminTenants', $this->adminTenants())
                ->with('adminCurrentTenant', app(TenantManager::class)->current());
        });

        View::composer('layouts.guest', function ($view): void {
            $view->with('websiteSettings', $this->websiteSettings());
        });

        View::composer('frontend.app', function ($view): void {
            $settings = $this->websiteSettings(activeOnly: true);
            $seoSettings = Schema::hasTable('seo_settings')
                ? SeoSetting::query()->oldest('id')->first()
                : null;
            $view->with('websiteSettings', $settings)
                ->with('seoSettings', $seoSettings ?? new SeoSetting(SeoSetting::defaults()));
        });
    }

    private function registerActivityListeners(): void
    {
        Event::listen('eloquent.created: *', function (string $event, array $models): void {
            $model = $models[0] ?? null;
            if (! $model instanceof Model || ! $this->shouldLogAdminWrite($model)) {
                return;
            }

            $logger = app(ActivityLogger::class);
            $module = $logger->moduleForModel($model);
            $logger->created($module, $model, 'Created '.class_basename($model).' #'.$model->getKey().'.');
        });

        Event::listen('eloquent.updated: *', function (string $event, array $models): void {
            $model = $models[0] ?? null;
            if (! $model instanceof Model || ! $this->shouldLogAdminWrite($model)) {
                return;
            }

            $changes = collect($model->getChanges())->except('updated_at')->all();
            if ($changes === []) {
                return;
            }
            $oldValues = [];
            foreach (array_keys($changes) as $key) {
                $oldValues[$key] = $model->getOriginal($key);
            }

            $logger = app(ActivityLogger::class);
            $module = $logger->moduleForModel($model);
            $statusFields = ['status', 'status_active', 'is_active', 'is_read', 'is_featured', 'featured', 'newsletter_status', 'show_in_menu'];
            $statusCompanionFields = ['subscribed_at', 'unsubscribed_at'];
            $changedKeys = array_keys($changes);
            $isStatusChange = array_intersect($changedKeys, $statusFields) !== []
                && array_diff($changedKeys, [...$statusFields, ...$statusCompanionFields]) === [];
            $description = ($isStatusChange ? 'Changed status for ' : 'Updated ')
                .class_basename($model).' #'.$model->getKey().'.';

            if ($isStatusChange) {
                $logger->statusChanged($module, $model, $oldValues, $changes, $description);
            } elseif (in_array($module, ['website_settings', 'seo_settings'], true)) {
                $logger->log('settings', $module, $description, $model, $oldValues, $changes);
            } else {
                $logger->updated($module, $model, $oldValues, $changes, $description);
            }
        });

        Event::listen('eloquent.deleted: *', function (string $event, array $models): void {
            $model = $models[0] ?? null;
            if (! $model instanceof Model || ! $this->shouldLogAdminWrite($model)) {
                return;
            }

            $logger = app(ActivityLogger::class);
            $module = $logger->moduleForModel($model);
            $logger->deleted($module, $model, 'Deleted '.class_basename($model).' #'.$model->getKey().'.');
        });

        Event::listen(Login::class, function (Login $event): void {
            app(ActivityLogger::class)->log(
                'login',
                'authentication',
                'User logged in successfully.',
                status: 'success',
                user: $event->user,
            );
        });
        Event::listen(Logout::class, function (Logout $event): void {
            app(ActivityLogger::class)->log(
                'logout',
                'authentication',
                'User logged out.',
                status: 'success',
                user: $event->user,
            );
        });
        Event::listen(Failed::class, function (Failed $event): void {
            $email = data_get($event->credentials, 'email');
            $description = $email
                ? 'Failed login attempt for '.str($email)->limit(150, '').'.'
                : 'Failed login attempt.';
            app(ActivityLogger::class)->failed('authentication', $description, $event->user);
        });
    }

    private function shouldLogAdminWrite(Model $model): bool
    {
        if ($model instanceof ActivityLog || $model instanceof AdminNotification || $model instanceof EmailAutomationSetting || $model instanceof MailLog || $model instanceof MailSetting || $model instanceof ProposalItem || $model instanceof Role || $model instanceof Permission || $model instanceof ThemeSetting
            || $model instanceof CustomErrorPage
            || $model instanceof MaintenanceSetting
            || $model instanceof TenantCustomer
            || str_starts_with($model::class, 'App\\Models\\Billing\\')
            || str_starts_with($model::class, 'App\\Models\\Quotations\\')
            || ! Auth::check() || ! app()->bound('request')) {
            return false;
        }

        $routeName = request()->route()?->getName();

        return is_string($routeName)
            && str_starts_with($routeName, 'admin.')
            && in_array(request()->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    private function websiteSettings(bool $activeOnly = false): WebsiteSetting
    {
        $settings = null;

        if (Schema::hasTable('website_settings')) {
            $settings = WebsiteSetting::query()
                ->when(
                    $activeOnly && Schema::hasColumn('website_settings', 'status'),
                    fn ($query) => $query->where('status', true)
                )
                ->first();
        }

        return $settings ?? new WebsiteSetting([
            'site_name' => 'CMS Website',
            'site_tagline' => 'Professional Website CMS',
            'meta_title' => 'CMS Website',
            'meta_description' => 'Professional website powered by Laravel and Vue',
            'status' => true,
        ]);
    }

    private function adminTenants()
    {
        if (! Schema::hasTable('tenants')) {
            return collect();
        }

        return Tenant::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'status', 'is_demo']);
    }
}
