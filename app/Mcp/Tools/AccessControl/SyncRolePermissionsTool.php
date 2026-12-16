<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\SyncRolePermissionsAction;
use App\Concerns\AccessControlValidationRules;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Mcp\Support\ConsequentialActionConfirmation;
use App\Models\Role;
use App\Queries\AccessControl\RoleFindQuery;
use App\Support\Channel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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
#[Description('Replace a role\'s assigned permissions with the given permission_ids (a protected role always keeps its protected permissions). Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to assign permissions.')]
#[IsDestructive]
#[IsIdempotent]
class SyncRolePermissionsTool extends Tool
{
    use AccessControlValidationRules, ReportsDomainExceptions;

    public function handle(
        Request $request,
        RoleFindQuery $findRole,
        SyncRolePermissionsAction $syncRolePermissions,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Role::class);

        /** @var array{role_id: int, permission_ids: array<int, int>} $validated */
        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'min:1'],
            ...$this->permissionIdListRules('permission_ids'),
        ], [
            'role_id.*' => 'Send role_id as a whole number from 1, such as 2 from list_roles.',
            'permission_ids.present' => 'Send permission_ids as a list of permission ids, for example [1, 2] or [].',
            'permission_ids.array' => 'Send permission_ids as a list of permission ids, for example [1, 2].',
            'permission_ids.*.integer' => 'Each entry in permission_ids must be a numeric permission id from list_permissions.',
            'permission_ids.*.distinct' => 'Do not repeat the same permission id in permission_ids.',
            'permission_ids.*.exists' => 'One or more permission_ids do not exist. Call list_permissions to see valid permission ids.',
        ]);

        $role = $findRole->handle($validated['role_id']);

        if ($role === null) {
            return Response::error('No role with that id was found. Call list_roles to see available role ids.');
        }

        Gate::forUser($user)->authorize('assignPermissions', $role);

        $permissionIds = array_values(array_map('intval', $validated['permission_ids']));
        $arguments = ['role_id' => $role->id, 'permission_ids' => $permissionIds];

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            $arguments,
            fn (): string => 'Sync '.count($permissionIds)." permission(s) onto role \"{$role->name}\" (id {$role->id}).",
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
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'role_id' => $schema->integer()->description('The numeric id of the role to update, from list_roles.')->required(),
            'permission_ids' => $schema->array()->items($schema->integer())->description('The complete list of permission ids from list_permissions the role should hold.')->required(),
            'confirmation_token' => $schema->string()->description('The confirmation_token from the summary, sent only after the user agrees.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'role_id' => $schema->integer(),
            'role_name' => $schema->string(),
            'permissions' => $schema->array()->items($schema->object([
                'id' => $schema->integer()->required(),
                'name' => $schema->string()->required(),
            ])),
            'confirmed' => $schema->boolean()->required(),
            'summary' => $schema->string(),
            'confirmation_token' => $schema->string(),
            'expires_in_minutes' => $schema->integer(),
        ];
    }
}
