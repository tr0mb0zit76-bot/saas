<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ImportProposalHtmlTemplateEmlRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // MIME у .eml нестабилен (message/rfc822, text/plain, octet-stream) — расширение проверяем отдельно.
            'eml' => ['required', 'file', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'eml.required' => 'Выберите файл .eml.',
            'eml.file' => 'Загрузите файл .eml.',
            'eml.max' => 'Файл слишком большой (лимит 5 МБ).',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $file = $this->file('eml');

            if ($file === null) {
                return;
            }

            $name = strtolower((string) $file->getClientOriginalName());

            if (! str_ends_with($name, '.eml')) {
                $validator->errors()->add('eml', 'Нужен файл с расширением .eml.');
            }
        });
    }
}
