<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payout;
use App\Models\Refund;
use App\Models\ServiceRequest;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Foydalanuvchi so‘rovi bo‘yicha shaxsiy ma’lumotni o‘chirish (SEC-23). Moliyaviy yozuvlar (buyurtma, ledger, audit_log)
 * saqlanadi — ular buxgalteriya hujjati; faqat shaxsni aniqlovchi maydonlar tozalanadi.
 */
class UserAnonymize extends Command
{
    protected $signature = 'user:anonymize {phone : 998XXXXXXXXX}';

    protected $description = 'Foydalanuvchi shaxsiy ma’lumotini anonimlashtirish (qaytarib bo‘lmaydi)';

    public function handle(): int
    {
        $user = User::with('seller')->where('phone', $this->argument('phone'))->first();
        if (! $user) {
            $this->error('Foydalanuvchi topilmadi');

            return self::FAILURE;
        }
        if ($user->hasAnyRole(['admin', 'moderator'])) {
            $this->error('Xodimni bu buyruq bilan o‘chirib bo‘lmaydi');

            return self::FAILURE;
        }
        $sellerId = $user->seller?->id;
        $busy = Order::where(fn ($q) => $q->where('buyer_id', $user->id)->when($sellerId, fn ($b) => $b->orWhere('seller_id', $sellerId)))
            ->whereNotIn('status', ['closed', 'cancelled'])->exists()
            || Refund::whereIn('status', ['pending', 'sending', 'failed'])->whereHas('order', fn ($q) => $q->where('buyer_id', $user->id))->exists()
            || ($sellerId && Payout::where('seller_id', $sellerId)->whereNotIn('status', ['paid', 'failed'])->exists());
        if ($busy) {
            $this->error('Ochiq buyurtma, qaytarish yoki yechish bor — avval yakunlang');

            return self::FAILURE;
        }

        DB::transaction(function () use ($user) {
            if ($seller = $user->seller) {
                foreach ($seller->documents as $doc) {
                    $doc->clearMediaCollection('file');
                    $doc->update(['data' => null, 'note' => null]);
                }
                $seller->update(['stir' => null, 'workshop_address' => null, 'payout_card_brand' => null, 'payout_card_last4' => null,
                    'status' => 'rejected', 'verified_at' => null, 'payout_enabled_at' => null]);
            }
            ServiceRequest::where('buyer_id', $user->id)->each(fn (ServiceRequest $r) => $r->update(['address' => '—', 'apartment' => null, 'floor' => null, 'lat' => null, 'lng' => null]));
            $user->forceFill([
                'name' => 'O‘chirilgan foydalanuvchi', 'phone' => str_pad((string) $user->id, 12, '0', STR_PAD_LEFT),
                'telegram_chat_id' => null, 'totp_secret' => null, 'totp_setup_code' => null, 'totp_confirmed_at' => null, 'remember_token' => null,
            ])->save();
            $user->notices()->delete();
            SupportTicket::where('user_id', $user->id)->orWhere('phone', $this->argument('phone'))->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            AuditLog::record('user.anonymized', $user, ['meta' => ['via' => 'artisan']]);
        });
        $this->info('Anonimlashtirildi');

        return self::SUCCESS;
    }
}
