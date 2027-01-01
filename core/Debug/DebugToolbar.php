<?php

declare(strict_types=1);

namespace Earjon\Debug;

use Earjon\Database\QueryProfiler;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;

final class DebugToolbar implements MiddlewareInterface
{
    public function __construct(
        private readonly RequestProfiler $requests,
        private readonly ?QueryProfiler $queries = null
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $startedAt = hrtime(true);
        $response = $handler->handle($request);
        if (!str_starts_with(strtolower($response->header('content-type') ?? ''), 'text/html')) {
            return $response;
        }

        $payload = [
            'request' => [
                'method' => $request->method(),
                'path' => $request->path(),
                'duration_ms' => (hrtime(true) - $startedAt) / 1_000_000,
            ],
            'requests' => array_map(
                static fn (RequestProfile $profile): array => $profile->toArray(),
                $this->requests->all()
            ),
            'queries' => $this->queries === null
                ? []
                : array_map(
                    static fn ($query): array => [
                        'sql' => $query->sql,
                        'bindings' => $query->bindings,
                        'duration_ms' => $query->durationMilliseconds,
                        'row_count' => $query->rowCount,
                        'slow' => $query->slow,
                    ],
                    $this->queries->queries()
                ),
        ];
        $json = json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $toolbar = '<script type="application/json" data-earjon-debug-toolbar>'
            . $json
            . '</script>';

        return $response->withBody($response->body() . $toolbar);
    }
}
