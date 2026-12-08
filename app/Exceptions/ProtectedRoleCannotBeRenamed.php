<?php

namespace App\Exceptions;

use ShipKit\Core\Exceptions\DomainException;

class ProtectedRoleCannotBeRenamed extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('Protected roles cannot be renamed.'));
    }

    public function field(): string
    {
        return 'name';
    }
}
