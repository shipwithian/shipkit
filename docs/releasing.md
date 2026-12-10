# Releasing

ShipKit publishes one package, the template `shipwithian/shipkit`. `laravel new my-app --using=shipwithian/shipkit` installs its latest tag. A project copies the template once and owns every file from then on, so a release only changes what new projects start from; it never reaches an existing project.

A release is a tag on `main`. Nothing is built or rewritten for it: the tag points at the commit the release workflow proved.

## Set up once

Only the maintainer can do these.

1. **Register the package on Packagist.** Submit `https://github.com/shipwithian/shipkit` and enable the GitHub update hook, so a pushed tag is listed within seconds.
2. **Protect the tags.** Add a tag ruleset on `v*` that blocks deletion and updates, so a published version cannot be moved.

## Release

1. **Date the notes.** In `CHANGELOG.md`, replace `Unreleased` with the version and date, commit it on `main`, and ship it with `php artisan shipkit:ship`. The release does not do this for you. `main` is always what would ship, so nothing needs merging first.
2. **Run the release.** From the Actions tab, run **release** on `main` with the version, such as `1.0.0`. It refuses a malformed or existing version, creates a project from the commit with `.github/scripts/fresh-project.sh`, and runs `composer ci:check` in it. It also checks that `ci:check` fails when the checks are unregistered or a mapped model is unguarded. Only then does it push the tag `v1.0.0`, so a release that cannot work leaves nothing behind.
3. **Check it as a user would.** In an empty folder, run `laravel new release-check --using=shipwithian/shipkit`, then `cd release-check && composer ci:check`. Delete the folder afterwards.
4. **Publish the notes.** Create the GitHub release for the tag from the matching `CHANGELOG.md` section:

```bash
gh release create v1.0.0 --title "ShipKit 1.0.0" --notes-file notes.md
```

If the release fails, nothing was published: fix `main` and run it again with the same version. Never move a tag.

## Versioning

ShipKit uses [semantic versioning](https://semver.org) for the template. Because no project receives a release, the version only tells someone comparing releases how large the change is:

- A release that **tightens a guard**, so that code which passed a check before can fail it, is a **major** version. Its changelog section names the check, the failure it reports, and the fix, so a project that wants the check can copy it across by hand.
- A release that adds a check or guard without failing any passing project is **minor**; a fix is **patch**.
- A project created from ShipKit starts its own version sequence and tags; it does not inherit these.
