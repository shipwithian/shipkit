<?php

namespace App\Mcp\Tools\AccessControl;

use App\Models\Permission;
use App\Models\Role;
use App\Queries\AccessControl\AssignablePermissionListQuery;
use App\Queries\AccessControl\RoleFindQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Spatie\Permission\Models\Permission as SpatiePermission;

#[Name('get_role')]
#[Title('Get role')]
#[Description('Show one role with the permissions it holds and every permission that can be assigned to it. Call it before sync_role_permissions, which replaces the whole set. Requires permission to assign permissions.')]
#[IsReadOnly]
#[IsIdempotent]
class GetRoleTool extends Tool
{
    public function handle(Request $request, RoleFindQuery $findRole, AssignablePermissionListQuery $assignablePermissions): Response|ResponseFactory
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Role::class);

        /** @var array{role_id: string} $validated */
        $validated = $request->validate([
            'role_id' => ['required', 'uuid'],
        ], [
            'role_id.*' => 'Send role_id as the id of a role from list_roles.',
        ]);

        $role = $findRole->handle($validated['role_id']);

        if ($role === null) {
            return Response::error('No role with that id was found. Call list_roles to see available role ids.');
        }

        Gate::forUser($user)->authorize('assignPermissions', $role);

        return Response::structured([
            'id' => $role->id,
            'name' => $role->name,
            'is_protected' => $role->is_protected,
            'permissions' => array_values($role->permissions->sortBy('name')->map(fn (SpatiePermission $permission): array => [
                'id' => (string) $permission->id,
                'name' => $permission->name,
            ])->all()),
            'assignable_permissions' => array_values($assignablePermissions->handle()->map(fn (Permission $permission): array => [
                'id' => $permission->id,
                'name' => $permission->name,
                'is_protected' => $permission->is_protected,
            ])->all()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'role_id' => $schema->string()->format('uuid')->description('The id of the role to show, from list_roles.')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->format('uuid')->required(),
            'name' => $schema->string()->required(),
            'is_protected' => $schema->boolean()->description('A system role, which always keeps its protected permissions.')->required(),
            'permissions' => $schema->array()->items($schema->object([
                'id' => $schema->string()->format('uuid')->required(),
                'name' => $schema->string()->required(),
            ]))->description('The permissions the role holds now.')->required(),
            'assignable_permissions' => $schema->array()->items($schema->object([
                'id' => $schema->string()->format('uuid')->required(),
                'name' => $schema->string()->required(),
                'is_protected' => $schema->boolean()->required(),
            ]))->description('Every permission sync_role_permissions accepts.')->required(),
        ];
    }
}
