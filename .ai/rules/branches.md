---
paths:
    - 'app/Support/Ship/**'
    - 'app/Console/Commands/ShipCommand.php'
    - 'app/Console/Commands/WorktreeCommand.php'
---

# The trunk

Everything goes to one branch, the trunk: `main`, unless `SHIPKIT_TRUNK` says otherwise. Work on it, in the main checkout. Read this when a ship stops, CI goes red, or another agent shares the folder.

## Ship

1. Commit one working step with its test, naming its files: `git add <paths>`, then `git commit -m "..." -- <paths>`. Never `git add -A`, which takes another session's files with yours.
2. Run `php artisan shipkit:ship`. It rebases, runs `composer ci:check`, and `composer test:browser` when the frontend changed, and pushes the commit it checked. Red pushes nothing.
3. Run the `gh run watch` command it prints in the background and report to the user now. Speak again only when CI fails.

It exits with 2 for a conflict, 3 for a red check, 4 when another session held the lock too long, 5 for a refused push, and 1 for anything else.

A push is complete in itself: migration, code, and tests together, and a migration that the running code can live with (the `migrations` rule).

## Review

`shipkit:ship` reviews a push that touches sign-in, access, or the workflow itself (`shipkit.ship.review_paths`), or whose migration could lose data, in a fresh session. Ask for one on anything else risky with `--review`. Fix its `fix-first` findings at once, and mention the rest to the user.

## When CI or production breaks

It comes before anything else. `git revert <sha>` and ship, then fix it with a test. A problem the user reports in production is just as urgent.

## Conflicts

Run `git pull --rebase origin main`. Keep both changes when both can stand. When they disagree, what is on `main` wins: adapt yours and say so. Regenerate lock files and generated files rather than merging them.

## A folder you share

Files you did not change belong to another session. Never stash, reset, discard, or commit them. When they stop a ship, move only your commits:

1. `php artisan shipkit:worktree {name}` makes a folder with its own branch, dependencies, database, and port.
2. There, `git cherry-pick <your shas>` and ship. Its commits go to `main`; its branch is never pushed.

Agents meant to run side by side each get a worktree from the start: the `parallel-build` skill. Finished ones are cleared when a later one is made, or with `--remove`.
