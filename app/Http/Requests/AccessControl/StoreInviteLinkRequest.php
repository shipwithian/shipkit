<?php

namespace App\Http\Requests\AccessControl;

use App\Concerns\AccessControlValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreInviteLinkRequest extends FormRequest
{
    use AccessControlValidationRules;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'label' => $this->filled('label') ? trim($this->string('label')->toString()) : null,
            'expires_in_days' => $this->filled('expires_in_days') ? $this->input('expires_in_days') : null,
            'max_uses' => $this->filled('max_uses') ? $this->input('max_uses') : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => $this->roleIdRules(),
            ...$this->inviteLinkRules(),
        ];
    }
}
