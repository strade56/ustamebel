<?php

namespace App\Domain\Orders;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Avans to‘langach o‘lchovchi tayinlanadi (ochiq savol 12: hozircha avtomatik —
 * o‘lchash kuni eng kam vazifasi bor o‘lchovchi; admin qo‘lda o‘zgartirishi 9-bosqichda).
 */
class MeasurerAssigner
{
    public function assign(Order $order): ?User
    {
        if ($order->measurer_id) {
            return $order->measurer;
        }

        return DB::transaction(function () use ($order) {
            $day = $order->request->preferred_date;
            $load = Order::where('status', 'measuring')->whereNotNull('measurer_id')
                ->whereHas('request', fn ($q) => $q->whereDate('preferred_date', $day))
                ->selectRaw('measurer_id, count(*) as n')->groupBy('measurer_id')->pluck('n', 'measurer_id');
            $measurer = User::role('measurer')->orderBy('id')->get()->sortBy(fn (User $u) => $load[$u->id] ?? 0)->first();
            if ($measurer) {
                $order->update(['measurer_id' => $measurer->id]);
                AuditLog::record('order.measurer_assigned', $order, ['meta' => ['measurer_id' => $measurer->id]]);
            }

            return $measurer;
        });
    }
}
