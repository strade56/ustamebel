<?php

use App\Support\Money;
use App\Support\Phone;

const NB = "\u{00A0}";

it('formats tiyin as grouped so‘m', function (int $tiyin, string $expected) {
    expect(str_replace(NB, ' ', Money::format($tiyin, 'uz')))->toBe($expected);
})->with([
    [1_250_000_000, '12 500 000 so‘m'],
    [430_000_000, '4 300 000 so‘m'],
    [0, '0 so‘m'],
    [99, '1 so‘m'],       // 0,99 so‘m -> yuqoriga
    [149, '1 so‘m'],      // 1,49 -> pastga
    [150, '2 so‘m'],      // 1,50 -> yuqoriga
    [-28_250_000, '−282 500 so‘m'],
]);

it('localizes the currency unit', function () {
    expect(str_replace(NB, ' ', Money::format(100_000, 'ru')))->toBe('1 000 сум')
        ->and(str_replace(NB, ' ', Money::format(100_000, 'uz_Cyrl')))->toBe('1 000 сўм');
});

it('formats a short million range like the design', function () {
    // Kalkulyator: 2400×2600×600, 3 eshik, LDSP -> base 8 550 000 -> 7 866 000 … 9 405 000
    expect(str_replace(NB, ' ', Money::range(786_600_000, 940_500_000, 'uz')))->toBe('7,9 – 9,4 mln so‘m')
        ->and(Money::millions(5_000_000))->toBe('0,1')
        ->and(Money::millions(4_999_999))->toBe('0,0')
        ->and(Money::millions(1_800_000_000))->toBe('18,0');
});

it('converts so‘m to tiyin without floats', function () {
    expect(Money::fromSom(8_600_000))->toBe(860_000_000)
        ->and(Money::toSom(860_000_049))->toBe(8_600_000);
});

it('normalizes and formats Uzbek phone numbers', function (?string $input, ?string $expected) {
    expect(Phone::normalize($input))->toBe($expected);
})->with([
    ['+998 90 123 45 67', '998901234567'],
    ['998901234567', '998901234567'],
    ['90 123-45-67', '998901234567'],
    ['+7 900 123 45 67', null],
    ['+998 90 123 45', null],
    [null, null],
]);

it('formats a stored phone for display', function () {
    expect(Phone::format('998901234567'))->toBe('+998 90 123 45 67');
});
