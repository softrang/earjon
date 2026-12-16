<?php

declare(strict_types=1);

namespace Earjon\Security;

use Earjon\Api\ApiResponder;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;

final class CsrfMiddleware implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(
        private readonly CsrfTokenManager $tokens,
        private readonly ApiResponder $responder = new ApiResponder()
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return $handler->handle($request);
        }
        if (!$this->tokens->verify($request->header('x-csrf-token'))) {
            return $this->responder->error(419, 'csrf_token_mismatch', 'The CSRF token is missing or invalid.');
        }

        return $handler->handle($request);
    }
}
