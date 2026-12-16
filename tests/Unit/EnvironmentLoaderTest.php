<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Application\EnvironmentLoader;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EnvironmentLoaderTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    public function testItParsesValuesAndPreservesExistingProcessAndServerEnvironment(): void
    {
        $keys = [
            'EARJON_ENV_LOADER_PLAIN',
            'EARJON_ENV_LOADER_QUOTED',
            'EARJON_ENV_LOADER_EMPTY',
            'EARJON_ENV_LOADER_PROCESS',
            'EARJON_ENV_LOADER_ENV',
            'EARJON_ENV_LOADER_SERVER',
        ];
        $this->withIsolatedEnvironment($keys, function () use ($keys): void {
            putenv($keys[3] . '=from-process');
            $_ENV[$keys[4]] = 'from-env';
            $_SERVER[$keys[5]] = 'from-server';
            $file = $this->environmentFile(
                "\xEF\xBB\xBF# comment\r\n"
                . "export {$keys[0]} = unquoted value # inline comment\n"
                . "{$keys[1]}=\"space # remains\" # trailing comment\n"
                . "{$keys[2]}=\n"
                . "{$keys[3]}=from-file\n"
                . "{$keys[4]}=from-file\n"
                . "{$keys[5]}=from-file\n"
            );

            EnvironmentLoader::load($file);

            self::assertSame('unquoted value', getenv($keys[0]));
            self::assertSame('space # remains', getenv($keys[1]));
            self::assertSame('', getenv($keys[2]));
            self::assertSame('from-process', getenv($keys[3]));
            self::assertSame('from-env', getenv($keys[4]));
            self::assertSame('from-env', $_ENV[$keys[4]]);
            self::assertSame('from-server', getenv($keys[5]));
            self::assertSame('from-server', $_SERVER[$keys[5]]);
            self::assertFalse(array_key_exists($keys[5], $_ENV));
        });
    }

    public function testMissingEnvironmentFileIsOptional(): void
    {
        $key = 'EARJON_ENV_LOADER_MISSING';
        $this->withIsolatedEnvironment([$key], function () use ($key): void {
            EnvironmentLoader::load(
                sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'earjon-missing-' . bin2hex(random_bytes(6))
            );
            self::assertFalse(getenv($key));
        });
    }

    public function testMalformedFileDoesNotApplyEarlierEntries(): void
    {
        $key = 'EARJON_ENV_LOADER_MALFORMED';
        $this->withIsolatedEnvironment([$key], function () use ($key): void {
            $file = $this->environmentFile($key . "=partial\nMALFORMED ENTRY\n");

            try {
                EnvironmentLoader::load($file);
                self::fail('Malformed entries should be rejected.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('line 2', $exception->getMessage());
            }

            self::assertFalse(getenv($key));
        });
    }

    public function testDuplicateKeysAndNullBytesAreRejected(): void
    {
        $key = 'EARJON_ENV_LOADER_INVALID';
        $this->withIsolatedEnvironment([$key], function () use ($key): void {
            $duplicateFile = $this->environmentFile($key . "=first\n" . $key . "=second\n");
            try {
                EnvironmentLoader::load($duplicateFile);
                self::fail('Duplicate keys should be rejected.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('more than once', $exception->getMessage());
            }

            $nullByteFile = $this->environmentFile($key . "=bad\0value\n");
            try {
                EnvironmentLoader::load($nullByteFile);
                self::fail('Null bytes should be rejected.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('null byte', $exception->getMessage());
            }

            self::assertFalse(getenv($key));
        });
    }

    /**
     * @param list<string> $keys
     */
    private function withIsolatedEnvironment(array $keys, callable $callback): void
    {
        $original = [];
        foreach ($keys as $key) {
            $original[$key] = [
                'process' => getenv($key),
                'env_exists' => array_key_exists($key, $_ENV),
                'env' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server' => $_SERVER[$key] ?? null,
            ];
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        try {
            $callback();
        } finally {
            foreach ($original as $key => $values) {
                if ($values['process'] === false) {
                    putenv($key);
                } else {
                    putenv($key . '=' . $values['process']);
                }
                if ($values['env_exists']) {
                    $_ENV[$key] = $values['env'];
                } else {
                    unset($_ENV[$key]);
                }
                if ($values['server_exists']) {
                    $_SERVER[$key] = $values['server'];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }

    private function environmentFile(string $contents): string
    {
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'earjon-env-' . bin2hex(random_bytes(8)) . '.env';
        file_put_contents($file, $contents);
        $this->temporaryFiles[] = $file;

        return $file;
    }
}
