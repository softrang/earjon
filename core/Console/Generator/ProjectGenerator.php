<?php

declare(strict_types=1);

namespace Earjon\Console\Generator;

use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final class ProjectGenerator
{
    public function generate(string $target): string
    {
        if ($target === '') {
            throw new InvalidArgumentException('A project destination is required.');
        }
        $target = $this->absoluteTarget($target);
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException(sprintf('Project destination "%s" already exists.', $target));
        }

        $parent = dirname($target);
        if (!is_dir($parent) && !mkdir($parent, 0700, true) && !is_dir($parent)) {
            throw new RuntimeException(sprintf('Project parent directory "%s" could not be created.', $parent));
        }
        $parent = realpath($parent);
        if ($parent === false) {
            throw new RuntimeException('The project parent directory could not be resolved.');
        }
        $target = $parent . DIRECTORY_SEPARATOR . basename($target);
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException(sprintf('Project destination "%s" already exists.', $target));
        }

        $temporary = $parent . DIRECTORY_SEPARATOR . '.earjon-project-' . bin2hex(random_bytes(8));
        if (!mkdir($temporary, 0700)) {
            throw new RuntimeException('A temporary project directory could not be created.');
        }

        try {
            $generator = new FileGenerator($temporary);
            foreach ($this->files($this->projectSlug($target)) as $path => $contents) {
                $generator->write($path, $contents);
            }
            if (!rename($temporary, $target)) {
                throw new RuntimeException(sprintf('Generated project could not be moved to "%s".', $target));
            }
        } catch (\Throwable $exception) {
            $this->removeTemporaryDirectory($temporary);
            throw $exception;
        }

        return $target;
    }

    /** @return array<string, string> */
    private function files(string $slug): array
    {
        $composer = [
            'name' => 'earjon/' . $slug,
            'description' => 'An EARJON application',
            'type' => 'project',
            'license' => 'MIT',
            'require' => [
                'php' => '^8.4',
                'earjon/earjon' => '^1.0',
            ],
            'require-dev' => [
                'phpunit/phpunit' => '^11.5',
            ],
            'autoload' => [
                'psr-4' => ['App\\' => 'app/'],
            ],
            'autoload-dev' => [
                'psr-4' => ['App\\Tests\\' => 'tests/'],
            ],
            'scripts' => ['test' => 'phpunit'],
        ];

        return [
            'composer.json' => json_encode(
                $composer,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ) . PHP_EOL,
            'package.json' => "{\n"
                . "  \"name\": \"" . $slug . "\",\n"
                . "  \"private\": true,\n"
                . "  \"type\": \"module\",\n"
                . "  \"scripts\": { \"test\": \"node --test\" }\n"
                . "}\n",
            '.env.example' => "APP_ENV=development\n"
                . "DB_CONNECTION=sqlite\n"
                . "DB_DATABASE=database/app.sqlite\n"
                . "# Set DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, and DB_PASSWORD for MySQL or PostgreSQL.\n",
            '.gitignore' => "/vendor/\n/node_modules/\n/.env\n/.env.*\n!/.env.example\n"
                . "/storage/*\n/database/*.sqlite\n/database/*.sqlite-*\n"
                . "!/storage/app/.gitkeep\n!/storage/cache/.gitkeep\n",
            'README.md' => "# " . $slug . "\n\n"
                . "An EARJON application.\n\n"
                . "Install dependencies with `composer install` and `npm install`, then run "
                . "`php vendor/bin/earjon serve` from this project directory.\n\n"
                . "Copy `.env.example` to `.env` before configuring the application. The generated bootstrap "
                . "loads `.env` without replacing existing process environment variables; quoted values are "
                . "literal and variable interpolation is not performed. SQLite paths are relative to the project "
                . "root unless absolute. MySQL and PostgreSQL require DB_CONNECTION and DB_DATABASE. The default "
                . "exception policy returns generic error responses and logs exception details to PHP's error log; "
                . "protect and rotate that log in production.\n\n"
                . "Run PHP tests with `composer test` and JavaScript tests with `npm test`.\n",
            'bootstrap/app.php' => $this->bootstrapTemplate(),
            'routes/web.php' => $this->routesTemplate(),
            'public/index.php' => $this->frontControllerTemplate(),
            'public/.htaccess' => "Options -Indexes\nRewriteEngine On\n"
                . "RewriteCond %{REQUEST_FILENAME} !-f\n"
                . "RewriteRule ^ index.php [QSA,L]\n",
            'app/Controllers/.gitkeep' => '',
            'app/Models/.gitkeep' => '',
            'app/Middleware/.gitkeep' => '',
            'app/Plugins/.gitkeep' => '',
            'config/.gitkeep' => '',
            'database/migrations/.gitkeep' => '',
            'database/seeders/.gitkeep' => '',
            'resources/js/components/.gitkeep' => '',
            'storage/app/.gitkeep' => '',
            'storage/cache/.gitkeep' => '',
            'tests/.gitkeep' => '',
        ];
    }

    private function bootstrapTemplate(): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\n"
            . "use Earjon\\Application\\Application;\n"
            . "use Earjon\\Application\\EnvironmentLoader;\n"
            . "use Earjon\\Cache\\CacheServiceProvider;\n"
            . "use Earjon\\Cache\\FileCacheStore;\n"
            . "use Earjon\\Database\\DatabaseServiceProvider;\n"
            . "use Earjon\\Events\\EventServiceProvider;\n"
            . "use Earjon\\Plugin\\PluginServiceProvider;\n"
            . "use Earjon\\Queue\\QueueServiceProvider;\n"
            . "use Earjon\\Routing\\Router;\n"
            . "use Earjon\\Routing\\RoutingServiceProvider;\n"
            . "use Earjon\\Storage\\FilesystemServiceProvider;\n\n"
            . "require_once dirname(__DIR__) . '/vendor/autoload.php';\n\n"
            . "EnvironmentLoader::load(dirname(__DIR__) . '/.env');\n\n"
            . "\$application = new Application();\n"
            . "\$application->register(RoutingServiceProvider::class);\n"
            . "\$databaseDriver = strtolower(getenv('DB_CONNECTION') ?: 'sqlite');\n"
            . "\$databaseName = getenv('DB_DATABASE');\n"
            . "if (\$databaseName === false || \$databaseName === '') {\n"
            . "    \$databaseName = \$databaseDriver === 'sqlite' ? 'database/app.sqlite' : '';\n"
            . "}\n"
            . "if (\$databaseDriver === 'sqlite') {\n"
            . "    \$isAbsolutePath = str_starts_with(\$databaseName, DIRECTORY_SEPARATOR)\n"
            . "        || (strlen(\$databaseName) >= 2 && ctype_alpha(\$databaseName[0]) && \$databaseName[1] === ':');\n"
            . "    if (!\$isAbsolutePath) {\n"
            . "        \$databaseName = dirname(__DIR__) . DIRECTORY_SEPARATOR . \$databaseName;\n"
            . "    }\n"
            . "    \$databaseConfiguration = ['driver' => 'sqlite', 'database' => \$databaseName];\n"
            . "} else {\n"
            . "    if (!in_array(\$databaseDriver, ['mysql', 'pgsql'], true)) {\n"
            . "        throw new \\InvalidArgumentException('DB_CONNECTION must be sqlite, mysql, or pgsql.');\n"
            . "    }\n"
            . "    if (\$databaseName === '') {\n"
            . "        throw new \\InvalidArgumentException('DB_DATABASE is required for MySQL and PostgreSQL.');\n"
            . "    }\n"
            . "    \$databasePort = getenv('DB_PORT');\n"
            . "    \$databasePort = \$databasePort === false || \$databasePort === ''\n"
            . "        ? null\n"
            . "        : filter_var(\$databasePort, FILTER_VALIDATE_INT);\n"
            . "    if (\$databasePort === false || (\$databasePort !== null && (\$databasePort < 1 || \$databasePort > 65535))) {\n"
            . "        throw new \\InvalidArgumentException('DB_PORT must be an integer between 1 and 65535.');\n"
            . "    }\n"
            . "    \$databaseConfiguration = [\n"
            . "        'driver' => \$databaseDriver,\n"
            . "        'database' => \$databaseName,\n"
            . "        'host' => getenv('DB_HOST') ?: '127.0.0.1',\n"
            . "        'username' => getenv('DB_USERNAME') === false ? null : getenv('DB_USERNAME'),\n"
            . "        'password' => getenv('DB_PASSWORD') === false ? null : getenv('DB_PASSWORD'),\n"
            . "    ];\n"
            . "    if (\$databasePort !== null) {\n"
            . "        \$databaseConfiguration['port'] = \$databasePort;\n"
            . "    }\n"
            . "}\n"
            . "\$application->register(new DatabaseServiceProvider(['primary' => \$databaseConfiguration], 'primary'));\n"
            . "\$application->register(new CacheServiceProvider([\n"
            . "    'default' => new FileCacheStore(dirname(__DIR__) . '/storage/cache'),\n"
            . "]));\n"
            . "\$application->register(new FilesystemServiceProvider(dirname(__DIR__) . '/storage/app'));\n"
            . "\$application->register(new QueueServiceProvider());\n"
            . "\$application->register(new EventServiceProvider());\n"
            . "\$application->register(new PluginServiceProvider());\n"
            . "\$application->boot();\n\n"
            . "\$router = \$application->container()->get(Router::class);\n"
            . "require dirname(__DIR__) . '/routes/web.php';\n\n"
            . "return \$application;\n";
    }

    private function routesTemplate(): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\n"
            . "use Earjon\\Http\\Request;\n"
            . "use Earjon\\Http\\Response;\n\n"
            . "\$router->get('/', static fn (Request \$request): Response =>\n"
            . "    Response::html('<h1>Welcome to EARJON</h1>')\n"
            . ");\n";
    }

    private function frontControllerTemplate(): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\n"
            . "use Earjon\\Http\\Request;\n"
            . "use Earjon\Routing\\Router;\n\n"
            . "use Earjon\\Http\\ExceptionHandler;\n"
            . "require_once dirname(__DIR__) . '/vendor/autoload.php';\n\n"
            . "\$exceptionHandler = new ExceptionHandler();\n"
            . "\$requestMethod = \$_SERVER['REQUEST_METHOD'] ?? 'GET';\n"
            . "try {\n"
            . "    \$application = require dirname(__DIR__) . '/bootstrap/app.php';\n"
            . "\$headers = function_exists('getallheaders') ? getallheaders() : [];\n"
            . "if (!is_array(\$headers)) {\n"
            . "    \$headers = [];\n"
            . "}\n"
            . "if (isset(\$_SERVER['CONTENT_TYPE'])) {\n"
            . "    \$headers['Content-Type'] = \$_SERVER['CONTENT_TYPE'];\n"
            . "}\n"
            . "\$body = file_get_contents('php://input');\n"
            . "if (\$body === false) {\n"
            . "    throw new RuntimeException('The HTTP request body could not be read.');\n"
            . "}\n"
            . "\$request = Request::create(\n"
            . "    \$requestMethod,\n"
            . "    \$_SERVER['REQUEST_URI'] ?? '/',\n"
            . "    \$headers,\n"
            . "    \$body\n"
            . ");\n"
            . "\$response = \$application->container()->get(Router::class)->dispatch(\$request);\n"
            . "} catch (\\Throwable \$exception) {\n"
            . "    \$response = \$exceptionHandler->handle(\$exception);\n"
            . "}\n"
            . "http_response_code(\$response->statusCode());\n"
            . "foreach (\$response->headers() as \$name => \$value) {\n"
            . "    header(\$name . ': ' . \$value, true);\n"
            . "}\n"
            . "if (strtoupper(\$requestMethod) !== 'HEAD') {\n"
            . "    echo \$response->body();\n"
            . "}\n";
    }

    private function projectSlug(string $target): string
    {
        $name = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', basename($target)) ?? '');
        $name = trim($name, '-');
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $name) !== 1) {
            throw new InvalidArgumentException('The project directory name must produce a valid Composer package name.');
        }

        return $name;
    }

    private function absoluteTarget(string $target): string
    {
        if (str_starts_with($target, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:[\\\\\/]/D', $target) === 1) {
            return $target;
        }
        $workingDirectory = getcwd();
        if ($workingDirectory === false) {
            throw new RuntimeException('The current working directory could not be determined.');
        }

        return $workingDirectory . DIRECTORY_SEPARATOR . $target;
    }

    private function removeTemporaryDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if (!$item instanceof SplFileInfo) {
                continue;
            }
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($directory);
    }
}
