<?php

declare(strict_types=1);

namespace App\Support;

final class ProxyAddresses
{
    public static function valid(mixed $value): bool
    {
        if (! is_string($value) || $value === '') {
            return false;
        }
        $parts = explode('/', $value);
        if (count($parts) > 2 || ! filter_var($parts[0], FILTER_VALIDATE_IP)) {
            return false;
        }
        if (count($parts) === 1) {
            return true;
        }
        $maximum = str_contains($parts[0], ':') ? 128 : 32;

        return ctype_digit($parts[1]) && (int) $parts[1] >= 1 && (int) $parts[1] <= $maximum;
    }
}
