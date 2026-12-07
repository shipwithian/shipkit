<?php

namespace ShipKit\Core;

use Illuminate\Foundation\DevCommands;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use ShipKit\Core\Console\AgentsCommand;
use ShipKit\Core\Console\ChecksCommand;
use ShipKit\Core\Console\DoctorCommand;
use ShipKit\Core\Console\FlagCommand;
use ShipKit\Core\Console\MakeFeatureCommand;
use ShipKit\Core\Console\ReviewCommand;
use ShipKit\Core\Console\ShipCommand;
use ShipKit\Core\Console\UpgradeCommand;
use ShipKit\Core\Console\VerifyCommand;
use ShipKit\Core\Flags\Flags;
use Symfony\Component\Process\ExecutableFinder;

class ShipKitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/shipkit.php', 'shipkit');

        $this->app->singleton(GuardedModelMap::class);
        $this->app->singleton(Flags::class, fn (): Flags => Flags::forApplication());
    }

    /**
     * Refuse to boot with a mapped model that could bypass its invariants. Register the flags in
     * app/Flags, and make a route behind an off flag answer 404 rather than Pennant's 400, since
     * it does not exist yet for that visitor; a project may override that in its own provider.
     */
    public function boot(): void
    {
        $this->app->make(GuardedModelMap::class)->ensureMappedModelsAreGuarded();

        $this->app->make(Flags::class)->discover();

        EnsureFeaturesAreActive::whenInactive(fn (): never => abort(404));

        if ($this->app->runningInConsole()) {
            $this->commands([AgentsCommand::class, ChecksCommand::class, DoctorCommand::class, FlagCommand::class, MakeFeatureCommand::class, ReviewCommand::class, ShipCommand::class, UpgradeCommand::class, VerifyCommand::class]);

            $this->publishes([
                __DIR__.'/../config/shipkit.php' => config_path('shipkit.php'),
            ], 'shipkit-config');

            $this->registerMailpitDevCommand();
        }
    }

    /**
     * Run Mailpit as the `mail` process of `composer dev` in a local environment where it is
     * installed, so mail sent to 127.0.0.1:1025 can be read at http://localhost:8025.
     */
    protected function registerMailpitDevCommand(): void
    {
        if (! class_exists(DevCommands::class)
            || ! $this->app->isLocal()
            || ! config('shipkit.dev.mailpit')
            || $this->app->make(ExecutableFinder::class)->find('mailpit') === null) {
            return;
        }

        DevCommands::register('mailpit', 'mail')->orange();
    }
}
