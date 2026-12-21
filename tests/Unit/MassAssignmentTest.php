<?php

/**
 * SEC-19: modellarda `$guarded = []` — shuning uchun kontrollerlar modelga xom so‘rov ma’lumotini bermasligi shart.
 * Faqat `validate()` qaytargan oq ro‘yxat (yoki qo‘lda yig‘ilgan massiv) uzatiladi.
 */
it('never passes raw request data into model create/update/fill', function () {
    $bad = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app/Http')) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $code = file_get_contents($file->getPathname());
        if (preg_match('/(create|update|fill|forceFill|updateOrCreate|firstOrCreate)\(\s*(\.\.\.)?\s*\$request->(all|post|input|except)\(\s*\)/', $code)) {
            $bad[] = $file->getPathname();
        }
    }

    expect($bad)->toBe([]);
});
