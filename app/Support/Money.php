<?php

namespace App\Support;

/**
 * Pul faqat butun son — tiyinda (1 so‘m = 100 tiyin). Float ishlatilmaydi.
 * Ko‘rsatish: "12 500 000 so‘m", qisqa oraliq: "7,8 – 9,4 mln so‘m".
 * resources/js/lib/format.ts bilan bir xil qoidalar.
 */
final class Money
{
    private const NBSP = "\u{00A0}";

    private const UNIT = [
        'uz' => ['som' => 'so‘m', 'mln' => 'mln'],
        'uz_Cyrl' => ['som' => 'сўм', 'mln' => 'млн'],
        'ru' => ['som' => 'сум', 'mln' => 'млн'],
    ];

    public static function fromSom(int $som): int
    {
        return $som * 100;
    }

    /** Tiyinni butun so‘mga yaxlitlaydi (yarmidan yuqoriga). */
    public static function toSom(int $tiyin): int
    {
        return intdiv($tiyin + ($tiyin >= 0 ? 50 : -50), 100);
    }

    /** 1250000000 -> "12 500 000" */
    public static function group(int $tiyin): string
    {
        $som = self::toSom($tiyin);
        $digits = number_format(abs($som), 0, '', self::NBSP);

        return ($som < 0 ? '−' : '').$digits;
    }

    public static function format(int $tiyin, ?string $locale = null): string
    {
        return self::group($tiyin).self::NBSP.self::unit($locale)['som'];
    }

    /** 0,1 mln aniqlikda: 786000000 -> "7,9"; butun bo‘lsa kasrsiz: "18" (preview: "18 – 24 mln") */
    public static function millions(int $tiyin): string
    {
        // 0,1 mln so‘m = 10 000 000 tiyin; yarmidan yuqoriga yaxlitlash
        $tenths = intdiv($tiyin + 5_000_000, 10_000_000);

        return intdiv($tenths, 10).($tenths % 10 ? ','.($tenths % 10) : '');
    }

    public static function range(int $lowTiyin, int $highTiyin, ?string $locale = null): string
    {
        $u = self::unit($locale);

        return self::millions($lowTiyin).' – '.self::millions($highTiyin).self::NBSP.$u['mln'].self::NBSP.$u['som'];
    }

    /** @return array{som: string, mln: string} */
    private static function unit(?string $locale): array
    {
        return self::UNIT[$locale ?? app()->getLocale()] ?? self::UNIT['uz'];
    }
}
