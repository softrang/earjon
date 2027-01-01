# EARJON Phase 11 - Execution Round 3

## Disposition

EARJON remains **unreleased** and **NOT READY for production**.

This round used real local database services and real transport-failure behavior only where available. It did not simulate PostgreSQL or SMTP delivery.

## Service environment

- Host: Windows
- PHP: 8.5.13
- PDO drivers: `pdo_mysql`, `pdo_sqlite`
- PostgreSQL PDO: unavailable
- Docker: unavailable
- Database client binaries: unavailable
- SMTP variables and test endpoint: unavailable
- Real MySQL-compatible service: reachable

## Database availability

### SQLite

SQLite PDO was reachable and executed a file-backed database.

The integration suite passed:

- Tests: 3
- Assertions: 21
- Passed: 1
- Skipped: 2

The two skips were MySQL and PostgreSQL, while SQLite passed.

Direct file-backed SQLite verification also passed for:

- Create table
- Parameterized insert
- SQL string binding
- Count
- Table cleanup

### MariaDB/MySQL-compatible service

A real MariaDB-compatible server was reachable at `127.0.0.1:3306`.

Server version:

```text
10.11.19-MariaDB
```

This is **not evidence for MySQL 8.4**. It is evidence for MariaDB 10.11.19 compatibility through the PDO MySQL driver.

Real integration suite result:

- Tests: 3
- Assertions: 42
- Passed: 2
- Skipped: 1
- PostgreSQL skipped

Verified against MariaDB:

- Connection
- Parameterized insert
- SQL string binding
- Active-record hydration
- CRUD/update
- Pagination
- Soft-free record count
- `hasMany`/`belongsTo`
- Outer and nested transactions
- Nested savepoint rollback
- DDL migration
- Migration rollback
- Seeder insert
- Cleanup

The integration test uses only random `earjon_it_*` tables and cleans them after execution.

### PostgreSQL

PostgreSQL was not available:

- `pdo_pgsql` was not loaded.
- No PostgreSQL server was reachable or configured.
- No PostgreSQL client binary or Docker service was available.
- The PostgreSQL integration test remained skipped.

No PostgreSQL behavior is claimed as passed.

## SQLite regression

SQLite passed after the MySQL transaction fix.

The complete PHP suite after Round 3 changes passed:

- Tests: 113
- Assertions: 440
- Skipped: 2

The skipped tests remain MySQL and PostgreSQL under missing environment configurations.

## SMTP integration

No SMTP host, credentials, test mailbox, or test recipient was configured.

No real SMTP connection, TLS authentication, HTML delivery, text delivery, attachment delivery, or queued delivery was claimed.

Available transport-failure verification:

- A connection to `127.0.0.1:1` with TLS disabled failed through `RuntimeException`.
- The stream and send attempt exited cleanly.
- No credential or SMTP response secret was exposed.

This proves connection-failure handling only, not SMTP delivery.

## Mail and database security review

### SQL binding

The real MariaDB and SQLite runs passed parameterized insert and lookup tests using a SQL-injection-style string.

Table and column identifiers remain validated and dialect-quoted before SQL generation.

### SMTP

Confirmed bug fixed:

- Custom mail headers did not previously validate header names or line breaks.
- Mail subjects and custom header values could contain newline-based header injection.
- MIME output did not include a `From` header when a sender was supplied.

Fixes:

- Recipient and from addresses are validated.
- Subject and custom header values reject line breaks.
- Custom header names require valid RFC-style header-name characters.
- MIME output now includes `From` when configured.

A unit regression test covers subject and header line-break rejection.

### Credential handling

- No SMTP credentials were present in environment variables or source.
- No database password was added to source or logs.
- The real MariaDB probe used a local server with an empty test password.
- PHPUnit and probe output do not print credentials.

### Resource cleanup

- SMTP transport closes its stream in `finally`.
- MariaDB integration random tables are cleaned after each run.
- Migration repository rows are cleaned or rolled back for integration migration tests.

## Bugs fixed

### MariaDB implicit DDL commit

The real MariaDB integration discovered `PDO::commit()` being called after migration DDL had already caused an implicit transaction commit.

The framework now:

- Commits a top-level transaction only if PDO still reports an active transaction.
- Releases savepoints only if PDO still reports an active transaction.
- Avoids rollback/savepoint cleanup calls after implicit DDL commits.

This prevented a false migration error and supports MariaDB/MySQL DDL behavior more accurately.

### SMTP header injection

Mail subject/header validation and MIME `From` handling were corrected.

## Tests executed

```text
composer validate --no-check-publish
composer test
composer test:unit
EARJON_TEST_SQLITE_DATABASE=<temporary-file> composer test:integration
EARJON_TEST_MYSQL_DATABASE=mysql ... composer test:integration
php <direct PDO and SMTP probes>
```

## Test results

### Passed

- Composer validation.
- Full PHPUnit suite.
- Unit suite.
- File-backed SQLite integration.
- Real MariaDB 10.11.19 integration.
- MariaDB migration and rollback.
- MariaDB nested transaction/savepoint.
- MariaDB relationship and seeder coverage.
- MariaDB test-table cleanup.
- SMTP connection-failure cleanup.
- Mail subject/header injection regressions.

### Failed

No EARJON PHPUnit test failed in the final runs.

No real SMTP delivery failure count exists because no SMTP service was configured.

### Skipped

- PostgreSQL integration: no PDO/service.
- PostgreSQL test in MySQL environment: skipped.
- External MySQL 8.4: MariaDB-compatible local service was not MySQL 8.4.

## Files modified

- `core/Database/Connection.php`
- `tests/Integration/DatabaseDriverIntegrationTest.php`
- `core/Mail/MailMessage.php`
- `core/Mail/SmtpTransport.php`
- `tests/Unit/InfrastructureTest.php`
- `docs/release/phase-11-execution-round-3.md`

## Remaining blockers

1. Real MySQL 8.4 server verification.
2. Real PostgreSQL 17 server and `pdo_pgsql`.
3. Docker or native database services for isolated cross-engine CI.
4. Real SMTP host and test recipient.
5. SMTP TLS/authentication/HTML/text/attachment delivery evidence.
6. Queue-based mail delivery; no mail queue integration exists.
7. MySQL/PostgreSQL-specific migration matrix beyond MariaDB/SQLite.
8. Independent security review.
9. Production credential, log, TLS, and deployment verification.

## Final disposition

SQLite and MariaDB-compatible real database integration were verified locally.

PostgreSQL and MySQL 8.4 are not verified.

SMTP delivery is not verified.

EARJON remains unreleased and NOT READY for production.
