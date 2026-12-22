<?php

namespace App\Concerns;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validation rules for roles and permissions, shared by the web Form Requests and the MCP tools.
 */
trait AccessControlValidationRules
{
    /**
     * Get the validation rules for a list's search text.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function listSearchRules(): array
    {
        return ['nullable', 'string', 'max:100'];
    }

    /**
     * Get the validation rules for filtering a list by one web-guard role.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function roleFilterRules(): array
    {
        return ['nullable', 'uuid', Rule::exists((new Role)->getTable(), 'id')->where('guard_name', 'web')];
    }

    /**
     * Get the validation rules for choosing one web-guard role.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function roleIdRules(): array
    {
        return ['required', 'uuid', Rule::exists((new Role)->getTable(), 'id')->where('guard_name', 'web')];
    }

    /**
     * Get the validation rules for an invite link's label, lifetime, and usage limit.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function inviteLinkRules(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:100'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * Get the validation rules for a new role's name.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function roleNameRules(): array
    {
        return [
            'required',
            'string',
            'max:255',
            Rule::unique((new Role)->getTable(), 'name')->where('guard_name', 'web'),
        ];
    }

    /**
     * Get the validation rules for a complete list of web-guard role ids, keyed by the list's field.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function roleIdListRules(string $field): array
    {
        return [
            $field => ['present', 'array'],
            "{$field}.*" => [
                'uuid',
                'distinct',
                Rule::exists((new Role)->getTable(), 'id')->where('guard_name', 'web'),
            ],
        ];
    }

    /**
     * Get the validation rules for a complete list of web-guard permission ids, keyed by the list's field.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function permissionIdListRules(string $field): array
    {
        return [
            $field => ['present', 'array'],
            "{$field}.*" => [
                'uuid',
                'distinct',
                Rule::exists((new Permission)->getTable(), 'id')->where('guard_name', 'web'),
            ],
        ];
    }
}
