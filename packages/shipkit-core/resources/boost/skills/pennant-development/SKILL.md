---
name: pennant-development
description: Add, check, test, switch, or remove a flag with Laravel Pennant in a ShipKit project. Use whenever the work mentions Pennant, feature flags, or toggles, or ships unfinished work switched off.
---

# Flags with Pennant

In ShipKit, Pennant features are called **flags**, because a _feature_ is an area of the app. Read `vendor/shipwithian/shipkit-core/resources/rules/flags.md` before writing one; it is the source of truth, and `ArchitectureTest` enforces it.

1. **Add the flag** as a class in `app/Flags` that extends `ShipKit\Core\Flags\Flag`, with a kebab-case `#[Name]`. It starts off, and needs no registration.
2. **Check it for the acting user:** `Feature::for($actor)->active(NewCheckout::class)` in PHP, `flags['new-checkout']` in a page, and `EnsureFeaturesAreActive::using('new-checkout')` on a route, which answers 404 while it is off.
3. **Test both states**, switching the flag explicitly with `Feature::for($user)->activate(...)` and `->deactivate(...)`.
4. **Switch it** with `php artisan shipkit:flag new-checkout on`, or `--user=<id>` for one user.
5. **Remove it** once it is on for everyone: the class, the off path and its tests, then `php artisan pennant:purge new-checkout`.

Pennant's own conventions do not apply here: flags live in `app/Flags`, are classes rather than `Feature::define()` closures, and pages are React, so the Blade directives go unused.
