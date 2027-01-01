---
paths:
    - 'app/Mcp/**'
---

# MCP tools

An MCP tool lets an AI client (Claude, ChatGPT, Codex) act as the signed-in user. A tool is delivery code, like a controller: it authorizes, validates, calls one Query or Action, and returns structured content. Read `.ai/rules/mcp-server.md` as well for a tool signed-out visitors may call, one an unverified user may call, or a new scope.

## What the architecture check covers

`tests/ShipKit/ArchitectureTest.php` ("follows the MCP tool conventions" and "keeps each kind of class in its standard folder") fails on a class in `app/Mcp/Tools` that extends `Tool` and:

- sits outside `app/Mcp/Tools/{Feature}`, or is not named `{Name}Tool`;
- lacks a snake_case `#[Name]`, a `#[Title]`, or an explicit `#[IsReadOnly]` or `#[IsDestructive(true|false)]`;
- is not registered in a server under `app/Mcp/Servers`: listed in it, or discovered by it from `app/Mcp/Tools/{Feature}`;
- does not call `Gate::forUser($user)->authorize()` before anything but `$user = $request->user();`;
- uses `DB`, or queries a model by import or by its full name;
- declares no `outputSchema()`;
- is `#[IsDestructive]` without type-hinting `ConsequentialActionConfirmation` and calling `confirmBeforeActing()`;
- is registered in a server marked `#[ForGuests]` without being `#[IsReadOnly]`.

It does not see these, so review them: validating with the shared rules and writing messages a client can act on, listing every result field one by one, using `ReportsDomainExceptions`, never taking the acting user from arguments, and an honest `#[IsIdempotent]`.

## Give a signed-in user's actions a tool

Whatever a signed-in user can do in the web app, an AI client acting as them can do too, unless the project records why not. A tool is the default for every Action and Query; `tests/ShipKit/ArchitectureTest.php` ("gives every Action and Query an MCP tool, or records why not") fails on one no class in `app/Mcp/Tools` uses, until it is listed in `config/shipkit.php` under `architecture.without_mcp_tool` as path => reason. Give the reason that is true of that one class, such as that a password would pass through the conversation; "not needed" is not a reason. The check also fails on an empty reason, and on an entry whose file is gone or now has a tool. Whether to leave a tool out is the user's decision.

The tool uses the policy ability, validation rules, and Action or Query the web controller uses. The check does not see a page action with no Action or Query behind it, such as one Fortify handles, nor a tool that offers less than its page, such as a list without the page's search, so review those.

## Put each tool in its feature's folder

A tool is `app/Mcp/Tools/{Feature}/{Name}Tool.php`, named after what it does (`ShowMyProfileTool`), with a snake_case `#[Name]` such as `show_my_profile` and a short `#[Title]`. Creating the file registers it: `App\Mcp\Servers\AppServer` offers every tool in `app/Mcp/Tools/{Feature}`, in path order, through `App\Mcp\Concerns\DiscoversTools`. A guest server still lists its tools in `$tools`, and `AppServer` leaves those out. Shared tool behaviour lives in `app/Mcp/Concerns` (traits) and `app/Mcp/Support` (classes a tool type-hints, such as `ConsequentialActionConfirmation`). `php artisan make:feature {Name}` creates a feature's tool folder (`--without-mcp` leaves it out); `--mcp` adds it to a feature that already exists. `php artisan make:mcp-tool {Feature}/{Name}Tool` starts a tool from `stubs/mcp-tool.stub`, which refuses every call until it names a policy ability.

## Authorize first, then read or write through the domain

In `handle()`, the first thing a tool does is `Gate::forUser($user)->authorize(...)` against the same policy the web app uses, with `$user = $request->user()` as the only statement before it, under `/** @var User $user */` when an Action or Query takes the user: the route's authentication makes that true, whatever PHPStan's hint says about inline `@var`. Naming the user explicitly keeps the check from depending on which guard is the default. `Gate::inspect()` never throws, so it does not count. Then validate the arguments with the same rules the matching Form Request uses (share them through a trait such as `App\Concerns\ProfileValidationRules`), with messages an AI client can act on: say what to send, with an example. Then call one Query object to read or one Action to write or cause a side effect. A tool never uses `DB`, queries a model, or saves, deletes, or notifies itself, and never takes the acting user from its arguments.

A tool that looks a record up first authorizes an ability that proves the caller may know the record exists, because a "not found" answer and a refusal tell them apart. The class-level `viewAny` does that only when everyone who passes it may see every record the lookup can find. Where some are hidden, such as drafts from readers, following `delete_role` with `viewAny` would reveal them: authorize the ability that sees or changes them, or answer the same "not found" for a record the caller may not see.

## Describe the tool and its result

Declare `schema()` for the input and `outputSchema()` for the result, and return `Response::structured()` listing every exposed field one by one, never a whole model, a secret, or another user's data. Annotate explicitly, because MCP clients treat a tool that is not read-only and does not say otherwise as destructive: `#[IsReadOnly]` for a tool that changes nothing, `#[IsDestructive]` for a consequential one, `#[IsDestructive(false)]` for a harmless write, and `#[IsIdempotent]` when repeating the call has no further effect.

## Report broken rules as `field: message`

Laravel MCP turns any exception other than validation and authorization into "An internal server error occurred.". A tool that writes runs its work through `ReportsDomainExceptions::reportingDomainExceptions()`, so a `DomainException` reaches the AI client as `{field}: {message}` and the client can explain it. A read-only tool that cannot break a rule does not need it.

## Confirm consequential actions

A tool is **consequential** when its effect costs money, cannot be undone, or affects another person directly, such as their account, access, or booking: placing an order, charging a card, cancelling a booking, deleting a record. An edit to a shared record that can be edited back is not. Mark it `#[IsDestructive]`, so AI clients ask the user before calling it, type-hint `App\Mcp\Support\ConsequentialActionConfirmation` in `handle()`, and run its action through `confirmBeforeActing()`:

- The first call returns a `summary` and a `confirmation_token` and changes nothing. The summary names what changes, not ids. When the act would certainly be refused, the first call says so instead: the summary closure calls the model's `ensure...()` method that the Action relies on, never a copy of the rule.
- The call with the token acts. The token lasts ten minutes, is bound to the tool, the exact arguments, and the user, and is single-use.
- Repeating the confirmed call returns the first result without acting again, so a retry never orders twice. The server does this before the tool runs, so no tool writes anything for it.

The token proves the model saw this exact summary; the human gate is the AI client's own approval prompt for destructive tools. Single use needs a cache every worker shares and that does not evict early (database or Redis), because the lock and the first result live there.

## Confirm one risky argument

A tool need not confirm every call. When only some calls are consequential, such as `update_my_profile` changing the email while a name change is harmless, run only that branch through `confirmBeforeActing()` and apply the rest directly. The tool is still `#[IsDestructive]`, because a client cannot tell which calls confirm. Declare `confirmation_token` in the input schema, let the output schema describe both the result and the confirmation fields, and make the summary name every change the confirmed call will make.

## Record which client acted

`App\Http\Middleware\ShareChannel` puts the request's `App\Support\Channel` into Laravel's `Context` (kind and OAuth client id), so every log line records where a change came from. A controller or tool type-hints `Channel` to receive it, with the client's name filled in, and passes it to the Action as an explicit parameter after the subject, as `UpdateProfileAction` does. The Action records it once its write succeeds, with `$channel->logInfo('Role created', [...])` or on its own record; every write Action takes it, and Actions never read the request or the context to find it. Trust the `client_id`, never the `client_name`: the name is whatever the client called itself when it registered.
