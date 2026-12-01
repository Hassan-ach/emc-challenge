<?php

declare(strict_types=1);

namespace App\Service\Routing;

final class Cents
{
    public static function fromDecimal(string $decimal): int
    {
        return self::scaled((string) $decimal, 2);
    }

    public static function fromDecimalToMillimes(string $decimal): int
    {
        return self::scaled((string) $decimal, 3);
    }

    private static function scaled(string $decimal, int $scale): int
    {
        $negative = str_starts_with($decimal, '-');
        $decimal = ltrim($decimal, '-+');
        $parts = explode('.', $decimal, 2);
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
