<?php

namespace App\Domain\Orders;

use App\Models\AuditLog;
use App\Models\MeasurementReport;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** O‘lchash dalolatnomasi: saqlash + buyurtmani smeta tasdig‘iga o‘tkazish. Qayta yuborish (offline navbat) xavfsiz. */
class MeasurementService
{
    public function __construct(private OrderStateMachine $machine, private OrderNotifier $notifier) {}

    /**
     * @param  array{width_mm:int, height_mm:int, depth_mm:int, wall_skew_mm:int, socket_height_mm:int, plinth_mm:int, note?:?string, signer_name:string, signed_at:CarbonInterface}  $data
     * @param  array<string, UploadedFile>  $photos  MeasurementReport::PHOTOS kaliti bo‘yicha
     * @return array{0: MeasurementReport, 1: bool} [dalolatnoma, yangi yaratildimi]
     *
     * @throws OrderTransitionException
     */
    public function submit(Order $order, User $measurer, array $data, array $photos, UploadedFile $signature): array
    {
        return DB::transaction(function () use ($order, $measurer, $data, $photos, $signature) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($existing = MeasurementReport::firstWhere('order_id', $locked->id)) {
                return [$existing, false];
            }
            if ($locked->status !== 'measuring' || $locked->measurer_id !== $measurer->id) {
                throw new OrderTransitionException('order.error.transition', $locked->status, 'measurement.submit');
            }

            $report = MeasurementReport::create([...$data, 'order_id' => $locked->id, 'measurer_id' => $measurer->id]);
            foreach ($photos as $label => $file) {
                $report->addMedia($file)->withCustomProperties(['label' => $label])->toMediaCollection('photos');
            }
            $report->addMedia($signature)->toMediaCollection('signature');

            $this->machine->transition($locked, 'estimate_approval', $measurer, 'measured');
            AuditLog::record('order.measured', $locked, ['actor_id' => $measurer->id, 'meta' => ['report_id' => $report->id, 'skew' => $report->wall_skew_mm]]);
            $this->notifier->send($locked->buyer, $locked, 'measured');
            $this->notifier->send($locked->seller->user, $locked, $report->skewWarning() ? 'measured_seller_skew' : 'measured_seller', ['mm' => $report->wall_skew_mm]);

            return [$report, true];
        });
    }
}
