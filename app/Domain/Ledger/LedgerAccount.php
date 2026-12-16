<?php

namespace App\Domain\Ledger;

use Illuminate\Database\Eloquent\Model;

class LedgerAccount extends Model
{
    protected $guarded = [];

    protected $casts = ['frozen_at' => 'datetime', 'balance_tiyin' => 'integer'];

    /** Mijoz pullari (clearing) debet-normal, qolganlari — kredit-normal. */
    public static function normalSideFor(string $code): string
    {
        return str_starts_with($code, 'clearing:') ? 'debit' : 'credit';
    }
}
