<?php

declare(strict_types=1);

namespace Earjon\Security;

use Earjon\Auth\SessionInterface;
use RuntimeException;

final class CsrfTokenManager
{
    private const SESSION_KEY = 'earjon.csrf.token';

    public function __construct(private readonly SessionInterface $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1) {
            return $token;
        }

        try {
            $token = bin2hex(random_bytes(32));
        } catch (\Exception $exception) {
            throw new RuntimeException('A CSRF token could not be generated.', 0, $exception);
        }
        $this->session->set(self::SESSION_KEY, $token);

        return $token;
    }

    public function verify(?string $submitted): bool
    {
        if ($submitted === null || $submitted === '') {
            return false;
        }
        $stored = $this->session->get(self::SESSION_KEY);
        if (!is_string($stored) || preg_match('/^[a-f0-9]{64}$/D', $stored) !== 1) {
            return false;
        }

        return hash_equals($stored, $submitted);
    }
}
