# Models and effort

Pick the cheapest tier and lowest effort that finishes the task reliably, retries included. A user or project instruction about models always wins.

| Work                                                     | Tier           | Claude Code | Effort          |
| -------------------------------------------------------- | -------------- | ----------- | --------------- |
| Searches, lookups, summaries, logs, mechanical edits     | Lightweight    | `haiku`     | medium to xhigh |
| Routine implementation, refactors, tests                 | Balanced       | `sonnet`    | low to high     |
| Code review, tricky debugging, planning                  | Deep reasoning | `opus`      | low to medium   |
| The most ambitious technical or research work, sparingly | Frontier       | `fable`     | low to xhigh    |

- Name the model and effort on every sub-agent you spawn, and say why in one line. Never pass `max`.
- Prefer ShipKit's agent definitions, which pin both (installed by `php artisan shipkit:agents`, overridden in `config/shipkit.php` under `agents`): `shipkit-explorer` for searches, `shipkit-standards-reviewer` and `shipkit-spec-reviewer` for `review-diff`. A client without agent definitions takes the matching tier from the table.
- When a sub-agent fails, check first whether it lacked context or a way to verify its work. Then raise effort one step, and at the top of the range move up a tier.
- Only the user can change the session's own model. When a workflow skill starts on a tier that does not suit it, say so once per skill, in one line, and carry on, but never when the user chose the model for this work: `to-spec`, `to-tickets`, `grilling`, `domain-modeling`, and `diagnosing-bugs` suit deep reasoning; `implement`, `new-feature`, `verify-app`, `retro`, and `correct` suit balanced. When `implement` keeps failing the same way, suggest `diagnosing-bugs` on a deep-reasoning model instead of retrying. Plan on a deep-reasoning model, then build on a balanced one; `review-diff` sets its reviewers' models itself.
