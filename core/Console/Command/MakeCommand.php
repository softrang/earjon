<?php

declare(strict_types=1);

namespace Earjon\Console\Command;

use Earjon\Console\CommandInput;
use Earjon\Console\CommandInterface;
use Earjon\Console\Generator\FileGenerator;
use Earjon\Console\OutputInterface;
use InvalidArgumentException;
use RuntimeException;

final class MakeCommand implements CommandInterface
{
    private const DESCRIPTIONS = [
        'controller' => 'Generate an application controller.',
        'model' => 'Generate an ORM model.',
        'middleware' => 'Generate HTTP middleware.',
        'component' => 'Generate a native JavaScript component.',
        'migration' => 'Generate a database migration.',
        'plugin' => 'Generate an application plugin.',
        'service' => 'Generate an application service.',
        'provider' => 'Generate a service provider.',
        'resource' => 'Generate an API resource controller.',
    ];

    public function __construct(
        private readonly string $type,
        private readonly string $projectRoot
    ) {
        if (!isset(self::DESCRIPTIONS[$type])) {
            throw new InvalidArgumentException(sprintf('Generator type "%s" is not supported.', $type));
        }
    }

    public function name(): string
    {
        return 'make:' . $this->type;
    }

    public function description(): string
    {
        return self::DESCRIPTIONS[$this->type];
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions([]);
        if ($input->argumentCount() !== 1) {
            $output->writeln(sprintf('Usage: earjon %s <name>', $this->name()));

            return 2;
        }
        $name = $input->argument(0);
        if ($name === null) {
            throw new RuntimeException('A generator name is required.');
        }

        $generator = new FileGenerator($this->projectRoot);
        $relativePath = match ($this->type) {
            'component' => $this->component($generator, $name),
            'migration' => $this->migration($generator, $name),
            'controller', 'model', 'middleware', 'plugin', 'service', 'provider', 'resource' =>
                $this->phpClass($generator, $name),
        };
        $output->writeln('Created ' . $relativePath);

        return 0;
    }

    private function phpClass(FileGenerator $generator, string $name): string
    {
        $parts = $this->classParts($name);
        $class = array_pop($parts);
        $subPath = implode('/', $parts);
        $namespaceSuffix = $parts === [] ? '' : '\\' . implode('\\', $parts);

        [$directory, $contents] = match ($this->type) {
            'controller' => [
                'app/Controllers',
                $this->controllerTemplate($class, 'App\\Controllers' . $namespaceSuffix),
            ],
            'model' => [
                'app/Models',
                $this->modelTemplate($class, 'App\\Models' . $namespaceSuffix),
            ],
            'middleware' => [
                'app/Middleware',
                $this->middlewareTemplate($class, 'App\\Middleware' . $namespaceSuffix),
            ],
            'plugin' => [
                'app/Plugins',
                $this->pluginTemplate($class, 'App\\Plugins' . $namespaceSuffix),
            ],
            'service' => [
                'app/Services',
                $this->serviceTemplate($class, 'App\\Services' . $namespaceSuffix),
            ],
            'provider' => [
                'app/Providers',
                $this->providerTemplate($class, 'App\\Providers' . $namespaceSuffix),
            ],
            'resource' => [
                'app/Controllers',
                $this->resourceTemplate($class, 'App\\Controllers' . $namespaceSuffix),
            ],
        };
        $relativePath = $directory . ($subPath === '' ? '' : '/' . $subPath) . '/' . $class . '.php';

        return $generator->write($relativePath, $contents);
    }

    private function component(FileGenerator $generator, string $name): string
    {
        $parts = $this->classParts($name);
        $component = array_pop($parts);
        $subPath = implode('/', $parts);
        $relativePath = 'resources/js/components'
            . ($subPath === '' ? '' : '/' . $subPath)
            . '/' . $component . '.js';
        $upToRoot = str_repeat('../', count($parts) + 3);
        $contents = "import { defineComponent, h } from '"
            . $upToRoot . "vendor/earjon/earjon/js/core/index.js';\n\n"
            . "export default defineComponent({\n"
            . "    setup() {\n"
            . "        return { count: 0 };\n"
            . "    },\n\n"
            . "    render({ state }) {\n"
            . "        return h('button', {\n"
            . "            onClick: () => state.count++,\n"
            . "        }, `Count: \${state.count}`);\n"
            . "    },\n"
            . "});\n";

        return $generator->write($relativePath, $contents);
    }

    private function migration(FileGenerator $generator, string $name): string
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/D', $name) !== 1) {
            throw new InvalidArgumentException('Migration names must be lowercase snake_case identifiers.');
        }
        $table = 'generated_records';
        if (preg_match('/^create_([a-z][a-z0-9_]*)_table$/D', $name, $matches) === 1) {
            $table = $matches[1];
        }
        $contents = "<?php\n\ndeclare(strict_types=1);\n\n"
            . "use Earjon\\Database\\ConnectionInterface;\n"
            . "use Earjon\\Database\\Migration\\MigrationInterface;\n"
            . "use Earjon\\Database\\Schema\\SchemaBuilder;\n"
            . "use Earjon\\Database\\Schema\\TableBlueprint;\n\n"
            . "return new class implements MigrationInterface\n"
            . "{\n"
            . "    public function up(ConnectionInterface \$connection): void\n"
            . "    {\n"
            . "        (new SchemaBuilder(\$connection))->createTable("
            . var_export($table, true)
            . ", static function (TableBlueprint \$table): void {\n"
            . "            \$table->id();\n"
            . "        });\n"
            . "    }\n\n"
            . "    public function down(ConnectionInterface \$connection): void\n"
            . "    {\n"
            . "        (new SchemaBuilder(\$connection))->dropTable("
            . var_export($table, true)
            . ");\n"
            . "    }\n"
            . "};\n";
        $relativePath = 'database/migrations/' . gmdate('Ymd_His') . '_' . $name . '.php';

        return $generator->write($relativePath, $contents);
    }

    /** @return list<string> */
    private function classParts(string $name): array
    {
        $parts = explode('/', str_replace('\\', '/', $name));
        foreach ($parts as $part) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $part) !== 1) {
                throw new InvalidArgumentException('Class and component names must be valid identifiers separated by slashes.');
            }
        }

        return $parts;
    }

    private function controllerTemplate(string $class, string $namespace): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$namespace};\n\n"
            . "use Earjon\\Http\\Request;\n"
            . "use Earjon\\Http\\Response;\n\n"
            . "final class {$class}\n"
            . "{\n"
            . "    public function index(Request \$request): Response\n"
            . "    {\n"
            . "        return Response::text('{$class} is ready.');\n"
            . "    }\n"
            . "}\n";
    }

    private function modelTemplate(string $class, string $namespace): string
    {
        $table = $this->snakeCase($class);
        if (preg_match('/[^aeiou]y$/D', $table) === 1) {
            $table = substr($table, 0, -1) . 'ies';
        } elseif (preg_match('/(?:s|x|z|ch|sh)$/D', $table) === 1) {
            $table .= 'es';
        } else {
            $table .= 's';
        }

        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$namespace};\n\n"
            . "use Earjon\\Database\\ORM\\Model;\n\n"
            . "final class {$class} extends Model\n"
            . "{\n"
            . "    protected static ?string \$table = '" . $table . "';\n"
            . "    protected static array \$fillable = [];\n"
            . "}\n";
    }

    private function middlewareTemplate(string $class, string $namespace): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$namespace};\n\n"
            . "use Earjon\\Http\\Request;\n"
            . "use Earjon\\Http\\Response;\n"
            . "use Earjon\\Routing\\MiddlewareInterface;\n"
            . "use Earjon\\Routing\\RequestHandlerInterface;\n\n"
            . "final class {$class} implements MiddlewareInterface\n"
            . "{\n"
            . "    public function process(Request \$request, RequestHandlerInterface \$handler): Response\n"
            . "    {\n"
            . "        return \$handler->handle(\$request);\n"
            . "    }\n"
            . "}\n";
    }

    private function serviceTemplate(string $class, string $namespace): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$namespace};\n\n"
            . "final class {$class}\n"
            . "{\n"
            . "}\n";
    }

    private function providerTemplate(string $class, string $namespace): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$namespace};\n\n"
            . "use Earjon\\Application\\ServiceProviderInterface;\n"
            . "use Earjon\\Container\\ContainerInterface;\n\n"
            . "final class {$class} implements ServiceProviderInterface\n"
            . "{\n"
            . "    public function register(ContainerInterface \$container): void\n"
            . "    {\n"
            . "    }\n\n"
            . "    public function boot(ContainerInterface \$container): void\n"
            . "    {\n"
            . "    }\n"
            . "}\n";
    }

    private function resourceTemplate(string $class, string $namespace): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$namespace};\n\n"
            . "use Earjon\\Api\\ApiResponder;\n"
            . "use Earjon\\Http\\Request;\n"
            . "use Earjon\\Http\\Response;\n\n"
            . "final class {$class}\n"
            . "{\n"
            . "    public function __construct(private readonly ApiResponder \$responder = new ApiResponder())\n"
            . "    {\n"
            . "    }\n\n"
            . "    public function index(Request \$request): Response\n"
            . "    {\n"
            . "        return \$this->responder->success([]);\n"
            . "    }\n"
            . "}\n";
    }

    private function pluginTemplate(string $class, string $namespace): string
    {
        $name = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $class) ?? $class);

        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$namespace};\n\n"
            . "use Earjon\\Plugin\\AbstractPlugin;\n\n"
            . "final class {$class} extends AbstractPlugin\n"
            . "{\n"
            . "    public function name(): string\n"
            . "    {\n"
            . "        return '" . $name . "';\n"
            . "    }\n\n"
            . "}\n";
    }

    private function snakeCase(string $name): string
    {
        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $name) ?? $name);
    }
}
