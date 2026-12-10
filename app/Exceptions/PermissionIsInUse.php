<?php

namespace App\Exceptions;

class PermissionIsInUse extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('Remove this permission from all roles and users before deleting it.'));
    }

    public function field(): string
    {
        return 'permission';
    }
}
