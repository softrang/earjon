<?php

declare(strict_types=1);

namespace Earjon\Http;

use Earjon\Application\ErrorLogLogger;
use Earjon\Application\LoggerInterface;
use Closure;
use Throwable;

final class ExceptionHandler
{
    private readonly Closure $logger;

    /**
     * @param null|callable(Throwable): void|LoggerInterface $logger
     */
    public function __construct(callable|LoggerInterface|null $logger = null)
    {
        if ($logger === null) {
            $logger = new ErrorLogLogger();
        }
        $this->logger = $logger instanceof LoggerInterface
            ? static function (Throwable $exception) use ($logger): void {
                $logger->log($exception);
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
