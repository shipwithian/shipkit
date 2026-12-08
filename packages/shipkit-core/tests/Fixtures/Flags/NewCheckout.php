<?php

namespace ShipKit\Core\Tests\Fixtures\Flags;

use Laravel\Pennant\Attributes\Name;
use ShipKit\Core\Flags\Flag;

#[Name('new-checkout')]
final class NewCheckout extends Flag {}
