<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmDirectories;
use App\Services\Crm\CrmTargetReports;
use App\Services\Crm\SupportAccess;
use App\Services\Crm\SupportReports;
use App\Services\Pos\PosCatalog;
use App\Support\CsvCell;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceController extends Controller
{
    public function __construct(private readonly CrmAccess $access, private readonly CrmDirectories $directories) {}

    public function dashboard(Request $request, Tenant $tenant, SupportAccess $supportAccess, SupportReports $supportReports, CrmTargetReports $targets): View
    {
        $context = $this->access->context($request);
        $filters = $this->filters($request);
        $leads = $this->query($context, 'leads', $filters);
        $opportunities = $this->query($context, 'opportunities', $filters);
        $activities = $this->query($context, 'activities', $filters);
        $states = (clone $leads)->groupBy('crm_leads.status')->selectRaw('crm_leads.status, COUNT(*) as total')->pluck('total', 'status');
        $sources = (clone $leads)->groupBy('source.name')->selectRaw('source.name, COUNT(*) as total')->orderByDesc('total')->get();
        $pipeline = $opportunities->groupBy('stage.kind', 'stage.name')->selectRaw("stage.kind, stage.name, COUNT(*) AS total,
            SUM(crm_opportunities.value_minor) AS value_minor, SUM(ROUND(crm_opportunities.value_minor * stage.probability / 100.0)) AS weighted_minor")
            ->orderBy('stage.kind')->orderBy('stage.name')->get();
        $lost = $this->query($context, 'opportunities', $filters)->where('stage.kind', 'lost')->groupBy('crm_opportunities.lost_reason')
            ->selectRaw('crm_opportunities.lost_reason, COUNT(*) AS total')->orderByDesc('total')->limit(10)->get();
        $performance = $this->query($context, 'opportunities', $filters)->groupBy('salesperson.id', 'salesperson.name')
            ->selectRaw("salesperson.name, COUNT(*) AS total, COUNT(CASE WHEN stage.kind = 'won' THEN 1 END) AS won,
                SUM(CASE WHEN stage.kind = 'won' THEN crm_opportunities.value_minor ELSE 0 END) AS won_minor")
            ->orderByDesc('won_minor')->limit(20)->get();
        $leadsByAssignee = (clone $leads)->groupBy('salesperson.id', 'salesperson.name')
            ->selectRaw("salesperson.name, COUNT(*) AS total, COUNT(CASE WHEN crm_leads.status = 'converted' THEN 1 END) AS converted")
            ->orderByDesc('total')->limit(20)->get();
        $activity = (clone $activities)->selectRaw("COUNT(*) AS total,
            COUNT(CASE WHEN crm_activities.status = 'completed' THEN 1 END) AS complete,
            COUNT(CASE WHEN crm_activities.status = 'open' AND crm_activities.due_at < ? THEN 1 END) AS overdue,
            COUNT(CASE WHEN crm_activities.status = 'open' AND crm_activities.kind = 'follow_up' AND crm_activities.scheduled_at >= ? THEN 1 END) AS follow_ups",
            [now(), now()])->first();
        $directories = $this->options($context);
        $enabled = $this->access->enabled($context);
        $support = $supportAccess->visible($context) ? $supportReports->totals($supportReports->records($context, $filters)) : null;
        $targetSummary = $targets->dashboard($context, $filters);
        $attribution = app(\App\Services\Crm\CrmTransactionReports::class)->canAttribute($context);
        $retention = app(\App\Services\Crm\CrmTransactionReports::class)->canReadSales($context);

        return view('admin.business.crm.dashboard', compact('tenant', 'states', 'sources', 'pipeline', 'lost', 'performance',
            'leadsByAssignee', 'activity', 'directories', 'enabled', 'support', 'targetSummary', 'attribution', 'retention'));
    }

    public function listing(Request $request, Tenant $tenant, string $kind): View
    {
        $context = $this->access->context($request);
        $filters = $this->filters($request);
        $calendar = $request->routeIs('admin.business.crm.calendar');
        $isActivity = $kind === 'activities';
        $period = null;
        if ($calendar) {
            $date = $filters['from'] ?? today(Gst::TIMEZONE)->startOfWeek()->toDateString();
            $filters = [...$filters, 'from' => $date, 'to' => Carbon::parse($date, Gst::TIMEZONE)->addDays(6)->toDateString()];
            $period = [$filters['from'], $filters['to']];
        }
        $table = 'crm_'.$kind;
        $rows = $this->query($context, $kind, $filters)->when($calendar, fn ($query) => $query->orderBy('crm_activities.scheduled_at'))
            ->latest($table.'.id')->select($table.'.*', 'branch.name as branch_name', 'salesperson.name as salesperson')
            ->when($kind === 'leads', fn ($query) => $query->addSelect('source.name as source'))
            ->when($kind === 'opportunities', fn ($query) => $query->addSelect('stage.name as stage', 'stage.kind as stage_kind'))
            ->paginate(20)->withQueryString();
        $directories = $this->options($context);
        $write = $this->access->enabled($context) && $context->branch;

        return view('admin.business.crm.list', compact('tenant', 'kind', 'rows', 'directories', 'write', 'calendar', 'isActivity', 'period'));
    }

    public function board(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request);
        $filters = $this->filters($request);
        $directories = $this->options($context);
        $id = $filters['pipeline_id'] ?? $directories['pipelines']->first()?->id;
        $stages = $id ? $this->directories->stages($tenant->id, $id)->orderBy('position')->orderBy('id')->get() : collect();
        $query = $this->query($context, 'opportunities', [...$filters, 'pipeline_id' => $id]);
        $counts = (clone $query)->groupBy('crm_opportunities.stage_id')->selectRaw('crm_opportunities.stage_id, COUNT(*) AS total')->pluck('total', 'stage_id');
        $ranked = $query->select('crm_opportunities.id', 'crm_opportunities.reference', 'crm_opportunities.name', 'crm_opportunities.stage_id',
            'crm_opportunities.value_minor', 'crm_opportunities.version', 'crm_opportunities.closed_at', 'salesperson.name as salesperson')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY crm_opportunities.stage_id ORDER BY crm_opportunities.updated_at DESC, crm_opportunities.id DESC) AS position');
        $rows = DB::query()->fromSub($ranked, 'ranked')->where('position', '<=', 20)->orderBy('position')->get()->groupBy('stage_id');
        $board = [
            'writable' => $context->branch !== null && $this->access->enabled($context),
            'canReopen' => $context->membership->hasBusinessWideAccess(),
            'stages' => $stages->map(fn ($stage) => [
                'id' => $stage->id, 'name' => $stage->name, 'kind' => $stage->kind, 'active' => (bool) $stage->active, 'probability' => $stage->probability,
                'count' => $counts[$stage->id] ?? 0,
                'cards' => $rows->get($stage->id, collect())->map(fn ($row) => [...(array) $row,
                    'url' => route('admin.business.crm.record', [$tenant, 'opportunities', $row->id]),
                    'move' => route('admin.business.crm.opportunity.move', [$tenant, $row->id]),
                ])->values(),
            ])->values(),
        ];

        return view('admin.business.crm.board', compact('tenant', 'board', 'directories', 'id'));
    }

    public function inbox(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request);
        $rows = $this->access->records($context, 'crm_reminders')->where('assigned_user_id', $context->membership->user_id)
            ->latest('id')->simplePaginate(20);
        $enabled = $this->access->enabled($context);

        return view('admin.business.crm.inbox', compact('tenant', 'rows', 'enabled'));
    }

    public function markRead(Request $request, Tenant $tenant, int $id): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($id): void {
            $query = $this->access->records($context, 'crm_reminders')->where('assigned_user_id', $context->membership->user_id)->where('id', $id);
            abort_unless((clone $query)->exists(), 404);
            $query->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
        }, branch: false);

        return back();
    }

    public function export(Request $request, Tenant $tenant, string $kind): StreamedResponse
    {
        $context = $this->access->context($request);
        $table = 'crm_'.$kind;
        $query = $this->query($context, $kind, $this->filters($request))
            ->select($table.'.*', 'branch.name as branch_name', 'salesperson.name as salesperson')
            ->when($kind === 'opportunities', fn ($query) => $query->addSelect('stage.name as stage', 'stage.probability', 'stage.kind as stage_kind'))
            ->when($kind === 'leads', fn ($query) => $query->addSelect('source.name as source'));
        $header = match ($kind) {
            'leads' => ['Reference', 'Lead', 'Branch', 'Assigned user', 'Status', 'Source', 'Estimated value INR'],
            'opportunities' => ['Reference', 'Opportunity', 'Branch', 'Assigned user', 'Stage', 'Deal value INR', 'Open weighted value INR', 'Expected close', 'Loss reason'],
            'activities' => ['ID', 'Subject', 'Branch', 'Assigned user', 'Type', 'Status', 'Scheduled UTC', 'Due UTC', 'Completed UTC'],
        };

        return response()->streamDownload(function () use ($query, $table, $kind, $header): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, $header, escape: '');
            foreach ($query->lazyById(200, $table.'.id', 'id') as $row) {
                $values = match ($kind) {
                    'leads' => [$row->reference, $row->name, $row->branch_name, $row->salesperson, $row->status, $row->source,
                        BillingAmounts::format($row->value_minor)],
                    'opportunities' => [$row->reference, $row->name, $row->branch_name, $row->salesperson, $row->stage,
                        BillingAmounts::format($row->value_minor), BillingAmounts::format($row->stage_kind === 'open'
                            ? BillingAmounts::ratio($row->value_minor, $row->probability, 100) : 0), $row->expected_on, $row->lost_reason],
                    'activities' => [$row->id, $row->subject, $row->branch_name, $row->salesperson, $row->kind, $row->status,
                        $row->scheduled_at, $row->due_at, $row->completed_at],
                };
                fputcsv($output, array_map(CsvCell::protect(...), $values), escape: '');
            }
            fclose($output);
        }, 'crm-'.$kind.'.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
            'branch_id' => 'nullable|integer|min:1', 'assigned_user_id' => 'nullable|integer|min:1', 'pipeline_id' => 'nullable|integer|min:1',
            'source_id' => 'nullable|integer|min:1', 'activity_kind' => 'nullable|string|max:24', 'status' => 'nullable|string|max:24',
            'search' => 'nullable|string|max:100',
        ]);
    }

    private function query(BusinessDataContext $context, string $kind, array $filter): Builder
    {
        $table = 'crm_'.$kind;
        $query = $this->access->records($context, $table)->join('tenant_branches as branch', 'branch.id', '=', $table.'.branch_id')
            ->join('users as salesperson', 'salesperson.id', '=', $table.'.assigned_user_id');
        if ($kind === 'leads') {
            $query->join('crm_lead_sources as source', 'source.id', '=', 'crm_leads.source_id')
                ->when(isset($filter['source_id']), fn ($rows) => $rows->where('crm_leads.source_id', $filter['source_id']));
        } elseif ($kind === 'opportunities') {
            $query->join('crm_stages as stage', 'stage.id', '=', 'crm_opportunities.stage_id')
                ->when(isset($filter['pipeline_id']), fn ($rows) => $rows->where('crm_opportunities.pipeline_id', $filter['pipeline_id']));
        } else {
            $query->when(isset($filter['activity_kind']), fn ($rows) => $rows->where('crm_activities.kind', $filter['activity_kind']));
        }
        $date = $table.'.'.($kind === 'activities' ? 'scheduled_at' : 'created_at');
        if (isset($filter['from'])) {
            $query->where($date, '>=', Carbon::parse($filter['from'], Gst::TIMEZONE)->startOfDay()->utc());
        }
        if (isset($filter['to'])) {
            $query->where($date, '<', Carbon::parse($filter['to'], Gst::TIMEZONE)->addDay()->startOfDay()->utc());
        }
        if (isset($filter['search'])) {
            $pattern = PosCatalog::pattern($filter['search']);
            $field = $kind === 'activities' ? 'subject' : 'name';
            $query->where(fn ($rows) => $rows->whereRaw("$table.$field like ? escape '!'", [$pattern])
                ->when($kind !== 'activities', fn ($matches) => $matches->orWhereRaw("$table.reference like ? escape '!'", [$pattern]))
                ->when($kind === 'leads', fn ($matches) => $matches->orWhereRaw("crm_leads.email like ? escape '!'", [$pattern])
                    ->orWhereRaw("crm_leads.phone like ? escape '!'", [$pattern])));
        }
        foreach (['branch_id', 'assigned_user_id'] as $field) {
            $query->when(isset($filter[$field]), fn ($rows) => $rows->where($table.'.'.$field, $filter[$field]));
        }
        if (isset($filter['status'])) {
            $status = $filter['status'];
            if ($kind === 'activities' && in_array($status, ['upcoming', 'today', 'overdue'], true)) {
                $query->where('crm_activities.status', 'open');
                $status === 'upcoming' ? $query->where('crm_activities.scheduled_at', '>=', now())
                    : ($status === 'overdue' ? $query->where('crm_activities.due_at', '<', now())
                        : $query->where('crm_activities.scheduled_at', '>=', today(Gst::TIMEZONE)->utc())
                            ->where('crm_activities.scheduled_at', '<', today(Gst::TIMEZONE)->addDay()->utc()));
            } else {
                $query->where($kind === 'opportunities' ? 'stage.kind' : $table.'.status', $status);
            }
        }

        return $query;
    }

    private function options(BusinessDataContext $context): array
    {
        $tenant = $context->tenant()->id;

        return [
            'branches' => $context->tenant()->branches()->when($context->branch, fn ($rows) => $rows->whereKey($context->branch->id))
                ->orderBy('name')->get(['id', 'name']),
            'pipelines' => $this->access->business($tenant, 'crm_pipelines')->orderByDesc('active')->orderBy('name')->get(['id', 'name']),
            'sources' => $this->access->business($tenant, 'crm_lead_sources')->orderBy('name')->get(['id', 'name']),
            'users' => ($context->branch ? $this->access->assignees($tenant, $context->branch->id)
                : DB::table('tenant_memberships as member')->where('member.tenant_id', $tenant)->whereIn('member.role', ['owner', 'business_admin', 'manager']))
                ->join('users', 'users.id', '=', 'member.user_id')->orderBy('users.name')->get(['users.id', 'users.name']),
        ];
    }
}
