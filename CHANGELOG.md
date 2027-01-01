# Changelog

Notable changes to EARJON are documented here. The project is currently unreleased; no stable version has been published.

## Unreleased

- Added separate unit/integration Composer test scripts and testing documentation with explicit local, native-database, browser, and hosted-CI limitations.
- Added opt-in request/query/debug tooling, route metadata, OpenAPI 3.0.3 documentation generation, application exception debugging records, and reusable HTTP testing utilities.
- Added retryable in-memory queue metadata, failed jobs, cache tags and file locks, mail message/transport/SMTP foundations, event subscribers, and queued-listener contracts.
- Added migrate status/rollback commands, optimize command, service/provider/resource generators, console color/progress helpers, interactive input, detailed CLI documentation, and migration status reporting.
- Added synchronous frontend route guards, keyed top-level DOM reconciliation, TypeScript declarations, package export metadata, and frontend runtime/component documentation.
- Added login attempt protection, password-reset and email-verification tokens, remember-me login, bearer API tokens, role permissions, policies/gates, security events, and CSP nonce support.
- Added configuration repository, application termination hooks, and a logger contract for request exception handling.
- Added request cookies, uploaded-file objects, server parameters, client IP/protocol helpers, and trusted CIDR proxy resolution.
- Added response cookie objects with secure, HTTP-only, path, domain, and SameSite serialization.
- Added the PHP application lifecycle, dependency-injection container, HTTP request/response types, routing, middleware, MVC dispatch, and PHP view rendering.
- Added PDO database connections for SQLite, MySQL, and PostgreSQL, with query building, a basic ORM, migrations, seeders, transactions, and pagination.
- Added a native JavaScript ES-module engine for components, reactive state, rendering, routing, forms, HTTP communication, and hydration.
- Added server rendering modes and REST API response helpers.
- Added authentication and authorization adapters, CSRF and security middleware, validation, and upload validation.
- Added cache, event, queue, filesystem, plugin, CLI, and application scaffolding modules.
- Indexed static routes and cached event listener resolution; added regression tests and informational dispatch benchmarks.
- Added architecture, security-reporting, and release-readiness documentation plus automated PHP/JavaScript CI checks.
- Added Composer archive export rules to keep installed dependencies and local-only files out of framework distributions.
- Prepared Composer archive boundaries to retain runtime PHP/JavaScript assets while excluding tests, benchmarks, npm development files, build scripts, and local data.
- Selected `earjon/earjon` as the Composer package name; repository setup and Packagist publication remain pending maintainer action.
- Added GitHub contribution and publication checklists plus Composer package and installation verification reports. Package identity remains unreleased and subject to maintainer confirmation.
- Fixed array-index dependency tracking and made the API-client test independently awaitable by the Node test runner.

This list describes project capabilities and does not imply that every subsystem is enabled by default or production-ready without application-specific configuration. See the [README](README.md) and [architecture overview](docs/architecture.md).
