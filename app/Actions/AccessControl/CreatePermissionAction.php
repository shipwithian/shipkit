<?php

namespace App\Actions\AccessControl;

use App\Models\Permission;
use App\Support\Channel;

class CreatePermissionAction
{
    public function handle(string $name, Channel $channel): Permission
    {
        $permission = Permission::query()->create(['name' => $name, 'guard_name' => 'web']);

        $channel->logInfo('Permission created', [
            'permission_id' => $permission->id,
            'permission_name' => $permission->name,
        ]);

        return $permission;
    }
}
