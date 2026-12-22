<?php

namespace App\Http\Props\AccessControl;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What the actor may do on `users/index` (`UserPolicy`, `RolePolicy`, `InviteLinkPolicy`).
 */
#[TypeScript]
final readonly class UserIndexAbilities
{
    public function __construct(
        public bool $create,
        public bool $assignRoles,
        public bool $viewInvites,
        public bool $createInvites,
    ) {}
}
