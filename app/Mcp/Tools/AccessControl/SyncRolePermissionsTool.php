<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\SyncRolePermissionsAction;
use App\Concerns\AccessControlValidationRules;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Mcp\Support\ConsequentialActionConfirmation;
use App\Models\Permission;
use App\Models\Role;
use App\Queries\AccessControl\AssignablePermissionListQuery;
use App\Queries\AccessControl\RoleFindQuery;
use App\Support\Channel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Spatie\Permission\Models\Permission as SpatiePermission;

#[Name('sync_role_permissions')]
#[Title('Sync role permissions')]
#[Description('Replace a role\'s assigned permissions with the given permission_ids (a protected role always keeps its protected permissions). Read the role and the assignable permission ids with get_role first. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to assign permissions.')]
#[IsDestructive]
#[IsIdempotent]
class SyncRolePermissionsTool extends Tool
{
    use AccessControlValidationRules, ReportsDomainExceptions;

    public function handle(
        Request $request,
        RoleFindQuery $findRole,
        AssignablePermissionListQuery $assignablePermissions,
        SyncRolePermissionsAction $syncRolePermissions,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Role::class);

        /** @var array{role_id: string, permission_ids: array<int, string>} $validated */
        $validated = $request->validate([
            'role_id' => ['required', 'uuid'],
            ...$this->permissionIdListRules('permission_ids'),
        ], [
            'role_id.*' => 'Send role_id as the id of a role from list_roles.',
            'permission_ids.present' => 'Send permission_ids as a list of permission ids from get_role, or [] to remove them all.',
            'permission_ids.array' => 'Send permission_ids as a list of permission ids from get_role.',
            'permission_ids.*.uuid' => 'Each entry in permission_ids must be a permission id from get_role.',
            'permission_ids.*.distinct' => 'Do not repeat the same permission id in permission_ids.',
            'permission_ids.*.exists' => 'One or more permission_ids do not exist. Call get_role to see valid permission ids.',
        ]);

        $role = $findRole->handle($validated['role_id']);

        if ($role === null) {
            return Response::error('No role with that id was found. Call list_roles to see available role ids.');
        }

        Gate::forUser($user)->authorize('assignPermissions', $role);

        $permissionIds = array_values($validated['permission_ids']);
        $arguments = ['role_id' => $role->id, 'permission_ids' => $permissionIds];

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            $arguments,
            fn (): string => self::summary($role, $permissionIds, $assignablePermissions->handle()),
            function () use ($role, $permissionIds, $syncRolePermissions, $channel): array {
                $syncRolePermissions->handle($role, $permissionIds, $channel);
                $role->load('permissions:id,name');

                return [
                    'role_id' => $role->id,
                    'role_name' => $role->name,
                    'permissions' => array_values($role->permissions->map(fn (SpatiePermission $permission): array => [
                        'id' => $permission->id,
                        'name' => $permission->name,
                    ])->all()),
                ];
            },
        ));
    }

    /**
     * The permissions the change adds and removes, by name, for the user to approve.
     *
     * @param  array<int, string>  $permissionIds
     * @param  Collection<int, Permission>  $assignable
     */
    private static function summary(Role $role, array $permissionIds, Collection $assignable): string
    {
        $names = fn (array $ids): string => $assignable->only($ids)->pluck('name')->sort()->implode(', ');
        $current = array_map(strval(...), $role->permissions->modelKeys());
        $after = $role->permissionIdsAfterSyncing($permissionIds);
        $added = array_diff($after, $current);
        $removed = array_diff($current, $after);
        $kept = array_diff($after, array_map(strtolower(...), $permissionIds));

        $summary = "Change the permissions of role \"{$role->name}\".";

        if ($added !== []) {
            $summary .= " Adds: {$names($added)}.";
        }

        if ($removed !== []) {
            $summary .= " Removes: {$names($removed)}.";
        }

        if ($added === [] && $removed === []) {
            $summary .= ' Nothing is added or removed.';
        }

        if ($kept !== []) {
            $summary .= " A protected role always keeps: {$names($kept)}.";
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'role_id' => $schema->string()->format('uuid')->description('The id of the role to update, from list_roles.')->required(),
            'permission_ids' => $schema->array()->items($schema->string()->format('uuid'))->description('The complete list of permission ids from get_role the role should hold, or [] to remove them all.')->required(),
            'confirmation_token' => $schema->string()->description('The confirmation_token from the summary, sent only after the user agrees.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'role_id' => $schema->string()->format('uuid'),
            'role_name' => $schema->string(),
            'permissions' => $schema->array()->items($schema->object([
                'id' => $schema->string()->format('uuid')->required(),
                'name' => $schema->string()->required(),
            ])),
            'confirmed' => $schema->boolean()->required(),
            'summary' => $schema->string(),
            'confirmation_token' => $schema->string(),
            'expires_in_minutes' => $schema->integer(),
        ];
    }
}
