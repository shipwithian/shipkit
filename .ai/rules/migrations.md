---
paths:
    - 'database/migrations/**'
---

# Migrations

## Generate migrations through Artisan CLI

Always create migrations using `php artisan make:migration ...` so Laravel assigns proper timestamps. Do not create migration files manually.

## Every push deploys: expand, then contract

The code already running in production meets the new schema the moment the migration runs, so a migration must work with it. Add before you use, and stop using before you drop:

1. **Expand:** add the new column or table, nullable or with a default, in one increment.
2. **Migrate:** backfill it, and switch the code to it, in later increments.
3. **Contract:** drop or rename the old column only in an increment after the code stopped using it.

A rename is these three steps, never `renameColumn` beside the code change that follows it. `->change()` that narrows a type or drops a default follows the same order. `php artisan shipkit:ship` warns when the commits it ships add a migration whose `up()` drops, renames, or changes a column or table; it ships anyway, because the contract step is legitimate once the code has moved on.
