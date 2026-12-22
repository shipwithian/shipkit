# Members and invites

## Sub-features

- Add a member with one role, who gets an email to set their own password.
- Create an invite link with a role, a lifetime, and a sign-up limit; copy it; revoke it.
- Sign up from an invite link, whether or not public registration is on.
- A role with a permission the actor lacks cannot be given, and its link's address is not shown.

## How to get to it (user POV)

Settings → Users (`/settings/users`), visible with `manage users resource` or `assign roles`; adding and inviting need the first. An invite opens at `/invites/{token}`, signed out.

## Driving it with drive.sh

```bash
D=.ai/skills/verify-app/scripts/drive.sh
DB="$VERIFY_DIR/database.sqlite"
$D login
$D send POST /settings/roles '{"name":"editor"}'
ROLE=$(sqlite3 "$DB" "select id from roles where name='editor'")
$D send POST /settings/users "{\"name\":\"Ana Cruz\",\"email\":\"ana@example.com\",\"role\":\"$ROLE\"}"   # toast "Member added."; again: props.errors.email
$D send POST /settings/invite-links "{\"role\":\"$ROLE\",\"label\":\"Kitchen\",\"max_uses\":1}"          # props.inviteLinks[0].url
$D send POST /logout
$D page /invites/TOKEN                                      # component auth/accept-invite; TOKEN from the url above
$D send POST /invites/TOKEN '{"name":"Ben Diaz","email":"ben@example.com","password":"a-long-Passw0rd!","password_confirmation":"a-long-Passw0rd!"}'   # component auth/verify-email
$D send POST /logout
$D page /invites/TOKEN                                      # used up: component auth/invite-unavailable
```

Proof: `sqlite3 "$DB" "select email from users"` lists both people, and `select uses_count from invite_links` is 1.

## Gotchas

- Everyone starts unverified. Setting the password from the email verifies a member; someone who used an invite confirms their address first.
- An invite page answers 429 after 30 views or 10 sign-ups a minute from one address.
