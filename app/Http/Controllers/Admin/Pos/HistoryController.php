<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Controller;
use App\Models\Billing\SalesInvoice;
use App\Models\Billing\SalesPayment;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\BillingAccess;
use App\Services\Billing\BillingProfiles;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Pos\PosAccess;
use App\Services\Pos\PosReports;
use App\Services\Pos\PosReturns;
use App\Services\Pos\Registers;
use App\Support\CsvCell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HistoryController extends Controller
{
    public function __construct(private readonly PosAccess $access, private readonly PosReports $reports,
        private readonly PosReturns $returns, private readonly Registers $registers) {}

    public function transactions(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'read');
        $filters = $this->filters($request);
        $options = $this->reports->options($context);
        $transactions = $this->reports->salesPeriod($this->reports->transactions($context, $filters), $filters)
            ->orderByDesc('pos_transactions.id')->paginate(25)->withQueryString();

        return view('admin.business.pos.transactions', compact('tenant', 'context', 'transactions', 'filters', 'options'));
    }

    public function transaction(Request $request, Tenant $tenant, int $record, BillingAccess $billing): View
    {
        $context = $this->access->context($request, 'read');
        $transaction = $this->transactionRecord($context, $record);
        $invoice = $context->businessRecords(SalesInvoice::class)->with('lines', 'payments', 'credits')->findOrFail($transaction->invoice_id);
        $canManage = $context->branch && $this->access->allows($context, 'manage');
        $counters = $canManage ? $this->registers->availableCounters($context)->orderBy('pos_counters.name')->get() : collect();
        $activeShift = $canManage ? $this->access->records($context, 'pos_shifts')->where('open_cashier_id', $context->membership->user_id)->first() : null;
        $limits = $canManage ? $this->returns->quantities($invoice) : [];
        $returns = $this->access->records($context, 'pos_returns')->where('invoice_id', $invoice->id)->orderByDesc('id')->paginate(15, ['*'], 'return_page');
        $refunds = $this->access->records($context, 'pos_refunds')->where('invoice_id', $invoice->id)->orderByDesc('id')->paginate(15, ['*'], 'refund_page');
        $refundedByPayment = DB::table('pos_refunds')->where('invoice_id', $invoice->id)->groupBy('original_payment_id')
            ->selectRaw('original_payment_id, SUM(amount_minor) as refunded')->pluck('refunded', 'original_payment_id');
        $refundedByCredit = DB::table('pos_refunds')->where('invoice_id', $invoice->id)->groupBy('credit_note_id')
            ->selectRaw('credit_note_id, SUM(amount_minor) as refunded')->pluck('refunded', 'credit_note_id');
        $canViewCustomer = Gate::allows('viewFullDetails', [TenantCustomer::class, $context]);
        $canPrintInvoice = $billing->posDocumentAllowed($context, $invoice);

        return view('admin.business.pos.transaction', compact('tenant', 'context', 'transaction', 'invoice', 'canManage', 'counters',
            'activeShift', 'limits', 'returns', 'refunds', 'refundedByPayment', 'refundedByCredit', 'canViewCustomer', 'canPrintInvoice'));
    }

    public function receipt(Request $request, Tenant $tenant, int $record, BillingProfiles $profiles, BillingAccess $billing): Response
    {
        $context = $this->access->context($request, 'read');
        $transaction = $this->transactionRecord($context, $record);
        $invoice = $context->businessRecords(SalesInvoice::class)->with(['lines', 'payments' => fn ($rows) => $rows->where('amount_minor', '>', 0)])
            ->findOrFail($transaction->invoice_id);
        $settings = json_decode($transaction->receipt_settings, true, flags: JSON_THROW_ON_ERROR);
        $size = (int) ($request->validate(['paper' => 'nullable|in:58,80'])['paper'] ?? $settings['paper_mm']);
        $logo = $profiles->logo($tenant->id, $invoice->supplier['logo_path'] ?? null);
        $fullDetails = Gate::allows('viewFullDetails', [TenantCustomer::class, $context]);
        $canPrintInvoice = $billing->posDocumentAllowed($context, $invoice);

        return response()->view('admin.business.pos.receipt', compact('tenant', 'transaction', 'invoice', 'settings', 'size', 'logo', 'fullDetails', 'canPrintInvoice'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function recordReturn(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'manage', fn (BusinessDataContext $context) => $this->returns->record(
            $context, $this->transactionRecord($context, $record), $request->validate([
                'counter_id' => 'required|integer|min:1', 'request_key' => 'required|uuid', 'reason' => 'required|string|max:500',
                'disposition' => 'required|in:financial,received,restock', 'credit' => 'sometimes|accepted', 'tax_confirmed' => 'sometimes|accepted',
                'quantities' => 'required|array|max:100', 'quantities.*' => 'nullable',
            ]),
        ));

        return to_route('admin.business.pos.transactions.show', [$tenant, $record])->with('success', 'Return or credit recorded.');
    }

    public function refund(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'manage', fn (BusinessDataContext $context) => $this->returns->refund(
            $context, $this->transactionRecord($context, $record), $request->validate([
                'counter_id' => 'required|integer|min:1', 'shift_id' => 'nullable|integer|min:1', 'request_key' => 'required|uuid',
                'reason' => 'required|string|max:500', 'credit_note_id' => 'required|integer|min:1', 'payment_id' => 'required|integer|min:1',
                'amount' => 'required', 'confirmed' => 'required|accepted',
            ]),
        ));

        return to_route('admin.business.pos.transactions.show', [$tenant, $record])->with('success', 'Manual refund recorded.');
    }

    public function report(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'reports');
        $filters = $this->filters($request, today(Gst::TIMEZONE)->toDateString());
        $options = $this->reports->options($context);
        $report = $this->reportData($context, $filters);

        return view('admin.business.pos.reports', compact('tenant', 'context', 'filters', 'options', 'report'));
    }

    public function export(Request $request, Tenant $tenant): StreamedResponse
    {
        $context = $this->access->context($request, 'reports');
        $filters = $this->filters($request, today(Gst::TIMEZONE)->toDateString());
        $report = $this->reportData($context, $filters);

        return response()->streamDownload(function () use ($report) {
            $stream = fopen('php://output', 'wb');
            $row = fn (array $cells) => fputcsv($stream, array_map(CsvCell::protect(...), $cells), ',', '"', '');
            $money = fn ($minor) => BillingAmounts::format((int) $minor);
            $totals = $report['totals'];
            $row(['Transactions', 'Gross sales (INR)', 'Average sale (INR)', 'Credits (INR)', 'Refunds (INR)', 'Net payments (INR)']);
            $row([$totals['count'], ...array_map($money, [$totals['gross'], $totals['average'], $totals['credits'], $totals['refunds'], $totals['net']])]);
            foreach ($report['groups'] as $group => $entries) {
                $row([$group, 'Transactions', 'Gross sales (INR)']);
                foreach ($entries as $entry) {
                    $row([$entry->label, (int) $entry->quantity, $money($entry->total)]);
                }
            }
            $row(['Payment method', 'Received (INR)', 'Net (INR)']);
            foreach ($totals['payments'] as $entry) {
                $row([SalesPayment::METHODS[$entry->method], $money($entry->received), $money($entry->net)]);
            }
            $row(['Refund method', 'Refund count', 'Refunded (INR)']);
            foreach ($totals['refund_methods'] as $entry) {
                $row([SalesPayment::METHODS[$entry->method], (int) $entry->refund_count, $money($entry->total)]);
            }
            $row(['Drawer entry', 'Entries', 'Amount (INR)']);
            foreach ($report['register']['movements'] as $entry) {
                $row([$entry->kind, (int) $entry->entry_count, $money($entry->total)]);
            }
            $closed = $report['register']['closed'];
            $row(['Shifts closed', 'Expected (INR)', 'Counted (INR)', 'Difference (INR)']);
            $row([(int) $closed->shift_count, $money($closed->expected), $money($closed->counted), $money($closed->difference)]);
            $row(['SKU', 'Product', 'Unit', 'Quantity sold', 'Stock deducted', 'Line sales (INR)']);
            foreach ($report['products'] as $entry) {
                $row([$entry->code, $entry->name, $entry->unit, BillingAmounts::format((int) $entry->quantity_milli, 3),
                    BillingAmounts::format((int) $entry->stock_milli, 3), $money($entry->total)]);
            }
            fclose($stream);
        }, 'pos-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function transactionRecord(BusinessDataContext $context, int $id): stdClass
    {
        return $this->reports->transactions($context)->where('pos_transactions.id', $id)->first() ?? abort(404);
    }

    private function filters(Request $request, ?string $defaultDate = null): array
    {
        $filters = $request->validate([
            'branch' => 'nullable|integer|min:1', 'counter_id' => 'nullable|integer|min:1', 'cashier_id' => 'nullable|integer|min:1',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'invoice' => 'nullable|string|max:50',
        ]);
        if ($defaultDate && ! isset($filters['from']) && ! isset($filters['to'])) {
            $filters['from'] = $filters['to'] = $defaultDate;
        }

        return $filters;
    }

    private function reportData(BusinessDataContext $context, array $filters): array
    {
        $scope = $this->reports->transactions($context, $filters);
        $sales = $this->reports->salesPeriod(clone $scope, $filters);

        return [
            'totals' => $this->reports->totals($scope, $filters), 'register' => $this->reports->registerSummary($context, $filters),
            'groups' => [
                'Branch' => $this->reports->breakdown($sales, 'branches.id', 'branches.name'),
                'Counter' => $this->reports->breakdown($sales, 'counters.id', 'counters.name'),
                'Cashier' => $this->reports->breakdown($sales, 'cashiers.id', 'cashiers.name'),
            ],
            'products' => $this->reports->products($sales),
        ];
    }

}
