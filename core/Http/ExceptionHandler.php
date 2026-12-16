<?php

declare(strict_types=1);

namespace Earjon\Http;

use Closure;
use RuntimeException;
use Throwable;

final class ExceptionHandler
{
    private readonly Closure $logger;

    /** @param null|callable(Throwable): void $logger */
    public function __construct(?callable $logger = null)
    {
        $this->logger = $logger === null
            ? static function (Throwable $exception): void {
                if (!error_log((string) $exception)) {
                    throw new RuntimeException('The request exception could not be written to the PHP error log.', 0, $exception);
                }
            }
            : Closure::fromCallable($logger);
    }

    public function handle(Throwable $exception): Response
    {
        ($this->logger)($exception);

        $statusCode = $exception instanceof HttpException ? $exception->statusCode() : 500;
        $message = $statusCode >= 500 ? 'Internal Server Error' : 'The request could not be completed.';

        return Response::text($message, $statusCode);
    }
}
