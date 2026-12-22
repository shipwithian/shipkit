<?php

namespace App\Http\Props\AccessControl;

use App\Models\Role;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final readonly class AssignableRole
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}

    public static function from(Role $role): self
    {
        return new self(
            id: $role->id,
            name: $role->name,
        );
    }
}
