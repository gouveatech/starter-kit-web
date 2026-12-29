# GT-FRAMEWORK-115 — DevTools MCP in the Starter Kit Web/SaaS (I3)

Agent: Claudinho. Date: 2026-12-29.

## Verdict

**Integrated and verified by automated tests.** On `main` only: the `v0.1.0` tag and Release were not touched and no
new version was published. Marco I3 is **not** complete.

## Composer

`gouveatech/devtools-mcp:^0.1.0` in `require-dev`, from Packagist, no `repositories` entry. The lock gained two
packages, `gouveatech/devtools-mcp` v0.1.0 and `gouveatech/mcp-server` v0.1.0; no other version changed.

## The five tools, against this project

| Tool | Result |
|---|---|
| `project_info` | name, type, license, PHP constraint and autoload of the kit |
| `list_dependencies` | the 36 entries declared in `composer.json` with locked versions (direct only) |
| `list_modules` | directories, application modules, 8 configuration files, `AppServiceProvider`, installed packages |
| `list_routes` | 30 routes; method and path equal to what the application registers in its router |
| `list_dev_commands` | 12 Composer scripts and the files of `scripts/`; `executionEnabled` false |

## Automated tests

`tests/Feature/DevToolsMcpTest.php` with its own stdio client (`tests/McpClient.php`), 9 tests, 231 assertions:

- handshake and `tools/list` with `2025-06-18`, `2025-03-26`, `2024-11-05` and an unknown version (answered with
  `2025-03-26`);
- the five `tools/call`, with the project files hashed before and after;
- JSON-RPC errors for a call before `initialize`, unknown tool, unknown argument, invalid values, unknown method
  and broken JSON, and the session still answering afterwards;
- project root from the argument, the environment variable and the working directory; exit status for a root that
  does not exist;
- the server is a development dependency only.

Each session ends by closing the input; the process exits with status 0 and an empty error output.

## Security

On a synthetic project with a marker value in `.env`, `.env.local`, `auth.json`, `*.key`, `*.pem` and `id_rsa`:
the marker appears in no output; reading those files, `..` and absolute paths is refused (`-32602`); a route file,
a script and a Composer script that would create a file never ran; no file changed.

The server returns the absolute path of the project and the Composer script lines to the MCP client. This is
documented in `docs/DEVTOOLS-MCP.md`.

## Production

`tools/consumer-check.php` now also requires that a `composer install --no-dev` installation has no
`devtools-mcp`, no `mcp-server` and no `gouveatech-mcp` binary. It passed locally and in CI.

## Checks

| Check | Result |
|---|---|
| `composer check` (PHP 8.5.13): validate, lint, PHPUnit, PHPStan max, audit | 194 tests, 1290 assertions, no errors, no advisories |
| Archive of the commit installed in a new directory: new tests and PHPStan | passed |
| Code Audit (`scan --changed`) and Git metadata | no findings |
| [CI](https://github.com/gouveatech/starter-kit-web/actions/runs/52573296110) I3 Code Audit | success |
| [CI](https://github.com/gouveatech/starter-kit-web/actions/runs/52573296105): PHP 8.1 to 8.5 on Ubuntu and Windows, MySQL, PostgreSQL, Apache, Nginx, production install | 15/15 jobs |

Commit: `6a3575a72e587a013b5b387a4b4333412fbf3e25`.

## Limitations

- The protocol was exercised by the test client of this repository. No agent application (desktop or editor) was
  configured and driven by hand.
- `list_routes` reads source without running it; routes built dynamically may be missing.
- Projects created from `0.1.0` need `composer require --dev`; a later release will include it.
- Outside this mission's scope, not changed: the status paragraph at the top of the `gouveatech/devtools-mcp`
  README still says the remote repository and CI do not exist yet.

## Marco I3

This front, DevTools MCP connected to the Starter Kit, is done. Still open: the API/MCP kit published (its review is
GT-FRAMEWORK-114) and the end to end verification of I3.
