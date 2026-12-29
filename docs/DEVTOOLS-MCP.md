# DevTools MCP

[gouveatech/devtools-mcp](https://packagist.org/packages/gouveatech/devtools-mcp) is a read only
[Model Context Protocol](https://modelcontextprotocol.io) server. An MCP client, such as a coding agent, starts it
and asks it about the structure of your application.

It is a development dependency of the kit on the `main` branch. The `0.1.0` release does not include it.

## Install

A project that has this version of the kit gets it with `composer install`. In a project created from `0.1.0`:

```sh
composer require --dev gouveatech/devtools-mcp:^0.1.0
```

`composer install --no-dev`, used in production, installs neither the server nor `gouveatech/mcp-server`.

## Run

The server speaks JSON-RPC over standard input and output. It is started by the MCP client and ends when the client
closes the input. There is no network port and no daemon.

```sh
php vendor/bin/gouveatech-mcp --project-root=/path/to/my-application
```

The project is the directory of `--project-root`. Without it, the `GOUVEATECH_MCP_PROJECT_ROOT` variable, and
without both, the current directory.

## Configure a client

Clients that read an `mcpServers` block take this form. The file where it goes depends on the client. Use absolute
paths, because a client does not necessarily start the server inside your project:

```json
{
    "mcpServers": {
        "gouveatech-devtools": {
            "command": "php",
            "args": [
                "/path/to/my-application/vendor/bin/gouveatech-mcp",
                "--project-root=/path/to/my-application"
            ]
        }
    }
}
```

On Windows write the paths with `/`, for example `C:/projects/my-application`.

Protocol versions: `2025-06-18`, `2025-03-26` and `2024-11-05`. Another version is answered with `2025-03-26`.

## Tools

| Tool | Answers | Arguments, all optional |
| --- | --- | --- |
| `project_info` | name, type, license, PHP constraint, autoload, GouveaTech packages, absolute path of the project | none |
| `list_dependencies` | what `composer.json` declares, with the locked versions; not the transitive packages | `scope` (`all`, `require`, `require-dev`), `vendor`, `only_gouveatech` |
| `list_modules` | structural directories, application modules, configuration files, providers, installed packages | `max_depth` (1 to 4) |
| `list_routes` | method, path and middleware of the routes of `routes/*.php` | `method`, `path_prefix`, `file` |
| `list_dev_commands` | Composer scripts and the files of `scripts/` and `bin/`; it does not run them | `source` (`all`, `composer`, `scripts`, `bin`) |

`list_routes` reads the source without running it. A route whose path is built at run time, other than from a
literal list as in `routes/web.php`, may be missing: the application itself is the reference.

## Security

- No tool writes, deletes or runs anything, and no project PHP is executed.
- Reads stay inside the project root. Absolute paths, `..` and symbolic links that leave it are refused.
- `.env` and `.env.*` (except `.env.example`), `auth.json`, private keys and certificates, `.git` are refused.
- What the tools return goes to the MCP client, and from there possibly to the model it uses: names of packages,
  files and routes, Composer script lines and the path of the project on your machine. Keep secrets out of
  `composer.json`.
- Those protections are the server's. They do not limit what else your coding agent can read.

The kit checks all this in `tests/Feature/DevToolsMcpTest.php`, run by `composer test`.
