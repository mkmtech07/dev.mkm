<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Ecommerce\OnlineOrders;
use App\Services\Ecommerce\OnlinePayments;
use App\Services\Ecommerce\StoreAccess;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StorePaymentController extends Controller
{
    public function __construct(private readonly StoreAccess $access, private readonly OnlinePayments $payments,
        private readonly OnlineOrders $orders) {}

    public function review(Request $request, Tenant $tenant, int $record, int $payment, string $decision): RedirectResponse
    {
        $this->write($request, $record, function (BusinessDataContext $context, object $order) use ($request, $payment, $decision): void {
            $data = $request->validate([
                'note' => ['required', 'string', 'max:500'],
                ...($decision === 'confirm' ? ['confirmed' => ['required', 'accepted'], 'amount' => ['required'],
                    'receipt_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.today(Gst::TIMEZONE)->toDateString()]] : []),
            ]);
            if ($this->payments->review($context, $order, $payment, $decision, $data)) {
                $this->orders->event($order, 'payment_'.$decision, $context->membership->user_id, $data['note']);
            }
        });

        return back()->with('success', 'Payment review recorded.');
    }

    public function refund(Request $request, Tenant $tenant, int $record, int $payment): RedirectResponse
    {
        $this->write($request, $record, function (BusinessDataContext $context, object $order) use ($request, $payment): void {
            $data = $request->validate([
                'note' => ['required', 'string', 'max:500'], 'amount' => ['required'], 'confirmed' => ['required', 'accepted'],
                'request_key' => ['required', 'uuid'], 'reference' => ['required', 'string', OnlinePayments::REFERENCE],
            ]);
            if ($this->payments->refundAdvance($context, $order, $payment, $data)) {
                $this->orders->event($order, 'advance_refund', $context->membership->user_id, $data['note']);
            }
        });

        return back()->with('success', 'Actual advance refund recorded.');
    }

    public function evidence(Request $request, Tenant $tenant, int $record, int $payment): StreamedResponse
    {
        $order = $this->access->orders($this->access->context($request, 'collect'))->find($record) ?? abort(404);
        $entry = $this->payments->submissions($order)->find($payment) ?? abort(404);

        return SupportingDocuments::download($entry->evidence_path, $this->payments->evidenceDirectory($order), 'payment-'.$payment);
    }

    private function write(Request $request, int $id, Closure $action): void
    {
        $this->access->write($request, 'collect', false, function (BusinessDataContext $context) use ($id, $action): void {
            $order = $this->access->orders($context)->lockForUpdate()->find($id) ?? abort(404);
            $branch = $context->tenant()->branches()->active()->find($order->branch_id) ?? abort(403);
            $action(new BusinessDataContext($context->membership, $branch), $order);
        });
    }
}
