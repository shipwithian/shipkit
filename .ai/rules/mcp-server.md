---
paths:
    - 'app/Mcp/Servers/**'
    - 'app/Mcp/Methods/**'
    - 'app/Mcp/Support/**'
    - 'app/Mcp/Concerns/**'
    - 'config/mcp.php'
    - 'routes/ai.php'
---

# MCP server

How the servers themselves work: who may act, guests, clients, and scopes. Writing a tool for signed-in users needs only the `mcp` rule.

## Only verified users act

The app's server runs every tool through `App\Mcp\Methods\CallToolWhenVerified`, which refuses a user whose email address is not verified, as the `verified` middleware does on the web. Only the profile tools carry `#[App\Support\Mcp\AllowsUnverifiedEmail]`, so a mistyped address can be corrected; `McpEndpointTest` pins that list.

## Override a protocol method in `app/Mcp/Methods`

A class that changes how the server answers an MCP protocol method, such as `tools/call`, lives in `app/Mcp/Methods`, extends Laravel MCP's method class, and is registered with `addMethod()` in the server's `boot()`. Use one only for behaviour every tool must share; anything one tool does stays in the tool.

It is delivery code, like a tool, and runs before one. Laravel MCP hands it the JSON-RPC message and the server context, neither of which carries the user, so `CallToolWhenVerified` reads the user from the MCP request, `Laravel\Mcp\Request::user()`, exactly as a tool's `$request->user()` does. Nothing below delivery may do the same: `ArchitectureTest` refuses ambient request state in Actions, Queries, models, and `app/Mcp/Support`.

## Tools for signed-out visitors

A server marked `#[App\Support\Mcp\ForGuests]` is for visitors who have not signed in, such as `App\Mcp\Servers\PublicServer` at `/mcp/public`. Its route has no authentication middleware and a per-address rate limit (`throttle:mcp-public`). Every tool it registers is `#[IsReadOnly]`. A guest tool still authorizes first, with `Gate::forUser($user)` where `$user` is null, against an ability whose closure or policy method takes `?User`. It returns only what anyone may read: public facts such as a menu or opening hours. Never return a user's data, other users' data, or anything an anonymous caller could use to enumerate accounts. Never register one tool in both a guest server and the signed-in server; give the guest version its own tool.

## Redirects and client identity

An AI client registers itself, so anything it declares is unverified. `config/mcp.php` limits where a client may send the user after approval to `https://claude.ai`, `https://chatgpt.com`, and localhost, plus `MCP_REDIRECT_DOMAINS` (comma-separated, with scheme); the consent screen shows that destination. A `*` in `MCP_REDIRECT_DOMAINS` is ignored, because it would let any site register as a trusted client and collect consent.

## Scopes

`/mcp` requires the `mcp:use` scope. A self-registered AI client is limited to `mcp:use`, so it never reaches `/api/v1`; a personal access token carries both `api` and `mcp:use`. Add a scope to `App\Enums\ApiScope` with a description the consent screen shows.

## Answer a repeated confirmation

The token is the idempotency key. `App\Mcp\Methods\CallToolWhenVerified` answers a repeat before the tool runs, so it still works when acting changed what the tool checks (the record is deleted, the email is now taken) and no tool writes anything for it. The repeat must send the same arguments as the confirmed call, from the same user to the same tool, before the token expires; it runs nothing, so it does not authorize again. A repeat that arrives while the first is still running answers "still being processed"; the lock lasts at most two minutes, so a crashed worker cannot block its token for longer.
