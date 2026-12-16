<?php

declare(strict_types=1);

use Earjon\Container\Container;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

$routeCount = $argv[1] ?? '1000';
$iterations = $argv[2] ?? '10000';
if (filter_var($routeCount, FILTER_VALIDATE_INT) === false
    || filter_var($iterations, FILTER_VALIDATE_INT) === false
    || (int) $routeCount < 1
    || (int) $iterations < 1) {
    fwrite(STDERR, "Usage: php benchmarks/route-dispatch.php [route-count>0] [iterations>0]\n");
    exit(2);
}
$routeCount = (int) $routeCount;
$iterations = (int) $iterations;
$router = new Router(new Container());

$registrationStarted = hrtime(true);
for ($index = 0; $index < $routeCount; $index++) {
    $router->get('/bench/' . $index, static fn (): Response => Response::text('ok'));
}
$registrationMilliseconds = (hrtime(true) - $registrationStarted) / 1_000_000;

$request = Request::create('GET', '/bench/' . ($routeCount - 1));
$dispatchStarted = hrtime(true);
for ($index = 0; $index < $iterations; $index++) {
    $response = $router->dispatch($request);
    if ($response->statusCode() !== 200) {
        throw new RuntimeException('The benchmark route did not dispatch successfully.');
    }
}
$dispatchNanoseconds = hrtime(true) - $dispatchStarted;
$dispatchSeconds = $dispatchNanoseconds / 1_000_000_000;

echo json_encode([
    'routes' => $routeCount,
    'iterations' => $iterations,
    'registration_ms' => round($registrationMilliseconds, 3),
    'dispatch_ms' => round($dispatchNanoseconds / 1_000_000, 3),
    'dispatches_per_second' => $dispatchSeconds > 0 ? (int) round($iterations / $dispatchSeconds) : null,
    'peak_memory_bytes' => memory_get_peak_usage(true),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
