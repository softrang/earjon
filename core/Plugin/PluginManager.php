<?php

declare(strict_types=1);

namespace Earjon\Plugin;

use Earjon\Application\Application;
use InvalidArgumentException;
use LogicException;

final class PluginManager
{
    /** @var array<string, class-string<PluginInterface>> */
    private array $plugins = [];

    public function __construct(private readonly Application $application)
    {
    }

    public function install(PluginInterface|string $plugin): self
    {
        if (is_string($plugin)) {
            $resolved = $this->application->container()->get($plugin);
            if (!$resolved instanceof PluginInterface) {
                throw new InvalidArgumentException(sprintf(
                    'Plugin "%s" must implement %s.',
                    $plugin,
                    PluginInterface::class
                ));
            }
            $plugin = $resolved;
        }

        $name = $plugin->name();
        if (preg_match('/^[a-z][a-z0-9._-]*$/D', $name) !== 1) {
            throw new InvalidArgumentException('Plugin names must be lowercase identifiers.');
        }
        if (isset($this->plugins[$name])) {
            if ($this->plugins[$name] !== $plugin::class) {
                throw new LogicException(sprintf('A different plugin is already installed as "%s".', $name));
            }

            return $this;
        }

        $this->application->register($plugin);
        $this->plugins[$name] = $plugin::class;

        return $this;
    }

    /** @return list<string> */
    public function installed(): array
    {
        return array_keys($this->plugins);
    }
}
