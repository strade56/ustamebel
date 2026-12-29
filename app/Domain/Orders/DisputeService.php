<?php

namespace App\Domain\Orders;

use App\Domain\Ledger\Ledger;
use App\Domain\Refunds\RefundService;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** "Muammo bor": nizo ochish, dalil qo‘shish, kelishib yopish va moderator qarori. */
class DisputeService
{
    public const SLA_HOURS = 48;

    public const COOLDOWN_HOURS = 24;

    /** Shu summadan katta escrow bo‘yicha pul qarorini ikkinchi xodim ham tasdiqlaydi (SEC-24); admin sozlamalarda o‘zgartiradi. */
    public const SECOND_APPROVAL_TIYIN = 5_000_000_00;

    public function __construct(private OrderStateMachine $machine, private Ledger $ledger, private OrderNotifier $notifier, private EscrowService $escrow, private RefundService $refunds) {}

    /**
     * @param  list<string>  $reasons
     * @param  list<UploadedFile>  $files
     */
    public function open(Order $order, User $user, array $reasons, string $description, array $files = []): Dispute
    {
        // Suiiste'molga qarshi: oldingi nizo yopilganidan keyin 24 soat qayta ochib bo‘lmaydi
        if ($order->disputes()->where('resolved_at', '>', now()->subHours(self::COOLDOWN_HOURS))->exists()) {
            throw new OrderTransitionException('dispute.error.cooldown', $order->status, 'dispute');
        }

        return DB::transaction(function () use ($order, $user, $reasons, $description, $files) {
            $this->machine->transition($order, 'disputed', $user, 'dispute');

            $dispute = $order->disputes()->create([
                'order_stage_id' => $order->stages()->where('status', 'disputed')->value('id'),
                'opened_by' => $user->id,
                'reasons' => $reasons,
                'description' => $description,
                'frozen_tiyin' => $this->ledger->balance(Ledger::escrow($order->id)),
                'deadline_at' => now()->addHours(self::SLA_HOURS),
            ]);
            $this->event($dispute, $user, 'opened', $description, $files);
            AuditLog::record('dispute.opened', $dispute, ['actor_id' => $user->id, 'meta' => ['order_id' => $order->id, 'reasons' => $reasons]]);
            $other = $user->id === $order->buyer_id ? $order->seller->user : $order->buyer;
            $this->notifier->send($other, $order, 'dispute_opened', ['dispute' => (string) $dispute->number], sms: true);
            foreach (User::role(['moderator', 'admin'])->get() as $moderator) {
                $this->notifier->send($moderator, $order, 'dispute_new', ['dispute' => (string) $dispute->number, 'url' => route('admin.disputes', ['nizo' => $dispute->id])]);
            }

            return $dispute;
        });
    }

    /** @param list<UploadedFile> $files */
    public function addEvidence(Dispute $dispute, User $user, ?string $body, array $files): void
    {
        $order = $dispute->order;
        $role = $user->id === $order->buyer_id ? 'evidence' : ($user->id === $order->seller->user_id ? 'seller_reply' : null);
        if ($role === null || $dispute->status === 'resolved') {
            throw new OrderTransitionException($role ? 'order.error.transition' : 'order.error.role', $order->status, 'dispute.evidence');
        }
        $this->event($dispute, $user, $role, $body, $files);
    }

    /**
     * Moderator qarori: full_refund (bekor), release (ustaga, buyurtma davom etadi), partial (xaridorga $buyerTiyin, qolgani ustaga)
     * yoki rejected (nizo asossiz: pul qimirlamaydi, buyurtma nizodan oldingi holatga qaytadi).
     * rejected dan boshqasida muzlatilgan escrow qoldig‘i to‘liq taqsimlanadi; asoslash ikki tomonga yuboriladi.
     * Katta summada qaror faqat taklif bo‘lib saqlanadi va boshqa xodim aynan shu qarorni yuborganda bajariladi.
     *
     * @return bool qaror bajarildimi (false: ikkinchi xodim tasdig‘i kutiladi)
     */
    public function resolve(Dispute $dispute, User $moderator, string $decision, ?int $buyerTiyin, string $justification): bool
    {
        return DB::transaction(function () use ($dispute, $moderator, $decision, $buyerTiyin, $justification) {
            $dispute = Dispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            $order = $dispute->order()->firstOrFail();
            $this->assertNotParty($order, $moderator);
            if ($dispute->status === 'resolved' || $order->status !== 'disputed') {
                throw new OrderTransitionException('order.error.transition', $order->status, 'dispute.resolve');
            }
            $escrow = $this->ledger->balance(Ledger::escrow($order->id));
            $refund = match ($decision) {
                'full_refund' => $escrow,
                'release', 'rejected' => 0,
                'partial' => (int) $buyerTiyin,
                default => throw new OrderTransitionException('order.error.transition', $order->status, 'dispute.resolve'),
            };
            if ($decision === 'partial' && ($refund <= 0 || $refund >= $escrow)) {
                throw new OrderTransitionException('dispute.error.split', $order->status, 'dispute.resolve');
            }
            $release = $decision === 'rejected' ? 0 : $escrow - $refund;
            $proposal = $dispute->proposal;
            $second = $proposal && $proposal['by'] !== $moderator->id && $proposal['decision'] === $decision && $proposal['refund'] === $refund;
            if ($decision !== 'rejected' && ! $second && $this->needsSecond($escrow)) {
                $this->propose($dispute, $order, $moderator, ['by' => $moderator->id, 'decision' => $decision, 'refund' => $refund, 'justification' => $justification]);

                return false;
            }

            // Avval holat (escrow muzlatilishi shu yerda ochiladi), keyin pul
            $to = match ($decision) {
                'full_refund' => 'cancelled',
                'rejected' => (string) $order->status_before_dispute,
                default => $this->machine->resumeStatus($order),
            };
            $this->machine->transition($order, $to, $moderator, 'dispute_resolved');
            if ($refund > 0) {
                $this->ledger->transfer("dispute:{$dispute->id}:refund", 'dispute.refund', Ledger::escrow($order->id), Ledger::REFUNDS, $refund, $order);
                $this->refunds->queue($order, $refund);
            }
            if ($release > 0) {
                $this->escrow->payoutSeller($order, $release, "dispute:{$dispute->id}:release", 'dispute.release', $order, ['dispute' => $dispute->id]);
            }
            $dispute->update([
                'status' => 'resolved', 'resolution' => $decision, 'refund_tiyin' => $refund, 'release_tiyin' => $release,
                'justification' => $justification, 'resolved_by' => $moderator->id, 'resolved_at' => now(),
            ]);
            $this->event($dispute, $moderator, 'resolved', $justification, []);
            AuditLog::record('dispute.resolved', $dispute, ['actor_id' => $moderator->id, 'meta' => ['order_id' => $order->id, 'decision' => $decision, 'refund' => $refund, 'release' => $release, 'proposed_by' => $second ? $proposal['by'] : null]]);
            foreach ([$order->buyer, $order->seller->user] as $party) {
                $this->notifier->send($party, $order, 'dispute_resolved', ['dispute' => (string) $dispute->number], sms: true);
            }

            return true;
        });
    }

    public function needsSecond(int $escrow): bool
    {
        return $escrow > (int) Setting::get('dispute_second_approval_tiyin', self::SECOND_APPROVAL_TIYIN);
    }

    /** @param array{by: int, decision: string, refund: int, justification: string} $proposal */
    private function propose(Dispute $dispute, Order $order, User $moderator, array $proposal): void
    {
        $dispute->update(['proposal' => $proposal]);
        AuditLog::record('dispute.proposed', $dispute, ['actor_id' => $moderator->id, 'meta' => ['order_id' => $order->id, ...$proposal]]);
        foreach (User::role(['moderator', 'admin'])->whereKeyNot($moderator->id)->get() as $staff) {
            $this->notifier->send($staff, $order, 'dispute_second', ['dispute' => (string) $dispute->number, 'url' => route('admin.disputes', ['nizo' => $dispute->id])]);
        }
    }

    /** Qaror muddatini 24 soatga uzaytirish. */
    public function extend(Dispute $dispute, User $moderator): void
    {
        $this->assertNotParty($dispute->order, $moderator);
        if ($dispute->status === 'resolved') {
            throw new OrderTransitionException('order.error.transition', 'disputed', 'dispute.extend');
        }
        $dispute->update(['deadline_at' => $dispute->deadline_at->copy()->addHours(24), 'extended_at' => now(), 'escalated_at' => null]); // yangi muddat ham o‘tsa yana eskalatsiya (FUNC-114)
        AuditLog::record('dispute.extended', $dispute, ['actor_id' => $moderator->id]);
    }

    /** Nizoni ochgan taraf: "kelishdik" — buyurtma nizodan oldingi holatga qaytadi, escrow ochiladi. */
    public function withdraw(Dispute $dispute, User $user): void
    {
        DB::transaction(function () use ($dispute, $user) {
            $dispute = Dispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail(); // resolve() bilan bir xil tartib: nizo, keyin buyurtma
            $order = $dispute->order()->firstOrFail();
            if ($dispute->status === 'resolved') {
                throw new OrderTransitionException('order.error.transition', $order->status, 'dispute.withdraw');
            }
            // Qarshi taraf shikoyatni o‘zi yopib, muzlatilgan pulni ochib yubora olmaydi
            if ($dispute->opened_by !== $user->id) {
                throw new OrderTransitionException('dispute.error.opener', $order->status, 'dispute.withdraw');
            }
            $this->machine->transition($order, (string) $order->status_before_dispute, $user, 'dispute_withdrawn');
            $dispute->update(['status' => 'resolved', 'resolution' => 'withdrawn', 'resolved_by' => $user->id, 'resolved_at' => now()]);
            $this->event($dispute, $user, 'withdrawn', null, []);
            AuditLog::record('dispute.withdrawn', $dispute, ['actor_id' => $user->id]);
            $this->notifier->send($user->id === $order->buyer_id ? $order->seller->user : $order->buyer, $order, 'dispute_withdrawn', ['dispute' => (string) $dispute->number]);
        });
    }

    /** Moderator o‘zi taraf bo‘lgan nizoda qaror chiqara olmaydi (manfaatlar to‘qnashuvi). */
    private function assertNotParty(Order $order, User $moderator): void
    {
        if ($moderator->id === $order->buyer_id || $moderator->id === $order->seller->user_id) {
            throw new OrderTransitionException('dispute.error.party', $order->status, 'dispute.moderate');
        }
    }

    /** @param list<UploadedFile> $files */
    private function event(Dispute $dispute, User $user, string $type, ?string $body, array $files): void
    {
        $event = $dispute->events()->create(['actor_id' => $user->id, 'type' => $type, 'body' => $body]);
        foreach ($files as $file) {
            $event->addMedia($file)->toMediaCollection('files');
        }
    }
}
