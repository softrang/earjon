<?php

declare(strict_types=1);

namespace Earjon\Application;

use Throwable;

interface LoggerInterface
{
    public function log(Throwable $exception): void;
}
