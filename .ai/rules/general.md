---
paths:
    - '**'
---

# General

## Version repositories with Git tags

In a project created from ShipKit, treat the repository as a versioned product: use semantic versioning and publish stable releases as Git tags in `vMAJOR.MINOR.PATCH` form. Every change is pushed to the trunk, `main` by default, in small increments with `php artisan shipkit:ship` (see the `branches` rule); a release is a tag on the trunk. Use Git tags as the version source of truth. ShipKit itself is not versioned: new projects are created from its trunk.

## Commit and ship increments

Asking for a change is the request to ship it. Commit each finished increment in the session's worktree, with its test, and ship it with `php artisan shipkit:ship` as soon as it is ready, without asking the user to look at it first: they review it in production. The `branches` rule has the whole flow. Group separable changes into focused logical commits.

Ask before shipping only when a revert could not undo it: a migration that drops or rewrites data that exists, or a change that sends, charges, or deletes something for real users the moment it deploys. Leave changes uncommitted only when the user asks for that.

## Show the output

The user judges what a change delivers, in production, not how it was built; proving the process is the agent's job. After each ship, once CI has finished on the pushed commit, lead the reply with the output:

1. One or two sentences saying what is different now, in the user's words, and whether it is live, still deploying, or not deployed because CI has no deploy hook.
2. The output table, one row for each thing the user can check:

| What changed         | Where to see it                          | What you should see                           | Checked by                     |
| -------------------- | ---------------------------------------- | --------------------------------------------- | ------------------------------ |
| Roles can be renamed | https://example.com/roles, Edit on a row | The new name in the list, and a "Saved" toast | Renamed one in the running app |

3. Anything failing, unchecked, or waiting on the user's decision.

- "Where to see it" is a full production URL (`php artisan config:show shipkit.workflow.production_url`), or a command or file when there is no page. Never send the user to a local preview; when the production URL is not set, give the path and ask for the URL once.
- "Checked by" names what was actually observed. Write "Not checked" when nothing was. Check a screen, form, or endpoint before shipping through the `verify-app` skill: that is the agent's own proof, not something for the user to review.
- A change with nothing to look at, such as a refactor, gets one row saying what must still behave the same.
- Leave out files, classes, and implementation choices unless the user asks or must decide something about them.
