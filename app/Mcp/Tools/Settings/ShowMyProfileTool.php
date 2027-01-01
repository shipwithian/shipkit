<?php

namespace App\Mcp\Tools\Settings;

use App\Mcp\Support\ProfileFields;
use App\Models\User;
use App\Support\Mcp\AllowsUnverifiedEmail;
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

#[Name('show_my_profile')]
#[Title('Show my profile')]
#[Description('Show the signed-in user\'s profile: name, email, whether the email is verified, and the roles and permissions they hold, which decide what the other tools allow.')]
#[IsReadOnly]
#[IsIdempotent]
#[AllowsUnverifiedEmail]
class ShowMyProfileTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        /** @var User $user */
        $user = $request->user();

        Gate::forUser($user)->authorize('view', $user);

        $user->loadMissing(['permissions', 'roles.permissions']);

        return Response::structured([
            ...ProfileFields::from($user),
            'roles' => array_values($user->roles->pluck('name')->sort()->all()),
            'permissions' => array_values($user->getAllPermissions()->pluck('name')->all()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            ...ProfileFields::schema($schema),
            'roles' => $schema->array()->items($schema->string())->description('The names of the roles the user holds.')->required(),
            'permissions' => $schema->array()->items($schema->string())->description('Every permission the user holds, directly or through a role, as /api/v1/user returns them.')->required(),
        ];
    }
}
