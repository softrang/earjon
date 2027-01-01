# EARJON Phase 11 Verification Plan

## Purpose

Phase 11 verifies cross-platform integration and release readiness. It is an evidence-gathering phase, not a publication phase. EARJON remains unreleased and **NOT READY** until the release gates below pass.

## Current environment baseline

- Host: Windows CMD and Windows PowerShell are available.
- PHP: 8.5.13 CLI is available.
- Composer: 2.11.4 is available.
- PHP PDO drivers: `pdo_mysql` and `pdo_sqlite`; `pdo_pgsql` is not loaded.
- Docker: not found on `PATH`.
- Node.js/npm: not found on `PATH`.
- MySQL/PSQL/SQLite command-line tools: not found on `PATH`.
- Chrome/Edge/Firefox executables: not found on `PATH`.
- Configured `EARJON_TEST_*` environment variables: none found.
- SMTP test variables: none found.
- GitHub Actions workflow exists, but no hosted run has been verified.
- Linux and macOS are not available as local native hosts for this phase.

## Verification matrix

| Area | Local executable check | External/hosted gate | Stop condition |
| --- | --- | --- | --- |
| JavaScript | PHP-independent source review; Node unavailable | Node 20 tests, syntax, build, browser fixtures | Node/browser runtime required |
| SQLite | PHPUnit integration and unit suite | Real file-backed SQLite plus app bootstrap | Failures require code fix |
| MySQL | Local PDO driver exists, but no service/CLI | Real MySQL 8.4 service or hosted CI | No substitute service |
| PostgreSQL | PDO/CLI unavailable locally | Real PostgreSQL 17 service or hosted CI | No mock substitute |
| SMTP | Syntax/unit transport review | Real SMTP server, text/HTML/attachment delivery | Credentials remain outside source/logs |
| CI/CD | Static workflow review | Hosted green run | No green hosted evidence |
| Windows | PHP/Composer/CLI checks, CMD/PowerShell probes | Native Windows matrix | Failures require fix |
| Linux/macOS | Not locally native | GitHub-hosted Linux/macOS jobs | No hosted evidence |
| Security | Existing PHP/JS security tests and static review | Independent security review and deployment test | Blocker until evidence exists |
| Performance | Existing informational benchmarks | Repeatable thresholds and environment data | No production threshold claim |
| Composer | Clean temporary local consumer install | Hosted VCS/Packagist install | No release until hosted install works |

## Execution order

### Gate 1 — Reproducible baseline

1. Run `composer validate --no-check-publish`.
2. Run `composer dump-autoload`.
3. Run `composer test:unit`.
4. Run `composer test:integration`.
5. Run `composer test`.
6. Run PHP syntax checks for `core`, `bin`, `tests`, and `benchmarks`.
7. Record exact runtime versions and pass/skip/fail counts.

No test expectation changes are permitted to make a failing test pass.

### Gate 2 — JavaScript runtime

1. Supply Node.js 20 or newer on `PATH`.
2. Run `npm ci`.
3. Run `node --check` over `js`, `tests`, and `scripts`.
4. Run `npm test`.
5. Run `npm run build`.
6. Verify `package.json` exports, `js/core/index.js`, and `dist/earjon.js`.
7. Run browser fixture pages in a supported browser.
8. Verify component lifecycle, reactivity, routing guards, lazy loading, SSR/CSR, hydration mismatch fallback, refs, and event behavior.
9. Document browser, engine, Node, npm, and esbuild versions.

### Gate 3 — Database integration

1. Verify SQLite through `EARJON_TEST_SQLITE_DATABASE` and file-backed SQLite when possible.
2. For MySQL, start an isolated real MySQL 8.4-compatible service and set:
   - `EARJON_TEST_MYSQL_DATABASE`
   - `EARJON_TEST_MYSQL_HOST`
   - `EARJON_TEST_MYSQL_PORT`
   - `EARJON_TEST_MYSQL_USERNAME`
   - `EARJON_TEST_MYSQL_PASSWORD`
3. For PostgreSQL, start an isolated real PostgreSQL 17-compatible service, install `pdo_pgsql`, and set:
   - `EARJON_TEST_POSTGRES_DATABASE`
   - `EARJON_TEST_POSTGRES_HOST`
   - `EARJON_TEST_POSTGRES_PORT`
   - `EARJON_TEST_POSTGRES_USERNAME`
   - `EARJON_TEST_POSTGRES_PASSWORD`
4. Run full integration tests against each engine.
5. Add coverage for CRUD, query binding, ORM relationships, transactions/savepoints, migrations, rollback, seeders, pagination, and cleanup.
6. Stop and record a failure if an integration test depends on mocks or synthetic SQL only.

### Gate 4 — SMTP

1. Use an isolated test SMTP service or approved test mailbox.
2. Pass credentials through environment variables or a secret store only.
3. Test connection, EHLO/STARTTLS, AUTH, text-only, HTML-only, multipart text/HTML, attachments, and server rejection.
4. Never commit credentials or print complete SMTP responses containing secrets.
5. If queued mail is implemented later, test retry/failure behavior separately.
6. Mark actual delivery as unavailable if no external SMTP endpoint is reachable.

### Gate 5 — CI/CD

1. Add or retain Linux PHP 8.4 and 8.5 jobs.
2. Add Composer validation, autoload generation, PHPUnit, PHP syntax, and integration jobs.
3. Add Node 20 syntax, tests, build, and browser-capable checks where feasible.
4. Add MySQL/PostgreSQL service containers and PDO drivers.
5. Add static analysis only after it is configured; do not treat optional tools as passing by omission.
6. Require a green hosted run before hosted-CI evidence exists.
7. Record exact workflow run URL, commit SHA, PHP/Node/database versions, and result.

### Gate 6 — Cross-platform compatibility

Windows:

1. Run `php bin/earjon list`.
2. Run safe generators in temporary directories.
3. Run project generation and bootstrap smoke tests.
4. Test `serve` input validation without requiring it to remain running.
5. Verify backslashes, drive-letter paths, reserved names, symlinks, and local filesystem confinement.

Linux/macOS:

1. Run the same CLI and project-generation smoke tests in hosted runners.
2. Verify POSIX paths, executables, Composer binaries, and development-server behavior.
3. Verify shell behavior and process argument-array execution.

Do not report the three platforms as verified unless each has executed evidence.

### Gate 7 — Security and performance

Security:

1. Re-run authentication, authorization, CSRF, XSS/template, SQL binding, uploads, sessions, rate limit, headers, CORS, trusted proxy, and token tests.
2. Run dependency and static-analysis checks if configured.
3. Perform an independent security review and production configuration test.
4. Document findings by severity and require Critical/High closure.

Performance:

1. Run route and event benchmarks with runtime/environment metadata.
2. Capture frontend bundle size and browser rendering smoke timings.
3. Profile query counts for repeated and N+1 patterns.
4. Measure memory and queue behavior in bounded test processes.
5. Do not report performance targets as passed without recorded thresholds.

### Gate 8 — Composer distribution

1. Build an archive or local VCS fixture.
2. Create a separate temporary consumer directory.
3. Install the package through Composer without `vendor/` or repository-local paths leaking into the result.
4. Verify PSR-4 autoloading.
5. Verify `earjon` binary resolution.
6. Run `earjon list` and project generation.
7. Boot a generated project with SQLite.
8. Verify archive boundaries exclude tests, benchmarks, dependencies, local env files, caches, logs, and databases.
9. Separately verify an actual GitHub VCS install and Packagist install only after publication infrastructure exists.

## Release blockers that remain known at the start

- Node.js/npm are unavailable locally.
- PostgreSQL PDO/CLI/service are unavailable locally.
- Docker is unavailable locally.
- MySQL integration has a local PDO driver but no verified service.
- No SMTP test endpoint or credentials are available.
- No browser executable was found locally.
- No hosted CI run or Linux/macOS evidence is available.
- No real GitHub VCS or Packagist installation evidence is available.
- No independent security review or production deployment evidence is available.

## Required Phase 11 report

At completion, create `docs/release/phase-11-report.md` with:

- Completed tasks.
- Verified environments.
- Tests executed.
- Tests passed.
- Tests failed.
- Tests skipped.
- Known limitations.
- Remaining release blockers.
- Explicit non-production-release disposition.
