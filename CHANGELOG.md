# Changelog

ShipKit follows [semantic versioning](https://semver.org). A project created from ShipKit is a one-time copy that owns all of its code and starts its own version sequence; it never receives a later release. Until 9.0, the guards and checks lived in the `shipwithian/shipkit-core` package, which projects updated with Composer; its history is in this repository's git log under `packages/shipkit-core`.

## Unreleased: 9.0

ShipKit is now a starter kit with nothing behind it, like Laravel's React kit: a project owns every file, and no ShipKit package or command updates it.

- **No `shipwithian/shipkit-core`:** its code is part of the template, in Laravel's folders. `DomainException` and `SystemRecordIsNotProtected` are in `app/Exceptions`; `GuardsInvariants` and `GuardsPivotInvariants` in `app/Concerns`; `SystemRole`, `SystemPermission`, and `ChannelKind` in `app/Enums`; `BootstrapAccessControlAction` in `app/Actions/AccessControl`; the `shipkit:*` and `make:feature` commands in `app/Console/Commands`; and `ProjectLayout`, `GuardedBuilder`, `GuardedModelMap`, `BulkWriteBypassesInvariants`, `GuardedModelIsMisconfigured`, `Flags`, `Flag`, `ForGuests`, and `Channel` in `app/Support`. `App\Providers\ShipKitServiceProvider` boots the guards and flags.
- **The checks are the project's tests:** the `ShipKit` testsuite runs `tests/ShipKit`, and `shipkit:verify` requires it there. `shipkit:checks` follows a protected test that Git sees as moved instead of reporting it deleted.
- **The guidance is the project's files:** the rules are in `.ai/rules`, the skills in `.ai/skills`, the architecture and sub-agent guidelines in `.ai/guidelines/shipkit`, and the agent definitions in `.ai/agents`.
- **Removed:** `shipkit:upgrade`, the `upgrade` skill, `shipkit.json`, `UPGRADE.md`, and the split-core workflow. A release is now a tag on `main` once a fresh project from that commit passes `composer ci:check`.
- **A project on 8.x or earlier:** it keeps working with the `shipkit-core` version it has installed. To own the code instead, copy `vendor/shipwithian/shipkit-core` into place following the layout above, then `composer remove shipwithian/shipkit-core`.

## Unreleased: 8.0

Requires `shipwithian/shipkit-core` 8.0, whose new architecture checks this template passes.

- **`$actor` everywhere:** the Settings and Auth Actions and Queries that named the acting user `$user` now name it `$actor`. The personal access client ids moved to `OAuthClient::personalAccessIds()`, connected apps to the `OAuthClient::connectedTo()` scope, and the API two-factor cache key to `App\Services\Auth\ApiTwoFactorChallengeCache`.
- **Roles and permissions paginate:** both pages list 25 at a time with `ListPagination`, and the `list_roles` MCP tool takes a `page` and returns `pagination`. The users page's role filter reads every role from the new `AssignableRoleListQuery`.
- **Factories:** `Role` and `Permission` have factories, with the `web` guard.
- **Protected records:** `ProtectedRecordCannotBeChanged` is split into one class per rule: `ProtectedRoleCannotBeRenamed`, `ProtectedRoleCannotBeDeleted`, `ProtectedPermissionCannotBeRenamed`, `ProtectedPermissionCannotBeDeleted`, `ProtectedPermissionCannotBeRemoved`, and `ProtectionMarkerCannotBeChanged`. Messages and fields are unchanged.
- **Dates on the settings pages:** the passkey, personal access token, and connected app props send `created_at`, `last_used_at`, `expires_at`, and `approved_at` as ISO 8601 strings instead of the `*_diff` fields, and the pages format them with the new `relativeTime()` in `resources/js/lib/relative-time.ts`.
- **Auth API:** sending the email verification link and the password reset link moved from the API controllers into `SendApiEmailVerificationAction` and `SendApiPasswordResetLinkAction`.

## Unreleased: 7.0

Requires `shipwithian/shipkit-core` 7.0, which moves ShipKit to trunk-based development: one branch, `main`, no pull requests. [UPGRADE.md](packages/shipkit-core/UPGRADE.md#upgrading-to-70) has the steps.

- **Workflow:** every change is pushed to `main` with `php artisan shipkit:ship`, and `SHIPKIT_TRUNK` (`main`) replaces `SHIPKIT_INTEGRATION_BRANCH`.
- **Deploys:** the `tests` workflow's new `deploy` job calls the host's deploy hook (`LARAVEL_CLOUD_DEPLOY_HOOK`) with the tested commit, once `ci`, `flags-on`, and both `concurrency` jobs pass, so push to deploy can be turned off.
- **Weakened checks:** the `ci` job runs `shipkit:checks` on every push, with the full history checked out.
- **Flags:** Laravel Pennant is installed, with its `features` table. The shared `flags` prop tells pages which flags are on, and a `flags-on` CI job, which `deploy` waits for, runs the suite with every flag on.
- **Removed:**
    - the `pull request base` workflow;
    - `.github/CODEOWNERS` and `CodeOwnersTest`;
    - `staging` from the CI triggers.
- **Dependabot:** targets `main`. Its pull requests are the only ones left.
- **Docs:**
    - The README's "Trunk and deploys" replaces "Branches and deploys".
    - `docs/branch-protection.md` is one small ruleset plus the move from the pull request workflow.
    - `docs/releasing.md` drops the release pull request.

## 6.0.1 (2026-11-24)

Requires `shipwithian/shipkit-core` 6.0.1. Nothing to upgrade by hand: `composer update shipwithian/shipkit-core` runs `boost:update`, which recompiles `CLAUDE.md` and `AGENTS.md`.

- **Agent guidance:** the `subagents` guideline also covers the session's own model, naming which model suits each workflow skill (opus to plan, sonnet to build). The agent suggests a switch once when a skill starts on the wrong one.

## 6.0.0 (2026-11-24)

Requires `shipwithian/shipkit-core` 6.0, a major release: two of its checks fail code that passed 5.2. [UPGRADE.md](packages/shipkit-core/UPGRADE.md#upgrading-to-60) has the steps, and from this release `php artisan shipkit:upgrade --from=5.2.0` brings the template's changes into a project's own files.

- **Lint:** `vp check` enables oxlint's React plugin and `react/forbid-elements`, so a hand-built `<button>`, `<input>`, `<label>`, `<select>`, `<textarea>`, `<table>`, or `<dialog>` is flagged in the editor, naming the shadcn/ui primitive to use (the OAuth consent form's hidden fields are exempt). The React plugin's `purity` rule also caught the footer reading the date during render; the year is now read once.
- **Independent review, enforced:** `php artisan shipkit:review` (from `shipkit-core`) reviews the current pull request locally and sets the `shipkit/review` status; `docs/branch-protection.md` adds it to the required checks of `staging`, and `config/shipkit.php` gains the `review` block.
- **Dependencies:** `laravel/framework` 13.43 (clears the concurrency advisory), `laravel/passport` 13.12 with `phpseclib` 4.0.4 (Passport no longer pins the version with the PBKDF advisory, so a full `composer update` works again), and `symfony/serializer` and `symfony/yaml` 8.1.11. `composer audit` reports nothing. The template's redirects answer GET and HEAD only: `Route::redirect()` registers every verb, `QUERY` included since Laravel 13.40, which Wayfinder's generated types reject.
- **Dependabot** watches Composer and npm as well as GitHub Actions, against `staging`, with minor and patch updates grouped weekly.
- **Save buttons wait for changes:** the profile, password, role, permission, token, role-permission, and user-role forms keep their save button disabled until something changes, and while saving. Sign-in, confirmation, delete, and two-factor buttons are actions and stay as they were.
- **Settings icons:** every Settings menu item has a lucide icon, as the main sidebar's do.
- **List pages:** Settings → Users searches by name or email and filters by role; Roles and Permissions search by name. All three are built from new shared pieces: `ListToolbar`, `ListFilter`, `ListPagination` (on shadcn's `Pagination`, added to `components/ui` and wired to Inertia's `Link`), and the `useListFilters` hook, which keeps the filters in the URL. Each page gets a validated `filters` prop, and its Query a `SearchesText` search that matches case-insensitively and takes `%` and `_` literally on every database. A search that hides every row says so instead of "No roles have been created."
- **Trimmed:** the optional Jev (TypeSafe) MCP server, its README section, and `TYPESAFE_API_KEY` are gone; `laravel/chisel`, an installer leftover that sat in production `require`, and `laravel/sail`, which had no Docker setup to run, are removed. `docs/how-shipkit-was-built.md` stays in ShipKit's repository instead of shipping to every new project. The stale `browser-tests.yml` entry is dropped from `.gitattributes`.
- **shadcn/ui everywhere:** the template adds the `Table` primitive and builds the roles, permissions, users, and role-permission tables from it, and replaces the remaining hand-built buttons, inputs, and labels (password visibility, two-factor setup key and recovery toggle, appearance tabs, account deletion, role assignment) with `Button`, `Input`, and `Label`.
- **Access control in Settings:** Users, Roles, and Permissions move from the main sidebar into Settings, at `/settings/users`, `/settings/roles`, and `/settings/permissions`, so the main sidebar is free for the app's own work. Each link still shows only to who may open the page, and each page is still guarded by its policy. The old addresses redirect permanently, and the route names (`roles.index` and the rest) are unchanged. Settings widens for these tables and keeps the account pages narrow.
- **Two branches by default:** a new project's integration branch is `staging` (`SHIPKIT_INTEGRATION_BRANCH`), so merging a pull request no longer deploys: `main` holds what is released, and one pull request from `staging` into `main` is a release. The README's new "Branches and deploys" section has copy-paste commands for setup, daily work, a release, and a hotfix. An existing project is unaffected until it sets the branch.
- **Workflows:** the test and fresh-project workflows run on pushes to `main` and `staging`. `pull request base` expects `staging` unless the `SHIPKIT_INTEGRATION_BRANCH` repository variable says otherwise, and fails a pull request into `main` that is neither the release nor a `hotfix/*` branch. Until the integration branch exists, pull requests into `main` pass with a notice.
- **Template version:** `shipkit.json` records the release a project was created from, stamped by each release, so `shipkit:upgrade` knows where to start. It may also name another template `source` and paths to `exclude`.
- **Notes:** the 5.2.0 entry below is dated; the 5.2.0 release shipped it under "Unreleased".

## 5.2.0 (2026-11-17)

Requires `shipwithian/shipkit-core` 5.2. [UPGRADE.md](packages/shipkit-core/UPGRADE.md#upgrading-to-52) says what to copy into a project created from 5.1.

- **Workflow:** `config/shipkit.php` names the integration branch (`workflow.integration_branch`, from `SHIPKIT_INTEGRATION_BRANCH`) and per-agent model overrides (`agents`). `composer update`, `setup`, and project creation run `shipkit:agents` after `boost:update`.
- **Settings → AI assistants:** a new settings page shows the app's `/mcp` address with a copy button, short steps for Claude (claude.ai and Desktop, Claude Code) and ChatGPT, and the connected apps, which move here from Security. It asks for no password; personal access tokens stay on Security.
- **Public MCP server:** `/mcp/public` (`App\Mcp\Servers\PublicServer`, marked `#[ForGuests]`) answers visitors who have not signed in, with read-only tools rate-limited to 30 calls a minute per address. Its first tool, `show_app_info`, returns the app's name, `MCP_PUBLIC_DESCRIPTION`, and the signed-in server's address. `/mcp` is unchanged.
- **Pull request guard:** `.github/workflows/pr-base.yml` fails a pull request whose base branch was already merged, so a stacked pull request is retargeted before it merges into a leftover branch. It is not a required check.

## 5.1.1 (2026-11-12)

Requires `shipwithian/shipkit-core` 5.1. No application code changes.

- **Toolchain:** `vite-plus` moves from 0.3.0 to 1.6.0, which clears eight Dependabot alerts in dev tooling (the Vite dev server, `launch-editor`, and Vitest; one high). `vite-plus` 1.x needs the project's `vite` to be Vite+'s own build, so `package.json` aliases `vite` to `@voidzero-dev/vite-plus-core` and pins `vite` and `vitest` in `overrides`, as the package describes for npm. `vp migrate` is not used; it would convert the project to pnpm. [UPGRADE.md](packages/shipkit-core/UPGRADE.md#upgrading-to-51) says what to copy.
- **Notes:** the 5.0.0 and 5.1.0 changelogs are dated, and `shipkit-core` ships its "Upgrading to 5.1" section, which the 5.1.0 package lacked because it was built before the notes reached `main`.

## 5.1.0 (2026-11-11)

Requires `shipwithian/shipkit-core` 5.1. [UPGRADE.md](packages/shipkit-core/UPGRADE.md#upgrading-to-51) says what to copy into a project created from 5.0.0.

- **MCP hardening:** a self-registering AI client may redirect only to claude.ai, chatgpt.com, or localhost (`MCP_REDIRECT_DOMAINS` adds more; a `*` is ignored), and the consent screen shows where it will return the user. Before, 5.0.0 accepted any redirect, so any site could register as a trusted client and collect consent.
- **Registration fails closed:** registering an AI client and limiting it to `mcp:use` is one transaction, rolled back on an error response, a missing client id, or a failure to limit it, so a client can never exist with unrestricted scopes.
- **Confirmation:** a repeated confirmation that arrives while the first is running answers "still being processed", and the lock lasts at most two minutes instead of ten seconds. A call that carries a confirmation token always goes through the confirmation, so a replay returns the first result.
- **`update_my_profile`:** it is marked destructive and confirms an email change, naming every change, before applying it. Its tool names, titles, and annotations are explicit.
- **Channel in logs:** `UpdateProfileAction` takes the `Channel` and logs it, so a profile change records whether it came from the web, the API, or an AI client (with its name). `ShareChannel` shares only the trustworthy client id; `OAuthClientNameQuery` looks the self-declared name up for logs. The confirmation class moved to `App\Mcp\Support\ConsequentialActionConfirmation`.

## 5.0.0 (2026-11-11)

Requires `shipwithian/shipkit-core` 5.0. A major release because the API moves from Sanctum to Passport and existing tokens stop working. [UPGRADE.md](packages/shipkit-core/UPGRADE.md#upgrading-to-50) has the steps for a project created before 5.0.

- **Passport replaces Sanctum:** the `/api/v1` endpoints keep their requests and responses, but issue Passport personal access tokens (longer, signed tokens), require the `api` scope on every authenticated route, and identify tokens by a string id. `PERSONAL_ACCESS_TOKEN_LIFETIME_DAYS` (90 by default) replaces `SANCTUM_TOKEN_EXPIRATION`.
- **An OAuth 2.1 server:** other apps can ask a user for access through `/oauth/authorize`, with sign-in (and two-factor authentication) first and a consent screen in the app's own layout. Only the authorization-code (PKCE for public clients), refresh-token, and personal-access grants are enabled. Operators create clients with `php artisan passport:client`.
- **Settings → Security:** new "Personal access tokens" (create, shown once, list, revoke) and "Connected apps" (approved apps, last used, disconnect) sections.
- **Revocation:** a password reset, on the web or the API, revokes every personal access token and every connected app's tokens; deleting an account deletes them.
- **Setup:** `composer setup` and project creation generate Passport's keys, and a migration creates the personal access client.
- **MCP server:** AI clients such as Claude Code, claude.ai, and ChatGPT connect at `/mcp`, discovering the app's sign-in, registering themselves (rate-limited and limited to the `mcp:use` scope), and approving on the consent screen. The first tools are `show_my_profile`, `update_my_profile`, and `list_roles`. Personal access tokens work on `/mcp` too. `laravel/mcp` ^1.2 is a direct dependency.
- **Consequential tools:** a tool marked `#[IsDestructive]` returns a summary and a confirmation token first and acts only on the confirmed call, once per token (`App\Mcp\Concerns\ConsequentialActionConfirmation`). A broken business rule reaches the AI client as `field: message`.
- **Channel:** `ShareChannel` records whether a request came from the web, the API, or an AI client (with its name) in Laravel's `Context`.

## 4.0.0 (2026-11-07)

Requires `shipwithian/shipkit-core` 4.0.

- **Laravel's standard folders:** `app/Domain` is gone. Actions are in `app/Actions/{Feature}`, Query objects in `app/Queries/{Feature}`, every model (with `User`) in `app/Models`, policies in `app/Policies`, and named exceptions in `app/Exceptions`, next to `app/Actions/Fortify` and `app/Concerns` as the starter kit ships them. The features are `AccessControl`, `Auth`, and `Settings`, and ShipKit's API authentication tests joined the starter kit's in `tests/Feature/Auth`. Factories use Laravel's default naming, so the custom factory-name resolver is gone.

## 3.1.0 (2026-11-06)

Requires `shipwithian/shipkit-core` 3.1.

- **`laravel new` installs a release:** `laravel new my-app --using=shipwithian/shipkit` installed the `main` branch, which requires `shipkit-core` as `@dev` from `packages/` and cannot update it, because the installer allows development versions. `main` is now aliased as `0.x-dev`, below every release, and release commits drop the alias.
- **Local mail in Mailpit:** `.env.example` sends mail to Mailpit on `127.0.0.1:1025`, and `shipkit-core` runs Mailpit with `composer dev` when it is installed. Existing projects get the process with `composer update shipwithian/shipkit-core` and set `MAIL_MAILER=smtp` and `MAIL_PORT=1025` in their `.env` files.
- **`composer ci:check` without git:** the check that the generated TypeScript types are up to date no longer uses `git diff`, so it works in a project created with `laravel new` without `--git`. Before, it failed with git's usage text and exit code 129.

## 3.0.0 (2026-10-27)

Requires `shipwithian/shipkit-core` 3.0.

- **Short frontend files:** pages stay at or under 200 lines and other frontend files at or under 400, checked by `shipkit-core`'s `FrontendFileLengthTest`, so a page composes partials instead of growing into one large file.

## 2.0.0 (2026-10-27)

Requires `shipwithian/shipkit-core` 2.0.

- **Assign roles to users:** a paginated Users page, gated by the new `assign roles` system permission, sets the roles each user holds. `SyncUserRolesAction` refuses to add or remove a role holding a permission the actor lacks, so nobody can grant themselves `super-admin` or strip it from someone with more access, and the last super admin still cannot lose the role.

## 1.0.0 (2026-10-27)

The first release that lets agents implement features unattended: the rules that protect the application's invariants are enforced by code, tests, and CI instead of by review, and they ship in a versioned package that updates with `composer update`.

There is no upgrade path from 0.x. ShipKit had no users before 1.0.0, so nothing in this release carries compatibility code. Create new projects from 1.0.0.

### Enforcement moves into `shipwithian/shipkit-core`

- The guard traits, domain exception base class, architecture checks, guarded-table and cascade checks, `make:context`, and the system roles and permissions live in the package, not in your project. `composer update` brings improved checks to a project that already exists.
- `config/shipkit.php` maps the project's `Role`, `Permission`, and `User` models. The application refuses to boot when a mapped model does not use `GuardsInvariants`.
- `php artisan shipkit:verify` runs in `composer ci:check` and fails when core's testsuite is not registered in `phpunit.xml`, so deleting one line cannot silently turn the checks off.
- The shared `.ai` rules, skills, and guidelines come from the package through Boost (`php artisan boost:update`) instead of being copied into each project.

### Guarded writes fail closed

- Every query-builder write on a guarded model throws, even for one row, and so do the inherited ones (`increment`, `decrement`, `touch`, `forceDelete`, `updateOrInsert`, and the rest). Every Eloquent builder method is classified as guarded, rejected, or safe, and a test fails when a Laravel release adds one that is unclassified.
- `is_protected` cannot change after a record is created, in either direction. One Access Control bootstrap Action, called by the seeder, is the only code that creates protected records, and a source check fails on any other file that writes the flag.
- The last-super-admin guard is proven under real contention on MySQL and Postgres, in addition to the SQLite suite.

### The frontend contract is generated from PHP

- Every Inertia page and the shared props are typed PHP classes. `composer types:generate` writes the TypeScript types to `resources/js/types/generated.ts`, and `composer ci:check` fails when the committed file differs. This adds the `spatie/laravel-typescript-transformer` dependency.
- Pages receive abilities computed with the Gate from the policy abilities their controllers authorize (`can.create`, a `can` on each row, `auth.can` for navigation). The UI no longer reads permission names, `auth.permissions` is no longer shared, and a core check fails on `permissions.includes(...)` in `resources/js`.

### Agent workflow

- `.github/CODEOWNERS` assigns the maintainer to the checks and to the places their exceptions are recorded. The `implement` and `review-diff` skills state the evidence an agent needs to merge project-owned code: a regression test shown failing without the change, a green `composer ci:check`, and an independent review. [`docs/branch-protection.md`](docs/branch-protection.md) records the repository rules that enforce the split.
- A CI job creates a project from the installer archive with the package from the same commit and runs `composer ci:check` in it, including the two cases that must fail.

### Also since 0.1.0

- Code is organized into DDD-lite bounded contexts (`AccessControl`, `Settings`, `Authentication`) with `make:context` to add more, enforced by architecture tests.
- API token management endpoints for Sanctum.
- Agent skills are generated when a project is created, and the `verify-app` skill drives an isolated copy of the app.
- `league/commonmark` is updated for two security advisories.
