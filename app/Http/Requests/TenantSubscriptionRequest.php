<?php

namespace App\Http\Requests;

use App\Models\TenantSubscription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'subscription_plan_id' => $this->input('subscription_plan_id') ?: null,
            'discount' => $this->input('discount', 0),
            'tax' => $this->input('tax', 0),
            'paid_amount' => $this->input('paid_amount', 0),
            'auto_renew' => $this->boolean('auto_renew'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'subscription_plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'trial_ends_at' => ['nullable', 'date', 'after_or_equal:start_date'],
            'access_type' => ['nullable', Rule::in(TenantSubscription::ACCESS_TYPES)],
            'access_paused' => ['sometimes', 'boolean'],
            'amount' => ['required', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'total_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'due_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(TenantSubscription::STATUSES)],
            'payment_status' => ['required', Rule::in(TenantSubscription::PAYMENT_STATUSES)],
            'auto_renew' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
