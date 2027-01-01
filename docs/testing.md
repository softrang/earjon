# Testing

## PHP tests

Install dependencies and run the complete suite:

```bash
composer install --no-interaction
composer test
```

Run unit and integration suites separately:

```bash
composer test:unit
composer test:integration
```

Native MySQL/PostgreSQL integration tests are skipped unless their `EARJON_TEST_*` environment variables are configured. SQLite integration is always exercised with the suite.

## JavaScript tests

JavaScript tests require Node.js 20 or newer:

```bash
npm ci
npm test
npm run build
```

The browser fixture files under `tests/browser/` are manual integration checks. They require a browser serving the EARJON project and are not substitutes for `npm test`.

## Syntax and quality checks

```bash
composer validate --no-check-publish
composer dump-autoload

find core bin tests benchmarks -type f -name '*.php' -print0 | xargs -0 -n1 php -l
find js tests scripts -type f -name '*.js' -print0 | xargs -0 -n1 node --check
```

PowerShell and Windows runners should execute the PHP syntax loop using `Get-ChildItem` and `php -l` instead of Unix `find`.

## CI evidence

The hosted CI workflow runs the PHP suite on PHP 8.4 and 8.5, configures MySQL/PostgreSQL services, and runs JavaScript tests and build checks on Node 20.

A local passing PHP suite must not be reported as native database, hosted CI, browser, or independent security evidence.
