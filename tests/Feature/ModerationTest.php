<?php

use App\Domain\Orders\OrderService;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->sms = new LogSmsSender;
    $this->app->instance(SmsSender::class, $this->sms);
    $this->mod = User::firstWhere('phone', '998901112233');
    $this->admin = User::firstWhere('phone', '998901112200');
    $this->buyer = User::firstWhere('phone', '998934562108');
    $this->seller = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $this->offer = Offer::where('seller_id', $this->seller->id)->where('status', 'sent')
        ->whereHas('request', fn ($q) => $q->where('buyer_id', $this->buyer->id)->where('status', 'open'))->firstOrFail();
});

it('suspends a verified seller: hidden, not selectable, restorable, audited (FUNC-15)', function () {
    $url = "/admin/ustalar/{$this->seller->id}";
    $this->actingAs($this->buyer)->post("$url/toxtatish", ['reason' => 'Sifatsiz ish'])->assertForbidden();
    $this->actingAs($this->mod)->post("$url/toxtatish", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("$url/toxtatish", ['reason' => 'Sifatsiz ish'])->assertSessionHasNoErrors();

    expect($this->seller->refresh()->status)->toBe('suspended')->and($this->seller->review_note)->toBe('Sifatsiz ish')
        ->and(end($this->sms->sent)['message'])->toContain('Sifatsiz ish')
        ->and(AuditLog::where('event', 'seller.suspended')->sole()->actor_id)->toBe($this->mod->id);
    $this->get("/ustalar/{$this->seller->id}")->assertNotFound();
    expect(fn () => app(OrderService::class)->select($this->offer, $this->buyer))->toThrow(ValidationException::class);
    expect(Order::where('offer_id', $this->offer->id)->exists())->toBeFalse();

    $this->post("$url/tiklash")->assertSessionHasNoErrors();
    expect($this->seller->refresh()->status)->toBe('verified');
    $this->get("/ustalar/{$this->seller->id}")->assertOk();
});

it('blocks a user: session ends, login is refused, requests close; only an admin may do it (FUNC-15)', function () {
    $user = User::factory()->create(['phone' => '998900000777'])->assignRole('buyer');
    $req = $this->offer->request->replicate(['number'])->fill(['buyer_id' => $user->id]);
    $req->save();
    $url = "/admin/foydalanuvchilar/{$user->id}";

    $this->actingAs($this->mod)->post("$url/bloklash", ['reason' => 'Firibgarlik'])->assertForbidden();
    $this->actingAs($this->admin)->post("$url/bloklash", ['reason' => 'Firibgarlik'])->assertSessionHasNoErrors();
    expect($user->refresh()->blocked_at)->not->toBeNull()->and(ServiceRequest::find($req->id)->status)->toBe('closed');

    $this->actingAs($user)->get('/buyurtmalarim')->assertRedirect('/kirish');
    $this->assertGuest();
    $this->post('/kirish/sms', ['phone' => $user->phone]);
    $this->post('/kirish/tasdiq', ['phone' => $user->phone, 'code' => sentCode($this->sms)])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->actingAs($this->admin)->post("$url/ochish")->assertSessionHasNoErrors();
    $this->actingAs($user->refresh())->get('/buyurtmalarim')->assertOk();
});

it('refuses to block staff or a user with an open order, and takes a blocked applicant out of the queue', function () {
    app(OrderService::class)->select($this->offer, $this->buyer);
    $pending = Seller::firstWhere('status', 'pending');
    $block = fn (User $u) => $this->actingAs($this->admin)->post("/admin/foydalanuvchilar/{$u->id}/bloklash", ['reason' => 'Firibgarlik']);

    foreach ([$this->mod, $this->admin, $this->buyer, $this->seller->user] as $u) {
        $block($u)->assertSessionHasErrors('moderation');
        expect($u->refresh()->blocked_at)->toBeNull();
    }
    $block($pending->user)->assertSessionHasNoErrors();
    expect($pending->refresh()->status)->toBe('draft');
});

it('lets staff find and read orders and users; opening the chat is audited (FUNC-19)', function () {
    $order = app(OrderService::class)->select($this->offer, $this->buyer);
    Message::create(['order_id' => $order->id, 'user_id' => $this->buyer->id, 'body' => 'QA_salom']);

    $this->actingAs($this->buyer)->get('/admin/buyurtmalar')->assertForbidden();
    $this->get("/admin/buyurtmalar/{$order->id}")->assertForbidden();
    $this->get('/admin/foydalanuvchilar')->assertForbidden();

    $this->actingAs($this->mod);
    foreach ([$order->number, '93 456 21 08', 'Akmal'] as $q) {
        $this->get('/admin/buyurtmalar?'.http_build_query(['q' => $q, 'holat' => 'awaiting_advance']))
            ->assertInertia(fn ($p) => $p->where('rows', fn ($rows) => collect($rows)->contains('id', $order->id)));
    }
    $this->get('/admin/buyurtmalar?q=%25')->assertInertia(fn ($p) => $p->has('rows', 0));

    $this->get("/admin/buyurtmalar/{$order->id}")->assertOk()->assertInertia(fn ($p) => $p->where('chat', null)->where('chatCount', 1)->where('order.measurement', null));
    expect(AuditLog::where('event', 'order.chat_viewed')->count())->toBe(0);
    $this->get("/admin/buyurtmalar/{$order->id}?chat=1")->assertInertia(fn ($p) => $p->where('chat.0.text', 'QA_salom'));
    expect(AuditLog::where('event', 'order.chat_viewed')->sole()->actor_id)->toBe($this->mod->id);

    $this->get('/admin/foydalanuvchilar?q=934562108')->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.id', $this->buyer->id));
    $this->get("/admin/foydalanuvchilar/{$this->buyer->id}")->assertInertia(fn ($p) => $p->where('can.block', false)->where('orders', fn ($o) => collect($o)->contains('id', $order->id)));
});
