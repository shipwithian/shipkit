<?php

namespace ShipKit\Core\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Laravel\Pennant\Feature;
use ShipKit\Core\Flags\Flags;
use ShipKit\Core\GuardedModelMap;

/**
 * Switches a flag on or off, for everyone or for one user. Switching for everyone sets the
 * flag's global state, which users checked later resolve from, and rewrites every value
 * Pennant already stored, so nobody keeps the old one.
 */
#[Signature('shipkit:flag
    {flag : The flag\'s name or class, such as new-checkout or NewCheckout}
    {state : on or off}
    {--user= : Switch it for this user id only}')]
#[Description('Switch a flag in app/Flags on or off, for everyone or for one user')]
class FlagCommand extends Command
{
    public function handle(Flags $flags, GuardedModelMap $models): int
    {
        $name = (string) $this->argument('flag');
        $state = (string) $this->argument('state');
        $userId = $this->option('user');

        if (! in_array($state, ['on', 'off'], true)) {
            $this->components->error("The state is on or off; got \"{$state}\".");

            return self::FAILURE;
        }

        $flag = $flags->find($name);

        if ($flag === null) {
            $known = array_map(fn (string $class): string => Feature::name($class), $flags->classes());
            $this->components->error("There is no flag \"{$name}\" in ".Flags::DIRECTORY.'. '.($known === [] ? 'There are no flags yet.' : 'The flags are: '.implode(', ', $known).'.'));

            return self::FAILURE;
        }

        $on = $state === 'on';
        $label = Feature::name($flag);

        if (is_string($userId) && $userId !== '') {
            /** @var class-string<Model> $userModel */
            $userModel = $models->user();
            $user = $userModel::query()->find($userId);

            if ($user === null) {
                $this->components->error("There is no user with id {$userId}.");

                return self::FAILURE;
            }

            $on ? Feature::for($user)->activate($flag) : Feature::for($user)->deactivate($flag);
            $this->components->info("{$label} is {$state} for user {$userId}.");

            return self::SUCCESS;
        }

        if ($on) {
            Feature::globally()->activate($flag);
            Feature::activateForEveryone($flag);
        } else {
            Feature::globally()->deactivate($flag);
            Feature::deactivateForEveryone($flag);
        }

        $this->components->info("{$label} is {$state} for everyone.");

        return self::SUCCESS;
    }
}
