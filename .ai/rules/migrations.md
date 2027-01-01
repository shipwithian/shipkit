---
paths:
    - 'database/migrations/**'
---

# Migrations

## Generate migrations through Artisan CLI

Always create migrations using `php artisan make:migration ...` so Laravel assigns proper timestamps. Do not create migration files manually.

## Key every model's table by UUID

A model's table starts with `$table->uuid('id')->primary()`, never `$table->id()`, and a column that points at one is `foreignUuid()`. An auto-incrementing id in a URL lets anyone count records and guess their neighbours. Framework tables without a model in `app/Models`, such as `jobs`, keep their own keys. A UUID hides a record; it does not protect it, so its policy still decides who may open it.

`stubs/migration.create.stub` and `stubs/model.stub` make `make:model` and `make:migration` write UUID keys; a pivot table drops the `id` line and keys on its two `foreignUuid()` columns.

## Every push deploys: expand, then contract

The code already running in production meets the new schema the moment the migration runs, so a migration must work with it. Add before you use, and stop using before you drop:

1. **Expand:** add the new column or table, nullable or with a default, in one increment.
2. **Migrate:** backfill it, and switch the code to it, in later increments.
3. **Contract:** drop or rename the old column only in an increment after the code stopped using it.

A rename is these three steps, never `renameColumn` beside the code change that follows it. `->change()` that narrows a type or drops a default follows the same order. `php artisan shipkit:ship` warns when the commits it ships add a migration whose `up()` drops, renames, or changes a column or table; it ships anyway, because the contract step is legitimate once the code has moved on.
