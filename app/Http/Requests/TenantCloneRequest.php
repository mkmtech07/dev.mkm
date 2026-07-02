<?php

namespace App\Http\Requests;

use App\Models\TenantTemplate;
use App\Services\TenantCloneService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TenantCloneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $cloneableModules = array_keys(app(TenantCloneService::class)->getCloneableModules());

        return [
            'tenant_template_id' => [
                'required',
                'integer',
                Rule::exists('tenant_templates', 'id')
                    ->where('status', true)
                    ->whereNull('deleted_at'),
            ],
            'target_tenant_id' => [
                'required',
                'integer',
                Rule::exists('tenants', 'id')->whereNull('deleted_at'),
            ],
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['string', Rule::in($cloneableModules)],
            'clone_mode' => ['required', Rule::in(['replace', 'append'])],
            'media_mode' => ['required', Rule::in(['reuse', 'duplicate'])],
            'confirm' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $template = TenantTemplate::query()->find($this->integer('tenant_template_id'));
                if (! $template || ! $template->source_tenant_id) {
                    $validator->errors()->add('tenant_template_id', 'The selected template does not have a source tenant.');

                    return;
                }

                if ($template->source_tenant_id === $this->integer('target_tenant_id')) {
                    $validator->errors()->add('target_tenant_id', 'The source tenant and target tenant must be different.');
                }
            },
        ];
    }
}
