# Infrastructure

EARJON separates infrastructure behind interfaces so applications can provide durable or distributed adapters.

## Queue

`QueueManager` dispatches `JobInterface` implementations and processes FIFO jobs. `RetryableJobInterface` adds retry count, delay, and timeout metadata.

```php
$manager = new QueueManager(
    new InMemoryQueue(),
    new InMemoryFailedJobStore()
);

$manager->dispatch($job);
$manager->work();
```

Failed jobs are recorded in the configured failed-job store. The bundled queue is process-local and should not be used for durable production workloads.

## Cache

`FileCacheStore` provides JSON file-backed cache storage. `CacheTagManager` invalidates groups of keys, and `FileAtomicLock` provides process-safe local lock files.

```php
$tagged = new CacheTagManager($store, ['users']);
$tagged->put('user:1', $user, 60);
$tagged->invalidate();

$lock = new FileAtomicLock($directory);
if ($lock->acquire('report:1', 30)) {
    // Run exclusive work.
    $lock->release('report:1');
}
```

Redis, Memcached, and distributed database cache implementations are adapter integrations rather than bundled guaranteed implementations.

## Mail

`Mailer` accepts `MailMessage` values and sends through `MailTransportInterface`.

```php
$mailer = new Mailer(new ArrayMailTransport());
$mailer->send(new MailMessage(
    'Welcome',
    'ada@example.test',
    'Welcome',
    '<p>Welcome</p>',
));
```

`SmtpTransport` supports plain SMTP/TLS negotiation, SMTP authentication, HTML/text bodies, headers, and attachments. It is not a complete enterprise mail delivery system and requires server-specific testing.

## Filesystem

`LocalFilesystem` confines reads and writes to a configured root and rejects traversal and symbolic-link escapes.

## Events

`EventDispatcher` supports listener priorities and inheritance matching. `EventSubscriberInterface` allows subscribers to register listeners. `QueuedListenerInterface` is a contract for listeners that convert events into queue jobs.
