<?php

namespace App\Http\Requests;

use App\Models\PortfolioCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PortfolioCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim(strip_tags($this->input('name'))) : $this->input('name'),
            'slug' => is_string($this->input('slug')) ? str($this->input('slug'))->slug()->toString() : $this->input('slug'),
            'status' => $this->boolean('status'),
            'sort_order' => $this->filled('sort_order') ? $this->integer('sort_order') : 0,
        ]);
    }

    public function rules(): array
    {
        $category = $this->route('portfolio_category') ?: $this->route('portfolioCategory');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('portfolio_categories', 'slug')->ignore($category instanceof PortfolioCategory ? $category->id : null),
            ],
            'description' => ['nullable', 'string'],
            'status' => ['boolean'],
            'sort_order' => ['nullable', 'integer'],
        ];
    }
}
