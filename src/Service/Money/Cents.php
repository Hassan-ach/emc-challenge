<?php

declare(strict_types=1);

namespace App\Service\Money;

final class Cents
{
    public static function fromDecimal(string $decimal): int
    {
        return self::scaled($decimal, 2);
    }

    public static function fromDecimalToMillimes(string $decimal): int
    {
        return self::scaled($decimal, 3);
    }

    public static function toDecimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    public static function toPerKmDecimal(int $cents): string
    {
        return number_format($cents / 100, 3, '.', '');
    }

    private static function scaled(string $decimal, int $scale): int
    {
        $trimmed = trim($decimal);
        if (!preg_match('/^[+-]?\d+(\.\d+)?$/', $trimmed)) {
            throw new \InvalidArgumentException('Not a decimal amount: '.$decimal);
        }

        $negative = str_starts_with($trimmed, '-');
        $trimmed = ltrim($trimmed, '-');
        $parts = explode('.', $trimmed, 2);
        $units = (int) $parts[0];
        $fraction = str_pad(substr($parts[1] ?? '', 0, $scale), $scale, '0');
        $next = (int) (substr($parts[1] ?? '', $scale, 1));
        $value = $units * 10 ** $scale + (int) $fraction;
        if ($next >= 5) {
            ++$value;
        }

        return $negative ? -$value : $value;
    }
}
