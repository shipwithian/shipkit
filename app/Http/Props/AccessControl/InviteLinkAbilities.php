<?php

namespace App\Http\Props\AccessControl;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What the actor may do on one invite link row (`InviteLinkPolicy`).
 */
#[TypeScript]
final readonly class InviteLinkAbilities
{
    public function __construct(
        public bool $viewUrl,
        public bool $revoke,
    ) {}
}
