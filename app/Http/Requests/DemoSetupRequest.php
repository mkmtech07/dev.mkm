<?php

namespace App\Http\Requests;

use App\Models\DemoSetupLog;
use App\Services\DemoContentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class DemoSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $service = app(DemoContentService::class);
        $tenantRule = ['nullable', 'integer'];

        if (Schema::hasTable('tenants')) {
            $tenantRule[] = Rule::exists('tenants', 'id')->whereNull('deleted_at');
        }

        return [
            'demo_type' => ['required', 'string', Rule::in(array_keys($service->getDemoTypes()))],
            'target_tenant_id' => $tenantRule,
            'mode' => ['required', 'string', Rule::in(DemoSetupLog::MODES)],
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['string', Rule::in(array_keys($service->getSeedableModules()))],
            'confirm' => ['nullable', 'boolean'],
        ];
    }
}
