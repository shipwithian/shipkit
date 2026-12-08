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

A `Flag` starts off. `php artisan shipkit:flag new-checkout on` switches it on for everyone, including users who have never been checked, and `--user=<id>` switches it for one user, so the work can be tried in production first. To widen who gets it by default, override `resolve()` and fall back to `parent::resolve($scope)`. Flags are switched by people, never through the MCP server, so there is no flag tool. `ArchitectureTest` fails on a flag that does not extend `Flag`, has no kebab-case `#[Name]`, or that no test under `tests/` names.

## Checking a flag

- **PHP:** `Feature::for($actor)->active(NewCheckout::class)`, with the actor the controller passed in, because Actions and Queries never read `auth()`.
- **Pages:** the shared `flags` prop holds whether each flag is on for the visitor, keyed by name: `flags['new-checkout']`. It is a map rather than one typed field per flag because flags come and go every few weeks. Reading it costs one batched query per request, and none while `app/Flags` is empty: a deliberate exception to shaping only already-loaded data, because every page may need it.
- **Routes and links:** hide what is off. Guard a route with `->middleware(EnsureFeaturesAreActive::using('new-checkout'))`, which answers 404 while the flag is off for the visitor, and hide its links the same way.

## Test both states

Test the work with the flag on (`Feature::for($user)->activate(NewCheckout::class)`) and the behaviour users have today with it off, switched off explicitly (`Feature::for($user)->deactivate(NewCheckout::class)`), never by relying on the default. CI's `flags-on` job runs the feature tests again with every flag on by default, so an off-state test that relies on the default fails there; `deploy` waits for it.

## Remove it when it is on

A flag is for work in progress. Once it is on for everyone and the work is done, remove it in its own increment: delete the class, the off path and its tests, then run `php artisan pennant:purge new-checkout` on each environment. `shipkit:doctor` warns about a flag older than `shipkit.flags.stale_days`.
