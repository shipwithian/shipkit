---
name: new-feature
description: Create a new feature with its own Actions, Queries, and rule file. Use when work introduces its own business vocabulary or invariants, such as billing, catalog, or teams, rather than extending an existing feature.
---

# New feature

A feature earns its own folders when it has its own vocabulary and its own invariants. Work that only adds behaviour to roles, permissions, authentication, or the user's settings belongs in that existing feature; check `app/Actions/` and `app/Queries/` first.

## Steps

1. **Scaffold.** When the feature keeps a list people add to, edit, and delete from, as most do, let one command write all of it, from the table to the page, the AI-client tools, and their tests:

    ```bash
    php artisan make:feature-resource Suppliers Supplier name:string:unique email:email:optional notes:text:optional --archive
    composer types:generate && composer fix
    ```

    The types are `string`, `text`, `email`, `integer`, and `date`. `:unique` on the first field refuses a second record with the same one, ignoring letter case; `--archive` gives archive and restore with Undo in place of delete, under a permission of its own. What it writes passes every check as it stands, so do not read it all: change only what makes this feature different, which is its rules, fields of other types, who may do what, its wording, and its icon. Delete what the feature should not have, page and tool alike. For any other shape, run `php artisan make:feature {Name}` with a StudlyCase name, adding `--model={Model}` when its main model is not its singular, and `--without-mcp` only when it will have no AI-client tools. `tests/ShipKit/ArchitectureTest.php` discovers the feature on its own. Done when `php artisan test --compact --testsuite=ShipKit` passes.

2. **Write the plan into the rule file**, `.ai/rules/features/{name}.md`, before any code: the vocabulary (the `domain-modeling` skill), the invariants, who may do what (abilities and the permissions behind them), and the AI-client tools, marking which are consequential. A tool comes with each page action by default; one left out is recorded with its reason in `config/shipkit.php`. Decide what the request leaves open, and list each decision under "Assumed" in the rule file and your report. Done when every term the first slice needs has a one-line definition.
3. **Cut it into slices.** Each slice runs from migration to page, tool, and test, and ships on its own; what users should not see yet ships behind a flag. One slice after another on `main` is the usual way; use the `parallel-build` skill when three or more do not need each other and each is large. Done when each slice has a one-line outcome.
4. **Build the first slice.** After `make:feature-resource` this is editing what it wrote. Otherwise: model, migration, and factory with `php artisan make:model {Model} -mf --no-interaction`, an Action in `app/Actions/{Name}/`, a Query in `app/Queries/{Name}/`, a policy in `app/Policies/` (its permissions from `php artisan make:feature-permissions {Name} 'manage ... resource'`), and a controller, Form Request, and page props classes under `app/Http/Controllers/{Name}/`, `app/Http/Requests/{Name}/`, and `app/Http/Props/{Name}/`. List each Action, Query, and exception in the rule file's Actions and Queries section. Tools follow `.ai/rules/mcp.md`.
5. **Guard each invariant.** For every rule that must hold for every caller:
    - add an `ensure...()` method on the model that throws a named exception in `app/Exceptions` extending `App\Exceptions\DomainException`;
    - call it from the model's `guardCreate()`, `guardUpdate()` or `guardDelete()` override (`guardCreate()` for a limit such as "at most 50 per user"), and add `use GuardsInvariants;` to the model;
    - give the model's table foreign keys `restrictOnDelete()` rather than `cascadeOnDelete()`, so a database cascade can't skip the guard, and `nullOnDelete()` for one to `users`, because people can delete their own account (`GuardedTablesTest` fails otherwise unless you record why the parent owns the rows);
    - add a row to the rule file's Invariants table;
    - add a feature test that calls the model directly and asserts the named exception;
    - for a rule about a relationship (an owner must remain, a protected record keeps its parts), put the guard on a pivot model with `GuardsPivotInvariants` and attach it with `->using()` on both sides, as `RolePermission` and `RoleAssignment` do.

    See `app/Models/Role.php` for the complete pattern.

6. **Finish.** Check the feature against the list below, then commit and ship. Done when every line holds, or the report says which does not and why.

## What a finished feature includes

- [ ] The rule file lists every term, invariant, Action, Query, exception, and tool.
- [ ] New permissions are seeded, and a migration runs the seeder, so production gets them on deploy (`make:feature-permissions` writes both; the `seeders` rule).
- [ ] Every page has a navigation item or a link to it, its entry in the browser page list (the `tests` rule), and its empty, error, and long states (the `design` rule).
- [ ] Every page action has its MCP tool, or a recorded reason.
- [ ] Feature tests cover guest, forbidden, validation, success, and each invariant; another user cannot reach the record.
- [ ] You opened the main page in the running app once (`verify-app` skill), and a feature test covers its refusals. A feature straight from `make:feature-resource` needs only its tests.
- [ ] `php artisan shipkit:ship` pushed it, CI is green on that commit, or still running when you report, and the review's `fix-first` findings are fixed.
- [ ] The report says what changed, where to see it, and what was assumed.
