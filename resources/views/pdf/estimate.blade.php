<!doctype html>
<html lang="uz"><head><meta charset="utf-8">
<style>
body{font-family:'DejaVu Sans',sans-serif;font-size:12px;color:#222}
h1{font-size:20px;margin:0 0 4px}
table{width:100%;border-collapse:collapse;margin-top:14px}
td{padding:7px 0;border-bottom:1px solid #ddd}
td+td{text-align:right}
.total td{font-weight:bold;font-size:14px;border-bottom:0}
.muted{color:#777}
</style></head><body>
<h1>Smeta #{{ $order->number }}</h1>
<div class="muted">{{ $order->seller->brand_name }} · {{ $order->request->furnitureType->localizedName() }}</div>
<table>
<tr><td>Hajm</td><td>{{ $dims ?? '—' }}</td></tr>
<tr><td>Material</td><td>{{ $order->offer->material ?: '—' }}</td></tr>
<tr><td>Manzil</td><td>{{ $order->request->address ?: $order->request->district->localizedName() }}</td></tr>
</table>
<table>
@foreach ($stages as [$name, $sum])
<tr><td>{{ $name }}</td><td>{{ $sum }}</td></tr>
@endforeach
<tr class="total"><td>Jami</td><td>{{ $total }}</td></tr>
</table>
</body></html>
