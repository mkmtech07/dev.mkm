<?php

namespace App\Http\Requests;

use App\Services\LegalPageGeneratorService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LegalPageGeneratorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $slugSource = trim((string) $this->input('slug')) ?: (string) $this->input('title');

        $this->merge([
            'slug' => Str::slug($slugSource),
            'add_to_footer' => $this->boolean('add_to_footer'),
            'regenerate' => $this->boolean('regenerate'),
            'confirmed' => $this->boolean('confirmed'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $existingPageId = $this->integer('existing_page_id') ?: null;

        return [
            'page_type' => ['required', Rule::in(LegalPageGeneratorService::pageTypeKeys())],
            'existing_page_id' => ['nullable', 'integer', 'exists:pages,id'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                Rule::unique('pages', 'slug')->ignore($existingPageId),
            ],
            'business_name' => ['nullable', 'string', 'max:255'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'country' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'effective_date' => ['nullable', 'date'],
            'last_updated_date' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(['draft', 'published', 'hidden'])],
            'add_to_footer' => ['nullable', 'boolean'],
            'regenerate' => ['nullable', 'boolean'],
            'confirmed' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'content' => ['nullable', 'string', $this->safeHtml(...)],
        ];
    }

    private function safeHtml(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (preg_match('~<\s*/?\s*script\b|javascript:|\son[a-z]+\s*=~i', (string) $value)) {
            $fail('The content contains unsafe HTML.');
        }
    }
}
