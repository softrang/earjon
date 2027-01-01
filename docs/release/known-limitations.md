# Known limitations

Findings below describe the audited checkout as of 2026-12-16. Statuses use the definitions in the [final audit](final-audit.md).

## Build and distribution

- **PASS (local) — JavaScript production build:** `npm run build` uses esbuild as a development-only dependency and emits a minified browser-targeted native ESM bundle with an external source map. The generated artifact is framework engine code, not an app-specific entry point. Fingerprinting is not implemented.
- **WARNING — Unreleased package identity:** The selected Composer name is `earjon/earjon`; Composer infers `1.0.0` without Git metadata, which is not a release tag. The generated scaffold depends on `earjon/earjon:^1.0`. A local temporary VCS-branch consumer install passed, but actual GitHub/Packagist installation is not verified; Packagist vendor registration and a compatible stable release remain pending.
- **WARNING — Separate JavaScript package metadata:** `package.json` uses version `0.1.0` and `private: true`; it is a local test manifest, not an npm release package.
- **NOT VERIFIED — Hosted CI:** The workflow includes Node 20 tests/build and PHP 8.4/8.5 database service jobs, but no GitHub-hosted run or clean Git checkout was available.

## Runtime and integration

- **PASS — PHP runtime matrix:** PHP 8.4.28 previously passed 91 tests / 329 assertions and PHP 8.5.13 currently passes 91 / 330 with two database skips. PHP 8.4 was not available for a rerun after final package-name updates.
- **PASS — JavaScript unit tests:** Node.js 20.20.2 passes all 11 tests; 23 JavaScript files pass syntax checks.
- **NOT VERIFIED — Database servers:** SQLite is exercised end to end. Environment-configured MySQL/PostgreSQL test cases and CI services are present, but neither configured server test has actually run in this session. CI uses MySQL 8.4 and PostgreSQL 17 containers.
- **WARNING — Basic ORM scope:** The ORM provides active-record persistence, fillable attributes, basic `hasMany`/`belongsTo`, pagination, timestamps, and soft deletes. It is not a feature-complete ORM.
- **WARNING — In-memory infrastructure:** The bundled queue is process-local, non-durable, and has no retry mechanism. The bundled rate-limit store is process-local and is not shared across workers.
- **WARNING — Adapter coverage:** Bundled storage is local filesystem only; authentication requires application-supplied user/provider implementations. No durable queue or distributed rate-limit backend is included.
- **WARNING — Mail foundations require integration verification:** Mail message, attachment, array transport, and SMTP transport classes exist. Real SMTP delivery and hosted mail-provider integration remain unverified.

## Configuration and deployment

- **PASS (local) — Generated `.env` loading:** The generated bootstrap loads optional `.env` files using a dependency-free parser. Process variables take precedence; the parser does not perform interpolation or escape processing. This is intentionally a small environment-file loader, not a complete configuration manager.
- **WARNING — Development server only:** `earjon serve` uses PHP's built-in development server. Production requires a separately configured web server and PHP runtime.
- **WARNING — Deployment still requires server policy:** The generated front controller returns generic exception response text and logs details to PHP's error log. Production must disable `display_errors`, protect/rotate logs, configure HTTPS and trusted proxies, and explicitly compose security middleware.
- **WARNING — Deployment guide depth:** The README identifies `public/` as the document root and warns against using the development server in production. It does not provide complete Apache/Nginx/PHP-FPM configuration, TLS, logging/rotation, secrets, process supervision, health checks, or database migration/rollback runbooks.
- **WARNING — Security defaults require composition:** Security/authentication middleware is not globally enabled. Applications must explicitly register and configure it, trusted proxy handling, session settings, CSRF, authorization, CORS, and shared rate-limit storage.
- **NOT VERIFIED — Independent review:** Static source checks and unit tests are not an independent security audit or production penetration test.

## Assurance and support

- **NOT VERIFIED — Independent security review:** The audit performed targeted static inspection and ran the existing tests. No independent code audit, penetration test, or production configuration review was performed.
- **WARNING — Security response policy:** `SECURITY.md` gives a private-reporting direction but no direct contact address, supported-release matrix, or response-time commitment.
- **NOT VERIFIED — Historical migration and clean diff:** The directory is not a Git repository; historical Softrang migration, changed-file provenance, tracked-file cleanliness, remotes, and tags could not be checked.
- **WARNING — Third-party dependency audit:** The application framework source was reviewed; vendored dependencies were not independently audited as part of this task.
