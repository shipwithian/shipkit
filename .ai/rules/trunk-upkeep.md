---
paths:
    - '.github/**'
    - 'config/shipkit.php'
    - 'app/Support/Ship/**'
    - 'app/Support/Review/**'
---

# Looking after the trunk

What the flow in the `branches` rule relies on. Building and shipping a change needs only that rule.

## Check the setup

`php artisan shipkit:doctor` checks everything the flow relies on: `gh` signed in to a GitHub origin, the configured review runner (`shipkit.review.runner`, `claude` or `codex`), the trunk as GitHub's default branch, a ruleset that blocks deleting and force-pushing it, and the `review` label; `--fix` sets up what it can. Where a private repository's plan offers no rulesets, it only warns that the trunk is unprotected, unless `shipkit.workflow.require_approval` is on. `shipkit:ship` refuses to start when the review could not run; if it does, run `shipkit:doctor` and tell the user what it reports, rather than shipping with `--review=later`.

## Outside contributors and opt-in approval

Outside contributors without push access to the trunk—and teams that explicitly opt into pre-merge human approval (`shipkit.workflow.require_approval`)—integrate through pull requests instead of pushing straight to the trunk. CI still runs `composer ci:check` and `shipkit:checks` on those pull requests. When `shipkit.ship.review` is `ci`, `.github/workflows/review.yml` reviews same-repo pull requests automatically; otherwise (and always for fork pull requests, so repository API secrets are never exposed to forks), maintainers review them with `php artisan shipkit:review --pr=<number> --publish`, which comments on the pull request and sets `shipkit/review` on its head commit. See `docs/branch-protection.md`.

## Releases

In a project created from ShipKit, a release is a `vMAJOR.MINOR.PATCH` tag on the trunk, cut by the maintainer, and the tags are the version's source of truth. Nothing needs merging to release: the trunk is always what would ship. ShipKit itself has no releases: a new project is created from its trunk, as with Laravel's starter kits.
