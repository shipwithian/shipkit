<?php

namespace Tests\ShipKit\Fixtures\Models;

use App\Exceptions\DomainException;

class WidgetIsLocked extends DomainException
{
    public function field(): string
    {
        return 'widget';
    }
}
