<?php

namespace App\Http\Requests\AccessControl;

/**
 * The users page's search box and role filter.
 */
class UserListRequest extends ListRequest
{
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

    public function roleId(): ?int
    {
        return $this->filled('role') ? $this->integer('role') : null;
    }
}
