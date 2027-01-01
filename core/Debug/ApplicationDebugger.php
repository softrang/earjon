<?php

declare(strict_types=1);

namespace Earjon\Debug;

use Throwable;

final class ApplicationDebugger
{
    /** @var list<array<string, mixed>> */
    private array $exceptions = [];

    public function record(Throwable $exception, array $context = []): array
    {
        $record = [
            'class' => $exception::class,
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $exception->getTrace(),
            'context' => $context,
        ];
        $this->exceptions[] = $record;

        return $record;
    }

    /** @return list<array<string, mixed>> */
    public function exceptions(): array
    {
        return $this->exceptions;
    }

    public function clear(): void
    {
        $this->exceptions = [];
    }
}
