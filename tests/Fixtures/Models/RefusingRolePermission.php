<?php

namespace Tests\Fixtures\Models;

use App\Exceptions\DomainException;
use App\Models\RolePermission;

/**
 * A role-permission pivot that refuses every new row.
 */
class RefusingRolePermission extends RolePermission
{
    protected function guardCreate(): void
    {
        throw new class extends DomainException
        {
            public function field(): string
            {
                return 'permissions';
            }
        };
    }
}
