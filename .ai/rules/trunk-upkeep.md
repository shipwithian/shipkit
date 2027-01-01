---
paths:
    - '.github/**'
    - 'config/shipkit.php'
    - 'app/Support/Ship/**'
    - 'app/Support/Review/**'
---

# Looking after the trunk

Building and shipping a change needs only the `branches` rule. This is the setup behind it.

- **Setup.** `php artisan shipkit:doctor` checks that `gh` is signed in to a GitHub origin, that the trunk is the default branch, that a ruleset stops deleting and force-pushing it, and that the agent definitions are current; `--fix` sets up what it can. It warns when no reviewer is installed or no deploy hook is set.
- **CI** runs every check again on the pushed commit, with PostgreSQL and a clean install, and deploys it only when all pass and it is still the trunk's tip. It also checks changes offered by Dependabot and outside contributors; the user decides on those.
- **Protection and deploys**: `docs/branch-protection.md`.
- **Releases.** A release of a project is a `vMAJOR.MINOR.PATCH` tag on the trunk. ShipKit itself has none: a new project starts from its trunk.
