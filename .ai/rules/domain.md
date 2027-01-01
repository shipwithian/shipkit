---
paths:
    - 'app/Models/**'
    - 'app/Exceptions/**'
    - 'app/Concerns/GuardsInvariants.php'
    - 'app/Concerns/GuardsPivotInvariants.php'
    - 'app/Support/Eloquent/**'
---

# Models and invariants

## Put each class in Laravel's folder for its kind

Writes are Actions in `app/Actions/{Feature}`, reads are Queries in `app/Queries/{Feature}`, every Eloquent model is in `app/Models`, policies are in `app/Policies`, and named exceptions are in `app/Exceptions`. None of them depends on `app/Http`. `tests/ShipKit/ArchitectureTest.php` enforces this, and also fails when an Action, Query, or exception is missing from a feature rule file.

## Give every model a UUID key

Add `use HasUuids;` to a new model, with `@property string $id`, and key its table as `.ai/rules/migrations.md` describes. Validate an incoming id with `uuid` before `exists`: Postgres throws on a malformed UUID where SQLite finds nothing. `tests/ShipKit/ModelKeysTest.php` fails on a model with an auto-incrementing key.

## Raise broken business rules as named domain exceptions

Every invariant failure throws a named exception extending `App\Exceptions\DomainException` that returns the `field()` it is reported against. `bootstrap/app.php` renders it as a validation error. Each broken rule is its own class, named for the rule (`ProtectedRoleCannotBeRenamed`, `RoleIsInUse`), with no static constructors that share one class across rules; `ArchitectureTest` enforces it. Do not throw `ValidationException` from an Action, Query, or model.

## Guard a model's own state on the model

Do not add separate domain entities, repositories, record mappers, or ports. Protect a model's own state with `ensure...()` methods on its Eloquent model, called from its `guardCreate()`, `guardUpdate()` and `guardDelete()` overrides, and add `use App\Concerns\GuardsInvariants;`. The trait runs the guards on every save, delete, and instance increment, including with model events silenced, and makes every query-builder write throw `BulkWriteBypassesInvariants`, even one aimed at a single row: `update`, `delete`, `insert`, `increment`, `touch`, `upsert`, `updateOrInsert`, `truncate`, `forceDelete`, and the rest listed in `App\Support\Eloquent\BuilderMethods`. Never write through `toBase()` or `getQuery()` either; a check refuses it. Register guards only through these methods, never with `static::updating()` or `static::deleting()`. To change many guarded records, load them and save or delete each one. Write guarded tables only through their models, never with `DB::table()`, and give a guarded table's foreign keys `restrictOnDelete()` (or `nullOnDelete()` when a null column cannot break the invariant) instead of cascading, because a database cascade deletes rows without running their guards. A cascade from a parent that owns the rows as parts of itself, such as a team and its memberships, is recorded in `shipkit.guarded_cascades` in `config/shipkit.php` with the reason; `tests/ShipKit/GuardedTablesTest.php` fails on any other.

## Keep the feature rule file current

Each feature has `.ai/rules/features/{feature}.md` listing its vocabulary, invariants, Actions, and Queries. Update it in the same change that adds a term, an invariant, an Action, a Query, or an exception.

## Guard relationships through pivots

An invariant about a relationship, such as "a protected role keeps its protected permissions", sits on a pivot model: extend `Pivot` or `MorphPivot`, add `use App\Concerns\GuardsPivotInvariants;`, implement `guardDelete()`, and declare the relation with `->using(ThePivot::class)` on both sides. Laravel then deletes pivot rows one model at a time, so `detach()`, `sync()`, and package helpers such as `removeRole()` run the guard. Sync the difference (`->sync($ids)`) rather than package helpers that detach everything first. A guard that counts what remains locks those rows with `lockForUpdate()`; the trait runs the guard and the write in one transaction.

## Where the guard machinery lives

The guard machinery is the project's own code: `DomainException` in `app/Exceptions`, the guard traits in `app/Concerns`, and the guarded Eloquent builder, `BulkWriteBypassesInvariants`, and `GuardedModelMap` in `app/Support/Eloquent`. It reads the guarded `Role`, `Permission`, and `User` models from `config/shipkit.php`. `php artisan shipkit:verify`, run by `composer ci:check`, fails when its testsuite is missing from `phpunit.xml` or a mapped model does not use `GuardsInvariants`. The access-control system records (`SystemRole`, `SystemPermission`) and `BootstrapAccessControlAction`, the only code that creates a protected record, sit with them; renaming or retiring a system record needs a data migration.

## Guard creation, and lock what you count

A rule about creating a record, such as "at most 50 notes per user", goes in the model's `guardCreate()`. It runs for `create()`, `save()`, `firstOrCreate()`, `createQuietly()`, and `withoutEvents()`, and it runs for a pivot row made through `attach()`. A guard that counts existing rows locks the parent row first (`User::query()->whereKey($id)->lockForUpdate()->first()`), then counts. `GuardsInvariants` runs the guard and the insert in one transaction, so two requests cannot both pass the count.

A rule that a value is unique has no parent row to lock. Put a unique index on the column, and turn `UniqueConstraintViolationException` into the model's named exception, so two requests at once cannot both pass.

## Prove a counting guard under contention

SQLite ignores `FOR UPDATE`, so the default suite cannot show that a lock holds. Give every guard that locks what it counts a test in the `concurrency` group, which `phpunit.xml` excludes and CI runs on Postgres with `php artisan test --group=concurrency --fail-on-skipped`. Copy `tests/Feature/AccessControl/LastSuperAdminConcurrencyTest.php`: clone the default connection into a holder and a contender, give the contender a short lock timeout (`lock_timeout`), and interleave them in a fixed order on one process, with no parallel processes or sleeps. Commit the fixtures through the holder; the holder then opens a transaction and performs one write the guard allows; the contender's competing write must fail with a lock timeout; the holder commits; the contender's retry must throw the invariant's domain exception. Cover every write path that reaches the guard, and check once that removing `lockForUpdate()` makes the test fail.
