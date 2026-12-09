<?php

declare(strict_types=1);

namespace App\Support;

final class GradeDecimal
{
    public static function round(string $value, int $places): string
    {
        // All supported scores are nonnegative. BCMath keeps decimal work out of binary floats.
        $half = $places === 0 ? '0.5' : '0.'.str_repeat('0', $places).'5';

        return bcadd($value, $half, $places);
    }

    public static function four(string $value): string
    {
        return bcadd($value, '0', 4);
    }
}
