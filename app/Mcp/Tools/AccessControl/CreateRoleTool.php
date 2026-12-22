<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\CreateRoleAction;
use App\Concerns\AccessControlValidationRules;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Models\Role;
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

#[Name('create_role')]
#[Title('Create role')]
#[Description('Create a new empty role with no permissions. Requires permission to manage roles.')]
#[IsDestructive(false)]
class CreateRoleTool extends Tool
{
    use AccessControlValidationRules, ReportsDomainExceptions;

    public function handle(Request $request, CreateRoleAction $createRole, Channel $channel): Response|ResponseFactory
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('create', Role::class);

        $request->merge(['name' => is_string($request->get('name')) ? trim($request->get('name')) : $request->get('name')]);

        /** @var array{name: string} $validated */
        $validated = $request->validate([
            'name' => $this->roleNameRules(),
        ], [
            'name.required' => 'Give the role name, for example "project-reviewer".',
            'name.string' => 'Send name as text, for example "project-reviewer".',
            'name.max' => 'Keep the role name to at most 255 characters.',
            'name.unique' => 'A role with that name already exists; choose a different name.',
        ]);

        return $this->reportingDomainExceptions(function () use ($createRole, $validated, $channel): ResponseFactory {
            $role = $createRole->handle($validated['name'], $channel);

            return Response::structured([
                'id' => $role->id,
                'name' => $role->name,
                'is_protected' => (bool) $role->is_protected,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Unique name for the new role, for example "project-reviewer".')->required(),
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
