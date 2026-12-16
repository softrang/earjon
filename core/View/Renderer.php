<?php

declare(strict_types=1);

namespace Earjon\View;

use InvalidArgumentException;
use RuntimeException;
use Stringable;
use Throwable;

final class Renderer
{
    private readonly string $viewsPath;

    public function __construct(string $viewsPath)
    {
        $realPath = realpath($viewsPath);
        if ($realPath === false || !is_dir($realPath)) {
            throw new InvalidArgumentException(sprintf('Views directory "%s" does not exist.', $viewsPath));
        }

        $this->viewsPath = rtrim($realPath, DIRECTORY_SEPARATOR);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $view, array $data = [], ?string $layout = null): string
    {
        $content = $this->renderTemplate($view, $data);
        if ($layout === null) {
            return $content;
        }

        return $this->renderTemplate($layout, [...$data, 'content' => $content]);
    }

    public function escape(string|int|float|bool|Stringable|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderTemplate(string $view, array $data): string
    {
        $path = $this->resolveTemplate($view);
        $bufferLevel = ob_get_level();
        ob_start();

        try {
            extract($data, EXTR_SKIP);
            require $path;

            if (ob_get_level() !== $bufferLevel + 1) {
                throw new RuntimeException('View templates must preserve output-buffer nesting.');
            }

            $content = ob_get_clean();
            if (!is_string($content)) {
                throw new RuntimeException(sprintf('View "%s" could not be rendered.', $view));
            }

            return $content;
        } catch (Throwable $exception) {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
            throw $exception;
        }
    }

    private function resolveTemplate(string $view): string
    {
        if ($view === '' || str_contains($view, "\0") || str_contains($view, '\\')) {
            throw new InvalidArgumentException('View names must be non-empty relative paths.');
        }

        $segments = preg_split('/[.\/]+/', $view);
        if ($segments === false || $segments === []) {
            throw new InvalidArgumentException('The view name is invalid.');
        }
        foreach ($segments as $segment) {
            if (preg_match('/^[A-Za-z0-9_-]+$/D', $segment) !== 1) {
                throw new InvalidArgumentException('View names may contain only letters, numbers, dots, slashes, underscores, and hyphens.');
            }
        }

        $candidate = $this->viewsPath . DIRECTORY_SEPARATOR
            . implode(DIRECTORY_SEPARATOR, $segments) . '.php';
        $realPath = realpath($candidate);
        $rootPrefix = $this->viewsPath . DIRECTORY_SEPARATOR;
        if ($realPath === false || !is_file($realPath) || !str_starts_with($realPath, $rootPrefix)) {
            throw new RuntimeException(sprintf('View "%s" was not found inside the configured views directory.', $view));
        }

        return $realPath;
    }
}
