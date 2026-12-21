<?php

use Illuminate\Support\Facades\Route;

it('protects every response in the browser', function (string $path) {
    $this->get($path)
        ->assertHeader('Content-Security-Policy', "base-uri 'self'; frame-ancestors 'none'; object-src 'none'")
        ->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), microphone=()')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY');
})->with([
    'a page' => '/login',
    'an error page' => '/no-such-page',
    'the API' => '/api/v1/user',
]);

it('keeps a header the response already set', function () {
    Route::get('/embeddable', fn () => response('ok')->header('X-Frame-Options', 'SAMEORIGIN'));

    $this->get('/embeddable')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});

it('asks browsers to stay on HTTPS only in production over HTTPS', function (string $environment, string $url, bool $expected) {
    app()->detectEnvironment(fn (): string => $environment);

    $response = $this->get($url);

    $expected
        ? $response->assertHeader('Strict-Transport-Security', 'max-age=31536000')
        : $response->assertHeaderMissing('Strict-Transport-Security');
})->with([
    'production over HTTPS' => ['production', 'https://localhost/up', true],
    'production over HTTP' => ['production', 'http://localhost/up', false],
    'local over HTTPS' => ['local', 'https://localhost/up', false],
]);
