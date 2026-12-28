# Changelog

## Unreleased

First candidate: sign in and out, sessions, profile and password change, roles and permissions, tenants,
admin area with a tenant scoped resource, SQLite, MySQL and PostgreSQL, command line setup and tests.

Account security: two step verification (TOTP) with recovery codes, required for `owner` and configurable for
other roles; password recovery by e-mail; reauthentication for sensitive changes; ending other sessions.

Upgrading from the first candidate: `APP_ENCRYPTION_KEY` is now required and there are two new migrations. Run
`composer install` and `php scripts/upgrade.php`.
