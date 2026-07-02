<?php

namespace App\Http\Requests;

use App\Models\FollowUpMessageTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FollowUpMessageTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $message = (string) $this->input('message');
        $variables = $this->normalizeVariables($this->input('variables'));
        $extracted = $this->extractVariables($message);

        $this->merge([
            'name' => strip_tags(trim((string) $this->input('name'))),
            'slug' => $this->filled('slug') ? Str::slug((string) $this->input('slug')) : null,
            'type' => $this->input('type') ?: 'custom',
            'subject' => $this->blankToNull($this->input('subject')),
            'variables' => collect([...$variables, ...$extracted])->unique()->values()->all(),
            'status' => $this->boolean('status'),
            'sort_order' => $this->filled('sort_order') ? $this->integer('sort_order') : 0,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $template = $this->route('followUpTemplate');
        $templateId = $template instanceof FollowUpMessageTemplate ? $template->id : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('follow_up_message_templates', 'slug')->ignore($templateId)->whereNull('deleted_at')],
            'type' => ['nullable', 'string', 'max:100', Rule::in(FollowUpMessageTemplate::TYPES)],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string'],
            'variables' => ['nullable', 'array'],
            'variables.*' => ['string', 'max:100', 'regex:/^[A-Za-z0-9_]+$/'],
            'status' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ];
    }

    private function blankToNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === '' || $value === null ? null : strip_tags((string) $value);
    }

    /** @return array<int, string> */
    private function normalizeVariables(mixed $value): array
    {
        if (is_array($value)) {
            $items = $value;
        } else {
            $raw = trim((string) $value);
            if ($raw === '') {
                return [];
            }

            $decoded = json_decode($raw, true);
            $items = is_array($decoded) ? $decoded : (preg_split('/[\r\n,]+/', $raw) ?: []);
        }

        return collect($items)
            ->map(fn (mixed $item) => trim((string) $item))
            ->map(fn (string $item) => trim($item, "{} \t\n\r\0\x0B"))
            ->filter(fn (string $item) => $item !== '')
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    private function extractVariables(string $message): array
    {
        preg_match_all('/\{([A-Za-z0-9_]+)\}/', $message, $matches);

        return collect($matches[1] ?? [])->unique()->values()->all();
    }
}
