<?php

namespace App\Http\Props\Settings;

use App\Models\OAuthToken;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final readonly class PersonalAccessTokenListItem
{
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $created_at,
        public ?string $last_used_at,
        public ?string $expires_at,
    ) {}

    public static function from(OAuthToken $token): self
    {
        return new self(
            id: (string) $token->getKey(),
            name: $token->name,
            created_at: $token->created_at?->toIso8601String(),
            last_used_at: $token->last_used_at?->toIso8601String(),
            expires_at: $token->expires_at?->toIso8601String(),
        );
    }
}
