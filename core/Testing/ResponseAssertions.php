<?php

declare(strict_types=1);

namespace Earjon\Testing;

use Earjon\Http\Response;
use InvalidArgumentException;

final class ResponseAssertions
{
    public static function assertStatus(Response $response, int $status): void
    {
        if ($response->statusCode() !== $status) {
            throw new InvalidArgumentException(sprintf(
                'Expected HTTP status %d, received %d.',
                $status,
                $response->statusCode()
            ));
        }
    }

    public static function assertHeader(Response $response, string $name, string $value): void
    {
        if ($response->header($name) !== $value) {
            throw new InvalidArgumentException(sprintf(
                'Expected header "%s" to equal "%s".',
                $name,
                $value
            ));
        }
    }

    public static function assertJson(Response $response, array $expected): void
    {
        $actual = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        if ($actual !== $expected) {
            throw new InvalidArgumentException('The response JSON did not match the expected value.');
        }
    }
}
