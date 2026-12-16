<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Plan;
use App\Models\Seller;
use App\Models\SellerDocument;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Preview’dagi namunaviy ma’lumotlar: ustalar, xaridorlar, moderator, o‘lchovchi.
 * Buyurtma va so‘rovlar tegishli bosqichlarda (2–5) qo‘shiladi.
 * Kirish: istalgan raqam + SMS kod storage/logs/laravel.log da (SMS_DRIVER=log).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $d = District::pluck('id', 'slug');
        $t = FurnitureType::pluck('id', 'slug');
        $plans = Plan::pluck('id', 'code');

        $this->user('Dilnoza Mirzayeva', '998901112233', 'moderator');
        $this->user('Admin', '998901112200', 'admin');
        $this->user('Jasur Toshmatov', '998935550011', 'measurer');

        foreach ([
            ['Nodira Rahimova', '998934562108'],
            ['Sherzod Qodirov', '998932104418'],
            ['Gulnora Yusupova', '998901234401'],
            ['Bobur Aliyev', '998977123402'],
            ['Malika Sodiqova', '998909876403'],
            ['Dilshod Karimov', '998946543404'],
            ['Zarina Ergasheva', '998883217405'],
        ] as [$name, $phone]) {
            $this->user($name, $phone, 'buyer');
        }

        // [brend, egasi, telefon, tuman, manzil, yil, kafolat, holat, reyting, sharh, buyurtma, tarif, avatar rangi, hududlar, turlar]
        $sellers = [
            ['Akmal Mebel', 'Akmal Nazarov', '998901234567', 'sergeli', 'Sergeli, Qumariq ko‘chasi 41', 2019, 24, 'verified', 4.9, 212, 148, 'pro', '#6B4A30',
                ['sergeli', 'chilonzor', 'yakkasaroy', 'yangihayot', 'bektemir', 'mirobod', 'uchtepa'], ['shkaf-kupe', 'oshxona', 'yotoqxona', 'ofis']],
            ['Sardor Wood', 'Sardor Usmonov', '998977153002', 'yunusobod', 'Yunusobod, 19-mavze', 2020, 18, 'verified', 4.8, 131, 96, 'standard', '#3D5A4F',
                ['yunusobod', 'mirzo-ulugbek', 'shayxontohur', 'yakkasaroy'], ['shkaf-kupe', 'oshxona', 'yotoqxona']],
            ['DreamHouse Mebel', 'Rustam Aliqulov', '998909001122', 'mirzo-ulugbek', 'Mirzo Ulug‘bek, Buyuk Ipak Yo‘li 154', 2016, 24, 'verified', 4.9, 176, 203, 'pro', '#6B4A30',
                ['mirzo-ulugbek', 'yunusobod', 'yashnobod', 'mirobod'], ['oshxona', 'yotoqxona', 'bolalar-xonasi']],
            ['Chilonzor Korpus', 'Bekzod Ergashev', '998935207788', 'chilonzor', 'Chilonzor, 9-kvartal, 3-uy', 2021, 12, 'verified', 4.7, 88, 64, 'standard', '#3D5A4F',
                ['chilonzor', 'uchtepa', 'olmazor'], ['shkaf-kupe', 'ofis']],
            ['Mebel Lux Sergeli', 'Javlon Murodov', '998946601020', 'sergeli', 'Sergeli, Yangi Sergeli 7', 2022, 24, 'verified', 4.6, 57, 41, 'free', '#6B4A30',
                ['sergeli', 'yangihayot', 'bektemir'], ['shkaf-kupe', 'oshxona']],
            ['Oybek Usta', 'Oybek Xolmatov', '998915432110', 'olmazor', 'Olmazor, Qorasaroy 12', 2018, 12, 'pending', 0, 0, 0, 'free', '#6B4A30',
                ['olmazor', 'shayxontohur'], ['shkaf-kupe']],
            ['Komfort Korpus', 'Aziz Qosimov', '998993214455', 'yashnobod', 'Yashnobod, Tuzel 2', 2023, 12, 'pending', 0, 0, 0, 'free', '#3D5A4F',
                ['yashnobod', 'mirobod'], ['ofis', 'shkaf-kupe']],
            ['Nur Mebel', 'Nurbek Saidov', '998977778899', 'shayxontohur', 'Shayxontohur, Labzak 30', 2017, 18, 'pending', 0, 0, 0, 'free', '#6B4A30',
                ['shayxontohur', 'olmazor', 'chilonzor'], ['ofis', 'yotoqxona']],
        ];

        foreach ($sellers as [$brand, $owner, $phone, $district, $address, $since, $warranty, $status, $rating, $reviews, $orders, $plan, $color, $areas, $types]) {
            $user = $this->user($owner, $phone, 'seller');
            $seller = Seller::updateOrCreate(['user_id' => $user->id], [
                'brand_name' => $brand,
                'legal_type' => 'yatt',
                'stir' => (string) random_int(300000000, 699999999),
                'workshop_address' => $address,
                'district_id' => $d[$district],
                'experience_since' => $since,
                'warranty_months' => $warranty,
                'monthly_capacity' => '8–10',
                'status' => $status,
                'verified_at' => $status === 'verified' ? now()->subMonths(3) : null,
                // Akmal Mebel: bank rekvizitlari tekshirilmoqda (Profil preview)
                'payout_enabled_at' => $status === 'verified' && $brand !== 'Akmal Mebel' ? now()->subMonths(3) : null,
                'rating_avg' => $rating,
                'rating_count' => $reviews,
                'orders_done' => $orders,
                'avg_response_minutes' => 60,
                'avatar_color' => $color,
            ]);
            $seller->serviceAreas()->sync($d->only($areas)->values());
            $seller->furnitureTypes()->sync($t->only($types)->values());
            Subscription::firstOrCreate(['seller_id' => $seller->id], ['plan_id' => $plans[$plan], 'starts_at' => now()->startOfMonth()]);

            foreach (SellerDocument::TYPES as $i => $type) {
                $approved = $status === 'verified' && ! ($brand === 'Akmal Mebel' && $type === 'bank_details');
                // Kutilayotganlarda hujjatlar qisman yuklangan (Admin-tekshirish: 4/4, 2/4 …)
                if ($status === 'pending' && $brand === 'Komfort Korpus' && $i >= 2) {
                    continue;
                }
                SellerDocument::updateOrCreate(['seller_id' => $seller->id, 'type' => $type], [
                    'status' => $approved ? 'approved' : 'pending',
                    'data' => $type === 'bank_details' ? ['bank' => 'Kapitalbank', 'card_mask' => 'Humo ···· 4417'] : null,
                    'reviewed_at' => $approved ? now()->subMonths(3) : null,
                ]);
            }
        }
    }

    private function user(string $name, string $phone, string $role): User
    {
        $user = User::updateOrCreate(['phone' => $phone], ['name' => $name, 'phone_verified_at' => now()]);
        $user->syncRoles([$role]);

        return $user;
    }
}
