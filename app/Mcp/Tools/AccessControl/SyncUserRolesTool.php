<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\SyncUserRolesAction;
use App\Concerns\AccessControlValidationRules;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Mcp\Support\ConsequentialActionConfirmation;
use App\Models\Role;
use App\Models\User;
use App\Queries\AccessControl\AssignableRoleListQuery;
use App\Queries\AccessControl\UserFindQuery;
use App\Support\Channel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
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
#[Description('Replace a user\'s assigned roles with the given role_ids, chosen from list_assignable_roles. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to assign roles.')]
#[IsDestructive]
#[IsIdempotent]
class SyncUserRolesTool extends Tool
{
    use AccessControlValidationRules, ReportsDomainExceptions;

    public function handle(
        Request $request,
        UserFindQuery $findUser,
        AssignableRoleListQuery $assignableRoles,
        SyncUserRolesAction $syncUserRoles,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('assignToUsers', Role::class);

        /** @var array{user_id: string, role_ids: array<int, string>} $validated */
        $validated = $request->validate([
            'user_id' => ['required', 'uuid'],
            ...$this->roleIdListRules('role_ids'),
        ], [
            'user_id.*' => 'Send user_id as the id of a user from list_users.',
            'role_ids.present' => 'Send role_ids as a list of role ids from list_assignable_roles, or [] to remove all roles.',
            'role_ids.array' => 'Send role_ids as a list of role ids from list_assignable_roles.',
            'role_ids.*.uuid' => 'Each entry in role_ids must be a role id from list_assignable_roles.',
            'role_ids.*.distinct' => 'Do not repeat the same role id in role_ids.',
            'role_ids.*.exists' => 'One or more role_ids do not exist. Call list_assignable_roles to see valid role ids.',
        ]);

        $target = $findUser->handle($validated['user_id']);

        if ($target === null) {
            return Response::error('No user with that id was found. Call list_users to see available user ids.');
        }

        $roleIds = array_values($validated['role_ids']);
        $arguments = ['user_id' => $target->id, 'role_ids' => $roleIds];

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            $arguments,
            function () use ($user, $target, $roleIds, $assignableRoles): string {
                $target->ensureRolesCanBeSetBy($user, $roleIds);
                $target->ensureSuperAdminRemains($roleIds);

                return self::summary($target, $assignableRoles->handle()->only(array_map(strtolower(...), $roleIds)));
            },
            function () use ($user, $target, $roleIds, $syncUserRoles, $channel): array {
                $syncUserRoles->handle($user, $target, $roleIds, $channel);
                $target->load('roles:id,name');

                return [
                    'user_id' => $target->id,
                    'user_name' => $target->name,
                    'roles' => array_values($target->roles->map(fn (Model $role): array => [
                        'id' => (string) $role->getKey(),
                        'name' => (string) $role->getAttribute('name'),
                    ])->all()),
                ];
            },
        ));
    }

    /**
     * The roles the change gives and takes, by name, for the user to approve.
     *
     * @param  Collection<int, Role>  $roles  the roles the user will hold
     */
    private static function summary(User $target, Collection $roles): string
    {
        // Base collections: an empty Eloquent one stays Eloquent through map(), and cannot diff names.
        $current = $target->roles->toBase()->map(fn (Model $role): string => (string) $role->getAttribute('name'))->sort();
        $desired = $roles->toBase()->map(fn (Role $role): string => $role->name);
        $added = $desired->diff($current);
        $removed = $current->diff($desired);
        $who = "{$target->name} ({$target->email})";

        $summary = $desired->isEmpty()
            ? "Remove every role from {$who}."
            : "Set the roles of {$who} to: {$desired->implode(', ')}.";

        if ($added->isNotEmpty()) {
            $summary .= " Adds: {$added->implode(', ')}.";
        }

        if ($removed->isNotEmpty()) {
            $summary .= " Removes: {$removed->implode(', ')}.";
        }

        if ($added->isEmpty() && $removed->isEmpty()) {
            $summary .= ' Nothing is added or removed.';
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'user_id' => $schema->string()->format('uuid')->description('The id of the user to update, from list_users.')->required(),
            'role_ids' => $schema->array()->items($schema->string()->format('uuid'))->description('The complete list of role ids from list_assignable_roles the user should hold, or [] to remove them all.')->required(),
            'confirmation_token' => $schema->string()->description('The confirmation_token from the summary, sent only after the user agrees.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'user_id' => $schema->string()->format('uuid'),
            'user_name' => $schema->string(),
            'roles' => $schema->array()->items($schema->object([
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
