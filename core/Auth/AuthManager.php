<?php

declare(strict_types=1);

namespace Earjon\Auth;

use InvalidArgumentException;

final class AuthManager
{
    private const SESSION_KEY = 'earjon.auth.identifier';

    public function __construct(
        private readonly UserProviderInterface $users,
        private readonly SessionInterface $session,
        private readonly PasswordHasher $hasher,
        private readonly ?LoginAttemptProtector $attemptProtector = null,
        private readonly ?SecurityTokenManager $securityTokens = null
    ) {
    }

    public function attempt(string $identifier, string $password): ?AuthenticatableInterface
    {
        if ($identifier === '' || $password === '') {
            return null;
        }
        if ($this->attemptProtector?->isLocked($identifier)) {
            return null;
        }

        $user = $this->users->findByIdentifier($identifier);
        if ($user === null || !$this->hasher->verify($password, $user->passwordHash())) {
            $this->attemptProtector?->recordFailure($identifier);
            return null;
        }

        $this->attemptProtector?->clear($identifier);
        $this->login($user);

        return $user;
    }

    public function issuePasswordResetToken(string $identifier): ?string
    {
        if ($this->securityTokens === null || $this->users->findByIdentifier($identifier) === null) {
            return null;
        }

        return $this->securityTokens->issue($identifier, 'password_reset');
    }

    public function consumePasswordResetToken(string $identifier, string $token): bool
    {
        return $this->securityTokens !== null
            && $this->securityTokens->consume($identifier, 'password_reset', $token);
    }

    public function issueEmailVerificationToken(string $identifier): ?string
    {
        if ($this->securityTokens === null || $this->users->findByIdentifier($identifier) === null) {
            return null;
        }

        return $this->securityTokens->issue($identifier, 'email_verification');
    }

    public function verifyEmailToken(string $identifier, string $token): bool
    {
        return $this->securityTokens !== null
            && $this->securityTokens->consume($identifier, 'email_verification', $token);
    }

    public function issueRememberMeToken(string $identifier): ?string
    {
        if ($this->securityTokens === null || $this->users->findByIdentifier($identifier) === null) {
            return null;
        }

        return $this->securityTokens->issue($identifier, 'remember_me');
    }

    public function consumeRememberMeToken(string $identifier, string $token): ?AuthenticatableInterface
    {
        if ($this->securityTokens === null
            || !$this->securityTokens->consume($identifier, 'remember_me', $token)) {
            return null;
        }
        $user = $this->users->findByIdentifier($identifier);
        if ($user !== null) {
            $this->login($user);
        }

        return $user;
    }

    public function login(AuthenticatableInterface $user): void
    {
        if ($user->identifier() === '') {
            throw new InvalidArgumentException('Authenticated users must have a non-empty identifier.');
        }

        $this->session->regenerate();
        $this->session->set(self::SESSION_KEY, $user->identifier());
    }

    public function user(): ?AuthenticatableInterface
    {
        $identifier = $this->session->get(self::SESSION_KEY);
        if (!is_string($identifier) || $identifier === '') {
            return null;
        }

        $user = $this->users->findByIdentifier($identifier);
        if ($user === null) {
            $this->session->remove(self::SESSION_KEY);
        }

        return $user;
    }

    public function logout(): void
    {
        $this->session->invalidate();
    }
}
