<?php

namespace App\Services\Billing;

use App\Models\Billing\SalesCreditNote;
use App\Models\Billing\SalesInvoice;
use App\Models\Billing\SalesPayment;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;

class BillingDocuments
{
    public function __construct(private readonly BillingProfiles $profiles) {}

    public function render(SalesInvoice $invoice, string $format, SalesPayment|SalesCreditNote|null $entry = null): Response
    {
        $invoice->loadMissing('lines');
        $credit = $entry instanceof SalesCreditNote ? $entry->loadMissing('lines.original') : null;
        $payment = $entry instanceof SalesPayment ? $entry : null;
        $logo = $this->profiles->logo($invoice->tenant_id, $invoice->supplier['logo_path'] ?? null);
        $html = view('admin.business.billing.document', compact('invoice', 'credit', 'payment', 'logo', 'format'))->render();
        $stem = match (true) {
            $payment !== null => 'receipt-'.$payment->id,
            $credit !== null => 'credit-note-'.$credit->id,
            default => 'invoice-'.$invoice->id,
        };

        return $this->renderHtml($html, $format, $stem);
    }

    public function renderHtml(string $html, string $format, string $stem): Response
    {
        if ($format === 'print') {
            return response($html)->header('Cache-Control', 'private, no-store');
        }

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setAllowedProtocols(['data://']);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        return response($pdf->output())->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="'.$stem.'.pdf"')->header('Cache-Control', 'private, no-store');
    }
}
