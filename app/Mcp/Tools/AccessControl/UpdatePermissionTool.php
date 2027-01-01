<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\UpdatePermissionAction;
use App\Concerns\AccessControlValidationRules;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Mcp\Support\ConsequentialActionConfirmation;
use App\Models\Permission;
use App\Queries\AccessControl\PermissionFindQuery;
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

#[Name('update_permission')]
#[Title('Rename permission')]
#[Description('Rename a permission that is not protected. Code that checks for the old name stops matching it. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to manage permissions.')]
#[IsDestructive]
#[IsIdempotent]
class UpdatePermissionTool extends Tool
{
    use AccessControlValidationRules, ReportsDomainExceptions;

    public function handle(
        Request $request,
        PermissionFindQuery $findPermission,
        UpdatePermissionAction $updatePermission,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Permission::class);

        /** @var array{permission_id: string} $target */
        $target = $request->validate([
            'permission_id' => ['required', 'uuid'],
        ], [
            'permission_id.*' => 'Send permission_id as the id of a permission from list_permissions.',
        ]);

        $permission = $findPermission->handle($target['permission_id']);

        if ($permission === null) {
            return Response::error('No permission with that id was found. Call list_permissions to see available permission ids.');
        }

        Gate::forUser($user)->authorize('update', $permission);

        $request->merge(['name' => is_string($request->get('name')) ? trim($request->get('name')) : $request->get('name')]);

        /** @var array{name: string} $validated */
        $validated = $request->validate([
            'name' => $this->permissionNameRules($permission),
        ], [
            'name.required' => 'Give the new permission name, for example "publish posts".',
            'name.string' => 'Send name as text, for example "publish posts".',
            'name.max' => 'Keep the permission name to at most 255 characters.',
            'name.unique' => 'A permission with that name already exists; choose a different name.',
        ]);

        $name = $validated['name'];

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            ['permission_id' => $permission->id, 'name' => $name],
            function () use ($permission, $name): string {
                $permission->ensureCanBeRenamedTo($name);

                return "Rename the permission \"{$permission->name}\" to \"{$name}\". Anything that checks for \"{$permission->name}\" by name stops matching it.";
            },
            function () use ($permission, $name, $updatePermission, $channel): array {
                $renamed = $updatePermission->handle($permission, $name, $channel);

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
            'permission_id' => $schema->string()->format('uuid')->description('The id of the permission to rename, from list_permissions.')->required(),
            'name' => $schema->string()->description('The new unique name, for example "publish posts".')->required(),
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
