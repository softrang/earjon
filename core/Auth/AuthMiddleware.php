<?php

declare(strict_types=1);

namespace Earjon\Auth;

use Earjon\Api\ApiResponder;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;

final class AuthMiddleware implements MiddlewareInterface
{
    public const USER_ATTRIBUTE = '_earjon_authenticated_user';

    public function __construct(
        private readonly AuthManager $auth,
        private readonly ApiResponder $responder = new ApiResponder()
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return $this->responder->error(401, 'unauthenticated', 'Authentication is required.');
        }

        return $handler->handle($request->withAttribute(self::USER_ATTRIBUTE, $user));
    }
}
