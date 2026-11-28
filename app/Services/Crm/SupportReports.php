<?php

namespace App\Services\Crm;

use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Pos\PosCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

class SupportReports
{
    public function __construct(private readonly SupportAccess $access) {}

    public function records(BusinessDataContext $context, array $filters): Builder
    {
        $query = $this->access->tickets($context)->join('crm_support_categories as category', 'category.id', '=', 'crm_support_tickets.category_id')
            ->join('tenant_branches as branch', 'branch.id', '=', 'crm_support_tickets.branch_id')
            ->leftJoin('users as assignee', 'assignee.id', '=', 'crm_support_tickets.assigned_user_id');
        foreach (['branch_id', 'category_id', 'assigned_user_id', 'priority', 'status', 'customer_id'] as $key) {
            $query->when(isset($filters[$key]), fn ($rows) => $rows->where('crm_support_tickets.'.$key, $filters[$key]));
        }
        if (isset($filters['from'])) {
            $query->where('crm_support_tickets.created_at', '>=', Carbon::parse($filters['from'], Gst::TIMEZONE)->startOfDay()->utc());
        }
        if (isset($filters['to'])) {
            $query->where('crm_support_tickets.created_at', '<', Carbon::parse($filters['to'], Gst::TIMEZONE)->startOfDay()->addDay()->utc());
        }
        if (isset($filters['search'])) {
            $pattern = PosCatalog::pattern($filters['search']);
            $query->where(fn ($rows) => $rows->whereRaw("crm_support_tickets.subject like ? escape '!'", [$pattern])
                ->orWhereRaw("crm_support_tickets.reference like ? escape '!'", [$pattern]));
        }
        match ($filters['view'] ?? '') {
            'mine' => $query->where('crm_support_tickets.assigned_user_id', $context->membership->user_id),
            'unassigned' => $this->open($query)->whereNull('crm_support_tickets.assigned_user_id'),
            'open' => $this->open($query),
            'response' => $this->open($query)->whereNull('first_response_at')->where('response_due_at', '<', now()),
            'resolution' => $this->open($query)->where('resolution_due_at', '<', now()),
            'resolved' => $query->where('resolved_at', '>=', now()->subDays(7)),
            'overdue' => $this->open($query)->where(fn ($rows) => $rows->where('resolution_due_at', '<', now())
                ->orWhere(fn ($response) => $response->whereNull('first_response_at')->where('response_due_at', '<', now()))),
            'escalations', 'reopened' => $query->whereExists(fn ($events) => $events->selectRaw('1')->from('crm_support_events')
                ->whereColumn('crm_support_events.ticket_id', 'crm_support_tickets.id')
                ->whereIn('action', $filters['view'] === 'reopened' ? ['reopened'] : ['escalate', 'sla_escalated'])),
            default => $query,
        };

        return $query;
    }

    public function totals(Builder $rows): stdClass
    {
        $active = "crm_support_tickets.status NOT IN ('resolved', 'closed')";
        $created = 'crm_support_tickets.created_at';
        $response = $this->elapsed($created, 'first_response_at');
        $resolution = $this->elapsed($created, 'resolved_at');

        return (clone $rows)->selectRaw("COUNT(*) total, COUNT(CASE WHEN $active THEN 1 END) open_total,
            COUNT(CASE WHEN $active AND assigned_user_id IS NULL THEN 1 END) unassigned,
            COUNT(CASE WHEN $active AND first_response_at IS NULL AND response_due_at < ? THEN 1 END) overdue_response,
            COUNT(CASE WHEN $active AND resolution_due_at < ? THEN 1 END) overdue_resolution,
            COUNT(CASE WHEN resolved_at >= ? THEN 1 END) recently_resolved,
            COUNT(CASE WHEN first_response_at <= response_due_at THEN 1 END) response_met,
            COUNT(CASE WHEN first_response_at IS NOT NULL OR response_due_at < ? OR NOT ($active) THEN 1 END) response_observed,
            COUNT(CASE WHEN resolved_at <= resolution_due_at THEN 1 END) resolution_met,
            COUNT(CASE WHEN resolved_at IS NOT NULL OR resolution_due_at < ? THEN 1 END) resolution_observed,
            AVG($response) average_response, AVG($resolution) average_resolution",
            [now(), now(), now()->subDays(7), now(), now()])->first();
    }

    private function open(Builder $query): Builder
    {
        return $query->whereNotIn('crm_support_tickets.status', SupportTickets::FINISHED);
    }

    private function elapsed(string $start, string $end): string
    {
        return DB::getDriverName() === 'sqlite' ? "(julianday($end) - julianday($start)) * 1440.0" : "TIMESTAMPDIFF(SECOND, $start, $end) / 60.0";
    }
}
