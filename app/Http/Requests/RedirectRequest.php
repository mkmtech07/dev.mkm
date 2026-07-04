<?php

namespace App\Http\Requests;

use App\Models\Redirect;
use App\Services\RedirectService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RedirectRequest extends FormRequest
{
    private bool $sourcePathWasFullUrl = false;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $redirects = app(RedirectService::class);
        $rawSource = (string) $this->input('source_path');
        $rawTarget = (string) $this->input('target_url');
        $this->sourcePathWasFullUrl = (bool) preg_match('/^[a-z][a-z0-9+.-]*:\/\//i', trim($rawSource));

        $this->merge([
            'source_path' => trim($rawSource) === '' ? '' : $redirects->normalizeSourcePath($rawSource),
            'target_url' => trim($rawTarget) === '' ? '' : $redirects->normalizeTargetUrl($rawTarget),
            'status_code' => (int) $this->input('status_code', 301),
            'is_active' => $this->boolean('is_active'),
            'allow_external_target' => $this->boolean('allow_external_target'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'source_path' => [
                'required',
                'string',
                'max:255',
                Rule::unique('redirects', 'source_path')->ignore($this->route('redirect')),
            ],
            'target_url' => ['required', 'string', 'max:500'],
            'status_code' => ['required', Rule::in(Redirect::STATUS_CODES)],
            'type' => ['nullable', 'string', 'max:100', Rule::in(Redirect::TYPES)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'allow_external_target' => ['nullable', 'boolean'],
            'broken_link_id' => ['nullable', 'integer', Rule::exists('broken_links', 'id')->whereNull('deleted_at')],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $redirects = app(RedirectService::class);
            $sourcePath = (string) $this->input('source_path');
            $targetUrl = (string) $this->input('target_url');

            if ($this->sourcePathWasFullUrl) {
                $validator->errors()->add('source_path', 'The source path must be an internal path, not a full URL.');
            }

            if (! $redirects->validateInternalPath($sourcePath)) {
                $validator->errors()->add('source_path', 'The source path is not allowed.');
            }

            if ($redirects->isExternalUrl($targetUrl)) {
                if (! $this->boolean('allow_external_target') && ! config('redirects.allow_external_target', false)) {
                    $validator->errors()->add('allow_external_target', 'Confirm the external target URL before saving.');
                }

                return;
            }

            if (! $redirects->isInternalTarget($targetUrl)) {
                $validator->errors()->add('target_url', 'The target URL must be an internal path or a valid HTTP/HTTPS URL.');

                return;
            }

            $targetPath = $redirects->internalPathFromTarget($targetUrl);
            if (! $redirects->validateInternalPath($targetPath)) {
                $validator->errors()->add('target_url', 'The target path is not allowed.');
            }

            if ($sourcePath === $targetPath) {
                $validator->errors()->add('target_url', 'The source and target paths must be different.');
            }

            $routeRedirect = $this->route('redirect');
            $ignoreId = $routeRedirect instanceof Redirect ? (int) $routeRedirect->id : null;
            if ($redirects->detectRedirectLoop($sourcePath, $targetUrl, $ignoreId)) {
                $validator->errors()->add('target_url', 'This redirect would create a redirect loop.');
            }
        });
    }
}
