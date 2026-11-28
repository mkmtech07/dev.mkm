<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $tenant = $this->route('tenant');
        $slug = $this->input('slug') ?? ($tenant instanceof Tenant ? $tenant->slug : $this->input('name'));
        $subdomain = $this->input('subdomain');
        $domain = $this->input('custom_domain');

        if ($this->has('is_demo')) {
            $this->merge(['is_demo' => $this->boolean('is_demo')]);
        }
        if (is_string($slug)) {
            $this->merge(['slug' => str($slug)->slug()->toString()]);
        }
        if (is_string($subdomain)) {
            $this->merge(['subdomain' => str($subdomain)->slug()->toString() ?: null]);
        }
        if (is_string($domain)) {
            $this->merge(['custom_domain' => $this->normalizeDomain($domain)]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenant = $this->route('tenant');
        $tenantId = $tenant instanceof Tenant ? $tenant->id : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'alpha_dash', 'max:120', Rule::unique('tenants', 'slug')->ignore($tenantId)],
            'subdomain' => ['nullable', 'alpha_dash', 'max:120', Rule::unique('tenants', 'subdomain')->ignore($tenantId)],
            'custom_domain' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^[a-z0-9][a-z0-9.-]*[a-z0-9]$/',
                Rule::unique('tenants', 'custom_domain')->ignore($tenantId),
            ],
            'status' => ['required', Rule::in(Tenant::STATUSES)],
            'is_demo' => ['nullable', 'boolean'],
            'demo_expires_at' => ['nullable', 'date'],
            ...self::contactRules(),
            'allowed_modules' => ['nullable', 'array'],
            'allowed_modules.*' => ['string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'owner_email' => ['nullable', 'string', 'email:rfc', 'max:255'],
        ];
    }

    public static function contactRules(): array
    {
        return [
            'client_name' => ['nullable', 'string', 'max:255'],
            'client_email' => ['nullable', 'email:rfc', 'max:255'],
            'client_phone' => ['nullable', 'string', 'max:50'],
        ];
    }

    private function normalizeDomain(string $domain): ?string
    {
        $domain = strtolower(trim($domain));
        if ($domain === '') {
            return null;
        }

        $domain = preg_replace('#^https?://#', '', $domain) ?: $domain;
        $domain = explode('/', $domain)[0] ?? $domain;
        $domain = preg_replace('/:\d+$/', '', $domain) ?: $domain;

        return trim($domain, '.');
    }
}
