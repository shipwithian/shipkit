---
name: parallel-build
description: Build several slices or features at once with one agent per worktree, led by this session. Use when the user asks for parallel agents or a swarm, or a request holds three or more large, independent pieces.
---

# Parallel build

One **lead** (this session) splits the work, ships the shared base, hands out slices, and ships what comes back. Each **builder** is a sub-agent that builds one slice in its own worktree. Builders never push: one shipper keeps the trunk's order clear and its failures easy to trace.

Work in parallel only when slices are independent. Two slices that edit the same screen or the same model are one slice. Up to four builders is a good size for one machine; more wait on each other for processor time and for the lead.

## Steps

1. **Split.** List the slices, each with its outcome in one line, the files and folders it owns, and the slices it waits for. Done when no file is owned twice, apart from the tables that merge by themselves (`.ai/rules/index.md`, `.ai/rules/enforcement.md`). A feature's routes, sidebar item, permission seeder, and tools are files of its own that the app discovers.
2. **Ship the base first**, from `main`: the feature folder and rule file, the migrations, models, factories, permissions, and anything else two slices need. Builders start from a trunk that has it. Done when it is pushed.
3. **Create the worktrees**: `php artisan shipkit:worktree {slice}` for each, which may run at the same time.
4. **Brief the builders**, all in one message, each with a model and effort. A brief holds:
    - the worktree's absolute path, and that nothing outside it is edited;
    - the outcome, the files it owns, and the decisions already made;
    - "Follow `CLAUDE.md`, except that this folder is a worktree. Decide what can be undone yourself and report it; nobody will answer questions.";
    - "Commit on the branch. Leave `shipkit:ship`, `git push`, and GitHub to the lead.";
    - done: the slice's own tests and `composer fix` pass; `shipkit:ship` runs the rest;
    - the report: commits, decisions, and what was not verified, in under 300 words.
5. **Ship each slice as it comes back.** Read its diff against its outcome, then run `php artisan shipkit:ship` in its worktree. A conflict is the lead's to resolve, with both changes kept. Send a slice that is wrong back to its builder, which still has the context. Done when all are pushed.
6. **Check the whole.** With every slice on the trunk, drive the journeys that cross slices with the `verify-app` skill, then report once.

## When a builder stalls or fails

Look at its worktree first: the work is in its commits and files. Give a missing fact or a way to check its work before raising its effort or model. Take over a slice that failed twice instead of starting a third builder.

## Separate sessions

Features that have nothing to do with each other can be separate sessions, each in its own worktree and shipping for itself: `shipkit:ship` makes them take turns.
