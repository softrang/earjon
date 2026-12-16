<?php

declare(strict_types=1);

namespace Earjon\Console;

use Earjon\Application\Application;
use RuntimeException;

final class ProjectContext
{
    private readonly string $root;

    public function __construct(?string $root = null)
    {
        $root ??= getcwd();
        if ($root === false || $root === '') {
            throw new RuntimeException('The project working directory could not be determined.');
        }
        $resolvedRoot = realpath($root);
        if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
            throw new RuntimeException(sprintf('Project directory "%s" does not exist.', $root));
        }

        $this->root = $resolvedRoot;
    }

    public function root(): string
    {
        return $this->root;
    }

    public function path(string $relativePath): string
    {
        return $this->root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    }

    public function application(): Application
    {
        $bootstrap = $this->path('bootstrap/app.php');
        if (!is_file($bootstrap)) {
            throw new RuntimeException('No bootstrap/app.php was found in the current project.');
        }

        $application = require $bootstrap;
        if (!$application instanceof Application) {
            throw new RuntimeException('bootstrap/app.php must return an EARJON Application instance.');
        }

        return $application;
    }
}
