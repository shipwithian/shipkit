---
paths:
    - '**'
---

# General

## Version repositories with Git tags

Treat this repository as a versioned product. Use semantic versioning and publish stable releases as Git tags in `vMAJOR.MINOR.PATCH` form. Every change is pushed to the trunk, `main` by default, in small increments with `php artisan shipkit:ship` (see the `branches` rule); a release is a tag on the trunk. When this repository is used as a template, each generated project must establish its own independent version sequence and release tags rather than inheriting the template’s version history. Use Git tags as the version source of truth.

## Commit and ship increments

Inside the `implement` skill, running it on a ticket is the request to ship: commit each finished increment, with its test, and ship it with `php artisan shipkit:ship`, as the `branches` rule describes. Outside `implement`, leave changes uncommitted for review in Git source control unless the user asks for a commit or a ship. Either way, group separable changes into focused logical commits.
