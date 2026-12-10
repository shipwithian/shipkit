<?php

namespace App\Exceptions;

class ProtectedRoleCannotBeDeleted extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('Protected roles cannot be deleted.'));
    }

    public function field(): string
    {
        return 'role';
    }
}
