<?php

namespace App\Http\Requests;

use App\Services\ManagementAccounting\BankStatementXlsxParser;
use App\Support\RoleAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreManagementAccountingImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return RoleAccess::canAccessPaymentReconcile($this->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'bank_account_id' => ['nullable', 'integer', 'exists:management_bank_accounts,id'],
            'statement_format' => [
                'nullable',
                'string',
                Rule::in([
                    'auto',
                    BankStatementXlsxParser::FORMAT_SBER_REGISTRY,
                    BankStatementXlsxParser::FORMAT_VTB_STATEMENT,
                    BankStatementXlsxParser::FORMAT_ATB_FAKTURA,
                ]),
            ],
            'statement_file' => [
                'required',
                'file',
                'max:10240',
                'extensions:xlsx,xls,zip',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'statement_file.required' => 'Выберите файл выписки.',
            'statement_file.extensions' => 'Поддерживаются XLSX, SpreadsheetML .xls и ZIP с выпиской.',
            'statement_format.in' => 'Неизвестный формат выписки.',
        ];
    }
}
