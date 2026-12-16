<?php

declare(strict_types=1);

namespace Earjon\Rendering;

final readonly class ServerNode
{
    /**
     * @param array<string, scalar|null> $attributes
     * @param list<ServerNode|string|int|float|bool|array|null> $children
     */
    public function __construct(
        public string $tag,
        public array $attributes = [],
        public array $children = []
    ) {
    }

    /**
     * @param array<string, scalar|null> $attributes
     * @param list<ServerNode|string|int|float|bool|array|null> $children
     */
    public static function element(string $tag, array $attributes = [], array $children = []): self
    {
        return new self($tag, $attributes, $children);
    }
}
