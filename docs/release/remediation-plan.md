# Release blocker remediation plan

This plan follows the remaining findings in the [final audit](final-audit.md). Work is ordered by release impact and dependency; each item must pass its stated checks before the next item is considered complete. No package version change, publication, or release tag is part of this plan.

## P0 — Add a native-ESM production asset build — PASS (local)

- Add esbuild as a development-only dependency; do not add a browser/runtime dependency.
- Keep `js/core/` as the supported source-module API and emit a bundled, minified ESM distribution asset plus source map under `dist/`.
- Add `npm run build`, document the output and how applications serve it, and run source-based browser fixtures after the build.
- Acceptance: lockfile-based install, JavaScript tests, syntax checks, build output/import smoke test, and SSR/CSR/hydration/API browser fixtures all pass.

## P1 — Add environment-configured database integration tests — PARTIAL

- Keep the existing SQLite unit/integration coverage.
- Add opt-in PHPUnit integration cases configured only by `EARJON_TEST_MYSQL_*` and `EARJON_TEST_POSTGRES_*` environment values. Exercise schema creation, parameterized CRUD, ORM persistence, transactions, and cleanup.
- Add isolated MySQL and PostgreSQL services to GitHub Actions and set test configuration from the service environment. Do not put real credentials in the repository. **Configured** with ephemeral, credential-free service containers; PHP 8.4/8.5 jobs install all three PDO drivers.
- The SQLite case passes locally; MySQL/PostgreSQL cases skip locally because no usable test credentials/server configuration is available. **Acceptance still requires an actual successful run against both service instances.** Hosted Actions has not been run.

## P2 — Add safe production exception handling — PASS (local)

- Introduce one reusable request exception handler at the front-controller boundary.
- Return generic production error bodies and appropriate status codes; log exception class, message, and trace server-side without returning them to the client.
- Keep logging injectable for tests and route the default implementation to PHP's server error log.
- Add tests for generic exceptions, HTTP exceptions, response redaction, and logging.

## P3 — Load `.env` for generated applications — PASS (local)

- Implemented a dependency-free environment-file loader with explicit parsing rules and process-environment precedence.
- Generated bootstrap loads `<project>/.env` after Composer autoloading; `.env` remains ignored and `.env.example` contains non-secret defaults.
- Generated DB configuration consumes the database environment variables. Parser, precedence, optional-file, malformed-input, and SQLite bootstrap behavior pass locally.

## P4 — Make infrastructure readiness explicit — WARNING (no bundled durable adapters)

- Preserve `QueueInterface` and `RateLimitStoreInterface`.
- Retain the current interface and document a shared-store requirement. No database-backed rate-limit adapter was added: atomic cross-driver behavior cannot be validated locally for all advertised PDO engines.
- Do not persist arbitrary `JobInterface` objects using PHP serialization. The interface contains live objects and has no safe durable payload/handler contract. Keep `InMemoryQueue` as a development adapter and document external `QueueInterface` adapters for durable workloads.
- Existing real-driver database integration coverage is configured, but hosted database service execution is still required. Distinguish process-local adapters from any external production implementation.

## P5 — Extend CI to cover the release checks — CONFIGURED (hosted run NOT VERIFIED)

- Added dependency installation, syntax checks, JavaScript tests, and the production build to the Node.js 20 job.
- Added MySQL/PostgreSQL PDO extensions and service-backed database tests to the PHP 8.4/8.5 jobs.
- Workflow changes are statically reviewed; report the workflow as NOT VERIFIED until an actual hosted run is available.

## P6 — Update security and deployment documentation

- Document server configuration boundaries, production error/logging behavior, secret loading, trusted-proxy requirements, and infrastructure adapter status.
- State that mail transport foundations exist while real SMTP delivery remains adapter/service integration work; do not claim external delivery has passed.
- Update all three release reports from observed test and deployment evidence; retain a NOT READY verdict while any critical item remains unverified.
