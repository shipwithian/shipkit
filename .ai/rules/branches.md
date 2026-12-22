---
paths:
    - '**'
---

# The trunk

Every change goes to one branch, the trunk: `php artisan config:show shipkit.workflow.trunk`, `main` unless the project set `SHIPKIT_TRUNK`. By default there are no pull requests. Small increments reach the trunk often, each one checked before the push, reviewed after it, and deployed once CI is green on the trunk. Big batches are where integration goes wrong; small increments, validated often, are what keep the trunk deployable. `php artisan shipkit:doctor` checks everything the flow relies on: `gh` signed in to a GitHub origin, the configured review runner (`shipkit.review.runner`, `claude` or `codex`), the trunk as GitHub's default branch, a ruleset that blocks deleting and force-pushing it, and the `review` label; `--fix` sets up what it can. Where a private repository's plan offers no rulesets, it only warns that the trunk is unprotected, unless `shipkit.workflow.require_approval` is on. `shipkit:ship` refuses to start when the review could not run; if it does, run `shipkit:doctor` and tell the user what it reports, rather than shipping with `--review=later`.

## Ship each increment

Work on the trunk, or on a short-lived local branch: a worktree, or a branch you cut for a few hours. Commit one working step at a time, each with its test, and ship it with `php artisan shipkit:ship`, which rebases onto the trunk, runs `composer ci:check`, pushes, and then reviews what it pushed. A red check pushes nothing: fix it and ship again. From a branch, `shipkit:ship` pushes to the trunk, never to the branch (except in a cloud session, below): a branch stays local, lives a few hours, and is shipped at least daily, and `shipkit:ship` warns when the oldest commit it ships, from a branch or the trunk, is older than `shipkit.ship.max_age_hours`. When `shipkit:ship` warns that the batch is big, ship the next change in smaller steps.

Reference the ticket in the commit message ("Refs #41", or "Closes #41" on its last increment), so the review reads the spec and the issue closes itself.

## Cloud sessions

Many Claude Code cloud sessions work at once, each on its own machine, and each may push only its own branch. There `shipkit:ship` pushes that branch and opens or updates a pull request, because `shipkit.workflow.pull_requests` is on by default when `CLAUDE_CODE_REMOTE` is set. A person merges it, which puts it on the trunk. Everything else in this rule still holds: small increments, green checks, and a review of each.

GitHub is the only record the sessions share, so one ticket is one session, one branch, and one pull request:

1. Before starting a ticket, look for an open pull request that names it: `gh api 'repos/{owner}/{repo}/pulls?state=open&per_page=100' --jq '.[] | [.number, .title, .body] | @tsv'`. When one does, that ticket is taken: tell the user and stop.
2. Compare the files you will change with those of the open pull requests (`gh api repos/{owner}/{repo}/pulls/<number>/files?per_page=100 --jq '.[].filename'`). When both change a migration, a model, or the same page, tell the user, and wait for the other to merge.
3. Ship the first increment early, with "Refs #41" or "Closes #41" in its commit message, so other sessions see the ticket is taken.

The review is posted as a comment on the pull request, not as a `review` issue. Fix its `fix-first` and `fix-next` findings on the same branch and ship again before telling the user it is ready to merge.

Cloud sessions refuse the GraphQL calls behind `gh issue` and `gh pr`: use `gh api`, as `.ai/issue-tracker.md` shows.

## Keep the trunk deployable

Every push can deploy, so an increment is complete in itself: its migrations, code, tests, and frontend together. Its migrations expand before they contract, so the code still running keeps working against the new schema (the `migrations` rule). Work that is not ready for users ships switched off, behind a flag in `app/Flags` (`.ai/rules/flags.md`), rather than waiting on a branch. Never force-push the trunk or rewrite its history. A test that `.ai/rules/enforcement.md` pairs with a rule is never deleted, thinned, or skipped quietly: `php artisan shipkit:checks` refuses that, before the push and again in CI, unless a commit carries a `Weakens-check: <TestName> <reason>` trailer naming that test. It counts tests and skip markers, so an emptied test body still relies on the review.

## When the trunk breaks

When CI goes red on the trunk or production misbehaves, fixing it comes before anything else. Revert the commit (`git revert <sha>`, then `php artisan shipkit:ship`) to get back to green, then fix forward in a new increment. A fix is just the next increment; there are no hotfix branches.

## Review findings come first

`shipkit:ship` files the review's findings as one GitHub issue labelled `review` and assigned to the person who pushed. Before starting new work, fix your open `review` issues in the next increment, `fix-first` findings before any other, and close each issue from the commit that fixes it ("Fixes #90"), keeping the ticket's "Refs #41" beside it so `shipkit:review` reviews the fix against the ticket. `shipkit:doctor` warns about a `review` issue open longer than `shipkit.ship.review_issue_days`.

## Outside contributors and opt-in approval

Outside contributors without push access to the trunk—and teams that explicitly opt into pre-merge human approval (`shipkit.workflow.require_approval`)—integrate through pull requests instead of pushing straight to the trunk. CI still runs `composer ci:check` and `shipkit:checks` on those pull requests. When `shipkit.ship.review` is `ci`, `.github/workflows/review.yml` reviews same-repo pull requests automatically; otherwise (and always for fork pull requests, so repository API secrets are never exposed to forks), maintainers review them with `php artisan shipkit:review --pr=<number> --publish`, which comments on the pull request and sets `shipkit/review` on its head commit. See `docs/branch-protection.md`.

## Releases

In a project created from ShipKit, a release is a version tag on the trunk, cut by the maintainer. Nothing needs merging to release: the trunk is always what would ship. ShipKit itself has no releases: a new project is created from its trunk, as with Laravel's starter kits.
