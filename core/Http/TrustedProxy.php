<?php

declare(strict_types=1);

namespace Earjon\Http;

use InvalidArgumentException;

final readonly class TrustedProxy
{
    /** @param list<string> $trusted */
    public function __construct(private array $trusted)
    {
        foreach ($trusted as $proxy) {
            $address = str_contains($proxy, '/') ? explode('/', $proxy, 2)[0] : $proxy;
            if (filter_var($address, FILTER_VALIDATE_IP) === false) {
                throw new InvalidArgumentException('Trusted proxy addresses must be valid IP addresses or CIDR ranges.');
            }
        }
    }

    public function resolve(Request $request): Request
    {
        $remoteAddress = $request->server('REMOTE_ADDR');
        if (!is_string($remoteAddress) || !$this->isTrusted($remoteAddress)) {
            return $request;
        }

        $forwardedFor = $request->header('x-forwarded-for');
        if (is_string($forwardedFor) && $forwardedFor !== '') {
            $first = trim(explode(',', $forwardedFor, 2)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                $request = $request->withAttribute('_client_ip', $first);
            }
        }

        $forwardedProto = $request->header('x-forwarded-proto');
        if (is_string($forwardedProto)) {
            $protocol = strtolower(trim(explode(',', $forwardedProto, 2)[0]));
            if (in_array($protocol, ['http', 'https'], true)) {
                $request = $request->withAttribute('_scheme', $protocol);
            }
        }

        return $request;
    }

    private function isTrusted(string $address): bool
    {
        foreach ($this->trusted as $trusted) {
            [$network, $prefix] = array_pad(explode('/', $trusted, 2), 2, null);
            if ($prefix === null) {
                if ($address === $network) {
                    return true;
                }
                continue;
            }
            if (self::matchesCidr($address, $network, (int) $prefix)) {
                return true;
            }
        }

        return false;
    }

    private static function matchesCidr(string $address, string $network, int $prefix): bool
    {
        $addressPacked = @inet_pton($address);
        $networkPacked = @inet_pton($network);
        if ($addressPacked === false || $networkPacked === false
            || strlen($addressPacked) !== strlen($networkPacked)) {
            return false;
        }

        $bytes = intdiv($prefix, 8);
        $bits = $prefix % 8;
        if ($prefix < 0 || $prefix > strlen($networkPacked) * 8) {
            return false;
        }
        if (substr($addressPacked, 0, $bytes) !== substr($networkPacked, 0, $bytes)) {
            return false;
        }
        if ($bits === 0) {
            return true;
        }

        $mask = (0xff << (8 - $bits)) & 0xff;

        return (ord($addressPacked[$bytes]) & $mask) === (ord($networkPacked[$bytes]) & $mask);
    }
}
