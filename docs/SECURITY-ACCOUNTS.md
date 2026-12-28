# Account security

Two step verification, recovery codes, password recovery and sessions: how they work and how to operate them.

## Two step verification

TOTP (RFC 6238: SHA-1, 6 digits, 30 seconds), compatible with Google Authenticator, Microsoft Authenticator and
other authenticator applications. It is configured in `/account/security`:

1. Confirm the password (and a one-time setup code printed by `scripts/create-user.php`, `scripts/reset-two-factor.php` or `scripts/upgrade.php` on initial setup for required accounts; or a current code when replacing an authenticator).
2. Read the QR code, or type the key shown below it. The QR code is drawn by the application.
3. Enter the first code. Only then is two step verification on. The key is never shown again and the setup session is bound to the browser that began it.
4. Keep the ten recovery codes shown once.

At sign in, a right password opens only a pending challenge (5 minutes, `AUTH_CHALLENGE_SECONDS`). No identity is
stored in the session until the code is right, so every private page treats the visitor as anonymous.

- A code of the previous or next 30 seconds is accepted, for clock differences. Each code works once.
- Attempts are limited per account (`AUTH_MAX_ATTEMPTS` per `AUTH_DECAY_SECONDS`), even across new sign ins.
- Turning it off, replacing it, new recovery codes and ending other sessions ask for the password and a code.

### Who must use it

`owner` (the administrator) always must. Add other roles with `AUTH_2FA_REQUIRED_ROLES=editor,viewer`; a role
that `config/authorization.php` does not declare stops the application at start. The rule is enforced on the
server: until it is configured, such an account only reaches `/account/security` and sign out. Required roles
cannot turn it off.

## Recovery codes

Ten codes of 80 random bits, `XXXX-XXXX-XXXX-XXXX`. Only their SHA-256 digests are stored, so they cannot be
shown again. Each one replaces an authenticator code once, at sign in or to confirm a change. New codes invalidate
all previous ones.

A person who lost the authenticator and every code needs the operator of the server, after confirming their
identity by another channel:

```sh
php scripts/reset-two-factor.php --email=ana@acme.example
```

It removes the second factor and the codes, ends the sessions of the account, and prints a fresh one-time setup
code required to register a new authenticator.

## Password recovery

`/password/forgot` always gives the same answer. For an existing, active account a link is queued; it is valid for
one hour (`AUTH_RECOVERY_TOKEN_SECONDS`), works once, and a new request replaces it. Only the digest of the token
is stored. A new password ends every session. **Two step verification stays on.**

### E-mail

| Variable | Meaning |
|---|---|
| `MAIL_TRANSPORT` | `none` (recovery off), `file` (`storage/mail`, only `APP_ENV=local`) or `smtp` |
| `MAIL_FROM` | Sender address |
| `APP_URL` | Public address used in the links; `https` outside `local`. The `Host` header is never used |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD` | Server and account |
| `SMTP_ENCRYPTION` | `starttls` or `tls`. There is no unencrypted option |

The web request only queues the message, encrypted. A worker sends it:

```sh
php scripts/send-mail.php            # once: run it every minute with cron or the task scheduler
php scripts/send-mail.php --watch    # or keep it running
```

Without the worker no message leaves. A failed message is tried up to 5 times and dropped when the link expires.
With `file`, open the `.eml` file in `storage/mail` to follow the link; delete those files afterwards.

## The encryption key

`APP_ENCRYPTION_KEY` (32 random bytes in Base64) encrypts authenticator secrets and queued messages with
AES-256-GCM, through `gouveatech/encryption`. `scripts/create-env.php` creates it. Keep it outside the database
and in the backups: **without it, two step verification has to be configured again.**

To replace it, move the old value to `APP_ENCRYPTION_PREVIOUS_KEY` and set a new `APP_ENCRYPTION_KEY`. Each
secret is encrypted again the next time its authenticator code is used. Accounts that have not signed in still
need the previous key, so keep it until they have.

## Sessions

New identifier at sign in and at each step, `__Host-` cookie with `Secure`, `HttpOnly` and `SameSite=Lax` over
HTTPS, idle and absolute expiry, server side invalidation at sign out. Enabling or disabling two step
verification, "end the other sessions", a password change or reset and the operator reset end the other sessions.

## Upgrading an installation of the first candidate

```sh
composer install
php scripts/upgrade.php    # adds APP_ENCRYPTION_KEY to .env when missing, then migrates
```

If the settings come from real environment variables, set `APP_ENCRYPTION_KEY` there first: it is required.
Set `APP_URL` and `MAIL_*` to use password recovery. Owners configure two step verification at their next sign
in, and existing sessions of owners reach only that page until they do.
