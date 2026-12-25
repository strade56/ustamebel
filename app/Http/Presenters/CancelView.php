<?php

namespace App\Http\Presenters;

use App\Domain\Ledger\Ledger;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderStateMachine;
use App\Models\Order;
use App\Models\User;

/** Bekor qilish paneli: xaridor va usta sahifasida bir xil (FUNC-11). Boshqa rollarga null. */
class CancelView
{
    /** @return array<string, mixed>|null */
    public static function make(Order $order, User $viewer): ?array
    {
        if (! in_array($viewer->id, [$order->buyer_id, $order->seller->user_id], true)) {
            return null;
        }
        $free = app(OrderStateMachine::class)->freeCancel($order, $viewer);
        if (! $free && ! app(EscrowService::class)->needsAgreement($order, $viewer)) {
            return null;
        }

        return [
            'free' => $free,
            'refund' => app(Ledger::class)->balance(Ledger::escrow($order->id)),
            'request' => $order->cancel_requested_by ? ['mine' => $order->cancel_requested_by === $viewer->id, 'reason' => $order->cancel_reason] : null,
        ];
    }
}
