<?php

use App\Support\Navigation\ViewableModels;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserPermissionSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('tells the sidebar which lists a visitor may open', function () {
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('viewable', []));

    $this->actingAs(userWithPermissions(['manage users resource']))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('viewable', fn ($models): bool => collect($models)->contains('User') && ! collect($models)->contains('Role')));
});

it('loads a feature\'s own route file inside the app\'s domain', function () {
    $routes = scratchDirectory('routes');
    (new Filesystem)->copyDirectory(base_path('routes'), $routes);
    file_put_contents($routes.'/features/discovery.php', "<?php\n\nIlluminate\\Support\\Facades\\Route::get('/discovered', App\\Http\\Controllers\\AppInfo\\HomeController::class)->name('discovered');\n");

    require $routes.'/web.php';
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('discovered'))->toBeTrue();
});

it('names a policy that exists in every sidebar item that is hidden from some', function () {
    $named = collect(glob(resource_path('js/navigation/*.ts')) ?: [])
        ->flatMap(function (string $file): array {
            preg_match_all("/viewable:\s*['\"](\w+)['\"]/", (string) file_get_contents($file), $matches);

            return $matches[1];
        });

    expect($named->diff(ViewableModels::names())->all())->toBe([])
        ->and(ViewableModels::names())->toContain('User', 'Role', 'Permission');
});

it('seeds every permission seeder in the seeders folder', function () {
    $seeders = (new ReflectionMethod(DatabaseSeeder::class, 'permissionSeeders'))->invoke(new DatabaseSeeder);

    expect($seeders)->toContain(UserPermissionSeeder::class)->toHaveCount(count(glob(database_path('seeders/*PermissionSeeder.php'))));
});
