<?php

declare(strict_types=1);

namespace Earjon\Routing;

use Closure;
use Earjon\Http\Request;
use Earjon\Http\Response;
use InvalidArgumentException;
use LogicException;

final class MiddlewarePipeline
{
    /** @var list<MiddlewareInterface> */
    private array $middleware;

    /**
     * @param list<MiddlewareInterface> $middleware
     */
    public function __construct(array $middleware, private readonly Closure $terminal)
    {
        foreach ($middleware as $item) {
            if (!$item instanceof MiddlewareInterface) {
                throw new InvalidArgumentException('Every pipeline entry must implement MiddlewareInterface.');
            }
        }
        $this->middleware = array_values($middleware);
    }

    public function handle(Request $request): Response
    {
        return $this->run($request, 0);
    }

    private function run(Request $request, int $index): Response
    {
        if (!isset($this->middleware[$index])) {
            $response = ($this->terminal)($request);
            if (!$response instanceof Response) {
                throw new LogicException('A request handler must return an EARJON Response.');
            }

            return $response;
        }

        $next = new class(fn (Request $nextRequest): Response => $this->run($nextRequest, $index + 1))
            implements RequestHandlerInterface {
            /** @param Closure(Request): Response $handler */
            public function __construct(private readonly Closure $handler)
            {
            }

            public function handle(Request $request): Response
            {
                return ($this->handler)($request);
            }
        };

        $response = $this->middleware[$index]->process($request, $next);
        if (!$response instanceof Response) {
            throw new LogicException('Middleware must return an EARJON Response.');
        }

        return $response;
    }
}
