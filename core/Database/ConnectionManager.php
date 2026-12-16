<?php

declare(strict_types=1);

namespace Earjon\Database;

use Earjon\Database\Driver\DriverInterface;
use Earjon\Database\Driver\MySqlDriver;
use Earjon\Database\Driver\PostgreSqlDriver;
use Earjon\Database\Driver\SqliteDriver;
use InvalidArgumentException;
use PDO;
use RuntimeException;

final class ConnectionManager
{
    /** @var array<string, array<string, mixed>> */
    private array $configurations;

    /** @var array<string, ConnectionInterface> */
    private array $connections = [];

    /**
     * @param array<string, array<string, mixed>> $configurations
     */
    public function __construct(
        array $configurations = [],
        private ?string $defaultConnection = null
    ) {
        $this->configurations = $configurations;
    }

    /** @param array<string, mixed> $configuration */
    public function add(string $name, array $configuration): void
    {
        if ($name === '') {
            throw new InvalidArgumentException('Connection names must not be empty.');
        }

        $this->configurations[$name] = $configuration;
        unset($this->connections[$name]);
        $this->defaultConnection ??= $name;
    }

    public function setDefault(string $name): void
    {
        if (!array_key_exists($name, $this->configurations)) {
            throw new InvalidArgumentException(sprintf('Database connection "%s" is not configured.', $name));
        }

        $this->defaultConnection = $name;
    }

    public function connection(?string $name = null): ConnectionInterface
    {
        $name ??= $this->defaultConnection ?? array_key_first($this->configurations);
        if ($name === null || !array_key_exists($name, $this->configurations)) {
            throw new RuntimeException(sprintf(
                'Database connection "%s" is not configured.',
                $name ?? '(default)'
            ));
        }

        if (!isset($this->connections[$name])) {
            $configuration = $this->configurations[$name];
            $driver = $this->makeDriver($configuration['driver'] ?? '');
            $pdo = new PDO(
                $this->makeDsn($configuration, $driver),
                $configuration['username'] ?? null,
                $configuration['password'] ?? null,
                $configuration['options'] ?? []
            );
            $this->connections[$name] = new Connection($pdo, $driver);
        }

        return $this->connections[$name];
    }

    /** @param array<string, mixed> $configuration */
    private function makeDsn(array $configuration, DriverInterface $driver): string
    {
        $database = $configuration['database'] ?? null;
        if (!is_string($database) || $database === '') {
            throw new InvalidArgumentException('A non-empty database name or SQLite path is required.');
        }

        if ($driver->name() === 'sqlite') {
            return 'sqlite:' . $database;
        }

        $host = $configuration['host'] ?? '127.0.0.1';
        if (!is_string($host) || preg_match('/^[A-Za-z0-9._:-]+$/D', $host) !== 1) {
            throw new InvalidArgumentException('The database host contains invalid characters.');
        }
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $database) !== 1) {
            throw new InvalidArgumentException('The database name contains invalid characters.');
        }

        $port = $configuration['port'] ?? ($driver->name() === 'mysql' ? 3306 : 5432);
        if (!is_int($port) || $port < 1 || $port > 65535) {
            throw new InvalidArgumentException('The database port must be between 1 and 65535.');
        }

        if ($driver->name() === 'mysql') {
            $charset = $configuration['charset'] ?? 'utf8mb4';
            if (!is_string($charset) || preg_match('/^[A-Za-z0-9_]+$/D', $charset) !== 1) {
                throw new InvalidArgumentException('The database charset is invalid.');
            }

            return sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $host,
                $port,
                $database,
                $charset
            );
        }

        return sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database);
    }

    private function makeDriver(mixed $name): DriverInterface
    {
        return match (strtolower((string) $name)) {
            'sqlite' => new SqliteDriver(),
            'mysql' => new MySqlDriver(),
            'pgsql', 'postgres', 'postgresql' => new PostgreSqlDriver(),
            default => throw new InvalidArgumentException(sprintf('Unsupported database driver "%s".', $name)),
        };
    }
}
