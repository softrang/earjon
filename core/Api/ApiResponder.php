<?php

declare(strict_types=1);

namespace Earjon\Api;

use Earjon\Database\Query\Paginator;
use Earjon\Http\HttpException;
use Earjon\Http\Response;
use InvalidArgumentException;
use JsonException;

final class ApiResponder
{
    /**
     * @param array<string, mixed> $meta
     * @param array<string, string> $headers
     * @throws JsonException
     */
    public function success(mixed $data, int $statusCode = 200, array $meta = [], array $headers = []): Response
    {
        return $this->json([
            'data' => $data,
            'meta' => $this->object($meta, 'meta'),
        ], $statusCode, $headers);
    }

    /**
     * @param array<string, mixed> $meta
     * @throws JsonException
     */
    public function created(mixed $data, ?string $location = null, array $meta = []): Response
    {
        $headers = $location === null ? [] : ['Location' => $location];

        return $this->success($data, 201, $meta, $headers);
    }

    /** @param array<string, mixed> $meta
     *  @throws JsonException
     */
    public function paginated(Paginator $paginator, array $meta = []): Response
    {
        $meta['pagination'] = [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'total_pages' => $paginator->totalPages(),
            'has_more_pages' => $paginator->hasMorePages(),
        ];

        return $this->success($paginator->items(), 200, $meta);
    }

    /** @param array<string, string> $headers */
    public function noContent(array $headers = []): Response
    {
        return new Response('', 204, $headers);
    }

    /**
     * @param array<string, mixed> $details
     * @param array<string, string> $headers
     * @throws JsonException
     */
    public function error(
        int $statusCode,
        string $code,
        string $message,
        array $details = [],
        array $headers = []
    ): Response {
        if ($statusCode < 400 || $statusCode > 599) {
            throw new InvalidArgumentException('API error responses must use an error status between 400 and 599.');
        }

        return $this->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $this->object($details, 'error details'),
            ],
        ], $statusCode, $headers);
    }

    /** @throws JsonException */
    public function fromException(HttpException $exception): Response
    {
        return $this->error(
            $exception->statusCode(),
            $exception->errorCode(),
            $exception->getMessage(),
            $exception->details()
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     * @throws JsonException
     */
    private function json(array $payload, int $statusCode, array $headers): Response
    {
        return Response::json($payload, $statusCode, $headers)
            ->withHeader('content-type', 'application/json; charset=UTF-8');
    }

    /** @param array<string, mixed> $value */
    private function object(array $value, string $name): object
    {
        foreach (array_keys($value) as $key) {
            if (!is_string($key)) {
                throw new InvalidArgumentException(sprintf('%s must use string keys.', ucfirst($name)));
            }
        }

        return (object) $value;
    }
}
