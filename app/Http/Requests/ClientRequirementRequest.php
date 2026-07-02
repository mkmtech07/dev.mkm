<?php

namespace App\Http\Requests;

use App\Models\ClientRequirement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ClientRequirementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'lead_id' => $this->filled('lead_id') ? $this->integer('lead_id') : null,
            'proposal_id' => $this->filled('proposal_id') ? $this->integer('proposal_id') : null,
            'service_package_id' => $this->filled('service_package_id') ? $this->integer('service_package_id') : null,
            'tenant_id' => $this->filled('tenant_id') ? $this->integer('tenant_id') : null,
            'is_public_enabled' => $this->boolean('is_public_enabled'),
            'client_name' => $this->cleanText($this->input('client_name')),
            'client_business_name' => $this->cleanText($this->input('client_business_name')),
            'client_phone' => $this->cleanText($this->input('client_phone')),
            'client_email' => $this->cleanText($this->input('client_email')),
            'business_type' => $this->cleanText($this->input('business_type')),
            'project_type' => $this->cleanText($this->input('project_type')),
            'package_name' => $this->cleanText($this->input('package_name')),
            'project_budget' => $this->cleanText($this->input('project_budget')),
            'expected_timeline' => $this->cleanText($this->input('expected_timeline')),
        ]);
    }

    public function rules(): array
    {
        $requirement = $this->route('clientRequirement');

        return [
            'lead_id' => $this->nullableForeignKey('leads'),
            'proposal_id' => $this->nullableForeignKey('proposals'),
            'service_package_id' => $this->nullableForeignKey('service_packages'),
            'tenant_id' => $this->nullableForeignKey('tenants'),
            'client_name' => ['required', 'string', 'max:255'],
            'client_phone' => ['nullable', 'string', 'max:30'],
            'client_email' => ['nullable', 'email:rfc', 'max:255'],
            'client_business_name' => ['nullable', 'string', 'max:255'],
            'business_type' => ['nullable', 'string', 'max:100'],
            'project_type' => ['nullable', 'string', 'max:100'],
            'package_name' => ['nullable', 'string', 'max:255'],
            'project_budget' => ['nullable', 'string', 'max:100'],
            'expected_timeline' => ['nullable', 'string', 'max:100'],
            'public_token' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('client_requirements', 'public_token')->ignore($requirement?->id),
            ],
            'is_public_enabled' => ['boolean'],
            'status' => ['nullable', Rule::in(ClientRequirement::STATUSES)],
            'internal_notes' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function nullableForeignKey(string $table): array
    {
        $rules = ['nullable', 'integer'];

        if (Schema::hasTable($table)) {
            $rules[] = Rule::exists($table, 'id')->whereNull('deleted_at');
        }

        return $rules;
    }

    private function cleanText(mixed $value): mixed
    {
        return is_string($value) ? trim(strip_tags($value)) : $value;
    }
}
