<?php

declare(strict_types=1);

namespace Earjon\Database;

final class QueryProfiler
{
    /** @var list<QueryExecuted> */
    private array $queries = [];

    /** @var array<string, int> */
    private array $sqlCounts = [];

    public function __construct(private readonly ConnectionInterface $connection)
    {
        $this->connection->listen(function (QueryExecuted $query): void {
            $this->queries[] = $query;
            $normalized = preg_replace('/\s+/', ' ', trim($query->sql)) ?? $query->sql;
            $this->sqlCounts[$normalized] = ($this->sqlCounts[$normalized] ?? 0) + 1;
        });
    }

    /** @return list<QueryExecuted> */
    public function queries(): array
    {
        return $this->queries;
    }

    /** @return list<QueryExecuted> */
    public function slowQueries(): array
    {
        return array_values(array_filter(
            $this->queries,
            static fn (QueryExecuted $query): bool => $query->slow
        ));
    }

    /** @return array<string, int> */
    public function repeatedQueries(int $minimumCount = 2): array
    {
        if ($minimumCount < 2) {
            throw new \InvalidArgumentException('Repeated-query detection requires a minimum count of at least 2.');
        }

        return array_filter(
            $this->sqlCounts,
            static fn (int $count): bool => $count >= $minimumCount
        );
    }

    /** @return array<string, int> */
    public function potentialNPlusOneQueries(int $minimumCount = 2): array
    {
        return $this->repeatedQueries($minimumCount);
    }

    public function clear(): void
    {
        $this->queries = [];
        $this->sqlCounts = [];
    }
}
