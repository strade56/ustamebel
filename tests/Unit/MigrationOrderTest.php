<?php

/** ARCH-112: eski migratsiyalar kelajak sana bilan nomlangan. Bugungi sana bilan yaratilgani toza bazada ularning oldida yurib qoladi. */
it('keeps new migrations after the existing ones', function () {
    $old = array_filter(glob(dirname(__DIR__, 2).'/database/migrations/*.php'), fn (string $f) => basename($f) <= '2027_01_24_000000_add_money_checks.php');

    expect($old)->toHaveCount(52, 'Yangi migratsiyaga eng oxirgi fayldan keyingi sanali nom bering.');
});
