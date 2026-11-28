<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\Billing\SalesCreditNote;
use App\Models\Billing\SalesInvoice;
use App\Models\Billing\SalesPayment;
use App\Models\Tenant;
use App\Services\Billing\BillingAccess;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesAdjustments;
use App\Services\BusinessDataContext;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SalesLedgerController extends Controller
{
    public function __construct(private readonly BillingAccess $access, private readonly SalesAdjustments $adjustments) {}

    public function payments(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'payments');
        $entries = $this->access->visibleSales($context, SalesPayment::class, 'invoice_id')
            ->with('invoice:id,number')->latest('payment_date')->latest('id')->paginate(20);

        return view('admin.business.billing.ledger', ['tenant' => $tenant, 'entries' => $entries, 'credit' => false]);
    }

    public function credits(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'credits');
        $entries = $context->branchRecords(SalesCreditNote::class, includeInactiveForBusinessWide: true)
            ->with('invoice:id,number')->latest('credit_date')->latest('id')->paginate(20);

        return view('admin.business.billing.ledger', ['tenant' => $tenant, 'entries' => $entries, 'credit' => true]);
    }

    public function payment(Request $request, Tenant $tenant, int $invoice): RedirectResponse
    {
        return $this->change($request, $tenant, $invoice, 'payments', function (BusinessDataContext $context, SalesInvoice $invoice) use ($request): void {
            $data = $request->validate([
                'request_key' => ['required', 'uuid'], 'amount' => ['required'], 'method' => ['required', Rule::in(array_keys(SalesPayment::METHODS))],
                'payment_date' => $this->dateRules(), 'reference' => ['nullable', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:1000'],
            ]);
            $this->adjustments->payment($context, $invoice, $data);
        }, 'Payment recorded.');
    }

    public function reverse(Request $request, Tenant $tenant, int $invoice, int $payment): RedirectResponse
    {
        return $this->change($request, $tenant, $invoice, 'reverse', function (BusinessDataContext $context, SalesInvoice $invoice) use ($request, $payment): void {
            $data = $request->validate(['request_key' => ['required', 'uuid'], 'payment_date' => $this->dateRules(), 'notes' => ['required', 'string', 'max:1000']]);
            $this->adjustments->reverse($context, $invoice, $payment, $data);
        }, 'Payment reversal recorded.');
    }

    public function credit(Request $request, Tenant $tenant, int $invoice): RedirectResponse
    {
        return $this->change($request, $tenant, $invoice, 'credits', function (BusinessDataContext $context, SalesInvoice $invoice) use ($request): void {
            $data = $request->validate([
                'request_key' => ['required', 'uuid'], 'credit_date' => $this->dateRules(), 'reason' => ['required', 'string', 'max:500'],
                'quantities' => ['required', 'array', 'max:100'], 'quantities.*' => ['nullable'], 'tax_confirmed' => ['sometimes', 'accepted'],
            ]);
            $this->adjustments->credit($context, $invoice, $data);
        }, 'Credit note issued.');
    }

    public function receipt(Request $request, Tenant $tenant, int $payment, string $format, BillingDocuments $documents): Response
    {
        $context = $this->access->context($request, 'payments');
        $entry = $this->access->visibleSales($context, SalesPayment::class, 'invoice_id')->with('invoice')->findOrFail($payment);
        abort_if(! $this->access->posDocumentAllowed($context, $entry->invoice)
            && DB::table('pos_transactions')->where('invoice_id', $entry->invoice_id)->exists(), 403, 'Ask an authorized manager to print this receipt.');

        return $documents->render($entry->invoice, $format, $entry);
    }

    public function creditDocument(Request $request, Tenant $tenant, int $credit, string $format, BillingDocuments $documents): Response
    {
        $context = $this->access->context($request, 'credits');
        $entry = $context->branchRecords(SalesCreditNote::class, includeInactiveForBusinessWide: true)->with('invoice')->findOrFail($credit);

        return $documents->render($entry->invoice, $format, $entry);
    }

    private function change(Request $request, Tenant $tenant, int $id, string $ability, Closure $change, string $message): RedirectResponse
    {
        $this->access->write($request, $ability, true, function (BusinessDataContext $context) use ($id, $change): void {
            $invoice = $context->branchRecords(SalesInvoice::class)->lockForUpdate()->findOrFail($id);
            abort_if(DB::table('pos_transactions')->where('invoice_id', $invoice->id)->exists(), 403, 'Use the original POS transaction for corrections.');
            abort_if(DB::table('online_orders')->where('tenant_id', $invoice->tenant_id)->where('invoice_id', $invoice->id)->exists(),
                403, 'Use the original online order for payments, credits and refunds.');
            $change($context, $invoice);
        });

        return to_route('admin.business.billing.invoices.show', [$tenant, $id])->with('success', $message);
    }

    private function dateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'before_or_equal:'.today(Gst::TIMEZONE)->toDateString()];
    }
}
