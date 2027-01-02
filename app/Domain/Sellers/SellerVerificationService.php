<?php

namespace App\Domain\Sellers;

use App\Models\AuditLog;
use App\Models\Seller;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moderator qarori: tasdiqlash / qo‘shimcha hujjat so‘rash / rad etish. SLA — 24 soat. */
class SellerVerificationService
{
    public const SLA_HOURS = 24;

    public const OPEN = ['pending', 'needs_info'];

    /** Moderator STIR va shaxsni reyestrdan tekshirganini tasdiqlagan (COMP-15). */
    public function approve(Seller $seller, User $moderator, ?string $note): void
    {
        $this->decide($seller, $moderator, 'verified', $note, function (Seller $s) {
            $s->verified_at = now();
            $s->documents()->update(['status' => 'approved', 'reviewed_at' => now()]);
        });
    }

    public function requestInfo(Seller $seller, User $moderator, string $note): void
    {
        $this->decide($seller, $moderator, 'needs_info', $note);
    }

    public function reject(Seller $seller, User $moderator, string $note): void
    {
        $this->decide($seller, $moderator, 'rejected', $note);
    }

    /** SLA muddati: topshirilgan vaqt + 24 soat. */
    public static function deadline(Seller $seller): CarbonInterface
    {
        return ($seller->submitted_at ?? $seller->created_at)->copy()->addHours(self::SLA_HOURS);
    }

    private function decide(Seller $seller, User $moderator, string $status, ?string $note, ?callable $apply = null): void
    {
        DB::transaction(function () use ($seller, $moderator, $status, $note, $apply) {
            $seller = Seller::whereKey($seller->id)->lockForUpdate()->firstOrFail();
            if (! in_array($seller->status, self::OPEN, true)) {
                throw ValidationException::withMessages(['seller' => __('verify.error.closed')]);
            }
            $seller->status = $status;
            $seller->review_note = $note;
            if ($apply) {
                $apply($seller);
            }
            $seller->save();
            AuditLog::record("seller.{$status}", $seller, ['actor_id' => $moderator->id, 'meta' => ['note' => $note, ...($status === 'verified' ? ['identity_checked' => true] : [])]]);
            $phone = $seller->user->phone;
            $text = __("notify.seller_{$status}", ['note' => (string) $note, 'url' => route('seller.profile')], $seller->user->locale);
            // Navbatda: SMS xatosi moderatorga 500 bo‘lib chiqmasin (ARCH-108)
            dispatch(static fn (SmsSender $sms) => $sms->send($phone, $text))->afterCommit();
        });
    }
}
