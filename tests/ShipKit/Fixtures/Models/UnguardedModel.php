<?php

namespace Tests\ShipKit\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A model that skips GuardsInvariants, so its invariants could be bypassed.
 */
class UnguardedModel extends Model {}
