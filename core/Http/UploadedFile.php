<?php

declare(strict_types=1);

namespace Earjon\Http;

use InvalidArgumentException;
use RuntimeException;

final readonly class UploadedFile
{
    public function __construct(
        private string $name,
        private string $temporaryPath,
        private int $error,
        private ?string $mediaType = null,
        private int $size = 0
    ) {
        if ($name === '' || str_contains($name, "\0")) {
            throw new InvalidArgumentException('Uploaded file names must not be empty.');
        }
        if ($error < UPLOAD_ERR_OK || $error > UPLOAD_ERR_EXTENSION) {
            throw new InvalidArgumentException('Uploaded file error codes are invalid.');
        }
    }

    public function name(): string
    {
        return $this->name;
    }

    public function mediaType(): ?string
    {
        return $this->mediaType;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function error(): int
    {
        return $this->error;
    }

    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK
            && $this->temporaryPath !== ''
            && is_uploaded_file($this->temporaryPath);
    }

    public function temporaryPath(): string
    {
        return $this->temporaryPath;
    }

    public function moveTo(string $target): void
    {
        if (!$this->isValid()) {
            throw new RuntimeException('The uploaded file is missing or invalid.');
        }
        if (!move_uploaded_file($this->temporaryPath, $target)) {
            throw new RuntimeException('The uploaded file could not be moved.');
        }
    }
}
