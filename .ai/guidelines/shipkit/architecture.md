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
