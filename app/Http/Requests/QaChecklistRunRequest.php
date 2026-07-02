<?php

namespace App\Http\Requests;

use App\Models\QaChecklistRun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class QaChecklistRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'qa_checklist_template_id' => $this->filled('qa_checklist_template_id') ? $this->integer('qa_checklist_template_id') : null,
            'client_project_id' => $this->filled('client_project_id') ? $this->integer('client_project_id') : null,
            'tenant_id' => $this->filled('tenant_id') ? $this->integer('tenant_id') : null,
            'title' => $this->cleanText($this->input('title')),
            'project_name' => $this->cleanText($this->input('project_name')),
            'client_name' => $this->cleanText($this->input('client_name')),
            'business_name' => $this->cleanText($this->input('business_name')),
            'status' => $this->cleanText($this->input('status')),
        ]);
    }

    public function rules(): array
    {
        $clientProjectRule = Schema::hasTable('client_projects')
            ? Rule::exists('client_projects', 'id')->whereNull('deleted_at')
            : 'integer';
        $tenantRule = Schema::hasTable('tenants')
            ? Rule::exists('tenants', 'id')->whereNull('deleted_at')
            : 'integer';

        return [
            'qa_checklist_template_id' => ['nullable', 'integer', Rule::exists('qa_checklist_templates', 'id')->whereNull('deleted_at')],
            'client_project_id' => ['nullable', 'integer', $clientProjectRule],
            'tenant_id' => ['nullable', 'integer', $tenantRule],
            'title' => ['required', 'string', 'max:255'],
            'project_name' => ['nullable', 'string', 'max:255'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'admin_url' => ['nullable', 'url', 'max:255'],
            'client_name' => ['nullable', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(QaChecklistRun::STATUSES)],
            'final_notes' => ['nullable', 'string'],
        ];
    }

    private function cleanText(mixed $value): mixed
    {
        return is_string($value) ? trim(strip_tags($value)) : $value;
    }
}
