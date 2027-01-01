#!/usr/bin/env bash
#
# Create a project from ShipKit's installer archive and prove it is fully enforced on day one:
# `composer ci:check` passes, and fails when ShipKit's testsuite is unregistered or a guarded
# model is swapped for an unguarded one.
#
# Usage: .github/scripts/fresh-project.sh [project-directory]
# SHIPKIT_ARCHIVE_REF picks the commit to archive (default HEAD); `git stash create` archives
# uncommitted changes to tracked files.

set -euo pipefail

checkout="$(git rev-parse --show-toplevel)"
project="${1:-$(mktemp -d)/fresh-project}"
ref="${SHIPKIT_ARCHIVE_REF:-HEAD}"

step() {
    printf '\n\033[1m==> %s\033[0m\n' "$1"
}

fail() {
    printf '\n\033[31mFAIL: %s\033[0m\n' "$1" >&2
    exit 1
}

# Run `composer ci:check` and require it to fail with the given message in its output.
expect_ci_check_failure() {
    local description="$1" message="$2" output

    if output="$(composer ci:check --no-interaction 2>&1)"; then
        printf '%s\n' "$output"
        fail "composer ci:check passed although $description."
    fi

    if ! grep -qF -- "$message" <<<"$output"; then
        printf '%s\n' "$output"
        fail "composer ci:check failed, but not with the expected message: $message"
    fi

    echo "composer ci:check failed as expected: $message"
}

step "Building the installer archive of $ref into $project"
if [ -e "$project" ] && [ -n "$(ls -A "$project")" ]; then
    fail "$project already exists and is not empty."
fi
mkdir -p "$project"
git -C "$checkout" archive --format=tar "$ref" | tar -x -C "$project"
cd "$project"

step "Creating the project the way composer create-project does"
php -r "file_exists('.env') || copy('.env.example', '.env');"

composer install --no-interaction --no-progress

if jq -e '.packages[] | select(.name | startswith("shipwithian/"))' composer.lock >/dev/null; then
    fail "composer.lock still names a shipwithian/ package; a project owns all of ShipKit's code."
fi

composer run-script post-create-project-cmd --no-interaction

step "Rewriting the files the Laravel installer rewrites with --pest and --boost"
composer require pestphp/pest-plugin-drift --dev --no-interaction --no-progress
# A clean environment, because Pest adds an argument that --drift refuses when an AI agent runs it.
env -i HOME="$HOME" PATH="$PATH" ./vendor/bin/pest --drift
composer remove pestphp/pest-plugin-drift --dev --no-interaction --no-progress
./vendor/bin/pint --quiet
php artisan boost:install --guidelines --skills --mcp --no-interaction

npm ci --no-audit --no-fund
npm run build

# No git repository on purpose: `laravel new` creates one only with --git, so ci:check must pass without one.
step "composer ci:check passes in the new project"
composer ci:check --no-interaction

step "The tests that read git pass once the project is a repository"
git init --quiet
git add --all
php artisan test --compact tests/Feature/TemplateArchiveTest.php

step "A feature make:feature-resource writes passes composer ci:check untouched"
php artisan make:feature-resource Rentals EquipmentItem item_name:string contact_email:email:optional daily_rate:integer care_notes:text:optional returned_on:date:optional --no-interaction
php artisan make:feature-resource Suppliers Supplier name:string:unique email:email:optional notes:text:optional --archive --no-interaction
composer types:generate
composer fix
composer ci:check --no-interaction

step "composer ci:check fails when ShipKit's testsuite is not registered"
cp phpunit.xml phpunit.xml.orig
perl -0pi -e 's#\s*<testsuite name="ShipKit">.*?</testsuite>##s' phpunit.xml
if grep -qF 'tests/ShipKit' phpunit.xml; then
    fail "Could not remove ShipKit's testsuite from phpunit.xml."
fi
expect_ci_check_failure "ShipKit's testsuite is not registered" "Register ShipKit's checks in phpunit.xml"
mv phpunit.xml.orig phpunit.xml

step "composer ci:check fails when a mapped model does not use GuardsInvariants"
cp config/shipkit.php config/shipkit.php.orig
perl -pi -e "s#'user' => User::class#'user' => Illuminate\\\\Foundation\\\\Auth\\\\User::class#" config/shipkit.php
if ! grep -qF "'user' => Illuminate\\Foundation\\Auth\\User::class" config/shipkit.php; then
    fail "Could not map the user model to an unguarded class in config/shipkit.php."
fi
expect_ci_check_failure "a mapped model is unguarded" "does not use GuardsInvariants"
mv config/shipkit.php.orig config/shipkit.php

step "The new project is fully enforced"
