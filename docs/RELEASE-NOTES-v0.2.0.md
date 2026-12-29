# GouveaTech Starter Kit Web 0.2.0

Adds the GouveaTech DevTools MCP to the development tools of the kit.

```sh
composer create-project gouveatech/starter-kit-web my-application
```

- A read only MCP server over stdio that tells a coding agent the dependencies, modules, routes and commands of the
  application: `php vendor/bin/gouveatech-mcp --project-root=.`. See `docs/DEVTOOLS-MCP.md`.
- Development dependency only: `composer install --no-dev` does not install it.
- The application, its configuration and its database are unchanged.

For a project created from 0.1.0: `composer require --dev gouveatech/devtools-mcp:^0.1.0`.

Source-available under MIT + Commons Clause 1.0 + GouveaTech Commercial Integration and Attribution Addendum 1.0.
