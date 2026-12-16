<?php

namespace App\Domain\Orders;

use App\Domain\Ledger\Ledger;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** "Muammo bor": nizo ochish, dalil qo‘shish, kelishib yopish. Moderator qarori — 9-bosqich. */
class DisputeService
{
    public const SLA_HOURS = 48;

    public function __construct(private OrderStateMachine $machine, private Ledger $ledger, private OrderNotifier $notifier) {}

    /**
     * @param  list<string>  $reasons
     * @param  list<UploadedFile>  $files
     */
    public function open(Order $order, User $user, array $reasons, string $description, array $files = []): Dispute
    {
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

    /** Xaridor: "Usta bilan kelishdik" — buyurtma nizodan oldingi holatga qaytadi, escrow ochiladi. */
    public function withdraw(Dispute $dispute, User $buyer): void
    {
        DB::transaction(function () use ($dispute, $buyer) {
            $order = $dispute->order()->firstOrFail();
            if ($dispute->status === 'resolved') {
                throw new OrderTransitionException('order.error.transition', $order->status, 'dispute.withdraw');
            }
            $this->machine->transition($order, (string) $order->status_before_dispute, $buyer, 'dispute_withdrawn');
            $dispute->update(['status' => 'resolved', 'resolution' => 'withdrawn', 'resolved_by' => $buyer->id, 'resolved_at' => now()]);
            $this->event($dispute, $buyer, 'withdrawn', null, []);
            AuditLog::record('dispute.withdrawn', $dispute, ['actor_id' => $buyer->id]);
            $this->notifier->send($order->seller->user, $order, 'dispute_withdrawn', ['dispute' => (string) $dispute->number]);
        });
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
