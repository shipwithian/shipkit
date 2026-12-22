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

Create a feature with `php artisan make:feature {Name}`, and update its rule file, `.ai/rules/features/{feature}.md`, when it gains a term, an invariant, an Action, a Query, or an exception. Copy the shape of real classes rather than inventing one: `CreateRoleAction`, `RoleListQuery`, `Role`, and `RoleController`. `app/Actions/Fortify` and the starter kit's `app/Concerns` keep Fortify's conventions. ShipKit's own machinery (`app/Support`, the `shipkit:*` commands, `config/shipkit.php`) is ordinary application code the project owns; ShipKit never updates a project after it is created.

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
- **MCP** (`.ai/rules/mcp.md`): the app is an MCP server at `/mcp`, where AI clients act as the signed-in user. A tool authorizes first, calls one Query or Action, and confirms a consequential write. When planning a feature, suggest which operations people would do through an AI client; the user decides.

## Workflow

- **Worktree first.** Before the first edit, run `php artisan shipkit:worktree {name}` from the main checkout and move the session into the folder it prints (in Claude Code, `EnterWorktree` with its `path`), unless it already runs in one. One session builds one change (`.ai/rules/branches.md`).
- **Plan a new feature before building it**: new user-facing behaviour, or work that adds a business term, an invariant, or a table. Without a ticket, plan first (`/plan`): read the code, settle scope, vocabulary, invariants, and AI-client access with the user, through `grilling` when much is open, and wait for them to accept. Bug fixes, refactors, copy, styling, and small changes go straight to work.
- **Skills by situation**: `new-feature` for a new area, `diagnosing-bugs` for a bug, `verify-app` to prove behaviour in the running app, `domain-modeling` for its language, `retro` and `correct` when a correction repeats. Only when the user asks for GitHub Issues or invokes them, for large, multi-session, or unattended work: `to-spec` → `to-tickets` → `implement` (`.ai/issue-tracker.md`).
- **Test** by feature (`.ai/rules/tests.md`). Every invariant change and bug fix has a regression test shown failing without the change (how: the `implement` skill).
- **Check**: `composer fix` repairs style; `composer ci:check` runs everything but the browser tests, and `composer test:browser` those, when anything under `resources/js` or `resources/css` changed.
- **Ship** each small, complete increment as soon as it is green, without waiting for the user to look: they review in production. Agents push only through `php artisan shipkit:ship`, which rebases, runs `composer ci:check`, pushes to the trunk (`main` unless `php artisan config:show shipkit.workflow.trunk` says otherwise), and reviews what it pushed. There are no pull requests. Unfinished work ships switched off (`.ai/rules/flags.md`), a broken trunk is reverted before anything else, and open `review` issues are fixed before new work. The review is feedback, not a gate.
- **Show the output**: after the deploy, lead with the output table (`.ai/rules/general.md`). The user judges what the change delivers; proving how it was built is your job.
- **Never weaken, skip, or work around a check to get a change pushed.** A change to a check, a test listed in `.ai/rules/enforcement.md`, or agent guidance says why in its commit message. Deleting a listed test, removing or commenting out tests in it, or skipping them also needs a `Weakens-check: <TestName> <reason>` trailer naming each one; `shipkit:checks` refuses it otherwise, both in `shipkit:ship` and in CI. The checks in `tests/ShipKit` belong to the project: change one deliberately, and record an exception in `config/shipkit.php` with its reason.
- **Decisions**: a new dependency, an unclear ticket, or a ticket breakdown is the user's to decide, so ask when they are present. In an unattended run, write the question as a comment on the ticket, relabel it `ready-for-human`, and move on to the next `ready-for-agent` ticket.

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

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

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

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>
