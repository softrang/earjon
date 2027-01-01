# Authentication

EARJON authentication is an opt-in composition of a user provider, password hasher, session interface, and `AuthManager`.

```php
$auth = new AuthManager(
    $userProvider,
    $session,
    new PasswordHasher(PASSWORD_BCRYPT, ['cost' => 12]),
);

$user = $auth->attempt('ada@example.test', $password);
```

Successful logins regenerate the session identifier. Logout invalidates the session.

## Login attempt protection

```php
$protector = new LoginAttemptProtector(
    new InMemoryLoginAttemptStore(),
    5,
    900
);

$auth = new AuthManager(
    $userProvider,
    $session,
    $hasher,
    $protector,
);
```

The store interface allows applications to replace the process-local implementation with shared or durable storage.

## Password reset and email verification

Use `SecurityTokenManager` to generate single-purpose, hashed, expiring tokens:

```php
$tokens = new SecurityTokenManager(new InMemorySecurityTokenStore(), 3600);
$auth = new AuthManager(
    $userProvider,
    $session,
    $hasher,
    null,
    $tokens
);

$reset = $auth->issuePasswordResetToken($identifier);
$auth->consumePasswordResetToken($identifier, $reset);

$verification = $auth->issueEmailVerificationToken($identifier);
$auth->verifyEmailToken($identifier, $verification);
```

Token values are returned once to applications for delivery. Only SHA-256 hashes are stored in the store contract.

## Remember-me

```php
$remember = $auth->issueRememberMeToken($identifier);
$user = $auth->consumeRememberMeToken($identifier, $remember);
```

Consumed remember-me tokens cannot be reused. Production applications should use a signed, durable, revocable token store and secure cookie handling.

## API bearer tokens

```php
$tokens = new ApiTokenManager();
$rawToken = $tokens->issue($user, ['posts.update']);

$middleware = new ApiTokenMiddleware($tokens);
```

The middleware requires `Authorization: Bearer <64-character-token>`. Raw token values are not stored by `ApiTokenManager`.
