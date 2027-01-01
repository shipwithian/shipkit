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
