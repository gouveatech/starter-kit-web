# Threat model

| Threat | Control | Test |
|---|---|---|
| Password guessing | Limits per account and per address, stored in the database; same answer for unknown, wrong, disabled and limited | `AuthenticationTest` |
| Guessing the current password with a stolen session | Separate limit on the password change | `AuthenticationTest` |
| Session fixation and theft | New identifier at sign in; `__Host-`, `Secure`, `HttpOnly`, `SameSite=Lax`; idle and absolute expiry; server side invalidation at sign out | `AuthenticationTest`, `ProductionTest`, `SessionExpiryTest` |
| Sessions after a password change or account removal | The credential version and the account state are read on every request | `AuthenticationTest` |
| Cross site request forgery | Token on every POST, rejection of cross site requests, tokens discarded at sign in | `AuthenticationTest`, `AuthorizationTest` |
| Privilege escalation | Permissions denied unless listed; role read on every decision | `AuthorizationTest` |
| Reading or changing another tenant | Tenant from the account only; every statement filtered; each row checked again; foreign ids answer 404 | `TenantIsolationTest` |
| SQL injection | Bound parameters; sort columns from an allowlist | code review |
| Cross site scripting | Escaped output; CSP without inline script or style | `AuthorizationTest`, `RoutesTest` |
| Exposure of internal files | Only `public/` is served | `ProductionTest`, `SecurityTest` |
| Stolen password | Second factor, required for `owner`; no identity before it; first activation and operator resets require a one-time out-of-band setup code | `TwoFactorTest`, `AccountScriptsTest` |
| Bypassing the second factor by address or old session | One middleware does authentication and second factor; the mark is bound to the credential version; pending setup is bound to the initiating session | `TwoFactorTest` |
| Replaying or guessing codes | Each TOTP step and recovery code accepted once, atomically; limit per account | `TwoFactorTest`, `ConcurrencyTest`, `TotpTest` |
| Database disclosure | Authenticator secrets and queued mail encrypted; codes and tokens only as digests | `TwoFactorTest`, `AccountSecurityTest`, `PasswordRecoveryTest` |
| Finding accounts through password recovery | Same answer; delivery happens outside the request | `PasswordRecoveryTest` |
| Reusing, guessing or redirecting a recovery link | Single use, one hour, 256 bit token, link built from `APP_URL` | `PasswordRecoveryTest`, `ConcurrencyTest` |
| Recovery used to remove the second factor | The reset never touches it | `PasswordRecoveryTest` |
| Secrets in logs or error pages | Generic 500; no query string, headers, cookies or body in logs | `FailureTest`, `ProductionTest` |
| Insecure production settings | Debug off and secure cookie forced outside `local`; no default secret | `ProductionTest`, `ConfigurationTest` |

## Limits

- Anyone who knows an e-mail address can exhaust its attempts and delay that person's sign in for one window.
- The address limit counts the connection address. Behind a reverse proxy all clients share it; raise the limit
  or configure the web server to expose the real address. Forwarding headers are not trusted.
- No check against breached passwords. No passkeys or other phishing resistant factor: a TOTP code can be
  relayed by a fake page.
- First-time two-step enrollment requires the initial setup code delivered out-of-band alongside provisioning (or
  issued by `scripts/reset-two-factor.php`); optional roles self-enrolling without a pre-issued code rely on their password.
- Someone with the password can spend the second factor attempts and lock that person out for one window.
- Other sessions can be ended all at once, but are not listed one by one.
- The web server access log records the first request of a recovery link, with the token. The token works once
  and for one hour; restrict access to those logs.
- Recovery depends on the worker and on the security of the mailbox. The timing of the request differs slightly
  between existing and unknown accounts (database writes).
- The encryption key sits with the application: who controls the server reads the authenticator secrets.
- Session files are local: several servers need the distributed store of `gouveatech/session`.
- Database credentials, `AUTH_RATE_LIMIT_KEY` and `APP_ENCRYPTION_KEY` rely on the permissions of the machine.
- There is no audit trail of changes made in the Admin area.
