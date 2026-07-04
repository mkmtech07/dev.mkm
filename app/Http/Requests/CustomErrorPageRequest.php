<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class CustomErrorPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'status' => $this->boolean('status'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $safeText = function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            if (preg_match('/[<>]|(?:javascript|data|vbscript)\s*:|on[a-z]+\s*=/i', (string) $value)) {
                $fail('The '.$attribute.' field contains unsafe content.');
            }
        };

        $safeUrl = function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || trim((string) $value) === '') {
                return;
            }

            $value = trim((string) $value);
            if (preg_match('/(?:javascript|data|vbscript)\s*:|[\x00-\x1F]/i', $value)) {
                $fail('The '.$attribute.' field contains an unsafe URL.');

                return;
            }

            if (filter_var($value, FILTER_VALIDATE_URL)) {
                $scheme = parse_url($value, PHP_URL_SCHEME);
                if (in_array($scheme, ['http', 'https'], true)) {
                    return;
                }
            }

            if (str_starts_with($value, '/') && ! str_starts_with($value, '//') && ! str_contains($value, '\\') && ! str_contains($value, '..')) {
                return;
            }

            $fail('The '.$attribute.' field must be a safe relative path or a valid URL.');
        };

        return [
            'title' => ['nullable', 'string', 'max:255', $safeText],
            'subtitle' => ['nullable', 'string', 'max:255', $safeText],
            'message' => ['nullable', 'string', 'max:1000', $safeText],
            'button_text' => ['nullable', 'string', 'max:100', $safeText],
            'button_url' => ['nullable', 'string', 'max:255', $safeUrl],
            'secondary_button_text' => ['nullable', 'string', 'max:100', $safeText],
            'secondary_button_url' => ['nullable', 'string', 'max:255', $safeUrl],
            'illustration' => ['nullable', 'string', 'max:255', $safeText],
            'meta_title' => ['nullable', 'string', 'max:255', $safeText],
            'meta_description' => ['nullable', 'string', 'max:500', $safeText],
            'status' => ['nullable', 'boolean'],
        ];
    }
}
