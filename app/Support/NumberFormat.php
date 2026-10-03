<?php

namespace App\Support;

class NumberFormat
{
    /** Indonesian quantity with up to four decimals and no trailing zeros, e.g. `1.250,5`. */
    public static function quantity(float|int|string|null $quantity): string
    {
        return rtrim(rtrim(number_format((float) ($quantity ?? 0), 4, ',', '.'), '0'), ',');
    }
}
