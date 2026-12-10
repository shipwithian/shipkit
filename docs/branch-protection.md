# Branch protection

ShipKit works on one branch, the trunk (`main`), with no pull requests. Every change is pushed with `php artisan shipkit:ship`, which pushes only when `composer ci:check` passes. CI then runs on the trunk, and its `deploy` job deploys only when every check passed. The review runs after the push and files findings as `review` issues; it never blocks.

So the trunk needs little protection: its history must never be rewritten, and it must never be deleted. Only a repository admin can apply the ruleset. `php artisan shipkit:doctor --fix` creates it, in ShipKit and in every project created from it; this file explains it and gives the manual command.

## The ruleset

| Setting               | Value             | Why                                                                                                                       |
| --------------------- | ----------------- | ------------------------------------------------------------------------------------------------------------------------- |
| Target                | `refs/heads/main` | The trunk.                                                                                                                |
| Restrict deletions    | on                | The trunk is the project.                                                                                                 |
| Block force pushes    | on                | A force push rewrites what CI tested, what was deployed, and what the review issues point to.                             |
| Require pull requests | **off**           | Changes are pushed in small increments. `shipkit:ship` runs every check before the push, and CI decides the deploy after. |
| Bypass list           | none              | Nobody needs to rewrite the trunk.                                                                                        |

```bash
gh api repos/shipwithian/shipkit/rulesets --method POST --input - <<'EOF'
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

## Check that it works

1. Commit a one-line change on `main` and run `php artisan shipkit:ship`. It pushes, and the `tests` workflow runs on `main`.
2. `shipkit:ship` reviews the push and sets the `shipkit/review` status on the commit. A finding opens an issue labelled `review`.
3. With the deploy hook set, the `deploy` job runs only after `ci` and both `concurrency` jobs pass.
4. Try `git push --force origin main`. GitHub rejects it.
