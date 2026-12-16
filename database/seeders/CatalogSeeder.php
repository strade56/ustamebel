<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Plan;
use App\Support\Money;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        // Toshkent shahrining 12 tumani
        $districts = [
            ['bektemir', 'Bektemir', 'Бектемир', 'Бектемир'],
            ['chilonzor', 'Chilonzor', 'Чилонзор', 'Чиланзар'],
            ['mirobod', 'Mirobod', 'Миробод', 'Мирабад'],
            ['mirzo-ulugbek', 'Mirzo Ulug‘bek', 'Мирзо Улуғбек', 'Мирзо-Улугбек'],
            ['olmazor', 'Olmazor', 'Олмазор', 'Алмазар'],
            ['sergeli', 'Sergeli', 'Сергели', 'Сергели'],
            ['shayxontohur', 'Shayxontohur', 'Шайхонтоҳур', 'Шайхантахур'],
            ['uchtepa', 'Uchtepa', 'Учтепа', 'Учтепа'],
            ['yakkasaroy', 'Yakkasaroy', 'Яккасарой', 'Яккасарай'],
            ['yangihayot', 'Yangihayot', 'Янгиҳаёт', 'Янгихаёт'],
            ['yashnobod', 'Yashnobod', 'Яшнобод', 'Яшнабад'],
            ['yunusobod', 'Yunusobod', 'Юнусобод', 'Юнусабад'],
        ];
        foreach ($districts as $i => [$slug, $uz, $cyrl, $ru]) {
            District::updateOrCreate(['slug' => $slug], ['name' => ['uz' => $uz, 'uz_Cyrl' => $cyrl, 'ru' => $ru], 'sort' => $i]);
        }

        // "dan" narxlari va muddatlar — Bosh-desktop preview’dan
        $types = [
            ['shkaf-kupe', 'Shkaf-kupe', 'Шкаф-купе', 'Шкаф-купе', 4_500_000, 10, 14],
            ['oshxona', 'Oshxona', 'Ошхона', 'Кухня', 12_000_000, 14, 21],
            ['yotoqxona', 'Yotoqxona', 'Ётоқхона', 'Спальня', 9_000_000, 14, 18],
            ['ofis', 'Ofis mebeli', 'Офис мебели', 'Офисная мебель', 3_000_000, 7, 12],
            // shortcut: bolalar xonasi narxi dizaynda yo‘q — taxminiy qiymat
            ['bolalar-xonasi', 'Bolalar xonasi', 'Болалар хонаси', 'Детская', 5_000_000, 10, 14],
        ];
        foreach ($types as $i => [$slug, $uz, $cyrl, $ru, $from, $min, $max]) {
            FurnitureType::updateOrCreate(['slug' => $slug], [
                'name' => ['uz' => $uz, 'uz_Cyrl' => $cyrl, 'ru' => $ru],
                'from_price_tiyin' => Money::fromSom($from),
                'days_min' => $min,
                'days_max' => $max,
                'sort' => $i,
            ]);
        }

        // Tariflar — Moliya preview’dan
        foreach ([
            ['free', 0, 700, 0, 5],
            ['standard', 290_000, 600, 1000, 30],
            ['pro', 690_000, 500, 2000, null],
        ] as [$code, $price, $commission, $discount, $quota]) {
            Plan::updateOrCreate(['code' => $code], [
                'price_tiyin' => Money::fromSom($price),
                'commission_bps' => $commission,
                'lead_discount_bps' => $discount,
                'monthly_lead_quota' => $quota,
            ]);
        }
    }
}
