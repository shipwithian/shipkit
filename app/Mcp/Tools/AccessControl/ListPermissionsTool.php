<?php

namespace App\Mcp\Tools\AccessControl;

use App\Concerns\AccessControlValidationRules;
use App\Models\Permission;
use App\Queries\AccessControl\PermissionListQuery;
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

#[Name('list_permissions')]
#[Title('List permissions')]
#[Description('List permissions, 25 to a page, with how many roles and users hold each. Optionally filter by search text. Requires permission to manage permissions.')]
#[IsReadOnly]
#[IsIdempotent]
class ListPermissionsTool extends Tool
{
    use AccessControlValidationRules;

    public function handle(Request $request, PermissionListQuery $permissionList): Response|ResponseFactory
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Permission::class);

        /** @var array{page?: int|null, search?: string|null} $validated */
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'search' => $this->listSearchRules(),
        ], [
            'page.*' => 'Send page as a whole number from 1, such as 2 for the second page.',
            'search.*' => 'Send search as text up to 100 characters, such as "projects".',
        ]);

        $search = isset($validated['search']) ? trim($validated['search']) : '';
        $permissions = $permissionList->handle(
            search: $search === '' ? null : $search,
            page: $validated['page'] ?? 1,
        );

        return Response::structured([
            'permissions' => array_values(array_map(fn (Permission $permission): array => [
                'id' => $permission->id,
                'name' => $permission->name,
                'is_protected' => $permission->is_protected,
                'roles_count' => $permission->roles_count,
                'users_count' => $permission->users_count,
            ], $permissions->items())),
            'pagination' => [
                'current_page' => $permissions->currentPage(),
                'last_page' => $permissions->lastPage(),
                'total' => $permissions->total(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer()->description('Which page of 25 permissions to list, from 1. Defaults to 1.'),
            'search' => $schema->string()->description('Optional text matching a permission name.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'permissions' => $schema->array()->items($schema->object([
                'id' => $schema->string()->format('uuid')->required(),
                'name' => $schema->string()->required(),
                'is_protected' => $schema->boolean()->description('A system permission that cannot be renamed or deleted.')->required(),
                'roles_count' => $schema->integer()->required(),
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
