<?php

namespace App\Actions\AccessControl;

use App\Exceptions\ProtectedPermissionCannotBeRenamed;
use App\Models\Permission;
use App\Support\Channel;

class UpdatePermissionAction
{
    /**
     * @throws ProtectedPermissionCannotBeRenamed
     */
    public function handle(Permission $permission, string $name, Channel $channel): Permission
    {
        $permission->update(['name' => $name]);

        $channel->logInfo('Permission renamed', [
            'permission_id' => $permission->id,
            'permission_name' => $permission->name,
        ]);

        return $permission;
    }
}
