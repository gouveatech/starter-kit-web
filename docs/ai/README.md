# Notes for AI assistants working on this application

- Read `docs/ARCHITECTURE.md` and `docs/THREAT-MODEL.md` first.
- Compose GouveaTech libraries; do not write a parallel router, container, session or authorization layer.
- Every query on tenant data filters by the tenant of the account. Add a cross tenant test for each new resource.
- Every POST route has `csrf()` (Admin routes check it themselves).
- Never read the tenant, the role or the user id from input.
- Run `composer check` before proposing a change.
- The DevTools MCP (`docs/DEVTOOLS-MCP.md`) answers what the application has, without running it.
