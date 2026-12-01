<?php

declare(strict_types=1);

namespace App\Tests\Service\Money;

use App\Service\Money\Cents;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CentsTest extends TestCase
{
    #[DataProvider('decimalProvider')]
    public function testParsesDecimalStringsToCents(string $decimal, int $expected): void
    {
        self::assertSame($expected, Cents::fromDecimal($decimal));
    }

    public static function decimalProvider(): array
    {
        return [
            'simple' => ['160.00', 16000],
            'leading zero' => ['0.250', 25],
            'no integer part dot' => ['0.99', 99],
            'large' => ['1234.56', 123456],
            'rounded third digit' => ['1.005', 101],
            'not rounded below half' => ['1.004', 100],
            'negative' => ['-2.50', -250],
            'plus sign' => ['+3.20', 320],
        ];
    }

    #[DataProvider('millimesProvider')]
    public function testParsesDecimalStringsToMillimes(string $decimal, int $expected): void
    {
        self::assertSame($expected, Cents::fromDecimalToMillimes($decimal));
    }

    public static function millimesProvider(): array
    {
        return [
            'rate' => ['0.725', 725],
            'truncation digit up' => ['2.9955', 2996],
        ];
    }

    public function testFormatsCentsBackToDecimal(): void
    {
        self::assertSame('160.00', Cents::toDecimal(16000));
        self::assertSame('0.00', Cents::toDecimal(0));
        self::assertSame('0.800', Cents::toPerKmDecimal(80));
    }

    #[DataProvider('garbageProvider')]
    public function testRefusesGarbage(string $decimal): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Cents::fromDecimal($decimal);
    }

    public static function garbageProvider(): array
    {
        return [
            'letters' => ['abc'],
            'empty' => [''],
            'double dot' => ['1.2.3'],
            'space in number' => ['1 000'],
        ];
    }
}
