<?php

declare(strict_types=1);

namespace Earjon\Http;

use InvalidArgumentException;

final readonly class Cookie
{
    public function __construct(
        private string $name,
        private string $value,
        private int $maxAge = 0,
        private string $path = '/',
        private ?string $domain = null,
        private bool $secure = true,
        private bool $httpOnly = true,
        private string $sameSite = 'Lax'
    ) {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $name) !== 1) {
            throw new InvalidArgumentException('Cookie names must be valid identifiers.');
        }
        if (preg_match('/[\x00-\x20\x22\x2C\x3B\x5C\x7F]/', $value) === 1) {
            throw new InvalidArgumentException('Cookie values contain invalid characters.');
        }
        if ($path === '' || $path[0] !== '/' || str_contains($path, ';')) {
            throw new InvalidArgumentException('Cookie paths must be absolute paths.');
        }
        if ($domain !== null && (trim($domain) === '' || str_contains($domain, ';'))) {
            throw new InvalidArgumentException('Cookie domains are invalid.');
        }
        if (!in_array($sameSite, ['Lax', 'Strict', 'None'], true)
            || ($sameSite === 'None' && !$secure)) {
            throw new InvalidArgumentException('Cookie SameSite must be Lax, Strict, or Secure None.');
        }
    }

    public function name(): string
    {
        return $this->name;
    }

    public function value(): string
    {
        return $this->value;
    }

    public function toHeaderValue(): string
    {
        $parts = [$this->name . '=' . rawurlencode($this->value)];
        if ($this->maxAge !== 0) {
            $parts[] = 'Max-Age=' . $this->maxAge;
        }
        $parts[] = 'Path=' . $this->path;
        if ($this->domain !== null) {
            $parts[] = 'Domain=' . $this->domain;
        }
        if ($this->secure) {
            $parts[] = 'Secure';
        }
        if ($this->httpOnly) {
            $parts[] = 'HttpOnly';
        }
        $parts[] = 'SameSite=' . $this->sameSite;

        return implode('; ', $parts);
    }
}
