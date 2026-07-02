<?php

namespace App\Http\Requests;

use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubscriptionPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $features = $this->input('features');
        if (is_string($features)) {
            $decoded = json_decode($features, true);
            $features = json_last_error() === JSON_ERROR_NONE && is_array($decoded)
                ? $decoded
                : preg_split('/\r\n|\r|\n/', $features);
        }

        if (is_array($features)) {
            $features = collect($features)
                ->map(fn ($value) => trim(strip_tags((string) $value)))
                ->filter()
                ->values()
                ->all();
        }

        $this->merge([
            'slug' => str($this->input('slug') ?: $this->input('name'))->slug()->toString(),
            'features' => $features ?: null,
            'status' => $this->has('status') ? $this->boolean('status') : false,
            'sort_order' => $this->input('sort_order', 0),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $plan = $this->route('subscriptionPlan');
        $planId = $plan instanceof SubscriptionPlan ? $plan->id : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('subscription_plans', 'slug')->ignore($planId)],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'billing_cycle' => ['required', Rule::in(SubscriptionPlan::BILLING_CYCLES)],
            'duration_days' => ['nullable', 'integer', 'min:1'],
            'max_pages' => ['nullable', 'integer', 'min:0'],
            'max_storage_mb' => ['nullable', 'integer', 'min:0'],
            'max_leads' => ['nullable', 'integer', 'min:0'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'max:255'],
            'status' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
