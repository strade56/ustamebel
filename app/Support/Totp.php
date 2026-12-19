<?php

namespace App\Support;

/** TOTP (RFC 6238): SHA-1, 6 raqam, 30 soniya — Google Authenticator va boshqalar bilan mos. */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $chunk) => self::ALPHABET[bindec($chunk)], str_split($bits, 5)));
    }

    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), 30);
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('N*', 0, $step), self::decode($secret), true);
        $o = ord($hash[19]) & 0xF;
        $n = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);

        return str_pad((string) ($n % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** Joriy va ±1 qadam (soat siljishi). Mos qadamni qaytaradi (qayta ishlatishni oldini olish uchun) yoki null. */
    public static function verify(string $secret, string $code, ?int $time = null): ?int
    {
        $now = self::step($time);
        foreach ([0, -1, 1] as $d) {
            if (hash_equals(self::code($secret, $now + $d), $code)) {
                return $now + $d;
            }
        }

        return null;
    }

    public static function uri(string $secret, string $account): string
    {
        return 'otpauth://totp/UstaMebel:'.rawurlencode($account).'?secret='.$secret.'&issuer=UstaMebel';
    }

    private static function decode(string $b32): string
    {
        $bits = '';
        foreach (str_split(strtoupper($b32)) as $c) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $byte) => chr(bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    }
}
