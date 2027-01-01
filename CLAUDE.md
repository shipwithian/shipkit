<laravel-boost-guidelines>
=== .ai/shipkit/architecture rules ===

# Laravel with Actions and Queries

ShipKit is a standard Laravel application with a few disciplines that its own tests enforce. Writes go through Actions, reads through Query objects, models guard their own invariants, and controllers coordinate HTTP:

```text
Write: Form Request → Controller → Action → Eloquent model → Database
Read:  Controller → Query object → Eloquent model → Database
```

This page is the summary. The path rules in `.ai/rules/`, mapped by `.ai/rules/index.md`, hold the detail: read every rule whose globs match a file before planning or editing it. They are the project's own; edit them in place when its practice changes. `.ai/rules/enforcement.md` pairs each rule with the check that enforces it, and adding a check beats adding a rule.

## Structure and features

A **feature** is an area of the app with its own vocabulary and rules, such as `AccessControl`, `Auth`, or `Settings`. It is a folder name used everywhere the feature appears: `app/Actions/{Feature}`, `app/Queries/{Feature}`, `app/Http/Controllers/{Feature}`, `app/Http/Requests/{Feature}`, `app/Http/Props/{Feature}`, `app/Mcp/Tools/{Feature}`, and `tests/Feature/{Feature}`; its pages are in `resources/js/pages/{feature}/`. Every other class sits in Laravel's standard folder for its kind: `app/Models`, `app/Policies`, `app/Exceptions`, `app/Services`, and so on, created when first needed.

Create a feature that keeps a list with `php artisan make:feature-resource {Name} {Model} {field:type ...}`, which writes it whole, page, tools, and tests included; any other with `php artisan make:feature {Name}` and Laravel's own generators (`--no-interaction`). Then update its rule file, `.ai/rules/features/{feature}.md`, when it gains a term, an invariant, an Action, a Query, or an exception. Copy the shape of real classes rather than inventing one: `CreateRoleAction`, `RoleListQuery`, `Role`, and `RoleController`. `app/Actions/Fortify` and the starter kit's `app/Concerns` keep Fortify's conventions. ShipKit's own machinery (`app/Support`, the `shipkit:*` commands, `config/shipkit.php`) is ordinary application code the project owns; ShipKit never updates a project after it is created.

## Actions, Queries, and invariants

- **Action** (`.ai/rules/actions.md`): one named write, `{Verb}{Model}Action`, with a single `handle()`. It takes typed values, with the acting user first as `$actor` when it needs one, never a Form Request, and returns no HTTP response. It owns the transaction of a multi-step write and causes side effects only after the write succeeds. Small model-local changes stay on the model.
- **Query** (`.ai/rules/queries.md`): one read with a single `handle()`, which eager loads what the response needs and never writes. Every read behind a page, list, or API response goes through one.
- Actions, Queries, models, and policies never read `auth()` or `request()`.
- **Invariants** (`.ai/rules/domain.md`) hold for every caller, apart from authorization. A rule about one model is an `ensure...()` method called from its `guardCreate()`, `guardUpdate()`, or `guardDelete()`, with `use GuardsInvariants;`. A rule about a relationship sits on a pivot model with `GuardsPivotInvariants`, attached with `->using()` on both sides. A rule that spans several models stays in the Action. Each throws its own named exception extending `DomainException`.
- **Services** hold shared logic, a named calculation, or an external capability, never a catch-all `{Model}Service`. **Events** are completed facts, such as `{Model}Created`; workflow never hides in observers.

## HTTP, frontend, and AI clients

- **Controllers**: `Gate::authorize()` first, then one Action or Query, then the response; no `DB` or model queries. Route model binding does not replace authorization. Form Requests validate and never authorize. Routes carry authentication, verification, and throttling, never permission middleware.
- **Names**: URLs, route names, and page folders are named after the resource, never the role that uses them: `/orders`, not `/staff/orders`.
- **Responses** (`.ai/rules/responses.md`) list every exposed field and never a secret. Inertia props are typed classes in `app/Http/Props`; run `composer types:generate` for their TypeScript types, which are never hand-written.
- **Frontend** (`.ai/rules/js.md`, `.ai/rules/design.md`): build from the shadcn/ui primitives in `resources/js/components/ui`, adding a missing one with `npx shadcn@latest add {name}`, never from raw elements. A save button waits for changes (`processing || !isDirty`), each labelled field is a `FormField`, lists use the shared list components, navigation items have a lucide icon, and colours come from the tokens in `resources/css/app.css`. A new public page starts from the brand or one named reference, never generic defaults.
- **MCP** (`.ai/rules/mcp.md`): the app is an MCP server at `/mcp`, where AI clients act as the signed-in user. A tool authorizes first, calls one Query or Action, and confirms a consequential write. Whatever a user can do on a page they can do through a tool: build the tool with the page, or record in `config/shipkit.php` why not.

## Workflow

- **Worktree first.** Before the first edit, run `php artisan shipkit:worktree {name}` from the main checkout and move the session into the folder it prints (in Claude Code, `EnterWorktree` with its `path`), unless it already runs in one. One session builds one change (`.ai/rules/branches.md`).
- **The request is the go-ahead.** "Build X" asks for X planned, built, tested, shipped, and shown, without stopping in between. Plan first when the work adds user-facing behaviour, a business term, an invariant, or a table: read the code, then write the vocabulary, invariants, abilities, AI-client tools, and assumptions into the feature's rule file, where the plan outlives the session. Choose the option that is easiest to reverse and list it under "Assumed" when you report. Stop for the user only when a wrong guess could not be undone: losing data that exists, charging or messaging real people, a new dependency, or two readings of the request that lead to different products. Then build everything that does not depend on the answer, and ask for the rest in one message. When the user asks to plan or discuss first, do that.
- **Done means delivered.** A feature is finished when every line of "What a finished feature includes" in the `new-feature` skill holds, not when the code is written.
- **Several agents.** Work that splits into independent slices, or several requests at once, goes through the `parallel-build` skill: one lead, one worktree and one slice per agent.
- **Skills by situation**: `new-feature` for a new area, `recipes` for photos, private links, large uploads, unsubscribing, and boards, `diagnosing-bugs` for a bug, `verify-app` to prove behaviour in the running app, `domain-modeling` for its language, `retro` and `correct` when a correction repeats. Only when the user asks for GitHub Issues or invokes them, for large, multi-session, or unattended work: `to-spec` → `to-tickets` → `implement` (`.ai/issue-tracker.md`).
- **Test** by feature (`.ai/rules/tests.md`). Every invariant change and bug fix has a regression test shown failing without the change, recorded in the commit message (how: the `tests` rule).
- **Check**: `composer fix` repairs style; `composer ci:check` runs everything but the browser tests, and `composer test:browser` those, when anything under `resources/js` or `resources/css` changed.
- **Ship** each small, complete increment as soon as it is green, without waiting for the user to look: they review in production. Agents push only through `php artisan shipkit:ship`, which rebases, runs `composer ci:check`, and the browser tests when the frontend changed, pushes to the trunk (`main` unless `php artisan config:show shipkit.workflow.trunk` says otherwise), and reviews what it pushed. There are no pull requests. Unfinished work ships switched off (`.ai/rules/flags.md`), a broken trunk is reverted before anything else, and a session fixes the `review` issue its push raised before it goes on. The review is feedback, not a gate.
- **Show the output**: after the deploy, lead with the output table (`.ai/rules/general.md`). The user judges what the change delivers; proving how it was built is your job.
- **Never weaken, skip, or work around a check to get a change pushed.** A change to a check, a test listed in `.ai/rules/enforcement.md`, or agent guidance says why in its commit message. Deleting a listed test, removing or commenting out tests in it, or skipping them also needs a `Weakens-check: <TestName> <reason>` trailer naming each one; `shipkit:checks` refuses it otherwise, both in `shipkit:ship` and in CI. The checks in `tests/ShipKit` belong to the project: change one deliberately, and record an exception in `config/shipkit.php` with its reason.
- **Questions from a ticket** go on the ticket: in an unattended run, comment the question, relabel it `ready-for-human`, and move on to the next `ready-for-agent` ticket.

=== .ai/shipkit/subagents rules ===

# Models and effort

Pick the cheapest tier and lowest effort that finishes the task reliably, retries included. A user or project instruction about models always wins.

| Work                                                     | Tier           | Claude Code | Effort          |
| -------------------------------------------------------- | -------------- | ----------- | --------------- |
| Searches, lookups, summaries, logs, mechanical edits     | Lightweight    | `haiku`     | medium to xhigh |
| Routine implementation, refactors, tests                 | Balanced       | `sonnet`    | low to high     |
| Code review, tricky debugging, planning                  | Deep reasoning | `opus`      | low to medium   |
| The most ambitious technical or research work, sparingly | Frontier       | `fable`     | low to xhigh    |

- Name the model and effort on every sub-agent you spawn, and say why in one line. Never pass `max`.
- Prefer ShipKit's agent definitions, which pin both (installed by `php artisan shipkit:agents`, overridden in `config/shipkit.php` under `agents`): `shipkit-explorer` for searches, `shipkit-standards-reviewer` and `shipkit-spec-reviewer` for `review-diff`. A client without agent definitions takes the matching tier from the table.
- When a sub-agent fails, check first whether it lacked context or a way to verify its work. Then raise effort one step, and at the top of the range move up a tier.
- Only the user can change the session's own model. When a workflow skill starts on a tier that does not suit it, say so once per skill, in one line, and carry on, but never when the user chose the model for this work: `to-spec`, `to-tickets`, `grilling`, `domain-modeling`, and `diagnosing-bugs` suit deep reasoning; `implement`, `new-feature`, `verify-app`, `retro`, and `correct` suit balanced. When `implement` keeps failing the same way, suggest `diagnosing-bugs` on a deep-reasoning model instead of retrying. Plan on a deep-reasoning model, then build on a balanced one; `review-diff` sets its reviewers' models itself.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Formatting

- Format with `composer fix` after changing code. It runs Rector, Pint, and the frontend formatter and linter, the same tools `composer ci:check` checks, so a green `composer fix` leaves nothing for `ci:check` to reject on style.
- Run it on the whole project rather than Pint alone: `ci:check` fails on Rector and frontend findings that Pint does not fix.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.
- Before handing work back, run `composer ci:check` yourself: it runs the complete suite with every other check. Never ask the user to run the suite.

</laravel-boost-guidelines>
