<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Application\Application;
use Earjon\Console\Command\MakeCommand;
use Earjon\Console\CommandInput;
use Earjon\Console\ConsoleKernel;
use Earjon\Console\Generator\FileGenerator;
use Earjon\Console\Generator\ProjectGenerator;
use Earjon\Console\OutputInterface;
use Earjon\Console\ProcessRunner;
use Earjon\Console\StreamOutput;
use Earjon\Console\ProjectContext;
use Earjon\Console\Command\ServeCommand;
use Earjon\Plugin\AbstractPlugin;
use Earjon\Plugin\PluginManager;
use Earjon\Plugin\PluginServiceProvider;
use Earjon\Container\ContainerInterface;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final class ConsolePluginTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryDirectories = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            $this->removeDirectory($directory);
        }
        parent::tearDown();
    }

    public function testCommandInputParsesOptionsAndRejectsDuplicateOptions(): void
    {
        $input = CommandInput::parse(['--host', 'localhost', '--port=8123', '--verbose']);
        self::assertSame('localhost', $input->option('host'));
        self::assertSame('8123', $input->option('port'));
        self::assertTrue($input->option('verbose'));

        $this->expectException(InvalidArgumentException::class);
        CommandInput::parse(['--port=8000', '--port=8001']);
    }

    public function testConsoleKernelListsCommandsAndReportsUnknownCommands(): void
    {
        $kernel = (new ConsoleKernel())->register(new ConsoleTestCommand());
        $output = new ConsoleTestOutput();

        self::assertSame(0, $kernel->run(['earjon', 'list'], $output));
        self::assertStringContainsString('example:run', $output->contents);

        $output->contents = '';
        self::assertSame(2, $kernel->run(['earjon', 'not-a-command'], $output));
        self::assertStringContainsString('Unknown command', $output->contents);

        $output->contents = '';
        self::assertSame(2, $kernel->run(['earjon', 'example:run', '--typo'], $output));
        self::assertStringContainsString('Invalid command input', $output->contents);
    }

    public function testMakeCommandsGenerateSafeNamespacedArtifactsWithoutOverwriting(): void
    {
        $root = $this->temporaryDirectory();
        $controller = new MakeCommand('controller', $root);
        $output = new ConsoleTestOutput();
        self::assertSame(0, $controller->execute(
            CommandInput::parse(['Admin/UsersController']),
            $output
        ));
        $controllerFile = $root . DIRECTORY_SEPARATOR . 'app/Controllers/Admin/UsersController.php';
        self::assertFileExists($controllerFile);
        self::assertStringContainsString('namespace App\\Controllers\\Admin;', file_get_contents($controllerFile));
        token_get_all((string) file_get_contents($controllerFile), TOKEN_PARSE);

        $component = new MakeCommand('component', $root);
        $component->execute(CommandInput::parse(['Admin/Counter']), $output);
        $componentFile = $root . DIRECTORY_SEPARATOR . 'resources/js/components/Admin/Counter.js';
        self::assertFileExists($componentFile);
        self::assertStringContainsString('state.count++', file_get_contents($componentFile));
        self::assertStringContainsString(
            'vendor/earjon/earjon/js/core/index.js',
            file_get_contents($componentFile)
        );

        (new MakeCommand('model', $root))->execute(
            CommandInput::parse(['Admin/User']),
            $output
        );
        $modelFile = $root . DIRECTORY_SEPARATOR . 'app/Models/Admin/User.php';
        self::assertStringContainsString("protected static ?string \$table = 'users';", file_get_contents($modelFile));
        token_get_all((string) file_get_contents($modelFile), TOKEN_PARSE);

        (new MakeCommand('middleware', $root))->execute(
            CommandInput::parse(['Auth/RequireUser']),
            $output
        );
        $middlewareFile = $root . DIRECTORY_SEPARATOR . 'app/Middleware/Auth/RequireUser.php';
        self::assertStringContainsString('implements MiddlewareInterface', file_get_contents($middlewareFile));
        token_get_all((string) file_get_contents($middlewareFile), TOKEN_PARSE);

        $migration = new MakeCommand('migration', $root);
        $migration->execute(CommandInput::parse(['create_users_table']), $output);
        $migrationFiles = glob($root . DIRECTORY_SEPARATOR . 'database/migrations/*.php');
        self::assertIsArray($migrationFiles);
        self::assertCount(1, $migrationFiles);
        self::assertInstanceOf(
            \Earjon\Database\Migration\MigrationInterface::class,
            require $migrationFiles[0]
        );

        $plugin = new MakeCommand('plugin', $root);
        $plugin->execute(CommandInput::parse(['ReportingPlugin']), $output);
        $pluginFile = $root . DIRECTORY_SEPARATOR . 'app/Plugins/ReportingPlugin.php';
        token_get_all((string) file_get_contents($pluginFile), TOKEN_PARSE);

        foreach (['service' => 'SupportService', 'provider' => 'SupportProvider', 'resource' => 'UserResource'] as $type => $name) {
            (new MakeCommand($type, $root))->execute(
                CommandInput::parse([$name]),
                $output
            );
        }
        self::assertFileExists($root . DIRECTORY_SEPARATOR . 'app/Services/SupportService.php');
        self::assertFileExists($root . DIRECTORY_SEPARATOR . 'app/Providers/SupportProvider.php');
        self::assertFileExists($root . DIRECTORY_SEPARATOR . 'app/Controllers/UserResource.php');

        $this->expectException(LogicException::class);
        $controller->execute(CommandInput::parse(['Admin/UsersController']), $output);
    }

    public function testGeneratorsRejectInvalidNamesAndExistingProjectFiles(): void
    {
        $root = $this->temporaryDirectory();
        $command = new MakeCommand('controller', $root);
        try {
            $command->execute(CommandInput::parse(['../Unsafe']), new ConsoleTestOutput());
            self::fail('Traversal in generated class names should be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $files = new FileGenerator($root);
        $files->write('app/Existing.php', '<?php');
        $this->expectException(LogicException::class);
        $files->write('app/Existing.php', '<?php');
    }

    public function testProjectGeneratorCreatesRunnableScaffoldAndRefusesExistingTargets(): void
    {
        $parent = $this->temporaryDirectory();
        $destination = $parent . DIRECTORY_SEPARATOR . 'sample-app';
        $path = (new ProjectGenerator())->generate($destination);

        self::assertSame(realpath($destination), $path);
        self::assertFileExists($destination . DIRECTORY_SEPARATOR . 'bootstrap/app.php');
        self::assertFileExists($destination . DIRECTORY_SEPARATOR . 'public/index.php');
        self::assertFileExists($destination . DIRECTORY_SEPARATOR . 'routes/web.php');
        $gitignore = file_get_contents($destination . DIRECTORY_SEPARATOR . '.gitignore');
        self::assertIsString($gitignore);
        self::assertStringContainsString('/.env.*', $gitignore);
        self::assertStringContainsString('!/.env.example', $gitignore);
        self::assertStringContainsString('/database/*.sqlite-*', $gitignore);
        $composer = json_decode(
            (string) file_get_contents($destination . DIRECTORY_SEPARATOR . 'composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame('^1.0', $composer['require']['earjon/earjon']);
        self::assertSame('earjon/sample-app', $composer['name']);
        $package = json_decode(
            (string) file_get_contents($destination . DIRECTORY_SEPARATOR . 'package.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame('sample-app', $package['name']);

        foreach (['bootstrap/app.php', 'routes/web.php', 'public/index.php'] as $relativePath) {
            $source = file_get_contents($destination . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
            self::assertIsString($source);
            token_get_all($source, TOKEN_PARSE);
        }

        $this->expectException(RuntimeException::class);
        (new ProjectGenerator())->generate($destination);
    }

    public function testGeneratedFrontControllerHidesExceptionsFromUsersAndLogsDetails(): void
    {
        $parent = $this->temporaryDirectory();
        $destination = $parent . DIRECTORY_SEPARATOR . 'runtime-app';
        (new ProjectGenerator())->generate($destination);

        $vendorDirectory = $destination . DIRECTORY_SEPARATOR . 'vendor';
        self::assertTrue(mkdir($vendorDirectory, 0700));
        $frameworkAutoloader = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor'
            . DIRECTORY_SEPARATOR . 'autoload.php';
        file_put_contents(
            $vendorDirectory . DIRECTORY_SEPARATOR . 'autoload.php',
            "<?php\nrequire " . var_export($frameworkAutoloader, true) . ";\n"
        );
        file_put_contents(
            $destination . DIRECTORY_SEPARATOR . 'routes' . DIRECTORY_SEPARATOR . 'web.php',
            "<?php\n\$router->get('/', static function (\\Earjon\\Http\\Request \$request): "
                . "\\Earjon\\Http\\Response {\n"
                . "    throw new \\RuntimeException('private production exception marker');\n"
                . "});\n"
        );

        $frontController = $destination . DIRECTORY_SEPARATOR . 'public'
            . DIRECTORY_SEPARATOR . 'index.php';
        $phpCode = 'ini_set("log_errors", "1"); ini_set("error_log", "php://stderr"); '
            . '$_SERVER["REQUEST_METHOD"] = "GET"; $_SERVER["REQUEST_URI"] = "/"; '
            . 'require ' . var_export($frontController, true) . '; '
            . 'echo "\nSTATUS=" . http_response_code();';
        $process = proc_open(
            [PHP_BINARY, '-r', $phpCode],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $destination
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(0, $exitCode);
        self::assertIsString($stdout);
        self::assertStringContainsString('Internal Server Error', $stdout);
        self::assertStringContainsString('STATUS=500', $stdout);
        self::assertStringNotContainsString('private production exception marker', $stdout);
        self::assertIsString($stderr);
        self::assertStringContainsString('private production exception marker', $stderr);
    }

    public function testGeneratedBootstrapLoadsDotEnvAndConfiguresSqlite(): void
    {
        $parent = $this->temporaryDirectory();
        $destination = $parent . DIRECTORY_SEPARATOR . 'configured-app';
        (new ProjectGenerator())->generate($destination);

        $vendorDirectory = $destination . DIRECTORY_SEPARATOR . 'vendor';
        self::assertTrue(mkdir($vendorDirectory, 0700));
        $frameworkAutoloader = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor'
            . DIRECTORY_SEPARATOR . 'autoload.php';
        file_put_contents(
            $vendorDirectory . DIRECTORY_SEPARATOR . 'autoload.php',
            "<?php\nrequire " . var_export($frameworkAutoloader, true) . ";\n"
        );
        file_put_contents(
            $destination . DIRECTORY_SEPARATOR . '.env',
            "APP_ENV=from-file\nDB_CONNECTION=sqlite\nDB_DATABASE=database/configured.sqlite\n"
        );

        $bootstrap = $destination . DIRECTORY_SEPARATOR . 'bootstrap'
            . DIRECTORY_SEPARATOR . 'app.php';
        $phpCode = 'putenv("APP_ENV=from-process"); '
            . 'unset($_ENV["APP_ENV"], $_SERVER["APP_ENV"], $_ENV["DB_CONNECTION"], $_SERVER["DB_CONNECTION"], '
            . '$_ENV["DB_DATABASE"], $_SERVER["DB_DATABASE"]); '
            . 'putenv("DB_CONNECTION"); putenv("DB_DATABASE"); '
            . '$application = require ' . var_export($bootstrap, true) . '; '
            . '$connection = $application->container()->get(\\Earjon\\Database\\ConnectionManager::class)->connection(); '
            . '$connection->select("SELECT 1"); '
            . 'echo getenv("APP_ENV") . "|" . (is_file('
            . var_export($destination . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'configured.sqlite', true)
            . ') ? "database-created" : "database-missing");';
        $process = proc_open(
            [PHP_BINARY, '-r', $phpCode],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $destination
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(0, $exitCode, (string) $stderr);
        self::assertSame('from-process|database-created', trim((string) $stdout));
    }

    public function testProjectContextRejectsMissingBootstrapFiles(): void
    {
        $context = new ProjectContext($this->temporaryDirectory());
        $this->expectException(RuntimeException::class);
        $context->application();
    }

    public function testProcessRunnerUsesArgumentArraysAndReturnsTheExitStatus(): void
    {
        self::assertSame(
            7,
            (new ProcessRunner())->run([PHP_BINARY, '-r', 'exit(7);'], getcwd() ?: sys_get_temp_dir())
        );
    }

    public function testStreamOutputSupportsColorsAndProgress(): void
    {
        $stream = fopen('php://temp', 'w+');
        self::assertIsResource($stream);
        $output = new StreamOutput($stream, true);
        $output->success('Created');
        $output->progress(2, 2);
        rewind($stream);
        $rendered = stream_get_contents($stream);
        self::assertStringContainsString('Created', (string) $rendered);
        self::assertStringContainsString('100%', (string) $rendered);
    }

    public function testServeCommandRejectsUnsafeHostValuesBeforeStartingAProcess(): void
    {
        $command = new ServeCommand(
            new ProjectContext($this->temporaryDirectory()),
            __FILE__
        );

        $this->expectException(InvalidArgumentException::class);
        $command->execute(
            CommandInput::parse(['--host', '127.0.0.1;invalid']),
            new ConsoleTestOutput()
        );
    }

    public function testPluginManagerRegistersPluginsThroughApplicationLifecycle(): void
    {
        PluginTestPlugin::$bootCount = 0;
        $application = new Application();
        $application->register(PluginServiceProvider::class);
        $manager = $application->container()->get(PluginManager::class);
        $plugin = new PluginTestPlugin();

        $manager->install($plugin)->install(PluginTestPlugin::class);
        self::assertSame(['example-plugin'], $manager->installed());
        self::assertTrue($application->container()->has(ConsolePluginService::class));

        $application->boot();
        self::assertSame(1, PluginTestPlugin::$bootCount);
    }

    public function testPluginManagerRejectsNameConflictsAndInvalidPluginNames(): void
    {
        $application = new Application();
        $application->register(PluginServiceProvider::class);
        $manager = $application->container()->get(PluginManager::class);
        try {
            $manager->install(new PluginInvalidNameTestPlugin());
            self::fail('Invalid plugin names should be rejected.');
        } catch (InvalidArgumentException) {
            self::assertSame([], $manager->installed());
        }
        $manager->install(new PluginTestPlugin());

        $this->expectException(LogicException::class);
        $manager->install(new PluginConflictTestPlugin());
    }

    private function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'earjon-phase10-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) {
            self::fail('A temporary directory could not be created.');
        }
        $this->temporaryDirectories[] = $directory;

        return $directory;
    }

    private function removeDirectory(string $directory): void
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

final class ConsoleTestOutput implements OutputInterface
{
    public string $contents = '';

    public function write(string $message): void
    {
        $this->contents .= $message;
    }

    public function writeln(string $message = ''): void
    {
        $this->contents .= $message . PHP_EOL;
    }
}

final class ConsoleTestCommand implements \Earjon\Console\CommandInterface
{
    public function name(): string
    {
        return 'example:run';
    }

    public function description(): string
    {
        return 'Run the console test command.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions([]);
        $output->writeln('ran');

        return 0;
    }
}

final class PluginTestPlugin extends AbstractPlugin
{
    public static int $bootCount = 0;

    public function name(): string
    {
        return 'example-plugin';
    }

    public function register(ContainerInterface $container): void
    {
        $container->instance(ConsolePluginService::class, new ConsolePluginService());
    }

    public function boot(ContainerInterface $container): void
    {
        self::$bootCount++;
    }
}

final class PluginConflictTestPlugin extends AbstractPlugin
{
    public function name(): string
    {
        return 'example-plugin';
    }
}

final class PluginInvalidNameTestPlugin extends AbstractPlugin
{
    public function name(): string
    {
        return 'Invalid Name';
    }
}

final class ConsolePluginService
{
}
