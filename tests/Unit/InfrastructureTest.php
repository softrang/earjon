<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Application\Application;
use Earjon\Cache\CacheManager;
use Earjon\Cache\CacheServiceProvider;
use Earjon\Cache\CacheStoreInterface;
use Earjon\Cache\FileCacheStore;
use Earjon\Events\EventDispatcher;
use Earjon\Events\EventServiceProvider;
use Earjon\Queue\InMemoryQueue;
use Earjon\Queue\JobInterface;
use Earjon\Queue\QueueManager;
use Earjon\Queue\QueueServiceProvider;
use Earjon\Queue\RetryableJobInterface;
use Earjon\Queue\InMemoryFailedJobStore;
use Earjon\Mail\ArrayMailTransport;
use Earjon\Mail\MailAttachment;
use Earjon\Mail\MailMessage;
use Earjon\Mail\Mailer;
use Earjon\Cache\CacheTagManager;
use Earjon\Cache\FileAtomicLock;
use Earjon\Events\EventSubscriberInterface;
use Earjon\Storage\FilesystemInterface;
use Earjon\Storage\FilesystemServiceProvider;
use Earjon\Storage\LocalFilesystem;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SplFileInfo;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class InfrastructureTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryDirectories = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            if (!is_dir($directory)) {
                continue;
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

        parent::tearDown();
    }

    public function testFileCachePreservesJsonValuesAndExpiresEntries(): void
    {
        $store = new FileCacheStore($this->temporaryDirectory());
        $store->put('null-value', null);
        $store->put('user:1', ['name' => 'Ada', 'active' => true], 60);

        self::assertTrue($store->has('null-value'));
        self::assertNull($store->get('null-value', 'fallback'));
        self::assertSame(['name' => 'Ada', 'active' => true], $store->get('user:1'));

        $store->put('expired', 'value', 0);
        self::assertFalse($store->has('expired'));
        self::assertSame('fallback', $store->get('expired', 'fallback'));
        self::assertTrue($store->delete('user:1'));
        self::assertFalse($store->delete('user:1'));
    }

    public function testCacheManagerSupportsNamedStoresRememberAndProviderIntegration(): void
    {
        $default = new FileCacheStore($this->temporaryDirectory());
        $other = new FileCacheStore($this->temporaryDirectory());
        $application = new Application();
        $application->register(new CacheServiceProvider([
            'default' => $default,
            'other' => $other,
        ]));
        $application->boot();

        $manager = $application->container()->get(CacheManager::class);
        $calls = 0;
        self::assertSame('computed', $manager->remember('result', static function () use (&$calls): string {
            $calls++;

            return 'computed';
        }));
        self::assertSame('computed', $manager->remember('result', static function () use (&$calls): string {
            $calls++;

            return 'different';
        }));
        $manager->put('value', 42, null, 'other');

        self::assertSame(1, $calls);
        self::assertSame(42, $manager->get('value', null, 'other'));
        self::assertInstanceOf(CacheStoreInterface::class, $application->container()->get(CacheStoreInterface::class));

        $manager->clear();
        self::assertFalse($manager->has('result'));
        self::assertSame(42, $manager->get('value', null, 'other'));
    }

    public function testCacheRejectsInvalidTtlsAndValues(): void
    {
        $store = new FileCacheStore($this->temporaryDirectory());
        try {
            $store->put('negative-ttl', 'value', -1);
            self::fail('Negative TTL values should be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        $store->put('invalid-json', "\xB1\x31");
    }

    public function testEventDispatcherSupportsInheritancePriorityAndProviderIntegration(): void
    {
        $application = new Application();
        $application->register(new EventServiceProvider());
        $application->boot();
        $dispatcher = $application->container()->get(EventDispatcher::class);
        $calls = [];

        $dispatcher->listen(Phase9EventContract::class, static function (object $event) use (&$calls): void {
            $calls[] = 'interface';
        });
        $dispatcher->listen(Phase9BaseEvent::class, static function (object $event) use (&$calls): void {
            $calls[] = 'base';
        }, 5);
        $dispatcher->listen(Phase9Event::class, static function (Phase9Event $event) use (&$calls): void {
            $calls[] = 'specific';
        }, 5);

        $event = new Phase9Event();
        self::assertSame($event, $dispatcher->dispatch($event));
        self::assertSame(['base', 'specific', 'interface'], $calls);

        $dispatcher->listen(Phase9Event::class, static function (object $event) use (&$calls): void {
            $calls[] = 'late';
        }, 10);
        $calls = [];
        $dispatcher->dispatch($event);
        self::assertSame(['late', 'base', 'specific', 'interface'], $calls);
    }

    public function testQueueProcessesJobsInFifoOrderAndCanBeResolvedFromProvider(): void
    {
        $queue = new InMemoryQueue();
        $application = new Application();
        $application->register(new QueueServiceProvider($queue));
        $application->boot();
        $manager = $application->container()->get(QueueManager::class);
        $processed = new Phase9ProcessedJobs();

        $manager->dispatch(new Phase9TestJob('first', $processed));
        $manager->dispatch(new Phase9TestJob('second', $processed));

        self::assertSame(2, $manager->work(2));
        self::assertSame(['first', 'second'], $processed->jobs);
        self::assertSame(0, $manager->pending());
        self::assertFalse($manager->runNext());
    }

    public function testQueuePropagatesJobFailures(): void
    {
        $manager = new QueueManager(new InMemoryQueue());
        $manager->dispatch(new Phase9FailingJob());

        $this->expectException(RuntimeException::class);
        $manager->runNext();
    }

    public function testLocalFilesystemCreatesReadsAndDeletesConfinedFiles(): void
    {
        $root = $this->temporaryDirectory();
        $filesystem = new LocalFilesystem($root);

        $filesystem->write('reports/2026/summary.txt', 'report data');
        self::assertTrue($filesystem->exists('reports/2026/summary.txt'));
        self::assertSame('report data', $filesystem->read('reports/2026/summary.txt'));
        self::assertSame(11, $filesystem->size('reports/2026/summary.txt'));
        self::assertTrue($filesystem->delete('reports/2026/summary.txt'));
        self::assertFalse($filesystem->exists('reports/2026/summary.txt'));
        self::assertFalse($filesystem->delete('reports/2026/summary.txt'));
    }

    public function testLocalFilesystemRejectsTraversalAndAbsolutePaths(): void
    {
        $filesystem = new LocalFilesystem($this->temporaryDirectory());

        foreach ([
            '../outside.txt',
            'nested/../../outside.txt',
            'C:/outside.txt',
            '/outside.txt',
            'reports/CON.txt',
        ] as $path) {
            try {
                $filesystem->write($path, 'not allowed');
                self::fail(sprintf('Unsafe storage path "%s" should be rejected.', $path));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testCacheTagsAndAtomicLocksWorkWithFileAdapters(): void
    {
        $store = new FileCacheStore($this->temporaryDirectory());
        $tagged = new CacheTagManager($store, ['users', 'public']);
        $tagged->put('user:1', ['name' => 'Ada'], 60);
        $tagged->put('user:2', ['name' => 'Grace'], 60);

        self::assertSame(['name' => 'Ada'], $store->get('user:1'));
        self::assertGreaterThanOrEqual(1, $tagged->invalidate());
        self::assertFalse($store->has('user:1'));
        self::assertFalse($store->has('user:2'));

        $lock = new FileAtomicLock($this->temporaryDirectory());
        self::assertTrue($lock->acquire('report:1', 60));
        self::assertFalse($lock->acquire('report:1', 60));
        self::assertTrue($lock->release('report:1'));
        self::assertFalse($lock->isLocked('report:1'));
    }

    public function testMailMessagesAttachmentsAndArrayTransportWork(): void
    {
        $transport = new ArrayMailTransport();
        $mailer = new Mailer($transport);
        $message = new MailMessage(
            'Test subject',
            ['ada@example.test'],
            'Plain text',
            '<p>HTML</p>',
            [new MailAttachment('report.txt', 'report', 'text/plain')]
        );
        $mailer->send($message);

        self::assertSame([$message], $transport->messages());

        try {
            new MailMessage(
                "subject\r\nBcc: attacker@example.test",
                ['ada@example.test'],
                'Plain text'
            );
            self::fail('Mail subjects must not contain header line breaks.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            new MailMessage(
                'Test subject',
                ['ada@example.test'],
                'Plain text',
                null,
                [],
                ["X-Test\r\nBcc" => 'invalid']
            );
            self::fail('Mail headers must not contain invalid names or line breaks.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    public function testRetryableQueueJobsAndFailedJobStoreAreSupported(): void
    {
        $processed = new Phase9ProcessedJobs();
        $queue = new InMemoryQueue();
        $failed = new InMemoryFailedJobStore();
        $manager = new QueueManager($queue, $failed);
        $job = new Phase9RetryableJob($processed);
        $manager->dispatch($job);

        self::assertTrue($manager->runNext());
        self::assertTrue($manager->runNext());
        self::assertCount(0, $failed->all());
        self::assertSame(['retry'], $processed->jobs);
    }

    public function testEventSubscribersRegisterListeners(): void
    {
        Phase9EventSubscriber::$calls = 0;
        $dispatcher = new EventDispatcher();
        $subscriber = new Phase9EventSubscriber();
        $dispatcher->subscribe($subscriber);
        $calls = [];
        $dispatcher->listen(Phase9Event::class, static function (object $event) use (&$calls): void {
            $calls[] = 'second';
        });

        $dispatcher->dispatch(new Phase9Event());
        self::assertSame(1, Phase9EventSubscriber::$calls);
        self::assertSame(['second'], $calls);
    }

    public function testFilesystemProviderRegistersTheConfiguredAdapter(): void
    {
        $application = new Application();
        $application->register(new FilesystemServiceProvider($this->temporaryDirectory()));
        $application->boot();
        $filesystem = $application->container()->get(FilesystemInterface::class);

        self::assertInstanceOf(LocalFilesystem::class, $filesystem);
    }

    private function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'earjon-phase9-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) {
            self::fail('A temporary directory could not be created.');
        }
        $this->temporaryDirectories[] = $directory;

        return $directory;
    }
}

interface Phase9EventContract
{
}

class Phase9BaseEvent
{
}

final class Phase9Event extends Phase9BaseEvent implements Phase9EventContract
{
}

final class Phase9TestJob implements JobInterface
{
    public function __construct(
        private readonly string $name,
        private readonly Phase9ProcessedJobs $processed
    ) {
    }

    public function handle(): void
    {
        $this->processed->jobs[] = $this->name;
    }
}

final class Phase9ProcessedJobs
{
    /** @var list<string> */
    public array $jobs = [];
}

final class Phase9FailingJob implements JobInterface
{
    public function handle(): void
    {
        throw new RuntimeException('Job failure should propagate.');
    }
}

final class Phase9RetryableJob implements RetryableJobInterface
{
    private int $attempt = 0;

    public function __construct(private readonly Phase9ProcessedJobs $processed)
    {
    }

    public function handle(): void
    {
        $this->attempt++;
        if ($this->attempt === 1) {
            throw new RuntimeException('Retry once.');
        }
        $this->processed->jobs[] = 'retry';
    }

    public function maxAttempts(): int
    {
        return 2;
    }

    public function retryDelaySeconds(): int
    {
        return 0;
    }

    public function timeoutSeconds(): ?int
    {
        return 30;
    }
}

final class Phase9EventSubscriber implements EventSubscriberInterface
{
    public static int $calls = 0;

    public function subscribe(EventDispatcher $dispatcher): void
    {
        $dispatcher->listen(Phase9Event::class, static function (): void {
            self::$calls++;
        });
    }
}
