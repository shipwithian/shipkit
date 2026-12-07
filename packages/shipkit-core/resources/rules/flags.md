---
paths:
    - 'app/Flags/**'
---

# Flags

A **flag** switches merged work on or off without a deploy: work that is not ready for users reaches the trunk switched off, instead of waiting on a branch. Flags are Laravel Pennant features, called flags here because a _feature_ in ShipKit is an area of the app. `shipkit:ship` warns when work was held back too long; a flag is how to ship it anyway.

## One class per flag

Each flag is a class in `app/Flags` that extends `ShipKit\Core\Flags\Flag` and names itself:

```php
#[Name('new-checkout')]
final class NewCheckout extends Flag {}
```

A `Flag` starts off. `php artisan shipkit:flag new-checkout on` switches it on for everyone, including users who have never been checked, and `--user=<id>` switches it for one user, so the work can be tried in production first. To widen who gets it by default, override `resolve()` and fall back to `parent::resolve($scope)`. `ArchitectureTest` fails on a flag that does not extend `Flag`, or that no test under `tests/` names.

## Checking a flag

- **PHP:** `Feature::for($actor)->active(NewCheckout::class)`, with the actor the controller passed in, because Actions and Queries never read `auth()`.
- **Pages:** the shared `flags` prop holds whether each flag is on for the visitor, keyed by name: `flags['new-checkout']`.
- **Routes and links:** hide what is off. A route behind an off flag answers 404, never 403.

## Test both states

Test the work with the flag on (`Feature::for($user)->activate(NewCheckout::class)`) and the behaviour users have today with it off. CI's `flags-on` job runs the whole suite again with every flag on, and `deploy` waits for it.

## Remove it when it is on

A flag is for work in progress. Once it is on for everyone and the work is done, remove it in its own increment: delete the class, the off path and its tests, then run `php artisan pennant:purge new-checkout` on each environment. `shipkit:doctor` warns about a flag older than `shipkit.flags.stale_days`.
