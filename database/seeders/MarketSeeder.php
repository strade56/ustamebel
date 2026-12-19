<?php

namespace Database\Seeders;

use App\Domain\Ledger\Ledger;
use App\Domain\Offers\OfferService;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Offer;
use App\Models\PriceEstimate;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Pricing\WardrobeCalculator;
use App\Support\Money;
use Illuminate\Database\Seeder;

/**
 * So‘rovlar lentasi preview’i (Sorovlar-desktop/mobil) uchun: ochiq so‘rovlar, boshqa ustalar takliflari,
 * lid balanslari (ledger orqali) va Akmal Mebel portfoliosi.
 */
class MarketSeeder extends Seeder
{
    public function run(Ledger $ledger, OfferService $offers, WardrobeCalculator $calc): void
    {
        $d = District::pluck('id', 'slug');
        $t = FurnitureType::pluck('id', 'slug');
        $seller = fn (string $brand) => Seller::where('brand_name', $brand)->firstOrFail();
        $buyer = fn (string $phone) => User::where('phone', $phone)->firstOrFail();

        // Ustaxona koordinatalari — masofa (km) uchun
        foreach ([
            'Akmal Mebel' => [41.2240, 69.2190], 'Sardor Wood' => [41.3650, 69.2870], 'DreamHouse Mebel' => [41.3400, 69.3350],
            'Chilonzor Korpus' => [41.2790, 69.2040], 'Mebel Lux Sergeli' => [41.2200, 69.2300],
        ] as $brand => [$lat, $lng]) {
            $seller($brand)->update(['workshop_lat' => $lat, 'workshop_lng' => $lng]);
        }

        // Javob vaqti (Takliflar: solishtirish jadvali)
        foreach (['Sardor Wood' => 180, 'Chilonzor Korpus' => 120] as $brand => $min) {
            $seller($brand)->update(['avg_response_minutes' => $min]);
        }

        // Lid balansi to‘ldirildi (Payme orqali). Akmal: 288 000 − 20 000 − 28 000 (Pro −20%) = 240 000 (preview)
        foreach (['Akmal Mebel' => 288_000, 'Sardor Wood' => 150_000, 'DreamHouse Mebel' => 150_000, 'Chilonzor Korpus' => 100_000, 'Mebel Lux Sergeli' => 60_000] as $brand => $som) {
            $s = $seller($brand);
            $ledger->transfer("seed:topup:{$s->id}", 'lead.topup', 'clearing:payme', Ledger::leadWallet($s->id), Money::fromSom($som), $s);
        }

        $estimate = PriceEstimate::create([
            'user_id' => $buyer('998934562108')->id,
            'furniture_type_id' => $t['shkaf-kupe'],
            'params' => $p = ['w' => 2400, 'h' => 2600, 'd' => 600, 'doors' => 3, 'material' => 'LDSP', 'color' => 0],
            'low_tiyin' => ($r = $calc->estimate($p))['low'],
            'high_tiyin' => $r['high'],
            'formula_version' => 1,
        ]);

        // [xaridor, tur, tuman, manzil, lat, lng, byudjet (so‘m), qolgan daqiqa, boshqa ustalar takliflari (so‘m)]
        $rows = [
            // Takliflar preview: Sardor, Chilonzor Korpus, Mebel Lux (+ Akmal — quyida, servis orqali)
            ['998934562108', 'shkaf-kupe', 'chilonzor', 'Chilonzor, 9-kvartal, 14-uy', 41.2756, 69.2040, null, 320, [
                'Sardor Wood' => [7_900_000, 16, 'Kronospan LDSP', 'Xitoy', 0, 'Kronospan LDSP, Xitoy relslari. Akril fasad kerak bo‘lsa +1 200 000 so‘m.'],
                'Chilonzor Korpus' => [8_200_000, 14, 'Egger LDSP 16 mm', 'Boyard', 0, 'Tumaningizdamiz — o‘lchash shu kuni. Oyna “bronza” yoki kumush tanlash mumkin.'],
                'Mebel Lux Sergeli' => [9_300_000, 10, 'MDF bo‘yoqli', 'Hettich', 100_000, 'Eng tez muddat. MDF fasad, Hettich furnitura, LED yoritgich sovg‘a.'],
            ]],
            ['998932104418', 'oshxona', 'yakkasaroy', 'Yakkasaroy, Shota Rustaveli, 12-uy', 41.2930, 69.2600, [18_000_000, 24_000_000], 48,
                ['Sardor Wood' => 21_500_000, 'DreamHouse Mebel' => 23_000_000, 'Chilonzor Korpus' => 19_800_000, 'Mebel Lux Sergeli' => 18_900_000]],
            ['998901234401', 'yotoqxona', 'sergeli', 'Sergeli, Yangi Sergeli, 5-uy', 41.2270, 69.2210, [14_000_000, 17_000_000], 660, []],
            ['998977123402', 'ofis', 'mirobod', 'Mirobod, Amir Temur, 80-uy', 41.3050, 69.2790, [9_000_000, 11_000_000], 1140, []],
            ['998909876403', 'shkaf-kupe', 'uchtepa', 'Uchtepa, 22-mavze, 7-uy', 41.2900, 69.1800, [5_500_000, 6_800_000], -30,
                ['Sardor Wood' => 6_100_000, 'DreamHouse Mebel' => 6_500_000, 'Chilonzor Korpus' => 5_900_000, 'Mebel Lux Sergeli' => 6_200_000, 'Komfort Korpus' => 6_000_000]],
        ];

        // Teskari tartibda: lentada (yangi — oldin) preview tartibi chiqsin
        foreach (array_reverse($rows, true) as $i => [$phone, $type, $district, $address, $lat, $lng, $budget, $minutesLeft, $others]) {
            $closes = now()->addMinutes($minutesLeft);
            $req = ServiceRequest::create([
                'buyer_id' => $buyer($phone)->id,
                'price_estimate_id' => $i === 0 ? $estimate->id : null,
                'furniture_type_id' => $t[$type],
                'district_id' => $d[$district],
                'address' => $address,
                'lat' => $lat,
                'lng' => $lng,
                'budget_low_tiyin' => $i === 0 ? $estimate->low_tiyin : Money::fromSom($budget[0]),
                'budget_high_tiyin' => $i === 0 ? $estimate->high_tiyin : Money::fromSom($budget[1]),
                'preferred_date' => today()->addDays(2),
                'preferred_slot' => '12-15',
                'status' => $minutesLeft > 0 && count($others) < ServiceRequest::MAX_OFFERS ? 'open' : 'closed',
                'closes_at' => $closes,
            ]);
            $req->forceFill(['created_at' => $closes->copy()->subHours(ServiceRequest::OPEN_HOURS)])->saveQuietly();

            // Boshqa ustalar takliflari — to‘g‘ridan-to‘g‘ri (demo; lid yechimi ularning tarixida)
            foreach ($others as $brand => $o) {
                [$som, $days, $material, $hardware, $fee, $comment] = is_array($o) ? $o : [$o, 14, null, null, 0, null];
                Offer::create(['request_id' => $req->id, 'seller_id' => $seller($brand)->id, 'price_tiyin' => Money::fromSom($som),
                    'duration_days' => $days, 'warranty_months' => $seller($brand)->warranty_months, 'material' => $material,
                    'hardware' => $hardware, 'measurement_fee_tiyin' => Money::fromSom($fee), 'comment' => $comment]);
            }
            $req->update(['offers_count' => count($others)]);
        }

        $akmal = $seller('Akmal Mebel');
        // Profil preview tartibi (yangisi oldin ko‘rsatiladi — shuning uchun teskari)
        foreach (array_reverse([['shkaf-kupe', 'chilonzor'], ['oshxona', 'sergeli'], ['yotoqxona', 'yakkasaroy'], ['shkaf-kupe', 'yangihayot'], ['ofis', 'mirobod'], ['bolalar-xonasi', null]]) as [$type, $district]) {
            $akmal->portfolio()->create(['furniture_type_id' => $t[$type], 'district_id' => $district ? $d[$district] : null]);
        }

        // Akmal Mebel yotoqxona so‘roviga taklif yuborgan (Sorovlar preview: "Yuborildi · 8,1 mln") — haqiqiy servis orqali
        $offers->submit($akmal->fresh(), ServiceRequest::all()->first(fn (ServiceRequest $r) => str_starts_with($r->address, 'Sergeli, Yangi Sergeli')) ?? throw new \RuntimeException('so‘rov topilmadi'), [
            'price_tiyin' => Money::fromSom(8_100_000),
            'duration_days' => 14,
            'comment' => 'Egger LDSP, Boyard relslar. O‘lchash bepul.',
            'portfolio_item_ids' => $akmal->portfolio()->limit(3)->pluck('id')->all(),
        ]);
        // Nodira so‘roviga 4-taklif (Takliflar preview: "Eng yaxshi muvozanat")
        $offers->submit($akmal->fresh(), ServiceRequest::all()->first(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor, 9-kvartal')) ?? throw new \RuntimeException('so‘rov topilmadi'), [
            'price_tiyin' => Money::fromSom(8_600_000),
            'duration_days' => 12,
            'comment' => 'Egger LDSP 18 mm, Blum relslar. O‘rtadagi eshik — oynali. Ertaga 10:00 dan keyin o‘lchashga boramiz.',
            'material' => 'Egger LDSP 18 mm',
            'hardware' => 'Blum',
            'portfolio_item_ids' => $akmal->portfolio()->limit(3)->pluck('id')->all(),
        ]);
    }
}
