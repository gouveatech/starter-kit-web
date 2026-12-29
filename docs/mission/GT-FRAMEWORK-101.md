# GT-FRAMEWORK-101 — Starter Kit Web/SaaS: cross check and integration

Agent: Claudinho. Date: 2026-12-29. Base: `7064f7b`. Functional commit: `fa4ed46`.

## Verdict

**Approved.** The kit is ready for the release phase (P3/P4). It is not published.

## Integration checked

- **Framework 0.2.0:** the application is composed by `FrameworkPreset` and runs over real HTTP.
- **Admin 0.2.1 with DataGrid 0.2.1 and Form Builder 0.2.0:** the panel opens, the tenant scoped resource lists and
  the stylesheet is served (test suite and production install check).
- **Flows (test suite):** boot, routes, sign in, sessions, authorization, password recovery, two step verification,
  persistence, migrations and tenant isolation.
- **Upgrade:** a synthetic installation made with the previous lock (Framework 0.1.0) took the new libraries over the
  same SQLite database; the account was kept and `/health` and `/login` answered 200.
- **Skeleton:** the kit has no runtime dependency on it; only the layout started from 0.1.0.
- **Independent review** of the P2 changes (`da8be39..7064f7b`), left open by the P2 report.

## Defects found and fixed

| Defect | Fix |
|---|---|
| `create-user.php` created the account before validating `APP_2FA_SETUP_CODE`; a refused code left an account without setup code and, when generated, with a password nobody saw | Validation before any write, with a regression test (`299d69d`) |
| The kit was locked to the superseded 0.1 line and could not install the current releases | Constraints and lock moved to the current releases, 22 packages (`4a9fdb8`) |
| CI ran PHP with the JIT on, which is not the PHP default | JIT off in the five jobs that install PHP (`fa4ed46`) |
| README said the licensing policy was still being decided | Wording updated |

## The intermittent 500

CI run 52550355055 (PHP 8.2.37, Ubuntu) failed once: `TypeError` with an empty expected type name for an object that
implements the interface. That points to the interpreter. The JIT as the trigger is **not proven**: a temporary branch
repeated the sign in, two step and recovery tests with the JIT on for 22 rounds (OPcache on) without failure. The JIT off
setting is a mitigation. The P2 report describes similar unexplained 500 answers on PHP 8.3 and 8.1; their logs did
not show the cause, so they cannot be attributed to this one. See [TESTING.md](../TESTING.md).

## Verification

| Check | Result |
|---|---|
| PHPUnit, PHP 8.5.13, local | 185 tests, 1059 assertions |
| PHPStan max | no errors |
| Lint, `composer validate --strict`, `composer audit` | clean |
| `tools/consumer-check.php` (production install, real HTTP) | passed |
| Code Audit and authorship check | 0 findings |
| CI [52557016295](https://github.com/gouveatech/starter-kit-web/actions/runs/52557016295) | all jobs passed |

## Open

- Release (P3/P4): needs the owner's decision to publish, and then the licence in the package.
- Not tested: a real SMTP server and reading the QR code with a phone.
- The temporary branch `diag/gt-101-500` is still on GitHub: the git-guard refuses remote deletion and was not bypassed.

## I3

The Web/SaaS kit and the Admin integration are verified. Still missing: DevTools MCP connected, integrated automatic
audit, the API/MCP kit and the end to end approval. The API/MCP kit depends on an MCP server package that does not
exist yet; the roadmap places the reusable MCP server in wave 4.
