<?php

namespace App\Http\Presenters;

use App\Models\MeasurementReport;
use App\Models\Order;
use App\Models\User;
use App\Support\Dates;
use App\Support\Phone;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** O‘lchovchi PWA: bugungi vazifalar, jadval, dalolatnomalar (Olchovchi-vazifalar). */
class MeasurerTasks
{
    /** Vaqt oralig‘i bo‘yicha tartib (so‘rov formasidagi slotlar). */
    private const SLOTS = ['09-12', '12-15', '15-19'];

    /** @return array<string, mixed> */
    public function today(User $user): array
    {
        $open = $this->orders($user)->filter(fn (Order $o) => $o->request->preferred_date->lte(today()));
        $done = MeasurementReport::withoutGlobalScope('current')->where('measurer_id', $user->id)->whereDate('signed_at', today())->with('order.request.furnitureType', 'order.request.district', 'order.buyer', 'order.seller', 'order.offer')->get();

        $tasks = $open->map(fn (Order $o) => $this->task($o, 'next'))->sortBy(fn (array $t) => $t['sort'])->values()
            ->map(fn (array $t, int $i) => [...$t, 'state' => $i === 0 ? 'current' : 'next']);
        $finished = $done->map(fn (MeasurementReport $r) => [...$this->task($r->order, 'done'), 'at' => $r->signed_at->format('H:i')]);

        $points = $finished->concat($tasks)->filter(fn (array $t) => $t['lat'] && $t['lng'])->values();
        $km = 0.0;
        foreach ($points->slice(1)->keys() as $i) {
            $km += $this->haversine((float) $points[$i - 1]['lat'], (float) $points[$i - 1]['lng'], (float) $points[$i]['lat'], (float) $points[$i]['lng']);
        }

        return [
            'date' => $this->dayLabel(today()),
            'tasks' => $finished->concat($tasks)->values(),
            'done' => $finished->count(),
            'total' => $finished->count() + $tasks->count(),
            // shortcut: to‘g‘ri chiziq masofasi (yo‘l emas), koordinatasi bor vazifalar orasida; marshrut API keyin
            'km' => $points->count() > 1 ? round($km) : null,
            // shortcut: o‘lchovchi daromadi = taklifdagi o‘lchash haqi (ochiq savol 12: kim to‘laydi hal bo‘lmagan)
            'earned' => (int) $done->sum(fn (MeasurementReport $r) => $r->order->offer->measurement_fee_tiyin),
        ];
    }

    /** @return list<array{date: string, items: list<array<string, mixed>>}> */
    public function schedule(User $user): array
    {
        return $this->orders($user)->sortBy(fn (Order $o) => $o->request->preferred_date->format('Y-m-d').$this->slotRank($o))
            ->groupBy(fn (Order $o) => $o->request->preferred_date->format('Y-m-d'))
            ->map(fn (Collection $g, string $d) => ['date' => $this->dayLabel(Carbon::parse($d)), 'items' => $g->map(fn (Order $o) => $this->task($o, 'next'))->values()->all()])
            ->values()->all();
    }

    /** @return array<string, mixed> */
    public function reports(User $user): array
    {
        $page = MeasurementReport::withoutGlobalScope('current')->where('measurer_id', $user->id)->with('order.request.furnitureType', 'order.request.district')
            ->latest('signed_at')->orderByDesc('id')->simplePaginate(50);

        return [
            'reports' => collect($page->items())->map(fn (MeasurementReport $r) => [
                'id' => $r->id,
                'number' => $r->order->number,
                'title' => $r->order->request->furnitureType->localizedName().' · '.$r->order->request->district->localizedName(),
                'signed' => Dates::moment($r->signed_at),
                'size' => "{$r->width_mm} × {$r->height_mm} × {$r->depth_mm}",
                'skew' => $r->skewWarning(),
            ]),
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ];
    }

    /**
     * Faqat o‘lchash kutayotganlari: eski ishlar xotiraga yuklanmaydi (ARCH-111).
     *
     * @return Collection<int, Order>
     */
    private function orders(User $user): Collection
    {
        return Order::where('measurer_id', $user->id)->where('status', 'measuring')->with('request.furnitureType', 'request.district', 'buyer', 'seller', 'offer')->get();
    }

    /** @return array<string, mixed> */
    private function task(Order $o, string $state): array
    {
        $r = $o->request;
        $address = $r->address ?: $r->district->localizedName();

        return [
            'id' => $o->id,
            'number' => $o->number,
            'state' => $state,
            'slot' => str_replace('-', '–', $r->preferred_slot),
            'sort' => $r->preferred_date->format('Y-m-d').$this->slotRank($o),
            'late' => $r->preferred_date->lt(today()),
            'address' => $address,
            'buyer' => $o->buyer->name,
            'phone' => $o->buyer->phone,
            'phoneText' => Phone::format($o->buyer->phone),
            'type' => $r->furnitureType->localizedName(),
            'seller' => $o->seller->brand_name,
            'floor' => $r->floor,
            'lat' => $r->lat,
            'lng' => $r->lng,
            'route' => $r->lat && $r->lng
                ? "https://yandex.com/maps/?rtext=~{$r->lat},{$r->lng}&rtt=auto"
                : 'https://yandex.com/maps/?text='.rawurlencode($address),
        ];
    }

    private function slotRank(Order $o): int
    {
        return (int) array_search($o->request->preferred_slot, self::SLOTS, true);
    }

    private function dayLabel(CarbonInterface $d): string
    {
        return __('date.dow.'.$d->dayOfWeekIso).', '.__('date.day_month', ['d' => $d->day, 'm' => __('date.month.'.$d->month)]);
    }

    private function haversine(float $la1, float $lo1, float $la2, float $lo2): float
    {
        $a = sin(deg2rad($la2 - $la1) / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin(deg2rad($lo2 - $lo1) / 2) ** 2;

        return 6371 * 2 * asin(sqrt($a));
    }
}
