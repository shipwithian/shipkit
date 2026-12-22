<?php

namespace App\Enums;

/**
 * The ordinary permissions for managing users, created by `UserPermissionSeeder`. Assigning roles
 * is a `SystemPermission`.
 */
enum UserPermission: string
{
    case ManageUsersResource = 'manage users resource';
}
