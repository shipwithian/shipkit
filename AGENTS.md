<laravel-boost-guidelines>
=== .ai/shipkit/architecture rules ===

# Laravel with Actions and Queries

ShipKit is a standard Laravel application: the folders of Laravel's React starter kit, with a few disciplines on top that its own architecture tests enforce. Writes go through Actions, reads go through Query objects, models guard their own invariants, and controllers coordinate HTTP.

```text
Write: Form Request → Controller → Action → Eloquent model → Database
Read:  Controller → Query object → Eloquent model → Database
```

A **feature** is an area of the app with its own vocabulary and rules, such as `AccessControl`, `Auth`, or `Settings`. It is a folder name, used everywhere the feature appears: `app/Actions/{Feature}`, `app/Queries/{Feature}`, `app/Http/Controllers/{Feature}`, `app/Http/Requests/{Feature}`, `app/Http/Props/{Feature}`, and `tests/Feature/{Feature}`. Copy the shape of real classes rather than inventing one: `CreateRoleAction`, `RoleListQuery`, `Role`, and `RoleController` in `AccessControl`.

## Structure

```text
app/
├── Actions/
│   ├── Fortify/           Fortify's own actions, as Laravel ships them
│   └── {Feature}/         Create{Model}Action, Update{Model}Action, Delete{Model}Action
├── Queries/{Feature}/     {Model}ListQuery
├── Models/                every Eloquent model, User included
├── Policies/              {Model}Policy, discovered by Laravel's naming convention
├── Exceptions/            {Model}CannotBeUpdated, one class per broken rule
├── Mcp/
│   ├── Servers/           the MCP server at /mcp
│   └── Tools/{Feature}/   {Name}Tool, acting as the signed-in user
├── Notifications/, Concerns/, Providers/
└── Http/
    ├── Controllers/       {Feature}/{Model}Controller, Api/V1/{Model}Controller
    ├── Requests/          {Feature}/Store{Model}Request, Api/V1/...
    ├── Props/             SharedProps, {Feature}/{Page}Props, {Feature}/{Model}ListItem
    └── Resources/         Api/V1/{Model}Resource

resources/js/pages/{feature}/    pages and partials, see .ai/rules/js.md
resources/js/types/generated.ts  payload types generated from app/Http/Props
tests/Feature/{Feature}/         feature tests, see .ai/rules/tests.md
```

Every class lives in Laravel's folder for its kind, and `tests/ShipKit/ArchitectureTest.php` fails on an Action outside `app/Actions/{Feature}`, a Query outside `app/Queries/{Feature}`, or a model outside `app/Models`. Features are discovered from the folders of `app/Actions` and `app/Queries`. Create one with `php artisan make:feature {Name}`, which also scaffolds its rule file and index row. Each feature's rule file, `.ai/rules/features/{feature}.md`, lists its vocabulary, its invariants and where each is enforced, and its Actions and Queries; update it when the feature gains a term, an invariant, or a class.

`app/Actions/Fortify` and `app/Concerns` keep Fortify's and the starter kit's conventions, because Fortify names those classes and their methods. ShipKit's own machinery is ordinary application code, owned by the project like everything else: `DomainException` in `app/Exceptions`, the guard traits in `app/Concerns`, the `shipkit:*` commands in `app/Console/Commands`, and the architecture checker, guarded builder, and flag registry in `app/Support`. It reads the guarded models from `config/shipkit.php`. ShipKit never updates a project after it is created.

## Actions and invariants

An Action is one named write, `{Verb}{Model}Action`, with a single `handle()` method. It takes the typed values it needs, and when it needs to know who is acting, the actor is an explicit first parameter named `$actor` that the controller passes as `$request->user()`; Actions, Queries, models, and policies never read `auth()` or `request()`. It never accepts a Form Request or returns an HTTP response. It owns the transaction for a multi-step write, and dispatches events and other side effects only after the write succeeds. Details: `.ai/rules/actions.md`.

Use an Action for a named workflow: it creates a record, changes state, coordinates several models or systems, needs a transaction, or deserves its own test. Keep small model-local changes on the model.

Business invariants hold for every caller, independently of authorization. A policy decides whether this actor may attempt the operation; the invariant decides whether the operation is valid at all.

- A rule about one model's own state is an `ensure...()` method on the model, called from its `guardCreate()`, `guardUpdate()` and `guardDelete()` overrides, with `use GuardsInvariants;`. The trait runs those guards on every create, save, and delete, even with model events silenced, and refuses query-builder bulk writes.
- A rule about a relationship ("a protected role keeps its protected permissions") sits on a pivot model that uses `GuardsPivotInvariants`, attached with `->using()` on both sides of the relation.
- A rule that spans several models or systems stays in the Action.
- Every invariant throws a named exception in `app/Exceptions` extending `DomainException`; `bootstrap/app.php` renders it as a validation error.

Cascades, row locks, and the full pattern: `.ai/rules/domain.md`.

## HTTP boundary

- Controllers coordinate HTTP: `Gate::authorize()` as the first statement, then one Action for a write or one Query object for a read, then the response. They do not query models or use `DB`. Route model binding does not replace authorization.
- Form Requests validate and normalize input only. They never authorize.
- Routes apply authentication, verification, and throttling, never permission middleware.
- URLs, route names, and page folders are named after the feature and resource, never the role that uses them: `/orders` and `pages/orders/`, not `/staff/orders` or `pages/admin/`. Who may open a page is its policy's decision, and whether a link shows is the abilities' decision.
- API resources and Inertia props list every exposed field and never a secret. Inertia props are typed PHP classes in `app/Http/Props`, and the frontend imports the TypeScript types `composer types:generate` produces from them; payload types are generated, never hand-written.

Details: `.ai/rules/controllers.md`, `requests.md`, `routes.md`, `policies.md`, `responses.md`.

## Reads, models, services, events

- A Query object lives in `app/Queries/{Feature}/`, exposes one `handle()`, takes the trusted actor and typed filters, eager loads what the response needs, returns models or a paginator, and never writes. Every read behind a page, list, or API response goes through one; controllers never query the database themselves. Details: `.ai/rules/queries.md`.
- Eloquent models own persistence, relationships, casts, scopes, small model-local behavior, and their `ensure...()` invariants.
- Services are for logic shared across Actions, a named calculation, or an external capability. Avoid catch-all `{Model}Service` classes.
- Events represent completed facts, such as `{Model}Created`. Do not hide workflow in observers; the one exception is a model's own guards.

## Frontend

Screens are built from the shadcn/ui primitives in `resources/js/components/ui` (`Button`, `Input`, `Label`, `Select`, `Table`, `Dialog`, and the rest), never hand-built `<button>`, `<input>`, `<label>`, `<select>`, `<textarea>`, `<table>`, or `<dialog>` elements. A missing primitive is added with `npx shadcn@latest add {name}`, and a primitive is adapted with its variants and `className`. A form that edits or creates something keeps its save button disabled until it has changes (`processing || !isDirty`), list pages use the shared list components, and every navigation item has a lucide icon. Colours come from the theme tokens in `resources/css/app.css`, each labelled field is a `FormField`, and a new public page starts from the project's brand or one named reference, never from generic defaults. Details: `.ai/rules/js.md`, `.ai/rules/design.md`.

## AI clients

The app is an MCP server at `/mcp`: AI clients connect through OAuth and call tools as the signed-in user. A tool is delivery code like a controller: it authorizes first, then calls one Query or Action, and a consequential tool confirms before acting. Details: `.ai/rules/mcp.md`. When planning a feature or a user-facing operation, suggest whether users would act on it or ask about it through an AI client, and which operations would be tools; the user decides.

## Testing and checks

Feature tests are the main confidence layer, organized by feature. Test Actions and Query objects directly for invariants with several branches or non-trivial filtering. Details: `.ai/rules/tests.md`.

Before shipping, run `composer ci:check`, which runs every check except the browser tests, and `composer test:browser` as well when anything under `resources/js` or `resources/css` changed, and once it is green commit and ship with `php artisan shipkit:ship`, without waiting for the user to look: they review in production. After the deploy, lead with the output table ("Show the output" in `.ai/rules/general.md`): the user judges what the change delivers, and proving how it was built is your job. `composer fix` repairs formatting and Rector findings. The layout and boundary rules live in `tests/ShipKit` (`tests/ShipKit/ArchitectureTest.php`) and belong to the project: change one deliberately, with the reason in the commit. Add a check for a project-specific rule under `tests/` rather than relying on review, and record a deliberate exception in `config/shipkit.php` with its reason.

## Agent Workflow

The path rules live in `.ai/rules/`, mapped by `.ai/rules/index.md`, and the workflow skills in `.ai/skills/`; `php artisan boost:update` syncs them to every agent. They are the project's own: edit them in place when the project's practice changes. Reach for the skills by situation:

- **New area of the app with its own vocabulary:** `new-feature`, which runs `php artisan make:feature {Name}` once the plan is agreed.
- **Large, multi-session, or unattended feature work (optional):** `to-spec` → `to-tickets` → `implement`, tracked in GitHub Issues as described in `.ai/issue-tracker.md`. `review-diff` reviews a range of commits against these rules and its own checklist; `shipkit:ship` runs it after every push.
- **A bug or regression:** `diagnosing-bugs`.
- **Proving behaviour in the running app:** `verify-app`.
- **Shaping a feature's language:** `domain-modeling`, or `grilling`, which records terms and invariants through it as they settle.
- **After a session, or when the same correction repeats:** `retro` and `correct`. `.ai/rules/enforcement.md` pairs every rule with the check that enforces it; prefer adding a check over adding a rule.

### Every change gets its own worktree

Before the first edit, run `php artisan shipkit:worktree {name}` from the main checkout and move the session into the folder it prints (in Claude Code, `EnterWorktree` with its `path`), unless the session already runs in a worktree. One session builds one change, ships it when every check is green, and shows the user where to see it in production. Details: `.ai/rules/branches.md`.

### Before building a feature

When the user asks for a new feature without a ticket, plan first — enter plan mode or suggest `/plan` for mid-size and full features when not already in it. Read the code it touches, settle its scope, vocabulary, invariants, and AI-client access with the user (through `grilling` when much is open), and present a clear plan. Wait for the user to accept or revise it; once accepted, build it directly in clean, testable increments. Only use `to-spec`, `to-tickets`, and `implement` when the user asks for GitHub Issues or invokes them for a large, multi-session, or unattended feature.

A feature here is new user-facing behaviour, or work that adds a business term, an invariant, or a table. Bug fixes, refactors, copy, styling, and small changes to existing behaviour go straight to work.

### The trunk

Every change is pushed to the trunk, `main` unless `php artisan config:show shipkit.workflow.trunk` says otherwise. There are no pull requests. Commit small working increments in the session's worktree, each with its test, and ship each one with `php artisan shipkit:ship`: it rebases, runs `composer ci:check`, pushes only when every check is green, then reviews what it pushed. CI on the trunk deploys. Unfinished work ships switched off, a broken trunk is reverted before anything else, and open `review` issues are fixed before new work. Details: `.ai/rules/branches.md`.

### What agents may push

Agents push through `php artisan shipkit:ship` alone, on the handoff evidence in the `implement` skill: a regression test shown failing without the change for every invariant change and bug fix, and a green `composer ci:check`, which `shipkit:ship` runs again before it pushes. Never weaken, skip, or work around a check to get a change pushed; a change to a check, a test listed in `.ai/rules/enforcement.md`, or agent guidance says why in its commit message. Deleting a listed test, removing or commenting out tests in it, or skipping them needs a `Weakens-check: <TestName> <reason>` trailer naming each test: `shipkit:checks` refuses it otherwise, both in `shipkit:ship` and in CI.

### What the review is for

`shipkit:ship` reviews each push with `review-diff` in a fresh session that did not write the code. The review is feedback, not a gate: the tests prove correctness, and the review never holds up integration. It keeps the code consistent with the rules and vocabulary, checks that the change does what its ticket says, flags a weakened or removed check, test, or guidance as `fix-first`, and passes on what the next person to touch the code should know. Its findings arrive as one GitHub issue labelled `review`, fixed in the next increment.

### When a decision needs a person

Some choices are already made, so they need no one's approval: Laravel's standard folders under `app/` for services, events, listeners, jobs, notifications, and console commands, created when first needed and shadcn/ui primitives added with `npx shadcn@latest add {name}`. Any other decision that is the user's, such as a new dependency, an unclear ticket, or approving a ticket breakdown, is asked of the user when one is present. In an unattended run, write the question as a comment on the ticket, relabel it `ready-for-human`, and move on to the next `ready-for-agent` ticket.

=== .ai/shipkit/subagents rules ===

# Models and effort: sub-agents and the session

Pick the cheapest model tier and the lowest effort that does the task well, judged by the cost of finishing it reliably, retries included. A user or project instruction about models or effort always wins over this guideline.

- Name the model (or tier) and effort on every sub-agent you spawn, and state the choice and the reason in one line, such as "Spawning shipkit-explorer on lightweight tier (haiku, medium effort): a file search."
- Prefer ShipKit's agent definitions where supported, which pin both model and effort in their frontmatter (Claude Code installs them into `.claude/agents` via `php artisan shipkit:agents`; a project overrides them in `config/shipkit.php` under `agents`): `shipkit-standards-reviewer` and `shipkit-spec-reviewer` (deep reasoning: `opus`, low) for `review-diff`, and `shipkit-explorer` (lightweight: `haiku`, medium) for searches.
- Where a client has no agent definitions (such as Codex or Antigravity), pick the matching capability tier on your platform and pass model and effort explicitly from the table.

| Work                                                     | Capability tier | Claude Code | Effort          |
| -------------------------------------------------------- | --------------- | ----------- | --------------- |
| Searches, lookups, summaries, logs, mechanical edits     | Lightweight     | `haiku`     | medium to xhigh |
| Routine implementation, refactors, tests                 | Balanced        | `sonnet`    | low to high     |
| Code review, tricky debugging, planning                  | Deep reasoning  | `opus`      | low to medium   |
| The most ambitious technical or research work, sparingly | Frontier        | `fable`     | low to xhigh    |

- Never pass `max`.
- Go lower in a range for lookups and mechanical changes, higher when the work needs care.
- When a sub-agent fails, first check whether it lacked context or a way to verify its work. Then raise effort one step; at the top of a tier's range, move to the next tier up.

## The session's own model

An agent cannot change the model it runs on; only the user can (for example, `/model` in Claude Code or the model picker in Codex/Antigravity). The Work table above decides which tier suits the work, and this table applies it to the workflow skills. When a workflow skill starts and the session runs on a tier that doesn't suit it, say so in one line and name the tier to switch to, then carry on unless the user switches. Suggest it once per skill, and never when the user chose the model for this work.

| Skill                                                                     | Session tier   | Claude Code |
| ------------------------------------------------------------------------- | -------------- | ----------- |
| `to-spec`, `to-tickets`, `grilling`, `domain-modeling`, `diagnosing-bugs` | Deep reasoning | `opus`      |
| `implement`, `new-feature`, `verify-app`, `retro`, `correct`              | Balanced       | `sonnet`    |

- Plan on a deep-reasoning model, then build on a balanced model: the spec and tickets carry the decisions, so implementation doesn't need the stronger tier.
- When `implement` keeps failing the same way, that is a diagnosis: suggest switching to a deep-reasoning model with `diagnosing-bugs` instead of retrying on the balanced tier.
- `review-diff` runs through `php artisan shipkit:review`, which sets its own runner and model from `shipkit.review`, so the session's model doesn't matter there.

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
