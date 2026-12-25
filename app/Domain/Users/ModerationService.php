<?php

namespace App\Domain\Users;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bloklash (FUNC-15). Ikki daraja:
 * - ustani to‘xtatish (`suspended`): ro‘yxatda ko‘rinmaydi, taklif bera olmaydi, tanlanmaydi, pul yecha olmaydi; ochiq buyurtmalari davom etadi;
 * - foydalanuvchini bloklash (`blocked_at`): tizimga kira olmaydi. Ochiq buyurtma bo‘lsa rad etiladi — ikkinchi taraf va escrow qotib qolmasin.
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
            $seller->update(['status' => 'suspended', 'review_note' => $reason]);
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
            $seller->update(['status' => 'verified', 'review_note' => null]);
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
                $seller->update(['status' => 'suspended', 'review_note' => $reason]);
                AuditLog::record('seller.suspended', $seller, ['actor_id' => $actor->id, 'reason' => $reason]);
            }
            // Navbatdagi ariza qoralamaga qaytadi: bloklangan odam tasodifan tasdiqlanib qolmasin
            if (in_array($seller?->status, ['pending', 'needs_info'], true)) {
                $seller->update(['status' => 'draft']);
            }
            $user->forceFill(['blocked_at' => now(), 'blocked_reason' => $reason, 'remember_token' => null])->save();
            AuditLog::record('user.blocked', $user, ['actor_id' => $actor->id, 'reason' => $reason]);
        });
    }

    /** Usta profili o‘zi tiklanmaydi: uni alohida, ko‘rib chiqib tiklash kerak. */
    public function unblock(User $user, User $actor): void
    {
        if ($user->blocked_at) {
            $user->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
            AuditLog::record('user.unblocked', $user, ['actor_id' => $actor->id]);
        }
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
