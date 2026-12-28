<?php

namespace App\Console\Commands;

use App\Domain\Ledger\LedgerAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Ledger yaxlitligi (ARCH-07): har tranzaksiya Σdebet=Σkredit, har hisob balansi yozuvlar yig‘indisiga teng. */
class LedgerVerify extends Command
{
    protected $signature = 'ledger:verify';

    protected $description = 'Ledger yaxlitligini tekshirish (har kuni)';

    public function handle(): int
    {
        $bad = DB::transaction(function () {
            // Yozuvlar va balans bitta suratdan o‘qiladi: shu payt kelgan to‘lov yolg‘on «critical» bermaydi (ARCH-113)
            if (DB::getDriverName() === 'pgsql' && DB::transactionLevel() === 1) {
                DB::statement('set transaction isolation level repeatable read');
            }

            return $this->mismatches();
        });

        foreach ($bad as $line) {
            Log::critical("[ledger:verify] $line");
            $this->error($line);
        }
        $this->info($bad ? 'Nomuvofiqliklar: '.count($bad) : 'Ledger toza');

        return $bad ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<string> */
    private function mismatches(): array
    {
        $bad = [];
        $unbalanced = DB::table('ledger_entries')->select('ledger_transaction_id')
            ->groupBy('ledger_transaction_id')
            ->havingRaw("sum(case side when 'debit' then amount_tiyin else -amount_tiyin end) <> 0")->pluck('ledger_transaction_id');
        foreach ($unbalanced as $id) {
            $bad[] = "tranzaksiya #$id: debet ≠ kredit";
        }

        $sums = DB::table('ledger_entries')->select('ledger_account_id', 'side', DB::raw('sum(amount_tiyin) as s'))->groupBy('ledger_account_id', 'side')->get()
            ->groupBy('ledger_account_id');
        foreach (LedgerAccount::all() as $acc) {
            $rows = $sums->get($acc->id, collect())->pluck('s', 'side');
            $opposite = $acc->normal_side === 'debit' ? 'credit' : 'debit';
            $expected = (int) ($rows[$acc->normal_side] ?? 0) - (int) ($rows[$opposite] ?? 0);
            if ($expected !== (int) $acc->balance_tiyin) {
                $bad[] = "hisob {$acc->code}: balans {$acc->balance_tiyin}, yozuvlar yig‘indisi $expected";
            }
        }

        return $bad;
    }
}
