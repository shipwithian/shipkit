<?php

namespace Tests\ShipKit\Fixtures\Flags;

use App\Support\Flags\Flag;
use Laravel\Pennant\Attributes\Name;

#[Name('weekly-digest')]
final class WeeklyDigest extends Flag {}
