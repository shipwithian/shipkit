<?php

namespace App\Exceptions;

use ShipKit\Core\Exceptions\DomainException;

class ProtectedPermissionCannotBeRemoved extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('Protected roles must keep their protected permissions.'));
    }

    public function field(): string
    {
        return 'permissions';
    }
}
