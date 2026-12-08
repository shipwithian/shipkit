<?php

namespace App\Actions\AccessControl;

use App\Exceptions\ProtectedRoleCannotBeDeleted;
use App\Exceptions\RoleIsInUse;
use App\Models\Role;

class DeleteRoleAction
{
    /**
     * @throws ProtectedRoleCannotBeDeleted
     * @throws RoleIsInUse
     */
    public function handle(Role $role): void
    {
        $role->delete();
    }
}
