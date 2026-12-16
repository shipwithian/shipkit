<?php

namespace App\Actions\AccessControl;

use App\Models\Role;
use App\Support\Channel;

class CreateRoleAction
{
    public function handle(string $name, Channel $channel): Role
    {
        $role = Role::query()->create(['name' => $name, 'guard_name' => 'web']);

        $channel->logInfo('Role created', [
            'role_id' => $role->id,
            'role_name' => $role->name,
        ]);

        return $role;
    }
}
