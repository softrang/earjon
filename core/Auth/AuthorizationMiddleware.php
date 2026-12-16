<?php

declare(strict_types=1);

namespace Earjon\Auth;

use Earjon\Api\ApiResponder;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;

final class AuthorizationMiddleware implements MiddlewareInterface
{
    /** @param list<mixed> $arguments */
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly string $ability,
        private readonly array $arguments = [],
        private readonly ApiResponder $responder = new ApiResponder()
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $user = $request->attribute(AuthMiddleware::USER_ATTRIBUTE);
        if (!$user instanceof AuthenticatableInterface) {
            return $this->responder->error(401, 'unauthenticated', 'Authentication is required.');
        }
        if (!$this->authorizer->allows($user, $this->ability, ...$this->arguments)) {
            return $this->responder->error(403, 'forbidden', 'You are not allowed to perform this action.');
        }

        return $handler->handle($request);
    }
}
