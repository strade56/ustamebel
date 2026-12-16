<?php

namespace App\Services\Pricing;

use App\Models\Setting;
use App\Support\Money;

/**
 * Shkaf-kupe narx oralig‘i (source/Kalkulyator-desktop.dc.html formulasi):
 *   base = (w·h/10⁶ m²) × M[material] × (d / base_depth) + doors × door_price
 *   oraliq = base × low_bps … base × high_bps
 * Butun sonli hisob tiyinda; resources/js/lib/wardrobe.ts bilan bir xil.
 */
class WardrobeCalculator
{
    public const KEY = 'calculator.shkaf-kupe';

    public const COLORS = 5;

    /** @return array{version:int, material_per_m2:array<string,int>, door_price:int, base_depth:int, low_bps:int, high_bps:int} */
    public function config(): array
    {
        return Setting::get(self::KEY);
    }

    /**
     * @param  array{w:int,h:int,d:int,doors:int,material:string}  $p
     * @return array{low:int, high:int}
     */
    public function estimate(array $p): array
    {
        $c = $this->config();
        $m2Price = Money::fromSom($c['material_per_m2'][$p['material']]);
        $base = intdiv($p['w'] * $p['h'] * $m2Price * $p['d'], 1_000_000 * $c['base_depth'])
            + $p['doors'] * Money::fromSom($c['door_price']);

        return [
            'low' => intdiv($base * $c['low_bps'], 10_000),
            'high' => intdiv($base * $c['high_bps'], 10_000),
        ];
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'w' => ['required', 'integer', 'between:1000,4000'],
            'h' => ['required', 'integer', 'between:1800,3000'],
            'd' => ['required', 'integer', 'between:350,900'],
            'doors' => ['required', 'integer', 'between:2,4'],
            'material' => ['required', 'string', 'in:'.implode(',', array_keys($this->config()['material_per_m2']))],
            'color' => ['required', 'integer', 'between:0,'.(self::COLORS - 1)],
        ];
    }
}
