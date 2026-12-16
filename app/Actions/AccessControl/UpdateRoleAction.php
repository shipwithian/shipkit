<?php

namespace App\Actions\AccessControl;

use App\Exceptions\ProtectedRoleCannotBeRenamed;
use App\Models\Role;
use App\Support\Channel;

class UpdateRoleAction
{
    /**
     * @throws ProtectedRoleCannotBeRenamed
     */
    public function handle(Role $role, string $name, Channel $channel): Role
    {
        $role->update(['name' => $name]);

        $channel->logInfo('Role renamed', [
            'role_id' => $role->id,
            'role_name' => $role->name,
        ]);

        return $role;
    }
}
