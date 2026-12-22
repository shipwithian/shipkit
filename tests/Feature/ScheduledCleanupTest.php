<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('clears out expired records every day', function (string $command) {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, $command));

    expect($event)->not->toBeNull()
        ->and($event?->expression)->toMatch('/^\d+ \d+ \* \* \*$/');
})->with(['passport:purge', 'auth:clear-resets', 'queue:prune-failed', 'model:prune']);
