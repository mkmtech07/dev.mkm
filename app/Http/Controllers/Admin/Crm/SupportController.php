<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Billing\SalesInvoice;
use App\Models\Tenant;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Billing\BillingAccess;
use App\Services\BusinessDataContext;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmSales;
use App\Services\Crm\SupportAccess;
use App\Services\Crm\SupportReports;
use App\Services\Crm\SupportTickets;
use App\Services\Ecommerce\StoreAccess;
use App\Support\CsvCell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportController extends Controller
{
    public function __construct(private readonly CrmAccess $crm, private readonly SupportAccess $access,
        private readonly SupportTickets $tickets, private readonly SupportReports $reports,
        private readonly BillingAccess $billing, private readonly StoreAccess $store) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request);
        $filters = $this->filters($request);
        $query = $this->reports->records($context, $filters);
        $totals = $this->reports->totals($query);
        $report = $request->routeIs('admin.business.crm.support.reports');
        $groups = [];
        if ($report) {
            foreach (['Status' => ['crm_support_tickets.status'], 'Priority' => ['crm_support_tickets.priority'], 'Category' => ['category.name', 'category.id'],
                'Branch' => ['branch.name', 'branch.id'], 'Assigned user' => ['assignee.name', 'assignee.id']] as $label => $fields) {
                $groups[$label] = (clone $query)->groupBy(...$fields)->selectRaw("{$fields[0]} as name, COUNT(*) as total")->orderByDesc('total')->limit(30)->get();
            }
        }
        $rows = $this->listRows($query)->latest('crm_support_tickets.id')->paginate(20)->withQueryString();
        $categories = $this->crm->business($tenant->id, 'crm_support_categories')->orderBy('name')->pluck('name', 'id');
        $enabled = $context->branch && $this->access->active($context);
        $branches = $tenant->branches()->when($context->branch, fn ($query) => $query->whereKey($context->branch->id))->orderBy('name')->pluck('name', 'id');
        $users = $context->branch ? $this->assignees($tenant->id, $context->branch->id) : $tenant->memberships()
            ->join('users', 'users.id', '=', 'tenant_memberships.user_id')->orderBy('users.name')->pluck('users.name', 'users.id');

        return view('admin.business.crm.support.index', compact('tenant', 'filters', 'totals', 'report', 'groups', 'rows', 'categories', 'enabled', 'branches', 'users'));
    }

    public function create(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'create');
        $settings = $this->access->settings($tenant->id);
        $categories = $this->crm->business($tenant->id, 'crm_support_categories')->where('active', true)->orderBy('name')->pluck('name', 'id');
        $assignees = $this->assignees($tenant->id, $context->branch->id);
        $ordersAvailable = $this->store->enabled($context) && $this->store->allows($context, 'read');
        $invoicesAvailable = $this->billing->entitled($context) && $this->billing->allows($context, 'invoices');
        $customers = $tenant->customers()->where('status', 'active')->orderBy('name')->limit(100)->get(['id', 'code', 'name']);
        $customer = $request->validate(['customer_id' => 'nullable|integer|min:1'])['customer_id'] ?? null;
        $key = (string) Str::uuid();

        return view('admin.business.crm.support.create', compact('tenant', 'settings', 'categories', 'assignees', 'ordersAvailable', 'invoicesAvailable', 'customers', 'customer', 'key'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => 'required|integer|min:1', 'subject' => 'required|string|max:160', 'description' => 'required|string|max:6000',
            'customer_id' => 'nullable|integer|min:1', 'order_number' => 'nullable|regex:/^WEB-[A-F0-9]{20}$/', 'invoice_id' => 'nullable|integer|min:1',
            'assigned_user_id' => 'nullable|integer|min:1', 'priority' => ['nullable', Rule::in(CrmSales::PRIORITIES)],
            'attachment' => SupportingDocuments::RULE, 'request_key' => 'required|uuid',
        ]);
        $id = $this->tickets->withUpload($request->file('attachment'), fn ($upload, $digest) => $this->access->write($request, 'create',
            function (BusinessDataContext $context) use ($tenant, $data, $upload, $digest) {
                $order = null;
                if (isset($data['order_number'])) {
                    abort_unless($this->store->enabled($context) && $this->store->allows($context, 'read'), 403);
                    $order = $this->store->orders($context)->where('number', $data['order_number'])->first() ?? abort(404);
                }
                $invoice = isset($data['invoice_id']) ? $this->invoices($context)?->find($data['invoice_id']) ?? abort(404) : null;
                $customer = (int) ($data['customer_id'] ?? $order?->customer_id ?? $invoice?->customer_id ?? 0);
                abort_unless($tenant->customers()->whereKey($customer)->exists(), 422, 'Select an existing customer or eligible source record.');
                abort_if(($invoice && (int) $invoice->customer_id !== $customer) || ($order && (int) $order->customer_id !== $customer)
                    || ($invoice && $order && $order->invoice_id !== $invoice->id), 422, 'Select related records for the same transaction and customer.');

                return $this->tickets->create($this->access->settings($tenant->id), $context->branch->id,
                    [...$data, 'customer_id' => $customer, 'order_id' => $order?->id, 'invoice_id' => $invoice?->id],
                    $context->membership->user_id, $order?->identity_id, $upload, $digest);
            }));

        return to_route('admin.business.crm.support.show', [$tenant, $id])->with('success', 'Support ticket recorded.');
    }

    public function show(Request $request, Tenant $tenant, int $id): View
    {
        $context = $this->access->context($request);
        $ticket = $this->ticket($context, $id);
        $messages = $this->tickets->messages($ticket)->leftJoin('users as actor', 'actor.id', '=', 'staff_id')->latest('crm_support_messages.id')
            ->simplePaginate(20, ['crm_support_messages.*', 'actor.name as actor'], 'thread_page')->withQueryString();
        $events = $this->crm->business($tenant->id, 'crm_support_events')->where('ticket_id', $id)->leftJoin('users as actor', 'actor.id', '=', 'actor_id')
            ->latest('crm_support_events.id')->simplePaginate(10, ['crm_support_events.*', 'actor.name as actor'], 'events_page')->withQueryString();
        $assignees = $this->assignees($tenant->id, $ticket->branch_id);
        $enabled = $this->access->active($context);
        $order = $ticket->order_id && $this->store->enabled($context) && $this->store->allows($context, 'read')
            ? $this->store->orders($context)->find($ticket->order_id, ['id', 'number', 'invoice_id']) : null;
        $invoiceId = $ticket->invoice_id ?? $order?->invoice_id;
        $invoice = $invoiceId ? $this->invoices($context)?->find($invoiceId) : null;
        $customer = $ticket->customer_id && (app(\App\Services\ModuleEntitlements::class)->forContext($context)['customers']['enabled'] ?? false)
            ? $tenant->customers()->find($ticket->customer_id) : null;
        $category = $this->crm->business($tenant->id, 'crm_support_categories')->where('id', $ticket->category_id)->value('name');
        $assign = $assignees->get($ticket->assigned_user_id);

        return view('admin.business.crm.support.show', compact('tenant', 'ticket', 'messages', 'events', 'assignees', 'enabled', 'order', 'invoice', 'customer', 'category', 'assign'));
    }

    public function reply(Request $request, Tenant $tenant, int $id): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|in:public,internal', 'body' => 'required|string|max:6000', 'attachment' => SupportingDocuments::RULE]);
        $this->tickets->withUpload($request->file('attachment'), fn ($upload) => $this->access->write($request, 'existing',
            fn (BusinessDataContext $context) => $this->tickets->reply($this->ticket($context, $id, true), $data['kind'], $data['body'], $upload, $context->membership->user_id)));

        return to_route('admin.business.crm.support.show', [$tenant, $id])->with('success', 'Message added.');
    }

    public function change(Request $request, Tenant $tenant, int $id, string $action): RedirectResponse
    {
        $rules = match ($action) {
            'status' => ['status' => ['required', Rule::in(array_keys(SupportTickets::STATES))], 'reason' => 'required_if:status,reopened|nullable|string|max:500'],
            'assign' => ['assigned_user_id' => 'present|nullable|integer|min:1'],
            'priority' => ['priority' => ['required', Rule::in(CrmSales::PRIORITIES)]],
            'escalate' => ['reason' => 'required|string|max:500'],
        };
        $data = $request->validate(['version' => 'required|integer|min:1', ...$rules]);
        $this->access->write($request, 'existing', fn (BusinessDataContext $context) => $this->tickets->change($this->ticket($context, $id, true),
            $action, $data, $context->membership->user_id, $this->access->active($context), $this->access->settings($tenant->id)));

        return back()->with('success', 'Ticket updated.');
    }

    public function download(Request $request, Tenant $tenant, int $id, int $message): StreamedResponse
    {
        return $this->tickets->download($this->ticket($this->access->context($request), $id), $message);
    }

    public function export(Request $request, Tenant $tenant): StreamedResponse
    {
        $query = $this->listRows($this->reports->records($this->access->context($request), $this->filters($request)));

        return response()->streamDownload(function () use ($query): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Reference', 'Subject', 'Category', 'Priority', 'Branch', 'Assigned to', 'Status', 'Opened (UTC)',
                'First response deadline (UTC)', 'First response (UTC)', 'Resolution deadline (UTC)', 'Resolved (UTC)', 'Closed (UTC)'], escape: '');
            foreach ($query->lazyById(200, 'crm_support_tickets.id', 'id') as $row) {
                fputcsv($file, array_map(CsvCell::protect(...), [$row->reference, $row->subject, $row->category, $row->priority,
                    $row->branch, $row->assignee, $row->status, $row->created_at, $row->response_due_at, $row->first_response_at,
                    $row->resolution_due_at, $row->resolved_at, $row->closed_at]), escape: '');
            }
            fclose($file);
        }, 'crm-support.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    private function listRows(\Illuminate\Database\Query\Builder $query): \Illuminate\Database\Query\Builder
    {
        return $query->select('crm_support_tickets.*', 'category.name as category', 'branch.name as branch', 'assignee.name as assignee');
    }

    private function ticket(BusinessDataContext $context, int $id, bool $lock = false): stdClass
    {
        return $this->access->tickets($context)->when($lock, fn ($query) => $query->lockForUpdate())->find($id) ?? abort(404);
    }

    private function assignees(int $tenant, int $branch): \Illuminate\Support\Collection
    {
        return $this->crm->assignees($tenant, $branch)->join('users', 'users.id', '=', 'member.user_id')->orderBy('users.name')->pluck('users.name', 'users.id');
    }

    private function invoices(BusinessDataContext $context): ?\Illuminate\Database\Eloquent\Builder
    {
        return $this->billing->entitled($context) && $this->billing->allows($context, 'invoices')
            ? $this->billing->visibleSales($context, SalesInvoice::class, 'id') : null;
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'search' => 'nullable|string|max:100',
            'branch_id' => 'nullable|integer|min:1', 'category_id' => 'nullable|integer|min:1', 'customer_id' => 'nullable|integer|min:1',
            'assigned_user_id' => 'nullable|integer|min:1', 'priority' => ['nullable', Rule::in(CrmSales::PRIORITIES)],
            'status' => ['nullable', Rule::in(array_keys(SupportTickets::STATES))],
            'view' => 'nullable|in:mine,unassigned,open,response,resolution,resolved,overdue,escalations,reopened',
        ]);
    }
}
