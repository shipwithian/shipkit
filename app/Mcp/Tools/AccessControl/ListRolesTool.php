<?php

namespace App\Mcp\Tools\AccessControl;

use App\Concerns\AccessControlValidationRules;
use App\Models\Role;
use App\Queries\AccessControl\RoleListQuery;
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

#[Name('list_roles')]
#[Title('List roles')]
#[Description('List the roles, 25 to a page, with how many permissions and users each has. Optionally filter by search text. Requires permission to view roles.')]
#[IsReadOnly]
#[IsIdempotent]
class ListRolesTool extends Tool
{
    use AccessControlValidationRules;

    public function handle(Request $request, RoleListQuery $roleList): Response|ResponseFactory
    {
        Gate::forUser($request->user())->authorize('viewAny', Role::class);

        /** @var array{page?: int|null, search?: string|null} $validated */
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'search' => $this->listSearchRules(),
        ], [
            'page.*' => 'Send page as a whole number from 1, such as 2 for the second page.',
            'search.*' => 'Send search as text up to 100 characters, such as "editor".',
        ]);

        $search = isset($validated['search']) ? trim($validated['search']) : '';
        $roles = $roleList->handle(
            search: $search === '' ? null : $search,
            page: $validated['page'] ?? 1,
        );

        return Response::structured([
            'roles' => array_values(array_map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'is_protected' => $role->is_protected,
                'permissions_count' => $role->permissions_count,
                'users_count' => $role->users_count,
            ], $roles->items())),
            'pagination' => [
                'current_page' => $roles->currentPage(),
                'last_page' => $roles->lastPage(),
                'total' => $roles->total(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer()->description('Which page of 25 roles to list, from 1. Defaults to the first page.'),
            'search' => $schema->string()->description('Optional text matching a role name.'),
        ];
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
                'is_protected' => $schema->boolean()->description('A system role that cannot be renamed or deleted.')->required(),
                'permissions_count' => $schema->integer()->required(),
                'users_count' => $schema->integer()->required(),
            ]))->required(),
            'pagination' => $schema->object([
                'current_page' => $schema->integer()->required(),
                'last_page' => $schema->integer()->required(),
                'total' => $schema->integer()->required(),
            ])->description('Which page this is, and how many there are. Ask for the next with page.')->required(),
        ];
    }
}
