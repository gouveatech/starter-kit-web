# GT-FRAMEWORK-111 — Starter Kit Web/SaaS: release and distribution (P3/P4)

Agent: Claudinho. Date: 2026-12-29. Publication approved by the owner in this mission.

## Verdict

**Published and verified.** `gouveatech/starter-kit-web` 0.1.0.

## Release

| Item | Value |
|---|---|
| Release commit | `a1cdae36c288e729d27766184264a4d215efb398` |
| Annotated tag | `v0.1.0`, object `274dc3230f71344286d8f1d263ed220c41a20e86` |
| Licence | `(MIT AND LicenseRef-GouveaTech-Source-Available-1.0)`; copyright Angelo Gouvêa Alves da Silva, licensor GouveaTech |
| Repository | [public](https://github.com/gouveatech/starter-kit-web) |
| GitHub Release | [v0.1.0](https://github.com/gouveatech/starter-kit-web/releases/tag/v0.1.0), stable |
| Release ZIP | 198798 bytes, SHA-256 `0748fb88b4c34492f21b61e387dc9a75e830761cb9a4a566bb6f81ea89630fb6` |
| Packagist | [gouveatech/starter-kit-web](https://packagist.org/packages/gouveatech/starter-kit-web) |

## Six distribution proofs

1. Canonical Packagist page pointing to the repository.
2. `v0.1.0` indexed with `source` = `dist` = release commit.
3. "This package is auto-updated."
4. A single `https://packagist.org/api/github` webhook with a successful delivery; `dev-main` equal to `main`.
5. `composer create-project gouveatech/starter-kit-web app 0.1.0` with an empty Composer home and cache: `.env`
   created with new keys; `composer check` passed in the created project (185 tests, 1059 assertions, PHPStan max,
   lint, audit).
6. The 152 files of the created project (without `vendor`), the Release ZIP and the Packagist dist archive are
   identical to `git archive v0.1.0`.

## CI

| Run | Result |
|---|---|
| Tag CI [52565337363](https://github.com/gouveatech/starter-kit-web/actions/runs/52565337363) | passed |
| Release [52565337153](https://github.com/gouveatech/starter-kit-web/actions/runs/52565337153) | passed on the second attempt |
| Main CI [52565885807](https://github.com/gouveatech/starter-kit-web/actions/runs/52565885807), after the merge | passed |
| Code audit [52565885924](https://github.com/gouveatech/starter-kit-web/actions/runs/52565885924) | passed |

The first Release attempt ran while the repository was still private and could not fetch the tag without
credentials (exit 128). Nothing was published by it.

## Changes made for publication

- `LICENSE`, licence, author, support and homepage metadata; `gouveatech.com.br` does not resolve and was replaced
  by `gouveatech.dev.br`.
- `composer check` would have failed in a created project: PHPStan listed `tools/`, which is not distributed. CI now
  analyses those scripts in its own step.
- README for public installation, licence and known limitations; security policy with private reporting, which was
  enabled in the repository; repository description, website and topics.
- GT-FRAMEWORK-110 (Capivara) merged into `main` (`069b0ae`), keeping its commits. It touches only `.github/` and
  `docs/mission/`, which are not distributed, so the tag did not move.

Before going public, the whole history was checked: one author identity, no co-author trailers, no secrets, keys or
real `.env` files.

## Known limitations

- No test against a real SMTP server; the QR code was not scanned with a phone.
- One HTTP test run on PHP 8.2.37 answered 500 with a `TypeError` with an empty type name. The cause is not proven.
  CI runs with the JIT off, the PHP default; this is not a demonstrated fix.
- The branch `diag/gt-101-500` remains, now public: the git-guard refuses remote deletion.
