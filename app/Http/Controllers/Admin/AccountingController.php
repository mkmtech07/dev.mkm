<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Billing\SalesPayment;
use App\Models\Tenant;
use App\Services\Accounting\AccountingAccess;
use App\Services\Accounting\AccountingPeriods;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\FinancialReports;
use App\Services\Accounting\Journals;
use App\Services\Accounting\OperationalAccounting;
use App\Services\Accounting\SourcePosting;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\ModuleEntitlements;
use App\Services\Payroll\PayrollLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountingController extends Controller
{
    public function __construct(private readonly AccountingAccess $access, private readonly ChartOfAccounts $chart,
        private readonly AccountingPeriods $periods, private readonly Journals $journals) {}

    public function settings(Request $request, Tenant $tenant, FinancialReports $reports): View
    {
        $context = $this->access->context($request, 'settings');
        $scope = new BusinessDataContext($context->membership, null);
        $settings = $this->periods->settings($tenant->id);
        $years = DB::table('accounting_years')->where('tenant_id', $tenant->id)->latest('starts_on')->get();
        $yearId = $request->validate(['year_id' => 'nullable|integer|min:1'])['year_id'] ?? null;
        $selectedYear = $yearId ? ($years->firstWhere('id', $yearId) ?? abort(404)) : $years->first();
        $periodList = $selectedYear ? DB::table('accounting_periods')->where('tenant_id', $tenant->id)
            ->where('year_id', $selectedYear->id)->orderBy('starts_on')->get() : collect();
        $events = DB::table('accounting_period_events')->where('accounting_period_events.tenant_id', $tenant->id)
            ->join('users', 'users.id', '=', 'accounting_period_events.actor_id')
            ->join('accounting_periods', 'accounting_periods.id', '=', 'accounting_period_events.period_id')
            ->select('accounting_period_events.*', 'users.name as actor', 'accounting_periods.starts_on')
            ->orderByDesc('accounting_period_events.id')->limit(12)->get();
        $accounts = $this->accountOptions($context, 'opening');
        $opening = $reports->control($scope);
        $history = $reports->history($scope);
        $defaultMonth = (int) ($settings->year_start_month ?? 4);

        return view('admin.business.accounting.settings', compact('tenant', 'context', 'settings', 'years', 'selectedYear', 'periodList', 'events',
            'accounts', 'opening', 'history', 'defaultMonth'));
    }

    public function setup(Request $request, Tenant $tenant, PayrollLedger $payroll): RedirectResponse
    {
        $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($payroll): void {
            $this->chart->seed($context);
            $payroll->prepareAccounts($context);
        });

        return to_route('admin.business.accounting.settings', $tenant)->with('success', 'Default chart and payment mappings are available.');
    }

    public function initialize(Request $request, Tenant $tenant, PayrollLedger $payroll): RedirectResponse
    {
        $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($request, $payroll): void {
            $today = today(Gst::TIMEZONE)->toDateString();
            $data = $request->validate([
                'starts_on' => ['required', Rule::in([$today])], 'year_start_month' => 'required|integer|min:1|max:12',
                'evidence' => 'required|string|max:2000', 'confirmed' => 'required|accepted',
                ...$this->lineRules(false),
            ]);
            $this->chart->seed($context);
            $payroll->prepareAccounts($context);
            if (! $this->periods->initialize($context, $today, $data['year_start_month'], $data['evidence'])) {
                return;
            }
            $lines = $this->journals->input($data['lines'] ?? []);
            if ($lines) {
                $entry = $this->journals->draft($context, [
                    'request_key' => (string) Str::uuid(), 'kind' => 'opening', 'journal_date' => $today,
                    'narration' => 'Confirmed opening balances', 'reference' => 'Accounting initialization',
                ], $lines);
                $this->journals->post($context, $entry);
            }
            $payroll->capture($context, defer: true);
        });

        return to_route('admin.business.accounting.settings', $tenant)->with('success', 'Accounting commencement confirmed.');
    }

    public function preview(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'settings');
        $settings = $this->periods->settings($tenant->id);
        abort_unless($settings && ! $settings->initialized_at, 409);
        $today = today(Gst::TIMEZONE)->toDateString();
        $data = $request->validate(['scope_id' => 'required|integer|min:0', 'starts_on' => ['required', Rule::in([$today])],
            'year_start_month' => 'required|integer|min:1|max:12', 'evidence' => 'required|string|max:2000', ...$this->lineRules(false)]);
        abort_unless((int) $data['scope_id'] === ($context->branch?->id ?? 0), 403);
        $lines = $this->journals->input($data['lines'] ?? []);
        $this->journals->previewOpening($context, $lines);
        $accounts = $this->accountOptions($context, 'opening')->keyBy('id');

        return view('admin.business.accounting.opening-preview', compact('tenant', 'context', 'data', 'lines', 'accounts'));
    }

    public function limits(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($request): void {
            $value = $request->validate(['manager_limit' => 'required'])['manager_limit'];
            $this->periods->initialized($context->tenant()->id);
            DB::table('accounting_settings')->where('tenant_id', $context->tenant()->id)->update([
                'manager_approval_minor' => BillingAmounts::input($value, 2, 'manager_limit'), 'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Approval limit updated.');
    }

    public function year(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, 'settings', fn (BusinessDataContext $context) =>
            $this->periods->createYear($context, $request->validate(['year' => 'required|integer|min:2000|max:2100'])['year']));

        return back()->with('success', 'Financial year and monthly periods are available.');
    }

    public function period(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($request, $record): void {
            $data = $request->validate(['status' => 'required|in:open,closed,locked', 'reason' => 'required|string|max:500']);
            $this->periods->change($context, $record, $data['status'], $data['reason']);
        });

        return back()->with('success', 'Accounting period updated.');
    }

    public function closeYear(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($request, $record): void {
            $data = $request->validate(['status' => 'required|in:open,closed,locked', 'reason' => 'required|string|max:500']);
            $this->periods->changeYear($context, $record, $data['status'], $data['reason']);
        });

        return to_route('admin.business.accounting.settings', [$tenant, 'year_id' => $record])->with('success', 'Financial year periods updated.');
    }

    public function accounts(Request $request, Tenant $tenant, ?int $record = null): View
    {
        $context = $this->access->context($request, 'read');
        $canManage = $this->access->allows($context, 'settings');
        $source = $this->chart->records($tenant->id)->when(! $canManage && $context->branch,
            fn ($rows) => $rows->where(fn ($scope) => $scope->whereNull('branch_id')->orWhere('branch_id', $context->branch->id)));
        $selected = $record ? ((clone $source)->find($record) ?? abort(404)) : null;
        $accounts = (clone $source)->orderBy('code')->get()->keyBy('id');
        $mappings = $canManage ? DB::table('accounting_mappings')->where('tenant_id', $tenant->id)->orderBy('scope_id')->orderBy('method')->get() : collect();
        $branches = $canManage ? $tenant->branches()->active()->orderBy('name')->pluck('name', 'id') : collect();
        $types = ChartOfAccounts::TYPES;

        return view('admin.business.accounting.accounts', compact('tenant', 'context', 'selected', 'accounts', 'canManage', 'branches', 'types', 'mappings'));
    }

    public function saveAccount(Request $request, Tenant $tenant, ?int $record = null): RedirectResponse
    {
        $id = $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($request, $record): int {
            $this->chart->seed($context);

            return $this->chart->save($context, $request->validate([
            'code' => 'required|string|max:24|regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/', 'name' => 'required|string|max:120',
            'classification' => ['required', Rule::in(array_keys(ChartOfAccounts::TYPES))],
            'subtype' => 'required|string|max:24', 'parent_id' => 'nullable|integer|min:1', 'branch_id' => 'nullable|integer|min:1',
            'active' => 'required|boolean', 'postable' => 'required|boolean', 'description' => 'nullable|string|max:500',
            ]), $record);
        });

        return to_route('admin.business.accounting.accounts', [$tenant, $id])->with('success', 'Account saved.');
    }

    public function mapping(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($request): void {
            $data = $request->validate(['method' => ['required', Rule::in(array_keys(SalesPayment::METHODS))],
                'account_id' => 'required|integer|min:1', 'branch_id' => 'nullable|integer|min:1']);
            $this->chart->saveMapping($context, $data['method'], $data['account_id'], $data['branch_id'] ?? null);
        });

        return back()->with('success', 'Payment method mapping saved.');
    }

    public function index(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'read');
        $filters = $request->validate(['kind' => ['nullable', Rule::in([...Journals::MANUAL, 'source', 'reversal'])], 'status' => 'nullable|in:draft,posted']);
        $entries = $this->access->records($context, 'accounting_journals')->when(isset($filters['kind']), fn ($rows) => $rows->where('kind', $filters['kind']))
            ->when(isset($filters['status']), fn ($rows) => $rows->where('status', $filters['status']))
            ->latest('journal_date')->latest('id')->paginate(35)->withQueryString();
        $ready = $this->periods->settings($tenant->id)?->initialized_at;

        return view('admin.business.accounting.journals', compact('tenant', 'context', 'entries', 'filters', 'ready'));
    }

    public function form(Request $request, Tenant $tenant, ?int $record = null): View
    {
        $context = $this->access->context($request, 'post');
        $this->periods->initialized($tenant->id);
        $entry = $record ? ($this->access->exactScope($context, 'accounting_journals')->find($record) ?? abort(404)) : null;
        abort_if($entry && $entry->status !== 'draft', 403);
        $kind = $entry->kind ?? ($request->validate(['kind' => ['nullable', Rule::in(Journals::MANUAL)]])['kind'] ?? 'journal');
        abort_if($kind === 'opening' && ! $this->access->allows($context, 'settings'), 403);
        $accounts = $this->accountOptions($context, $kind);
        $lines = $entry ? DB::table('accounting_lines')->where('journal_id', $entry->id)->get()->map(fn ($line) => [
            'account_id' => $line->account_id, 'debit' => $line->amount_minor > 0 ? BillingAmounts::format($line->amount_minor) : null,
            'credit' => $line->amount_minor < 0 ? BillingAmounts::format(-$line->amount_minor) : null,
            'customer_id' => $line->customer_id, 'supplier_id' => $line->supplier_id,
        ])->all() : [];
        $key = $entry->request_key ?? (string) Str::uuid();
        $defaultDate = $kind === 'opening' ? $this->periods->initialized($tenant->id)->starts_on : today(Gst::TIMEZONE)->toDateString();

        return view('admin.business.accounting.journal-form', compact('tenant', 'context', 'entry', 'kind', 'accounts', 'lines', 'key', 'defaultDate'));
    }

    public function saveJournal(Request $request, Tenant $tenant, ?int $record = null): RedirectResponse
    {
        $entry = $this->access->write($request, 'post', function (BusinessDataContext $context) use ($request, $record) {
            $this->periods->initialized($context->tenant()->id);
            $data = $request->validate([
                'kind' => ['required', Rule::in(Journals::MANUAL)], 'journal_date' => 'required|date_format:Y-m-d',
                'narration' => 'required|string|max:500', 'reference' => 'nullable|string|max:160',
                'request_key' => 'required|uuid', 'submit_action' => 'nullable|in:save,post',
                'attachment' => SupportingDocuments::RULE, ...$this->lineRules(true),
            ]);
            abort_if($data['kind'] === 'opening' && ! $this->access->allows($context, 'settings'), 403);
            $existing = $record ? ($this->access->exactScope($context, 'accounting_journals')->lockForUpdate()->find($record) ?? abort(404)) : null;
            $entry = $this->journals->draft($context, $data, $this->journals->input($data['lines']), $existing);
            if ($entry->status === 'draft' && isset($data['attachment'])) {
                if (($data['submit_action'] ?? null) === 'post') {
                    $this->periods->openPeriod($entry->tenant_id, $entry->journal_date);
                }
                $path = SupportingDocuments::store($data['attachment'], "accounting-support/{$entry->tenant_id}/journals/{$entry->id}");
                DB::table('accounting_journals')->where('tenant_id', $entry->tenant_id)->where('id', $entry->id)
                    ->update(['attachment_path' => $path, 'updated_at' => now()]);
            }
            if (($data['submit_action'] ?? null) === 'post') {
                $this->journals->post($context, $entry);
            }

            return $entry;
        });

        return to_route('admin.business.accounting.journal', [$tenant, $entry->id])->with('success', 'Voucher saved.');
    }

    public function journal(Request $request, Tenant $tenant, int $record, ModuleEntitlements $entitlements): View
    {
        $context = $this->access->context($request, 'read');
        $entry = $this->access->records($context, 'accounting_journals')->find($record) ?? abort(404);
        $lines = DB::table('accounting_lines')->where('journal_id', $record)->join('accounting_accounts as account', 'account.id', '=', 'accounting_lines.account_id')
            ->select('accounting_lines.*', 'account.code', 'account.name')->orderBy('accounting_lines.id')->get();
        $reversal = DB::table('accounting_journals')->where('tenant_id', $tenant->id)->where('reverses_id', $record)->first();
        $canManage = $entry->branch_id === $context->branch?->id && ($entry->kind !== 'opening' || $this->access->allows($context, 'settings'));
        $canReverse = $canManage && in_array($entry->kind, Journals::MANUAL, true) && $this->access->allows($context, 'settings');
        $modules = $entitlements->forContext($context);
        $source = match ($entry->source_type) {
            'sales_invoice' => ['billing', 'billing.invoices.show', []],
            'purchase_invoice' => ['purchases', 'purchases.documents.show', ['invoices']],
            'supplier_payment' => ['purchases', 'purchases.documents.show', ['payments']],
            'purchase_return' => ['purchases', 'purchases.documents.show', ['returns']],
            'expense', 'income' => ['expenses', 'expenses.show', [$entry->source_type]],
            default => null,
        };
        $sourceUrl = $source && ($modules[$source[0]]['enabled'] ?? false)
            ? route('admin.business.'.$source[1], [$tenant, ...$source[2], $entry->source_id]) : null;

        return view('admin.business.accounting.journal', compact('tenant', 'context', 'entry', 'lines', 'reversal', 'canManage', 'canReverse', 'sourceUrl'));
    }

    public function journalAction(Request $request, Tenant $tenant, int $record, string $action): RedirectResponse
    {
        $id = $this->access->write($request, $action === 'reverse' ? 'settings' : 'post', function (BusinessDataContext $context) use ($request, $record, $action) {
            $entry = $this->access->exactScope($context, 'accounting_journals')->lockForUpdate()->find($record) ?? abort(404);
            abort_unless(in_array($entry->kind, Journals::MANUAL, true), 403);
            abort_if($entry->kind === 'opening' && ! $this->access->allows($context, 'settings'), 403);
            if ($action === 'post') {
                return $this->journals->post($context, $entry);
            }
            $data = $request->validate(['journal_date' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:500']);

            return $this->journals->reverse($context, $entry, $data['journal_date'], $data['reason']);
        });

        return to_route('admin.business.accounting.journal', [$tenant, $id])->with('success', 'Journal posted.');
    }

    public function download(Request $request, Tenant $tenant, int $record): StreamedResponse
    {
        $context = $this->access->context($request, 'read');
        $entry = $this->access->records($context, 'accounting_journals')->find($record) ?? abort(404);

        return SupportingDocuments::download($entry->attachment_path, "accounting-support/{$tenant->id}/journals/{$record}", 'voucher-'.$record);
    }

    public function catchUp(Request $request, Tenant $tenant, SourcePosting $sources, PayrollLedger $payroll): RedirectResponse
    {
        $count = $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($sources, $payroll): int {
            $payroll->capture($context, defer: true);

            return $sources->catchUp($context);
        });

        return back()->with('success', "Posted $count queued sources. Review remaining items and any blocking error.");
    }

    public function acknowledge(Request $request, Tenant $tenant, int $record, SourcePosting $sources): RedirectResponse
    {
        $this->access->write($request, 'settings', fn (BusinessDataContext $context) => $sources->acknowledgeHistorical(
            $context, $record, $request->validate(['reason' => 'required|string|max:400'])['reason'],
        ));

        return back()->with('success', 'Historical source review recorded.');
    }

    public function variance(Request $request, Tenant $tenant, int $record, OperationalAccounting $accounting): RedirectResponse
    {
        $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($request, $record, $accounting): void {
            $context->requireBranch();
            $this->periods->initialized($context->tenant()->id);
            $shift = $this->access->exactScope($context, 'pos_shifts')->whereNotNull('closed_at')->where('difference_minor', '!=', 0)->find($record) ?? abort(404);
            abort_unless($this->access->exactScope($context, 'accounting_sources')->where('source_type', 'pos_shift_close')->where('source_id', $record)->exists(), 404);
            $data = $request->validate(['journal_date' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:400']);
            $closed = \Illuminate\Support\Carbon::parse($shift->closed_at)->setTimezone(Gst::TIMEZONE)->toDateString();
            if ($data['journal_date'] < $closed) {
                throw \Illuminate\Validation\ValidationException::withMessages(['journal_date' => 'Use the shift closing date or a later open date.']);
            }
            $accounting->variance($context, $shift, $data['journal_date'], $data['reason']);
        });

        return back()->with('success', 'Cash drawer adjustment recorded for accounting.');
    }

    private function accountOptions(BusinessDataContext $context, string $kind): \Illuminate\Support\Collection
    {
        return $this->chart->records($context->tenant()->id)->where('active', true)->where('postable', true)
            ->where(fn ($rows) => $rows->whereNull('branch_id')->when($context->branch, fn ($scope) => $scope->orWhere('branch_id', $context->branch->id)))
            ->when($kind !== 'opening', fn ($rows) => $rows->where('controlled', false))
            ->when($kind === 'opening', fn ($rows) => $rows->whereIn('classification', ['asset', 'liability', 'equity']))
            ->orderBy('code')->get();
    }

    private function lineRules(bool $required): array
    {
        return ['lines' => ($required ? 'required|' : 'nullable|').'array|list|max:100',
            'lines.*' => 'array:account_id,debit,credit,customer_id,supplier_id', 'lines.*.account_id' => 'nullable|integer|min:1',
            'lines.*.debit' => 'nullable', 'lines.*.credit' => 'nullable', 'lines.*.customer_id' => 'nullable|integer|min:1',
            'lines.*.supplier_id' => 'nullable|integer|min:1'];
    }
}
