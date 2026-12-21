<?php

use App\Models\Role;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

it('refuses to lazy load a relationship outside production', function () {
    Role::factory()->count(2)->create();

    Role::query()->get()->each(fn (Role $role) => $role->permissions);
})->throws(LazyLoadingViolationException::class);

it('refuses to read an attribute the query did not select', function () {
    User::factory()->create();

    User::query()->select('id')->firstOrFail()->getAttribute('email');
})->throws(MissingAttributeException::class);

it('refuses to discard an attribute that is not fillable', function () {
    (new User)->fill(['no_such_attribute' => 'value']);
})->throws(MassAssignmentException::class);

it('logs slow queries without their bindings', function () {
    config(['shipkit.slow_queries_ms' => 1]);
    DB::connection()->resetTotalQueryDuration();
    (new AppServiceProvider(app()))->boot();
    Log::spy();

    DB::select('with recursive n(i) as (select 1 union all select i + 1 from n where i < 200000) select count(*) from n where i <> ?', ['secret@example.com']);

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $message === 'Database queries were slow.'
            && str_contains((string) $context['last_query'], 'recursive')
            && ! str_contains((string) json_encode($context), 'secret@example.com'),
    );
});
