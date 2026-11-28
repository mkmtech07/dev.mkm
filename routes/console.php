<?php

use App\Models\PageView;
use App\Models\VisitorSession;
use App\Services\SubscriptionService;
use App\Services\Ecommerce\OnlineOrders;
use App\Services\Crm\CrmReminders;
use App\Services\Crm\SupportSla;
use App\Services\Erp\EnterpriseReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Schedule;

Artisan::command('ecommerce:expire-reservations', function (OnlineOrders $orders): int {
    if (Schema::hasTable('online_orders')) {
        $this->info('Expired online orders: '.$orders->expire());
    }

    return 0;
})->purpose('Release reservations for expired online orders');

Schedule::command('ecommerce:expire-reservations')->everyMinute()->withoutOverlapping();

Artisan::command('crm:reminders', function (CrmReminders $reminders, SupportSla $support): int {
    if (Schema::hasTable('crm_reminders')) {
        $count = $reminders->dispatchDue();
        $count += Schema::hasTable('crm_support_tickets') ? $support->dispatch() : 0;
        $this->info('CRM reminders added: '.$count);
    }

    return 0;
})->purpose('Publish due CRM reminders to authorized workspace users');

Schedule::command('crm:reminders')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('erp:reminders', function (EnterpriseReminders $reminders): int {
    if (Schema::hasTable('erp_reminders')) {
        $this->info('ERP reminders added: '.$reminders->dispatch());
    }

    return 0;
})->purpose('Publish due in-app reminders in authorized ERP workspaces');

Schedule::command('erp:reminders')->hourlyAt(15)->withoutOverlapping(60);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('analytics:cleanup {--days=365 : Soft delete analytics data older than this many days}', function (): int {
    $days = max(1, (int) $this->option('days'));
    $cutoff = now()->subDays($days);

    if (! Schema::hasTable('page_views') || ! Schema::hasTable('visitor_sessions')) {
        $this->warn('Analytics tables are not available.');

        return 0;
    }

    $pageViews = PageView::query()
        ->whereNotNull('viewed_at')
        ->where('viewed_at', '<', $cutoff)
        ->delete();
    $visitorSessions = VisitorSession::query()
        ->whereNotNull('last_activity_at')
        ->where('last_activity_at', '<', $cutoff)
        ->delete();

    $this->info("Soft deleted {$pageViews} page views and {$visitorSessions} visitor sessions older than {$days} days.");

    return 0;
})->purpose('Soft delete old analytics visitor tracking data');

Artisan::command('subscriptions:check-expiry', function (): int {
    if (! Schema::hasTable('tenant_subscriptions')) {
        $this->warn('Subscription tables are not available.');

        return 0;
    }

    $counts = app(SubscriptionService::class)->markOverdueSubscriptions();

    $this->info("Updated {$counts['overdue']} overdue subscriptions and {$counts['expired']} expired subscriptions.");
    $this->comment('Tenant status and demo expiry were not changed.');

    return 0;
})->purpose('Mark overdue or expired tenant subscriptions without suspending tenants');
