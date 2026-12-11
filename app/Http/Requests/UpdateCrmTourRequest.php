<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCrmTourRequest extends FormRequest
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
            'dismiss' => ['sometimes', 'boolean'],
            'reset' => ['sometimes', 'boolean'],
        ];
    }

    public function wantsDismiss(): bool
    {
        return (bool) $this->boolean('dismiss');
    }

    public function wantsReset(): bool
    {
        return (bool) $this->boolean('reset');
    }
}
