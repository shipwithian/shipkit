<?php

use App\Enums\ChannelKind;
use App\Enums\SystemPermission;
use App\Http\Middleware\ShareChannel;
use App\Mcp\Servers\PublicServer;
use App\Mcp\Tools\Settings\ShowMyProfileTool;
use App\Mcp\Tools\Settings\UpdateMyProfileTool;
use App\Models\Role;
use App\Models\User;
use App\Support\Mcp\AllowsUnverifiedEmail;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Every tool class in app/Mcp/Tools but the guest server's, read from the files rather than from
 * the server, so a tool the server fails to offer shows up.
 *
 * @return list<class-string>
 */
function signedInToolClasses(): array
{
    $guestTools = (new ReflectionProperty(PublicServer::class, 'tools'))->getDefaultValue();

    return collect(File::allFiles(app_path('Mcp/Tools')))
        ->map(fn (SplFileInfo $file): string => 'App\\Mcp\\Tools\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()))
        ->reject(fn (string $tool): bool => in_array($tool, $guestTools, true))
        ->sort()
        ->values()
        ->all();
}

it('asks an unauthenticated client to sign in and says where', function () {
    mcpRequest(null, 'tools/list')
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp').'"');
});

it('rejects a token without the mcp:use scope', function () {
    $token = User::factory()->create()->createToken('REST only', ['api'])->accessToken;

    mcpRequest($token, 'tools/list')->assertForbidden();
});

it('lists the tools with their read-only, destructive, and idempotent annotations', function () {
    $token = User::factory()->create()->createToken('Laptop', ['api', 'mcp:use'])->accessToken;

    $listed = [];
    $cursor = null;

    do {
        $response = mcpRequest($token, 'tools/list', $cursor === null ? [] : ['cursor' => $cursor])->assertOk();
        $listed = [...$listed, ...$response->json('result.tools')];
        $cursor = $response->json('result.nextCursor');
    } while ($cursor !== null);

    $tools = collect($listed)->keyBy('name');

    expect($tools->keys()->all())->toEqualCanonicalizing(
        array_map(fn (string $tool): string => app($tool)->name(), signedInToolClasses()),
    )
        ->and($tools['show_my_profile']['annotations'])->toMatchArray(['readOnlyHint' => true, 'idempotentHint' => true])
        ->and($tools['list_roles']['annotations'])->toMatchArray(['readOnlyHint' => true])
        ->and($tools['update_my_profile']['annotations'])->toMatchArray(['destructiveHint' => true, 'idempotentHint' => true])
        ->and($tools['update_my_profile']['annotations'])->not->toHaveKey('readOnlyHint')
        ->and($tools['list_users']['annotations'])->toMatchArray(['readOnlyHint' => true, 'idempotentHint' => true])
        ->and($tools['list_permissions']['annotations'])->toMatchArray(['readOnlyHint' => true, 'idempotentHint' => true])
        ->and($tools['create_role']['annotations'])->toMatchArray(['destructiveHint' => false])
        ->and($tools['delete_role']['annotations'])->toMatchArray(['destructiveHint' => true, 'idempotentHint' => true])
        ->and($tools['sync_user_roles']['annotations'])->toMatchArray(['destructiveHint' => true, 'idempotentHint' => true])
        ->and($tools['sync_role_permissions']['annotations'])->toMatchArray(['destructiveHint' => true, 'idempotentHint' => true])
        ->and($tools['list_invite_links']['annotations'])->toMatchArray(['readOnlyHint' => true, 'idempotentHint' => true])
        ->and($tools['create_invite_link']['annotations'])->toMatchArray(['destructiveHint' => true])
        ->and($tools['revoke_invite_link']['annotations'])->toMatchArray(['destructiveHint' => true, 'idempotentHint' => true])
        ->and($tools['show_my_profile'])->toHaveKey('outputSchema');
});

it('reports the app name to clients', function () {
    config(['app.name' => 'Satin Cafe']);
    $token = User::factory()->create()->createToken('Laptop', ['api', 'mcp:use'])->accessToken;

    mcpRequest($token, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1']])
        ->assertOk()
        ->assertJsonPath('result.serverInfo.name', 'Satin Cafe');
});

it('rate-limits each user', function () {
    $token = User::factory()->create()->createToken('Laptop', ['api', 'mcp:use'])->accessToken;

    foreach (range(1, 60) as $call) {
        mcpRequest($token, 'tools/list')->assertOk();
    }

    mcpRequest($token, 'tools/list')->assertTooManyRequests();
});

it('logs that a change came from the AI client, with its name', function () {
    Log::spy();

    $user = User::factory()->create();
    $token = connectedAppAccessToken($user, oauthApp('Claude'));

    mcpRequest($token, 'tools/call', ['name' => 'update_my_profile', 'arguments' => ['name' => 'Ada King', 'email' => $user->email]])
        ->assertOk()
        ->assertJsonPath('result.isError', false);

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'Profile updated via MCP (Claude).'
        && $context['user_id'] === $user->id
        && $context['channel']['kind'] === 'mcp'
        && $context['channel']['client_name'] === 'Claude'
        && $context['changed'] === ['name'])->once();
});

it('shares the AI client id, but not its self-declared name, with every log line', function () {
    $user = User::factory()->create();
    $claude = oauthApp('Claude');
    $token = connectedAppAccessToken($user, $claude);

    mcpRequest($token, 'tools/call', ['name' => 'show_my_profile', 'arguments' => new stdClass])->assertOk();

    expect(Context::get(ShareChannel::CONTEXT_KEY))->toBe(['kind' => 'mcp', 'client_id' => (string) $claude->getKey(), 'client_name' => null]);
});

it('logs that a change came from the web, and shares the web channel', function () {
    Log::spy();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Ada King', 'email' => $user->email])
        ->assertRedirect();

    expect(Context::has(ShareChannel::CONTEXT_KEY))->toBeTrue()
        ->and(Context::get(ShareChannel::CONTEXT_KEY)['kind'])->toBe(ChannelKind::Web->value);

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'Profile updated via Web.'
        && $context['channel']['kind'] === 'web'
        && $context['channel']['client_id'] === null)->once();
});
it('checks permissions stored on the web guard when an AI client calls a tool', function () {
    $admin = protectedUser();
    $token = $admin->createToken('Laptop', ['api', 'mcp:use'])->accessToken;

    mcpRequest($token, 'tools/call', ['name' => 'list_roles', 'arguments' => new stdClass])
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.roles.0.name', fn (string $name): bool => $name !== '');
});

it('refuses a tool until the user has verified their email, as the web pages do', function () {
    $admin = userWithPermissions([SystemPermission::ManageRolesResource->value]);
    $admin->forceFill(['email_verified_at' => null])->save();
    $token = connectedAppAccessToken($admin, oauthApp('Claude'));

    mcpRequest($token, 'tools/call', ['name' => 'create_role', 'arguments' => ['name' => 'auditor']])
        ->assertOk()
        ->assertJsonPath('result.isError', true)
        ->assertJsonPath('result.content.0.text', fn (string $text): bool => str_contains($text, 'has not verified their email address'));

    expect(Role::query()->where('name', 'auditor')->exists())->toBeFalse();

    $admin->markEmailAsVerified();
    // Every request in one test shares the app, so the guard would still answer with the user it
    // loaded for the request above, unverified. A real request starts with no guard.
    $this->app['auth']->forgetGuards();

    mcpRequest($token, 'tools/call', ['name' => 'create_role', 'arguments' => ['name' => 'auditor']])
        ->assertOk()
        ->assertJsonPath('result.isError', false);
});

it('lets a user correct a mistyped email address before verifying it', function () {
    $user = User::factory()->unverified()->create(['email' => 'ada@exmaple.com']);
    $token = $user->createToken('Laptop', ['api', 'mcp:use'])->accessToken;
    $arguments = ['name' => $user->name, 'email' => 'ada@example.com'];

    mcpRequest($token, 'tools/call', ['name' => 'show_my_profile', 'arguments' => new stdClass])
        ->assertOk()
        ->assertJsonPath('result.isError', false);

    $confirmationToken = mcpRequest($token, 'tools/call', ['name' => 'update_my_profile', 'arguments' => $arguments])
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->json('result.structuredContent.confirmation_token');

    mcpRequest($token, 'tools/call', ['name' => 'update_my_profile', 'arguments' => [...$arguments, 'confirmation_token' => $confirmationToken]])
        ->assertOk()
        ->assertJsonPath('result.structuredContent.confirmed', true);

    expect($user->fresh())
        ->email->toBe('ada@example.com')
        ->email_verified_at->toBeNull();
});

it('opens only the profile tools to a user who has not verified their email', function () {
    $open = collect(signedInToolClasses())
        ->filter(fn (string $tool): bool => (new ReflectionClass($tool))->getAttributes(AllowsUnverifiedEmail::class) !== [])
        ->values()
        ->all();

    expect($open)->toBe([ShowMyProfileTool::class, UpdateMyProfileTool::class]);
});
