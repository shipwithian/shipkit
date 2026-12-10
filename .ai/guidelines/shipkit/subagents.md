# Models and effort: sub-agents and the session

Pick the cheapest model tier and the lowest effort that does the task well, judged by the cost of finishing it reliably, retries included. A user or project instruction about models or effort always wins over this guideline.

- Name the model (or tier) and effort on every sub-agent you spawn, and state the choice and the reason in one line, such as "Spawning shipkit-explorer on lightweight tier (haiku, medium effort): a file search."
- Prefer ShipKit's agent definitions where supported, which pin both model and effort in their frontmatter (Claude Code installs them into `.claude/agents` via `php artisan shipkit:agents`; a project overrides them in `config/shipkit.php` under `agents`): `shipkit-standards-reviewer` and `shipkit-spec-reviewer` (deep reasoning: `opus`, low) for `review-diff`, and `shipkit-explorer` (lightweight: `haiku`, medium) for searches.
- Where a client has no agent definitions (such as Codex or Antigravity), pick the matching capability tier on your platform and pass model and effort explicitly from the table.

| Work                                                     | Capability tier | Claude Code | Effort          |
| -------------------------------------------------------- | --------------- | ----------- | --------------- |
| Searches, lookups, summaries, logs, mechanical edits     | Lightweight     | `haiku`     | medium to xhigh |
| Routine implementation, refactors, tests                 | Balanced        | `sonnet`    | low to high     |
| Code review, tricky debugging, planning                  | Deep reasoning  | `opus`      | low to medium   |
| The most ambitious technical or research work, sparingly | Frontier        | `fable`     | low to xhigh    |

- Never pass `max`.
- Go lower in a range for lookups and mechanical changes, higher when the work needs care.
- When a sub-agent fails, first check whether it lacked context or a way to verify its work. Then raise effort one step; at the top of a tier's range, move to the next tier up.

## The session's own model

An agent cannot change the model it runs on; only the user can (for example, `/model` in Claude Code or the model picker in Codex/Antigravity). The Work table above decides which tier suits the work, and this table applies it to the workflow skills. When a workflow skill starts and the session runs on a tier that doesn't suit it, say so in one line and name the tier to switch to, then carry on unless the user switches. Suggest it once per skill, and never when the user chose the model for this work.

| Skill                                                                     | Session tier   | Claude Code |
| ------------------------------------------------------------------------- | -------------- | ----------- |
| `to-spec`, `to-tickets`, `grilling`, `domain-modeling`, `diagnosing-bugs` | Deep reasoning | `opus`      |
| `implement`, `new-feature`, `verify-app`, `retro`, `correct`              | Balanced       | `sonnet`    |

- Plan on a deep-reasoning model, then build on a balanced model: the spec and tickets carry the decisions, so implementation doesn't need the stronger tier.
- When `implement` keeps failing the same way, that is a diagnosis: suggest switching to a deep-reasoning model with `diagnosing-bugs` instead of retrying on the balanced tier.
- `review-diff` runs through `php artisan shipkit:review`, which sets its own runner and model from `shipkit.review`, so the session's model doesn't matter there.
