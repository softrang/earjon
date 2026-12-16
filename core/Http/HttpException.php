<?php

declare(strict_types=1);

namespace Earjon\Http;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

class HttpException extends RuntimeException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly string $errorCode = 'http_error',
        private readonly array $details = [],
        ?Throwable $previous = null
    ) {
        if ($statusCode < 400 || $statusCode > 599) {
            throw new InvalidArgumentException('HTTP exceptions must use an error status between 400 and 599.');
        }
        if (preg_match('/^[a-z][a-z0-9_-]*$/D', $errorCode) !== 1) {
            throw new InvalidArgumentException('HTTP exception codes must be lowercase identifiers.');
        }

        parent::__construct($message, 0, $previous);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return $this->details;
    }
}
