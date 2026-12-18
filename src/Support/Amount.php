<?php

declare(strict_types=1);

namespace Zatca\Support;

/**
 * Number formatting for invoice values.
 *
 * ZATCA expects monetary amounts with two decimals, and UBL allows up to six
 * decimals on a quantity.
 */
final class Amount
{
    public static function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    public static function quantity(float $value): string
    {
        return number_format($value, 6, '.', '');
    }

    public static function percent(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
