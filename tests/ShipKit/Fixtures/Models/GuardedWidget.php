<?php

namespace Tests\ShipKit\Fixtures\Models;

use App\Concerns\GuardsInvariants;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * A locked widget refuses every change, so a write that skips the guards is visible.
 */
#[Unguarded]
#[Table(name: 'shipkit_guarded_widgets')]
class GuardedWidget extends Model
{
    use GuardsInvariants;

    protected function casts(): array
    {
        return ['locked' => 'boolean'];
    }

    protected function guardCreate(): void
    {
        if ($this->name === 'forbidden') {
            throw new WidgetIsLocked;
        }
    }

    protected function guardUpdate(): void
    {
        if ($this->getOriginal('locked')) {
            throw new WidgetIsLocked;
        }
    }

    protected function guardDelete(): void
    {
        if ($this->getOriginal('locked')) {
            throw new WidgetIsLocked;
        }
    }
}
