<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Accounting\AccountingAccess;
use App\Services\Accounting\AccountingPeriods;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\FinancialReports;
use App\Services\Accounting\Journals;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Support\CsvCell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialReportController extends Controller
{
    public const PAGES = [
        'dashboard' => 'Accounting dashboard', 'trial' => 'Trial Balance', 'profit' => 'Profit and Loss', 'balance' => 'Balance Sheet',
        'ledger' => 'General Ledger', 'cash' => 'Cash Book', 'bank' => 'Bank Book', 'clearing' => 'Settlement Clearing',
        'customers' => 'Customer Ledgers', 'suppliers' => 'Supplier Ledgers', 'gst' => 'GST Summary', 'reconciliation' => 'Reconciliation',
    ];

    public function __construct(private readonly AccountingAccess $access, private readonly AccountingPeriods $periods,
        private readonly ChartOfAccounts $chart, private readonly FinancialReports $reports) {}

    public function show(Request $request, Tenant $tenant, string $report = 'dashboard'): View
    {
        $context = $this->access->context($request, 'read');
        $settings = $this->periods->settings($tenant->id);
        $filters = $this->filters($request, $context, $report);
        $eligible = $report !== 'balance' || (! $context->branch && ! isset($filters['branch']) && ! isset($filters['account']));
        $printing = $request->boolean('print') && in_array($report, ['customers', 'suppliers'], true);
        $data = $settings?->initialized_at && $eligible ? $this->data($context, $report, $filters, paginated: ! $printing) : [];
        $pending = $settings?->initialized_at && ($data['reconciliation']['pending'] ?? $data['pending'] ??
            $this->access->records($context, 'accounting_sources')->whereIn('status', ['pending', 'failed'])->exists());
        $accounts = $this->chart->records($tenant->id)->where('postable', true)
            ->when($context->branch, fn ($rows) => $rows->where(fn ($scope) => $scope->whereNull('branch_id')->orWhere('branch_id', $context->branch->id)))
            ->orderBy('code')->get(['id', 'code', 'name']);
        $years = DB::table('accounting_years')->where('tenant_id', $tenant->id)->latest('starts_on')->get();
        $branches = $context->branch ? collect([$context->branch->id => $context->branch->name]) : $tenant->branches()->pluck('name', 'id');
        $canManage = $this->access->allows($context, 'settings');
        $view = $printing ? 'admin.business.accounting.statement' : 'admin.business.accounting.report';

        return view($view, compact('tenant', 'context', 'report', 'settings', 'filters', 'eligible', 'data', 'accounts', 'years', 'branches', 'canManage', 'pending'));
    }

    public function export(Request $request, Tenant $tenant, string $report): StreamedResponse
    {
        $context = $this->access->context($request, 'read');
        $this->periods->initialized($tenant->id);
        $filters = $this->filters($request, $context, $report);
        abort_if($report === 'balance' && ($context->branch || isset($filters['branch']) || isset($filters['account'])), 403);
        $data = $this->data($context, $report, $filters, paginated: false);

        return response()->streamDownload(function () use ($report, $data): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            $line = fn (array $fields) => fputcsv($stream, array_map(CsvCell::protect(...), $fields), ',', '"', '');
            $money = fn ($amount) => BillingAmounts::format((int) $amount);
            $line([self::PAGES[$report]]);
            if (isset($data['metrics'])) {
                $line(['Measure', 'Amount (INR)']);
                foreach ($data['metrics'] as $key => $amount) {
                    $line([ucfirst(str_replace('_', ' ', $key)), $money($amount)]);
                }
            }
            if ($partyBalances = $data['party_balances'] ?? null) {
                $line(['Party balance account', 'Opening (debit less credit)', 'Closing (debit less credit)']);
                foreach ($partyBalances as $balance) {
                    $line([$balance->name, $money($balance->opening), $money($balance->closing)]);
                }
            }
            if (isset($data['trial'])) {
                $line(['Code', 'Account', 'Opening debit', 'Opening credit', 'Period debit', 'Period credit', 'Closing debit', 'Closing credit']);
                foreach ($data['trial'] as $row) {
                    $line([$row->code, $row->name, ...array_map($money, [max(0, $row->opening), max(0, -$row->opening),
                        $row->debit, $row->credit, max(0, $row->closing), max(0, -$row->closing)])]);
                }
            }
            if (isset($data['rows'])) {
                $line(['Date', 'Journal', 'Code', 'Account', 'Source', 'Narration', 'Customer ID', 'Supplier ID', 'Debit', 'Credit', 'Running debit less credit', 'Reconciliation reference']);
                foreach ($data['rows'] as $row) {
                    $line([$row->journal_date, $row->number, $row->code, $row->name, trim(($row->source_type ?? '').' '.($row->source_id ?? '')),
                        $row->narration, $row->customer_id, $row->supplier_id, $money(max(0, $row->amount_minor)), $money(max(0, -$row->amount_minor)),
                        $money($row->running), $row->cleared_reference]);
                }
            }
            if (isset($data['outstanding'])) {
                $line(['Invoice', 'Party', 'Due or invoice date', 'Age', 'Outstanding (INR)']);
                foreach ($data['outstanding'] as $row) {
                    $line([$row->number, $row->party_name, $row->due_on, $row->aging, $money($row->balance_minor)]);
                }
            }
            if (isset($data['comparisons'])) {
                $line(['Control', 'Operational amount', 'Ledger amount', 'Difference']);
                foreach ($data['comparisons'] as $label => [$operations, $ledger]) {
                    $line([$label, $money($operations), $money($ledger), $money($operations - $ledger)]);
                }
                $line(['Unposted sources', $data['pending']]);
                $line(['Invalid posted entries', $data['unbalanced']]);
            }
            fclose($stream);
        }, 'accounting-'.$report.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function reconcile(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'post', function (BusinessDataContext $context) use ($request, $record): void {
            $data = $request->validate(['cleared_on' => 'required|date_format:Y-m-d|before_or_equal:'.today(Gst::TIMEZONE)->toDateString(),
                'reference' => 'required|string|max:160']);
            $entry = $this->reports->entries($context)->where('lines.id', $record)->whereIn('accounts.subtype', Journals::LIQUID)
                ->first(['accounting_journals.branch_id', 'accounting_journals.journal_date']) ?? abort(404);
            abort_unless($entry->branch_id === $context->branch?->id, 403, 'Select the entry’s branch or business scope to reconcile this line.');
            if ($data['cleared_on'] < $entry->journal_date) {
                throw ValidationException::withMessages(['cleared_on' => 'The clearance date cannot precede the posting date.']);
            }
            $existing = DB::table('accounting_reconciliations')->where('line_id', $record)->first();
            if ($existing) {
                abort_unless($existing->reference === $data['reference'] && $existing->cleared_on === $data['cleared_on'], 409);

                return;
            }
            DB::table('accounting_reconciliations')->insert([
                ...$data, 'tenant_id' => $context->tenant()->id, 'line_id' => $record,
                'created_by' => $context->membership->user_id, 'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Statement reference and clearance date recorded.');
    }

    public function historical(Request $request, Tenant $tenant, string $table): View
    {
        $context = $this->access->context($request, 'read');
        $records = $this->reports->historical($context, $table)->paginate(35);

        return view('admin.business.accounting.historical', compact('tenant', 'records', 'table'));
    }

    private function data(BusinessDataContext $context, string $report, array $filters, bool $paginated = true): array
    {
        if (in_array($report, ['ledger', 'cash', 'bank', 'clearing', 'customers', 'suppliers'], true)) {
            $party = match ($report) {
                'customers' => 'customer',
                'suppliers' => 'supplier',
                default => null,
            };
            $ledgerFilters = $party ? [...$filters, 'party_kind' => $party] : $filters;
            $rows = $this->reports->ledger($context, $ledgerFilters,
                in_array($report, ['cash', 'bank', 'clearing'], true) ? $report : null);
            $data = ['rows' => $paginated ? $rows->paginate(35)->withQueryString() : $rows->cursor()];
            if ($party) {
                $outstanding = $this->reports->outstanding($context, $party, $filters);
                $data['outstanding'] = $paginated ? $outstanding->paginate(35, ['*'], 'aging_page')->withQueryString() : $outstanding->cursor();
                if (isset($filters['party'])) {
                    $data['party_balances'] = $this->reports->trial($context, $ledgerFilters);
                }
            }

            return $data;
        }
        if ($report === 'reconciliation') {
            $data = [...$this->reports->control($context), 'historical' => $this->reports->history($context)];
            if ($paginated) {
                $data['sources'] = $this->access->records($context, 'accounting_sources')->whereIn('status', ['pending', 'failed', 'historical'])
                    ->orderBy('id')->paginate(25)->withQueryString();
                $data['variances'] = $this->access->records($context, 'pos_shifts')->whereNotNull('closed_at')->where('difference_minor', '!=', 0)
                    ->whereExists(DB::table('accounting_sources')->selectRaw('1')->whereColumn('source_id', 'pos_shifts.id')
                        ->whereColumn('tenant_id', 'pos_shifts.tenant_id')->where('source_type', 'pos_shift_close'))
                    ->whereNotExists(DB::table('accounting_sources')->selectRaw('1')->whereColumn('source_id', 'pos_shifts.id')
                        ->whereColumn('tenant_id', 'pos_shifts.tenant_id')->where('source_type', 'pos_variance'))
                    ->orderByDesc('id')->limit(25)->get();
            }

            return $data;
        }
        $trial = $this->reports->trial($context, $filters);
        if ($report === 'gst') {
            return ['trial' => $trial->filter(fn ($row) => str_starts_with($row->system_key ?? '', 'input_') || str_starts_with($row->system_key ?? '', 'output_'))];
        }
        if ($report === 'trial') {
            return ['trial' => $trial];
        }
        $summary = $this->reports->statements($trial);
        $keys = match ($report) {
            'profit' => ['product_sales', 'service_revenue', 'sales_returns', 'revenue', 'cogs', 'gross_profit', 'expenses', 'other_income', 'net_profit'],
            'balance' => ['current_assets', 'fixed_assets', 'current_liabilities', 'long_term_liabilities', 'equity', 'retained',
                'prior_earnings', 'net_profit', 'balance_difference'],
            default => ['revenue', 'expenses', 'gross_profit', 'net_profit', 'cash', 'bank', 'receivable', 'payable'],
        };
        $data = ['metrics' => Arr::only($summary, $keys)];
        if ($report === 'balance') {
            $data['metrics']['total_assets'] = $summary['current_assets'] + $summary['fixed_assets'];
            $data['metrics']['liabilities_and_equity'] = $summary['current_liabilities'] + $summary['long_term_liabilities'] + $summary['equity']
                + $summary['prior_earnings'] + $summary['net_profit'];
        }
        if ($report === 'dashboard') {
            $data['pending_approvals'] = $this->access->records($context, 'accounting_documents')->where('status', 'draft')->count();
            $data['reconciliation'] = $this->reports->control($context);
        }

        return $data;
    }

    private function filters(Request $request, BusinessDataContext $context, string $report): array
    {
        $data = $request->validate(['year_id' => 'nullable|integer|min:1', 'branch' => 'nullable|integer|min:1', 'account' => 'nullable|integer|min:1',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'party' => 'nullable|integer|min:1',
            'unmatched' => 'nullable|boolean']);
        $year = isset($data['year_id']) ? (DB::table('accounting_years')->where('tenant_id', $context->tenant()->id)->find($data['year_id']) ?? abort(404)) : null;
        $today = today(Gst::TIMEZONE)->toDateString();
        $starts = $this->periods->settings($context->tenant()->id)?->starts_on;
        $data['from'] ??= $year->starts_on ?? (in_array($report, ['customers', 'suppliers'], true) ? '1900-01-01' : ($starts ?? $today));
        $data['to'] ??= $year ? min($today, $year->ends_on) : $today;
        if ($data['from'] > $data['to'] || $data['to'] > $today || ($year && ($data['from'] < $year->starts_on || $data['to'] > $year->ends_on))) {
            throw ValidationException::withMessages(['from' => 'Use dates in the selected financial year through today.']);
        }
        if (in_array($report, ['profit', 'dashboard', 'reconciliation'], true)) {
            unset($data['account']);
        }

        return $data;
    }
}
