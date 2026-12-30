<?php

use App\Domain\Orders\EscrowService;
use App\Domain\Orders\MeasurementService;
use App\Domain\Orders\MeasurerAssigner;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Payments\PaymentService;
use App\Models\AuditLog;
use App\Models\MeasurementReport;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->jasur = User::firstWhere('phone', '998935550011');
    $buyer = User::firstWhere('phone', '998934562108');
    $akmal = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $req = ServiceRequest::where('buyer_id', $buyer->id)->where('status', 'open')->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();
    $this->order = app(OrderService::class)->select(Offer::where('request_id', $req->id)->where('seller_id', $akmal->id)->sole(), $buyer);
    $this->order->request->update(['preferred_date' => today(), 'preferred_slot' => '09-12']);
});

function mtPayAdvance(Order $order): Order
{
    $p = app(PaymentService::class)->start($order, $order->stage('advance'), $order->buyer, 'payme');
    app(EscrowService::class)->fund($p);

    return $order->refresh();
}

function mtForm(array $override = [], int $photos = 4): array
{
    return [
        'width_mm' => 2410, 'height_mm' => 2615, 'depth_mm' => 620, 'wall_skew_mm' => 8, 'socket_height_mm' => 300, 'plinth_mm' => 80,
        'note' => '', 'signer_name' => 'Nodira Rahimova', 'signed_at' => now()->utc()->toIso8601String(), 'consent' => '1',
        'signature' => UploadedFile::fake()->image('sig.png', 200, 80),
        'photos' => array_combine(array_slice(MeasurementReport::PHOTOS, 0, $photos), array_map(fn ($i) => UploadedFile::fake()->image("p$i.jpg", 300, 400), range(1, $photos))),
        ...$override,
    ];
}

it('assigns a measurer when the advance is paid', function () {
    $o = mtPayAdvance($this->order);

    expect($o->status)->toBe('measuring')->and($o->measurer_id)->toBe($this->jasur->id)
        ->and(AuditLog::where('event', 'order.measurer_assigned')->where('subject_id', $o->id)->count())->toBe(1);
});

it('picks the measurer with the fewest tasks that day', function () {
    $second = User::factory()->create(['phone' => '998935550022', 'name' => 'Ikkinchi o‘lchovchi']);
    $second->assignRole('measurer');
    $first = mtPayAdvance($this->order);
    expect($first->measurer_id)->toBe($this->jasur->id);

    // Jasurda bitta vazifa bor — keyingi buyurtma ikkinchisiga
    $another = $first->replicate(['measurer_id']);
    $another->number = 'UM-TEST';
    $request = $first->request->replicate(['number']);
    $request->number = 'S-TEST';
    $request->save();
    $offer = $first->offer->replicate();
    $offer->request_id = $request->id;
    $offer->save();
    $another->request_id = $request->id;
    $another->offer_id = $offer->id;
    $another->status = 'measuring';
    $another->saveQuietly();
    expect(app(MeasurerAssigner::class)->assign($another->refresh())?->id)->toBe($second->id);
});

it('shows only my open tasks on the today page', function () {
    mtPayAdvance($this->order);

    $this->actingAs($this->jasur)->get('/olchovchi')->assertOk()
        ->assertInertia(fn ($p) => $p->component('Measurer/Tasks')->where('total', 1)->where('done', 0)->where('tasks.0.state', 'current')
            ->where('tasks.0.number', $this->order->number)->where('tasks.0.slot', '09–12'));

    $other = User::factory()->create(['phone' => '998935550033']);
    $other->assignRole('measurer');
    $this->actingAs($other)->get('/olchovchi')->assertInertia(fn ($p) => $p->where('total', 0));
});

it('keeps non-measurers out and other measurers away from the report', function () {
    $o = mtPayAdvance($this->order);
    $this->actingAs($o->buyer)->get('/olchovchi')->assertForbidden();

    $other = User::factory()->create(['phone' => '998935550033']);
    $other->assignRole('measurer');
    $this->actingAs($other)->get("/olchovchi/buyurtma/{$o->id}/dalolatnoma")->assertNotFound();
    $this->actingAs($other)->post("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm())->assertNotFound();
});

it('stores the report with photos and signature and moves the order to estimate approval', function () {
    $o = mtPayAdvance($this->order);

    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm())->assertCreated();

    $r = MeasurementReport::sole();
    expect($o->refresh()->status)->toBe('estimate_approval')->and($o->stage('measurement')->status)->toBe('confirmed')
        ->and($r->width_mm)->toBe(2410)->and($r->skewWarning())->toBeTrue()->and($r->getMedia('photos'))->toHaveCount(4)
        ->and($r->getFirstMedia('signature'))->not->toBeNull()->and($r->getMedia('photos')->pluck('custom_properties.label')->sort()->values()->all())->toBe(['ceiling', 'corner', 'general', 'socket'])
        ->and(AuditLog::where('event', 'order.measured')->where('subject_id', $o->id)->count())->toBe(1);
});

it('is idempotent: a resent report does not duplicate anything', function () {
    $o = mtPayAdvance($this->order);
    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm())->assertCreated();

    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm())->assertOk();

    expect(MeasurementReport::count())->toBe(1)->and(MeasurementReport::sole()->getMedia('photos'))->toHaveCount(4);
});

it('rejects a report without all four photos, consent or signature', function (array $override, int $photos, string $field) {
    $o = mtPayAdvance($this->order);

    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm($override, $photos))->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(MeasurementReport::count())->toBe(0)->and($o->refresh()->status)->toBe('measuring');
})->with([
    'three photos' => [[], 3, 'photos.ceiling'],
    'no consent' => [['consent' => null], 4, 'consent'],
    'no signature' => [['signature' => null], 4, 'signature'],
    'absurd width' => [['width_mm' => 20], 4, 'width_mm'],
]);

it('refuses a report when the order is not being measured', function () {
    $o = mtPayAdvance($this->order);
    $o->forceFill(['measurer_id' => $this->jasur->id])->save();
    app(OrderStateMachine::class)->transition($o->refresh(), 'estimate_approval', $this->jasur);

    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm())->assertStatus(409);
    expect(MeasurementReport::count())->toBe(0);
});

it('sums the measurer earnings over several reports without lazy loading (QA2-002)', function () {
    Setting::put('measurer_fee_tiyin', 80_000_00);
    $o = mtPayAdvance($this->order);
    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm())->assertCreated();
    // Ikkinchi buyurtma va dalolatnoma — to‘plamda >1 model bo‘lganda lazy-load tekshiruvi ishga tushadi
    $request = $o->request->replicate(['number']);
    $request->number = 'S-TEST2';
    $request->save();
    $offer = $o->offer->replicate();
    $offer->request_id = $request->id;
    $offer->save();
    $two = $o->replicate(['measurer_id']);
    $two->number = 'UM-TEST2';
    $two->request_id = $request->id;
    $two->offer_id = $offer->id;
    $two->status = 'measuring';
    $two->measurer_id = $this->jasur->id;
    $two->saveQuietly();
    MeasurementReport::first()->replicate()->fill(['order_id' => $two->id])->save();

    $this->actingAs($this->jasur)->get('/olchovchi')->assertOk()->assertInertia(fn ($p) => $p->where('done', 2)->where('earned', 160_000_00));
});

it('keeps the fee of the day of the visit and totals it per month, repeat visits included (FUNC-10)', function () {
    $this->travelTo('2027-05-20 10:00:00');
    $o = mtPayAdvance($this->order);
    $admin = User::firstWhere('phone', '998901112200');
    $fee = function (int $som) use ($admin) {
        $p = $this->actingAs($admin)->get('/admin/sozlamalar')->viewData('page')['props'];
        $this->post('/admin/sozlamalar', ['split' => $p['split'], 'plans' => $p['plans'], 'leads' => $p['leads'], 'second_approval' => $p['secondApproval'], 'measurer_fee' => $som])
            ->assertSessionHas($som < 0 ? 'errors' : 'status');
    };
    $fee(80_000);
    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm())->assertCreated();
    app(MeasurementService::class)->remeasure($o->refresh(), User::firstWhere('phone', '998901112233'), today()->addDay(), 'qayta');

    $this->travelTo('2027-06-01 00:00:00');
    $fee(100_000);
    $fee(-1);
    // may oyida imzolangan, iyunda yetib kelgan (offline) — iyun hisobida
    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm(['signed_at' => now()->subHour()->utc()->toIso8601String()]))->assertCreated();

    $row = ['name' => $this->jasur->name, 'now' => ['count' => 1, 'amount' => 100_000_00], 'prev' => ['count' => 1, 'amount' => 80_000_00]];
    $this->actingAs($admin)->get('/admin/moliya')->assertInertia(fn ($p) => $p->where('measurers', [$row]));
    $this->travelTo('2027-08-01 00:00:00');
    $this->get('/admin/moliya')->assertInertia(fn ($p) => $p->where('measurers', []));
});

it('lists finished reports for the day and the schedule', function () {
    $o = mtPayAdvance($this->order);
    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm())->assertCreated();

    $this->actingAs($this->jasur)->get('/olchovchi')->assertInertia(fn ($p) => $p->where('done', 1)->where('total', 1)->where('tasks.0.state', 'done'));
    $this->actingAs($this->jasur)->get('/olchovchi/dalolatnomalar')->assertInertia(fn ($p) => $p->has('reports', 1)->where('reports.0.skew', true)->where('reports.0.size', '2410 × 2615 × 620'));
    $this->actingAs($this->jasur)->get('/olchovchi/jadval')->assertOk()->assertInertia(fn ($p) => $p->has('days', 0));
    $this->actingAs($this->jasur)->get('/olchovchi/profil')->assertOk();
});

it('stops the measurer seeing the order once measuring is over', function () {
    $o = mtPayAdvance($this->order);
    $m = $o->measurer;
    expect(app(OrderStateMachine::class)->roles($o, $m))->toBe(['measurer']);

    DB::table('orders')->where('id', $o->id)->update(['status' => 'production']);
    expect(app(OrderStateMachine::class)->roles($o->refresh(), $m))->toBe([]);
    $this->actingAs($m)->get(route('orders.show', $o))->assertNotFound();
});

it('shows the report to the buyer, the seller and staff, and its files to nobody else (FUNC-101)', function () {
    $o = mtPayAdvance($this->order);
    $this->actingAs($this->jasur)->postJson("/olchovchi/buyurtma/{$o->id}/dalolatnoma", mtForm())->assertCreated();
    $file = route('orders.file', [$o->id, MeasurementReport::sole()->getFirstMedia('signature')], false);
    $mod = User::firstWhere('phone', '998901112233');

    $this->actingAs($o->buyer)->get("/buyurtma/{$o->id}")->assertInertia(fn ($p) => $p->where('order.measurement.width', 2410)->where('order.measurement.skewWarn', true)->has('order.measurement.photos', 4));
    foreach ([$o->buyer, $o->seller->user, $mod] as $u) {
        $this->actingAs($u)->get($file)->assertOk();
    }
    $this->actingAs($o->seller->user)->get("/usta/buyurtmalar?buyurtma={$o->id}")->assertInertia(fn ($p) => $p->where('selected.measurement.signer', 'Nodira Rahimova'));
    $this->actingAs(User::factory()->create()->assignRole('buyer'))->get($file)->assertNotFound();
});
