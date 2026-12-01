<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    /** What a Google-only listener types to confirm deleting their account. */
    public const CONFIRMATION = 'DELETE';

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Google-only accounts have no password to confirm with, so they type the phrase instead.
        if ($this->user()->password === null) {
            return ['confirmation' => ['required', 'string', Rule::in([self::CONFIRMATION])]];
        }

        return [
            'password' => $this->currentPasswordRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['confirmation.*' => __('Type :phrase to confirm.', ['phrase' => self::CONFIRMATION])];
    }
}
