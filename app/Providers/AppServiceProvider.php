<?php

namespace App\Providers;

use App\Http\Middleware\ShareChannel;
use App\Models\User;
use App\Support\Channel;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Channel::class, ShareChannel::current(...));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureDatabaseSafety();
        $this->configureRateLimiting();
        $this->configurePublicAbilities();
    }

    /**
     * Abilities anyone may use, signed in or not, for the public MCP server's tools. They take a
     * nullable user, because a guest's tool call authorizes with no one signed in.
     */
    protected function configurePublicAbilities(): void
    {
        Gate::define('viewAppInfo', fn (?User $user): bool => true);
    }

    /**
     * Throttle authenticated API requests that change state and MCP calls, per user, and AI client
     * self-registration, public MCP calls, and opening an invite, per address.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api-write', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('mcp', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('mcp-public', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));

        RateLimiter::for('mcp-register', fn (Request $request): Limit => $request->isMethod('POST')
            ? Limit::perMinute(10)->by($request->ip())
            : Limit::none());

        RateLimiter::for('invite-accept', fn (Request $request): Limit => $request->isMethod('POST')
            ? Limit::perMinute(10)->by('accept:'.$request->ip())
            : Limit::perMinute(30)->by('show:'.$request->ip()));
    }

    /**
     * Outside production, make Eloquent throw on a lazy-loaded relationship (an N+1 query), an
     * attribute that is not fillable, and an attribute the query never selected, so tests and
     * local work find them first. Everywhere, log a request or job whose queries add up to more
     * than `shipkit.slow_queries_ms`. The log leaves out the bindings, which may hold personal data.
     */
    protected function configureDatabaseSafety(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        $threshold = config()->integer('shipkit.slow_queries_ms');

        if ($threshold > 0) {
            DB::whenQueryingForLongerThan($threshold, function (Connection $connection, QueryExecuted $event): void {
                Log::warning('Database queries were slow.', [
                    'connection' => $connection->getName(),
                    'total_ms' => round($connection->totalQueryDuration()),
                    'last_query' => $event->sql,
                    'last_query_ms' => $event->time,
                ]);
            });
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
