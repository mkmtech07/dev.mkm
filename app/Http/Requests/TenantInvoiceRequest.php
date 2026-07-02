<?php

namespace App\Http\Requests;

use App\Models\TenantInvoice;
use App\Models\TenantSubscription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TenantInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'tenant_subscription_id' => $this->input('tenant_subscription_id') ?: null,
            'invoice_date' => $this->input('invoice_date') ?: today()->toDateString(),
            'discount' => $this->input('discount', 0),
            'tax' => $this->input('tax', 0),
            'paid_amount' => $this->input('paid_amount', 0),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $invoice = $this->route('tenantInvoice');
        $invoiceId = $invoice instanceof TenantInvoice ? $invoice->id : null;

        return [
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'tenant_subscription_id' => ['nullable', 'integer', 'exists:tenant_subscriptions,id'],
            'invoice_number' => ['nullable', 'string', 'max:255', Rule::unique('tenant_invoices', 'invoice_number')->ignore($invoiceId)],
            'invoice_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'subtotal' => ['required', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'total' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'due_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(TenantInvoice::STATUSES)],
            'notes' => ['nullable', 'string'],
            'terms' => ['nullable', 'string'],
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
