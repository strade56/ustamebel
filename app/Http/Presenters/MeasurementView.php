<?php

namespace App\Http\Presenters;

use App\Models\MeasurementReport;
use App\Models\Order;
use App\Support\Dates;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** O‘lchash dalolatnomasi kartasi: xaridor, usta, moderator va admin uchun bir xil (FUNC-101). */
class MeasurementView
{
    /** @return array<string, mixed>|null */
    public static function make(Order $order): ?array
    {
        $r = MeasurementReport::with('media')->firstWhere('order_id', $order->id);
        if (! $r) {
            return null;
        }
        $url = fn (Media $m) => route('orders.file', [$order->id, $m]);
        $signature = $r->getFirstMedia('signature');

        return [
            'width' => $r->width_mm,
            'height' => $r->height_mm,
            'depth' => $r->depth_mm,
            'skew' => $r->wall_skew_mm,
            'socket' => $r->socket_height_mm,
            'plinth' => $r->plinth_mm,
            'skewWarn' => $r->skewWarning(),
            'note' => $r->note,
            'signer' => $r->signer_name,
            'signedAt' => Dates::moment($r->signed_at),
            'signature' => $signature ? $url($signature) : null,
            'photos' => $r->getMedia('photos')->map(fn (Media $m) => ['label' => (string) $m->getCustomProperty('label'), 'url' => $url($m)])->values(),
        ];
    }
}
