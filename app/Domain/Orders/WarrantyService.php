<?php

namespace App\Domain\Orders;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WarrantyClaim;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Kafolat murojaati (FUNC-14): xaridor yozadi, usta javob beradi; hal bo‘lmasa murojaatlar navbatidagi moderatorga o‘tadi. Pul qatnashmaydi. */
class WarrantyService
{
    public const REPLY_DAYS = 3;

    public function __construct(private OrderNotifier $notifier) {}

    public function canClaim(Order $order): bool
    {
        return $order->status === 'closed' && $order->warrantyUntil()?->isFuture()
            && ! $order->warrantyClaims()->where('status', '!=', 'resolved')->exists();
    }

    /** @param list<UploadedFile> $photos */
    public function open(Order $order, User $buyer, string $description, array $photos): WarrantyClaim
    {
        return DB::transaction(function () use ($order, $buyer, $description, $photos) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail(); // ikki marta bosilsa ham bitta murojaat
            if ($order->buyer_id !== $buyer->id) {
                throw new OrderTransitionException('order.error.role', $order->status, 'warranty.open');
            }
            if (! $this->canClaim($order)) {
                throw new OrderTransitionException('warranty.error.closed', $order->status, 'warranty.open');
            }
            $claim = $order->warrantyClaims()->create(['description' => $description, 'due_at' => now()->addDays(self::REPLY_DAYS)]);
            foreach ($photos as $photo) {
                $claim->addMedia($photo)->toMediaCollection('photos');
            }
            AuditLog::record('order.warranty_opened', $order, ['actor_id' => $buyer->id, 'meta' => ['claim' => $claim->id]]);
            $this->notifier->send($order->seller->user, $order, 'warranty_opened', ['days' => self::REPLY_DAYS], sms: true);

            return $claim;
        });
    }

    public function answer(WarrantyClaim $claim, User $seller, string $reply): void
    {
        $this->change($claim, function (WarrantyClaim $claim, Order $order) use ($seller, $reply) {
            $this->ensure($order, $order->seller->user_id === $seller->id, $claim->status === 'open', 'warranty.answer');
            $claim->update(['status' => 'answered', 'reply' => $reply, 'answered_at' => now()]);
            AuditLog::record('order.warranty_answered', $order, ['actor_id' => $seller->id, 'meta' => ['claim' => $claim->id]]);
            $this->notifier->sendAwaiting($order->buyer, $order, 'warranty_answered');
        });
    }

    public function resolve(WarrantyClaim $claim, User $buyer): void
    {
        $this->change($claim, function (WarrantyClaim $claim, Order $order) use ($buyer) {
            $this->ensure($order, $order->buyer_id === $buyer->id, $claim->status !== 'resolved', 'warranty.resolve');
            $claim->update(['status' => 'resolved', 'resolved_at' => now()]);
            AuditLog::record('order.warranty_resolved', $order, ['actor_id' => $buyer->id, 'meta' => ['claim' => $claim->id]]);
            $this->notifier->send($order->seller->user, $order, 'warranty_resolved');
        });
    }

    /** Moderatorga: xaridor bosadi yoki usta muddatida javob bermasa taymer o‘tkazadi ($actor = null). */
    public function escalate(WarrantyClaim $claim, ?User $actor = null): void
    {
        $this->change($claim, function (WarrantyClaim $claim, Order $order) use ($actor) {
            $this->ensure($order, $actor === null || $order->buyer_id === $actor->id, $claim->canEscalate(), 'warranty.escalate');
            $claim->update(['escalated_at' => now()]);
            $buyer = $order->buyer;
            SupportTicket::create([
                'user_id' => $buyer->id, 'phone' => $buyer->phone, 'order_id' => $order->id, 'topic' => SupportTicket::WARRANTY,
                'body' => $claim->description.($claim->reply ? "\n\n".__('warranty.seller_reply').': '.$claim->reply : ''),
            ]);
            AuditLog::record('order.warranty_escalated', $order, ['actor_id' => $actor?->id, 'meta' => ['claim' => $claim->id]]);
            foreach (User::role(['moderator', 'admin'])->get() as $staff) {
                $this->notifier->send($staff, $order, 'warranty_escalated', ['url' => route('admin.support')]);
            }
        });
    }

    /** @param callable(WarrantyClaim, Order): void $fn */
    private function change(WarrantyClaim $claim, callable $fn): void
    {
        DB::transaction(function () use ($claim, $fn) {
            $claim = WarrantyClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $fn($claim, $claim->order);
        });
    }

    private function ensure(Order $order, bool $party, bool $state, string $action): void
    {
        if (! $party || ! $state) {
            throw new OrderTransitionException($party ? 'warranty.error.state' : 'order.error.role', $order->status, $action);
        }
    }
}
