<?php

namespace App\Http\Props\AccessControl;

use App\Models\User;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final readonly class UserRoleListItem
{
    /**
     * @param  list<string>  $role_ids
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public array $role_ids,
    ) {}

    /**
     * Map a user loaded by `UserRoleListQuery`, with its roles.
     */
    public static function from(User $user): self
    {
        return new self(
            id: $user->id,
            name: $user->name,
            email: $user->email,
            role_ids: array_values(array_map(strval(...), $user->roles->modelKeys())),
        );
    }
}
