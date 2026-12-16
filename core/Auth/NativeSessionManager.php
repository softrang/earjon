<?php

declare(strict_types=1);

namespace Earjon\Auth;

use InvalidArgumentException;
use RuntimeException;

final class NativeSessionManager implements SessionInterface
{
    public function __construct(
        private readonly string $name = 'earjon_session',
        private readonly bool $secure = true,
        private readonly string $sameSite = 'Lax',
        private readonly string $path = '/'
    ) {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $name) !== 1) {
            throw new InvalidArgumentException('Session names must be valid identifiers.');
        }
        if (!in_array($sameSite, ['Lax', 'Strict', 'None'], true)
            || ($sameSite === 'None' && !$secure)) {
            throw new InvalidArgumentException('Session SameSite must be Lax, Strict, or Secure None.');
        }
        if (!str_starts_with($path, '/') || preg_match('/[\x00-\x20\x7f;]/', $path) === 1) {
            throw new InvalidArgumentException('The session cookie path is invalid.');
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->start();

        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->assertKey($key);
        $this->start();
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        $this->assertKey($key);
        $this->start();
        unset($_SESSION[$key]);
    }

    public function regenerate(): void
    {
        $this->start();
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('The session identifier could not be regenerated.');
        }
    }

    public function invalidate(): void
    {
        $this->start();
        $_SESSION = [];
        $this->regenerate();
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (session_name() !== $this->name) {
                throw new RuntimeException('A different PHP session is already active.');
            }

            return;
        }
        if (headers_sent($file, $line)) {
            throw new RuntimeException(sprintf('The session cannot start after output at %s:%d.', $file, $line));
        }

        session_name($this->name);
        $options = [
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'use_trans_sid' => 0,
            'cookie_lifetime' => 0,
            'cookie_path' => $this->path,
            'cookie_secure' => $this->secure,
            'cookie_httponly' => true,
            'cookie_samesite' => $this->sameSite,
        ];
        if (!session_start($options)) {
            throw new RuntimeException('The PHP session could not be started.');
        }
    }

    private function assertKey(string $key): void
    {
        if ($key === '') {
            throw new InvalidArgumentException('Session keys must not be empty.');
        }
    }
}
