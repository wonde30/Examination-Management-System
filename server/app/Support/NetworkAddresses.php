<?php

declare(strict_types=1);

namespace App\Support;

final class NetworkAddresses
{
    /** Accepts a bare IPv4/IPv6 address or an IPv4/IPv6 CIDR block. */
    public static function valid(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return false;
        }
        if (! str_contains($value, '/')) {
            return filter_var($value, FILTER_VALIDATE_IP) !== false;
        }
        $parts = explode('/', $value, 2);
        if (! filter_var($parts[0], FILTER_VALIDATE_IP) || ! preg_match('/^\d{1,3}$/D', $parts[1])) {
            return false;
        }
        $bits = (int) $parts[1];
        $max = str_contains($parts[0], ':') ? 128 : 32;

        return $bits >= 0 && $bits <= $max;
    }

    /** True when $ip is covered by any allowlist entry (exact address or CIDR block). */
    public static function contains(array $cidrs, string $ip): bool
    {
        $address = @inet_pton(trim($ip));
        if ($address === false) {
            return false;
        }
        foreach ($cidrs as $entry) {
            $entry = trim((string) $entry);
            if ($entry === '' || ! self::valid($entry)) {
                continue;
            }
            if (! str_contains($entry, '/')) {
                if ((@inet_pton($entry) ?: '') === $address) {
                    return true;
                }
                continue;
            }
            [$base, $bits] = explode('/', $entry, 2);
            $network = @inet_pton($base);
            $bits = (int) $bits;
            if ($network === false || strlen($network) !== strlen($address) || $bits < 0 || $bits > strlen($address) * 8) {
                continue;
            }
            $bytes = intdiv($bits, 8);
            $remainder = $bits % 8;
            if (substr_compare($network, $address, 0, $bytes) !== 0) {
                continue;
            }
            if ($remainder === 0 || ((ord($network[$bytes]) ^ ord($address[$bytes])) >> (8 - $remainder)) === 0) {
                return true;
            }
        }

        return false;
    }
};
