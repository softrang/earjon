<?php

declare(strict_types=1);

namespace Earjon\Security;

use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;
use InvalidArgumentException;

final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    private const DEFAULT_HEADERS = [
        'x-content-type-options' => 'nosniff',
        'x-frame-options' => 'DENY',
        'referrer-policy' => 'strict-origin-when-cross-origin',
        'permissions-policy' => 'camera=(), microphone=(), geolocation=()',
        'content-security-policy' => "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'",
    ];

    /** @param array<string, string> $headers */
    public function __construct(
        private readonly array $headers = [],
        private readonly ?string $cspNonce = null
    )
    {
        foreach ($headers as $name => $value) {
            if (!is_string($name) || !is_string($value)) {
                throw new InvalidArgumentException('Security header names and values must be strings.');
            }
            new Response('', 200, [$name => $value]);
        }
        if ($cspNonce !== null && preg_match('/^[A-Za-z0-9+\/=_-]{16,128}$/D', $cspNonce) !== 1) {
            throw new InvalidArgumentException('CSP nonce values are invalid.');
        }
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $response = $handler->handle($request);
        foreach ([...self::DEFAULT_HEADERS, ...$this->normalizeHeaders($this->headers)] as $name => $value) {
            if ($name === 'content-security-policy' && $this->cspNonce !== null) {
                $value = str_replace("'self'", "'nonce-" . $this->cspNonce . "' 'self'", $value);
            }
            if ($response->header($name) === null) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }

    /** @param array<string, string> $headers
     *  @return array<string, string>
     */
    private function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower($name)] = $value;
        }

        return $normalized;
    }
}
