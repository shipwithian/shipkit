---
paths:
    - '**'
---

# The trunk

Every change goes to one branch, the trunk: `php artisan config:show shipkit.workflow.trunk`, `main` unless the project set `SHIPKIT_TRUNK`. By default there are no pull requests. Small increments reach the trunk often, each one checked before the push, reviewed after it, and deployed once CI is green on the trunk. Big batches are where integration goes wrong; small increments, validated often, are what keep the trunk deployable. `php artisan shipkit:doctor` checks everything the flow relies on: `gh` signed in to a GitHub origin, the configured review runner (`shipkit.review.runner`, `claude` or `codex`), the trunk as GitHub's default branch, a ruleset that blocks deleting and force-pushing it, and the `review` label; `--fix` sets up what it can. Where a private repository's plan offers no rulesets, it only warns that the trunk is unprotected, unless `shipkit.workflow.require_approval` is on. `shipkit:ship` refuses to start when the review could not run; if it does, run `shipkit:doctor` and tell the user what it reports, rather than shipping with `--review=later`.

## One session, one change, one worktree

Before its first edit, a session that will change the project moves into a worktree of its own, so sessions never touch each other's files. Reading, planning, and answering questions need none, and neither does a session that already runs in one.

1. From the main checkout, run `php artisan shipkit:worktree {name}`, named after the change (`orders-export`). It cuts a branch from the latest trunk and gives it its own dependencies, `.env`, database, dev server port, and session cookie. In a worktree a client made without dependencies, run the main checkout's copy to finish it: `php "$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")/artisan" shipkit:worktree "$(basename "$PWD")"`.
2. Move the session into it: in Claude Code, call `EnterWorktree` with its `path`; elsewhere, change directory and use only paths inside it.
3. Build, commit, and ship there. Later increments of the same change stay in the same worktree; an unrelated change gets a new session.

Finished worktrees are cleared when a later one is created: those the command made, a day after they last moved, with nothing uncommitted or unshipped. Those left idle that still hold work are listed instead. `php artisan shipkit:worktree {name} --remove` clears one at once, and refuses while work would be lost.

## Ship each increment

Work in the session's worktree. Commit one working step at a time, each with its test, and ship it with `php artisan shipkit:ship`, which rebases onto the trunk, runs `composer ci:check`, and `composer test:browser` when the frontend changed, pushes, and then reviews what it pushed. A red check pushes nothing: fix it and ship again. The exit code says what stopped it: 2 a conflict, 3 a red check, 4 the wait for another session, 5 a refused push, 1 anything else. Sessions in worktrees of the same clone take turns: `shipkit:ship` waits while another one is between its rebase and its push, so let it wait rather than stopping it. A clone on another machine is not covered, and there `shipkit:ship` rebases and checks once more when someone pushed first. From a branch, `shipkit:ship` pushes to the trunk, never to the branch: a branch stays local, lives a few hours, and is shipped at least daily, and `shipkit:ship` warns when the oldest commit it ships, from a branch or the trunk, is older than `shipkit.ship.max_age_hours`. When `shipkit:ship` warns that the batch is big, ship the next change in smaller steps. After the push it also fast-forwards the checkout that has the trunk, and its agent files, because the next session starts there; one with changes or commits of its own is left alone, with a warning.

Reference the ticket in the commit message ("Refs #41", or "Closes #41" on its last increment), so the review reads the spec and the issue closes itself.

## When the trunk moved

Other sessions ship while this one builds, so a moved trunk is normal and no reason to stop: `shipkit:ship` rebases onto it and runs every check again. When the rebase conflicts, run `git pull --rebase origin main` (the trunk's name), and:

- **Both changes can stand** (imports, neighbouring lines, a list both added to): keep both, run the affected tests, and ship.
- **They disagree about behaviour** (a rule, a name, or what a screen does): read the other commit's message. What is already on the trunk stands: adapt your change to it, and say in your report what you changed. Ask only when your request cannot be delivered without undoing theirs.

Regenerate a conflicted lock file or generated file instead of merging it by hand.

## After the push

A push is finished when CI is, not when it lands. Follow the `tests` run of the pushed commit in the background (`gh run watch <id> --exit-status`), then show the output table (the `general` rule). A newer push does not cancel it, but only the trunk's tip is deployed: when a newer commit is there by the time the checks pass, the `deploy` job is skipped and that commit's run deploys both. When it fails, "When the trunk breaks" below applies to the session that pushed.

The user reviews in production and opens a new session for what they want changed, so treat a report about production as the most urgent work there is: reproduce it, fix it with a test, and ship.

## Keep the trunk deployable

Every push can deploy, so an increment is complete in itself: its migrations, code, tests, and frontend together. Its migrations expand before they contract, so the code still running keeps working against the new schema (the `migrations` rule). Work that is not ready for users ships switched off, behind a flag in `app/Flags` (`.ai/rules/flags.md`), rather than waiting on a branch. Never force-push the trunk or rewrite its history. A test that `.ai/rules/enforcement.md` pairs with a rule is never deleted, thinned, or skipped quietly: `php artisan shipkit:checks` refuses that, before the push and again in CI, unless a commit carries a `Weakens-check: <TestName> <reason>` trailer naming that test. It counts tests and skip markers, so an emptied test body still relies on the review.

## When the trunk breaks

When CI goes red on the trunk or production misbehaves, fixing it comes before anything else. Revert the commit (`git revert <sha>`, then `php artisan shipkit:ship`) to get back to green, then fix forward in a new increment. A fix is just the next increment; there are no hotfix branches.

## Review findings come first

`shipkit:ship` files the review's findings as one GitHub issue labelled `review` and assigned to the person who pushed. The session that pushed fixes its own `review` issue in its next increment, `fix-first` findings before any other, and closes it from the commit that fixes it ("Fixes #90"), keeping the ticket's "Refs #41" beside it so `shipkit:review` reviews the fix against the ticket. `shipkit:doctor` warns about a `review` issue open longer than `shipkit.ship.review_issue_days`.

An issue nobody is working on, because its session ended, is claimed before it is fixed: `gh issue comment <number> --body "Fixing in <worktree>"`, and only when no such comment from the last day is there. That keeps agents that share one GitHub account from fixing the same issue twice.

## Outside contributors and opt-in approval

Outside contributors without push access to the trunk—and teams that explicitly opt into pre-merge human approval (`shipkit.workflow.require_approval`)—integrate through pull requests instead of pushing straight to the trunk. CI still runs `composer ci:check` and `shipkit:checks` on those pull requests. When `shipkit.ship.review` is `ci`, `.github/workflows/review.yml` reviews same-repo pull requests automatically; otherwise (and always for fork pull requests, so repository API secrets are never exposed to forks), maintainers review them with `php artisan shipkit:review --pr=<number> --publish`, which comments on the pull request and sets `shipkit/review` on its head commit. See `docs/branch-protection.md`.

## Releases

In a project created from ShipKit, a release is a `vMAJOR.MINOR.PATCH` tag on the trunk, cut by the maintainer, and the tags are the version's source of truth. Nothing needs merging to release: the trunk is always what would ship. ShipKit itself has no releases: a new project is created from its trunk, as with Laravel's starter kits.
