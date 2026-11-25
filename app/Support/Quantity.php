<?php

namespace App\Support;

/**
 * Quantity input/output helpers.
 * Kurdish phone keyboards may type Eastern Arabic digits (٠-٩ / ۰-۹) and "٫" as the decimal mark;
 * these are turned into Western digits so "١٢٫٥" is read as 12.5 (spec: Western digits everywhere).
 */
class Quantity
{
    public const MAX = 100000;

    /** Normalise typed text to a plain Western-digit string ("" if empty). */
    public static function normalise(mixed $value): string
    {
        $value = trim((string) $value);
        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٫' => '.', ',' => '.',
        ]);

        return $value;
    }

    /** Show 12.50 as "12.5" and 3.00 as "3". */
    public static function format(float|string|null $value): string
    {
        $formatted = number_format((float) $value, 2, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }
}
