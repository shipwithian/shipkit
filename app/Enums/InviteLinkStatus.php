<?php

namespace App\Enums;

/**
 * Current usability status of an invite link.
 */
enum InviteLinkStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Exhausted = 'exhausted';
    case Revoked = 'revoked';
}
