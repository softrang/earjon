<?php

declare(strict_types=1);

namespace Earjon\Container\Exception;

use Psr\Container\NotFoundExceptionInterface as PsrNotFoundExceptionInterface;

interface NotFoundExceptionInterface extends ContainerExceptionInterface, PsrNotFoundExceptionInterface
{
}
