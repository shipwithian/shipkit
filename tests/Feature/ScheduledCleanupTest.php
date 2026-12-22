<?php

use App\Models\InviteLink;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('clears out expired records every day', function (string $command) {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, $command));

    expect($event)->not->toBeNull()
        ->and($event?->expression)->toMatch('/^\d+ \d+ \* \* \*$/');
})->with(['passport:purge', 'auth:clear-resets', 'queue:prune-failed', 'model:prune']);

it('deletes an invite link only once it has been unusable for 90 days', function () {
    $old = now()->subDays(91);
    $recent = now()->subDays(89);

    $gone = [
        InviteLink::factory()->create(['expires_at' => $old]),
        InviteLink::factory()->create(['revoked_at' => $old]),
        InviteLink::factory()->neverExpires()->exhausted()->create(['updated_at' => $old]),
        InviteLink::factory()->neverExpires()->create(['role_id' => null, 'updated_at' => $old]),
    ];
    $kept = [
        InviteLink::factory()->create(['expires_at' => $recent]),
        InviteLink::factory()->create(['revoked_at' => $recent]),
        InviteLink::factory()->neverExpires()->exhausted()->create(['updated_at' => $recent]),
        InviteLink::factory()->neverExpires()->create(['created_at' => $old, 'updated_at' => $old]),
    ];

    $this->artisan('model:prune')->assertSuccessful();

    expect(InviteLink::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect($kept)->pluck('id')->sort()->values()->all())
        ->and(InviteLink::query()->findMany(collect($gone)->pluck('id')))->toBeEmpty();
});
