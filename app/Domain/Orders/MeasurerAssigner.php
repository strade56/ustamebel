<?php

namespace App\Domain\Orders;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Avans to‘langach o‘lchovchi tayinlanadi (ochiq savol 12: hozircha avtomatik —
 * o‘lchash kuni eng kam vazifasi bor o‘lchovchi; xodim buyurtma kartasida almashtira oladi).
 */
class MeasurerAssigner
{
    public function __construct(private OrderNotifier $notifier) {}

    public function assign(Order $order): ?User
    {
        if ($order->measurer_id) {
            return $order->measurer;
        }

        return DB::transaction(function () use ($order) {
            $load = $this->load($order->request->preferred_date);
            $measurer = User::role('measurer')->orderBy('id')->get()->sortBy(fn (User $u) => $load[$u->id] ?? 0)->first();
            if ($measurer) {
                $order->forceFill(['measurer_id' => $measurer->id])->save();
                AuditLog::record('order.measurer_assigned', $order, ['meta' => ['measurer_id' => $measurer->id]]);
            }

            return $measurer;
        });
    }

    /** Xodim o‘lchovchini qo‘lda tayinlaydi yoki almashtiradi (FUNC-13). */
    public function reassign(Order $order, User $measurer, User $actor): void
    {
        DB::transaction(function () use ($order, $measurer, $actor) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'measuring' || ! $measurer->hasRole('measurer')) {
                throw new OrderTransitionException('order.error.transition', $order->status, 'measurer.assign');
            }
            if ($order->measurer_id === $measurer->id) {
                return;
            }
            $from = $order->measurer_id;
            $order->forceFill(['measurer_id' => $measurer->id])->save();
            AuditLog::record('order.measurer_assigned', $order, ['actor_id' => $actor->id, 'meta' => ['measurer_id' => $measurer->id, 'from' => $from]]);
            $this->notifier->send($measurer, $order, 'measurer_assigned', ['date' => $order->request->preferred_date->format('d.m.Y'), 'url' => route('measurer.today')]);
        });
    }

    /** @return Collection<int, int> o‘lchovchi id => shu kungi vazifalar soni */
    public function load(CarbonInterface $day): Collection
    {
        return Order::where('status', 'measuring')->whereNotNull('measurer_id')
            ->whereHas('request', fn ($q) => $q->whereDate('preferred_date', $day))
            ->selectRaw('measurer_id, count(*) as n')->groupBy('measurer_id')->pluck('n', 'measurer_id');
    }
}
