<?php

namespace App\Domain\Orders;

use App\Models\Order;

/** Kesish xaritasini ICan’ga yuborish (ochiq savol 1: API/format noma’lum — hozircha stub). */
interface CuttingMapExporter
{
    /** @return string ICan’dagi ish havolasi */
    public function export(Order $order): string;
}
