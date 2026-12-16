<?php

declare(strict_types=1);

namespace Earjon\Rendering;

interface ServerComponentInterface
{
    /**
     * @param array<string, mixed> $props
     * @param array<string, mixed> $state
     */
    public function render(array $props, array $state): ServerNode|string|int|float|bool|array|null;
}
