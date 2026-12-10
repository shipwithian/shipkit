<?php

namespace Tests\Fixtures\Models;

use App\Exceptions\DomainException;
use App\Models\Role;

/**
 * A role table limited to two rows, to exercise a creation guard on a real guarded table.
 */
class CappedRole extends Role
{
    protected function guardCreate(): void
    {
        if (static::query()->count() >= 2) {
            throw new class extends DomainException
            {
                public function field(): string
                {
                    return 'role';
                }
            };
        }
    }
}
