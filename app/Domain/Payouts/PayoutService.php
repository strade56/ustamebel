<?php

namespace App\Domain\Payouts;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerException;
use App\Domain\Sellers\SellerNotifier;
use App\Models\AuditLog;
use App\Models\Payout;
use App\Models\Seller;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Balansdan ustaning hisobiga yechish: avval ledger (pul "yo‘lda"), keyin provayder; xato bo‘lsa balansga qaytadi. */
class PayoutService
{
    /** Eng kam yechish summasi (so‘m). */
    public const MIN_SOM = 50_000;

    public function __construct(private Ledger $ledger, private PayoutProvider $provider, private SellerNotifier $notifier) {}

    /**
     * Usta hisob raqamini kiritdi yoki almashtirdi: admin tasdiqlamaguncha pul yechilmaydi (SEC-09).
     *
     * @param  array{account: string, mfo: string, bank: string}  $account
     */
    public function setAccount(Seller $seller, array $account): void
    {
        DB::transaction(function () use ($seller, $account) {
            $seller = Seller::whereKey($seller->id)->lockForUpdate()->firstOrFail();
            if ($seller->payout_account == $account) {
                return;
            }
            $seller->forceFill(['payout_account' => $account, 'payout_card_brand' => 'bank', 'payout_card_last4' => substr($account['account'], -4), 'payout_enabled_at' => null])->save();
            AuditLog::record('payout.account_changed', $seller, ['meta' => ['last4' => $seller->payout_card_last4]]);
            $this->notifier->notify($seller, 'payout_account_changed', ['last4' => $seller->payout_card_last4]);
        });
    }

    /** Admin qarori. false — usta shu orada rekvizitni almashtirgan yoki u allaqachon ko‘rilgan. */
    public function reviewAccount(Seller $seller, User $admin, string $account, bool $approved, ?string $note): bool
    {
        return DB::transaction(function () use ($seller, $admin, $account, $approved, $note) {
            $seller = Seller::whereKey($seller->id)->lockForUpdate()->firstOrFail();
            if ($seller->canWithdraw() || ($seller->payout_account['account'] ?? null) !== $account) {
                return false;
            }
            $last4 = $seller->payout_card_last4;
            $seller->forceFill($approved ? ['payout_enabled_at' => now()] : ['payout_account' => null, 'payout_card_brand' => null, 'payout_card_last4' => null])->save();
            $result = $approved ? 'account_approved' : 'account_rejected';
            AuditLog::record("payout.$result", $seller, ['actor_id' => $admin->id, 'meta' => ['last4' => $last4, 'note' => $note]]);
            $this->notifier->notify($seller, "payout_$result", ['last4' => $last4, 'note' => (string) $note]);

            return true;
        });
    }

    /** @param int|null $amount tiyin; null — balansdagi butun so‘m */
    public function request(Seller $seller, ?int $amount = null, string $source = 'manual'): Payout
    {
        $balance = $this->ledger->balance(Ledger::sellerBalance($seller->id));
        $amount ??= $balance - $balance % 100; // ekrandagi va o‘tkaziladigan summa bir xil bo‘lsin; tiyin qoldig‘i balansda qoladi
        $this->validate($seller, $amount, $balance);

        try {
            $payout = $this->reserve($seller, $amount, $source);
        } catch (LedgerException $e) {
            // Parallel yechish balansni bizdan oldin olib qo‘ygan
            throw $e->isInsufficientFunds() ? ValidationException::withMessages(['amount' => __('finance.error.insufficient')]) : $e;
        }

        try {
            if (! $this->settle($payout, $this->provider->send($payout))) {
                Log::critical("[payouts] yechish #{$payout->id}: provayder to‘ladi, lekin yozuv allaqachon yopilgan");
            }
        } catch (PayoutAwaiting) {
            $payout->forceFill(['manual_at' => now()])->save();
        } catch (PayoutFailed $e) {
            $this->revert($payout, $e->getMessage());
        } catch (Throwable $e) {
            // Natija noma‘lum: pul yuborilgan bo‘lishi mumkin — balans qaytarilmaydi, 'pending' holatida qoladi (Admin → Yechishlar)
            report($e);
        }
        $payout->refresh();
        AuditLog::record('payout.'.$payout->status, $payout, ['meta' => ['seller_id' => $seller->id]]);

        return $payout;
    }

    /** Pul ketgani aniq: ledger yopiladi. false — yozuv allaqachon yopilgan. */
    public function settle(Payout $payout, string $ref): bool
    {
        return $this->close($payout, 'paid', Ledger::PAYOUTS_PAID, ['status' => 'paid', 'external_ref' => $ref]);
    }

    /** Pul ketmagani aniq: summa usta balansiga qaytadi. false — yozuv allaqachon yopilgan. */
    public function revert(Payout $payout, string $error): bool
    {
        return $this->close($payout, 'revert', Ledger::sellerBalance($payout->seller_id), ['status' => 'failed', 'error' => mb_substr($error, 0, 255)]);
    }

    /** @param array<string, string> $changes */
    private function close(Payout $payout, string $step, string $to, array $changes): bool
    {
        return DB::transaction(function () use ($payout, $step, $to, $changes) {
            $row = Payout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'pending') {
                return false;
            }
            $this->ledger->transfer("payout:{$row->id}:$step", "payout.$step", Ledger::PAYOUTS, $to, (int) $row->amount_tiyin, $row);

            return $row->forceFill($changes)->save();
        });
    }

    private function reserve(Seller $seller, int $amount, string $source): Payout
    {
        return DB::transaction(function () use ($seller, $amount, $source) {
            $payout = Payout::forceCreate(['seller_id' => $seller->id, 'amount_tiyin' => $amount, 'card_last4' => $seller->payout_card_last4, 'destination' => $seller->payout_account, 'source' => $source, 'status' => 'pending']);
            $this->ledger->transfer("payout:{$payout->id}:request", 'payout.request', Ledger::sellerBalance($seller->id), Ledger::PAYOUTS, $amount, $payout);
            AuditLog::record('payout.requested', $payout, ['meta' => ['seller_id' => $seller->id, 'amount' => $amount, 'source' => $source]]);

            return $payout;
        });
    }

    /** Har kuni 18:00: rekviziti tasdiqlangan, balansi minimumdan oshgan ustalarga. */
    public function daily(): int
    {
        $n = 0;
        foreach (Seller::where('status', 'verified')->whereNotNull('payout_card_last4')->whereNotNull('payout_enabled_at')->lazyById() as $seller) {
            // Bitta ustaning xatosi qolganlarini to‘xtatmasin (ARCH-23)
            try {
                if ($this->ledger->balance(Ledger::sellerBalance($seller->id)) >= Money::fromSom(self::MIN_SOM)) {
                    $this->request($seller, null, 'auto');
                    $n++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $n;
    }

    private function validate(Seller $seller, int $amount, int $balance): void
    {
        $key = match (true) {
            ! $seller->isVerified() => 'finance.error.not_verified',
            $seller->payout_card_last4 === null => 'finance.error.no_card',
            ! $seller->canWithdraw() => 'finance.error.not_enabled',
            $amount < Money::fromSom(self::MIN_SOM) => 'finance.error.min',
            $amount > $balance => 'finance.error.insufficient',
            default => null,
        };
        if ($key) {
            throw ValidationException::withMessages(['amount' => __($key, ['min' => Money::format(Money::fromSom(self::MIN_SOM), app()->getLocale())])]);
        }
    }
}
