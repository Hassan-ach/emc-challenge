<?php

declare(strict_types=1);

namespace App\I18n;

final class Locales
{
    public const DEFAULT = 'fr';

    /** @var list<string> */
    public const SUPPORTED = ['fr', 'en', 'ar'];

    public static function isSupported(string $locale): bool
    {
        return in_array($locale, self::SUPPORTED, true);
    }

    public static function direction(string $locale): string
    {
        return $locale === 'ar' ? 'rtl' : 'ltr';
    }
}
