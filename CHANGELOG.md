# Changelog

## 0.2.0 — 2026-12-29

- `gouveatech/devtools-mcp` as a development dependency, with its documentation in `docs/DEVTOOLS-MCP.md` and tests
  that run it over stdio. A production install (`composer install --no-dev`) does not include it.

No change to the application, the configuration or the database. A project created from 0.1.0 gets the server with
`composer require --dev gouveatech/devtools-mcp:^0.1.0`.

## 0.1.0 — 2026-12-29

First public release: sign in and out, sessions, profile and password change, roles and permissions, tenants,
admin area with a tenant scoped resource, SQLite, MySQL and PostgreSQL, command line setup and tests.

Account security: two step verification (TOTP) with recovery codes, required for `owner` and configurable for
other roles; password recovery by e-mail; reauthentication for sensitive changes; ending other sessions.

Upgrading an installation made from the unreleased candidate: `APP_ENCRYPTION_KEY` is now required and there are two new migrations. Run
`composer install` and `php scripts/upgrade.php`.

Uses the current source-available releases of the GouveaTech libraries (Framework 0.2, Admin 0.2 and the rest).
Run `composer install` to take them from the new lock. `create-user.php` now refuses an unusable
`APP_2FA_SETUP_CODE` before it writes anything.

Published under the source-available terms in `LICENSE`.
