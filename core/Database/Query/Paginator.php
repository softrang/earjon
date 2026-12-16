<?php

declare(strict_types=1);

namespace Earjon\Database\Query;

use InvalidArgumentException;

final class Paginator
{
    /**
     * @param list<mixed> $items
     */
    public function __construct(
        private readonly array $items,
        private readonly int $total,
        private readonly int $currentPage,
        private readonly int $perPage
    ) {
        if ($total < 0 || $currentPage < 1 || $perPage < 1) {
            throw new InvalidArgumentException('Pagination totals and page values must be valid positive values.');
        }
    }

    /** @return list<mixed> */
    public function items(): array
    {
        return $this->items;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function totalPages(): int
    {
        return (int) ceil($this->total / $this->perPage);
    }

    public function hasMorePages(): bool
    {
        return $this->currentPage < $this->totalPages();
    }
}
