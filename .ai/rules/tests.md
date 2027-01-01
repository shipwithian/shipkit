---
paths:
    - 'tests/**'
---

# Tests

## Group tests by feature

Place feature tests in `tests/Feature/{Feature}/`, using the same feature name as `app/Actions/{Feature}`. Do not create by-type folders such as `Policies/` or `Actions/`; policy, Action, and Query tests live in their feature folder as `{Model}PolicyTest`, `{Verb}{Model}ActionTest`, and `{Model}ListQueryTest`.

## Use one file per resource with a describe block per action

Name the file for the resource or page, such as `{Model}ManagementTest`. When a file covers more than one controller action, wrap cases in a `describe()` block per action (`index`, `store`, `edit`, `update`, `destroy`). Write cases with `it()`. Test one behaviour per case; do not chain create, update, and delete in a single test.

## Keep single-purpose files flat

Files that cover one action or one class, such as policy, Action, Query, seeder, and health tests, do not need `describe()` blocks. Leave the upstream starter-kit files under `tests/Feature/Auth` as shipped.

## Split by flow when a file covers several endpoints

When a file would cover unrelated endpoints, create one file per flow, such as `Billing/InvoiceTest`, `Billing/PaymentTest`, and `Billing/RefundTest`.

## Cover the delivery boundary in order

Within each action, order cases as guest, forbidden, validation, success, then invariants. A success case asserts the response, the database state, and applicable side effects.

## Show that a regression test catches the break

For every bug fix and every change to an invariant (an `ensure...()` method, a guard, a pivot rule, or a multi-model rule in an Action): revert only the production change, run the test, and see it fail for the expected reason; restore the change and see it pass. Name the test and that failure in the commit message. The review treats a missing record as `fix-first`.

## Create records with factories

Use the model's factory and its states (`User::factory()->unverified()`) before setting attributes by hand.

## Keep shared helpers in Pest.php

Helpers used by more than one file belong in `tests/Pest.php`. Do not leave placeholder helpers or expectations. Write scratch files in a folder from `scratchDirectory()`, and never delete from the system temp folder by pattern: other worktrees are testing at the same time.

## Change the architecture checks on purpose

Boundary rules live as Pest `arch()` expectations in `tests/ShipKit/ArchitectureTest.php`, run through the `ShipKit` testsuite. They discover features from the folders of `app/Actions` and `app/Queries`, so a feature created with `php artisan make:feature` is covered without editing them. They are the project's own: record a deliberate exception in `config/shipkit.php` with its reason, change a check only with the reason in the commit (and a `Weakens-check` trailer when it removes or skips a test), and put a check for a project-specific rule under `tests/`. Assert invariant failures by their named exception, not `ValidationException`, when calling an Action directly.

## Run the full suite yourself

The whole suite runs in seconds. Run the narrowest tests while iterating, then `composer ci:check`, which runs the full suite with every other check, before handing work back; there is no need to ask the user to run it.

## Fix formatting with composer fix

When `composer ci:check` stops on formatting or Rector, run `composer fix` (Rector, Pint, and the JS and markdown formatter), review the diff, and run `composer ci:check` again. `ci:check` stops at its first failure, so expect to run it twice after a large change.

## Reset the guard after revoking a bearer token

A test that reuses a bearer token after revoking it calls `Auth::forgetGuards()` first, so the guard authenticates again instead of returning its cached user.

## Tests do not need built assets

`tests/TestCase.php` calls `withoutVite()`, so tests pass without `npm run build`. Only the `Browser` testsuite needs the build, and `composer test:browser` makes it.

## Test in a browser what only a browser can show

`tests/Browser` drives Chromium through Pest's Playwright plugin. Run it with `composer test:browser` after changing anything under `resources/js` or `resources/css`; it is not part of `composer ci:check` or a plain `php artisan test`, because loading a browser test file already starts Playwright, and CI's `browser` job runs it before a deploy. Install the browser once with `npx playwright install --only-shell chromium`.

- **Add every new page** to its feature's `tests/Browser/pages/{feature}.php`, which returns its entries. The suite then opens it on a phone-sized screen in both themes and fails on script errors, serious accessibility problems, and sideways scrolling, or when nothing rendered. `composer ci:check` fails while a page is missing from the lists. The entries run one after another on the same database, so let factories make names that must be unique.
- **Open a signed-in page with `pageAs($url)`**, which holds every seeded permission so each control is rendered; add a view with less as a `{component}:{view}` entry that passes its own user.
- **Write a journey** only for a critical flow, or for behaviour that lives in the browser: focus, keyboard use, a dialog opening and closing. Validation, authorization, and database rules stay in feature tests, which are faster and point closer to the cause.
- **Test a shared component no page uses yet** on a page of its own in `tests/Browser/fixtures`, as `FileDropzoneTest` does. Only `composer test:browser` and CI's `browser` job build it, through `BROWSER_FIXTURES` in `vite.config.ts`.
- **Find elements as a user does**, by visible text, or by role when the text appears twice: `->click('role=button[name="Create role"]')`. Never select by CSS class.
- **Never `wait()` for a number of seconds.** Assertions retry until they pass or time out; assert the state you are waiting for.
- **Fix a flaky test or delete it with approval; never retry it until it passes.** `vendor/bin/pest --testsuite=Browser --trace` records what happened, and `--headed` shows it.
- A pass is not proof of accessibility: automated checks miss reading order, unclear names, and confusing focus, so review those by hand.

## Cover isolation and prefer real behavior

Feature tests cover authentication, authorization, validation, database state, relationships, response shape, important events, and cross-actor isolation: one actor cannot read or change another's records. Test Actions and Query objects that rely on Eloquent against the test database; do not introduce fake repositories merely to label a test a unit test. Keep fast unit tests for pure calculations and other framework-independent logic.
