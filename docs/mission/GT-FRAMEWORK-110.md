# GT-FRAMEWORK-110 — Automatic audit at I3

## Retomada

- Candidate isolated from the GT-FRAMEWORK-111 release checkout.
- The mission covers automatic audit. The API/MCP kit, DevTools connection and I3 end-to-end approval are separate.
- Verify the exact candidate runs and retained artifacts. Integrate into main only after reconciling the release base.

## Scope and design

I3 requires a new project from Skeleton or a Starter Kit, the curated Framework, a working Admin panel, connected DevTools MCP and active automatic audit. GT-FRAMEWORK-101 proved the Web/SaaS kit with Framework 0.2.0 and Admin 0.2.1. Framework and Admin already run source and metadata checks. The kit had PHP, database, Composer consumer and web server jobs but no automatic audit job.

The I3 audit workflow uses the approved composite action at commit `5fd530c67ee46c16ed6e120c035c1bba04370e11`. It keeps the ecosystem thresholds of low for source and high for Git metadata. The policy recognizes the repository's existing authorized identity for authors and committers. The audit uses a read-only token and keeps raw JSON in runner temporary space. Retained JSON keeps counts and finding coordinates but excludes source excerpts, decoded text, recommendations, commit message excerpts and free-form diagnostics.

The workflow checks that a clean synthetic project passes, a source finding and unauthorized identities fail, an invalid policy path returns execution error, and repeated runs generate identical source and metadata JSON. The CI also checks checkout integrity. Release workflows and distribution settings are owned by GT-FRAMEWORK-111.
