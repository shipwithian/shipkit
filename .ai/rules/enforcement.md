---
paths:
    - 'tests/ShipKit/**'
    - '.ai/**'
---

# Enforcement

Each architecture rule and what makes it fail when broken. A rule whose enforcer is only partial says so; when an agent breaks one of those twice, run `/correct` and move it up to a check. Keep this table current in the same change that adds, enforces, or drops a rule, and never align its columns: the padding was three quarters of this file.

| Rule | Enforced by |
| --- | --- |
| Actions, Queries, models, policies, and exceptions never depend on `app/Http` | `arch()` in `tests/ShipKit/ArchitectureTest.php` |
| Each class lives in its standard folder: Actions in `app/Actions/{Feature}`, Queries in `app/Queries/{Feature}`, models in `app/Models`, and no Domain folder in `app` | "keeps each kind of class in its standard folder" in `ArchitectureTest` |
| Every model in `app/Models` has a UUID or other string key, never an auto-incrementing id | `tests/ShipKit/ModelKeysTest.php` |
| ShipKit's checks run in every project | `php artisan shipkit:verify` in `composer ci:check` fails when the `ShipKit` testsuite is missing from `phpunit.xml` |
| Guarded models are mapped and use `GuardsInvariants` | `ShipKitServiceProvider` refuses to boot with an unguarded mapped model; `shipkit:verify` also fails on an unmapped one or a missing `config/shipkit.php` |
| Actions end in `Action` and have `handle()`; Queries end in `Query` | `arch()` in `ArchitectureTest` |
| Exceptions in `app/Exceptions` extend `DomainException`; Actions and Queries never throw `ValidationException` | `arch()` in `ArchitectureTest` (features listed in `shipkit.architecture.features_using_framework_exceptions` are exempt from the second) |
| Controllers never use `DB` or query models | `arch()` and "keeps Eloquent queries out of controllers" in `ArchitectureTest` |
| Model invariants hold for every caller | `GuardsInvariants` (events, silenced events, bulk writes); `tests/Feature/AccessControl/AccessControlInvariantsTest.php`, `tests/Feature/CreationInvariantsTest.php` |
| No query-builder writes on guarded models, even for one row | `GuardedBuilder`, which opens its single-record path only for `GuardsInvariants`' own writes; `tests/ShipKit/GuardedWritesTest.php`; "guards invariants only through GuardsInvariants" in `ArchitectureTest` |
| Every Laravel builder method is classified as guarded, rejected, or safe | `tests/ShipKit/BuilderClassificationTest.php` fails on an unclassified method, and on a guarded or rejected write `GuardedBuilder` does not override; `composer.json` allows only the classified Laravel major |
| No writes through `toBase()` or `getQuery()` | "never writes through the base query builder" in `tests/ShipKit/GuardedTablesTest.php` (a chained call; a base builder kept in a variable still relies on review) |
| No raw `DB::table()` or SQL writes on guarded tables | `tests/ShipKit/GuardedTablesTest.php`, with tables discovered from `GuardsInvariants` models |
| Every Action, Query, and exception is listed in a feature rule file | `ArchitectureTest` |
| Every factory resolves to an existing model | `tests/Feature/FactoryResolutionTest.php` |
| Models and policies never throw `ValidationException` | "models and policies report broken rules as named exceptions" in `ArchitectureTest` |
| An MCP tool is in `app/Mcp/Tools/{Feature}` and named `{Name}Tool`, has a snake_case `#[Name]`, a `#[Title]`, and an explicit read-only or destructive annotation, is registered in a server, authorizes first, uses no `DB` or model queries, declares an output schema, confirms when destructive, and is read-only when a server marked `#[ForGuests]` registers it. Partial: argument validation, listing result fields one by one, `ReportsDomainExceptions`, and never taking the user from arguments are review only | "follows the MCP tool conventions" and "keeps each kind of class in its standard folder" in `ArchitectureTest`, proven on scratch tools by `McpToolConventionsTest` |
| An AI client acts only for a user who has verified their email address, apart from the profile tools | `CallToolWhenVerified` on the app's MCP server; `tests/Feature/Mcp/McpEndpointTest.php` |
| A broken business rule reaches an AI client as `field: message`; a destructive tool acts once per confirmation, never for another tool, user, or arguments, and a repeat during a running action waits | `tests/Feature/Mcp/ConsequentialToolTest.php` |
| HTTP and feature test folders are named after a feature | `ArchitectureTest` |
| Controllers and MCP tools write and cause side effects only through an Action | `tests/ShipKit/ArchitectureTest.php`, `tests/ShipKit/UseCaseConventionsTest.php` |
| Query objects only read: no writes, jobs, events, notifications, or cache writes | `tests/ShipKit/ArchitectureTest.php`, `tests/ShipKit/UseCaseConventionsTest.php` |
| An Action or Query has one public `handle()`, and the acting user it takes is named `$actor` | `tests/ShipKit/ArchitectureTest.php`, `tests/ShipKit/UseCaseConventionsTest.php` |
| An index page paginates its main list | `tests/ShipKit/ArchitectureTest.php`, `tests/ShipKit/UseCaseConventionsTest.php` |
| Every model, other than a pivot, has a factory | `tests/ShipKit/ArchitectureTest.php`, `tests/ShipKit/UseCaseConventionsTest.php` |
| Each broken rule is its own exception class, without static constructors | `tests/ShipKit/ArchitectureTest.php`, `tests/ShipKit/UseCaseConventionsTest.php` |
| Inertia props send dates as ISO 8601 strings, never formatted for display | `tests/ShipKit/ArchitectureTest.php`, `tests/ShipKit/UseCaseConventionsTest.php` |
| Agent skills have valid frontmatter, licenses, and live path references | `tests/Feature/AgentToolingTest.php` |
| Agent guidance describes the trunk workflow, with no leftovers from the one before it | `tests/Feature/AgentToolingTest.php` |
| A new feature's plan (vocabulary, invariants, tools, assumptions) is in its rule file before it is coded | Partial: `ArchitectureTest` requires its Actions, Queries, and exceptions to be listed there; the rest is review only |
| Nothing reaches the trunk while a check fails | `php artisan shipkit:ship` runs `composer ci:check` before every push, and `composer test:browser` when the frontend changed, and pushes nothing while one is red or a file is untracked (`tests/ShipKit/ShipCommandTest.php`); CI runs again on the trunk |
| Each session that changes the project works in its own worktree | Partial: `shipkit:worktree` creates, sets up, and clears them without losing work, and gives each its own dev server port and session cookie (`tests/ShipKit/WorktreeCommandTest.php`); that a session uses one is review only |
| A change a revert could not undo is confirmed with the user before it ships | Partial: `shipkit:ship` warns about a migration that drops, renames, or changes a column or table (`ShipCommandTest`); asking is review only |
| Worktrees of one clone ship one at a time | The ship lock in `shipkit:ship` ("waits while another worktree is shipping, then ships" in `tests/ShipKit/ShipCommandTest.php`). Clones on other machines rely on the retry after a rejected push |
| A hand-back leads with the output table | Partial: `shipkit:ship` ends by asking for it (`ShipCommandTest`); that the agent writes it, and that each row was observed, is review only |
| A migration works with the code still running: expand, then contract | Partial: `shipkit:ship` warns about a migration whose `up()` drops, renames, or changes a column or table (`ShipCommandTest`); it does not block, since the contract step is legitimate |
| A test this table pairs with a rule is never deleted, thinned, or skipped without a stated reason | `shipkit:checks` (`ChecksCommandTest`), run by `shipkit:ship` before the push (`ShipCommandTest`) and by the `ci` job on every push; a `Weakens-check: <TestName> <reason>` trailer naming the test lets a deliberate change through |
| Production runs only commits whose every check passed, and never goes back to an older one | The `deploy` job in `.github/workflows/tests.yml` needs the `ci`, `browser`, `flags-on`, and `concurrency` jobs, and `trunk-tip`, which stops a commit that is no longer the trunk's tip (`tests/ShipKit/DeployJobTest.php`), and calls the host's deploy hook with that commit (`fresh-project`, a separate workflow, does not hold it back); push to deploy is off on the host (`docs/branch-protection.md`, a manual setting) |
| Every flag starts off, switches with `shipkit:flag`, and is named in a test | `ArchitectureTest` (`keeps every flag switchable and tested`, through `ProjectLayout::flagViolations()`), `FlagCommandTest` |
| A route behind an off flag answers 404 | `ShipKitServiceProvider` sets `EnsureFeaturesAreActive::whenInactive()`; `FlagRouteTest` |
| Actions, Queries, models, and policies check flags for the acting user, never the default scope | `ArchitectureTest` (`receives the acting user instead of reading ambient request state`, through `ProjectLayout::ambientStateViolations()`), `FlagConventionsTest` |
| Work behind a flag is tested switched on as well as off | The `flags-on` job in `.github/workflows/tests.yml` runs the suite with `SHIPKIT_FLAGS=on`, which `tests/Pest.php` turns into every flag on; `deploy` needs it |
| Old flags are removed once they are on | `shipkit:doctor` warns about a flag older than `shipkit.flags.stale_days` (`DoctorCommandTest`); a warning, not a gate |
| Every push is reviewed by a session that did not write it, and its findings are filed | `shipkit:ship` runs `shipkit:review --publish`, which sets the `shipkit/review` status and files a `review` issue (`ShipCommandTest`, `ShipPullRequestTest`, `ReviewCommandTest`, `ReviewRunnersAndFallbackTest`, `ReviewPullRequestTest`). Partial: fixing open findings before new work is review only |
| A form that edits or creates something enables its save button only once it has changes. Partial: forms not named `edit-*` or `create-*`, list pages built from the list components, and navigation icons are review only | "waits for changes before an edit or create dialog can submit" in `tests/ShipKit/FrontendPrimitivesTest.php` |
| A form with unsaved changes asks before a link, a refresh, or closing its dialog discards them. Partial: a form that never reads `isDirty` is review only | "asks before a form's changes are lost" in `tests/ShipKit/FrontendPrimitivesTest.php`; the behaviour in `tests/Browser/UnsavedChangesTest.php` |
| A long form keeps a draft in the browser, never with a password, code, card number, or file in it, and forgets it on save, Start over, and sign-out. Partial: which forms are long enough, and `data-no-draft` on other sensitive fields, is review only | The behaviour in `tests/Browser/FormDraftTest.php` |
| Files are taken through `FileDropzone`, never a bare file input. Partial: that the server validates the same type and size is review only | "takes files through the drop zone" in `tests/ShipKit/FrontendPrimitivesTest.php`; the behaviour in `tests/Browser/FileDropzoneTest.php` |
| Dragging has a button alternative, reversible actions offer Undo, self-saving switches update at once, and the control fits the choice (Interactions in the `design` rule) | Review only (`review-diff` checklist) |
| Screens use the shadcn/ui primitives in `components/ui`, never a hand-built button, input, label, select, textarea, table, or dialog | `tests/ShipKit/FrontendPrimitivesTest.php`, on every `.tsx` file outside `components/ui` |
| Colours come from the theme: no named Tailwind colour or colour written in place, no gradient text, and no `transition-all`. Partial: the rest of the `design` rule, such as needless cards and invented data, is review only | `tests/ShipKit/FrontendDesignTest.php`, on every file outside `components/ui` (exceptions in `shipkit.architecture.design_token_exceptions`) |
| The theme stays readable: text 4.5:1 and focus rings 3:1, in light and dark | "keeps the theme readable in light and dark" in `tests/ShipKit/FrontendDesignTest.php`, on the tokens in `resources/css/app.css` |
| Errors on the page use `text-destructive`; text on `bg-destructive` uses `text-destructive-foreground` | "puts readable text on and off a destructive surface" in `tests/ShipKit/FrontendDesignTest.php`, on every frontend file, the primitives included |
| A field's error is tied to its control. Partial: controls without a `name`, such as a checkbox group, are review only | "ties every field's error to its control" in `tests/ShipKit/FrontendDesignTest.php` |
| On a phone, a list table's row actions stay on screen and the open settings tab is in view. Partial: a new table is covered once it is added to the test | `tests/Browser/PhoneLayoutTest.php` |
| No lazy loading, silently discarded attributes, or unselected attributes | `Model::shouldBeStrict()` in `AppServiceProvider`, outside production; `tests/Feature/DatabaseSafetyTest.php` |
| A page has a link preview only when its controller gives it one. Partial: that a page given one may be opened by anyone is review only | `tests/Feature/LinkPreviewTest.php` |
| Every response carries the browser security headers | `AddSecurityHeaders`; `tests/Feature/SecurityHeadersTest.php` |
| Routes, route names, and page folders are named after the feature and resource, never the role that uses them | `tests/ShipKit/AudienceNamingTest.php`, on the application's registered routes and `resources/js/pages` |
| Sub-agents that ShipKit ships pin a model and an effort within that model's range, never `max`, and skills name only agents that exist | `tests/ShipKit/AgentDefinitionsTest.php` |
| A project has the tools the flow runs (`gh` signed in to a GitHub origin, and the configured review runner `claude` or `codex`), its installed agent definitions are current, the trunk is GitHub's default branch and protected from deletion and force pushes, and the `review` label exists | `php artisan shipkit:doctor` (`DoctorCommandTest`, `DoctorApprovalAndAuditTest`; local, so not in CI; fails without `gh`, a GitHub origin, or the configured review runner, and skips only when GitHub cannot be reached); `shipkit:verify` also fails on out-of-date definitions where `.claude/agents` exists |
| A push never goes out without the review that follows it | `shipkit:ship` refuses to start when the configured review runner, `gh`, its sign-in, or a GitHub origin is missing, unless `--review=later` (`tests/ShipKit/ShipCommandTest.php`) |
| The trunk's history is never rewritten, and the trunk is never deleted | The `{trunk} (trunk)` ruleset that `php artisan shipkit:doctor --fix` creates, and that `shipkit:doctor` fails without; on a private repository whose plan offers no rulesets, nothing enforces it and `shipkit:doctor` warns |
| ShipKit's rules, skills, and guidelines live in the project's `.ai` folder, and `boost.json` lists no ShipKit package | "keeps all of ShipKit's guidance in the project" in `tests/Feature/AgentToolingTest.php`; every rule file must appear in `.ai/rules/index.md` |
| The rule tables every session may load carry no alignment padding | "keeps the largest rule tables free of alignment padding" in `tests/Feature/AgentToolingTest.php`; the formatter skips both files (`fmt.ignorePatterns` in `vite.config.ts`) |
| The two rule tables merge by union, so parallel features both add rows, and neither keeps a row twice or a conflict marker | "keeps one row per key, and no conflict markers" in `tests/Feature/AgentToolingTest.php` |
| Committed `CLAUDE.md` and `AGENTS.md` match `.ai/guidelines` | `tests/Feature/AgentToolingTest.php` |
| Code style and types | Pint, `vp check`, PHPStan level 7, all in `composer ci:check` |
| Protected controller actions call `Gate::authorize()` first | `tests/Feature/RouteAuthorizationTest.php`: every action behind `auth` middleware, parsed; only `$user = $request->user();` may precede it |
| Policies check permissions, never role names | "authorizes policies through permissions, never role names" in `ArchitectureTest` |
| Form Requests contain no `authorize()` logic | `arch()` in `ArchitectureTest` |
| Routes carry no permission middleware | `tests/Feature/RouteAuthorizationTest.php` (`can:`, `role:`, `permission:` on any app route) |
| Inertia props and API resources list every exposed field | "lists every exposed field" in `ArchitectureTest` catches `toArray()`-style dumps; a raw model passed as a prop still relies on review |
| Inertia pages receive typed props classes, never arrays | `tests/ShipKit/InertiaPayloadTest.php` (`Inertia::render()`, `inertia()`, `Route::inertia()`) |
| Frontend payload types are generated from PHP and match it | `composer ci:check` runs `composer types:generate` and fails on a diff in `resources/js/types/generated.ts`; `npm run types:check` then checks pages against it |
| API routes that change state are throttled | `tests/Feature/ApiRouteConventionsTest.php` |
| API routes look up records through the actor, never route model binding | `tests/Feature/ApiRouteConventionsTest.php` |
| Actions, Queries, models, policies, services, jobs, listeners, notifications, commands, and MCP support receive the acting user as a parameter, never `auth()` or `request()` | "receives the acting user" in `ArchitectureTest` |
| Resources and Inertia props never list secrets | "never lists secrets" in `ArchitectureTest` (resources, `app/Http/Props`, `HandleInertiaRequests`) |
| `SystemPermission` holds only permissions that keep access control recoverable | "reserves SystemPermission" in `tests/ShipKit/BootstrapAccessControlActionTest.php` |
| The protected marker never changes after creation | `ensureProtectionIsUnchanged()` on `Role`, `Permission`, and `User`; `tests/Feature/AccessControl/AccessControlInvariantsTest.php` |
| Only the access-control bootstrap writes `is_protected` | `tests/ShipKit/ProtectedMarkerTest.php` (app, seeders, factories, routes, tests; exceptions listed in `shipkit.architecture.protected_marker_exceptions` with a reason) |
| A feature that adds a permission ships a migration that runs its seeder on an already set-up database, so production gets the permission on deploy | Review only: no check knows which permissions a change adds. Each such migration has its own test (the `seeders` rule) |
| The UI gates controls on server-computed abilities, never permission names | `tests/ShipKit/FrontendAbilitiesTest.php` (`permissions.includes('...')` and its variants, `['a', 'b'].includes(permission)`, and `auth.permissions` in `resources/js`); the Inertia tests in `tests/Feature/AccessControl` assert each gated page's abilities per permission. That an ability uses the policy the controller authorizes still relies on review |
| Frontend files stay short: a page at most 200 lines, any other file at most 400 | `tests/ShipKit/FrontendFileLengthTest.php` (vendored `components/ui` exempt; exceptions listed in `shipkit.architecture.long_frontend_files` with a reason). That a page composes partials instead of holding table or form markup still relies on review |
| A database cascade never deletes guarded rows without a recorded reason | `tests/ShipKit/GuardedTablesTest.php` |
| A guard that counts what remains holds under concurrent writes | The `concurrency` group (`tests/Feature/AccessControl/LastSuperAdminConcurrencyTest.php`, `tests/Feature/AccessControl/InviteLinkConcurrencyTest.php`), run on Postgres by the `concurrency` job in `.github/workflows/tests.yml`; a new counting guard still relies on review to add its case |
| Relationship invariants hold however a relation is changed | `GuardsPivotInvariants`; `tests/Feature/AccessControl/RelationshipInvariantsTest.php`; pivots must use the pivot trait ("guards invariants only through GuardsInvariants" in `ArchitectureTest`) |
| Installer archives contain every tracked file except documented exclusions | `tests/Feature/TemplateArchiveTest.php` |
| A weakened, skipped, or removed check is caught | Partial: `php artisan shipkit:checks` (`ChecksCommandTest`) refuses deleting, thinning, or skipping a test this table lists, before the push and again in CI, unless a `Weakens-check` trailer names it. An emptied test body and a weakened check that is not a listed test are caught only by `review-diff`, as a `fix-first` finding after the push |
| Tests create records with factories, and links use route names or Wayfinder functions | Review only |
| Every page is listed for the browser suite, in one file of `tests/Browser/pages` | `tests/ShipKit/BrowserPagesTest.php`, in `composer ci:check` |
| Every page opens on a phone in both themes without script errors, serious accessibility problems, or sideways scrolling, and a failed form moves focus to its first invalid field | `tests/Browser` (`PagesTest`, `LoginTest`, `RoleDialogTest`), run by `composer test:browser`, by `shipkit:ship` when the frontend changed, and by CI's `browser` job, not by `composer ci:check`. That a new form or dialog moves focus correctly relies on review |
