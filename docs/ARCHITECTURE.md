# Architecture

The kit is an application, not a framework. Core, HTTP, MVC and the application lifecycle come from
`gouveatech/framework` through `FrameworkPreset`; everything else is a published GouveaTech library composed in
`app/Bootstrap/WebApplication.php`. The layout started from `gouveatech/skeleton` 0.1.0.

| Concern | Library | What the application adds |
|---|---|---|
| Lifecycle, container, routing | framework, core, http | Composition and routes |
| Views | mvc | Templates |
| Sessions | session (native store) | Cookie settings, save path in `storage/sessions` |
| Sign in | authentication | `UserRepository`, `DatabaseRateLimiter` |
| Permissions | authorization | `AccessProvider`, `config/authorization.php` |
| Tenants | multitenant | Tenant of the account, checked on every row read |
| CSRF, passwords, headers | security | Route middleware |
| Database and migrations | persistence, datalayer | Schema and queries |
| Admin area | admin, datagrid, form-builder, dashboards, ui | One resource and its repository |
| Logs | logging | One line per request with a request id |

## A request

Security headers, request log, error handler and session middleware run around every request. A protected route
adds, in this order, `authenticated()`, `can()` and `csrf()`. `/admin` routes add `authenticated()` only:
GouveaTech Admin reads the rest of the path, verifies CSRF and replay, and checks a permission per operation.

The router matches a fixed number of segments, so the four depths used by Admin are declared one by one.

## Lifetimes

One container per application. The database connection, the account repository, the limiter and the
authorization manager are `SCOPED`: they live for one request. Route middleware is created while the
application is still registering, so it looks these up through `ContainerUsers` and `ContainerAuthorization`.

## Decisions

- **Authentication context is fixed (`app`).** The tenant is a property of the account, so a client has nothing
  to choose and a session cannot be replayed into another tenant.
- **One tenant per account.** Membership in several tenants needs a switching screen and is out of scope.
- **E-mail is unique across tenants**, because the sign in form has no tenant field.
- **The Admin stylesheet is served at an address without extension**, so every web server hands it to PHP.
- **SQLite by default**: no service to install. It suits one server.
