<?php

declare(strict_types=1);

namespace Earjon\Routing;

use Earjon\Http\Request;
use Earjon\Http\Response;

interface RequestHandlerInterface
{
    public function handle(Request $request): Response;
}
