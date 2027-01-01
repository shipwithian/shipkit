<?php

use App\Models\Role;

/**
 * The pages for roles, permissions, and members.
 */
return [
    'permissions/index' => fn (): string => pageAs(route('permissions.index')),
    'roles/index' => fn (): string => pageAs(route('roles.index')),
    'roles/permissions' => fn (): string => pageAs(route('roles.permissions.edit', Role::create(['name' => 'editor', 'guard_name' => 'web']))),
    'users/index' => fn (): string => pageAs(route('users.index')),
];
