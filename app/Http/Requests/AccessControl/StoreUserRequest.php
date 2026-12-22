<?php

namespace App\Http\Requests\AccessControl;

use App\Concerns\AccessControlValidationRules;
use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreUserRequest extends FormRequest
{
    use AccessControlValidationRules, ProfileValidationRules;

    /**
     * Sign-in lowercases the email typed there, so the saved one is lowercase too.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => Str::lower($this->string('email')->toString())]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules(),
            'role' => $this->roleIdRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => __('Someone with this email already has an account.'),
        ];
    }
}
