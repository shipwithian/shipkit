# Formatting

- Format with `composer fix` after changing code. It runs Rector, Pint, and the frontend formatter and linter, the same tools `composer ci:check` checks, so a green `composer fix` leaves nothing for `ci:check` to reject on style.
- Run it on the whole project rather than Pint alone: `ci:check` fails on Rector and frontend findings that Pint does not fix.
