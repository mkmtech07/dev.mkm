<?php

namespace App\Http\Requests;

use App\Models\ClientProjectNote;
use App\Models\ClientProjectTask;
use App\Models\ClientProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClientProjectTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'assigned_to' => $this->filled('assigned_to') ? $this->integer('assigned_to') : null,
            'sort_order' => $this->filled('sort_order') ? $this->integer('sort_order') : 0,
            'title' => is_string($this->input('title')) ? trim(strip_tags($this->input('title'))) : $this->input('title'),
            'note_type' => $this->input('note_type') ?: 'internal',
        ]);
    }

    public function rules(): array
    {
        if ($this->routeIs('admin.client-projects.add-note')) {
            return [
                'note' => ['required', 'string'],
                'note_type' => ['nullable', Rule::in(ClientProjectNote::TYPES)],
            ];
        }

        if ($this->routeIs('admin.client-projects.change-stage')) {
            return [
                'stage' => ['required', Rule::in(ClientProject::STAGES)],
                'stage_note' => ['nullable', 'string', 'max:2000'],
            ];
        }

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'stage' => ['nullable', Rule::in(ClientProject::STAGES)],
            'status' => ['nullable', Rule::in(ClientProjectTask::STATUSES)],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'due_date' => ['nullable', 'date'],
            'sort_order' => ['nullable', 'integer'],
        ];
    }
}
