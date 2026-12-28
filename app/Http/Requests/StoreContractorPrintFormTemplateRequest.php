<?php

namespace App\Http\Requests;

use App\Models\Contractor;
use App\Services\PrintForm\PrintFormTemplateWriter;
use Illuminate\Validation\Rule;

class StoreContractorPrintFormTemplateRequest extends StorePrintFormTemplateRequest
{
    protected function prepareForValidation(): void
    {
        /** @var Contractor $contractor */
        $contractor = $this->route('contractor');
        $party = (string) $this->input('party', 'customer');
        $name = trim((string) $this->input('name', ''));

        if ($name === '') {
            $file = $this->file('source_file');
            $name = $file !== null
                ? (string) pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)
                : 'Форма контрагента';
        }

        $this->merge([
            'code' => app(PrintFormTemplateWriter::class)->nextContractorTemplateCode((int) $contractor->id, $party !== '' ? $party : 'customer'),
            'name' => $name,
            'entity_type' => 'order',
            'document_type' => $this->input('document_type', 'contract_request'),
            'document_group' => $this->input('document_group', 'contractual'),
            'party' => $party,
            'source_type' => 'external_docx',
            'contractor_id' => (int) $contractor->id,
            'is_default' => false,
            'is_active' => true,
        ]);

        parent::prepareForValidation();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['contractor_id'] = [
            'required',
            'integer',
            Rule::in([(int) $this->route('contractor')->id]),
        ];
        $rules['source_type'] = ['required', 'string', Rule::in(['external_docx'])];
        $rules['entity_type'] = ['required', 'string', Rule::in(['order'])];

        return $rules;
    }
}
