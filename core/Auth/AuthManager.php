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
        private readonly PasswordHasher $hasher
    ) {
    }

    public function attempt(string $identifier, string $password): ?AuthenticatableInterface
    {
        if ($identifier === '' || $password === '') {
            return null;
        }

        $user = $this->users->findByIdentifier($identifier);
        if ($user === null || !$this->hasher->verify($password, $user->passwordHash())) {
            return null;
        }

        $this->login($user);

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
