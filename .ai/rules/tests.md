---
paths:
    - 'tests/**'
---

# Tests

## Where and how

- Feature tests are in `tests/Feature/{Feature}/`: `{Model}ManagementTest` for a resource, with a `describe()` per controller action, and `{Model}PolicyTest`, `{Verb}{Model}ActionTest`, `{Model}ListQueryTest` for one class, kept flat. Leave the starter kit's files in `tests/Feature/Auth` as they are.
- Write cases with `it()`, one behaviour each, in the order guest, forbidden, validation, success, invariants. Success asserts the response, the database, and side effects. One user can never read or change another's records.
- Create records with factories and their states. Call Actions and Queries against the real test database. Expect an invariant's named exception, not `ValidationException`.
- Helpers used by several files go in `tests/Pest.php`, and scratch files in a folder from `scratchDirectory()`. Never delete from the system temp folder by pattern, because another agent may be testing.
- A test that reuses a revoked bearer token calls `Auth::forgetGuards()` first.

## Prove a regression test

For a bug fix or a changed invariant, undo only the production change, see the test fail for the right reason, and put it back. Name the test and its failure in the commit message.

## Run

`php artisan test --compact --filter=...` while you work. `shipkit:ship` runs everything else. When it stops on style, run `composer fix`.

## Browser tests

`composer test:browser` drives Chromium (installed once with `npx playwright install --only-shell chromium`). `shipkit:ship` runs it when the frontend changed.

- **Every new page** gets an entry in `tests/Browser/pages/{feature}.php`; the suite opens it on a phone in both themes. Entries share one database, so let factories make unique names.
- **Open a signed-in page with `pageAs($url)`**, which holds every permission. A view with less is a `{component}:{view}` entry with its own user.
- **Write a journey** only for a critical flow or what lives in the browser: focus, keyboard, dialogs. Validation and authorization stay in feature tests.
- **A shared component no page uses yet** gets a page in `tests/Browser/fixtures`, as `FileDropzoneTest` does.
- Find elements by visible text or role (`->click('role=button[name="Create role"]')`), never by CSS class. Never `wait()`; assert the state you wait for. Fix a flaky test, never retry it. `--trace` records what happened.

## Architecture checks

`tests/ShipKit` finds features by their folders, so a new one is covered as it is. A deliberate exception goes in `config/shipkit.php` with its reason. Change a check only for a reason the commit gives.
