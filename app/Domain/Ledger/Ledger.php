<?php

namespace App\Domain\Ledger;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Double-entry ledger (PLAN.md §3). Yagona yozish nuqtasi — post().
 * Invariantlar: Σdebet = Σkredit, summa > 0, idempotency_key unique, balans >= 0,
 * muzlatilgan hisobdan debet yo‘q, hisoblar id tartibida bloklanadi.
 */
class Ledger
{
    public const DEBIT = 'debit';

    public const CREDIT = 'credit';

    /**
     * @param  list<array{account:string, side:string, amount:int}>  $lines
     * @param  array<string, mixed>  $meta
     */
    public function post(string $key, string $type, array $lines, ?Model $subject = null, array $meta = []): LedgerTransaction
    {
        $this->validate($lines);
        $hash = $this->hash($type, $lines);

        if ($done = LedgerTransaction::firstWhere('idempotency_key', $key)) {
            return $this->same($done, $hash, $key);
        }

        try {
            return DB::transaction(function () use ($key, $type, $lines, $subject, $meta, $hash) {
                $tx = LedgerTransaction::create([
                    'idempotency_key' => $key,
                    'type' => $type,
                    'subject_type' => $subject?->getMorphClass(),
                    'subject_id' => $subject?->getKey(),
                    'meta' => $meta ?: null,
                    'payload_hash' => $hash,
                ]);

                $codes = array_values(array_unique(array_column($lines, 'account')));
                foreach ($codes as $code) {
                    LedgerAccount::firstOrCreate(['code' => $code], ['normal_side' => LedgerAccount::normalSideFor($code)]);
                }
                // Deadlock’siz: har doim id tartibida bloklash
                $accounts = LedgerAccount::whereIn('code', $codes)->orderBy('id')->lockForUpdate()->get()->keyBy('code');

                foreach ($lines as $line) {
                    $acc = $accounts[$line['account']];
                    if ($line['side'] === self::DEBIT && $acc->frozen_at) {
                        throw LedgerException::frozen($acc->code);
                    }
                    $acc->balance_tiyin += $line['side'] === $acc->normal_side ? $line['amount'] : -$line['amount'];
                    if ($acc->balance_tiyin < 0) {
                        throw LedgerException::insufficient($acc->code);
                    }
                    $tx->entries()->create(['ledger_account_id' => $acc->id, 'side' => $line['side'], 'amount_tiyin' => $line['amount']]);
                }
                $accounts->each->save();

                AuditLog::record('ledger.posted', $tx, ['meta' => ['type' => $type, 'key' => $key]]);

                return $tx;
            });
        } catch (UniqueConstraintViolationException) {
            // Parallel so‘rov xuddi shu kalit bilan bizdan oldin yozdi — natija bir xil
            return $this->same(LedgerTransaction::where('idempotency_key', $key)->firstOrFail(), $hash, $key);
        }
    }

    /** @param list<array{account:string, side:string, amount:int}> $lines */
    private function hash(string $type, array $lines): string
    {
        usort($lines, fn (array $a, array $b) => [$a['account'], $a['side'], $a['amount']] <=> [$b['account'], $b['side'], $b['amount']]);

        return hash('sha256', json_encode([$type, $lines], JSON_THROW_ON_ERROR));
    }

    /** Kalit bir xil: mazmun ham bir xil bo‘lsa — avvalgi natija; boshqacha bo‘lsa — jimgina yutmaymiz. */
    private function same(LedgerTransaction $done, string $hash, string $key): LedgerTransaction
    {
        if ($done->payload_hash !== null && $done->payload_hash !== $hash) {
            throw LedgerException::idempotencyMismatch($key);
        }

        return $done;
    }

    /**
     * Oddiy o‘tkazma: $from dan debet, $to ga kredit.
     *
     * @param  array<string, mixed>  $meta
     */
    public function transfer(string $key, string $type, string $from, string $to, int $amount, ?Model $subject = null, array $meta = []): LedgerTransaction
    {
        return $this->post($key, $type, [
            ['account' => $from, 'side' => self::DEBIT, 'amount' => $amount],
            ['account' => $to, 'side' => self::CREDIT, 'amount' => $amount],
        ], $subject, $meta);
    }

    public function balance(string $code): int
    {
        return (int) LedgerAccount::where('code', $code)->value('balance_tiyin');
    }

    public function freeze(string $code): void
    {
        LedgerAccount::firstOrCreate(['code' => $code], ['normal_side' => LedgerAccount::normalSideFor($code)])
            ->update(['frozen_at' => now()]);
    }

    public function unfreeze(string $code): void
    {
        LedgerAccount::where('code', $code)->update(['frozen_at' => null]);
    }

    /** @param list<array{account:string, side:string, amount:mixed}> $lines */
    private function validate(array $lines): void
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('Posting kamida ikki qatordan iborat bo‘lishi kerak');
        }
        $sum = [self::DEBIT => 0, self::CREDIT => 0];
        foreach ($lines as $l) {
            if (! in_array($l['side'], [self::DEBIT, self::CREDIT], true) || ! is_int($l['amount']) || $l['amount'] <= 0) {
                throw new InvalidArgumentException('Noto‘g‘ri qator: tomon debit/credit, summa musbat butun son bo‘lishi kerak');
            }
            $sum[$l['side']] += $l['amount'];
        }
        if ($sum[self::DEBIT] !== $sum[self::CREDIT]) {
            throw new InvalidArgumentException("Balanslanmagan posting: debet {$sum[self::DEBIT]} ≠ kredit {$sum[self::CREDIT]}");
        }
    }

    /** Hisob kodlari — bitta joyda. */
    public static function leadWallet(int $sellerId): string
    {
        return "seller:$sellerId:lead_wallet";
    }

    public static function sellerBalance(int $sellerId): string
    {
        return "seller:$sellerId:balance";
    }

    public static function escrow(int $orderId): string
    {
        return "escrow:order:$orderId";
    }

    public static function clearing(string $provider): string
    {
        return "clearing:$provider";
    }

    public const COMMISSION = 'platform:commission';

    public const REFUNDS = 'refunds:payable';

    /** Ustalarga yechilayotgan, provayder hali tasdiqlamagan pul. */
    public const PAYOUTS = 'payouts:payable';

    /** Ustalarga o‘tkazib bo‘lingan pul. Yechish kanali tanlanmagan, shuning uchun clearing:* dan ayrilmaydi: qoldiq = Σ clearing − shu hisob. */
    public const PAYOUTS_PAID = 'payouts:paid';
}
