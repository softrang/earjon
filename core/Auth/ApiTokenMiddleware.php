<?php

declare(strict_types=1);

namespace Earjon\Auth;

use Earjon\Api\ApiResponder;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;

final class ApiTokenMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly ApiTokenManager $tokens,
        private readonly ApiResponder $responder = new ApiResponder()
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $authorization = $request->header('authorization');
        if ($authorization === null || !preg_match('/^Bearer ([a-f0-9]{64})$/D', trim($authorization), $matches)) {
            return $this->responder->error(401, 'unauthenticated', 'A valid bearer token is required.');
        }
        $record = $this->tokens->find($matches[1]);
        if ($record === null) {
            return $this->responder->error(401, 'unauthenticated', 'The bearer token is invalid.');
        }
        $request = $request->withAttribute(AuthMiddleware::USER_ATTRIBUTE, $record->user())
            ->withAttribute('api_token', $record);

        return $handler->handle($request);
    }
}
