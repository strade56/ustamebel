<?php

namespace App\Support;

/** O‘zbekiston raqami: saqlash "998901234567", ko‘rsatish "+998 90 123 45 67". */
final class Phone
{
    /** Har qanday yozuvni normallashtiradi; noto‘g‘ri bo‘lsa null. */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);
        if (strlen($digits) === 9) {
            $digits = '998'.$digits;
        }

        return preg_match('/^998\d{9}$/', $digits) ? $digits : null;
    }

    public static function format(string $normalized): string
    {
        return preg_replace('/^998(\d{2})(\d{3})(\d{2})(\d{2})$/', '+998 $1 $2 $3 $4', $normalized) ?? $normalized;
    }
}
