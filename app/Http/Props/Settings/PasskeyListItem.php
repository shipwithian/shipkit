<?php

namespace App\Http\Props\Settings;

use App\Models\Passkey;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final readonly class PasskeyListItem
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $authenticator,
        public ?string $created_at,
        public ?string $last_used_at,
    ) {}

    public static function from(Passkey $passkey): self
    {
        return new self(
            id: (string) $passkey->getKey(),
            name: $passkey->name,
            authenticator: $passkey->authenticator,
            created_at: $passkey->created_at?->toIso8601String(),
            last_used_at: $passkey->last_used_at?->toIso8601String(),
        );
    }
}
