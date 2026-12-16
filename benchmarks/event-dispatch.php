<?php

declare(strict_types=1);

use Earjon\Events\EventDispatcher;

require dirname(__DIR__) . '/vendor/autoload.php';

$listenerCount = $argv[1] ?? '100';
$iterations = $argv[2] ?? '10000';
if (filter_var($listenerCount, FILTER_VALIDATE_INT) === false
    || filter_var($iterations, FILTER_VALIDATE_INT) === false
    || (int) $listenerCount < 1
    || (int) $iterations < 1) {
    fwrite(STDERR, "Usage: php benchmarks/event-dispatch.php [listener-count>0] [iterations>0]\n");
    exit(2);
}
$listenerCount = (int) $listenerCount;
$iterations = (int) $iterations;
$dispatcher = new EventDispatcher();
$calls = 0;
for ($index = 0; $index < $listenerCount; $index++) {
    $dispatcher->listen(
        Phase11BenchmarkEvent::class,
        static function (Phase11BenchmarkEvent $event) use (&$calls): void {
            $calls++;
        },
        $index % 7
    );
}

$event = new Phase11BenchmarkEvent();
$started = hrtime(true);
for ($index = 0; $index < $iterations; $index++) {
    $dispatcher->dispatch($event);
}
$elapsedNanoseconds = hrtime(true) - $started;
$expectedCalls = $listenerCount * $iterations;
if ($calls !== $expectedCalls) {
    throw new RuntimeException('The benchmark did not invoke every registered listener.');
}
$elapsedSeconds = $elapsedNanoseconds / 1_000_000_000;

echo json_encode([
    'listeners' => $listenerCount,
    'iterations' => $iterations,
    'calls' => $calls,
    'dispatch_ms' => round($elapsedNanoseconds / 1_000_000, 3),
    'events_per_second' => $elapsedSeconds > 0 ? (int) round($iterations / $elapsedSeconds) : null,
    'peak_memory_bytes' => memory_get_peak_usage(true),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;

final class Phase11BenchmarkEvent
{
}
