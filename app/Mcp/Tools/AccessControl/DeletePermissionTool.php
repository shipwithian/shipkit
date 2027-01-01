<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\DeletePermissionAction;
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

#[Name('delete_permission')]
#[Title('Delete permission')]
#[Description('Permanently delete a permission that is neither protected nor held by a role or user. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to manage permissions.')]
#[IsDestructive]
#[IsIdempotent]
class DeletePermissionTool extends Tool
{
    use ReportsDomainExceptions;

    public function handle(
        Request $request,
        PermissionFindQuery $findPermission,
        DeletePermissionAction $deletePermission,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Permission::class);

        /** @var array{permission_id: string} $validated */
        $validated = $request->validate([
            'permission_id' => ['required', 'uuid'],
        ], [
            'permission_id.*' => 'Send permission_id as the id of a permission from list_permissions.',
        ]);

        $permission = $findPermission->handle($validated['permission_id']);

        if ($permission === null) {
            return Response::error('No permission with that id was found. Call list_permissions to see available permission ids.');
        }

        Gate::forUser($user)->authorize('delete', $permission);

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            $validated,
            function () use ($permission): string {
                $permission->ensureCanBeDeleted();

                return "Permanently delete the permission \"{$permission->name}\" (id {$permission->id}).";
            },
            function () use ($permission, $deletePermission, $channel): array {
                $id = $permission->id;
                $name = $permission->name;
                $deletePermission->handle($permission, $channel);

                return [
                    'deleted_permission_id' => $id,
                    'deleted_permission_name' => $name,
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
            'permission_id' => $schema->string()->format('uuid')->description('The id of the permission to delete, from list_permissions.')->required(),
            'confirmation_token' => $schema->string()->description('The confirmation_token from the summary, sent only after the user agrees.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'deleted_permission_id' => $schema->string()->format('uuid'),
            'deleted_permission_name' => $schema->string(),
            'confirmed' => $schema->boolean()->required(),
            'summary' => $schema->string(),
            'confirmation_token' => $schema->string(),
            'expires_in_minutes' => $schema->integer(),
        ];
    }
}
