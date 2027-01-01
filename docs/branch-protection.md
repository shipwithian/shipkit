# Protecting the trunk

ShipKit is made for one developer per project, working on one branch, the trunk (`main`). `php artisan shipkit:ship` pushes only when `composer ci:check`, `shipkit:checks`, and, for a frontend change, `composer test:browser` pass. CI then runs on the trunk, and its `deploy` job deploys the tip once every check passes on it.

## The ruleset

The trunk needs one protection: it is never deleted, and its history is never rewritten. `php artisan shipkit:doctor --fix` creates the ruleset, which only a repository admin can do:

| Setting               | Value             | Why                                                                               |
| --------------------- | ----------------- | --------------------------------------------------------------------------------- |
| Target                | `refs/heads/main` | The trunk.                                                                        |
| Restrict deletions    | on                | The trunk is the project.                                                         |
| Block force pushes    | on                | A force push rewrites what CI tested and what was deployed.                       |
| Require pull requests | **off**           | `shipkit:ship` runs every check before the push, and CI decides the deploy after. |
| Bypass list           | none              | Nobody needs to rewrite the trunk.                                                |

GitHub offers no rulesets for a private repository on the free plan. There `shipkit:doctor` warns that the trunk is unprotected and checks the rest.

## Deploys

1. On the host (Laravel Cloud: the environment's deployment settings), turn off push to deploy, so only CI deploys.
2. Copy the environment's deploy hook URL into the repository: `gh secret set LARAVEL_CLOUD_DEPLOY_HOOK`.
3. Set `SHIPKIT_PRODUCTION_URL`, so agents can say where to see each change.

## Pull requests from others

`.github/workflows/tests.yml` also runs on pull requests, so Dependabot's and an outside contributor's changes meet the same checks. Merge them on GitHub.

## A team

ShipKit has no approval or review queue for teams. A project that grows into one adds GitHub's own required reviews to the ruleset and stops using `shipkit:ship` to push.
