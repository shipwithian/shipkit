<?php

use App\Models\Role;

/**
 * The pages for roles, permissions, and members.
 */
return [
    'permissions/index' => fn (): string => pageAs(protectedUser(), route('permissions.index')),
    'roles/index' => fn (): string => pageAs(protectedUser(), route('roles.index')),
    'roles/permissions' => fn (): string => pageAs(protectedUser(), route('roles.permissions.edit', Role::create(['name' => 'editor', 'guard_name' => 'web']))),
    'users/index' => fn (): string => pageAs(protectedUser(), route('users.index')),
];
