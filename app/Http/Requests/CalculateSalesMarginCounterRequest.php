<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CalculateSalesMarginCounterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'skip_kpi_deduction' => ['sometimes', 'boolean'],
            'kpi_deduction_rule_id' => ['nullable', 'integer', Rule::exists('kpi_deduction_rules', 'id')],
            'customer_rate' => ['nullable', 'numeric', 'min:0'],
            'carrier_rate' => ['nullable', 'numeric', 'min:0'],
            'additional_expenses' => ['nullable', 'numeric', 'min:0'],
            'bonus' => ['nullable', 'numeric', 'min:0'],
            'order_date' => ['nullable', 'date'],
            'customer_payment_form' => ['nullable', 'string', 'max:50'],
            'carrier_payment_form' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->boolean('skip_kpi_deduction')) {
                return;
            }

            if (! $this->filled('kpi_deduction_rule_id')) {
                $validator->errors()->add('kpi_deduction_rule_id', 'Выберите условие вычета.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kpi_deduction_rule_id.exists' => 'Условие вычета не найдено.',
        ];
    }
}
