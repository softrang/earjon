<?php

declare(strict_types=1);

namespace Earjon\Application;

use RuntimeException;
use Throwable;

final class ErrorLogLogger implements LoggerInterface
{
    public function log(Throwable $exception): void
    {
        if (!error_log((string) $exception)) {
            throw new RuntimeException(
                'The request exception could not be written to the PHP error log.',
                0,
                $exception
            );
        }
    }
}
