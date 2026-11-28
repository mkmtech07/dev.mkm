<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\BillingAccess;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesReports;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesReportController extends Controller
{
    public function __construct(private readonly BillingAccess $access, private readonly SalesReports $reports) {}

    public function index(Request $request, Tenant $tenant): View
    {
        [$from, $to, $report] = $this->data($request);
        $outstanding = $report['outstanding_query']->paginate(20)->withQueryString();

        return view('admin.business.billing.reports', compact('tenant', 'from', 'to', 'report', 'outstanding'));
    }

    public function export(Request $request, Tenant $tenant): StreamedResponse
    {
        [$from, $to, $report] = $this->data($request);

        return response()->streamDownload(function () use ($from, $to, $report): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            $write = fn (array $cells) => fputcsv($output, array_map(CsvCell::protect(...), $cells), ',', '"', '');
            $write(['Sales report', $from, $to]);
            $write(['Issued invoices', $report['issued_count']]);
            $write(['Draft invoices', $report['draft_count']]);
            foreach (['sales' => 'Issued sales', 'payments' => 'Net payments', 'credits' => 'Credit notes', 'outstanding' => 'Outstanding'] as $key => $label) {
                $write([$label, BillingAmounts::format($report[$key])]);
            }
            foreach (['branch_sales' => 'Branch', 'customer_sales' => 'Customer', 'payment_methods' => 'Payment method'] as $key => $label) {
                $write([$label, 'Amount (INR)']);
                foreach ($report[$key] as $row) {
                    $write([$row['name'], BillingAmounts::format($row['amount'])]);
                }
            }
            foreach (['tax' => 'Invoice GST', 'credit_tax' => 'Credit GST'] as $key => $label) {
                $write([$label, 'Rate (%)', 'Value', 'CGST', 'SGST', 'UTGST', 'IGST']);
                foreach ($report[$key] as $row) {
                    $write([BillingAmounts::TAX_CLASSES[$row->tax_class], ...array_map(fn ($field) => BillingAmounts::format((int) $row->{$field}),
                        ['tax_bps', 'taxable_minor', 'cgst_minor', 'sgst_minor', 'utgst_minor', 'igst_minor'])]);
                }
            }
            $write(['Outstanding invoice', 'Customer', 'Date', 'Outstanding (INR)']);
            foreach ($report['outstanding_query']->cursor() as $invoice) {
                $write([$invoice->number, $invoice->recipient['name'], $invoice->invoice_date->toDateString(), BillingAmounts::format($invoice->balance_minor)]);
            }
            fclose($output);
        }, 'sales-'.$from.'-'.$to.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function data(Request $request): array
    {
        $context = $this->access->context($request, 'reports');
        $today = today(Gst::TIMEZONE);
        $data = validator([
            'from' => $request->query('from', $today->copy()->startOfMonth()->toDateString()), 'to' => $request->query('to', $today->toDateString()),
        ], ['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']])->validate();

        return [$data['from'], $data['to'], $this->reports->report($context, $data['from'], $data['to'])];
    }

}
