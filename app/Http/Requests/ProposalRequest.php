<?php

namespace App\Http\Requests;

use App\Models\Proposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = collect((array) $this->input('items', []))
            ->map(fn ($item) => [
                ...((array) $item),
                'quantity' => filled(data_get($item, 'quantity')) ? (int) data_get($item, 'quantity') : 1,
                'sort_order' => filled(data_get($item, 'sort_order')) ? (int) data_get($item, 'sort_order') : 0,
            ])
            ->values()
            ->all();

        $this->merge([
            'lead_id' => $this->filled('lead_id') ? $this->integer('lead_id') : null,
            'tenant_id' => $this->filled('tenant_id') ? $this->integer('tenant_id') : null,
            'discount_type' => $this->filled('discount_type') ? $this->input('discount_type') : null,
            'discount_value' => $this->filled('discount_value') ? $this->input('discount_value') : 0,
            'tax_percent' => $this->filled('tax_percent') ? $this->input('tax_percent') : 0,
            'advance_amount' => $this->filled('advance_amount') ? $this->input('advance_amount') : null,
            'is_public' => $this->boolean('is_public'),
            'items' => $items,
        ]);
    }

    public function rules(): array
    {
        return [
            'lead_id' => ['nullable', 'integer', Rule::exists('leads', 'id')->whereNull('deleted_at')],
            'tenant_id' => ['nullable', 'integer', Rule::exists('tenants', 'id')->whereNull('deleted_at')],
            'client_name' => ['required', 'string', 'max:255'],
            'client_business_name' => ['nullable', 'string', 'max:255'],
            'client_phone' => ['nullable', 'string', 'max:30'],
            'client_email' => ['nullable', 'email:rfc', 'max:255'],
            'client_address' => ['nullable', 'string'],
            'business_type' => ['nullable', 'string', 'max:255'],
            'project_type' => ['nullable', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:255'],
            'short_summary' => ['nullable', 'string'],
            'discount_type' => ['nullable', Rule::in(Proposal::DISCOUNT_TYPES)],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'tax_type' => ['nullable', 'string', 'max:100'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'advance_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'timeline' => ['nullable', 'string', 'max:255'],
            'validity_date' => ['nullable', 'date'],
            'payment_terms' => ['nullable', 'string'],
            'support_terms' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'terms_conditions' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(Proposal::STATUSES)],
            'is_public' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.features' => ['nullable'],
            'items.*.package_id' => ['nullable', 'integer', Rule::exists('service_packages', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.total_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function attributes(): array
    {
        return [
            'items.*.title' => 'item title',
            'items.*.quantity' => 'item quantity',
            'items.*.unit_price' => 'item unit price',
        ];
    }
}
