---
name: implement
description: 'Implement a piece of work based on a spec or set of GitHub issue tickets, test-first, in small increments each shipped to the trunk with shipkit:ship.'
disable-model-invocation: true
license: MIT
metadata:
    source: https://github.com/mattpocock/skills/tree/main/skills/engineering/implement
---

Implement the work described by the user in the spec or tickets.

Before new work, fix the open review findings: `gh issue list --label review --state open`. Each one is fixed in its own increment, `fix-first` findings before any other, and closed from the commit that fixes it ("Fixes #90").

If the user passes a ticket reference, fetch it with `gh issue view <number> --comments` (see `.ai/issue-tracker.md`) and state its title before starting. If the reference is ambiguous, ask.

Before writing code, open `.ai/rules/index.md` and read every rule file whose globs match the files you will touch, including the feature rule file in `.ai/rules/features/`. If the work needs a new feature, run `php artisan make:feature {Name}` first.

Work on the trunk, in increments: the smallest working step, with its test, that can reach users or ship switched off (`vendor/shipwithian/shipkit-core/resources/rules/branches.md`). When the ticket names a flag, its first increment adds the flag class in `app/Flags`, off, and every later increment builds behind it and tests it on and off (`vendor/shipwithian/shipkit-core/resources/rules/flags.md`). For each increment, work test-first at the seams agreed in the spec: call the Skill tool with "testing-best-practices", write a failing Pest test, then make it pass. New business rules become `ensure...()` methods called from the model's `guardCreate()`/`guardUpdate()`/`guardDelete()` (with `GuardsInvariants`), each throwing a named exception from `app/Exceptions`, and get a row in the feature rule file.

Run `composer types:check` and the single test files you touch regularly (`php artisan test --compact <path>`). Before committing, run `vendor/bin/pint --format agent`. Fix every failure; never weaken an architecture check to get green.

Leave the work uncommitted for the user to review unless they asked you to commit or ship it, as `vendor/shipwithian/shipkit-core/resources/rules/general.md` requires.

## Handoff evidence

Work ships on evidence, not on your summary. Collect both items for every increment, and put the first in its commit message:

1. **Regression test.** For a change to an invariant (an `ensure...()` method, a guard, a pivot rule, or a multi-model rule in an Action) and for every bug fix, name the test that proves it. Revert only the production change, run that test, and record that it fails for the expected reason. Restore the change and record that it passes.
2. **`composer ci:check` passes.** `shipkit:ship` runs it again before it pushes, and pushes nothing while it is red.

## Ship

When the user asked you to ship, commit the increment with a message that says what changed and why, references the ticket ("Refs #41", or "Closes #41" on the ticket's last increment), and carries the regression evidence. Then run `php artisan shipkit:ship`. It rebases onto the trunk, runs every check, pushes, and reviews what it pushed in a fresh session that did not write the code.

Read the review it prints. When it files a `review` issue, fix it in the next increment, before the next piece of new work. Never weaken, skip, or move a check to get a change pushed; a change to a check, a test listed in `.ai/rules/enforcement.md`, or agent guidance says why in its commit message.
