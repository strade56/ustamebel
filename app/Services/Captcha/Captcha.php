<?php

namespace App\Services\Captcha;

interface Captcha
{
    /** @param  string  $token  brauzerdagi vidjet bergan bir martalik belgi */
    public function verify(string $token): bool;
}
