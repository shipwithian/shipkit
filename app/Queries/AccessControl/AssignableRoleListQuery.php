<?php

namespace App\Queries\AccessControl;

use App\Models\Role;
use Illuminate\Database\Eloquent\Collection;

class AssignableRoleListQuery
{
    /**
     * Every role, by name, for choosing which roles a user holds.
     *
     * @return Collection<int, Role>
     */
    public function handle(): Collection
    {
        return Role::query()
            ->orderBy('name')
            ->get();
    }
}
