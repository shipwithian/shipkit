<?php

namespace App\Queries\AccessControl;

use App\Models\Role;

class RoleFindQuery
{
    /**
     * Find one web-guard role by id with its permissions and user count loaded, or null when not found.
     */
    public function handle(string $roleId): ?Role
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name')
            ->withCount('users')
            ->find($roleId);
    }
}
