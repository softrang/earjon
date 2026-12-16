<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Auth\AuthManager;
use Earjon\Auth\AuthMiddleware;
use Earjon\Auth\AuthenticatableInterface;
use Earjon\Auth\AuthorizationMiddleware;
use Earjon\Auth\Authorizer;
use Earjon\Auth\PasswordHasher;
use Earjon\Auth\SessionInterface;
use Earjon\Auth\UserProviderInterface;
use Earjon\Http\HttpException;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\RequestHandlerInterface;
use Earjon\Security\CorsMiddleware;
use Earjon\Security\CsrfMiddleware;
use Earjon\Security\CsrfTokenManager;
use Earjon\Security\InMemoryRateLimitStore;
use Earjon\Security\RateLimitMiddleware;
use Earjon\Security\SecurityHeadersMiddleware;
use Earjon\Security\UploadedFileValidator;
use Earjon\Validation\ValidationException;
use Earjon\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SecurityTest extends TestCase
{
    public function testPasswordHashingAndSessionAuthentication(): void
    {
        $hasher = new PasswordHasher(PASSWORD_BCRYPT, ['cost' => 4]);
        $hash = $hasher->hash('correct horse battery staple');
        self::assertTrue($hasher->verify('correct horse battery staple', $hash));
        self::assertFalse($hasher->verify('wrong password', $hash));
        self::assertFalse($hasher->needsRehash($hash));
        self::assertTrue((new PasswordHasher(PASSWORD_BCRYPT, ['cost' => 5]))->needsRehash($hash));

        $user = new SecurityTestUser('user-1', $hash, ['editor']);
        $session = new SecurityTestSession();
        $auth = new AuthManager(new SecurityTestUserProvider($user), $session, $hasher);

        self::assertNull($auth->attempt('user-1', 'wrong password'));
        self::assertSame(0, $session->regenerations);
        self::assertSame($user, $auth->attempt('user-1', 'correct horse battery staple'));
        self::assertSame(1, $session->regenerations);
        self::assertSame($user, $auth->user());

        $request = new Request('GET', '/private');
        $response = (new AuthMiddleware($auth))->process(
            $request,
            new SecurityTestHandler(static fn (Request $request): Response =>
                Response::text($request->attribute(AuthMiddleware::USER_ATTRIBUTE)->identifier()))
        );
        self::assertSame('user-1', $response->body());

        $auth->logout();
        self::assertNull($auth->user());
        self::assertSame(1, $session->invalidations);
    }

    public function testAuthorizationPoliciesAndMiddlewareDenyByDefault(): void
    {
        $user = new SecurityTestUser('owner-1', 'unused', ['editor']);
        $authorizer = (new Authorizer())->define(
            'posts.update',
            static fn (AuthenticatableInterface $principal, string $owner): bool => $principal->identifier() === $owner
        );
        self::assertTrue($authorizer->allows($user, 'posts.update', 'owner-1'));
        self::assertFalse($authorizer->allows($user, 'posts.delete', 'owner-1'));

        $middleware = new AuthorizationMiddleware($authorizer, 'posts.update', ['owner-2']);
        $request = (new Request('PATCH', '/posts/1'))
            ->withAttribute(AuthMiddleware::USER_ATTRIBUTE, $user);
        $response = $middleware->process($request, new SecurityTestHandler(
            static fn (): Response => Response::text('updated')
        ));
        self::assertSame(403, $response->statusCode());
        self::assertSame('forbidden', json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR)['error']['code']);
    }

    public function testCsrfTokensAreSessionBoundAndRequiredForUnsafeMethods(): void
    {
        $session = new SecurityTestSession();
        $tokens = new CsrfTokenManager($session);
        $token = $tokens->token();

        self::assertSame(64, strlen($token));
        self::assertTrue($tokens->verify($token));
        self::assertFalse($tokens->verify(str_repeat('0', 64)));

        $middleware = new CsrfMiddleware($tokens);
        $handler = new SecurityTestHandler(static fn (): Response => Response::text('ok'));
        self::assertSame(200, $middleware->process(new Request('GET', '/form'), $handler)->statusCode());
        self::assertSame(419, $middleware->process(new Request('POST', '/form'), $handler)->statusCode());
        self::assertSame(200, $middleware->process(
            new Request('POST', '/form', ['X-CSRF-Token' => $token]),
            $handler
        )->statusCode());
    }

    public function testSecurityHeadersUseSecureDefaultsWithoutOverwritingExplicitPolicies(): void
    {
        $middleware = new SecurityHeadersMiddleware([
            'Content-Security-Policy' => "default-src 'none'",
        ]);
        $response = $middleware->process(
            new Request('GET', '/'),
            new SecurityTestHandler(static fn (): Response => Response::html('<main>safe</main>'))
        );

        self::assertSame('nosniff', $response->header('x-content-type-options'));
        self::assertSame('DENY', $response->header('x-frame-options'));
        self::assertSame("default-src 'none'", $response->header('content-security-policy'));
        self::assertSame('strict-origin-when-cross-origin', $response->header('referrer-policy'));
    }

    public function testCorsPreflightChecksOriginsMethodsAndRequestedHeaders(): void
    {
        $middleware = new CorsMiddleware(
            ['https://client.example.test'],
            ['GET', 'POST'],
            ['Content-Type', 'X-CSRF-Token'],
            true
        );
        $preflight = $middleware->process(
            new Request('OPTIONS', '/api', [
                'Origin' => 'https://client.example.test',
                'Access-Control-Request-Method' => 'POST',
                'Access-Control-Request-Headers' => 'Content-Type, X-CSRF-Token',
            ]),
            new SecurityTestHandler(static fn (): Response => Response::text('should not run'))
        );

        self::assertSame(204, $preflight->statusCode());
        self::assertSame('https://client.example.test', $preflight->header('access-control-allow-origin'));
        self::assertSame('true', $preflight->header('access-control-allow-credentials'));
        self::assertSame('Origin', $preflight->header('vary'));

        $denied = $middleware->process(
            new Request('OPTIONS', '/api', [
                'Origin' => 'https://client.example.test',
                'Access-Control-Request-Method' => 'DELETE',
                'Access-Control-Request-Headers' => 'Content-Type',
            ]),
            new SecurityTestHandler(static fn (): Response => Response::text('should not run'))
        );
        self::assertSame(403, $denied->statusCode());

        $this->expectException(InvalidArgumentException::class);
        new CorsMiddleware(['*'], ['GET'], [], true);
    }

    public function testRateLimitsArePerIdentityAndReturnRetryHeaders(): void
    {
        $middleware = new RateLimitMiddleware(
            new InMemoryRateLimitStore(),
            1,
            60,
            static fn (Request $request): string => (string) $request->attribute('client_ip', 'anonymous')
        );
        $handler = new SecurityTestHandler(static fn (): Response => Response::text('ok'));
        $request = (new Request('GET', '/api'))->withAttribute('client_ip', '192.0.2.10');

        $first = $middleware->process($request, $handler);
        $limited = $middleware->process($request, $handler);
        $otherClient = $middleware->process(
            (new Request('GET', '/api'))->withAttribute('client_ip', '192.0.2.11'),
            $handler
        );

        self::assertSame('0', $first->header('x-ratelimit-remaining'));
        self::assertSame(429, $limited->statusCode());
        self::assertNotNull($limited->header('retry-after'));
        self::assertSame(200, $otherClient->statusCode());
    }

    public function testRateLimitStoreRejectsInvalidWindows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new InMemoryRateLimitStore())->hit('client', 0, time());
    }

    public function testValidationReturnsOnlyDeclaredDataAndRaisesFieldErrors(): void
    {
        $validator = new Validator();
        $clean = $validator->validate([
            'email' => 'ada@example.test',
            'age' => '37',
            'role' => 'editor',
            'untrusted' => 'discard me',
        ], [
            'email' => 'required|email',
            'age' => 'required|integer|min:18',
            'role' => 'in:reader,editor',
            'nickname' => 'nullable|string',
        ]);
        self::assertSame([
            'email' => 'ada@example.test',
            'age' => '37',
            'role' => 'editor',
        ], $clean);

        try {
            $validator->validate(['email' => 'not-an-email', 'age' => 10], [
                'email' => 'required|email',
                'age' => 'integer|min:18',
            ]);
            self::fail('Invalid input should raise a validation exception.');
        } catch (ValidationException $exception) {
            self::assertSame(422, $exception->statusCode());
            self::assertArrayHasKey('email', $exception->errors());
            self::assertArrayHasKey('age', $exception->errors());
        }
    }

    public function testUploadedFilesAreVerifiedByContentAndBoundedBySize(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'earjon-upload-');
        if ($path === false) {
            self::fail('A temporary upload fixture could not be created.');
        }

        try {
            file_put_contents($path, "safe upload\n");
            $record = [
                'name' => '..\\private\\note.txt',
                'tmp_name' => $path,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($path),
                'type' => 'image/png',
            ];
            $validator = new UploadedFileValidator(static fn (string $file): bool => is_file($file));
            $upload = $validator->validate($record, ['text/plain'], 100);
            self::assertSame('note.txt', $upload->originalName());
            self::assertSame('text/plain', $upload->mimeType());

            try {
                $validator->validate($record, ['image/png'], 100);
                self::fail('Client-provided MIME types must not override detected content.');
            } catch (HttpException $exception) {
                self::assertSame(415, $exception->statusCode());
            }

            try {
                $validator->validate($record, ['text/plain'], 1);
                self::fail('Uploads over the configured size limit must be rejected.');
            } catch (HttpException $exception) {
                self::assertSame(413, $exception->statusCode());
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}

final class SecurityTestSession implements SessionInterface
{
    public array $data = [];
    public int $regenerations = 0;
    public int $invalidations = 0;

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function regenerate(): void
    {
        $this->regenerations++;
    }

    public function invalidate(): void
    {
        $this->data = [];
        $this->invalidations++;
    }
}

final class SecurityTestUser implements AuthenticatableInterface
{
    /** @param list<string> $roles */
    public function __construct(
        private readonly string $userIdentifier,
        private readonly string $hash,
        private readonly array $userRoles
    ) {
    }

    public function identifier(): string
    {
        return $this->userIdentifier;
    }

    public function passwordHash(): string
    {
        return $this->hash;
    }

    public function roles(): array
    {
        return $this->userRoles;
    }
}

final class SecurityTestUserProvider implements UserProviderInterface
{
    public function __construct(private readonly AuthenticatableInterface $user)
    {
    }

    public function findByIdentifier(string $identifier): ?AuthenticatableInterface
    {
        return $identifier === $this->user->identifier() ? $this->user : null;
    }
}

final class SecurityTestHandler implements RequestHandlerInterface
{
    /** @param callable(Request): Response $callback */
    public function __construct(private readonly mixed $callback)
    {
    }

    public function handle(Request $request): Response
    {
        return ($this->callback)($request);
    }
}
