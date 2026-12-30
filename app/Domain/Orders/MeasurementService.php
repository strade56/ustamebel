<?php

namespace App\Domain\Orders;

use App\Models\AuditLog;
use App\Models\MeasurementReport;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** O‘lchash dalolatnomasi: saqlash + buyurtmani smeta bosqichiga o‘tkazish (smetani usta yuboradi, FUNC-118). Qayta yuborish (offline navbat) xavfsiz. */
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
            // Amaldagi dalolatnoma yoki arxivga o‘tganining kech kelgan nusxasi (offline navbat)
            $existing = MeasurementReport::withoutGlobalScope('current')->where('order_id', $locked->id)
                ->where(fn ($q) => $q->whereNull('superseded_at')->orWhere('signed_at', $data['signed_at']))->first();
            if ($existing) {
                return [$existing, false];
            }
            if ($locked->status !== 'measuring' || $locked->measurer_id !== $measurer->id) {
                throw new OrderTransitionException('order.error.transition', $locked->status, 'measurement.submit');
            }

            $report = MeasurementReport::create([...$data, 'order_id' => $locked->id, 'measurer_id' => $measurer->id, 'fee_tiyin' => (int) Setting::get('measurer_fee_tiyin', 0)]);
            foreach ($photos as $label => $file) {
                $report->addMedia($file)->withCustomProperties(['label' => $label])->toMediaCollection('photos');
            }
            $report->addMedia($signature)->toMediaCollection('signature');

            $this->machine->transition($locked, 'estimate_approval', $measurer, 'measured');
            $locked->stage('estimate')->update(['status' => 'active', 'submitted_at' => null]); // usta smetani yuborguncha
            AuditLog::record('order.measured', $locked, ['actor_id' => $measurer->id, 'meta' => ['report_id' => $report->id, 'skew' => $report->wall_skew_mm]]);
            $this->notifier->sendAwaiting($locked->seller->user, $locked, $report->skewWarning() ? 'measured_seller_skew' : 'measured_seller', ['mm' => $report->wall_skew_mm, 'url' => route('seller.orders', ['buyurtma' => $locked->id])]);

            return [$report, true];
        });
    }

    /** Moderator qayta o‘lchashga qaytaradi: eski dalolatnoma arxivga, buyurtma yana o‘lchashda (FUNC-13). */
    public function remeasure(Order $order, User $moderator, CarbonInterface $day, string $reason): void
    {
        DB::transaction(function () use ($order, $moderator, $day, $reason) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->machine->transition($locked, 'measuring', $moderator, $reason);
            MeasurementReport::where('order_id', $locked->id)->update(['superseded_at' => now()]);
            $locked->request->update(['preferred_date' => $day]);
            $locked->stage('measurement')->update(['due_at' => $day->copy()->endOfDay()]);
            foreach ([$locked->buyer, $locked->seller->user] as $user) {
                $this->notifier->send($user, $locked, 'remeasure', ['date' => $day->format('d.m.Y')]);
            }
            if ($locked->measurer) {
                $this->notifier->send($locked->measurer, $locked, 'measurer_assigned', ['date' => $day->format('d.m.Y'), 'url' => route('measurer.today')]);
            }
        });
    }
}
