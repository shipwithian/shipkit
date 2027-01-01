---
paths:
    - 'app/Actions/AccessControl/**'
    - 'app/Queries/AccessControl/**'
    - 'app/Models/Role.php'
    - 'app/Models/Permission.php'
    - 'app/Models/RoleAssignment.php'
    - 'app/Models/RolePermission.php'
    - 'app/Models/InviteLink.php'
    - 'app/Policies/RolePolicy.php'
    - 'app/Policies/PermissionPolicy.php'
    - 'app/Policies/InviteLinkPolicy.php'
    - 'app/Mcp/Tools/AccessControl/**'
---

# Access Control

## Vocabulary

- **Role**: a named set of permissions assigned to users (`Models\Role`, extends Spatie).
- **Permission**: a named ability checked by policies through `$user->can()` (`Models\Permission`, extends Spatie).
- **Protected record**: a role, permission, or user with `is_protected = true`. Only `App\Actions\AccessControl\BootstrapAccessControlAction` (called by `AccessControlSeeder`) creates one, and the marker never changes afterwards.
- **System permission**: a `App\Enums\SystemPermission` case required to administer access control. `tests/ShipKit/BootstrapAccessControlActionTest.php` pins the list.
- **Assignable permission**: a permission that may be synced onto a role.
- **Super admin**: a user holding the `super-admin` role (`App\Enums\SystemRole::SuperAdmin`).
- **Assign roles**: give a user exactly a set of roles (`SyncUserRolesAction`), gated by the `assign roles` system permission.
- **Add a member**: create someone's account with one role and email them a link to set their own password (`AddMemberAction`), gated by `App\Enums\UserPermission::ManageUsersResource`, an ordinary permission seeded by `UserPermissionSeeder`.
- **Invite link**: a link that lets new people create their own account with a role chosen in advance (`Models\InviteLink`). It is **active** until it is revoked, expires, reaches its sign-up limit, or loses its role (`App\Enums\InviteLinkStatus`). It works whether or not public registration is on. `InviteLink::prunable()` deletes it 90 days after it expires, is revoked, or reaches its limit. Losing its role does not count, because the database records no date for that.
- **Role permission** and **role assignment**: the pivot rows that give a role a permission (`Models\RolePermission`) and a user a role (`Models\RoleAssignment`). They carry the relationship guards.

## Invariants

Model rules run from each model's `guardCreate()`/`guardUpdate()`/`guardDelete()` through `GuardsInvariants`, so they hold for every caller.

| Rule                                                                                        | Enforced by                                                                                                                                                                                                                                                                                          | Exception                                                            |
| ------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| The protected marker never changes after creation, in either direction                      | `Role::ensureProtectionIsUnchanged()`, `Permission::ensureProtectionIsUnchanged()`, `User::ensureProtectionIsUnchanged()`                                                                                                                                                                            | `ProtectionMarkerCannotBeChanged`                                    |
| Only bootstrap creates a protected record; a system record that exists unprotected stops it | `BootstrapAccessControlAction`; `tests/ShipKit/ProtectedMarkerTest.php` refuses any other writer                                                                                                                                                                                                     | `SystemRecordIsNotProtected`                                         |
| A protected role or permission cannot be renamed                                            | `Role::ensureCanBeRenamedTo()`, `Permission::ensureCanBeRenamedTo()`                                                                                                                                                                                                                                 | `ProtectedRoleCannotBeRenamed`, `ProtectedPermissionCannotBeRenamed` |
| A protected role or permission cannot be deleted                                            | `Role::ensureCanBeDeleted()`, `Permission::ensureCanBeDeleted()`                                                                                                                                                                                                                                     | `ProtectedRoleCannotBeDeleted`, `ProtectedPermissionCannotBeDeleted` |
| A role assigned to users cannot be deleted                                                  | `Role::ensureCanBeDeleted()`                                                                                                                                                                                                                                                                         | `RoleIsInUse`                                                        |
| A permission assigned to roles or users cannot be deleted                                   | `Permission::ensureCanBeDeleted()`                                                                                                                                                                                                                                                                   | `PermissionIsInUse`                                                  |
| A protected role always keeps every protected permission                                    | `RolePermission::ensureCanBeDeleted()` on every detach, revoke, and sync                                                                                                                                                                                                                             | `ProtectedPermissionCannotBeRemoved`                                 |
| The last super admin cannot lose the role or be deleted                                     | `RoleAssignment::ensureCanBeDeleted()`, `User::ensureCanBeDeleted()`, both via `Role::ensureCanLoseHolder()`                                                                                                                                                                                         | `LastSuperAdminCannotBeRemoved`                                      |
| An actor adds or removes only roles whose every permission they hold                        | `Role::ensureCanBeAssignedBy()`, through `Role::ensureAssignableBy()` in `SyncUserRolesAction` (only for the roles that change), `AddMemberAction` through it, and `CreateInviteLinkAction`; `User::ensureRolesCanBeSetBy()` picks out the changed roles; a holder of `assign permissions` is exempt | `RoleExceedsActorPermissions`                                        |
| A revoked invite link stays revoked                                                         | `InviteLink::ensureCanBeRevoked()`, `InviteLink::ensureRevocationIsPermanent()`                                                                                                                                                                                                                      | `InviteLinkAlreadyRevoked`                                           |
| Only an active invite link accepts a sign-up, and never more than its limit                 | `InviteLink::ensureCanAcceptUse()`; `AcceptInviteLinkAction` locks the link first                                                                                                                                                                                                                    | `InviteLinkCannotBeUsed`                                             |

Relationship rules sit on the pivot models, which `Role::permissions()`, `Permission::roles()`, `Role::users()`, and `User::roles()` attach through. `SyncRolePermissionsAction` adds a protected role's protected permissions back before syncing, through `Role::permissionIdsAfterSyncing()`, so the UI never trips the guard.

An MCP tool asks the same `ensure...()` method before it asks for confirmation, and `User::ensureSuperAdminRemains()` for the last super admin, which the pivot guard enforces.

Use the fixed `web` guard for all roles and permissions.

## Gotchas

- `syncPermissions()` and `syncRoles()` detach everything first, so they throw for a protected role or the sole super admin even when the same records are re-attached. Sync the difference with `permissions()->sync($ids)` or `roles()->sync($ids)`, as `SyncRolePermissionsAction` does.
- `Role` and `Permission` extend Spatie models, which accept mass assignment of every column. Accept only validated fields from a Form Request when creating or updating them.

## Requirements for features built on access control

- **Privilege escalation.** A feature that lets someone assign roles must not let them grant permissions they do not hold themselves (for example by granting `super-admin` to themselves). Assign roles through `SyncUserRolesAction`, which refuses to add or remove a role holding a permission the actor lacks; do not call `assignRole()`, `syncRoles()`, or `roles()->sync()` from a feature. `AcceptInviteLinkAction` is the one exception: nobody is signed in, and whoever created the link was checked then. An actor who holds `assign permissions` is exempt, because they can already put any permission on their own role; that makes `assign permissions` a root-level permission, so grant it only to people trusted with all access. The exemption is by permission, not by the `super-admin` name: a super admin assigns any role because `super-admin` holds `assign permissions`.
- **An invite's address is worth its role.** Whoever sees it can open it and sign up. Show it only through `InviteLinkPolicy::viewUrl`, to someone who could assign that role; the page leaves it out otherwise, `list_invite_links` never returns it, and its page carries the `KeepLinkPrivate` headers and the `invite-accept` limit.
- **Concurrency.** A guard that counts what remains ("another super admin exists") locks those rows with `lockForUpdate()`; `GuardsInvariants` runs the guard and the write in one transaction so the lock holds. The evidence is the `concurrency` group, `tests/Feature/AccessControl/LastSuperAdminConcurrencyTest.php`, which CI runs on Postgres: one connection removes a super admin and holds the lock, the other must time out removing the second, and after the first commits the guard refuses the second. `InviteLinkConcurrencyTest` proves the same for the last sign-up of an invite link. The first covers losing the role and deleting the user, and both fail when the lock is removed. SQLite ignores `FOR UPDATE`, so the default suite excludes the group.

## Actions and Queries

- Actions: `CreateRoleAction`, `UpdateRoleAction`, `DeleteRoleAction`, `CreatePermissionAction`, `UpdatePermissionAction`, `DeletePermissionAction`, `SyncRolePermissionsAction`, `SyncUserRolesAction`, `AddMemberAction`, `CreateInviteLinkAction`, `RevokeInviteLinkAction`, `AcceptInviteLinkAction`.
- Queries: `RoleListQuery`, `RoleFindQuery`, `PermissionListQuery`, `PermissionFindQuery`, `AssignableRoleListQuery`, `AssignablePermissionListQuery`, `UserRoleListQuery`, `UserFindQuery`, `InviteLinkListQuery`, `InviteLinkFindQuery`, `ActiveInviteLinkQuery`.
- MCP tools, each authorized by the same policy ability as its web page and validated with `App\Concerns\AccessControlValidationRules`, the rules the Form Requests use. Every Action and Query here has one except the invite link sign-up and the bootstrap, which have no signed-in user (`shipkit.architecture.without_mcp_tool`):
    - Read-only, 25 to a page with `pagination` (`current_page`, `last_page`, `total`): `ListRolesTool` (`list_roles`, `RolePolicy::viewAny`), `ListUsersTool` (`list_users`, `UserPolicy::viewAny`; optional `search` and `role_id`), `ListPermissionsTool` (`list_permissions`, `PermissionPolicy::viewAny`; optional `search`).
    - Read-only, one record or a whole short list: `GetRoleTool` (`get_role`, `RolePolicy::assignPermissions`; the role, the permissions it holds, and the assignable ones, as the web permission editor shows them), `ListAssignableRolesTool` (`list_assignable_roles`, `UserPolicy::viewAny`; every role's id and name, as the users page offers them).
    - Read-only, up to 50, working links first: `ListInviteLinksTool` (`list_invite_links`, `InviteLinkPolicy::viewAny`).
    - Harmless writes, `#[IsDestructive(false)]`: `CreateRoleTool` (`create_role`), `CreatePermissionTool` (`create_permission`).
    - Confirmed through `ConsequentialActionConfirmation`: `DeleteRoleTool` (`delete_role`), `SyncUserRolesTool` (`sync_user_roles`), `SyncRolePermissionsTool` (`sync_role_permissions`), `CreateInviteLinkTool` (`create_invite_link`, returns the address once), `RevokeInviteLinkTool` (`revoke_invite_link`), `UpdateRoleTool` (`update_role`), `UpdatePermissionTool` (`update_permission`), `DeletePermissionTool` (`delete_permission`), `AddMemberTool` (`add_member`, which emails someone).
- Exceptions: `ProtectedRoleCannotBeRenamed`, `ProtectedRoleCannotBeDeleted`, `ProtectedPermissionCannotBeRenamed`, `ProtectedPermissionCannotBeDeleted`, `ProtectedPermissionCannotBeRemoved`, `ProtectionMarkerCannotBeChanged`, `RoleIsInUse`, `PermissionIsInUse`, `LastSuperAdminCannotBeRemoved`, `RoleExceedsActorPermissions`, `InviteLinkAlreadyRevoked`, `InviteLinkCannotBeUsed`.
- System records: `BootstrapAccessControlAction`, `SystemRecordIsNotProtected`, `SystemPermission`, and `SystemRole` (`App\Enums`). A rename or retirement of an existing system record ships with a data migration.
