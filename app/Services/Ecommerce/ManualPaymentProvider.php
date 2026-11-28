<?php

namespace App\Services\Ecommerce;

use App\Services\BusinessDataContext;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use stdClass;

class ManualPaymentProvider implements RetailPaymentProvider
{
    public const METHODS = ['upi' => 'Manual UPI', 'bank_transfer' => 'Manual bank transfer'];

    public function __construct(private readonly Storefront $stores) {}

    public function initiate(stdClass $store, string $method): array
    {
        $configured = $this->stores->decode($store->appearance)['manual_payment'] ?? [];
        $fields = match ($method) {
            'upi' => ['upi_id'],
            'bank_transfer' => ['bank_name', 'bank_holder', 'bank_number', 'bank_ifsc'],
            default => [],
        };
        if (! $fields || array_diff($fields, array_keys(array_filter($configured)))) {
            throw ValidationException::withMessages(['payment_method' => 'Payment instructions are unavailable for this method.']);
        }

        return Arr::only($configured, ['instructions', ...$fields]);
    }

    public function verifyPayment(BusinessDataContext $context, stdClass $order, stdClass $submission, array $verification): array
    {
        abort_unless(in_array($submission->method, array_keys(self::METHODS), true)
            && $context->tenant()->id === $order->tenant_id && $submission->order_id === $order->id, 404);
        $this->requireConfirmation($verification);

        return [
            'reference_key' => self::referenceKey($submission->method, $submission->reference),
            'verification_mode' => 'operator',
            'reviewed_by' => $context->membership->user_id,
            'reviewed_at' => now(),
        ];
    }

    public function initiateRefund(stdClass $order, string $method, int $amount): array
    {
        abort_unless(isset(self::METHODS[$method]) || $method === 'cash', 422);

        return ['method' => $method, 'amount_minor' => $amount, 'status' => 'awaiting_operator'];
    }

    public function verifyRefund(BusinessDataContext $context, stdClass $order, string $method, int $amount, array $verification): array
    {
        abort_unless($context->tenant()->id === $order->tenant_id, 404);
        $this->requireConfirmation($verification);
        $reference = $verification['reference'] ?? null;
        if ($method !== 'cash' && ! $reference) {
            throw ValidationException::withMessages(['reference' => 'Enter the reference for the completed refund.']);
        }

        return [...$this->initiateRefund($order, $method, $amount), 'status' => 'operator_confirmed', 'reference' => $reference,
            'reference_key' => $reference ? self::referenceKey($method, $reference) : null,
            'actor_id' => $context->membership->user_id];
    }

    private function requireConfirmation(array $verification): void
    {
        if (! ($verification['confirmed'] ?? false)) {
            throw ValidationException::withMessages(['confirmed' => 'Confirm the actual funds movement before recording this action.']);
        }
    }

    private static function referenceKey(string $method, string $reference): string
    {
        return hash('sha256', $method.':'.strtoupper($reference));
    }
}
