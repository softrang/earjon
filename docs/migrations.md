# Migrations

Migrations implement `Earjon\Database\Migration\MigrationInterface`.

```php
use Earjon\Database\ConnectionInterface;
use Earjon\Database\Migration\MigrationInterface;
use Earjon\Database\Schema\SchemaBuilder;

return new class implements MigrationInterface
{
    public function up(ConnectionInterface $connection): void
    {
        (new SchemaBuilder($connection))->createTable('users', function ($table): void {
            $table->id();
            $table->string('name');
        });
    }

    public function down(ConnectionInterface $connection): void
    {
        (new SchemaBuilder($connection))->dropTable('users');
    }
};
```

CLI commands:

```bash
php bin/earjon migrate
php bin/earjon migrate:status
php bin/earjon migrate:rollback
php bin/earjon migrate:rollback --steps=2
```

The migration runner creates its repository table, records batch/sequence values, and wraps migration work in transactions. Native database behavior must be exercised against real MySQL/PostgreSQL services before release claims.
