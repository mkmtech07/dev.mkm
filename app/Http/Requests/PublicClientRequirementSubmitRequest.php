<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class PublicClientRequirementSubmitRequest extends FormRequest
{
    /** @var array<int, string> */
    private array $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'zip'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'business_name' => $this->cleanText($this->input('business_name')),
            'business_phone' => $this->cleanText($this->input('business_phone')),
            'business_email' => $this->cleanText($this->input('business_email')),
            'business_whatsapp' => $this->cleanText($this->input('business_whatsapp')),
            'business_website' => $this->cleanText($this->input('business_website')),
            'existing_website_url' => $this->cleanText($this->input('existing_website_url')),
            'domain_name' => $this->cleanText($this->input('domain_name')),
            'hosting_provider' => $this->cleanText($this->input('hosting_provider')),
            'preferred_colors' => $this->cleanList($this->input('preferred_colors', []), $this->input('preferred_colors_text')),
            'reference_websites' => $this->cleanList($this->input('reference_websites', []), $this->input('reference_websites_text')),
            'required_pages' => $this->cleanList($this->input('required_pages', []), $this->input('custom_pages')),
            'services_list' => $this->cleanList($this->input('services_list', []), $this->input('services_list_text')),
            'product_categories' => $this->cleanList($this->input('product_categories', []), $this->input('product_categories_text')),
            'special_features' => $this->cleanList($this->input('special_features', []), $this->input('special_features_other')),
            'social_links' => $this->cleanAssociativeList($this->input('social_links', [])),
        ]);
    }

    public function rules(): array
    {
        $safeFileRules = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,zip', 'max:10240', $this->safeUpload(...)];

        return [
            'business_name' => ['required', 'string', 'max:255'],
            'business_description' => ['nullable', 'string'],
            'business_address' => ['nullable', 'string'],
            'business_phone' => ['nullable', 'string', 'max:30'],
            'business_email' => ['nullable', 'email:rfc', 'max:255'],
            'business_whatsapp' => ['nullable', 'string', 'max:30'],
            'business_website' => ['nullable', 'url', 'max:255'],
            'existing_website_url' => ['nullable', 'url', 'max:255'],
            'google_map_link' => ['nullable', 'string'],
            'preferred_colors' => ['nullable', 'array'],
            'preferred_colors.*' => ['nullable', 'string', 'max:50'],
            'reference_websites' => ['nullable', 'array'],
            'reference_websites.*' => ['nullable', 'string', 'max:255'],
            'design_style' => ['nullable', 'string', 'max:100'],
            'logo_notes' => ['nullable', 'string'],
            'required_pages' => ['nullable', 'array'],
            'required_pages.*' => ['nullable', 'string', 'max:100'],
            'services_list' => ['nullable', 'array'],
            'services_list.*' => ['nullable', 'string', 'max:1000'],
            'product_categories' => ['nullable', 'array'],
            'product_categories.*' => ['nullable', 'string', 'max:1000'],
            'social_links' => ['nullable', 'array'],
            'social_links.*' => ['nullable', 'string', 'max:255'],
            'special_features' => ['nullable', 'array'],
            'special_features.*' => ['nullable', 'string', 'max:150'],
            'content_notes' => ['nullable', 'string'],
            'domain_status' => ['nullable', 'string', 'max:100'],
            'domain_name' => ['nullable', 'string', 'max:255'],
            'hosting_status' => ['nullable', 'string', 'max:100'],
            'hosting_provider' => ['nullable', 'string', 'max:255'],
            'admin_access_notes' => ['nullable', 'string'],
            'additional_notes' => ['nullable', 'string'],
            'expected_timeline' => ['nullable', 'string', 'max:100'],
            'confirmation' => ['accepted'],
            'logo' => $safeFileRules,
            'files' => ['nullable', 'array', 'max:15'],
            'files.*' => $safeFileRules,
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $totalBytes = 0;
            foreach ($this->allUploadedFiles() as $file) {
                $totalBytes += (int) $file->getSize();
            }

            if ($totalBytes > 50 * 1024 * 1024) {
                $validator->errors()->add('files', 'The total upload size may not be greater than 50 MB.');
            }
        });
    }

    private function safeUpload(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $original = str_replace('\\', '/', $value->getClientOriginalName());
        $extension = strtolower($value->getClientOriginalExtension());

        if (str_contains($original, '/') || str_contains($original, "\0") || ! in_array($extension, $this->allowedExtensions, true)) {
            $fail('The uploaded file type is not allowed.');
        }
    }

    /**
     * @return array<int, UploadedFile>
     */
    private function allUploadedFiles(): array
    {
        $files = [];
        $logo = $this->file('logo');
        if ($logo instanceof UploadedFile) {
            $files[] = $logo;
        }

        foreach ((array) $this->file('files', []) as $file) {
            if ($file instanceof UploadedFile) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * @return array<int, string>
     */
    private function cleanList(mixed $values, mixed $text = null): array
    {
        $items = is_array($values) ? $values : [$values];

        if (is_string($text)) {
            $items = [...$items, ...preg_split('/\r\n|\r|\n/', $text)];
        }

        return collect($items)
            ->flatten()
            ->map(fn ($value) => is_string($value) ? trim(strip_tags($value)) : '')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function cleanAssociativeList(mixed $values): array
    {
        return collect((array) $values)
            ->map(fn ($value) => is_string($value) ? trim(strip_tags($value)) : '')
            ->filter()
            ->all();
    }

    private function cleanText(mixed $value): mixed
    {
        return is_string($value) ? trim(strip_tags($value)) : $value;
    }
}
