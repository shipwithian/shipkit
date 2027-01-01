<?php

use App\Http\Controllers\AppInfo\HomeController;
use App\Support\AppDomains;
use Illuminate\Support\Facades\Route;

AppDomains::group(AppDomains::publicDomain(), function (): void {
    Route::get('/', HomeController::class)->name('home');
});

AppDomains::group(AppDomains::appDomain(), function (): void {
    if (AppDomains::isSplit()) {
        Route::redirect('/', '/dashboard')->name('app.home');
    }

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::inertia('dashboard', 'dashboard')->name('dashboard');
    });

    require __DIR__.'/settings.php';
    require __DIR__.'/access-control.php';

    // Each feature's own file, so features built at the same time never edit the same one.
    foreach (glob(__DIR__.'/features/*.php') ?: [] as $routes) {
        require $routes;
    }
});
