<?php

declare(strict_types=1);

namespace Earjon\Debug;

final readonly class RequestProfile
{
    public function __construct(
        public string $method,
        public string $path,
        public int $statusCode,
        public float $durationMilliseconds,
        public array $headers = [],
        public array $query = []
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'method' => $this->method,
            'path' => $this->path,
            'status_code' => $this->statusCode,
            'duration_ms' => $this->durationMilliseconds,
            'headers' => $this->headers,
            'query' => $this->query,
        ];
    }
}
