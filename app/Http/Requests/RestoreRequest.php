<?php

namespace App\Http\Requests;

use App\Models\RestoreLog;
use App\Services\ContentRestoreService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class RestoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'target_tenant_id' => $this->filled('target_tenant_id') ? $this->integer('target_tenant_id') : null,
            'mode' => (string) $this->input('mode', RestoreLog::MODE_PREVIEW),
            'modules' => array_values(array_filter((array) $this->input('modules', []), fn (mixed $module) => is_string($module))),
            'confirm' => $this->boolean('confirm'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $modules = array_keys(app(ContentRestoreService::class)->getImportableModules());

        $rules = [
            'target_tenant_id' => [
                'nullable',
                'integer',
                Schema::hasTable('tenants')
                    ? Rule::exists('tenants', 'id')->whereNull('deleted_at')
                    : Rule::notIn([$this->input('target_tenant_id')]),
            ],
            'mode' => ['required', Rule::in(RestoreLog::MODES)],
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['string', Rule::in($modules)],
        ];

        if ($this->routeIs('admin.restore.process')) {
            return [
                ...$rules,
                'restore_log_id' => [
                    'required',
                    'integer',
                    Rule::exists('restore_logs', 'id')->whereNull('deleted_at'),
                ],
                'mode' => ['required', Rule::in([RestoreLog::MODE_APPEND, RestoreLog::MODE_REPLACE])],
                'confirm' => ['accepted'],
            ];
        }

        return [
            ...$rules,
            'import_file' => ['required', 'file', 'mimes:json,zip', 'max:51200'],
            'confirm' => ['nullable', 'boolean'],
        ];
    }
}
