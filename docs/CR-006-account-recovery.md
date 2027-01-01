# CR-006: User names, confirmed email and password reset

Status: built, 23 December 2026.

## Why

Nobody could get back in after forgetting a password: the only way was a script on the server. Any role needs a way
to recover the account, and people asked to sign in with a user name as well as an email.

## What was built

- **Sign in with the email or the user name.** New accounts get a user name from their email; existing ones got one
  in migration 026 where it was free.
- **Forgot password or user name** (`recover.html`, `api/auth/recover.php`): a link by email, for 60 minutes, once.
- **Confirmed email:** a link at sign-up and from My account, for 24 hours, once. A changed email takes effect only
  when its link is opened, and the old address gets a notice.
- **My account** (`account.html`, `api/account.php`), for every role: email, user name, password.

## Security decisions

| Risk | What stops it |
|---|---|
| A stolen database gives working links | Only the SHA-256 of each link is stored |
| Finding out who has an account | The recovery page gives one answer for every name |
| Links in server logs or referrers | The token sits after the # and is removed from the address bar at once |
| A forged Host header that points links elsewhere | Links use `APP_URL` from configuration, never the request |
| Flooding a mailbox | 3 links an hour for an account, 20 requests in 15 minutes for a network address |
| An unlocked computer | Changing email or password needs the current password, with the sign-in attempt limit |
| Old sessions after a reset | The session holds a stamp of the password hash, so they all end |
| Two names for one account doubling the guesses | The sign-in limit counts per account, whichever name is typed |

## Limits

- Since January 2027 the link in the sign-up email opens a new account, together with its password. A manager can still
  approve one by hand before its email is confirmed; the Users page shows which are confirmed.
- Delivery depends on the domain's SPF and DKIM records.
- Accounts with an `@ecosync.local` address must add a real one first.

## Tests

`tests/Integration/AccountServiceTest.php`, `AccountRecoveryApiTest.php` and `Migration026Test.php`.
