<?php

namespace App\Domain\Users;

use App\Domain\Ledger\Ledger;
use App\Domain\Offers\LeadRefundService;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payout;
use App\Models\Refund;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bloklash (FUNC-15). Ikki daraja:
 * - ustani to‘xtatish (`suspended`): ro‘yxatda ko‘rinmaydi, taklif bera olmaydi, tanlanmaydi, pul yecha olmaydi; ochiq buyurtmalari davom etadi;
 * - foydalanuvchini bloklash (`blocked_at`): tizimga kira olmaydi. Ochiq buyurtma bo‘lsa rad etiladi — ikkinchi taraf va escrow qotib qolmasin.
 * Anonimlashtirish (SEC-23): foydalanuvchi so‘rovi bo‘yicha, qaytarib bo‘lmaydi.
 */
class ModerationService
{
    public function suspend(Seller $seller, User $actor, string $reason): void
    {
        DB::transaction(function () use ($seller, $actor, $reason) {
            $seller = Seller::whereKey($seller->id)->lockForUpdate()->firstOrFail();
            if ($seller->status !== 'verified') {
                $this->fail('moderation.error.not_verified');
            }
            $seller->forceFill(['status' => 'suspended', 'review_note' => $reason])->save();
            AuditLog::record('seller.suspended', $seller, ['actor_id' => $actor->id, 'reason' => $reason]);
            $this->sms($seller->user, 'seller_suspended', ['note' => $reason]);
        });
    }

    public function restore(Seller $seller, User $actor): void
    {
        DB::transaction(function () use ($seller, $actor) {
            $seller = Seller::whereKey($seller->id)->lockForUpdate()->firstOrFail();
            if ($seller->status !== 'suspended') {
                $this->fail('moderation.error.not_suspended');
            }
            if ($seller->user->blocked_at) {
                $this->fail('moderation.error.user_blocked');
            }
            $seller->forceFill(['status' => 'verified', 'review_note' => null])->save();
            AuditLog::record('seller.restored', $seller, ['actor_id' => $actor->id]);
            $this->sms($seller->user, 'seller_restored');
        });
    }

    public function block(User $user, User $actor, string $reason): void
    {
        DB::transaction(function () use ($user, $actor, $reason) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->blocked_at) {
                return;
            }
            if ($user->hasAnyRole(['admin', 'moderator', 'measurer'])) {
                $this->fail('moderation.error.staff');
            }
            // So‘rovlar avval yopiladi (qatorlar qulflanadi): shu orada yangi buyurtma tuzilib qolmasin
            ServiceRequest::where('buyer_id', $user->id)->where('status', 'open')->update(['status' => 'closed']);
            $seller = Seller::where('user_id', $user->id)->lockForUpdate()->first();
            if (Order::where(fn ($q) => $q->where('buyer_id', $user->id)->when($seller, fn ($b) => $b->orWhere('seller_id', $seller->id)))
                ->whereNotIn('status', ['closed', 'cancelled'])->exists()) {
                $this->fail('moderation.error.open_orders');
            }
            if ($seller?->status === 'verified') {
                $seller->forceFill(['status' => 'suspended', 'review_note' => $reason])->save();
                AuditLog::record('seller.suspended', $seller, ['actor_id' => $actor->id, 'reason' => $reason]);
            }
            // Navbatdagi ariza qoralamaga qaytadi: bloklangan odam tasodifan tasdiqlanib qolmasin
            if (in_array($seller?->status, ['pending', 'needs_info'], true)) {
                $seller->forceFill(['status' => 'draft'])->save();
            }
            $user->forceFill(['blocked_at' => now(), 'blocked_reason' => $reason, 'remember_token' => null])->save();
            AuditLog::record('user.blocked', $user, ['actor_id' => $actor->id, 'reason' => $reason]);
        });
        app(LeadRefundService::class)->refundBlocked($user); // soxta so‘rovga to‘langan lidlar ustalarga qaytadi (COMP-12)
    }

    /** Usta profili o‘zi tiklanmaydi: uni alohida, ko‘rib chiqib tiklash kerak. */
    public function unblock(User $user, User $actor): void
    {
        if ($user->blocked_at) {
            $user->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
            AuditLog::record('user.unblocked', $user, ['actor_id' => $actor->id]);
        }
    }

    /**
     * Shaxsiy ma’lumotni o‘chirish. Moliyaviy yozuvlar (buyurtma, ledger, audit_log) saqlanadi — ular buxgalteriya hujjati;
     * faqat shaxsni aniqlovchi maydonlar tozalanadi.
     */
    public function anonymize(User $user, ?User $actor = null): void
    {
        if ($user->hasAnyRole(['admin', 'moderator', 'measurer'])) {
            $this->fail('moderation.error.staff_anonymize');
        }
        DB::transaction(function () use ($user, $actor) {
            $user = User::with('seller')->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $sellerId = $user->seller?->id;
            $busy = Order::where(fn ($q) => $q->where('buyer_id', $user->id)->when($sellerId, fn ($b) => $b->orWhere('seller_id', $sellerId)))
                ->whereNotIn('status', ['closed', 'cancelled'])->exists()
                || Refund::whereIn('status', ['pending', 'sending', 'failed'])->whereHas('order', fn ($q) => $q->where('buyer_id', $user->id))->exists()
                || ($sellerId && Payout::where('seller_id', $sellerId)->whereNotIn('status', ['paid', 'failed'])->exists());
            if ($busy) {
                $this->fail('moderation.error.anonymize_busy');
            }
            if ($sellerId && app(Ledger::class)->balance(Ledger::sellerBalance($sellerId)) > 0) {
                $this->fail('moderation.error.anonymize_balance');
            }
            $phone = $user->phone;
            if ($seller = $user->seller) {
                foreach ($seller->documents as $doc) {
                    $doc->clearMediaCollection('file');
                    $doc->update(['data' => null, 'note' => null]);
                }
                $seller->forceFill(['stir' => null, 'workshop_address' => null, 'payout_account' => null, 'payout_card_brand' => null, 'payout_card_last4' => null,
                    'status' => 'rejected', 'verified_at' => null, 'payout_enabled_at' => null])->save();
            }
            ServiceRequest::where('buyer_id', $user->id)->where('status', 'open')->update(['status' => 'closed']);
            ServiceRequest::where('buyer_id', $user->id)->each(function (ServiceRequest $r) {
                $r->update(['address' => '—', 'apartment' => null, 'floor' => null, 'lat' => null, 'lng' => null]);
                $r->clearMediaCollection('photos');
            });
            $user->forceFill([
                'name' => 'O‘chirilgan foydalanuvchi', 'phone' => str_pad((string) $user->id, 12, '0', STR_PAD_LEFT),
                'telegram_chat_id' => null, 'totp_secret' => null, 'totp_setup_code' => null, 'totp_confirmed_at' => null, 'remember_token' => null,
            ])->save();
            $user->notices()->delete();
            SupportTicket::where('user_id', $user->id)->orWhere('phone', $phone)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            AuditLog::record('user.anonymized', $user, ['actor_id' => $actor?->id, 'meta' => ['via' => $actor ? 'admin' : 'artisan']]);
        });
    }

    /** @param array<string, string> $params */
    private function sms(User $user, string $key, array $params = []): void
    {
        $phone = $user->phone;
        $text = __("notify.$key", $params, $user->locale);
        dispatch(static fn (SmsSender $sms) => $sms->send($phone, $text))->afterCommit();
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['moderation' => __($key)]);
    }
}
