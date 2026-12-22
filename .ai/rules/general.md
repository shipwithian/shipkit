---
paths:
    - '**'
---

# General

## Version repositories with Git tags

In a project created from ShipKit, treat the repository as a versioned product: use semantic versioning and publish stable releases as Git tags in `vMAJOR.MINOR.PATCH` form. Every change is pushed to the trunk, `main` by default, in small increments with `php artisan shipkit:ship` (see the `branches` rule); a release is a tag on the trunk. Use Git tags as the version source of truth. ShipKit itself is not versioned: new projects are created from its trunk.

## Commit and ship increments

Inside the `implement` skill, running it on a ticket is the request to ship: commit each finished increment, with its test, and ship it with `php artisan shipkit:ship`, as the `branches` rule describes. Outside `implement`, leave changes uncommitted for review in Git source control unless the user asks for a commit or a ship, and once `composer ci:check` is green, recommend shipping them with `php artisan shipkit:ship`. Either way, group separable changes into focused logical commits.

## Show the output

The user judges what a change delivers, not how it was built; proving the process is the agent's job. Every hand-back leads with the output, before it recommends shipping, and again after a ship:

1. One or two sentences saying what is different now, in the user's words.
2. The output table, one row for each thing the user can check:

| What changed         | Where to see it         | What you should see                           | Checked by                     |
| -------------------- | ----------------------- | --------------------------------------------- | ------------------------------ |
| Roles can be renamed | `/roles`, Edit on a row | The new name in the list, and a "Saved" toast | Renamed one in the running app |

3. Anything failing, unchecked, or waiting on the user's decision.

- "Where to see it" is something the user can open or run: a full URL, a command, or a file.
- "Checked by" names what was actually observed. Write "Not checked" when nothing was.
- Observe a screen, form, or endpoint in the running app through the `verify-app` skill, and attach a screenshot of each screen that looks different.
- A change with nothing to look at, such as a refactor, gets one row saying what must still behave the same.
- Leave out files, classes, and implementation choices unless the user asks or must decide something about them.
