<?php

namespace App\Mcp\Tools\AccessControl;

use App\Actions\AccessControl\RevokeInviteLinkAction;
use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Mcp\Support\ConsequentialActionConfirmation;
use App\Models\InviteLink;
use App\Models\User;
use App\Queries\AccessControl\InviteLinkFindQuery;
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

#[Name('revoke_invite_link')]
#[Title('Revoke invite link')]
#[Description('Permanently revoke an invite link so nobody else can sign up with it. Asks for confirmation first: show the summary to the user, then call again with the confirmation_token. Requires permission to manage users.')]
#[IsDestructive]
#[IsIdempotent]
class RevokeInviteLinkTool extends Tool
{
    use ReportsDomainExceptions;

    public function handle(
        Request $request,
        InviteLinkFindQuery $findInviteLink,
        RevokeInviteLinkAction $revokeInviteLink,
        ConsequentialActionConfirmation $confirmation,
        Channel $channel,
    ): Response|ResponseFactory {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', InviteLink::class);

        /** @var array{invite_link_id: string} $validated */
        $validated = $request->validate([
            'invite_link_id' => ['required', 'uuid'],
        ], [
            'invite_link_id.*' => 'Send invite_link_id as the id of an invite link from list_invite_links.',
        ]);

        $inviteLink = $findInviteLink->handle($validated['invite_link_id']);

        if ($inviteLink === null) {
            return Response::error('No invite link with that id was found. Call list_invite_links to see available invite link ids.');
        }

        Gate::forUser($user)->authorize('delete', $inviteLink);

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            self::class,
            $validated,
            function () use ($inviteLink): string {
                $inviteLink->ensureCanBeRevoked();

                $label = $inviteLink->label !== null ? " \"{$inviteLink->label}\"" : '';
                $role = $inviteLink->role !== null ? " for role \"{$inviteLink->role->name}\"" : '';

                return "Permanently revoke invite link{$label}{$role} (id {$inviteLink->id}). Nobody else will be able to sign up with it.";
            },
            function () use ($user, $inviteLink, $revokeInviteLink, $channel): array {
                $revoked = $revokeInviteLink->handle($user, $inviteLink, $channel);

                return [
                    'id' => $revoked->id,
                    'status' => $revoked->status()->value,
                    'revoked_at' => $revoked->revoked_at?->toIso8601String(),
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
            'invite_link_id' => $schema->string()->format('uuid')->description('The id of the invite link to revoke, from list_invite_links.')->required(),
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
            'status' => $schema->string(),
            'revoked_at' => $schema->string()->nullable(),
            'confirmed' => $schema->boolean()->required(),
            'summary' => $schema->string(),
            'confirmation_token' => $schema->string(),
            'expires_in_minutes' => $schema->integer(),
        ];
    }
}
