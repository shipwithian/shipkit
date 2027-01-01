<?php

namespace App\Mcp\Tools\AccessControl;

use App\Models\Role;
use App\Models\User;
use App\Queries\AccessControl\AssignableRoleListQuery;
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

#[Name('list_assignable_roles')]
#[Title('List assignable roles')]
#[Description('List every role by id and name, to choose roles for add_member, create_invite_link, and sync_user_roles, which refuse a role holding a permission the user lacks. Requires permission to manage users or assign roles.')]
#[IsReadOnly]
#[IsIdempotent]
class ListAssignableRolesTool extends Tool
{
    public function handle(Request $request, AssignableRoleListQuery $assignableRoles): Response|ResponseFactory
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', User::class);

        return Response::structured([
            'roles' => array_values($assignableRoles->handle()->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
            ])->all()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'roles' => $schema->array()->items($schema->object([
                'id' => $schema->string()->format('uuid')->required(),
                'name' => $schema->string()->required(),
            ]))->required(),
        ];
    }
}
