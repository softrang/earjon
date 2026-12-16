<?php

declare(strict_types=1);

namespace Earjon\Security;

final readonly class ValidatedUpload
{
    public function __construct(
        private string $temporaryPath,
        private string $originalName,
        private int $size,
        private string $mimeType
    ) {
    }

    public function temporaryPath(): string
    {
        return $this->temporaryPath;
    }

    public function originalName(): string
    {
        return $this->originalName;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function mimeType(): string
    {
        return $this->mimeType;
    }
}
