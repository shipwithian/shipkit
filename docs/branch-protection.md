# Branch protection and team workflows

By default, ShipKit works on one branch, the trunk (`main`), with no pull requests. Every change is pushed with `php artisan shipkit:ship`, which pushes only when `composer ci:check` and `shipkit:checks` pass. CI then runs on the trunk, and its `deploy` job deploys only when every check passes. The review runs after the push and files findings as `review` issues assigned to the commit author; it never blocks.

For larger teams, compliance requirements, or open-source repositories accepting outside contributions, ShipKit also supports team-funded CI reviews, unreviewed-push auditing, external pull requests, and an opt-in pre-merge human approval mode.

## Default trunk ruleset

With `shipkit.workflow.require_approval` set to `false` (the default), the trunk needs little protection: its history must never be rewritten, and it must never be deleted. Only a repository admin can apply the ruleset. `php artisan shipkit:doctor --fix` creates it in ShipKit and in every project created from it.

GitHub offers no rulesets for a private repository on the free plan. There `shipkit:doctor` warns that the trunk is unprotected and checks the rest; with `require_approval` set to `true` it fails, because nothing would enforce the approval. Upgrade the plan or make the repository public, then run `--fix` again.

| Setting               | Value             | Why                                                                                                                       |
| --------------------- | ----------------- | ------------------------------------------------------------------------------------------------------------------------- |
| Target                | `refs/heads/main` | The trunk.                                                                                                                |
| Restrict deletions    | on                | The trunk is the project.                                                                                                 |
| Block force pushes    | on                | A force push rewrites what CI tested, what was deployed, and what the review issues point to.                             |
| Require pull requests | **off**           | Changes are pushed in small increments. `shipkit:ship` runs every check before the push, and CI decides the deploy after. |
| Bypass list           | none              | Nobody needs to rewrite the trunk.                                                                                        |

Replace `OWNER/REPO` with your GitHub repository (and `main` with your configured `SHIPKIT_TRUNK` if different):

```bash
gh api repos/OWNER/REPO/rulesets --method POST --input - <<'EOF'
{
  "name": "main (trunk)",
  "target": "branch",
  "enforcement": "active",
  "conditions": { "ref_name": { "include": ["refs/heads/main"], "exclude": [] } },
  "bypass_actors": [],
  "rules": [
    { "type": "deletion" },
    { "type": "non_fast_forward" }
  ]
}
EOF
```

## Parallel cloud sessions

In a Claude Code cloud session `php artisan shipkit:ship` pushes the session's branch and opens or updates a pull request, with no approval required: `shipkit.workflow.pull_requests` is on by default there. Merging it pushes to the trunk, where CI runs again and deploys. Set `SHIPKIT_PULL_REQUESTS=true` or `false` to choose it elsewhere. Give each session one `ready-for-agent` issue; the `branches` rule tells it how to see what the others are working on.

## Team-funded CI reviews

By default (`SHIPKIT_SHIP_REVIEW=now`), `shipkit:ship` runs `shipkit:review` locally using each developer's `claude` or `codex` account. Teams that prefer centralized billing can switch to CI-hosted reviews:

1. Set `SHIPKIT_SHIP_REVIEW=ci` (in `.env` or as a repository variable `gh variable set SHIPKIT_SHIP_REVIEW --body ci`).
2. Add the team API key secret for the configured runner (`gh secret set ANTHROPIC_API_KEY` for `claude`, or `gh secret set OPENAI_API_KEY` for `codex`).
3. `.github/workflows/review.yml` runs `php artisan shipkit:review` on pushes to the trunk and on same-repo pull requests targeting the trunk (skipping heads that already have a `shipkit/review` status), sets the `shipkit/review` status, and assigns any filed `review` issue to the commit author (or comments on the pull request). Fork pull requests are excluded so repository API secrets are never exposed to forks. If your project sets `SHIPKIT_TRUNK` to a branch other than `main`, update the static `branches:` trigger in `.github/workflows/tests.yml` and `.github/workflows/review.yml` to match.

## Auditing unreviewed pushes

If a teammate runs a plain `git push` instead of `php artisan shipkit:ship` (or forgets a `--review=later` backfill), `.github/workflows/review-audit.yml` runs `php artisan shipkit:review-audit` on `github.event.before` (on each push) and on the configured trunk once a day, flagging any commit past the 45-minute grace window that lacks a `shipkit/review` commit status without blocking deploys. A merged pull request also passes when a review comment on it names its last commit, which is how a cloud session records its review. `php artisan shipkit:doctor` also prints a non-blocking warning if `origin/<trunk>` is unreviewed past the grace window.

## Opt-in pre-merge human approval

Teams that require human approval before code lands (for compliance or while onboarding junior developers) can opt in without losing ShipKit's checks:

1. Set `SHIPKIT_REQUIRE_APPROVAL=true` (and optionally `SHIPKIT_APPROVALS=1` and `shipkit.workflow.approval_bypass_actors` in `config/shipkit.php` so trusted maintainers can bypass while others go through approval).
2. Run `php artisan shipkit:doctor --fix` to update the trunk ruleset with `pull_request` approval and `required_status_checks` (`ci`, `browser`, `flags-on`, `concurrency (pgsql)`).
3. Developers commit on a short-lived local branch and run `php artisan shipkit:ship` (or `--pr`), which rebases onto the trunk, runs `composer ci:check` and `shipkit:checks`, pushes the branch, opens or updates a pull request, and either runs `php artisan shipkit:review --pr=<number> --publish` locally (`SHIPKIT_SHIP_REVIEW=now`) or lets `.github/workflows/review.yml` review the same-repo pull request in CI (`SHIPKIT_SHIP_REVIEW=ci`).

## Outside contributors

Contributors without push access to the trunk open pull requests from a fork:

- `.github/workflows/tests.yml` runs `composer ci:check`, `browser`, `flags-on`, `concurrency`, and `shipkit:checks` on `pull_request` events so external PRs cannot weaken protected tests.
- Repository API key secrets are never exposed to fork workflows automatically. Maintainers review external PRs locally with `php artisan shipkit:review --pr=<number> --publish`, which fetches the PR commits, posts actionable findings as a PR comment, and sets the `shipkit/review` commit status on the PR head commit.

## Check that it works

1. Commit a one-line change on `main` and run `php artisan shipkit:ship`. It pushes, and the `tests` workflow runs on `main`.
2. `shipkit:ship` reviews the push and sets the `shipkit/review` status on the commit. A finding opens an issue labelled `review` assigned to the commit author.
3. With the deploy hook set, the `deploy` job runs only after the `ci`, `browser`, `flags-on`, and `concurrency` jobs pass.
4. Try `git push --force origin main`. GitHub rejects it.
