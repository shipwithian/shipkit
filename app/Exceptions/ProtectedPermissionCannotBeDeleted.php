<?php

namespace App\Exceptions;

class ProtectedPermissionCannotBeDeleted extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('Protected permissions cannot be deleted.'));
    }

    public function field(): string
    {
        return 'permission';
    }
}
