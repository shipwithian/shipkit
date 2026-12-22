<?php

use App\Actions\AccessControl\DeleteRoleAction;
use App\Models\InviteLink;
use App\Support\Channel;

it('deletes an invite link only once it has been unusable for 90 days', function () {
    $old = now()->subDays(91);
    $recent = now()->subDays(89);

    $gone = [
        InviteLink::factory()->create(['expires_at' => $old]),
        InviteLink::factory()->create(['revoked_at' => $old]),
        InviteLink::factory()->neverExpires()->exhausted()->create(['updated_at' => $old]),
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

it('keeps an old invite link whose role was only just deleted', function () {
    $inviteLink = InviteLink::factory()->neverExpires()->create(['updated_at' => now()->subYear()]);
    app(DeleteRoleAction::class)->handle($inviteLink->role, Channel::web());

    $this->artisan('model:prune')->assertSuccessful();

    $this->assertDatabaseHas('invite_links', ['id' => $inviteLink->id, 'role_id' => null]);
});
