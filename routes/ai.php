<?php

use App\Enums\ApiScope;
use App\Enums\ChannelKind;
use App\Http\Middleware\LimitRegisteredClientsToMcp;
use App\Http\Middleware\RecordApiTokenUse;
use App\Http\Middleware\ShareChannel;
use App\Mcp\Servers\AppServer;
use App\Mcp\Servers\PublicServer;
use App\Support\AppDomains;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Middleware\CheckToken;

/*
| AI clients find the app's sign-in through discovery, register themselves (public, rate-limited,
| and limited to `mcp:use`), and connect through the consent screen. Tools act as the signed-in
| user, through the same policies, Actions, and Queries as the web app. `/mcp/public` needs no
| account: its tools are read-only, return only public facts, and are rate-limited per address.
*/

AppDomains::group(AppDomains::appDomain(), function (): void {
    Route::middleware(['throttle:mcp-register', LimitRegisteredClientsToMcp::class])->group(function (): void {
        Mcp::oauthRoutes();
    });

    Mcp::web('/mcp', AppServer::class)->middleware([
        'auth:api',
        CheckToken::using(ApiScope::McpUse->value),
        'throttle:mcp',
        RecordApiTokenUse::class,
        ShareChannel::class.':'.ChannelKind::Mcp->value,
    ]);
});

AppDomains::group(AppDomains::publicDomain(), function (): void {
    Mcp::web('/mcp/public', PublicServer::class)->middleware(['throttle:mcp-public']);
});
