<?php

namespace App\Exceptions;

use ShipKit\Core\Exceptions\DomainException;

class ProtectedPermissionCannotBeRenamed extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('Protected permissions cannot be renamed.'));
    }

    public function field(): string
    {
        return 'name';
    }
}
