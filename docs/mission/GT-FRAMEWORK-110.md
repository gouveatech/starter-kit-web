# GT-FRAMEWORK-110 — Automatic audit at I3

## Retomada

- Candidate `7030da3637e9dda7547074fe70b556bd519d56c6` published on the isolated branch. Both I3 audit jobs passed.
- The mission covers automatic audit. The API/MCP kit, DevTools connection and I3 end-to-end approval are separate.
- Integrated through [PR #1](https://github.com/gouveatech/starter-kit-web/pull/1) on the GT-FRAMEWORK-111 base. Main regression passed 15/15 and the audit passed 2/2.

## Scope and design

I3 requires a new project from Skeleton or a Starter Kit, the curated Framework, a working Admin panel, connected DevTools MCP and active automatic audit. GT-FRAMEWORK-101 proved the Web/SaaS kit with Framework 0.2.0 and Admin 0.2.1. Framework and Admin already run source and metadata checks. The kit had PHP, database, Composer consumer and web server jobs but no automatic audit job.

The I3 audit workflow uses the approved composite action at commit `5fd530c67ee46c16ed6e120c035c1bba04370e11`. It keeps the ecosystem thresholds of low for source and high for Git metadata. The policy recognizes the repository's existing authorized identity for authors and committers. The audit uses a read-only token and keeps raw JSON in runner temporary space. Retained JSON keeps counts and finding coordinates but excludes source excerpts, decoded text, recommendations, commit message excerpts and free-form diagnostics.

The workflow checks that a clean synthetic project passes, a source finding and unauthorized identities fail, an invalid policy path returns execution error, and repeated runs generate identical source and metadata JSON. The CI also checks checkout integrity. Release workflows and distribution settings are owned by GT-FRAMEWORK-111.

## Candidate evidence

| Check | Result |
|---|---|
| Workflow YAML and embedded Python | Parsed or compiled successfully. |
| Code Audit and Git metadata on the candidate | Zero findings at their failure thresholds. |
| Actual checkout, two equivalent local runs | Raw and sanitized source and Git metadata JSON matched byte for byte. |
| Local artifact redaction | A synthetic marker was absent from both retained reports. Finding coordinates and the exit code were preserved. |
| [Isolated GitHub Actions run](https://github.com/gouveatech/starter-kit-web/actions/runs/52563115577) | 2/2 jobs passed on `7030da3`; clean 0, code and unauthorized identity findings 1, invalid policy 2. Repeated reports matched and both checkouts stayed clean. |
| [Retained artifact](https://github.com/gouveatech/starter-kit-web/actions/runs/52563115577/artifacts/18162193949) | 2 sanitized JSON files; archive SHA-256 `7fe1ddf2940012e4321f266ab1d1deccd290d4aff852013ad5aa895b1e9fcd32`. |
| Existing PHP and release workflow definitions | Identical to the GT-FRAMEWORK-101 base in the candidate diff. |

The approved scanner can reject unauthorized third-party trailers. It accepts the already authorized e-mail in a trailer, including with empty additional allowlists. Raw reports can include excerpts and remain on the runner; only the sanitized reports are retained. The initial verification branch push ran the two I3 audit jobs. The durable workflow runs on main and pull requests.

## Integration evidence

The integrated SHA is `069b0ae6e36e0230f5ef66d33eec2d29b8784896`. Its first parent is the Starter Kit 0.1.0 base `a1cdae36c288e729d27766184264a4d215efb398`. The merge added only the audit workflow, the policy and this report. The release tag and the existing CI, release and distribution files remain as they were on that base.

| Check | Result |
|---|---|
| PR [Starter Kit regression](https://github.com/gouveatech/starter-kit-web/actions/runs/52563642355) and [I3 audit](https://github.com/gouveatech/starter-kit-web/actions/runs/52563642409) | 15/15 and 2/2 passed. |
| [Main I3 audit](https://github.com/gouveatech/starter-kit-web/actions/runs/52565885924) | 2/2 passed on the integrated SHA. |
| [Main audit artifact](https://github.com/gouveatech/starter-kit-web/actions/runs/52565885924/artifacts/18164395927) | Sanitized JSON archive SHA-256 `df8e078921a53c9c067e21c95d78049c171fc80c35398be6a2e382462efaae25`. |
| Local Git metadata on the integrated SHA | 29 commits checked, zero findings. |
| [Main Starter Kit regression](https://github.com/gouveatech/starter-kit-web/actions/runs/52565885807) | 15/15 passed on the integrated SHA across PHP 8.1–8.5, Ubuntu/Windows, MySQL/PostgreSQL, Composer production install, Apache and Nginx/PHP-FPM. |

**Verdict: automatic audit integrated and verified on main.** The API/MCP kit, DevTools MCP connection and full I3 approval are outside the acceptance of this mission.
