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
| Secrets in logs or error pages | Generic 500; no query string, headers, cookies or body in logs | `FailureTest`, `ProductionTest` |
| Insecure production settings | Debug off and secure cookie forced outside `local`; no default secret | `ProductionTest`, `ConfigurationTest` |

## Limits

- Anyone who knows an e-mail address can exhaust its attempts and delay that person's sign in for one window.
- The address limit counts the connection address. Behind a reverse proxy all clients share it; raise the limit
  or configure the web server to expose the real address. Forwarding headers are not trusted.
- No second factor, no password recovery, no check against breached passwords.
- Session files are local: several servers need the distributed store of `gouveatech/session`.
- Database credentials and `AUTH_RATE_LIMIT_KEY` rely on the permissions of the machine.
- There is no audit trail of changes made in the Admin area.
