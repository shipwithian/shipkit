<?php

namespace App\Http\Requests\AccessControl;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class AcceptInviteLinkRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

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
            'password' => $this->passwordRules(),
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

    /**
     * The invite page sends no referrer, so Laravel would fall back to the last page this browser
     * opened, which may be another tab's.
     */
    protected function getRedirectUrl(): string
    {
        return route('invites.show', $this->route('token'));
    }
}
