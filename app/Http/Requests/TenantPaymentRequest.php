<?php

namespace App\Http\Requests;

use App\Models\TenantPayment;
use App\Models\TenantSubscription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TenantPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'tenant_subscription_id' => $this->input('tenant_subscription_id') ?: null,
            'payment_date' => $this->input('payment_date') ?: today()->toDateString(),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'tenant_subscription_id' => ['nullable', 'integer', 'exists:tenant_subscriptions,id'],
            'amount' => ['required', 'numeric', 'min:0'],
            'payment_method' => ['required', Rule::in(TenantPayment::PAYMENT_METHODS)],
            'transaction_id' => ['nullable', 'string', 'max:255'],
            'payment_date' => ['nullable', 'date'],
            'payment_status' => ['required', Rule::in(TenantPayment::PAYMENT_STATUSES)],
            'notes' => ['nullable', 'string'],
            'receipt_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $subscriptionId = $this->integer('tenant_subscription_id');
            if ($subscriptionId <= 0) {
                return;
            }

            $subscription = TenantSubscription::query()->find($subscriptionId);
            if ($subscription && (int) $subscription->tenant_id !== $this->integer('tenant_id')) {
                $validator->errors()->add('tenant_subscription_id', 'The selected subscription belongs to another tenant.');
            }
        });
    }
}
