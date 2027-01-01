<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\UpdateRoleAction;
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

#[Name('update_role')]
#[Title('Rename role')]
#[Description('Rename a role that is not protected. Everyone who holds it sees the new name. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to manage roles.')]
#[IsDestructive]
#[IsIdempotent]
class UpdateRoleTool extends Tool
{
    use AccessControlValidationRules, ReportsDomainExceptions;

    public function handle(
        Request $request,
        RoleFindQuery $findRole,
        UpdateRoleAction $updateRole,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Role::class);

        /** @var array{role_id: string} $target */
        $target = $request->validate([
            'role_id' => ['required', 'uuid'],
        ], [
            'role_id.*' => 'Send role_id as the id of a role from list_roles.',
        ]);

        $role = $findRole->handle($target['role_id']);

        if ($role === null) {
            return Response::error('No role with that id was found. Call list_roles to see available role ids.');
        }

        Gate::forUser($user)->authorize('update', $role);

        $request->merge(['name' => is_string($request->get('name')) ? trim($request->get('name')) : $request->get('name')]);

        /** @var array{name: string} $validated */
        $validated = $request->validate([
            'name' => $this->roleNameRules($role),
        ], [
            'name.required' => 'Give the new role name, for example "project-reviewer".',
            'name.string' => 'Send name as text, for example "project-reviewer".',
            'name.max' => 'Keep the role name to at most 255 characters.',
            'name.unique' => 'A role with that name already exists; choose a different name.',
        ]);

        $name = $validated['name'];

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            ['role_id' => $role->id, 'name' => $name],
            function () use ($role, $name): string {
                $role->ensureCanBeRenamedTo($name);

                return "Rename the role \"{$role->name}\" to \"{$name}\". Everyone who holds it sees the new name.";
            },
            function () use ($role, $name, $updateRole, $channel): array {
                $renamed = $updateRole->handle($role, $name, $channel);

                return [
                    'id' => $renamed->id,
                    'name' => $renamed->name,
                    'is_protected' => $renamed->is_protected,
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
            'role_id' => $schema->string()->format('uuid')->description('The id of the role to rename, from list_roles.')->required(),
            'name' => $schema->string()->description('The new unique name, for example "project-reviewer".')->required(),
            'confirmation_token' => $schema->string()->description('The confirmation_token from the summary, sent only after the user agrees.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->format('uuid'),
            'name' => $schema->string(),
            'is_protected' => $schema->boolean(),
            'confirmed' => $schema->boolean()->required(),
            'summary' => $schema->string(),
            'confirmation_token' => $schema->string(),
            'expires_in_minutes' => $schema->integer(),
        ];
    }
}
