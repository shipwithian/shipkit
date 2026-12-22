<?php

namespace App\Actions\AccessControl;

use App\Exceptions\RoleExceedsActorPermissions;
use App\Models\User;
use App\Notifications\MemberAddedNotification;
use App\Support\Channel;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AddMemberAction
{
    public function __construct(private readonly SyncUserRolesAction $syncUserRoles) {}

    /**
     * Add a person with one role, then email them a link to set their own password. Until they do,
     * the account has a random password nobody knows. The account and its role are saved together,
     * so a role the actor may not assign leaves no account behind.
     *
     * @throws RoleExceedsActorPermissions
     */
    public function handle(User $actor, string $name, string $email, string $roleId, Channel $channel): User
    {
        $member = DB::transaction(function () use ($actor, $name, $email, $roleId, $channel): User {
            $member = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => Str::random(64),
            ]);

            $this->syncUserRoles->handle($actor, $member, [$roleId], $channel);

            return $member;
        });

        /** @var PasswordBroker $broker */
        $broker = Password::broker(config()->string('fortify.passwords'));
        $member->notify(new MemberAddedNotification($broker->createToken($member)));

        $channel->logInfo('Member added', [
            'actor_id' => $actor->id,
            'user_id' => $member->id,
        ]);

        return $member;
    }
}
