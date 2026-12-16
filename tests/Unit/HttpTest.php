<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Http\ExceptionHandler;
use Earjon\Http\HttpException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class HttpTest extends TestCase
{
    public function testItParsesRequestUriAndKeepsAttributesImmutable(): void
    {
        $request = Request::create('post', '/items//3/?page=2', ['X-Trace' => 'abc'], 'payload');
        $withAttribute = $request->withAttribute('trace', 'value');

        self::assertSame('POST', $request->method());
        self::assertSame('/items/3', $request->path());
        self::assertSame('2', $request->query('page'));
        self::assertSame('abc', $request->header('x-trace'));
        self::assertSame('payload', $request->body());
        self::assertNull($request->attribute('trace'));
        self::assertSame('value', $withAttribute->attribute('trace'));
    }

    public function testItBuildsSafeJsonResponsesAndPreservesCustomContentType(): void
    {
        $response = Response::json(['message' => '<hello>'], 201, ['Content-Type' => 'application/problem+json']);
        $updated = $response->withHeader('X-Trace', 'abc');

        self::assertSame(201, $response->statusCode());
        self::assertSame('{"message":"<hello>"}', $response->body());
        self::assertSame('application/problem+json', $response->header('content-type'));
        self::assertNull($response->header('x-trace'));
        self::assertSame('abc', $updated->header('X-Trace'));
    }

    public function testExceptionHandlerLogsDetailedFailureAndReturnsGenericResponse(): void
    {
        $loggedExceptions = [];
        $exception = new RuntimeException('sensitive database detail');
        $handler = new ExceptionHandler(
            static function (Throwable $logged) use (&$loggedExceptions): void {
                $loggedExceptions[] = $logged;
            }
        );

        $response = $handler->handle($exception);

        self::assertSame(500, $response->statusCode());
        self::assertSame('Internal Server Error', $response->body());
        self::assertStringNotContainsString('sensitive database detail', $response->body());
        self::assertSame([$exception], $loggedExceptions);
    }

    public function testExceptionHandlerUsesHttpStatusWithoutExposingClientErrorMessage(): void
    {
        $response = (new ExceptionHandler(static function (Throwable $exception): void {
        }))->handle(new HttpException('private validation detail', 422));

        self::assertSame(422, $response->statusCode());
        self::assertSame('The request could not be completed.', $response->body());
    }

    public function testExceptionHandlerDoesNotSilenceLoggerFailures(): void
    {
        $handler = new ExceptionHandler(static function (Throwable $exception): void {
            throw new RuntimeException('logging failed');
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('logging failed');
        $handler->handle(new RuntimeException('request failed'));
    }

    public function testItParsesJsonRequestBodiesAndReportsMediaAndSyntaxErrors(): void
    {
        $request = Request::create(
            'POST',
            '/items',
            ['Content-Type' => 'application/vnd.earjon+json; charset=UTF-8'],
            '{"name":"Ada","active":true}'
        );

        self::assertSame(['name' => 'Ada', 'active' => true], $request->json());

        try {
            Request::create('POST', '/items', ['Content-Type' => 'text/plain'], '{"name":"Ada"}')->json();
            self::fail('Non-JSON request bodies should be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(415, $exception->statusCode());
            self::assertSame('unsupported_media_type', $exception->errorCode());
        }

        try {
            Request::create('POST', '/items', ['Content-Type' => 'application/json'], '{"name":')->json();
            self::fail('Malformed JSON should be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(400, $exception->statusCode());
            self::assertSame('invalid_json', $exception->errorCode());
        }
    }

    public function testItRejectsHeaderInjectionAndInvalidPaths(): void
    {
        try {
            Response::text('body')->withHeader('X-Test', "valid\r\ninjected: value");
            self::fail('Header line breaks should be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            Request::create('GET', '/items\\private');
            self::fail('Backslashes in request paths should be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        Request::create('GET', '/', ["X-Test" => "nul\0value"]);
    }
}
