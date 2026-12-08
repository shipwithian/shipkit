---
paths:
    - 'app/Actions/AccessControl/**'
    - 'app/Queries/AccessControl/**'
    - 'app/Models/Role.php'
    - 'app/Models/Permission.php'
    - 'app/Models/RoleAssignment.php'
    - 'app/Models/RolePermission.php'
    - 'app/Policies/RolePolicy.php'
    - 'app/Policies/PermissionPolicy.php'
    - 'app/Mcp/Tools/AccessControl/**'
---

# Access Control

## Vocabulary

- **Role**: a named set of permissions assigned to users (`Models\Role`, extends Spatie).
- **Permission**: a named ability checked by policies through `$user->can()` (`Models\Permission`, extends Spatie).
- **Protected record**: a role, permission, or user with `is_protected = true`. Only `ShipKit\Core\AccessControl\BootstrapAccessControlAction` (in `shipkit-core`, called by `AccessControlSeeder`) creates one, and the marker never changes afterwards.
- **System permission**: a `ShipKit\Core\AccessControl\SystemPermission` case required to administer access control. `shipkit-core` owns the list.
- **Assignable permission**: a permission that may be synced onto a role.
- **Super admin**: a user holding the `super-admin` role (`ShipKit\Core\AccessControl\SystemRole::SuperAdmin`).
- **Assign roles**: give a user exactly a set of roles (`SyncUserRolesAction`), gated by the `assign roles` system permission.
- **Role permission** and **role assignment**: the pivot rows that give a role a permission (`Models\RolePermission`) and a user a role (`Models\RoleAssignment`). They carry the relationship guards.

## Invariants

Model rules run from each model's `guardCreate()`/`guardUpdate()`/`guardDelete()` through `GuardsInvariants`, so they hold for every caller.

| Rule                                                                                        | Enforced by                                                                                                                                | Exception                                                            |
| ------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------- |
| The protected marker never changes after creation, in either direction                      | `Role::ensureProtectionIsUnchanged()`, `Permission::ensureProtectionIsUnchanged()`, `User::ensureProtectionIsUnchanged()`                  | `ProtectionMarkerCannotBeChanged`                                    |
| Only bootstrap creates a protected record; a system record that exists unprotected stops it | `BootstrapAccessControlAction` in `shipkit-core`; `vendor/shipwithian/shipkit-core/tests/ProtectedMarkerTest.php` refuses any other writer | `SystemRecordIsNotProtected`                                         |
| A protected role or permission cannot be renamed                                            | `Role::ensureCanBeRenamedTo()`, `Permission::ensureCanBeRenamedTo()`                                                                       | `ProtectedRoleCannotBeRenamed`, `ProtectedPermissionCannotBeRenamed` |
| A protected role or permission cannot be deleted                                            | `Role::ensureCanBeDeleted()`, `Permission::ensureCanBeDeleted()`                                                                           | `ProtectedRoleCannotBeDeleted`, `ProtectedPermissionCannotBeDeleted` |
| A role assigned to users cannot be deleted                                                  | `Role::ensureCanBeDeleted()`                                                                                                               | `RoleIsInUse`                                                        |
| A permission assigned to roles or users cannot be deleted                                   | `Permission::ensureCanBeDeleted()`                                                                                                         | `PermissionIsInUse`                                                  |
| A protected role always keeps every protected permission                                    | `RolePermission::ensureCanBeDeleted()` on every detach, revoke, and sync                                                                   | `ProtectedPermissionCannotBeRemoved`                                 |
| The last super admin cannot lose the role or be deleted                                     | `RoleAssignment::ensureCanBeDeleted()`, `User::ensureCanBeDeleted()`, both via `Role::ensureCanLoseHolder()`                               | `LastSuperAdminCannotBeRemoved`                                      |
| An actor adds or removes only roles whose every permission they hold                        | `SyncUserRolesAction`, before it writes; roles the change leaves untouched are not checked, and a holder of `assign permissions` is exempt | `RoleExceedsActorPermissions`                                        |

Relationship rules sit on the pivot models, which `Role::permissions()`, `Permission::roles()`, `Role::users()`, and `User::roles()` attach through. `SyncRolePermissionsAction` adds a protected role's protected permissions back before syncing so the UI never trips the guard.

Use the fixed `web` guard for all roles and permissions.

## Gotchas

- `syncPermissions()` and `syncRoles()` detach everything first, so they throw for a protected role or the sole super admin even when the same records are re-attached. Sync the difference with `permissions()->sync($ids)` or `roles()->sync($ids)`, as `SyncRolePermissionsAction` does.
- `Role` and `Permission` extend Spatie models, which accept mass assignment of every column. Accept only validated fields from a Form Request when creating or updating them.

## Requirements for features built on access control

- **Privilege escalation.** A feature that lets someone assign roles must not let them grant permissions they do not hold themselves (for example by granting `super-admin` to themselves). Assign roles through `SyncUserRolesAction`, which refuses to add or remove a role holding a permission the actor lacks; do not call `assignRole()`, `syncRoles()`, or `roles()->sync()` from a feature. An actor who holds `assign permissions` is exempt, because they can already put any permission on their own role; that makes `assign permissions` a root-level permission, so grant it only to people trusted with all access. The exemption is by permission, not by the `super-admin` name: a super admin assigns any role because `super-admin` holds `assign permissions`.
- **Concurrency.** A guard that counts what remains ("another super admin exists") locks those rows with `lockForUpdate()`; `GuardsInvariants` runs the guard and the write in one transaction so the lock holds. The evidence is the `concurrency` group, `tests/Feature/AccessControl/LastSuperAdminConcurrencyTest.php`, which CI runs on MySQL and Postgres: one connection removes a super admin and holds the lock, the other must time out removing the second, and after the first commits the guard refuses the second. It covers losing the role and deleting the user, and fails when the lock is removed. SQLite ignores `FOR UPDATE`, so the default suite excludes the group.

## Actions and Queries

- Actions: `CreateRoleAction`, `UpdateRoleAction`, `DeleteRoleAction`, `CreatePermissionAction`, `UpdatePermissionAction`, `DeletePermissionAction`, `SyncRolePermissionsAction`, `SyncUserRolesAction`.
- Queries: `RoleListQuery`, `PermissionListQuery`, `AssignableRoleListQuery`, `AssignablePermissionListQuery`, `UserRoleListQuery`.
- MCP tools: `ListRolesTool` (`list_roles`, read-only, authorized by `RolePolicy::viewAny`; takes an optional `page` and returns 25 roles with `pagination`: `current_page`, `last_page`, `total`).
- Exceptions: `ProtectedRoleCannotBeRenamed`, `ProtectedRoleCannotBeDeleted`, `ProtectedPermissionCannotBeRenamed`, `ProtectedPermissionCannotBeDeleted`, `ProtectedPermissionCannotBeRemoved`, `ProtectionMarkerCannotBeChanged`, `RoleIsInUse`, `PermissionIsInUse`, `LastSuperAdminCannotBeRemoved`, `RoleExceedsActorPermissions`.
- From `shipkit-core`, not this app: `BootstrapAccessControlAction`, `SystemRecordIsNotProtected`, `SystemPermission`, and `SystemRole` (`ShipKit\Core\AccessControl`). A change to them is a `shipkit-core` change, and a rename or retirement of an existing system record ships as a versioned data migration in `shipkit-core`.
