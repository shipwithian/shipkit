<?php

namespace App\Http\Requests\AccessControl;

use App\Concerns\AccessControlValidationRules;
use App\Http\Requests\ListRequest;

/**
 * The users page's search box and role filter.
 */
class UserListRequest extends ListRequest
{
    use AccessControlValidationRules;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'role' => $this->roleFilterRules(),
        ];
    }

    public function roleId(): ?string
    {
        return $this->filled('role') ? $this->string('role')->toString() : null;
    }
}
