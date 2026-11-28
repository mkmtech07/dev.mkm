<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AdminNotification;
use App\Models\Blog;
use App\Models\BrokenLink;
use App\Models\ClientHandoverNote;
use App\Models\ClientProject;
use App\Models\ClientRequirement;
use App\Models\ContactMessage;
use App\Models\CustomErrorPage;
use App\Models\Gallery;
use App\Models\Lead;
use App\Models\MaintenanceLog;
use App\Models\NewsletterSubscriber;
use App\Models\Page;
use App\Models\PageView;
use App\Models\Portfolio;
use App\Models\Proposal;
use App\Models\QaChecklistRun;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use App\Models\TenantPayment;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Models\VisitorSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DashboardStatsService
{
    /**
     * @return array<string, mixed>
     */
    public function getDashboardData(?User $user): array
    {
        $health = $this->getSystemHealthSummary($user);
        $cards = [
            ...$this->getContentStats($user),
            ...$this->getLeadStats($user),
            ...$this->getProposalStats($user),
            ...$this->getClientRequirementStats($user),
            ...$this->getClientProjectStats($user),
            ...$this->getClientHandoverStats($user),
            ...$this->getQaStats($user),
            ...$this->getPortfolioStats($user),
            ...$this->getServicePackageStats($user),
            ...$this->getMaintenanceToolStats($user),
            ...$this->getCustomErrorPageStats($user),
            ...$this->getRedirectStats($user),
            ...$this->getAnalyticsStats($user),
            ...$this->getTenantStats($user),
            ...$this->getSubscriptionStats($user),
        ];

        if ($health['card']) {
            $cards[] = $health['card'];
        }

        $notificationCard = $this->getNotificationCard($user);
        if ($notificationCard) {
            $cards[] = $notificationCard;
        }

        $recentSections = [
            ...$this->getRecentItems($user),
        ];

        if ($health['warnings'] !== []) {
            $recentSections[] = [
                'title' => 'System Health Warnings',
                'icon' => 'bi-shield-exclamation',
                'route' => $this->routeExists('admin.system-health.dashboard') ? route('admin.system-health.dashboard') : null,
                'empty' => 'No health warnings found.',
                'items' => $health['warnings'],
            ];
        }

        $detectedModules = collect($cards)
            ->pluck('module')
            ->merge(collect($recentSections)->pluck('title'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'cards' => $cards,
            'quickActions' => $this->getQuickActions($user),
            'recentSections' => $recentSections,
            'detectedModules' => $detectedModules,
            'skippedModules' => $this->skippedModules($user),
            'scopeLabel' => $this->scopeLabel($user),
            'generatedAt' => now(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getContentStats(?User $user = null): array
    {
        $stats = [];

        foreach ([
            ['Total Pages', Page::class, 'pages.view', 'admin.pages.index', 'bi-file-earmark-text', 'primary', 'Content'],
            ['Total Services', Service::class, 'services.view', 'admin.services.index', 'bi-briefcase', 'success', 'Content'],
            ['Total Gallery Items', Gallery::class, 'gallery.view', 'admin.gallery.index', 'bi-images', 'info', 'Content'],
            ['Total Blog Posts', Blog::class, 'blog.view', 'admin.blogs.index', 'bi-newspaper', 'warning', 'Content'],
            ['Total Portfolios', Portfolio::class, 'portfolios.view', 'admin.portfolios.index', 'bi-kanban', 'primary', 'Portfolio'],
        ] as [$label, $model, $permission, $route, $icon, $tone, $module]) {
            if (! $this->can($user, $permission) || ! $this->modelReady($model)) {
                continue;
            }

            $stats[] = $this->card(
                label: $label,
                value: $this->formatCount($this->safeCount($model)),
                helper: 'Available in selected content scope',
                icon: $icon,
                tone: $tone,
                module: $module,
                route: $route,
            );
        }

        return $stats;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getLeadStats(?User $user = null): array
    {
        $stats = [];

        if ($this->can($user, 'leads.view') && $this->modelReady(Lead::class)) {
            $newLeads = $this->safeCount(Lead::class, function (Builder $query): void {
                if ($this->columnExists('leads', 'status')) {
                    $query->where('status', 'new');
                }
            });

            $stats[] = $this->card('Total Leads', $this->formatCount($this->safeCount(Lead::class)), $newLeads.' new lead(s)', 'bi-person-lines-fill', 'primary', 'Leads', 'admin.leads.index');
            $stats[] = $this->card('New Leads', $this->formatCount($newLeads), 'Waiting for follow-up', 'bi-person-plus', 'success', 'Leads', 'admin.leads.index');
        }

        if ($this->can($user, 'contact_messages.view') && $this->modelReady(ContactMessage::class)) {
            $unread = $this->safeCount(ContactMessage::class, function (Builder $query): void {
                if ($this->columnExists('contact_messages', 'is_read')) {
                    $query->where('is_read', false);
                }
            });

            $stats[] = $this->card('Contact Messages', $this->formatCount($this->safeCount(ContactMessage::class)), $unread.' unread message(s)', 'bi-envelope-open', 'info', 'Contact Messages', 'admin.contact-messages.index');
        }

        if ($this->can($user, 'newsletter.view') && $this->modelReady(NewsletterSubscriber::class)) {
            $stats[] = $this->card('Newsletter Subscribers', $this->formatCount($this->safeCount(NewsletterSubscriber::class)), 'Subscriber records', 'bi-send-check', 'warning', 'Newsletter', 'admin.newsletter-subscribers.index');
        }

        return $stats;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getProposalStats(?User $user = null): array
    {
        if (! $this->can($user, 'proposals.view') || ! $this->modelReady(Proposal::class)) {
            return [];
        }

        $draft = $this->safeCount(Proposal::class, fn (Builder $query) => $query->where('status', 'draft'));
        $sent = $this->safeCount(Proposal::class, fn (Builder $query) => $query->where('status', 'sent'));
        $accepted = $this->safeCount(Proposal::class, fn (Builder $query) => $query->where('status', 'accepted'));
        $acceptedAmount = $this->safeSum(Proposal::class, 'total_amount', fn (Builder $query) => $query->where('status', 'accepted'));

        return [
            $this->card('Total Proposals', $this->formatCount($this->safeCount(Proposal::class)), $draft.' draft, '.$sent.' sent', 'bi-file-earmark-text', 'primary', 'Proposals', 'admin.proposals.index'),
            $this->card('Accepted Proposals', $this->formatCount($accepted), $this->formatMoney($acceptedAmount).' accepted value', 'bi-file-earmark-check', 'success', 'Proposals', 'admin.proposals.index'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getClientRequirementStats(?User $user = null): array
    {
        if (! $this->can($user, 'client_requirements.view') || ! $this->modelReady(ClientRequirement::class)) {
            return [];
        }

        $sent = $this->safeCount(ClientRequirement::class, fn (Builder $query) => $query->where('status', 'sent'));
        $submitted = $this->safeCount(ClientRequirement::class, fn (Builder $query) => $query->where('status', 'submitted'));
        $pendingReview = $this->safeCount(ClientRequirement::class, fn (Builder $query) => $query->whereIn('status', ['sent', 'submitted']));

        return [
            $this->card('Requirement Forms', $this->formatCount($this->safeCount(ClientRequirement::class)), $sent.' sent, '.$submitted.' submitted', 'bi-clipboard-check', 'info', 'Client Requirements', 'admin.client-requirements.index'),
            $this->card('Pending Review', $this->formatCount($pendingReview), 'Requirement forms needing attention', 'bi-clipboard-pulse', $pendingReview > 0 ? 'warning' : 'success', 'Client Requirements', 'admin.client-requirements.index'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getClientProjectStats(?User $user = null): array
    {
        if (! $this->can($user, 'client_projects.view') || ! $this->modelReady(ClientProject::class)) {
            return [];
        }

        $active = $this->safeCount(ClientProject::class, fn (Builder $query) => $query->where('status', 'active'));
        $dueSoon = $this->safeCount(ClientProject::class, fn (Builder $query) => $query
            ->where('status', 'active')
            ->whereBetween('expected_delivery_date', [today(), today()->addDays(7)]));
        $pendingPayment = $this->safeCount(ClientProject::class, fn (Builder $query) => $query
            ->where('due_amount', '>', 0)
            ->whereIn('payment_status', ['unpaid', 'advance_paid', 'partial_paid']));
        $totalDue = $this->safeSum(ClientProject::class, 'due_amount', fn (Builder $query) => $query->where('due_amount', '>', 0));

        return [
            $this->card('Active Projects', $this->formatCount($active), $dueSoon.' due in 7 day(s)', 'bi-kanban', $dueSoon > 0 ? 'warning' : 'success', 'Project Delivery', 'admin.client-projects.index'),
            $this->card('Pending Project Payments', $this->formatCount($pendingPayment), $this->formatMoney($totalDue).' open balance', 'bi-cash-coin', $totalDue > 0 ? 'danger' : 'success', 'Project Delivery', 'admin.client-projects.index'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getClientHandoverStats(?User $user = null): array
    {
        if (! $this->can($user, 'client_handover_notes.view') || ! $this->modelReady(ClientHandoverNote::class)) {
            return [];
        }

        $draft = $this->safeCount(ClientHandoverNote::class, fn (Builder $query) => $query->where('status', 'draft'));
        $ready = $this->safeCount(ClientHandoverNote::class, fn (Builder $query) => $query->where('status', 'ready'));
        $delivered = $this->safeCount(ClientHandoverNote::class, fn (Builder $query) => $query->where('status', 'delivered'));
        $accepted = $this->safeCount(ClientHandoverNote::class, fn (Builder $query) => $query->where('status', 'accepted'));

        return [
            $this->card('Draft Handovers', $this->formatCount($draft), $ready.' ready for delivery', 'bi-file-earmark-text', $draft > 0 ? 'warning' : 'secondary', 'Client Handover Notes', 'admin.client-handover-notes.index'),
            $this->card('Delivered Handovers', $this->formatCount($delivered), $accepted.' accepted by client(s)', 'bi-file-earmark-check', $accepted > 0 ? 'success' : 'primary', 'Client Handover Notes', 'admin.client-handover-notes.index'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getQaStats(?User $user = null): array
    {
        if (! $this->can($user, 'qa_runs.view') || ! $this->modelReady(QaChecklistRun::class)) {
            return [];
        }

        $pending = $this->safeCount(QaChecklistRun::class, fn (Builder $query) => $query->whereIn('status', ['draft', 'in_progress']));
        $failed = $this->safeCount(QaChecklistRun::class, fn (Builder $query) => $query->where('status', 'failed'));
        $needsFix = $this->safeCount(QaChecklistRun::class, fn (Builder $query) => $query->where('status', 'needs_fix'));
        $approved = $this->safeCount(QaChecklistRun::class, fn (Builder $query) => $query->where('status', 'approved'));

        return [
            $this->card('Pending QA Runs', $this->formatCount($pending), 'Draft or in-progress final checks', 'bi-ui-checks-grid', $pending > 0 ? 'warning' : 'success', 'QA Runs', 'admin.qa-checklist-runs.index'),
            $this->card('Failed QA Runs', $this->formatCount($failed), 'Runs marked failed', 'bi-x-octagon', $failed > 0 ? 'danger' : 'success', 'QA Runs', 'admin.qa-checklist-runs.index'),
            $this->card('QA Needs Fix', $this->formatCount($needsFix), 'Fixes required before delivery', 'bi-tools', $needsFix > 0 ? 'warning' : 'success', 'QA Runs', 'admin.qa-checklist-runs.index'),
            $this->card('Approved QA Runs', $this->formatCount($approved), 'Ready for final delivery', 'bi-patch-check', 'success', 'QA Runs', 'admin.qa-checklist-runs.index'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getServicePackageStats(?User $user = null): array
    {
        if (! $this->can($user, 'service_packages.view') || ! $this->modelReady(ServicePackage::class)) {
            return [];
        }

        $active = $this->safeCount(ServicePackage::class, fn (Builder $query) => $query->where('status', true));
        $featured = $this->safeCount(ServicePackage::class, fn (Builder $query) => $query->where('is_featured', true));

        return [
            $this->card('Service Packages', $this->formatCount($this->safeCount(ServicePackage::class)), $active.' active package(s)', 'bi-box-seam', 'primary', 'Service Packages', 'admin.service-packages.index'),
            $this->card('Featured Packages', $this->formatCount($featured), 'Shown first in sales sections', 'bi-stars', 'warning', 'Service Packages', 'admin.service-packages.index'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPortfolioStats(?User $user = null): array
    {
        if (! $this->can($user, 'portfolios.view') || ! $this->modelReady(Portfolio::class)) {
            return [];
        }

        $published = $this->safeCount(Portfolio::class, fn (Builder $query) => $query->where('status', 'published'));
        $featured = $this->safeCount(Portfolio::class, fn (Builder $query) => $query->where('is_featured', true));
        $draft = $this->safeCount(Portfolio::class, fn (Builder $query) => $query->where('status', 'draft'));

        return [
            $this->card('Published Portfolios', $this->formatCount($published), $featured.' featured case stud'.($featured === 1 ? 'y' : 'ies'), 'bi-kanban', 'success', 'Portfolio', 'admin.portfolios.index'),
            $this->card('Draft Portfolios', $this->formatCount($draft), 'Case studies waiting to publish', 'bi-journal-text', $draft > 0 ? 'warning' : 'secondary', 'Portfolio', 'admin.portfolios.index'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTenantStats(?User $user = null): array
    {
        if (! $this->can($user, 'tenants.view') || ! $this->tableExists('tenants')) {
            return [];
        }

        $active = $this->safeCount(Tenant::class, fn (Builder $query) => $query->where('status', Tenant::STATUS_ACTIVE));
        $expired = $this->safeCount(Tenant::class, fn (Builder $query) => $query
            ->where('is_demo', true)
            ->whereNotNull('demo_expires_at')
            ->where('demo_expires_at', '<', now()));

        return [
            $this->card('Active Tenants', $this->formatCount($active), 'Available client demos', 'bi-building-check', 'success', 'Tenants', 'admin.tenants.index'),
            $this->card('Expired Tenants', $this->formatCount($expired), 'Demo tenants needing review', 'bi-building-exclamation', $expired > 0 ? 'danger' : 'secondary', 'Tenants', 'admin.tenants.index'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getSubscriptionStats(?User $user = null): array
    {
        $stats = [];

        if ($this->can($user, 'tenant_invoices.view') && $this->tableExists('tenant_invoices')) {
            $due = $this->safeSum(TenantInvoice::class, 'due_amount', function (Builder $query): void {
                $query->where('due_amount', '>', 0)
                    ->whereIn('status', ['unpaid', 'partial', 'overdue']);
            });

            $stats[] = $this->card('Due Payments', $this->formatMoney($due), 'Open invoice balance', 'bi-receipt', $due > 0 ? 'danger' : 'success', 'Subscriptions', 'admin.tenant-invoices.index');
        }

        if ($this->can($user, 'tenant_payments.view') && $this->tableExists('tenant_payments')) {
            $revenue = $this->safeSum(TenantPayment::class, 'amount', function (Builder $query): void {
                $query->where('payment_status', 'completed')
                    ->whereBetween('payment_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
            });

            $stats[] = $this->card('Monthly Revenue', $this->formatMoney($revenue), 'Completed payments this month', 'bi-cash-coin', 'success', 'Subscriptions', 'admin.tenant-payments.index');
        }

        return $stats;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAnalyticsStats(?User $user = null): array
    {
        if (! $this->can($user, 'analytics.view') || ! $this->tableExists('visitor_sessions')) {
            return [];
        }

        $tenantId = $this->analyticsTenantId($user);
        if (! $user?->isSuperAdmin() && ! $tenantId) {
            return [];
        }
        $totalVisitors = $this->safeCount(VisitorSession::class, fn (Builder $query) => $query->forTenant($tenantId));
        $todayVisitors = $this->safeCount(VisitorSession::class, fn (Builder $query) => $query
            ->forTenant($tenantId)
            ->whereDate('started_at', today()));

        return [
            $this->card('Total Visitors', $this->formatCount($totalVisitors), 'Tracked visitor sessions', 'bi-graph-up-arrow', 'primary', 'Analytics', 'admin.analytics.dashboard'),
            $this->card('Today Visitors', $this->formatCount($todayVisitors), 'Sessions started today', 'bi-calendar2-check', 'info', 'Analytics', 'admin.analytics.visitors'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getMaintenanceToolStats(?User $user = null): array
    {
        if (! $this->can($user, 'maintenance_tools.view')) {
            return [];
        }

        $publicStorageExists = file_exists(public_path('storage'));
        $stats = [
            $this->card(
                'Storage Link',
                $publicStorageExists ? 'Available' : 'Missing',
                'public/storage status',
                'bi-link-45deg',
                $publicStorageExists ? 'success' : 'warning',
                'Maintenance Tools',
                'admin.maintenance-tools.index',
            ),
        ];

        if ($this->tableExists('maintenance_logs')) {
            $lastLog = MaintenanceLog::query()->latestFirst()->first();
            $stats[] = $this->card(
                'Maintenance Logs',
                $this->formatCount($this->safeCount(MaintenanceLog::class)),
                $lastLog ? 'Last: '.MaintenanceLog::label($lastLog->action) : 'No actions recorded',
                'bi-speedometer2',
                $lastLog?->status === 'failed' ? 'danger' : 'secondary',
                'Maintenance Tools',
                'admin.maintenance-tools.logs',
            );
        }

        return $stats;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getCustomErrorPageStats(?User $user = null): array
    {
        if (! $this->can($user, 'custom_error_pages.view') || ! $this->tableExists('custom_error_pages')) {
            return [];
        }

        $active = $this->safeCount(CustomErrorPage::class, fn (Builder $query) => $query->where('status', true));
        $existing = CustomErrorPage::query()
            ->whereIn('error_code', CustomErrorPage::REQUIRED_CODES)
            ->pluck('error_code')
            ->all();
        $missing = array_values(array_diff(CustomErrorPage::REQUIRED_CODES, $existing));

        return [
            $this->card(
                'Custom Error Pages',
                $this->formatCount($active).'/'.count(CustomErrorPage::REQUIRED_CODES),
                $missing === [] ? 'Required error pages ready' : count($missing).' required page(s) missing',
                'bi-file-earmark-break',
                $missing === [] ? 'success' : 'warning',
                'Custom Error Pages',
                'admin.custom-error-pages.index',
            ),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRedirectStats(?User $user = null): array
    {
        $stats = [];

        if ($this->can($user, 'redirects.view') && $this->modelReady(Redirect::class)) {
            $active = $this->safeCount(Redirect::class, fn (Builder $query) => $query->where('is_active', true));
            $hits = $this->safeSum(Redirect::class, 'hits_count');

            $stats[] = $this->card(
                'Active Redirects',
                $this->formatCount($active),
                $this->formatCount((int) $hits).' total redirect hit(s)',
                'bi-link-45deg',
                'primary',
                'Redirects',
                'admin.redirects.index',
            );
        }

        if ($this->can($user, 'broken_links.view') && $this->modelReady(BrokenLink::class)) {
            $open = $this->safeCount(BrokenLink::class, fn (Builder $query) => $query->where('status', BrokenLink::STATUS_OPEN));
            $top = null;

            try {
                $top = BrokenLink::query()
                    ->where('status', BrokenLink::STATUS_OPEN)
                    ->orderByDesc('hits_count')
                    ->orderByDesc('last_seen_at')
                    ->first();
            } catch (Throwable) {
                $top = null;
            }

            $stats[] = $this->card(
                'Open Broken Links',
                $this->formatCount($open),
                $top ? str($top->path)->limit(45)->toString().' ('.$top->hits_count.' hit'.($top->hits_count === 1 ? '' : 's').')' : 'No open broken links',
                'bi-exclamation-triangle',
                $open > 0 ? 'warning' : 'success',
                'Broken Links',
                'admin.broken-links.index',
            );
        }

        return $stats;
    }

    /**
     * @return array{card: array<string, mixed>|null, warnings: array<int, array<string, mixed>>}
     */
    public function getSystemHealthSummary(?User $user = null): array
    {
        if (! $this->can($user, 'system_health.view') || ! class_exists(SystemHealthService::class)) {
            return ['card' => null, 'warnings' => []];
        }

        try {
            $health = app(SystemHealthService::class)->runAllChecks();
            $status = (string) ($health['overall_status'] ?? 'warning');
            $score = (int) ($health['score'] ?? 0);
            $summary = (array) ($health['summary'] ?? []);
            $tone = match ($status) {
                'success' => 'success',
                'danger' => 'danger',
                default => 'warning',
            };

            $warnings = collect($health['checks'] ?? [])
                ->filter(fn (array $check) => in_array($check['status'] ?? '', ['warning', 'danger'], true))
                ->take(5)
                ->map(fn (array $check) => [
                    'title' => (string) ($check['name'] ?? 'Health warning'),
                    'meta' => (string) ($check['message'] ?? 'Review system health.'),
                    'badge' => str((string) ($check['status'] ?? 'warning'))->title()->toString(),
                    'badgeClass' => ($check['status'] ?? '') === 'danger' ? 'text-bg-danger' : 'text-bg-warning',
                    'url' => $this->routeExists('admin.system-health.dashboard') ? route('admin.system-health.dashboard') : null,
                    'time' => null,
                ])
                ->values()
                ->all();

            return [
                'card' => $this->card('System Health Status', $score.'%', ($summary['warning'] ?? 0).' warning(s), '.($summary['danger'] ?? 0).' critical', 'bi-shield-check', $tone, 'System Health', 'admin.system-health.dashboard'),
                'warnings' => $warnings,
            ];
        } catch (Throwable) {
            return [
                'card' => $this->card('System Health Status', 'Check failed', 'Open health dashboard for details', 'bi-shield-exclamation', 'warning', 'System Health', 'admin.system-health.dashboard'),
                'warnings' => [],
            ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRecentItems(?User $user = null): array
    {
        $sections = [];

        if ($this->can($user, 'leads.view') && $this->modelReady(Lead::class)) {
            $sections[] = $this->section('Recent Leads', 'bi-person-lines-fill', 'admin.leads.index', 'No leads found.', $this->safeLatest(Lead::class, 5, null, fn (Lead $lead) => [
                'title' => $lead->name,
                'meta' => $lead->subject ?: ($lead->email ?: $lead->phone ?: 'Lead enquiry'),
                'badge' => Lead::label($lead->status),
                'badgeClass' => $lead->status === 'new' ? 'text-bg-success' : 'text-bg-light',
                'url' => $this->routeExists('admin.leads.show') ? route('admin.leads.show', $lead) : null,
                'time' => $lead->created_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'contact_messages.view') && $this->modelReady(ContactMessage::class)) {
            $sections[] = $this->section('Recent Contact Messages', 'bi-envelope-open', 'admin.contact-messages.index', 'No contact messages found.', $this->safeLatest(ContactMessage::class, 5, null, fn (ContactMessage $message) => [
                'title' => $message->name,
                'meta' => $message->subject ?: str($message->message)->limit(80)->toString(),
                'badge' => $message->is_read ? 'Read' : 'Unread',
                'badgeClass' => $message->is_read ? 'text-bg-light' : 'text-bg-warning',
                'url' => $this->routeExists('admin.contact-messages.show') ? route('admin.contact-messages.show', $message) : null,
                'time' => $message->created_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'proposals.view') && $this->modelReady(Proposal::class)) {
            $sections[] = $this->section('Recent Proposals', 'bi-file-earmark-text', 'admin.proposals.index', 'No proposals found.', $this->safeLatest(Proposal::class, 5, null, fn (Proposal $proposal) => [
                'title' => $proposal->proposal_no ?: $proposal->title,
                'meta' => $proposal->client_name.' - '.$this->formatMoney((float) $proposal->total_amount),
                'badge' => Proposal::label($proposal->status),
                'badgeClass' => $proposal->statusBadgeClass(),
                'url' => $this->routeExists('admin.proposals.show') ? route('admin.proposals.show', $proposal) : null,
                'time' => $proposal->created_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'client_requirements.view') && $this->modelReady(ClientRequirement::class)) {
            $sections[] = $this->section('Recent Requirement Forms', 'bi-clipboard-check', 'admin.client-requirements.index', 'No requirement forms found.', $this->safeLatest(ClientRequirement::class, 5, null, fn (ClientRequirement $requirement) => [
                'title' => $requirement->requirement_no ?: $requirement->client_name,
                'meta' => $requirement->client_name.' - '.($requirement->business_name ?: ($requirement->project_type ?: 'Requirement form')),
                'badge' => ClientRequirement::label($requirement->status),
                'badgeClass' => $requirement->statusBadgeClass(),
                'url' => $this->routeExists('admin.client-requirements.show') ? route('admin.client-requirements.show', $requirement) : null,
                'time' => ($requirement->submitted_at ?: $requirement->created_at)?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'client_projects.view') && $this->modelReady(ClientProject::class)) {
            $sections[] = $this->section('Recent Project Delivery', 'bi-kanban', 'admin.client-projects.index', 'No project delivery records found.', $this->safeLatest(ClientProject::class, 5, null, fn (ClientProject $project) => [
                'title' => $project->project_no ?: $project->project_title,
                'meta' => $project->client_name.' - '.($project->expected_delivery_date ? 'Due '.$project->expected_delivery_date->toFormattedDateString() : 'No delivery date'),
                'badge' => ClientProject::label($project->current_stage),
                'badgeClass' => $project->stageBadgeClass(),
                'url' => $this->routeExists('admin.client-projects.show') ? route('admin.client-projects.show', $project) : null,
                'time' => $project->updated_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'client_handover_notes.view') && $this->modelReady(ClientHandoverNote::class)) {
            $sections[] = $this->section('Recent Handover Notes', 'bi-file-earmark-check', 'admin.client-handover-notes.index', 'No handover notes found.', $this->safeLatest(ClientHandoverNote::class, 5, null, fn (ClientHandoverNote $note) => [
                'title' => $note->handover_no ?: $note->project_title,
                'meta' => $note->client_name.' - '.$note->project_title,
                'badge' => ClientHandoverNote::label($note->status),
                'badgeClass' => $note->statusBadgeClass(),
                'url' => $this->routeExists('admin.client-handover-notes.show') ? route('admin.client-handover-notes.show', $note) : null,
                'time' => $note->updated_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'qa_runs.view') && $this->modelReady(QaChecklistRun::class)) {
            $sections[] = $this->section('Recent QA Runs', 'bi-ui-checks-grid', 'admin.qa-checklist-runs.index', 'No QA runs found.', $this->safeLatest(QaChecklistRun::class, 5, fn (Builder $query) => $query->with('template:id,name'), fn (QaChecklistRun $run) => [
                'title' => $run->run_no ?: $run->title,
                'meta' => ($run->project_name ?: $run->client_name ?: 'Final QA').' - '.$run->completionPercent().'%',
                'badge' => QaChecklistRun::label($run->status),
                'badgeClass' => $run->statusBadgeClass(),
                'url' => $this->routeExists('admin.qa-checklist-runs.show') ? route('admin.qa-checklist-runs.show', $run) : null,
                'time' => $run->updated_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'portfolios.view') && $this->modelReady(Portfolio::class)) {
            $sections[] = $this->section('Recent Portfolios', 'bi-kanban', 'admin.portfolios.index', 'No portfolio items found.', $this->safeLatest(Portfolio::class, 5, fn (Builder $query) => $query->with('category:id,name'), fn (Portfolio $portfolio) => [
                'title' => $portfolio->title,
                'meta' => ($portfolio->category?->name ?: 'Uncategorized').' - '.$portfolio->projectTypeLabel(),
                'badge' => Portfolio::label($portfolio->status),
                'badgeClass' => $portfolio->statusBadgeClass(),
                'url' => $this->routeExists('admin.portfolios.show') ? route('admin.portfolios.show', $portfolio) : null,
                'time' => $portfolio->updated_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'service_packages.view') && $this->modelReady(ServicePackage::class)) {
            $sections[] = $this->section('Recent Service Packages', 'bi-box-seam', 'admin.service-packages.index', 'No packages found.', $this->safeLatest(ServicePackage::class, 5, null, fn (ServicePackage $package) => [
                'title' => $package->name,
                'meta' => ($package->price_label ?: 'No price label').' - '.ServicePackage::label($package->type),
                'badge' => $package->status ? 'Active' : 'Inactive',
                'badgeClass' => $package->statusBadgeClass(),
                'url' => $this->routeExists('admin.service-packages.show') ? route('admin.service-packages.show', $package) : null,
                'time' => $package->created_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'newsletter.view') && $this->modelReady(NewsletterSubscriber::class)) {
            $sections[] = $this->section('Recent Newsletter Subscribers', 'bi-send-check', 'admin.newsletter-subscribers.index', 'No subscribers found.', $this->safeLatest(NewsletterSubscriber::class, 5, null, fn (NewsletterSubscriber $subscriber) => [
                'title' => $subscriber->email,
                'meta' => $subscriber->name ?: NewsletterSubscriber::label($subscriber->source),
                'badge' => NewsletterSubscriber::label($subscriber->status),
                'badgeClass' => $subscriber->status === 'subscribed' ? 'text-bg-success' : 'text-bg-light',
                'url' => $this->routeExists('admin.newsletter-subscribers.show') ? route('admin.newsletter-subscribers.show', $subscriber) : null,
                'time' => ($subscriber->subscribed_at ?: $subscriber->created_at)?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'tenant_payments.view') && $this->tableExists('tenant_payments')) {
            $sections[] = $this->section('Recent Payments', 'bi-cash-stack', 'admin.tenant-payments.index', 'No payments found.', $this->safeLatest(TenantPayment::class, 5, fn (Builder $query) => $query->with('tenant:id,name'), fn (TenantPayment $payment) => [
                'title' => $payment->tenant?->name ?: 'Tenant payment',
                'meta' => $this->formatMoney((float) $payment->amount).' via '.TenantPayment::label($payment->payment_method),
                'badge' => TenantPayment::label($payment->payment_status),
                'badgeClass' => $payment->statusBadgeClass(),
                'url' => $this->routeExists('admin.tenant-payments.show') ? route('admin.tenant-payments.show', $payment) : null,
                'time' => ($payment->payment_date ?: $payment->created_at)?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'activity_logs.view') && $this->tableExists('activity_logs')) {
            $sections[] = $this->section('Recent Activity Logs', 'bi-clock-history', 'admin.activity-logs.index', 'No activity logs found.', $this->safeLatest(ActivityLog::class, 5, null, fn (ActivityLog $log) => [
                'title' => ActivityLog::label($log->action),
                'meta' => str($log->description ?: ActivityLog::label($log->module))->limit(90)->toString(),
                'badge' => ActivityLog::label($log->status),
                'badgeClass' => $log->status === 'failed' ? 'text-bg-danger' : ($log->status === 'warning' ? 'text-bg-warning' : 'text-bg-success'),
                'url' => $this->routeExists('admin.activity-logs.show') ? route('admin.activity-logs.show', $log) : null,
                'time' => $log->created_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'notifications.view') && $this->tableExists('admin_notifications')) {
            $sections[] = $this->section('Latest Notifications', 'bi-bell', 'admin.notifications.index', 'No notifications found.', $this->safeLatest(AdminNotification::class, 5, fn (Builder $query) => $query->visibleTo($user), fn (AdminNotification $notification) => [
                'title' => $notification->title,
                'meta' => $notification->message ?: AdminNotification::label($notification->module),
                'badge' => AdminNotification::label($notification->type),
                'badgeClass' => $notification->typeClass(),
                'url' => $notification->targetUrl(),
                'time' => $notification->created_at?->diffForHumans(),
            ]));
        }

        if ($this->can($user, 'analytics.view') && $this->tableExists('page_views')) {
            $sections[] = $this->section('Top Pages from Analytics', 'bi-bar-chart-line', 'admin.analytics.top-pages', 'No page views found.', $this->topPages($user));
        }

        if ($this->can($user, 'tenant_subscriptions.view') && $this->tableExists('tenant_subscriptions')) {
            $sections[] = $this->section('Expiring Client Subscriptions', 'bi-calendar2-week', 'admin.tenant-subscriptions.index', 'No expiring subscriptions found.', $this->safeLatest(TenantSubscription::class, 5, fn (Builder $query) => $query
                ->with('tenant:id,name')
                ->expiringWithin(30)
                ->orderBy('end_date'), fn (TenantSubscription $subscription) => [
                    'title' => $subscription->tenant?->name ?: 'Client subscription',
                    'meta' => $subscription->end_date ? 'Ends '.$subscription->end_date->toFormattedDateString() : 'No end date',
                    'badge' => TenantSubscription::label($subscription->status),
                    'badgeClass' => $subscription->statusBadgeClass(),
                    'url' => $this->routeExists('admin.tenant-subscriptions.show') ? route('admin.tenant-subscriptions.show', $subscription) : null,
                    'time' => $subscription->end_date?->diffForHumans(),
                ]));
        }

        return array_values(array_filter($sections, fn (array $section) => $section['items'] !== []));
    }

    public function safeCount(string $modelOrTable, ?callable $callback = null): int
    {
        try {
            if (class_exists($modelOrTable) && is_subclass_of($modelOrTable, Model::class)) {
                if (! $this->modelReady($modelOrTable)) {
                    return 0;
                }

                $query = $modelOrTable::query();
                $callback && $callback($query);

                return (int) $query->count();
            }

            if (! $this->tableExists($modelOrTable)) {
                return 0;
            }

            $query = DB::table($modelOrTable);
            $callback && $callback($query);

            return (int) $query->count();
        } catch (Throwable) {
            return 0;
        }
    }

    public function tableExists(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }

    public function routeExists(string $routeName): bool
    {
        try {
            return Route::has($routeName);
        } catch (Throwable) {
            return false;
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        try {
            return $this->tableExists($table) && Schema::hasColumn($table, $column);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function modelReady(string $model): bool
    {
        try {
            return class_exists($model)
                && is_subclass_of($model, Model::class)
                && $this->tableExists((new $model)->getTable());
        } catch (Throwable) {
            return false;
        }
    }

    private function can(?User $user, string $permission): bool
    {
        try {
            return (bool) $user?->hasPermission($permission);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function safeSum(string $model, string $column, ?callable $callback = null): float
    {
        try {
            if (! $this->modelReady($model)) {
                return 0.0;
            }

            $query = $model::query();
            $callback && $callback($query);

            return (float) $query->sum($column);
        } catch (Throwable) {
            return 0.0;
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @return array<int, array<string, mixed>>
     */
    private function safeLatest(string $model, int $limit, ?callable $callback, callable $map): array
    {
        try {
            if (! $this->modelReady($model)) {
                return [];
            }

            $query = $model::query();
            $callback && $callback($query);

            if (! str_contains(strtolower((string) $query->toSql()), 'order by')) {
                $query->latest();
            }

            return $query->limit($limit)->get()->map($map)->values()->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function topPages(?User $user): array
    {
        try {
            $tenantId = $this->analyticsTenantId($user);
            if (! $user?->isSuperAdmin() && ! $tenantId) {
                return [];
            }

            return PageView::query()
                ->forTenant($tenantId)
                ->select('path', DB::raw('count(*) as views'))
                ->whereNotNull('path')
                ->groupBy('path')
                ->orderByDesc('views')
                ->limit(5)
                ->get()
                ->map(fn (PageView $pageView) => [
                    'title' => $pageView->path ?: '/',
                    'meta' => $this->formatCount((int) $pageView->views).' view(s)',
                    'badge' => 'Page',
                    'badgeClass' => 'text-bg-light',
                    'url' => $this->routeExists('admin.analytics.top-pages') ? route('admin.analytics.top-pages') : null,
                    'time' => null,
                ])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getQuickActions(?User $user): array
    {
        $actions = [
            ['Add Page', 'pages.create', 'admin.pages.create', 'bi-file-earmark-plus', 'primary'],
            ['Add Service', 'services.create', 'admin.services.create', 'bi-briefcase', 'success'],
            ['Add Hero Slider', 'hero_sliders.create', 'admin.hero-sliders.create', 'bi-images', 'info'],
            ['Add Lead', 'leads.create', 'admin.leads.create', 'bi-person-plus', 'primary'],
            ['Create Proposal', 'proposals.create', 'admin.proposals.create', 'bi-file-earmark-plus', 'success'],
            ['Create Requirement', 'client_requirements.create', 'admin.client-requirements.create', 'bi-clipboard-plus', 'info'],
            ['Create Project', 'client_projects.create', 'admin.client-projects.create', 'bi-kanban', 'primary'],
            ['Create Handover', 'client_handover_notes.create', 'admin.client-handover-notes.create', 'bi-file-earmark-check', 'success'],
            ['Create QA Run', 'qa_runs.create', 'admin.qa-checklist-runs.create', 'bi-ui-checks-grid', 'warning'],
            ['Add Portfolio', 'portfolios.create', 'admin.portfolios.create', 'bi-kanban', 'success'],
            ['Add Package', 'service_packages.create', 'admin.service-packages.create', 'bi-box-seam', 'info'],
            ['Open Media Library', 'media_library.view', 'admin.website.media-library.index', 'bi-folder2-open', 'warning'],
            ['Run Backup', 'backups.create', 'admin.backups.create', 'bi-database-add', 'secondary'],
            ['View Health Check', 'system_health.view', 'admin.system-health.dashboard', 'bi-shield-check', 'success'],
            ['Cache Tools', 'maintenance_tools.view', 'admin.maintenance-tools.index', 'bi-speedometer2', 'warning'],
            ['Error Pages', 'custom_error_pages.view', 'admin.custom-error-pages.index', 'bi-file-earmark-break', 'secondary'],
            ['Create Redirect', 'redirects.create', 'admin.redirects.create', 'bi-link-45deg', 'primary'],
            ['Broken Links', 'broken_links.view', 'admin.broken-links.index', 'bi-exclamation-triangle', 'warning'],
            ['Help Docs', 'admin_help.view', 'admin.help.index', 'bi-question-circle', 'info'],
            ['Demo Setup', 'demo_setup.view', 'admin.demo-setup.index', 'bi-magic', 'info'],
        ];

        $visible = collect($actions)
            ->filter(fn (array $action) => $this->can($user, $action[1]) && $this->routeExists($action[2]))
            ->map(fn (array $action) => [
                'label' => $action[0],
                'url' => route($action[2]),
                'icon' => $action[3],
                'tone' => $action[4],
            ])
            ->values()
            ->all();

        $visible[] = [
            'label' => 'Visit Website',
            'url' => url('/'),
            'icon' => 'bi-box-arrow-up-right',
            'tone' => 'dark',
        ];

        return $visible;
    }

    private function getNotificationCard(?User $user): ?array
    {
        if (! $this->can($user, 'notifications.view') || ! $this->tableExists('admin_notifications')) {
            return null;
        }

        $unread = $this->safeCount(AdminNotification::class, fn (Builder $query) => $query->visibleTo($user)->unread());

        return $this->card('Unread Notifications', $this->formatCount($unread), 'Visible admin alerts', 'bi-bell', $unread > 0 ? 'warning' : 'success', 'Notifications', 'admin.notifications.index');
    }

    /**
     * @return array<int, string>
     */
    private function skippedModules(?User $user): array
    {
        $modules = [
            'Analytics' => ['analytics.view', 'visitor_sessions'],
            'Tenants' => ['tenants.view', 'tenants'],
            'Subscriptions' => ['subscriptions.dashboard', 'tenant_subscriptions'],
            'Notifications' => ['notifications.view', 'admin_notifications'],
            'System Health' => ['system_health.view', null],
            'Newsletter' => ['newsletter.view', 'newsletter_subscribers'],
            'Client Requirements' => ['client_requirements.view', 'client_requirements'],
            'Project Delivery' => ['client_projects.view', 'client_projects'],
            'Client Handover Notes' => ['client_handover_notes.view', 'client_handover_notes'],
            'QA Runs' => ['qa_runs.view', 'qa_checklist_runs'],
            'Portfolio' => ['portfolios.view', 'portfolios'],
            'Maintenance Tools' => ['maintenance_tools.view', 'maintenance_logs'],
            'Custom Error Pages' => ['custom_error_pages.view', 'custom_error_pages'],
            'Redirects' => ['redirects.view', 'redirects'],
            'Broken Links' => ['broken_links.view', 'broken_links'],
            'Activity Logs' => ['activity_logs.view', 'activity_logs'],
        ];

        return collect($modules)
            ->filter(fn (array $module) => $this->can($user, $module[0]) && $module[1] && ! $this->tableExists($module[1]))
            ->keys()
            ->values()
            ->all();
    }

    private function analyticsTenantId(?User $user): ?int
    {
        if ($user?->isSuperAdmin()) {
            return null;
        }

        try {
            return app(TenantManager::class)->selectedTenant()?->id;
        } catch (Throwable) {
            return null;
        }
    }

    private function scopeLabel(?User $user): string
    {
        if (! $this->tableExists('tenants')) {
            return 'Global CMS';
        }

        if ($user?->isSuperAdmin()) {
            return 'Global admin view';
        }

        try {
            return app(TenantManager::class)->selectedTenant()?->name ?: 'Selected tenant';
        } catch (Throwable) {
            return 'Selected tenant';
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function card(string $label, string $value, string $helper, string $icon, string $tone, string $module, ?string $route): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'helper' => $helper,
            'icon' => $icon,
            'tone' => $tone,
            'module' => $module,
            'url' => $route && $this->routeExists($route) ? route($route) : null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function section(string $title, string $icon, string $route, string $empty, array $items): array
    {
        return [
            'title' => $title,
            'icon' => $icon,
            'route' => $this->routeExists($route) ? route($route) : null,
            'empty' => $empty,
            'items' => $items,
        ];
    }

    private function formatCount(int $value): string
    {
        return number_format($value);
    }

    private function formatMoney(float $value): string
    {
        return 'Rs. '.number_format($value, 2);
    }
}
