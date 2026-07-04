<?php

namespace App\Http\Requests;

use App\Models\ClientHandoverNote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ClientHandoverNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'client_project_id' => $this->filled('client_project_id') ? $this->integer('client_project_id') : null,
            'proposal_id' => $this->filled('proposal_id') ? $this->integer('proposal_id') : null,
            'client_requirement_id' => $this->filled('client_requirement_id') ? $this->integer('client_requirement_id') : null,
            'service_package_id' => $this->filled('service_package_id') ? $this->integer('service_package_id') : null,
            'tenant_id' => $this->filled('tenant_id') ? $this->integer('tenant_id') : null,
            'password_sent_separately' => $this->boolean('password_sent_separately'),
            'is_public_enabled' => $this->boolean('is_public_enabled'),
            'client_name' => $this->cleanText($this->input('client_name')),
            'client_phone' => $this->cleanText($this->input('client_phone')),
            'client_email' => $this->cleanText($this->input('client_email')),
            'client_business_name' => $this->cleanText($this->input('client_business_name')),
            'project_title' => $this->cleanText($this->input('project_title')),
            'project_type' => $this->cleanText($this->input('project_type')),
            'website_url' => $this->cleanText($this->input('website_url')),
            'admin_url' => $this->cleanText($this->input('admin_url')),
            'demo_url' => $this->cleanText($this->input('demo_url')),
            'final_url' => $this->cleanText($this->input('final_url')),
            'domain_name' => $this->cleanText($this->input('domain_name')),
            'hosting_provider' => $this->cleanText($this->input('hosting_provider')),
            'admin_username' => $this->cleanText($this->input('admin_username')),
            'admin_email' => $this->cleanText($this->input('admin_email')),
            'support_period' => $this->cleanText($this->input('support_period')),
            'maintenance_plan' => $this->cleanText($this->input('maintenance_plan')),
        ]);
    }

    public function rules(): array
    {
        return [
            'client_project_id' => $this->nullableForeignKey('client_projects'),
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
            'website_url' => ['nullable', 'url', 'max:255'],
            'admin_url' => ['nullable', 'url', 'max:255'],
            'demo_url' => ['nullable', 'url', 'max:255'],
            'final_url' => ['nullable', 'url', 'max:255'],
            'domain_name' => ['nullable', 'string', 'max:255'],
            'hosting_provider' => ['nullable', 'string', 'max:255'],
            'admin_username' => ['nullable', 'string', 'max:255'],
            'admin_email' => ['nullable', 'email:rfc', 'max:255'],
            'password_note' => ['nullable', 'string', 'max:1000'],
            'password_sent_separately' => ['boolean'],
            'delivered_features' => ['nullable', 'array'],
            'delivered_features.*.name' => ['nullable', 'string', 'max:255'],
            'delivered_features.*.note' => ['nullable', 'string', 'max:1000'],
            'delivered_pages' => ['nullable', 'array'],
            'delivered_pages.*' => ['nullable', 'string', 'max:255'],
            'login_instructions' => ['nullable', 'string'],
            'content_update_instructions' => ['nullable', 'string'],
            'backup_instructions' => ['nullable', 'string'],
            'support_period' => ['nullable', 'string', 'max:100'],
            'support_start_date' => ['nullable', 'date'],
            'support_end_date' => ['nullable', 'date'],
            'maintenance_plan' => ['nullable', 'string', 'max:255'],
            'maintenance_terms' => ['nullable', 'string'],
            'payment_summary' => ['nullable', 'string'],
            'pending_items' => ['nullable', 'array'],
            'pending_items.*' => ['nullable', 'string', 'max:1000'],
            'client_responsibilities' => ['nullable', 'array'],
            'client_responsibilities.*' => ['nullable', 'string', 'max:1000'],
            'security_notes' => ['nullable', 'string'],
            'final_notes' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(ClientHandoverNote::STATUSES)],
            'is_public_enabled' => ['boolean'],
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
