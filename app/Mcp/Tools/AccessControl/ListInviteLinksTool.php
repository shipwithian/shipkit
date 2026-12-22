<?php

namespace App\Mcp\Tools\AccessControl;

use App\Models\InviteLink;
use App\Queries\AccessControl\InviteLinkListQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_invite_links')]
#[Title('List invite links')]
#[Description('List up to 50 invite links, working ones first, with their role, creator, status, usage counts, and expiry. Never returns the sign-up URLs. Requires permission to manage users.')]
#[IsReadOnly]
#[IsIdempotent]
class ListInviteLinksTool extends Tool
{
    public function handle(Request $request, InviteLinkListQuery $inviteLinks): Response|ResponseFactory
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', InviteLink::class);

        $links = $inviteLinks->handle();

        return Response::structured([
            'invite_links' => array_values($links->map(fn (InviteLink $link): array => [
                'id' => $link->id,
                'label' => $link->label,
                'role_id' => $link->role_id,
                'role_name' => $link->role?->name,
                'creator_name' => $link->creator?->name,
                'status' => $link->status()->value,
                'uses_count' => $link->uses_count,
                'max_uses' => $link->max_uses,
                'expires_at' => $link->expires_at?->toIso8601String(),
                'revoked_at' => $link->revoked_at?->toIso8601String(),
                'created_at' => $link->created_at->toIso8601String(),
            ])->all()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'invite_links' => $schema->array()->items($schema->object([
                'id' => $schema->string()->format('uuid')->required(),
                'label' => $schema->string()->nullable()->required(),
                'role_id' => $schema->string()->format('uuid')->nullable()->required(),
                'role_name' => $schema->string()->nullable()->required(),
                'creator_name' => $schema->string()->nullable()->required(),
                'status' => $schema->string()->required(),
                'uses_count' => $schema->integer()->required(),
                'max_uses' => $schema->integer()->nullable()->required(),
                'expires_at' => $schema->string()->nullable()->required(),
                'revoked_at' => $schema->string()->nullable()->required(),
                'created_at' => $schema->string()->required(),
            ]))->required(),
        ];
    }
}
