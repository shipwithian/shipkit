<?php

namespace App\Exceptions;

class InviteLinkCannotBeUsed extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('This invite link is no longer valid.'));
    }

    public function field(): string
    {
        return 'invite';
    }
}
