---
paths:
    - 'app/Models/**'
    - 'app/Exceptions/**'
    - 'app/Concerns/GuardsInvariants.php'
    - 'app/Concerns/GuardsPivotInvariants.php'
    - 'app/Support/Eloquent/**'
---

# Models and invariants

Eloquent models are the domain: no separate entities, repositories, or ports. Copy `app/Models/Role.php`.

## Keys and exceptions

- A model uses `HasUuids`, with `@property string $id`. Validate an incoming id with `uuid` before `exists`, because Postgres throws on a malformed one.
- Each broken rule is its own exception in `app/Exceptions`, named for the rule (`RoleIsInUse`), extending `App\Exceptions\DomainException` and returning the `field()` it is reported against. It reaches the user as a validation error.
- List each term, invariant, Action, Query, and exception in `.ai/rules/features/{feature}.md` in the same change.

## A rule about one model

Add `use GuardsInvariants;`, write an `ensure...()` method, and call it from `guardCreate()`, `guardUpdate()`, or `guardDelete()`, never from `static::updating()`. The guards then run on every save and delete, silenced events included, and every query-builder write on the model throws, even for one row: to change many records, load them and save each. Never write a guarded table through `DB::table()`, `toBase()`, or `getQuery()`.

A guarded table's foreign keys use `restrictOnDelete()`, or `nullOnDelete()` where null is allowed, because a cascade skips the guards. A cascade from a parent that owns the rows goes in `shipkit.guarded_cascades` with its reason.

## A rule about a relationship

Put it on a pivot model that extends `Pivot` or `MorphPivot` with `use GuardsPivotInvariants;` and a `guardDelete()`, and declare `->using(ThePivot::class)` on both sides. `detach()`, `sync()`, and package helpers then run it. Sync the difference rather than detaching everything first. `RolePermission` is the example.

## A rule that counts or compares

- A guard that counts locks first: the parent row (`User::query()->whereKey($id)->lockForUpdate()->first()`) for a limit, or the rows that must remain. The trait runs the guard and the write in one transaction.
- A unique value gets a unique index, and `UniqueConstraintViolationException` becomes the model's named exception.
- SQLite ignores the lock, so each counting guard has a test in the `concurrency` group, which CI runs on Postgres. Copy `tests/Feature/AccessControl/LastSuperAdminConcurrencyTest.php`, cover every write path that reaches the guard, and check once that it fails without `lockForUpdate()`.

## The machinery

The guards live in `app/Concerns` and `app/Support/Eloquent`, and `config/shipkit.php` maps the guarded `Role`, `Permission`, and `User`. Only `BootstrapAccessControlAction` creates protected records; renaming or retiring one needs a data migration.
