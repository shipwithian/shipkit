<?php

namespace App\Queries\AccessControl;

use App\Models\Permission;

class PermissionFindQuery
{
    /**
     * Find one web-guard permission by id, or null when not found.
     */
    public function handle(string $permissionId): ?Permission
    {
        return Permission::query()
            ->where('guard_name', 'web')
            ->find($permissionId);
    }
}
