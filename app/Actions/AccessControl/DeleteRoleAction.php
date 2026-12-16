<?php

namespace App\Actions\AccessControl;

use App\Exceptions\ProtectedRoleCannotBeDeleted;
use App\Exceptions\RoleIsInUse;
use App\Models\Role;
use App\Support\Channel;

class DeleteRoleAction
{
    /**
     * @throws ProtectedRoleCannotBeDeleted
     * @throws RoleIsInUse
     */
    public function handle(Role $role, Channel $channel): void
    {
        $role->delete();

        $channel->logInfo('Role deleted', [
            'role_id' => $role->id,
            'role_name' => $role->name,
        ]);
    }
}
