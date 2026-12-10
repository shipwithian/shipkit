<?php

namespace Tests\ShipKit\Fixtures\Flags;

use App\Support\Flags\Flag;
use Laravel\Pennant\Attributes\Name;

#[Name('new-checkout')]
final class NewCheckout extends Flag {}
