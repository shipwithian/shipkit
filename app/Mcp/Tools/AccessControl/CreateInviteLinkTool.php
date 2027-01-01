<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\CreateInviteLinkAction;
use App\Concerns\AccessControlValidationRules;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Mcp\Support\ConsequentialActionConfirmation;
use App\Models\InviteLink;
use App\Models\User;
use App\Queries\AccessControl\RoleFindQuery;
use App\Support\Channel;
use Carbon\CarbonImmutable;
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

#[Name('create_invite_link')]
#[Title('Create invite link')]
#[Description('Create a reusable signup invite link for a role, with optional label, expiry in days, and max uses. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Returns the sign-up URL, which the AI client cannot read again. Requires permission to manage users.')]
#[IsDestructive]
class CreateInviteLinkTool extends Tool
{
    use AccessControlValidationRules, ReportsDomainExceptions;

    public function handle(
        Request $request,
        RoleFindQuery $findRole,
        CreateInviteLinkAction $createInviteLink,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', InviteLink::class);

        /** @var array{role_id: string, label?: string|null, expires_in_days?: int|null, max_uses?: int|null} $validated */
        $validated = $request->validate([
            'role_id' => $this->roleIdRules(),
            ...$this->inviteLinkRules(),
        ], [
            'role_id.*' => 'Send role_id as the id of a role from list_assignable_roles.',
            'label.*' => 'Send label as text up to 100 characters, such as "Kitchen staff".',
            'expires_in_days.*' => 'Send expires_in_days as a whole number between 1 and 365.',
            'max_uses.*' => 'Send max_uses as a whole number between 1 and 1000.',
        ]);

        $role = $findRole->handle($validated['role_id']);

        if ($role === null) {
            return Response::error('No role with that id was found. Call list_assignable_roles to see available role ids.');
        }

        $label = isset($validated['label']) && trim($validated['label']) !== '' ? trim($validated['label']) : null;
        $expiresInDays = $validated['expires_in_days'] ?? null;
        $maxUses = $validated['max_uses'] ?? null;

        $arguments = [
            'role_id' => $role->id,
            'label' => $label,
            'expires_in_days' => $expiresInDays,
            'max_uses' => $maxUses,
        ];

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            $arguments,
            function () use ($user, $role, $label, $expiresInDays, $maxUses): string {
                $role->ensureCanBeAssignedBy($user);

                $parts = ["Create an invite link for role \"{$role->name}\""];

                if ($label !== null) {
                    $parts[] = "labeled \"{$label}\"";
                }

                $parts[] = $expiresInDays !== null ? "expiring in {$expiresInDays} day(s)" : 'with no expiry';
                $parts[] = $maxUses !== null ? "limited to {$maxUses} use(s)" : 'with unlimited uses';

                return implode(', ', $parts).'.';
            },
            function () use ($user, $role, $label, $expiresInDays, $maxUses, $createInviteLink, $channel): array {
                $expiresAt = $expiresInDays !== null ? CarbonImmutable::now()->addDays($expiresInDays) : null;
                $link = $createInviteLink->handle($user, $role->id, $channel, $label, $expiresAt, $maxUses);

                return [
                    'id' => $link->id,
                    'label' => $link->label,
                    'role_id' => $role->id,
                    'role_name' => $role->name,
                    'status' => $link->status()->value,
                    'max_uses' => $link->max_uses,
                    'expires_at' => $link->expires_at?->toIso8601String(),
                    'url' => $link->url(),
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
            'role_id' => $schema->string()->format('uuid')->description('The id of the role people who sign up with this link get, from list_assignable_roles.')->required(),
            'label' => $schema->string()->description('Optional label up to 100 characters, such as "Kitchen staff".'),
            'expires_in_days' => $schema->integer()->description('Optional number of days until the link expires (1 to 365).'),
            'max_uses' => $schema->integer()->description('Optional maximum number of signups allowed (1 to 1000).'),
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
            'label' => $schema->string()->nullable(),
            'role_id' => $schema->string()->format('uuid'),
            'role_name' => $schema->string(),
            'status' => $schema->string(),
            'max_uses' => $schema->integer()->nullable(),
            'expires_at' => $schema->string()->nullable(),
            'url' => $schema->string()->description('The signup URL to share with invitees.'),
            'confirmed' => $schema->boolean()->required(),
            'summary' => $schema->string(),
            'confirmation_token' => $schema->string(),
            'expires_in_minutes' => $schema->integer(),
        ];
    }
}
