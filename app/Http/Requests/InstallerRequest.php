<?php

namespace App\Http\Requests;

use App\Services\InstallerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class InstallerRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(config('installer.enabled', false), 404);

        return app(InstallerService::class)->canInstall();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'run_migrations' => ['nullable', 'boolean'],
            'run_seeders' => ['nullable', 'boolean'],
            'create_storage_link' => ['nullable', 'boolean'],
            'admin_name' => ['nullable', 'string', 'max:255'],
            'admin_email' => ['nullable', 'email:rfc', 'max:255'],
            'admin_password' => ['nullable', 'confirmed', Password::min(10)->letters()->numbers()],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (app(InstallerService::class)->hasAdminUser()) {
                return;
            }

            foreach (['admin_name', 'admin_email', 'admin_password'] as $field) {
                if (! filled($this->input($field))) {
                    $validator->errors()->add($field, 'This field is required for the first administrator.');
                }
            }
        });
    }

    /** @return array<string, mixed> */
    public function installData(): array
    {
        return [
            'run_migrations' => $this->boolean('run_migrations'),
            'run_seeders' => $this->boolean('run_seeders'),
            'create_storage_link' => $this->boolean('create_storage_link'),
            'admin_name' => $this->input('admin_name'),
            'admin_email' => $this->input('admin_email'),
            'admin_password' => $this->input('admin_password'),
        ];
    }
}
