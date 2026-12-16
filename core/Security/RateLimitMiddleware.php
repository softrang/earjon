<?php

declare(strict_types=1);

namespace Earjon\Security;

use Closure;
use Earjon\Api\ApiResponder;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;
use InvalidArgumentException;

final class RateLimitMiddleware implements MiddlewareInterface
{
    private readonly Closure $keyResolver;

    public function __construct(
        private readonly RateLimitStoreInterface $store,
        private readonly int $limit,
        private readonly int $windowSeconds,
        ?callable $keyResolver = null,
        private readonly ApiResponder $responder = new ApiResponder()
    ) {
        if ($limit < 1 || $windowSeconds < 1) {
            throw new InvalidArgumentException('Rate limits and windows must be positive integers.');
        }
        $this->keyResolver = $keyResolver === null
            ? static fn (Request $request): string => (string) $request->attribute('client_ip', 'anonymous')
            : Closure::fromCallable($keyResolver);
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $identity = ($this->keyResolver)($request);
        if (!is_string($identity) || $identity === '') {
            throw new InvalidArgumentException('Rate-limit key resolvers must return a non-empty string.');
        }

        $key = hash('sha256', $identity);
        $state = $this->store->hit($key, $this->windowSeconds, time());
        $remaining = max(0, $this->limit - $state->count);
        $headers = [
            'x-ratelimit-limit' => (string) $this->limit,
            'x-ratelimit-remaining' => (string) $remaining,
            'x-ratelimit-reset' => (string) $state->resetAt,
        ];
        if ($state->count > $this->limit) {
            $retryAfter = max(1, $state->resetAt - time());
            return $this->responder->error(
                429,
                'rate_limit_exceeded',
                'Too many requests.',
                [],
                [...$headers, 'retry-after' => (string) $retryAfter]
            );
        }

        $response = $handler->handle($request);
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
