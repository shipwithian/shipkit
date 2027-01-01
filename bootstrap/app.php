<?php

use App\Enums\ChannelKind;
use App\Exceptions\DomainException;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeepLinkPrivate;
use App\Http\Middleware\NormalizeLineBreaks;
use App\Http\Middleware\ShareChannel;
use App\Http\Props\ErrorProps;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->append(AddSecurityHeaders::class);
        $middleware->append(NormalizeLineBreaks::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            ShareChannel::class,
        ]);

        // Outside the throttle, so a throttled answer carries the private link's headers too.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: KeepLinkPrivate::class);

        $middleware->api(append: [
            ShareChannel::class.':'.ChannelKind::Api->value,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->map(
            DomainException::class,
            fn (DomainException $exception) => ValidationException::withMessages([
                $exception->field() => $exception->getMessage(),
            ]),
        );

        // A web visitor sees the app's own page for an HTTP error; the API, MCP, JSON requests, a
        // page that already answered with Inertia, and a 500 in debug mode keep Laravel's response.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();

            if (! in_array($status, [401, 403, 404, 419, 429, 500, 503], true)
                || $request->is('api/*', 'mcp', 'mcp/*')
                || $request->expectsJson()
                || $response->headers->has('X-Inertia')
                || ($status === 500 && config('app.debug'))) {
                return $response;
            }

            if ($status === 419 && $request->header('X-Inertia')) {
                Inertia::flash('toast', ['type' => 'error', 'message' => __('Your session expired. Please try again.')]);

                return back();
            }

            $props = ErrorProps::forStatus($status);

            // Laravel prepares a response before this callback, so one made here prepares itself. Without
            // a Content-Type, `nosniff` makes browsers show the page as text on servers that add none.
            try {
                return Inertia::render('errors/show', $props)->toResponse($request)->setStatusCode($status)->prepare($request);
            } catch (Throwable) {
                return response()->view('errors.fallback', $props->toViewData(), $status)->prepare($request);
            }
        });
    })->create();
