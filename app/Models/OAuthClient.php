<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Laravel\Passport\Client;

/**
 * An OAuth client: an application a user can connect, or the personal access client that issues
 * personal access tokens.
 *
 * Passport always enables the client-credentials grant and enables the device grant by default.
 * This model limits every client to the grants ShipKit supports, whatever its `grant_types`
 * column says, so the others are refused for every client.
 */
class OAuthClient extends Client
{
    /**
     * The grants a client may use.
     *
     * @var list<string>
     */
    public const array SUPPORTED_GRANTS = ['authorization_code', 'refresh_token', 'personal_access'];

    /**
     * @return Attribute<list<string>, never>
     */
    protected function grantTypes(): Attribute
    {
        return Attribute::get(function (?string $value): array {
            $grants = is_string($value) ? json_decode($value, true) : [];
            $grants = array_filter(is_array($grants) ? $grants : [], is_string(...));

            return array_values(array_intersect($grants, self::SUPPORTED_GRANTS));
        });
    }

    /**
     * The ids of the clients that issue personal access tokens, as opposed to connected apps.
     *
     * @return list<string>
     */
    public static function personalAccessIds(): array
    {
        return array_values(self::query()
            ->get(['id', 'grant_types'])
            ->filter(fn (OAuthClient $client): bool => $client->hasGrantType('personal_access'))
            ->map(fn (OAuthClient $client): string => (string) $client->getKey())
            ->all());
    }

    /**
     * The apps this user has approved and not revoked: every client, other than the personal
     * access client, for which the user holds a working token, with `approved_at`, when the user
     * first approved it, and `last_used_at`.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function connectedTo(Builder $query, User $user): void
    {
        $connections = $user->tokens()->getQuery()
            ->selectRaw('client_id, min(created_at) as approved_at, max(last_used_at) as last_used_at')
            ->where('revoked', false)
            ->whereNotIn('client_id', self::personalAccessIds())
            ->groupBy('client_id');

        $query
            ->select(['oauth_clients.id', 'oauth_clients.name', 'connections.approved_at', 'connections.last_used_at'])
            ->joinSub($connections, 'connections', 'connections.client_id', '=', 'oauth_clients.id');
    }
}
