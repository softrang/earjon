# Production readiness

**Current verdict: NOT READY.** Local build, PHP 8.4/8.5, and generated-app exception/environment checks pass, but native MySQL/PostgreSQL and hosted CI remain unverified, and production operation/security/release provenance are not established. This document is a deployment-readiness record, not a claim of production suitability.

## Acceptance status

| Acceptance area | Status | Required evidence or remaining work |
| --- | --- | --- |
| PHP 8.4 runtime tests | PASS (prior run) | PHP 8.4.28 previously passed 91 tests / 329 assertions; 2 expected skips for unavailable local MySQL/PostgreSQL configuration. PHP 8.4 was not available for a rerun after final package-name updates. |
| PHP 8.5 runtime tests | PASS | PHP 8.5.13 current run: 91 tests / 330 assertions; 2 expected skips for unavailable local MySQL/PostgreSQL configuration. |
| JavaScript test/runtime checks | PASS | Node.js 20.20.2 tests and syntax checks pass; source and built-bundle browser fixtures were exercised. |
| JavaScript production build | PASS (local) | `npm run build` emits minified native ESM and an external source map. |
| Generated application exception handling | PASS (local) | Generic client response and detailed server logging are tested, including logger failure propagation. |
| Generated environment loading | PASS (local) | `.env` parsing, precedence, SQLite bootstrap, optional file and malformed input are tested. |
| SSR/CSR/hydration | PASS | Browser checks passed for SSR, CSR, hydration, mismatch fallback, and PHP-generated SSR hydration. |
| SQLite | PASS | Native SQLite connection and ORM/migration-related tests pass. |
| MySQL/PostgreSQL | NOT VERIFIED | CI services and PDO drivers are configured; actual integration run against the service containers is still required. |
| Source-level security controls | WARNING | Prepared statements, identifier validation, password hashing, CSRF/session controls, and safe rendering mechanisms are present. Middleware is opt-in and this was not an independent security assessment. |
| Durable/multi-worker services | WARNING | Replace or externally provide durable queue and shared rate-limit adapters before relying on them across workers. |
| CI | NOT VERIFIED | Workflow contains PHP 8.4/8.5, service-backed database tests, and Node 20 tests/build; obtain a successful hosted Actions run from a real Git repository. |
| Package archive | PASS | Current 143-entry Composer archive passed required-file and exclusion checks; this does not verify installation from the intended public package repository. |
| GitHub VCS / Packagist installation | NOT VERIFIED | The `earjon/earjon:dev-main` local development-branch Composer consumer and generated scaffold passed. No actual GitHub remote or Packagist listing is available; confirm vendor registration and test hosted installs. |
| Version and provenance | NOT VERIFIED | No Git repository, remote, or release tag is available. Composer's inferred `1.0.0` is not a release. |
| Production deployment | NOT VERIFIED | No real web-server/PHP-FPM deployment was configured or exercised. |

## Deployment constraints to resolve

1. **Web server:** `earjon serve` is for development only. Production must serve only the generated app's `public/` directory and forward application routes to `public/index.php`. Configure and test the selected Apache or Nginx plus PHP-FPM setup; do not expose project source, `vendor/`, storage, or database files.
2. **Errors and logs:** Generated front controllers return generic error responses and log detailed exceptions to PHP's error log. Configure `display_errors=Off`, protected logs, and rotation/retention; logger failures are surfaced and require server-side monitoring.
3. **Configuration and secrets:** Generated bootstrap reads optional `.env` and configures its database connection from `DB_CONNECTION`, `DB_DATABASE`, `DB_HOST`, `DB_PORT`, `DB_USERNAME`, and `DB_PASSWORD`. Existing process variables take precedence. Keep credentials out of source control and use a deployment secret manager or protected environment.
4. **Security composition:** Register authentication, authorization, CSRF, security headers, and rate limiting deliberately. Configure HTTPS-only cookies, trusted proxy identity, narrow CORS origins, and a shared rate-limit store where multiple workers are used.
5. **Database operations:** Back up production data and test forward/rollback migrations against the actual engine and version. Do not infer native MySQL/PostgreSQL support solely from generated SQL or SQLite-backed tests.
6. **Storage and background work:** Restrict writable paths and verify filesystem permissions. Do not use the in-memory queue or rate limiter for durable or multi-process production workloads.
7. **Observability and operations:** Define health checks, process supervision, resource limits, deployment rollback, and incident/security reporting before declaring a service operational. The mail subsystem is unavailable and has not been implemented or tested.

## Release gates

Before calling the framework production-ready, record evidence for:

- A repeatable Composer distribution archive and a consumer installation test using the eventual hosted package source.
- A green GitHub Actions run on PHP 8.4 and 8.5 plus Node.js 20 from a clean clone.
- Real database integration runs for every database engine advertised as supported.
- A generated-app install resolved against the actual Composer repository and intended version tag.
- An approved package namespace and maintainer-owned GitHub repository, followed by separate Git VCS and Packagist consumer installation tests.
- A deployment runbook for the chosen server/runtime and tested production configuration.
- An independent security review appropriate to the release, a reachable private reporting contact, and a documented support policy.

No package was published and no release tag was created during this audit. Do not remove these gates based only on the passing unit and browser tests.
