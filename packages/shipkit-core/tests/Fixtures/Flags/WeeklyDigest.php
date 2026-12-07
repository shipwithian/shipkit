<?php

namespace ShipKit\Core\Tests\Fixtures\Flags;

use Laravel\Pennant\Attributes\Name;
use ShipKit\Core\Flags\Flag;

#[Name('weekly-digest')]
final class WeeklyDigest extends Flag {}
