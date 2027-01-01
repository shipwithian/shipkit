<laravel-boost-guidelines>
=== .ai/shipkit/architecture rules ===

# ShipKit

A Laravel app that one person owns and agents build. The user says what they want; you build it, prove it, and ship it. Keep the work as small as the request.

## Workflow

1. **Work on `main`, in this folder.** No branches, no pull requests, no worktree. Only when the user asks for several things at once, or another session is already changing files here, give each its own folder (`parallel-build` skill).
2. **The request is the go-ahead.** Build without a plan to approve. Choose what is easiest to change later and say what you assumed. Ask only when a wrong guess could not be undone: losing stored data, charging or messaging real people, a new dependency, or two readings that lead to different products.
3. **Size the work.**
    - _Small_, a change to something that exists (copy, style, a column, a field, a bug): open the code and its tests, copy what its neighbours do, and change it with a test. Read no rules first; the checks name the rule you broke. When a page shows or takes something new, its AI-client tool does too.
    - _New_, a screen, table, business rule, or area: read the rules `.ai/rules/index.md` maps to the files you will write. `php artisan make:feature-resource` writes a whole list feature; the `new-feature` skill says how.
4. **Test as you go** with `php artisan test --compact --filter=...`, and run `composer fix` before committing. Every bug fix and business rule has a test that fails without the change. Open a new screen or form in the running app once (`verify-app` skill); tests are enough for the rest.
5. **Ship when it works**: commit your files by name, then `php artisan shipkit:ship`. It runs every check and pushes, so do not run `composer ci:check` yourself first. Red pushes nothing: fix it and ship again. Each push deploys, so it is complete in itself; unfinished work stays off behind a flag (`.ai/rules/flags.md`).
6. **Report at once**, without waiting for CI: what is different in the user's words, where to see it (`shipkit.workflow.production_url`), what you checked, and anything you assumed. Use a table of what changed, where to see it, and what they should see when there are three things or more. They review in production, never the code.

`.ai/rules/branches.md` covers a stopped ship, a red CI, and a shared folder. Never force-push, and never weaken, skip, or delete a check or test to get a push through; `shipkit:checks` refuses a weakened test unless its commit has a `Weakens-check: <TestName> <reason>` line.

## Architecture

```text
Write: Form Request → Controller → Action → Eloquent model → Database
Read:  Controller → Query object → Eloquent model → Database
```

- A **feature** (`AccessControl`, `Settings`) is a folder name repeated under `app/Actions`, `app/Queries`, `app/Http/Controllers`, `app/Http/Requests`, `app/Http/Props`, `app/Mcp/Tools`, and `tests/Feature`, with pages in `resources/js/pages/{feature}`. Its words and rules are in `.ai/rules/features/{feature}.md`. Everything else sits where Laravel puts it.
- **Action**: one write, `{Verb}{Model}Action`, one `handle()` with typed values and the acting user as `$actor`. It owns the transaction. **Query**: one read, one `handle()`, never writes. Neither they, models, nor policies touch `auth()` or `request()`.
- **Models guard their own rules** for every caller: an `ensure...()` method called from `guardCreate()`, `guardUpdate()`, or `guardDelete()`, throwing a named exception that extends `DomainException`.
- **Services** hold shared logic or an outside system, never a catch-all `{Model}Service`. **Events** are completed facts; work never hides in observers.
- **Controllers**: `Gate::authorize()`, one Action or Query, the response. Form Requests validate, never authorize. URLs are named after the resource, never the role that uses it.
- **Props** are typed classes in `app/Http/Props`; `composer types:generate` writes their TypeScript. Never expose a secret.
- **Pages** use the components in `resources/js/components/ui` and the colours in `resources/css/app.css`, never raw elements or colours.
- **AI clients** act as the signed-in user at `/mcp`. What a user can do on a page, they can do through a tool, or `config/shipkit.php` says why not.

Copy the shape of `CreateRoleAction`, `RoleListQuery`, `Role`, and `RoleController`.

## Sub-agents

Do the work yourself unless the user asks for agents or it splits into parts that do not touch each other. Name the model and effort on each one: the cheapest that does it well, such as `haiku` to search, `sonnet` to build, `opus` to review.

=== boost rules ===

# Laravel Boost

- `search-docs` answers for the installed versions of Laravel and its packages. Use it before relying on an API you are unsure of. Query by topic (`rate limiting`), with the package in `packages`.
- `database-schema` and `database-query` (read-only) show the local database; `last-error`, `read-log-entries`, and `browser-logs` show what went wrong.
- Find commands with `php artisan list` and routes with `php artisan route:list --except-vendor`. Prefer a test with factories over tinker.
- Skills hold detail on one package or job. Load one when the work is about that and you need it, not for every change.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

</laravel-boost-guidelines>
