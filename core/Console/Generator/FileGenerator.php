<?php

declare(strict_types=1);

namespace Earjon\Console\Generator;

use Earjon\Storage\LocalFilesystem;
use LogicException;

final class FileGenerator
{
    private readonly LocalFilesystem $filesystem;

    public function __construct(private readonly string $root)
    {
        $this->filesystem = new LocalFilesystem($root);
    }

    public function write(string $relativePath, string $contents): string
    {
        if ($this->filesystem->exists($relativePath)) {
            throw new LogicException(sprintf('File "%s" already exists; refusing to overwrite it.', $relativePath));
        }
        $this->filesystem->write($relativePath, $contents);

        return $this->absolutePath($relativePath);
    }

    public function absolutePath(string $relativePath): string
    {
        return rtrim(realpath($this->root) ?: $this->root, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    }
}
