<?php

namespace App\Http\Requests;

use App\Support\RoleAccess;
use Illuminate\Foundation\Http\FormRequest;

class UpdateKpiSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return RoleAccess::canAccessSettingsMotivation($this->user());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'bonus_multiplier' => ['required', 'numeric', 'min:0', 'max:100'],
            'insurance_multiplier' => ['required', 'numeric', 'min:0', 'max:100'],
            'default_manager_margin_share_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'default_manager_margin_share_percent.required' => 'Укажите долю маржи менеджера по умолчанию.',
            'default_manager_margin_share_percent.min' => 'Доля маржи не может быть меньше 0%.',
            'default_manager_margin_share_percent.max' => 'Доля маржи не может быть больше 100%.',
        ];
    }
}
