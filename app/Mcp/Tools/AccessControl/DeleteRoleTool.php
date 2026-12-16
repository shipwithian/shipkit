<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\DeleteRoleAction;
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

#[Name('delete_role')]
#[Title('Delete role')]
#[Description('Permanently delete a role that is neither protected nor assigned to any user. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to manage roles.')]
#[IsDestructive]
#[IsIdempotent]
class DeleteRoleTool extends Tool
{
    use ReportsDomainExceptions;

    public function handle(
        Request $request,
        RoleFindQuery $findRole,
        DeleteRoleAction $deleteRole,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Role::class);

        /** @var array{role_id: int} $validated */
        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'min:1'],
        ], [
            'role_id.*' => 'Send role_id as a whole number from 1, such as 3 from list_roles.',
        ]);

        $role = $findRole->handle($validated['role_id']);

        if ($role === null) {
            return Response::error('No role with that id was found. Call list_roles to see available role ids.');
        }

        Gate::forUser($user)->authorize('delete', $role);

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            $validated,
            fn (): string => "Permanently delete the role \"{$role->name}\" (id {$role->id}).",
            function () use ($deleteRole, $role, $channel): array {
                $id = $role->id;
                $name = $role->name;
                $deleteRole->handle($role, $channel);

                return [
                    'deleted_role_id' => $id,
                    'deleted_role_name' => $name,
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
            'role_id' => $schema->integer()->description('The numeric id of the role to delete, from list_roles.')->required(),
            'confirmation_token' => $schema->string()->description('The confirmation_token from the summary, sent only after the user agrees.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'deleted_role_id' => $schema->integer(),
            'deleted_role_name' => $schema->string(),
            'confirmed' => $schema->boolean()->required(),
            'summary' => $schema->string(),
            'confirmation_token' => $schema->string(),
            'expires_in_minutes' => $schema->integer(),
        ];
    }
}
