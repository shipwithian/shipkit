---
paths:
    - 'app/Actions/Settings/**'
    - 'app/Queries/Settings/**'
    - 'app/Models/User.php'
    - 'app/Models/Passkey.php'
    - 'app/Policies/UserPolicy.php'
    - 'app/Mcp/Tools/Settings/**'
---

# Settings

## Vocabulary

- **Account**: the authenticated user's own `App\Models\User` record, managed through the settings pages.
- **Protected account**: a user with `is_protected = true`, such as the seeded super admin.
- **Passkey**: a WebAuthn credential registered to the account (`Models\Passkey`, extends Laravel's).
- **API access**: the Security page lists the account's personal access tokens, and the AI assistants page (`settings/ai-assistants`) shows how to connect an AI client and lists the connected apps. Both read through Auth's Query objects and change through Auth's Actions. `.ai/rules/features/auth.md` defines both.

## Invariants

| Rule                                       | Enforced by                                                | Exception                         |
| ------------------------------------------ | ---------------------------------------------------------- | --------------------------------- |
| A protected account cannot be deleted      | `User::ensureCanBeDeleted()`, run by `User::guardDelete()` | `ProtectedAccountCannotBeDeleted` |
| Changing the email clears its verification | `UpdateProfileAction`                                      | —                                 |

`UserPolicy` restricts every ability to the account owner; Laravel discovers it for `User` by name.

## Actions and Queries

- Actions: `UpdateProfileAction`, `UpdatePasswordAction`, `DeleteAccountAction`.
- Queries: `PasskeyListQuery`.
- MCP tools: `ShowMyProfileTool` (`show_my_profile`, read-only; the profile, the role names, and the permission names as `/api/v1/user` returns them, so a client knows what it may do) and `UpdateMyProfileTool` (`update_my_profile`, destructive and idempotent; a name change applies at once, an email change confirms first, naming every change in the summary, and then marks the email unverified, as the web form does). `UpdateProfileAction` logs the `Channel` the change came from.
- No tool, each with its reason in `shipkit.architecture.without_mcp_tool`: changing the password, deleting the account, and listing passkeys. Two-factor authentication and passkeys are handled by their packages and have no tool either.
