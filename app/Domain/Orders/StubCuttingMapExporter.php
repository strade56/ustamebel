<?php

namespace App\Domain\Orders;

use App\Models\Order;
use Illuminate\Support\Facades\Log;

class StubCuttingMapExporter implements CuttingMapExporter
{
    public function export(Order $order): string
    {
        Log::info('ICan stub: kesish xaritasi yuborildi', ['order' => $order->number]);

        return 'ican-stub-'.$order->number;
    }
}
