# Security

EARJON provides opt-in security middleware and primitives. Applications are responsible for composing middleware and choosing production storage for distributed services.

## Middleware

- `SecurityHeadersMiddleware`: secure default headers and optional CSP nonce.
- `CorsMiddleware`: origin, method, credential, header, and preflight policy.
- `CsrfMiddleware`: session-bound unsafe-method protection.
- `RateLimitMiddleware`: per-key request limits with retry headers.
- `AuthMiddleware`: session authentication.
- `AuthorizationMiddleware`: ability enforcement.
- `ApiTokenMiddleware`: bearer API authentication.

## Authorization

Policies and gates can be registered on `Authorizer`:

```php
$authorizer = (new Authorizer())
    ->gate('posts.update', fn ($user, $post) => $user->identifier() === $post->ownerId())
    ->permissions(
        (new RolePermissionRegistry())
            ->role('editor', 'posts.update', 'posts.view')
    );
```

Undefined abilities deny access.

## Security events

```php
$events = new SecurityEventDispatcher();
$events->listen(fn ($event) => $auditLog->write($event));
$events->dispatch('login.failed', $identifier, ['ip' => $request->clientIp()]);
```

## Production requirements

- Use HTTPS and secure session cookies.
- Use shared rate-limit and login-attempt stores across workers.
- Restrict CORS origins and credentials.
- Register CSRF middleware on unsafe state-changing routes.
- Configure trusted proxies explicitly.
- Use durable API/security token stores with rotation and revocation.
- Configure CSP nonces and avoid inline scripts.
- Protect logs and add security monitoring/retention.
