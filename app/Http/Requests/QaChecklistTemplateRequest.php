<?php

namespace App\Http\Requests;

use App\Models\QaChecklistTemplate;
use App\Models\QaChecklistTemplateItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QaChecklistTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = collect($this->input('items', []))
            ->filter(fn ($item) => is_array($item) && trim((string) ($item['title'] ?? '')) !== '')
            ->map(fn (array $item, int $index) => [
                'category' => $this->cleanText($item['category'] ?? null),
                'title' => $this->cleanText($item['title'] ?? null),
                'description' => is_string($item['description'] ?? null) ? trim($item['description']) : ($item['description'] ?? null),
                'priority' => $this->cleanText($item['priority'] ?? 'medium') ?: 'medium',
                'is_required' => filter_var($item['is_required'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'sort_order' => isset($item['sort_order']) && $item['sort_order'] !== '' ? (int) $item['sort_order'] : $index,
            ])
            ->values()
            ->all();

        $this->merge([
            'name' => $this->cleanText($this->input('name')),
            'slug' => is_string($this->input('slug')) ? str($this->input('slug'))->slug()->toString() : $this->input('slug'),
            'project_type' => $this->cleanText($this->input('project_type')),
            'status' => $this->boolean('status'),
            'sort_order' => $this->filled('sort_order') ? $this->integer('sort_order') : 0,
            'items' => $items,
        ]);
    }

    public function rules(): array
    {
        $template = $this->route('qa_checklist_template') ?: $this->route('qaChecklistTemplate');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('qa_checklist_templates', 'slug')->ignore($template instanceof QaChecklistTemplate ? $template->id : null),
            ],
            'description' => ['nullable', 'string'],
            'project_type' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.category' => ['nullable', 'string', 'max:100'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.priority' => ['nullable', Rule::in(QaChecklistTemplateItem::PRIORITIES)],
            'items.*.is_required' => ['nullable', 'boolean'],
            'items.*.sort_order' => ['nullable', 'integer'],
        ];
    }

    private function cleanText(mixed $value): mixed
    {
        return is_string($value) ? trim(strip_tags($value)) : $value;
    }
}
