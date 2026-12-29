<?php

use App\Domain\Orders\OrderService;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WarrantyClaim;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->buyer = User::firstWhere('phone', '998934562108');
    $this->seller = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $req = ServiceRequest::where('buyer_id', $this->buyer->id)->where('status', 'open')->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();
    $this->order = app(OrderService::class)->select(Offer::where('request_id', $req->id)->where('seller_id', $this->seller->id)->sole(), $this->buyer);
    $this->url = "/buyurtma/{$this->order->id}/kafolat";
    $this->claim = ['description' => 'Eshik ilgagi sinib qoldi'];
});

function waClose(Order $o): void
{
    DB::table('orders')->where('id', $o->id)->update(['status' => 'closed', 'closed_at' => now()]);
}

it('takes a warranty claim from the buyer, an answer from the seller and closes it (FUNC-14)', function () {
    $this->actingAs($this->buyer)->post($this->url, $this->claim)->assertSessionHasErrors('warranty'); // hali yopilmagan
    waClose($this->order);
    $this->actingAs(User::factory()->create())->post($this->url, $this->claim)->assertNotFound();
    $this->actingAs($this->seller->user)->post($this->url, $this->claim)->assertNotFound();
    $this->actingAs($this->buyer)->post($this->url, [...$this->claim, 'photos' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasNoErrors();
    $this->actingAs($this->buyer)->post($this->url, $this->claim)->assertSessionHasErrors('warranty'); // bitta ochiq murojaat
    $claim = WarrantyClaim::sole();

    $photo = null;
    $this->actingAs($this->seller->user)->get("/buyurtma/{$this->order->id}")->assertInertia(function ($p) use (&$photo) {
        $p->where('order.warranty.canClaim', false)->where('order.warranty.claims.0.canAnswer', true)->where('order.warranty.claims.0.canResolve', false);
        $photo = $p->toArray()['props']['order']['warranty']['claims'][0]['photos'][0];
    });
    $this->get($photo)->assertOk();
    $this->get('/usta/buyurtmalar')->assertInertia(fn ($p) => $p->where('claims.0.order', $this->order->id));
    $this->actingAs(User::factory()->create())->get($photo)->assertNotFound();
    $this->actingAs($this->buyer)->post("/kafolat/{$claim->id}/javob", ['reply' => 'Ertaga boraman'])->assertNotFound();
    $this->actingAs($this->buyer)->post("/kafolat/{$claim->id}/moderator")->assertSessionHasErrors('warranty'); // muddat hali o‘tmagan

    $this->actingAs($this->seller->user)->post("/kafolat/{$claim->id}/hal")->assertNotFound();
    $this->post("/kafolat/{$claim->id}/javob", ['reply' => 'Ertaga boraman'])->assertSessionHasNoErrors();
    $this->post("/kafolat/{$claim->id}/javob", ['reply' => 'Yana bir javob'])->assertSessionHasErrors('warranty');
    $this->actingAs($this->buyer)->post("/kafolat/{$claim->id}/hal")->assertSessionHasNoErrors();
    expect($claim->fresh())->status->toBe('resolved')->reply->toBe('Ertaga boraman')
        ->and($this->seller->user->notices()->pluck('kind'))->toContain('notify.warranty_opened', 'notify.warranty_resolved')
        ->and($this->buyer->notices()->pluck('kind'))->toContain('notify.warranty_answered');
    $this->get("/buyurtma/{$this->order->id}")->assertInertia(fn ($p) => $p->where('order.warranty.canClaim', true));
});

it('refuses claims once the warranty has run out', function () {
    waClose($this->order);
    $this->travelTo(now()->addMonths($this->order->offer->warranty_months)->addDay());
    $this->actingAs($this->buyer)->post($this->url, $this->claim)->assertSessionHasErrors('warranty');
});

it('hands a claim to the support queue once: by the buyer or when the seller stays silent', function () {
    waClose($this->order);
    $this->actingAs($this->buyer)->post($this->url, $this->claim);
    $claim = WarrantyClaim::sole();
    $this->artisan('orders:tick');
    expect(SupportTicket::count())->toBe(0);

    $this->travel(73)->hours();
    $this->artisan('orders:tick');
    $this->artisan('orders:tick');
    $ticket = SupportTicket::sole();
    expect($ticket)->topic->toBe('warranty')->order_id->toBe($this->order->id)->user_id->toBe($this->buyer->id)->body->toContain('ilgagi');
    $this->actingAs($this->buyer)->post("/kafolat/{$claim->id}/moderator")->assertSessionHasErrors('warranty');

    // Moderatorga o‘tgan bo‘lsa ham usta javob bera oladi, xodim murojaatni buyurtma kartasida ko‘radi
    $this->actingAs($this->seller->user)->post("/kafolat/{$claim->id}/javob", ['reply' => 'Kecha tuzatdim'])->assertSessionHasNoErrors();
    $mod = User::firstWhere('phone', '998901112233');
    expect($mod->notices()->where('kind', 'notify.warranty_escalated')->count())->toBe(1);
    $this->actingAs($mod)->get("/admin/buyurtmalar/{$this->order->id}")->assertInertia(fn ($p) => $p->where('order.warranty.claims.0.reply', 'Kecha tuzatdim')->where('order.warranty.claims.0.canAnswer', false));
});
