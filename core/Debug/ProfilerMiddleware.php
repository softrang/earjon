<?php

declare(strict_types=1);

namespace Earjon\Debug;

use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;

final class ProfilerMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly RequestProfiler $profiler)
    {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $startedAt = hrtime(true);
        $response = $handler->handle($request);
        $duration = (hrtime(true) - $startedAt) / 1_000_000;
        $this->profiler->record(new RequestProfile(
            $request->method(),
            $request->path(),
            $response->statusCode(),
            $duration,
            $request->headers(),
            is_array($request->query()) ? $request->query() : []
        ));

        return $response;
    }
}
