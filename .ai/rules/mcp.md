---
paths:
    - 'app/Mcp/**'
---

# MCP tools

A tool lets an AI client act as the signed-in user. It is delivery code, like a controller: authorize, validate, call one Query or Action, return structured content. `php artisan make:mcp-tool {Feature}/{Name}Tool` starts one, and creating the file registers it. Copy `CreateRoleTool`, `ListRolesTool`, or `DeleteRoleTool`. `ArchitectureTest` checks the names, annotations, and order, and says what is missing. Read `.ai/rules/mcp-server.md` as well for guests, unverified users, or a new scope.

## Parity

Whatever a signed-in user can do on a page, they can do through a tool, with the same ability, validation rules, and Action or Query, and the same search and filters. One left out is listed in `config/shipkit.php` under `architecture.without_mcp_tool` with its own true reason, such as that a password would pass through the conversation. Leaving one out is the user's decision.

## Authorize, then call the domain

- `Gate::forUser($user)->authorize(...)` comes first, with only `$user = $request->user();` before it, under `/** @var User $user */` when an Action or Query takes the user. Never take the acting user from the arguments.
- Share validation with the Form Request through a trait, such as `App\Concerns\ProfileValidationRules`, and word messages so a client can act on them, with an example.
- "Not found" and a refusal tell a caller whether a record exists. When some records are hidden from some who pass `viewAny`, authorize the ability that sees them, or answer "not found" for both.

## Describe the result

Declare `schema()` and `outputSchema()`, and return `Response::structured()` with every field listed one by one: no whole model, secret, or other user's data. Mark it `#[IsReadOnly]`, `#[IsDestructive]`, or `#[IsDestructive(false)]`, and `#[IsIdempotent]` only when repeating it changes nothing more.

A tool that writes runs its work through `ReportsDomainExceptions::reportingDomainExceptions()`, so a broken rule reaches the client as `{field}: {message}` instead of an internal error.

## Confirm consequential actions

An action is consequential when it costs money, cannot be undone, or affects another person directly, such as their access. Mark it `#[IsDestructive]`, type-hint `App\Mcp\Support\ConsequentialActionConfirmation` in `handle()`, and run it through `confirmBeforeActing()`:

- The first call changes nothing and returns a `summary`, which names what changes, and a `confirmation_token`. The summary closure calls the model's `ensure...()` method, so a call that would be refused says so now.
- The call with the token acts, once, within ten minutes, for the same user and arguments. Repeating it returns the first result. This needs a cache every worker shares.
- When only some arguments are risky, such as changing an email, confirm only that branch, and name every change in the summary.

## Record which client acted

Type-hint `App\Support\Channel` and pass it to the Action after its subject, as `UpdateProfileAction` takes it. The Action logs it after the write with `$channel->logInfo('Role created', [...])`. Trust its `client_id`, never its `client_name`.
