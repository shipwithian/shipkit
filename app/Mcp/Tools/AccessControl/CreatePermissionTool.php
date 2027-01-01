<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\CreatePermissionAction;
use App\Concerns\AccessControlValidationRules;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Models\Permission;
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

#[Name('create_permission')]
#[Title('Create permission')]
#[Description('Create a new permission that no role holds yet. Requires permission to manage permissions.')]
#[IsDestructive(false)]
class CreatePermissionTool extends Tool
{
    use AccessControlValidationRules, ReportsDomainExceptions;

    public function handle(Request $request, CreatePermissionAction $createPermission, Channel $channel): Response|ResponseFactory
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('create', Permission::class);

        $request->merge(['name' => is_string($request->get('name')) ? trim($request->get('name')) : $request->get('name')]);

        /** @var array{name: string} $validated */
        $validated = $request->validate([
            'name' => $this->permissionNameRules(),
        ], [
            'name.required' => 'Give the permission name, for example "publish posts".',
            'name.string' => 'Send name as text, for example "publish posts".',
            'name.max' => 'Keep the permission name to at most 255 characters.',
            'name.unique' => 'A permission with that name already exists; choose a different name.',
        ]);

        return $this->reportingDomainExceptions(function () use ($createPermission, $validated, $channel): ResponseFactory {
            $permission = $createPermission->handle($validated['name'], $channel);

            return Response::structured([
                'id' => $permission->id,
                'name' => $permission->name,
                'is_protected' => (bool) $permission->is_protected,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Unique name for the new permission, for example "publish posts".')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->format('uuid')->required(),
            'name' => $schema->string()->required(),
            'is_protected' => $schema->boolean()->required(),
        ];
    }
}
