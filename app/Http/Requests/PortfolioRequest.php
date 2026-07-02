<?php

namespace App\Http\Requests;

use App\Models\Portfolio;
use App\Support\MediaPicker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PortfolioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'portfolio_category_id' => $this->filled('portfolio_category_id') ? $this->integer('portfolio_category_id') : null,
            'client_project_id' => $this->filled('client_project_id') ? $this->integer('client_project_id') : null,
            'slug' => is_string($this->input('slug')) ? str($this->input('slug'))->slug()->toString() : $this->input('slug'),
            'title' => $this->cleanText($this->input('title')),
            'client_name' => $this->cleanText($this->input('client_name')),
            'business_name' => $this->cleanText($this->input('business_name')),
            'business_type' => $this->cleanText($this->input('business_type')),
            'project_type' => $this->cleanText($this->input('project_type')),
            'project_duration' => $this->cleanText($this->input('project_duration')),
            'project_budget_label' => $this->cleanText($this->input('project_budget_label')),
            'testimonial_author' => $this->cleanText($this->input('testimonial_author')),
            'is_featured' => $this->boolean('is_featured'),
            'sort_order' => $this->filled('sort_order') ? $this->integer('sort_order') : 0,
            'features' => $this->arrayFromText('features_text', 'features'),
            'technologies' => $this->arrayFromText('technologies_text', 'technologies'),
            'services_delivered' => $this->arrayFromText('services_delivered_text', 'services_delivered'),
            'images' => $this->arrayFromText('images_text', 'images'),
        ]);
    }

    public function rules(): array
    {
        $portfolio = $this->route('portfolio');

        return [
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('portfolios', 'slug')->ignore($portfolio instanceof Portfolio ? $portfolio->id : null),
            ],
            'portfolio_category_id' => ['nullable', 'integer', Rule::exists('portfolio_categories', 'id')->whereNull('deleted_at')],
            'client_project_id' => ['nullable', 'integer', Rule::exists('client_projects', 'id')->whereNull('deleted_at')],
            'client_name' => ['nullable', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'business_type' => ['nullable', 'string', 'max:100'],
            'project_type' => ['nullable', 'string', 'max:100'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'problem' => ['nullable', 'string'],
            'solution' => ['nullable', 'string'],
            'features' => ['nullable', 'array'],
            'features.*' => ['nullable', 'string', 'max:255'],
            'technologies' => ['nullable', 'array'],
            'technologies.*' => ['nullable', 'string', 'max:100'],
            'services_delivered' => ['nullable', 'array'],
            'services_delivered.*' => ['nullable', 'string', 'max:150'],
            'project_duration' => ['nullable', 'string', 'max:100'],
            'project_budget_label' => ['nullable', 'string', 'max:100'],
            'result_summary' => ['nullable', 'string'],
            'testimonial_text' => ['nullable', 'string'],
            'testimonial_author' => ['nullable', 'string', 'max:255'],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'images' => ['nullable', 'array'],
            'images.*' => ['nullable', 'string', 'max:255'],
            'new_images' => ['nullable', 'array', 'max:12'],
            'new_images.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'demo_url' => ['nullable', 'url', 'max:255'],
            'live_url' => ['nullable', 'url', 'max:255'],
            'case_study_url' => ['nullable', 'url', 'max:255'],
            'completion_date' => ['nullable', 'date'],
            'is_featured' => ['boolean'],
            'status' => ['nullable', Rule::in(Portfolio::STATUSES)],
            'sort_order' => ['nullable', 'integer'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'og_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            ...MediaPicker::validationRules(['thumbnail', 'og_image']),
        ];
    }

    private function cleanText(mixed $value): mixed
    {
        return is_string($value) ? trim(strip_tags($value)) : $value;
    }

    /**
     * @return array<int, string>|mixed
     */
    private function arrayFromText(string $textField, string $arrayField): mixed
    {
        if (is_array($this->input($arrayField))) {
            return collect($this->input($arrayField))->filter()->map(fn ($item) => trim(strip_tags((string) $item)))->filter()->values()->all();
        }

        if (! $this->has($textField)) {
            return $this->input($arrayField);
        }

        return str((string) $this->input($textField))
            ->replace(["\r\n", "\r"], "\n")
            ->explode("\n")
            ->map(fn (string $item) => trim(strip_tags($item)))
            ->filter()
            ->values()
            ->all();
    }
}
