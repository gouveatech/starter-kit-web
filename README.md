# GouveaTech Starter Kit Web

Starting point for a web or SaaS application in PHP, built with the published GouveaTech libraries: sign in,
two step verification, password recovery,
secure sessions, roles and permissions, several tenants, an admin area, a database and automated tests.

> **Version 0.1.0.** First stable release. Source-available: see [License](#license).

## What you get

| Address | What it is | Who opens it |
|---|---|---|
| `/` | Public page | Anyone |
| `/login`, `/logout` | Sign in and out | Anyone / signed in |
| `/login/verify` | Second step of the sign in | Who gave the right password |
| `/password/forgot` | Password recovery by e-mail | Anyone |
| `/account` | Profile and password change | Signed in |
| `/account/security` | Two step verification, recovery codes, sessions | Signed in |
| `/reports` | Example of a route that requires a permission | `owner` |
| `/admin` | Admin area with a tenant scoped resource (`projects`) | Roles of `config/authorization.php` |
| `/health` | `ok` or `unavailable`, nothing else | Anyone |

No Node, no JavaScript framework and no paid service. It does **not** include billing, subscriptions, payments,
self registration or account management screens.

## Requirements

PHP 8.1 to 8.5 with `mbstring`, `openssl`, `pdo`, `session` and one database driver (`pdo_sqlite` by default, `pdo_mysql`
or `pdo_pgsql`), and Composer 2.

## Install

```sh
composer create-project gouveatech/starter-kit-web my-application
cd my-application
php scripts/migrate.php
```

Composer installs the locked dependencies and runs `scripts/create-env.php`. The result is your own project: change
it freely, and compare it with the notes of later releases when you want their fixes.

`create-env.php` copies `.env.example` to `.env` and writes new random `AUTH_RATE_LIMIT_KEY` and
`APP_ENCRYPTION_KEY`. It never replaces
an existing `.env`. Never commit that file.

## Initialize

Synthetic data to try it (only with `APP_ENV=local`): two tenants, three accounts each, with random passwords
printed once.

```sh
composer seed-demo
composer serve
```

Then open <http://localhost:8000/login>. An `owner` is asked to set up two step verification at the first sign in,
so have an authenticator application at hand. See [docs/SECURITY-ACCOUNTS.md](docs/SECURITY-ACCOUNTS.md).

A real first account, with the password in an environment variable so it does not appear in the process list:

```sh
APP_USER_PASSWORD='choose-a-long-password' php scripts/create-user.php \
  --tenant=acme --tenant-name="Acme" --email=ana@acme.example --name="Ana" --role=owner
```

Without the variable a password is generated and printed once. In PowerShell set `$env:APP_USER_PASSWORD` first.

## Configure

Files in `config/` hold the defaults. These variables, from the environment or from `.env`, override them; any
other name in `.env` is an error. The list lives in `bootstrap/environment.php`.

| Variable | Default | Meaning |
|---|---|---|
| `APP_ENV` | `production` | `local` allows debug output and a cookie over plain HTTP |
| `APP_DEBUG` | `false` | Shows exception messages, only with `APP_ENV=local` |
| `DB_DRIVER` | `sqlite` | `sqlite`, `mysql` or `pgsql` |
| `DB_DATABASE` | `storage/database/app.sqlite` | SQLite file, or database name |
| `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD` | `127.0.0.1`, driver default, empty | Server databases |
| `AUTH_RATE_LIMIT_KEY` | none, required | At least 32 random characters |
| `AUTH_MAX_ATTEMPTS` | `5` | Attempts per account in one window |
| `AUTH_MAX_ATTEMPTS_PER_ADDRESS` | `30` | Attempts per client address in one window |
| `AUTH_DECAY_SECONDS` | `900` | Length of the window |
| `AUTH_2FA_REQUIRED_ROLES` | empty | Roles that must use two step verification, besides `owner` |
| `AUTH_CHALLENGE_SECONDS` | `300` | Time to give the second factor |
| `AUTH_RECOVERY_TOKEN_SECONDS` | `3600` | Validity of a password recovery link |
| `APP_ENCRYPTION_KEY` | none, required | 32 random bytes in Base64 |
| `APP_URL` | none | Public address for links sent by e-mail |
| `MAIL_TRANSPORT`, `MAIL_FROM`, `SMTP_*` | `none` | See [account security](docs/SECURITY-ACCOUNTS.md) |
| `SESSION_SECURE_COOKIE` | `true` | Ignored, and `true`, outside `local` |
| `SESSION_IDLE_SECONDS` | `1800` | Ends a session without requests |
| `SESSION_LIFETIME_SECONDS` | `43200` | Ends any session |
| `SECURITY_HSTS_MAX_AGE` | `0` | Enable only with HTTPS working |
| `LOG_CHANNEL`, `LOG_LEVEL`, `LOG_RETENTION_DAYS` | `file`, `info`, `14` | `file` or `stderr` |

## Create a route

Controllers go in `app/Http/Controllers`, are registered in `app/Providers/AppServiceProvider.php` with
`$container->bind(HelpController::class)`, and are declared in `routes/web.php`:

```php
$router->get('/help', new ControllerAction(HelpController::class, 'index'))->name('help');
```

A controller method receives the PSR-7 request and the route parameters, and returns a PSR-7 response. Views are
PHP files in `resources/views`; print values with `$context->text()`.

## Protect a route

```php
// Signed in only.
$router->get('/help', $action)->middleware($protect->authenticated());

// Signed in and with a permission.
$router->get('/billing', $action)->middleware($protect->authenticated(), $protect->can('billing.view'));

// Every route that changes something.
$router->post('/help', $action)->middleware($protect->authenticated(), $protect->csrf());
```

Grant the permission to roles in `config/authorization.php`; what is not listed is denied. Put
`<input type="hidden" name="_token" value="...">` in every form, with `CsrfTokens::for($request)->issueToken()`.

## Create an admin area

`app/Admin` shows the whole pattern with `projects`:

1. A migration with a `tenant_id` column.
2. A repository implementing `ResourceRepositoryInterface`. Take the tenant from
   `$context->authorization->tenant`, filter **every** statement by it, and never read it from input.
3. A grid, a create form and an edit form in `app/Admin/AdminFactory.php`, with one permission per operation.
4. A navigation item, and the permissions in `config/authorization.php`.

GouveaTech Admin also ships a scaffolding command; see its documentation.

## Run migrations

```sh
composer migrate
php scripts/migrate.php --rollback   # undoes the last batch and destroys its data
```

Add files to `database/migrations` named `YYYYMMDDHHMMSS_description.php`, each returning an anonymous
`MigrationInterface`. Never edit an applied migration: its checksum is verified. MySQL does not roll back schema
changes of a failed migration.

## Tenants

Each account belongs to one tenant. The tenant of a request comes from the account in the database, never from
the address, a header or a form. Disabling a tenant (`tenants.active = 0`) or an account (`users.active = 0`)
takes effect on the next request. There is no screen for it in this version.

## Deploy

Point the web server to `public/` and nothing else. `public/.htaccess` is ready for Apache; with Nginx, send
unknown paths to `public/index.php`.

```sh
composer install --no-dev --classmap-authoritative
php scripts/create-env.php     # then set APP_ENV=production, remove SESSION_SECURE_COOKIE=false
php scripts/migrate.php
```

Set `APP_URL` and the `MAIL_*` variables and schedule `php scripts/send-mail.php`, or password recovery sends
nothing. To upgrade an existing installation run `php scripts/upgrade.php`.

The process that runs PHP needs write access to `storage/`. Use HTTPS: the session cookie is not sent without it.

## Tests

```sh
composer check
```

See [docs/TESTING.md](docs/TESTING.md), [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) and
[docs/THREAT-MODEL.md](docs/THREAT-MODEL.md).

## Coding agents

The development dependencies include the GouveaTech DevTools MCP, a read only server that tells an MCP client the
dependencies, modules, routes and commands of the application:

```sh
php vendor/bin/gouveatech-mcp --project-root=.
```

See [docs/DEVTOOLS-MCP.md](docs/DEVTOOLS-MCP.md). It is not in the `0.1.0` release.

## Known limitations

- Password recovery was tested with the file transport and simulated failures, not against a real SMTP server.
- The QR code was checked as an image and by its `otpauth://` address, not scanned with a phone.
- One HTTP test run on PHP 8.2 with the JIT on answered 500 with an error that points to the PHP interpreter. The
  cause is not proven and it did not happen again; see [docs/TESTING.md](docs/TESTING.md).
- Two step verification is TOTP, which a real time phishing page can relay. There are no passkeys.
- Behind a reverse proxy, the attempt limit by address needs the real client address in `REMOTE_ADDR`.

## License

Source-available under the MIT License, Commons Clause 1.0 and the GouveaTech Commercial Integration and
Attribution Addendum 1.0. It permits free use, modification and integration into commercial software and SaaS,
including an application built from this kit that has substantial functionality of its own, and restricts selling or
hosting the kit itself or a substantially equivalent derivative. This is not an OSI-approved open source license.
The text in [LICENSE](LICENSE) is the one that applies.

Copyright (c) 2026 Angelo Gouvêa Alves da Silva. Licensor: GouveaTech.
