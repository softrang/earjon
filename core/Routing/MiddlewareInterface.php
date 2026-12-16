<?php

declare(strict_types=1);

namespace Earjon\Routing;

use Earjon\Http\Request;
use Earjon\Http\Response;

interface MiddlewareInterface
{
    public function process(Request $request, RequestHandlerInterface $handler): Response;
}
