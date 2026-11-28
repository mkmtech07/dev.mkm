<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use App\Support\SafeMedia;

class MediaFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => $this->cleanText($this->input('title')),
            'alt_text' => $this->cleanText($this->input('alt_text')),
            'caption' => $this->cleanText($this->input('caption')),
            'status' => $this->has('status') ? $this->boolean('status') : false,
        ]);
    }

    /** @return array<string, ValidationRule|Closure|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'file' => [
                $this->isMethod('post') ? 'required' : 'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx',
                'extensions:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx',
                'max:5120',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value instanceof \Illuminate\Http\UploadedFile && ! SafeMedia::isSafeFile($value->getRealPath(), $value->getClientOriginalExtension())) {
                        $fail('The file content does not match an allowed file type.');
                    }
                },
            ],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', 'boolean'],
        ];
    }

    private function cleanText(mixed $value): mixed
    {
        return is_string($value) ? trim(strip_tags($value)) : $value;
    }

}
