<?php

namespace App\Domain\Ledger;

use RuntimeException;

class LedgerException extends RuntimeException
{
    public static function insufficient(string $code): self
    {
        return new self("Hisobda mablag‘ yetarli emas: $code", 1);
    }

    public static function frozen(string $code): self
    {
        return new self("Hisob muzlatilgan: $code", 2);
    }

    public static function idempotencyMismatch(string $key): self
    {
        return new self("Idempotentlik kaliti boshqa mazmun bilan qayta ishlatildi: $key", 3);
    }

    public function isInsufficientFunds(): bool
    {
        return $this->getCode() === 1;
    }
}
