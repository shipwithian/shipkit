---
name: recipes
description: Builds already solved in an app made with ShipKit, with their code and traps. Use when a feature needs photo uploads, uploads too large for one request such as video, a private link that works without an account, one-click email unsubscribe, or a drag-and-drop board.
---

# Recipes

Each recipe comes from an app made with ShipKit, with the names made neutral and its known mistakes corrected. The snippets show the shape; they are not run by this project's tests. Read the one that fits before planning the feature:

| The feature needs                                                      | Recipe                                        | Packages to ask the user about                                 |
| ---------------------------------------------------------------------- | --------------------------------------------- | -------------------------------------------------------------- |
| People to upload a photo, from a page or through an AI client          | [Photo uploads](photo-uploads.md)             | `intervention/image`                                           |
| People to upload a video or another file too large for one request     | [Large uploads](large-uploads.md)             | `league/flysystem-aws-s3-v3`, for a bucket in production       |
| Someone without an account to open a page, such as a client's progress | [Private links](private-links.md)             | None                                                           |
| Emails people can stop getting                                         | [Email unsubscribe](email-unsubscribe.md)     | None                                                           |
| Cards moved between columns, or a list put in order by dragging        | [Drag-and-drop board](drag-and-drop-board.md) | `@dnd-kit/core`, `@dnd-kit/sortable`, and `@dnd-kit/utilities` |

1. **Ask before adding a package.** A dependency is the user's decision; the recipe says what it is for.
2. **Rename to the feature's vocabulary.** `Project`, `Client`, and `Task` stand for the project's own models. The rules in `.ai/rules/` still apply to the result, and win where a recipe differs.
3. **Cover every line under "Prove".** Each one is a mistake that was made or nearly made. The recipe is done when each has a test.
