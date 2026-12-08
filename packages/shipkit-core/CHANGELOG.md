# Changelog

`shipkit-core` follows [semantic versioning](https://semver.org). A release that tightens a guard is a major version, and its entry in [UPGRADE.md](UPGRADE.md) names the failing check and the fix.

## Unreleased: 8.0

A major release, because it tightens guards: each new check keeps one example of a pattern canonical, so an agent copying the codebase copies a correct one. A project that breaks one goes red; [UPGRADE.md](UPGRADE.md#upgrading-to-80) names each failure and its fix.

- **Side effects go through Actions:** `ArchitectureTest` fails on a controller or MCP tool that saves, updates, deletes, syncs, or notifies, sends mail or a password reset link, or dispatches an event or a job itself. A deliberate exception goes in `shipkit.architecture.delivery_side_effects` with its reason. The `controllers` rule says a small model method is called from an Action too.
- **One public method, and `$actor`:** `ArchitectureTest` fails on an Action or Query with a public method besides `handle()` and the constructor, and on a `handle()` whose first user parameter isn't named `$actor`.
- **No ambient state anywhere in the domain:** the `auth()`, `request()`, and `session()` ban, and the Pennant default-scope ban, now also cover `app/Services`, `app/Jobs`, `app/Listeners`, `app/Notifications`, `app/Console`, and `app/Mcp/Support`.
- **Index pages paginate:** `ArchitectureTest` fails on a controller `index()` that renders a page from Queries none of which returns a paginator. A deliberate exception goes in `shipkit.architecture.unpaginated_index_pages`.
- **Every model has a factory:** `ArchitectureTest` fails on a model in `app/Models`, other than a pivot, without `HasFactory` and `database/factories/{Model}Factory.php`. A model a package creates goes in `shipkit.architecture.models_without_factories`.
- **One exception class per broken rule:** `ArchitectureTest` fails on a `public static function` in `app/Exceptions`, so a test, a log, or an AI client can tell which rule failed from the class alone.
- **Dates leave as ISO strings:** `ArchitectureTest` fails on `diffForHumans()`, `isoFormat()`, `toFormattedDateString()`, or `toDayDateTimeString()` in `app/Http/Props`. The `responses` rule says pages format dates themselves.
- **The review reads the ticket:** `shipkit:review` takes its spec from "Refs", "Implements", or "Closes #N" first, and from "Fixes" or "Resolves #N" only when there is nothing else, so a commit that fixes a review issue and refers to its ticket is reviewed against the ticket.
- **A backwards range is refused:** `shipkit:review <from>..<to>` fails when `<from>` is not an ancestor of `<to>`, whose diff would show `<to>`'s own work as removed, and names the merge base to review from instead.
- **`shipkit:ship` checks as a terminal would:** it runs `composer ci:check` without the variables the application loaded from `.env`. Before, the tests inherited `APP_ENV=local`, which `phpunit.xml` does not override, and failed with 419s where the same command passed in a terminal.
- **Stale review issues:** `shipkit:doctor` warns, without failing, about an open `review` issue older than `shipkit.ship.review_issue_days` (default 2; 0 turns it off).
- **Queries only read:** `ArchitectureTest` fails on a Query that writes a model, dispatches a job or event, notifies, or writes the cache.

## Unreleased: 7.0

A major release: ShipKit moves from pull requests to trunk-based development. Every change is pushed to `main` in small increments, each checked before the push and reviewed after it, and CI decides the deploy. The commands, skills, rules, and config that served pull requests change with it. [UPGRADE.md](UPGRADE.md#upgrading-to-70) has the steps.

- **`shipkit:ship` (new):** the one way a change reaches the trunk. It rebases onto `origin/<trunk>`, runs `composer ci:check`, and pushes only when every check is green, retrying once when someone pushed first. It warns when a batch grows past `shipkit.ship.batch_lines` (400 changed lines, lock files and generated code aside). After the push it reviews what it pushed. `--review=later` leaves the review to `shipkit:review`. It ships from the trunk or from a short-lived local branch or worktree, pushing to the trunk and never the branch, and warns when the oldest commit is older than `shipkit.ship.max_age_hours` (24).
- **`shipkit:checks` (new):** refuses a range of commits that deletes, removes tests from, or skips (`->skip()`, `->todo()`, `->only()`, `markTestSkipped`, `markTestIncomplete`) a test `.ai/rules/enforcement.md` pairs with a rule, unless a commit carries a `Weakens-check: <TestName> <reason>` trailer naming it. A commented-out test counts as removed. `shipkit:ship` runs it as part of its gate, and the template's CI runs it on every push. It is the hard gate that code-owner review used to be.
- **Flags (new), on Laravel Pennant, which core now requires:**
    - A flag is a class in `app/Flags` extending `ShipKit\Core\Flags\Flag`. It starts off, and switching it for everyone also covers users checked later.
    - `shipkit:flag {flag} on|off [--user=]` switches one.
    - `ArchitectureTest` fails on a flag that doesn't extend `Flag` or that no test names.
    - `shipkit:doctor` warns about a flag older than `shipkit.flags.stale_days` (30).
    - The new `flags` rule says how to check, test and remove one.
- **`shipkit:review`:** reviews a range of commits (`origin/<trunk>..HEAD` by default) instead of a pull request, and returns findings with a severity: `fix-first`, `fix-next`, or `note`. `--publish` sets the `shipkit/review` status on the last commit, failing when a `fix-first` finding exists, and files the findings as one issue labelled `review`. The review is feedback, not a gate. The verdicts, the pull request comment, `--pr`, `--dry-run`, and the CODEOWNERS cap are gone.
- **`shipkit:doctor`:** checks that the trunk is GitHub's default branch, that the `review` label exists, and reports a `staging` branch left from the pull request workflow. `--fix` sets the default branch and creates the label. It no longer creates `staging` or changes merged-branch deletion.
- **Config:** `workflow.integration_branch` becomes `workflow.trunk` (`main`). A new `ship` block holds `batch_lines`, `max_age_hours`, and `review`, and a `flags` block holds `stale_days`.
- **Guidance:**
    - The `branches` rule is now the trunk rule: small increments, unfinished work switched off, revert first and then fix forward, and review findings before new work.
    - The architecture guideline has "The trunk", "What agents may push", and "What the review is for".
    - `review-diff` reviews a range and lists findings by severity, and states what the review is for.
    - `implement` works in increments, builds unfinished work behind a flag, and ends with `shipkit:ship`.
    - `to-tickets`, `diagnosing-bugs`, and `upgrade` follow.
    - The `general` rule settles when an agent commits: running `implement` on a ticket is the request to ship, so each increment is committed and shipped; outside it, changes stay uncommitted unless the user asks. It no longer mentions release branches.
    - The template overrides Boost's Pest and Pint guidelines: agents run `composer ci:check` themselves instead of asking the user to run the suite, and format with `composer fix` instead of Pint alone. `implement` uses `composer fix` too.
    - The template's issue tracker lists the `review` label and lets agents close the `review` issues they fix.
    - The architecture guideline's "When a decision needs a person" lists the folders and primitives that need no approval, and gives an unattended run a default for every other question: comment it on the ticket, label it `ready-for-human`, move on. `to-tickets` and `review-diff` follow it.
    - The template's `AgentToolingTest` fails on guidance that still describes pull requests, merge requests, or CODEOWNERS.
    - The `migrations` rule adds "expand, then contract": a migration works with the code still running, and a column is dropped or renamed only after the code stopped using it. `shipkit:ship` warns when it ships a migration whose `up()` drops, renames, or changes a column or table.

## 6.0.1 (2026-11-24)

- **Guidance:** the `subagents` guideline also covers the session's own model. An agent can't switch it, so it names which model suits each workflow skill (opus to plan, sonnet to build), and the agent suggests a switch once when a skill starts on the wrong one.

## 6.0.0 (2026-11-24)

A major release, because two checks fail code that passed 5.2: `FrontendPrimitivesTest` (a hand-built control instead of its shadcn/ui primitive) and `AudienceNamingTest` (a route or page folder named after a role). [UPGRADE.md](UPGRADE.md#upgrading-to-60) names each failure and its fix. Everything else is new: `shipkit:upgrade`, `shipkit:review`, `shipkit:doctor --fix`, and guidance.

- **Commands:** `shipkit:review` runs `review-diff` on the current branch's pull request in a fresh, read-only Claude Code session on the developer's machine (`claude -p` with `--permission-mode dontAsk`, read-only tools, and a JSON schema for the verdict), posts the report as a pull request comment that later runs update, and sets a `shipkit/review` commit status: success for "Agent may merge" and "Needs the maintainer", failure for "Not ready". It refuses uncommitted changes and unpushed commits, so the review covers what would merge, and reads the spec issue from the pull request's "Implements #" or "Closes #". `--dry-run` publishes nothing. The command gathers the diff, commit list, spec issue, and CI state itself and hands them to the reviewers as files in the gitignored `storage/framework/cache/shipkit-review`, cleared afterwards, so the session needs no shell: its tools are Read, Glob, Grep, Agent, and Skill. It spawns the two pinned reviewer agents, and reports CI without gating on it, since branch protection requires CI on its own. The coordinating session's model, effort, and timeout are in `shipkit.review`. The `implement` skill's handoff runs it; make `shipkit/review` a required status and an unreviewed commit cannot merge.
- **Checks:** `FrontendPrimitivesTest` also fails on an `edit-*` or `create-*` dialog whose form never reads `isDirty`, so a save button cannot submit an unchanged form. The `js` rule and the architecture guideline cover change-aware save buttons and icons on every navigation item.
- **Guidance:** the `js` rule describes list pages (toolbar, filter, URL-kept filters, empty message, pagination), the `responses` rule the `filters` prop, and the `queries` rule searching with `SearchesText`.
- **Skills:** `grill-with-docs`, which only called `grilling` and `domain-modeling`, is folded into `grilling`: it records a term or invariant through `domain-modeling` as soon as it settles. Remove `grill-with-docs` from `boost.json`.
- **Checks:** `FrontendPrimitivesTest` fails on a hand-built `<button>`, `<input>` (other than a hidden field), `<label>`, `<select>`, `<textarea>`, `<table>`, or `<dialog>` outside `resources/js/components/ui`, naming the shadcn/ui primitive to use and, when the project lacks it, the `npx shadcn@latest add` command. `shipkit.architecture.raw_element_exceptions` records a file that genuinely needs raw markup. The `js` rule and the architecture guideline say so, so an agent reaches for the primitives without being told.
- **Checks:** `AudienceNamingTest` fails on an application route whose path or name names an audience (`/staff/orders`, `admin.users.index`) and on a page folder such as `pages/admin`. Routes and pages are named after the feature and resource; the policy decides who may open them, and the abilities decide whether the UI shows the link. A project adds its own role names in `shipkit.architecture.audience_words`, and records a path that really is a resource in `shipkit.architecture.audience_exceptions`.
- **Guidance:** the `routes` rule, the `js` rule, and the architecture guideline say so.
- **Commands:** `shipkit:upgrade` brings a newer ShipKit release's changes into the project's own template files as a three-way merge. It reports first: every shipped template file that changed between the version in `shipkit.json` (or `--from`) and the target (the installed core version, or `--to`), as updates, merges cleanly, conflicts, new, removed, deleted in your project, or already applied, followed by the upgrade notes for the range. `--apply` writes the result with Git's conflict markers, keeps the project's version of a binary file or of a file the template removed, stamps the new version, and never stages or commits. Lock files and the project's `exclude` paths are skipped, and the temporary refs it fetches are always removed. A new `upgrade` skill walks an agent through it.
- **Commands:** `shipkit:doctor` also fails when the integration branch is not GitHub's default branch (checked only when it is not `main`). `shipkit:doctor --fix` sets a project up: it installs the agent definitions, and, after listing the changes and asking (`--force` without a prompt), creates the integration branch from `main`, makes it the default branch, and turns on the deletion of merged branches.
- **Guidance:** the `branches` rule covers the release (one pull request from the integration branch into `main`, merged with a merge commit, by the maintainer) and the hotfix path. The architecture guideline, which every session loads, gains a "Branches" paragraph, and a pull request into `main` is maintainer-owned when the integration branch is another branch. `implement`, `review-diff`, `to-tickets`, and `diagnosing-bugs` name the integration branch. `shipkit-core`'s own default stays `main`, so a project that never set the key is unaffected.

## 5.2.0 (2026-11-17)

A minor release: it adds commands, guidance, and one check that applies only to a server marked `#[ForGuests]`, which no project had. [UPGRADE.md](UPGRADE.md#upgrading-to-52) has the steps.

- **Workflow:** a new `branches` rule. Every pull request targets the integration branch (`shipkit.workflow.integration_branch`, `main` by default, from `SHIPKIT_INTEGRATION_BRANCH`). Stack a pull request only on a real dependency, and merge a stack bottom-up with merge commits. Retarget a pull request whose base was already merged before merging it, and delete merged branches. The `implement` skill's merge rule applies it.
- **Commands:** `shipkit:doctor` checks that GitHub deletes merged branches, that the integration branch exists, and that the agent definitions are current. It skips with a warning where `gh`, a GitHub remote, or the network is missing, so it never fails offline CI.
- **MCP:** `ShipKit\Core\Mcp\ForGuests` marks a server for signed-out visitors, and "follows the MCP tool conventions" fails on a tool registered in one without `#[IsReadOnly]`. It applies only to servers with the marker, so no existing project can fail it. The `mcp` rule covers what a guest tool may return.
- **Sub-agents:** a `subagents` guideline gives the model and effort for each kind of work, says to never pass `max`, and says a user or project instruction wins. `shipkit:agents` installs Claude Code agent definitions that pin both: `shipkit-standards-reviewer` and `shipkit-spec-reviewer` (opus, low) and `shipkit-explorer` (haiku, medium). Overrides go in `shipkit.agents`. `review-diff` spawns the reviewers by name, at medium effort for a large diff, and `diagnosing-bugs` uses the explorer for sweeps. Laravel Boost syncs skills and guidelines but not agent definitions, which is why a separate command installs them. An override must name a model alias or a full model id and an effort from low to xhigh; `max` is refused. `shipkit:verify` also fails on out-of-date definitions where `.claude/agents` exists, which CI never has.

## 5.1.1 (2026-11-12)

A patch release with no change to the checks or the code. It ships the "Upgrading to 5.1" section of [UPGRADE.md](UPGRADE.md#upgrading-to-51) and the dated 5.0.0 and 5.1.0 notes, which the 5.1.0 package lacked: it was built before they reached `main`. UPGRADE.md also lists the template's `vite-plus` 1.6.0 change.

## 5.1.0 (2026-11-11)

A minor release, although it makes the MCP tool checks stricter: they apply only to MCP tools, which no project had before 5.0.0 (released the same day), and ShipKit's own tools pass. A project that wrote tools against 5.0.0 follows [UPGRADE.md](UPGRADE.md#upgrading-to-51).

- **Checks:** "follows the MCP tool conventions" now finds a tool by what it extends, not its file name, and also requires a snake_case `#[Name]`, a `#[Title]`, an explicit `#[IsReadOnly]` or `#[IsDestructive]` (MCP clients treat a tool with neither as destructive), and registration in a server under `app/Mcp/Servers`. A tool must authorize with `Gate::forUser($user)->authorize()` before anything but `$user = $request->user();`; `Gate::inspect()` and a plain `Gate::authorize()` no longer count. Comments are ignored, and a model query by full name is caught. The check still passes on a project without tools.
- **Channel:** `ChannelKind` replaces the `Channel::WEB`, `API`, and `MCP` constants, `Channel::mcp()` takes the client name as optional, and `Channel` gains `fromContext()` and `withClientName()`. The name is self-declared; trust the client id.
- **Commands:** `make:feature {Name} --mcp` works on a feature that already exists, and adds the tool path to the rule file and the tool glob to the index row.
- **Guidance:** the `mcp` rule says exactly what the check covers and what is review-only, and covers confirming one risky argument, the redirect allowlist, self-declared client names, and the shared-cache requirement of the confirmation.

## 5.0.0 (2026-11-11)

Released as 5.0.0 because `shipkit-core` shares the template's version, which moves to a new major with the switch from Sanctum to Passport. Core's new checks only look at MCP tools, so nothing in it can fail a project that passed 4.x.

- **Guidance:** the `tests` rule's note about calling `Auth::forgetGuards()` before reusing a revoked bearer token no longer names Sanctum.
- **Upgrade notes:** [UPGRADE.md](UPGRADE.md#upgrading-to-50) carries the template's Sanctum → Passport steps.
- **Checks:** `ArchitectureTest` gains "follows the MCP tool conventions": a tool in `app/Mcp/Tools` authorizes first, uses no `DB` or model queries, declares an output schema, and confirms before acting when destructive. The standard-folders check keeps tools in `app/Mcp/Tools/{Feature}`. Both pass on a project without tools.
- **Channel:** `ShipKit\Core\Channel` names where a change came from (web, API, or MCP with its client), for Actions that record it.
- **Commands:** `make:feature {Name} --mcp` also creates `app/Mcp/Tools/{Name}`.
- **Guidance:** a new `mcp` rule; `new-feature` decides whether a feature gets tools, `to-spec` gains an "AI Client Access" section, and `grilling` raises AI-client access for new features.

## 4.0.0 (2026-11-07)

A major release because the architecture checks now expect Laravel's standard folders instead of `app/Domain/{Context}`. [UPGRADE.md](UPGRADE.md#upgrading-to-40) has the map.

- **Checks:** `ArchitectureTest` discovers features from the folders of `app/Actions` and `app/Queries` (except `app/Actions/Fortify`) instead of bounded contexts in `app/Domain`. A new check, "keeps each kind of class in its standard folder", fails on an `app/Domain` folder, an Action outside `app/Actions/{Feature}`, a Query outside `app/Queries/{Feature}`, or an Eloquent model outside `app/Models`. The context-boundary checks are gone; the shape, controller, request, response, policy, actor, and guard checks are unchanged apart from where they look.
- **Configuration:** `architecture.contexts_using_framework_exceptions` is now `architecture.features_using_framework_exceptions`, and `architecture.non_context_folders` is now `architecture.non_feature_folders`.
- **Commands:** `php artisan make:feature {Name}` replaces `make:context`. It creates `app/Actions/{Name}`, `app/Queries/{Name}`, `tests/Feature/{Name}`, the rule file `.ai/rules/features/{name}.md`, and its index row.
- **Guidance:** the architecture guideline, rules, and skills describe the standard layout in plain Laravel terms. Feature rule files live in `.ai/rules/features/`, the `new-context` skill is now `new-feature`, and the factories rule follows Laravel's default factory naming.

## 3.1.0 (2026-11-06)

- **Development:** `composer dev` runs [Mailpit](https://mailpit.axllent.org) as its `mail` process in a local environment where the `mailpit` binary is installed. To send local mail to it, set `MAIL_MAILER=smtp` and `MAIL_PORT=1025` in `.env`; read it at http://localhost:8025. Set `dev.mailpit` to `false` in a published `config/shipkit.php`, or call `DevCommands::except('mail')`, to turn it off.
- **Guidance:** the `responses` rule describes the generated-types check as a comparison with the project's own copy of the file, since `composer ci:check` no longer needs git.

## 3.0.0 (2026-10-27)

A major release because a new check can fail a project that passed 2.x. [UPGRADE.md](UPGRADE.md#upgrading-to-30) has the fix.

- **Checks:** `FrontendFileLengthTest` fails when a page in `resources/js/pages` is over 200 lines or any other frontend file is over 400, so pages stay a list of partials instead of growing into thousand-line files. The vendored `components/ui` primitives are exempt, and `shipkit.architecture.long_frontend_files` records deliberate exceptions with their reasons.
- **Guidance:** the `js` rule says how to split a file before it reaches the limit.
- **Internals:** `ProjectLayout::frontendFiles()` lists the project's own TypeScript sources, shared by both frontend checks.

## 2.0.0 (2026-10-27)

A major release because a new system permission makes a 1.0 project's seeder test fail. [UPGRADE.md](UPGRADE.md#upgrading-to-20) has the fix.

- **Access Control records:** `SystemPermission::AssignRoles` (`assign roles`), the permission to put roles on users, reserved because nobody could otherwise change who holds which role. The bootstrap creates it protected and gives it to `super-admin`; existing projects run `php artisan db:seed --class=AccessControlSeeder` again.

## 1.0.0 (2026-10-27)

The first release.

- **Shared kernel:** `DomainException`, `BulkWriteBypassesInvariants`, `GuardedBuilder`, `GuardsInvariants`, and `GuardsPivotInvariants`. Every write to a guarded model runs its guards or throws, with or without model events and for query-builder writes too.
- **Builder classification:** every public method of Laravel's Eloquent and query builders is classified as guarded, rejected, or safe, and `BuilderClassificationTest` fails on any that is not. `composer.json` allows only the Laravel major that is classified.
- **Checks:** `ArchitectureTest`, `CoreBoundaryTest`, `GuardedTablesTest`, `GuardedWritesTest`, `ProtectedMarkerTest`, `InertiaPayloadTest`, and `FrontendAbilitiesTest`, run from `vendor/` through the `ShipKit` testsuite.
- **Access Control records:** `SystemRole`, `SystemPermission`, and the bootstrap Action that is the only code allowed to create protected records.
- **Commands:** `shipkit:verify` fails when the checks are not registered or a mapped model is missing or unguarded, and `make:context` scaffolds a bounded context with its rule file.
- **Guidance:** the shared `.ai` rules, skills, and guidelines, discovered by Boost from the package.
- **Configuration:** `config/shipkit.php`, published with `php artisan vendor:publish --tag=shipkit-config`, maps the application's `Role`, `Permission`, and `User` models and records deliberate check exceptions with their reasons.
