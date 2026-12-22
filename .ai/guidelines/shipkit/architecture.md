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
