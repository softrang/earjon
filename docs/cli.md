# CLI

EARJON CLI commands are registered through `ConsoleKernel` and are available through `php bin/earjon`.

## Project and application

```bash
php bin/earjon new <directory>
php bin/earjon serve --host=127.0.0.1 --port=8000
php bin/earjon route:list
php bin/earjon cache:clear
php bin/earjon optimize
php bin/earjon test
```

`serve` is development-only. Production deployments must use a separate web server and PHP-FPM or equivalent runtime.

## Generators

```bash
php bin/earjon make:controller Admin/UsersController
php bin/earjon make:model Admin/User
php bin/earjon make:migration create_users_table
php bin/earjon make:middleware Auth/RequireUser
php bin/earjon make:service Billing/InvoiceService
php bin/earjon make:provider Billing/BillingProvider
php bin/earjon make:resource UserResource
php bin/earjon make:plugin ReportingPlugin
php bin/earjon make:component Admin/Counter
```

Generators validate names and refuse to overwrite existing files.

## Migrations

```bash
php bin/earjon migrate
php bin/earjon migrate:status
php bin/earjon migrate:rollback
php bin/earjon migrate:rollback --steps=2
```

`migrate:status` reports pending migrations, applied batches, and migrations missing from the project migration directory.

## Output and interactivity

`StreamOutput` supports plain text, optional ANSI colors, success/error messages, and progress updates. `ConsoleInput` supports prompts and yes/no confirmation. Commands remain non-interactive when redirected or script-driven.
