<?php

namespace App\Http\Props\AccessControl;

use App\Http\Props\PageProps;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props for `auth/accept-invite`.
 */
#[TypeScript]
final readonly class AcceptInviteProps extends PageProps
{
    public function __construct(
        public string $token,
        public string $roleName,
        public string $passwordRules,
    ) {}
}
