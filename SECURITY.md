# Security policy

## Supported versions

| Version | Supported |
|---|---|
| 0.2.x | Yes |
| 0.1.x | No: move to 0.2 |

A fix reaches new projects through a new release. A project already created is an independent copy: update its
libraries with Composer and compare its own files with the release notes.

## Reporting

Report vulnerabilities privately through the repository's security advisories:
https://github.com/gouveatech/starter-kit-web/security/advisories/new

Do not open public issues for security problems. Include a minimal reproduction with synthetic data and the impact
you observed.

## Scope

The kit covers its own files. Report problems in a GouveaTech library in the repository of that library. Account
security is described in [docs/SECURITY-ACCOUNTS.md](docs/SECURITY-ACCOUNTS.md) and the
[threat model](docs/THREAT-MODEL.md) says what is left to the application.
