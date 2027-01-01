<?php

namespace App\Mcp\Tools\AccessControl;

use App\Concerns\AccessControlValidationRules;
use App\Models\User;
use App\Queries\AccessControl\UserRoleListQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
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

#[Name('list_users')]
#[Title('List users')]
#[Description('List users, 25 to a page, with their email verification state, protected flag, and assigned roles. Optionally filter by search text or role_id. Requires permission to manage users or assign roles.')]
#[IsReadOnly]
#[IsIdempotent]
class ListUsersTool extends Tool
{
    use AccessControlValidationRules;

    public function handle(Request $request, UserRoleListQuery $userList): Response|ResponseFactory
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', User::class);

        /** @var array{page?: int|null, search?: string|null, role_id?: string|null} $validated */
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'search' => $this->listSearchRules(),
            'role_id' => $this->roleFilterRules(),
        ], [
            'page.*' => 'Send page as a whole number from 1, such as 2 for the second page.',
            'search.*' => 'Send search as text up to 100 characters, such as "Ada".',
            'role_id.*' => 'Send role_id as the id of a role from list_assignable_roles.',
        ]);

        $search = isset($validated['search']) ? trim($validated['search']) : '';
        $users = $userList->handle(
            search: $search === '' ? null : $search,
            roleId: $validated['role_id'] ?? null,
            page: $validated['page'] ?? 1,
        );

        return Response::structured([
            'users' => array_values(array_map(fn (User $listed): array => [
                'id' => $listed->id,
                'name' => $listed->name,
                'email' => $listed->email,
                'email_verified' => $listed->email_verified_at !== null,
                'is_protected' => $listed->is_protected,
                'roles' => array_values($listed->roles->map(fn (Model $role): array => [
                    'id' => (string) $role->getKey(),
                    'name' => (string) $role->getAttribute('name'),
                ])->all()),
            ], $users->items())),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer()->description('Which page of 25 users to list, from 1. Defaults to 1.'),
            'search' => $schema->string()->description('Optional text matching a user\'s name or email.'),
            'role_id' => $schema->string()->format('uuid')->description('Optional role id from list_assignable_roles to show only users holding that role.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'users' => $schema->array()->items($schema->object([
                'id' => $schema->string()->format('uuid')->required(),
                'name' => $schema->string()->required(),
                'email' => $schema->string()->required(),
                'email_verified' => $schema->boolean()->required(),
                'is_protected' => $schema->boolean()->required(),
                'roles' => $schema->array()->items($schema->object([
                    'id' => $schema->string()->format('uuid')->required(),
                    'name' => $schema->string()->required(),
                ]))->required(),
            ]))->required(),
            'pagination' => $schema->object([
                'current_page' => $schema->integer()->required(),
                'last_page' => $schema->integer()->required(),
                'total' => $schema->integer()->required(),
            ])->description('Which page this is, and how many there are. Ask for the next with page.')->required(),
        ];
    }
}
