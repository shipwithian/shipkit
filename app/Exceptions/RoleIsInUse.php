<?php

namespace App\Exceptions;

class RoleIsInUse extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('Remove this role from all users before deleting it.'));
    }

    public function field(): string
    {
        return 'role';
    }
}
