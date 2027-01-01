<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\AddMemberAction;
use App\Concerns\AccessControlValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Mcp\Support\ConsequentialActionConfirmation;
use App\Models\User;
use App\Queries\AccessControl\RoleFindQuery;
use App\Support\Channel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('add_member')]
#[Title('Add member')]
#[Description('Create an account for someone with one role and email them a link to set their own password. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to manage users.')]
#[IsDestructive]
class AddMemberTool extends Tool
{
    use AccessControlValidationRules, ProfileValidationRules, ReportsDomainExceptions;

    public function handle(
        Request $request,
        RoleFindQuery $findRole,
        AddMemberAction $addMember,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', User::class);

        // The web form trims its input, and stores the email lowercased because sign-in lowercases it.
        $request->merge([
            'name' => is_string($request->get('name')) ? trim($request->get('name')) : $request->get('name'),
            'email' => is_string($request->get('email')) ? Str::lower(trim($request->get('email'))) : $request->get('email'),
        ]);

        /** @var array{name: string, email: string, role_id: string} $validated */
        $validated = $request->validate([
            ...$this->profileRules(),
            'role_id' => $this->roleIdRules(),
        ], [
            'name.*' => 'Give the person\'s full name, for example "Ada Lovelace", in at most 255 characters.',
            'email.required' => 'Give the email address to invite, for example "ada@example.com".',
            'email.email' => 'The email must be a valid email address, for example "ada@example.com".',
            'email.unique' => 'Someone with this email already has an account; call list_users to find them.',
            'role_id.*' => 'Send role_id as the id of a role from list_assignable_roles.',
        ]);

        $role = $findRole->handle($validated['role_id']);

        if ($role === null) {
            return Response::error('No role with that id was found. Call list_assignable_roles to see available role ids.');
        }

        $name = $validated['name'];
        $email = $validated['email'];

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            ['name' => $name, 'email' => $email, 'role_id' => $role->id],
            function () use ($user, $role, $name, $email): string {
                $role->ensureCanBeAssignedBy($user);

                return "Add {$name} ({$email}) as a member with the role \"{$role->name}\", and email them a link to set their password.";
            },
            function () use ($user, $role, $name, $email, $addMember, $channel): array {
                $member = $addMember->handle($user, $name, $email, $role->id, $channel);

                return [
                    'user_id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'role_id' => $role->id,
                    'role_name' => $role->name,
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
            'name' => $schema->string()->description('The person\'s full name.')->required(),
            'email' => $schema->string()->description('The email address to send the password link to.')->required(),
            'role_id' => $schema->string()->format('uuid')->description('The id of the one role they start with, from list_assignable_roles.')->required(),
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
            'name' => $schema->string(),
            'email' => $schema->string(),
            'role_id' => $schema->string()->format('uuid'),
            'role_name' => $schema->string(),
            'confirmed' => $schema->boolean()->required(),
            'summary' => $schema->string(),
            'confirmation_token' => $schema->string(),
            'expires_in_minutes' => $schema->integer(),
        ];
    }
}
