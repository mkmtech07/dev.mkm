<?php

namespace App\Http\Requests;

use App\Models\ServicePackage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServicePackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => str($this->input('slug'))->trim()->toString() ?: null,
            'currency' => str($this->input('currency') ?: 'INR')->upper()->limit(10, '')->toString(),
            'is_featured' => $this->boolean('is_featured'),
            'status' => $this->boolean('status', true),
            'sort_order' => $this->filled('sort_order') ? $this->integer('sort_order') : 0,
            'features' => $this->normalizeFeatures($this->input('features', [])),
            'deliverables' => $this->normalizeList($this->input('deliverables', [])),
            'requirements' => $this->normalizeList($this->input('requirements', [])),
        ]);
    }

    public function rules(): array
    {
        $package = $this->route('servicePackage');
        $packageId = $package instanceof ServicePackage ? $package->id : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('service_packages', 'slug')->ignore($packageId)->whereNull('deleted_at')],
            'type' => ['nullable', 'string', 'max:100', Rule::in(ServicePackage::TYPES)],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'price_label' => ['nullable', 'string', 'max:100'],
            'starting_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'billing_cycle' => ['nullable', Rule::in(ServicePackage::BILLING_CYCLES)],
            'timeline' => ['nullable', 'string', 'max:100'],
            'support_period' => ['nullable', 'string', 'max:100'],
            'features' => ['nullable', 'array'],
            'features.*.text' => ['nullable', 'string', 'max:255'],
            'features.*.included' => ['nullable', 'boolean'],
            'deliverables' => ['nullable', 'array'],
            'deliverables.*' => ['nullable', 'string', 'max:255'],
            'requirements' => ['nullable', 'array'],
            'requirements.*' => ['nullable', 'string', 'max:255'],
            'button_text' => ['nullable', 'string', 'max:100'],
            'button_url' => ['nullable', 'string', 'max:255'],
            'is_featured' => ['nullable', 'boolean'],
            'status' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function normalizeFeatures(mixed $features): array
    {
        return collect((array) $features)
            ->map(function ($feature): array {
                if (is_array($feature)) {
                    return [
                        'text' => trim((string) ($feature['text'] ?? '')),
                        'included' => filter_var($feature['included'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    ];
                }

                return ['text' => trim((string) $feature), 'included' => true];
            })
            ->filter(fn (array $feature) => $feature['text'] !== '')
            ->values()
            ->all();
    }

    private function normalizeList(mixed $items): array
    {
        return collect((array) $items)
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values()
            ->all();
    }
}
