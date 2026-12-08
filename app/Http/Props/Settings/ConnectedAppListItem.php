<?php

namespace App\Http\Props\Settings;

use App\Models\OAuthClient;
use Illuminate\Support\Carbon;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final readonly class ConnectedAppListItem
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $approved_at,
        public ?string $last_used_at,
    ) {}

    /**
     * Map a client from ConnectedAppListQuery, which adds `approved_at` and `last_used_at`.
     */
    public static function from(OAuthClient $client): self
    {
        $approvedAt = $client->getAttribute('approved_at');
        $lastUsedAt = $client->getAttribute('last_used_at');

        return new self(
            id: (string) $client->getKey(),
            name: $client->name,
            approved_at: is_string($approvedAt) ? Carbon::parse($approvedAt)->toIso8601String() : null,
            last_used_at: is_string($lastUsedAt) ? Carbon::parse($lastUsedAt)->toIso8601String() : null,
        );
    }
}
