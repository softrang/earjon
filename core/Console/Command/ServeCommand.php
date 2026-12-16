<?php

declare(strict_types=1);

namespace Earjon\Console\Command;

use Earjon\Console\CommandInput;
use Earjon\Console\CommandInterface;
use Earjon\Console\OutputInterface;
use Earjon\Console\ProcessRunner;
use Earjon\Console\ProjectContext;
use InvalidArgumentException;
use RuntimeException;

final class ServeCommand implements CommandInterface
{
    public function __construct(
        private readonly ProjectContext $project,
        private readonly string $routerScript,
        private readonly ProcessRunner $processes = new ProcessRunner()
    ) {
    }

    public function name(): string
    {
        return 'serve';
    }

    public function description(): string
    {
        return 'Start PHP’s built-in development server.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions(['host', 'port']);
        if ($input->argumentCount() !== 0) {
            throw new InvalidArgumentException('serve does not accept positional arguments.');
        }
        $host = $input->option('host', '127.0.0.1');
        if (!is_string($host) || !$this->isValidHost($host)) {
            throw new InvalidArgumentException('--host must be localhost or a valid IP address.');
        }
        $portValue = $input->option('port', '8000');
        if (!is_string($portValue) || filter_var($portValue, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException('--port must be an integer between 1 and 65535.');
        }
        $port = (int) $portValue;
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('--port must be an integer between 1 and 65535.');
        }

        $documentRoot = $this->project->path('public');
        if (!is_dir($documentRoot) || !is_file($documentRoot . DIRECTORY_SEPARATOR . 'index.php')) {
            throw new RuntimeException('The project public/index.php is missing; create a project with "earjon new".');
        }
        if (!is_file($this->routerScript)) {
            throw new RuntimeException('The EARJON PHP server router script could not be found.');
        }

        $address = str_contains($host, ':') ? '[' . $host . ']:' . $port : $host . ':' . $port;
        $output->writeln(sprintf('Serving %s at http://%s', $this->project->root(), $address));

        return $this->processes->run([
            PHP_BINARY,
            '-S',
            $address,
            '-t',
            $documentRoot,
            $this->routerScript,
        ], $this->project->root());
    }

    private function isValidHost(string $host): bool
    {
        return $host === 'localhost'
            || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6) !== false;
    }
}
