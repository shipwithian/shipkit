---
paths:
    - '**'
---

# General

## Version repositories with Git tags

In a project created from ShipKit, treat the repository as a versioned product: use semantic versioning and publish stable releases as Git tags in `vMAJOR.MINOR.PATCH` form. Every change is pushed to the trunk, `main` by default, in small increments with `php artisan shipkit:ship` (see the `branches` rule); a release is a tag on the trunk. Use Git tags as the version source of truth. ShipKit itself is not versioned: new projects are created from its trunk.

## Commit and ship increments

Inside the `implement` skill, running it on a ticket is the request to ship: commit each finished increment, with its test, and ship it with `php artisan shipkit:ship`, as the `branches` rule describes. Outside `implement`, leave changes uncommitted for review in Git source control unless the user asks for a commit or a ship, and once `composer ci:check` is green, recommend shipping them with `php artisan shipkit:ship`. Either way, group separable changes into focused logical commits.
