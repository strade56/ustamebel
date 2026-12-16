<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        // Avans / ishlab chiqarish / o‘rnatish, bazis punktda (10000 = 100%)
        Setting::put('escrow_split_bps', [3000, 5000, 2000]);

        // Muddatli to‘lov: bank ustamasi, bp (Tolov.html: 8,6 mln → 3 oy 2 960 000, 6 oy 1 520 000, 12 oy 790 000)
        Setting::put('installment_markup_bps', [3 => 300, 6 => 600, 12 => 1000]);

        // Lid narxi: byudjet (so‘m) yuqori chegarasi -> narx (so‘m). PLAN.md, ochiq savol 10.
        Setting::put('lead_price_matrix', [
            ['max_budget' => 7_000_000, 'price' => 20_000],
            ['max_budget' => 12_000_000, 'price' => 25_000],
            ['max_budget' => 18_000_000, 'price' => 35_000],
            ['max_budget' => null, 'price' => 45_000],
        ]);

        // Kalkulyator (source/Kalkulyator-desktop.dc.html skriptidan), so‘mda
        Setting::put('calculator.shkaf-kupe', [
            'version' => 1,
            'material_per_m2' => ['LDSP' => 1_250_000, 'MDF' => 1_650_000, 'Akril' => 2_100_000],
            'door_price' => 250_000,
            'base_depth' => 600,
            'low_bps' => 9200, // oraliq: base × 0,92 … base × 1,10
            'high_bps' => 11000,
        ]);
    }
}
