<?php

namespace Tests\Fixtures\Mcp;

use App\Exceptions\DomainException;

/**
 * A broken business rule, as a feature would throw from a model guard or an Action.
 */
class CoffeeIsSoldOut extends DomainException
{
    public function field(): string
    {
        return 'item';
    }
}
