---
paths:
    - 'database/factories/**'
---

# Factories

## Follow Laravel's naming

A factory for `App\Models\{Model}` lives at `database/factories/{Model}Factory.php`, where Laravel resolves it without a `$model` property.

Generate both together with `php artisan make:model {Model} -mf --no-interaction`. Every model other than a pivot has one, used with `HasFactory`; `ArchitectureTest` checks it, and a model a package creates through its own API is listed in `shipkit.architecture.models_without_factories` with the reason.
