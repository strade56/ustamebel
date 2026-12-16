<?php

namespace Database\Seeders;

use App\Domain\Orders\DisputeService;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Payments\PaymentService;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Offer;
use App\Models\Order;
use App\Models\PriceEstimate;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Pricing\WardrobeCalculator;
use App\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Kuzatuv preview’lari uchun buyurtmalar — haqiqiy servislar orqali, sanalar orqaga surilgan:
 * UM-24817 (ishlab chiqarish tasdig‘i kutilmoqda), nizo N-1093 (o‘rnatishda), yopilgan buyurtma.
 * Testlarda chaqirilmaydi (DatabaseSeeder), alohida test bor.
 */
class OrderDemoSeeder extends Seeder
{
    public function __construct(
        private OrderService $orders,
        private PaymentService $payments,
        private EscrowService $escrow,
        private OrderStateMachine $machine,
        private DisputeService $disputes,
    ) {}

    public function run(WardrobeCalculator $calc): void
    {
        try {
            $this->tracking($calc);
            $this->dispute();
            $this->closed();
        } finally {
            Carbon::setTestNow();
        }
    }

    /** Kuzatuv-mobil/desktop: Akmal Mebel, 8,6 mln, ishlab chiqarish tugadi — xaridor tasdig‘i kutilmoqda. */
    private function tracking(WardrobeCalculator $calc): void
    {
        $this->at('2026-12-01 10:00');
        $estimate = PriceEstimate::create([
            'user_id' => $this->user('998934562108')->id,
            'furniture_type_id' => FurnitureType::where('slug', 'shkaf-kupe')->value('id'),
            'params' => $p = ['w' => 2400, 'h' => 2600, 'd' => 600, 'doors' => 3, 'material' => 'LDSP', 'color' => 0],
            'low_tiyin' => ($r = $calc->estimate($p))['low'],
            'high_tiyin' => $r['high'],
            'formula_version' => 1,
        ]);
        $order = $this->order('998934562108', 'shkaf-kupe', 'chilonzor', 'Chilonzor, 9-kvartal, 22-uy', 'Akmal Mebel', 8_600_000, 16, '2026-12-04', '2026-12-02 14:00',
            ['material' => 'LDSP Egger 18 mm', 'hardware' => 'Blum', 'price_estimate_id' => $estimate->id]);
        $order->update(['measurer_id' => $this->user('998935550011')->id]);

        $this->at('2026-12-02 14:08');
        $this->pay($order, 'advance', 'payme');
        $this->at('2026-12-04 16:00');
        $this->machine->transition($order, 'estimate_approval', $order->measurer()->firstOrFail());
        $this->at('2026-12-05 19:30');
        $this->escrow->approveEstimate($order, $order->buyer);
        $this->at('2026-12-06 09:15');
        $this->pay($order, 'production', 'click');
        $this->at('2026-12-13 11:42');
        $this->photos($order, 'production', ['Korpus', 'Fasad', 'Oyna', 'Furnitura', 'Eshik', 'Ichki']);
        $this->escrow->submit($order->refresh(), $order->seller->user, 'Korpus yig‘ildi, oynalar kesildi, fasad Egger “Oq Kraft eman”. Kerak bo‘lsa video yuboraman.');
    }

    /** Kuzatuv-nizo: Sardor Wood oshxonasi, o‘rnatishda nizo. */
    private function dispute(): void
    {
        $this->at('2026-11-20 11:00');
        $order = $this->order('998932104418', 'oshxona', 'yunusobod', 'Yunusobod, 4-mavze, 17-uy', 'Sardor Wood', 18_200_000, 30, '2026-11-23', '2026-11-21 09:00');
        $this->at('2026-11-21 09:20');
        $this->pay($order, 'advance', 'payme');
        $this->at('2026-11-23 15:00');
        $this->machine->transition($order, 'estimate_approval', $order->seller->user);
        $this->at('2026-11-24 10:00');
        $this->escrow->approveEstimate($order, $order->buyer);
        $this->at('2026-11-25 12:00');
        $this->pay($order, 'production', 'payme');
        $this->at('2026-12-06 17:00');
        $this->photos($order, 'production', ['Korpus', 'Fasad']);
        $this->escrow->submit($order->refresh(), $order->seller->user);
        $this->at('2026-12-07 10:00');
        $this->escrow->confirm($order, $order->stage('production'), $order->buyer);
        $this->at('2026-12-08 11:00');
        $this->pay($order, 'installation', 'click');

        $this->at('2026-12-16 18:20');
        $d = $this->disputes->open($order->refresh(), $order->buyer, ['quality', 'size_mismatch'],
            'Yuqori shkaflar eshigi 4 mm qiyshiq, yopilmayapti. Stoleshnitsa chetida tirnalgan joy bor. Smetada akril fasad edi, ikki eshik MDF bo‘yoqli.');
        foreach (['Eshik', 'Tirnalgan', 'Fasad'] as $i => $label) {
            $d->events()->first()?->addMedia($this->image($label, $i))->toMediaCollection('files');
        }
        $this->at('2026-12-16 20:04');
        $this->disputes->addEvidence($d, $order->seller->user, 'Eshikni sozlaymiz, fasadni 5 kunda akrilga almashtiramiz.', []);
    }

    /** Kuzatuv-yopilgan: DreamHouse Mebel yotoqxonasi, 14 kunda yopilgan. */
    private function closed(): void
    {
        $this->at('2026-11-24 12:00');
        $order = $this->order('998901234401', 'yotoqxona', 'mirzo-ulugbek', 'Mirzo Ulug‘bek, Qorasu, 3-uy', 'DreamHouse Mebel', 14_200_000, 12, '2026-11-27', '2026-11-25 10:00');
        $steps = [
            ['2026-11-25 10:30', fn () => $this->pay($order, 'advance', 'payme')],
            ['2026-11-27 16:00', fn () => $this->machine->transition($order, 'estimate_approval', $order->seller->user)],
            ['2026-11-28 09:00', fn () => $this->escrow->approveEstimate($order, $order->buyer)],
            ['2026-11-28 09:30', fn () => $this->pay($order, 'production', 'payme')],
            ['2026-12-05 15:00', fn () => $this->photos($order, 'production', ['Korpus'])],
            ['2026-12-05 15:01', fn () => $this->escrow->submit($order->refresh(), $order->seller->user)],
            ['2026-12-06 10:00', fn () => $this->escrow->confirm($order, $order->stage('production'), $order->buyer)],
            ['2026-12-06 10:20', fn () => $this->pay($order, 'installation', 'payme')],
            ['2026-12-08 18:00', fn () => $this->installEvidence($order)],
            ['2026-12-08 18:05', fn () => $this->machine->transition($order->refresh(), 'acceptance', $order->seller->user)],
            ['2026-12-09 12:00', fn () => $this->escrow->confirm($order, $order->stage('acceptance'), $order->buyer)],
        ];
        foreach ($steps as [$when, $fn]) {
            $this->at($when);
            $fn();
        }
    }

    /** @param array<string, mixed> $extra */
    private function order(string $phone, string $type, string $district, string $address, string $brand, int $som, int $days, string $date, string $selectAt, array $extra = []): Order
    {
        $seller = Seller::where('brand_name', $brand)->firstOrFail();
        $req = ServiceRequest::create([
            'buyer_id' => $this->user($phone)->id,
            'price_estimate_id' => $extra['price_estimate_id'] ?? null,
            'furniture_type_id' => FurnitureType::where('slug', $type)->value('id'),
            'district_id' => District::where('slug', $district)->value('id'),
            'address' => $address,
            'budget_low_tiyin' => Money::fromSom(intdiv($som * 9, 10)),
            'budget_high_tiyin' => Money::fromSom(intdiv($som * 11, 10)),
            'preferred_date' => $date,
            'preferred_slot' => '09-12',
            'status' => 'open',
            'closes_at' => now()->addDay(),
            'offers_count' => 1,
        ]);
        $offer = Offer::create([
            'request_id' => $req->id, 'seller_id' => $seller->id, 'price_tiyin' => Money::fromSom($som), 'duration_days' => $days,
            'warranty_months' => $seller->warranty_months, 'material' => $extra['material'] ?? null, 'hardware' => $extra['hardware'] ?? null,
        ]);
        $this->at($selectAt);

        return $this->orders->select($offer, $this->user($phone));
    }

    private function pay(Order $order, string $stage, string $provider): void
    {
        $order->refresh();
        $this->escrow->fund($this->payments->start($order, $order->stage($stage), $order->buyer, $provider));
        $order->refresh();
    }

    /** @param list<string> $labels */
    private function photos(Order $order, string $stage, array $labels): void
    {
        $s = $order->stage($stage);
        foreach ($labels as $i => $label) {
            $s->evidence()->create(['uploaded_by' => $order->seller->user_id, 'kind' => 'photo', 'note' => $label])
                ->addMedia($this->image($label, $i))->toMediaCollection('file');
        }
    }

    private function installEvidence(Order $order): void
    {
        $this->photos($order, 'installation', ['Yotoqxona', 'Shkaf', 'Tumba']);
        $pdf = tempnam(sys_get_temp_dir(), 'act').'.pdf';
        file_put_contents($pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
        $order->stage('installation')->evidence()->create(['uploaded_by' => $order->seller->user_id, 'kind' => 'act_pdf'])
            ->addMedia($pdf)->usingFileName('Qabul dalolatnomasi.pdf')->toMediaCollection('file');
    }

    /** Demo foto: preview’dagi qum rangli katak + yozuv (GD). */
    private function image(string $label, int $i): string
    {
        $colors = [[232, 220, 200], [220, 205, 182], [210, 194, 168], [226, 211, 188]];
        $img = imagecreatetruecolor(640, 480);
        [$r, $g, $b] = $colors[$i % 4];
        imagefill($img, 0, 0, (int) imagecolorallocate($img, $r, $g, $b));
        imagestring($img, 5, 24, 440, $label, (int) imagecolorallocate($img, 107, 74, 48));
        $path = tempnam(sys_get_temp_dir(), 'ph').'.jpg';
        imagejpeg($img, $path, 80);

        return $path;
    }

    private function user(string $phone): User
    {
        return User::where('phone', $phone)->firstOrFail();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, config('app.timezone')));
    }
}
