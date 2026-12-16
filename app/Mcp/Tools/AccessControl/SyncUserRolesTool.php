<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\SyncUserRolesAction;
use App\Concerns\AccessControlValidationRules;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Mcp\Support\ConsequentialActionConfirmation;
use App\Models\Role;
use App\Models\User;
use App\Queries\AccessControl\UserFindQuery;
use App\Support\Channel;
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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('sync_user_roles')]
#[Title('Sync user roles')]
#[Description('Replace a user\'s assigned roles with the given role_ids. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to assign roles.')]
#[IsDestructive]
#[IsIdempotent]
class SyncUserRolesTool extends Tool
{
    use AccessControlValidationRules, ReportsDomainExceptions;

    public function handle(
        Request $request,
        UserFindQuery $findUser,
        SyncUserRolesAction $syncUserRoles,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('assignToUsers', Role::class);

        /** @var array{user_id: int, role_ids: array<int, int>} $validated */
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            ...$this->roleIdListRules('role_ids'),
        ], [
            'user_id.*' => 'Send user_id as a whole number from 1, such as 2 from list_users.',
            'role_ids.present' => 'Send role_ids as a list of role ids, for example [1, 2] or [] to remove all roles.',
            'role_ids.array' => 'Send role_ids as a list of role ids, for example [1, 2].',
            'role_ids.*.integer' => 'Each entry in role_ids must be a numeric role id from list_roles.',
            'role_ids.*.distinct' => 'Do not repeat the same role id in role_ids.',
            'role_ids.*.exists' => 'One or more role_ids do not exist. Call list_roles to see valid role ids.',
        ]);

        $target = $findUser->handle($validated['user_id']);

        if ($target === null) {
            return Response::error('No user with that id was found. Call list_users to see available user ids.');
        }

        $roleIds = array_values(array_map('intval', $validated['role_ids']));
        $arguments = ['user_id' => $target->id, 'role_ids' => $roleIds];

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            $arguments,
            fn (): string => $roleIds === []
                ? "Remove all roles from {$target->name} ({$target->email})."
                : "Set roles for {$target->name} ({$target->email}) to role ids [".implode(', ', $roleIds).'].',
            function () use ($user, $target, $roleIds, $syncUserRoles, $channel): array {
                $syncUserRoles->handle($user, $target, $roleIds, $channel);
                $target->load('roles:id,name');

                return [
                    'user_id' => $target->id,
                    'user_name' => $target->name,
                    'roles' => array_values($target->roles->map(fn (Model $role): array => [
                        'id' => (int) $role->getKey(),
                        'name' => (string) $role->getAttribute('name'),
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
            'user_id' => $schema->integer()->description('The numeric id of the user to update, from list_users.')->required(),
            'role_ids' => $schema->array()->items($schema->integer())->description('The complete list of role ids from list_roles the user should hold.')->required(),
            'confirmation_token' => $schema->string()->description('The confirmation_token from the summary, sent only after the user agrees.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'user_id' => $schema->integer(),
            'user_name' => $schema->string(),
            'roles' => $schema->array()->items($schema->object([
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
