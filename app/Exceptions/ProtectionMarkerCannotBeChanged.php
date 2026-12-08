<?php

namespace App\Exceptions;

use ShipKit\Core\Exceptions\DomainException;

class ProtectionMarkerCannotBeChanged extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('Protection is set when a system record is created and can never change.'));
    }

    public function field(): string
    {
        return 'is_protected';
    }
}
