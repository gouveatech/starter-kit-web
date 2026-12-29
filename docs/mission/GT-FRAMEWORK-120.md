# GT-FRAMEWORK-120 — Starter Kit Web/SaaS 0.2.0

Agent: Claudinho. Date: 2026-12-29.

## Verdict

**Published and verified.** `gouveatech/starter-kit-web` 0.2.0, with the DevTools MCP integration of
GT-FRAMEWORK-115.

## Version

0.2.0: a backward compatible addition, so a new minor version. Since 0.1.0 there is one new development dependency
(with its documentation and tests) and the Code Audit workflow of GT-FRAMEWORK-110, which is not distributed. The
application, configuration and database are unchanged.

## Release

| Item | Value |
|---|---|
| Release commit | `30937b41ceb828b4d95f0eb1d263188ab8e2f8f3` |
| Annotated tag | `v0.2.0`, object `9f9e92faae190844a6c31f965b4df23b5913f318` |
| GitHub Release | [v0.2.0](https://github.com/gouveatech/starter-kit-web/releases/tag/v0.2.0), id 502988992, stable |
| Release ZIP | 207246 bytes, SHA-256 `002f61445e83f9b3594c685704e904fbc29b45d129cfa6851e54fd4f55219f12` |
| Packagist | [gouveatech/starter-kit-web](https://packagist.org/packages/gouveatech/starter-kit-web) |

`v0.1.0` was not changed. The LICENSE statement now names versions 0.1.0 and 0.2.0; its terms did not change.

## Distribution proofs

1. Canonical Packagist page of the repository.
2. `v0.2.0` indexed with `source` = `dist` = release commit.
3. "This package is auto-updated."
4. A single `https://packagist.org/api/github` webhook, last delivery successful.
5. `composer create-project` with an empty Composer home and cache installed 0.2.0: `.env` created,
   `devtools-mcp` and `mcp-server` v0.1.0 from published archives (61 packages, no path or development version).
   In the created project `composer check` passed (194 tests, 1290 assertions, PHPStan max, lint, audit).
6. The 155 files of the created project (without `vendor` and `.env`), the Release ZIP and the Packagist dist
   archive are identical.

`composer install --no-dev` in a copy of that project leaves no `devtools-mcp`, `mcp-server` or `gouveatech-mcp`.

## Checks

| Check | Result |
|---|---|
| `composer check` before the release (PHP 8.5.13) | 194 tests, 1290 assertions, no errors, no advisories |
| `tools/consumer-check.php` (production install, application over HTTP) | passed |
| Code Audit and Git metadata | no findings |
| CI of the release commit on `main`, I3 Code Audit, CI of the tag, release workflow | all success |

## Not done

- No agent application was configured by hand; the MCP server is exercised by the test client of the kit.
- The limitations listed in the README are unchanged.
