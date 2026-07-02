<?php

namespace App\Http\Requests;

use App\Models\ClientProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ClientProjectRequest extends FormRequest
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
            'client_requirement_id' => $this->filled('client_requirement_id') ? $this->integer('client_requirement_id') : null,
            'service_package_id' => $this->filled('service_package_id') ? $this->integer('service_package_id') : null,
            'tenant_id' => $this->filled('tenant_id') ? $this->integer('tenant_id') : null,
            'create_default_tasks' => $this->boolean('create_default_tasks'),
            'client_name' => $this->cleanText($this->input('client_name')),
            'client_business_name' => $this->cleanText($this->input('client_business_name')),
            'client_phone' => $this->cleanText($this->input('client_phone')),
            'client_email' => $this->cleanText($this->input('client_email')),
            'project_title' => $this->cleanText($this->input('project_title')),
            'project_type' => $this->cleanText($this->input('project_type')),
            'package_name' => $this->cleanText($this->input('package_name')),
            'demo_url' => $this->cleanText($this->input('demo_url')),
            'final_url' => $this->cleanText($this->input('final_url')),
            'admin_url' => $this->cleanText($this->input('admin_url')),
            'domain_name' => $this->cleanText($this->input('domain_name')),
            'hosting_provider' => $this->cleanText($this->input('hosting_provider')),
        ]);
    }

    public function rules(): array
    {
        return [
            'lead_id' => $this->nullableForeignKey('leads'),
            'proposal_id' => $this->nullableForeignKey('proposals'),
            'client_requirement_id' => $this->nullableForeignKey('client_requirements'),
            'service_package_id' => $this->nullableForeignKey('service_packages'),
            'tenant_id' => $this->nullableForeignKey('tenants'),
            'client_name' => ['required', 'string', 'max:255'],
            'client_phone' => ['nullable', 'string', 'max:30'],
            'client_email' => ['nullable', 'email:rfc', 'max:255'],
            'client_business_name' => ['nullable', 'string', 'max:255'],
            'project_title' => ['required', 'string', 'max:255'],
            'project_type' => ['nullable', 'string', 'max:100'],
            'package_name' => ['nullable', 'string', 'max:255'],
            'project_summary' => ['nullable', 'string'],
            'current_stage' => ['nullable', Rule::in(ClientProject::STAGES)],
            'priority' => ['nullable', Rule::in(ClientProject::PRIORITIES)],
            'payment_status' => ['nullable', Rule::in(ClientProject::PAYMENT_STATUSES)],
            'total_amount' => ['nullable', 'numeric', 'min:0'],
            'advance_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'expected_delivery_date' => ['nullable', 'date'],
            'actual_delivery_date' => ['nullable', 'date'],
            'demo_url' => ['nullable', 'url', 'max:255'],
            'final_url' => ['nullable', 'url', 'max:255'],
            'admin_url' => ['nullable', 'url', 'max:255'],
            'domain_name' => ['nullable', 'string', 'max:255'],
            'hosting_provider' => ['nullable', 'string', 'max:255'],
            'maintenance_start_date' => ['nullable', 'date'],
            'maintenance_end_date' => ['nullable', 'date'],
            'internal_notes' => ['nullable', 'string'],
            'client_notes' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(ClientProject::STATUSES)],
            'create_default_tasks' => ['boolean'],
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function nullableForeignKey(string $table): array
    {
        $rules = ['nullable', 'integer'];
        if (Schema::hasTable($table)) {
            $exists = Rule::exists($table, 'id');
            if (Schema::hasColumn($table, 'deleted_at')) {
                $exists->whereNull('deleted_at');
            }
            $rules[] = $exists;
        }

        return $rules;
    }

    private function cleanText(mixed $value): mixed
    {
        return is_string($value) ? trim(strip_tags($value)) : $value;
    }
}
