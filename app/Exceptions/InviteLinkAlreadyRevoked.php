<?php

namespace App\Exceptions;

class InviteLinkAlreadyRevoked extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('This invite link has already been revoked.'));
    }

    public function field(): string
    {
        return 'invite';
    }
}
