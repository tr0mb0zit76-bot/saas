<?php

namespace App\Http\Requests;

use App\Models\Contract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'parent_id' => $this->filled('parent_id') ? $this->input('parent_id') : null,
            'is_default' => $this->boolean('is_default'),
            'number' => $this->input('number') === '' ? null : $this->input('number'),
            'contract_date' => $this->input('contract_date') === '' ? null : $this->input('contract_date'),
            'our_number' => $this->input('our_number') === '' ? null : $this->input('our_number'),
            'our_date' => $this->input('our_date') === '' ? null : $this->input('our_date'),
            'amendment_number' => $this->input('amendment_number') === '' ? null : $this->input('amendment_number'),
            'amendment_date' => $this->input('amendment_date') === '' ? null : $this->input('amendment_date'),
            'valid_from' => $this->input('valid_from') === '' ? null : $this->input('valid_from'),
            'valid_to' => $this->input('valid_to') === '' ? null : $this->input('valid_to'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'own_company_id' => ['required', 'integer', 'exists:contractors,id'],
            'party' => ['required', Rule::in([Contract::PARTY_CUSTOMER, Contract::PARTY_CARRIER])],
            'kind' => ['required', Rule::in([Contract::KIND_FRAMEWORK, Contract::KIND_ONE_OFF])],
            'number' => ['nullable', 'string', 'max:120'],
            'contract_date' => ['nullable', 'date'],
            'numbering' => ['required', Rule::in([Contract::NUMBERING_OURS, Contract::NUMBERING_COUNTERPARTY])],
            'our_number' => ['nullable', 'string', 'max:120'],
            'our_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in([
                Contract::STATUS_DRAFT,
                Contract::STATUS_ACTIVE,
                Contract::STATUS_EXPIRED,
                Contract::STATUS_TERMINATED,
            ])],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date'],
            'is_default' => ['sometimes', 'boolean'],
            'parent_id' => ['nullable', 'integer', 'exists:contracts,id'],
            'amendment_number' => ['nullable', 'string', 'max:120'],
            'amendment_date' => ['nullable', 'date'],
            'file' => ['nullable', 'file', 'max:20480'],
        ];
    }
}
