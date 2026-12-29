<?php

use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Payments\PaymentService;
use App\Models\Offer;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Telegram\LogTelegramNotifier;
use App\Services\Telegram\TelegramNotifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->buyer = User::firstWhere('phone', '998934562108');
    $this->mod = User::firstWhere('phone', '998901112233');
    $this->seller = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $req = ServiceRequest::where('buyer_id', $this->buyer->id)->where('status', 'open')->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();
    $this->order = app(OrderService::class)->select(Offer::where('request_id', $req->id)->where('seller_id', $this->seller->id)->sole(), $this->buyer);
    $this->app->instance(SmsSender::class, $this->sms = new LogSmsSender);
    $this->app->instance(TelegramNotifier::class, new LogTelegramNotifier);
});

it('shows order messages on the site and texts a buyer without Telegram when a decision is needed (FUNC-24)', function (bool $telegram) {
    $this->buyer->update(['telegram_chat_id' => $telegram ? '555' : null]);
    $escrow = app(EscrowService::class);
    $escrow->fund(app(PaymentService::class)->start($this->order, $this->order->stage('advance'), $this->buyer, 'payme'));
    app(OrderStateMachine::class)->transition($this->order->refresh(), 'estimate_approval', $this->order->measurer);
    $total = $this->order->total_tiyin;

    $escrow->proposeRevision($this->order->refresh(), $this->seller->user, $total + 1_000_000);

    $texts = collect($this->sms->sent)->where('phone', $this->buyer->phone);
    expect($texts)->toHaveCount($telegram ? 0 : 1);

    $this->actingAs($this->buyer)->get('/buyurtmalarim')->assertInertia(fn ($p) => $p->where('unread', 1));
    $this->get('/hisob')->assertInertia(fn ($p) => $p->component('Account')->has('notices', 1)
        ->where('notices.0.url', "/buyurtma/{$this->order->id}")->where('notices.0.unread', true)
        ->where('notices.0.text', fn (string $t) => str_starts_with($t, "#{$this->order->number}") && ! str_contains($t, 'http'))
        ->where('unread', 0));
    $this->get('/hisob')->assertInertia(fn ($p) => $p->where('notices.0.unread', false));

    // Usta ham: "avans tushdi" xabari kabinetidagi ro‘yxatda, o‘qilgani belgilanadi
    $this->actingAs($this->seller->user)->get('/usta/profil')->assertInertia(fn ($p) => $p->where('notices.0.url', "/buyurtma/{$this->order->id}")->where('notices.0.unread', true));
    $this->post('/usta/bildirishnomalar/oqildi');
    expect(UserNotice::where('user_id', $this->seller->user_id)->whereNull('read_at')->count())->toBe(0);
})->with(['Telegramsiz' => false, 'Telegram bilan' => true]);

it('takes a support ticket, lets staff answer once and tells the user (FUNC-117)', function () {
    $this->actingAs($this->buyer)->post('/yordam', ['topic' => 'order', 'order_id' => $this->order->id, 'body' => 'Usta javob bermayapti, yordam bering'])->assertSessionHas('status');
    $ticket = SupportTicket::sole();
    expect($ticket->phone)->toBe($this->buyer->phone)->and(DB::table('support_tickets')->value('body'))->not->toContain('Usta');

    // Begona buyurtma qabul qilinmaydi, boshqa odam murojaatni ko‘rmaydi
    $stranger = User::firstWhere('phone', '998932104418');
    $this->actingAs($stranger)->post('/yordam', ['topic' => 'order', 'order_id' => $this->order->id, 'body' => 'Begona buyurtma haqida'])->assertSessionHasErrors('order_id');
    $this->get('/yordam')->assertInertia(fn ($p) => $p->has('tickets', 0)->where('orders', fn ($o) => collect($o)->doesntContain('id', $this->order->id)));
    $this->get('/admin/murojaatlar')->assertForbidden();
    $this->post("/admin/murojaatlar/{$ticket->id}", ['reply' => 'soxta javob'])->assertForbidden();

    $this->actingAs($this->mod)->get('/admin/murojaatlar')->assertInertia(fn ($p) => $p->component('Admin/Support')->where('rows.0.order.id', $this->order->id)->where('admin.counts.support', 1));
    $this->post("/admin/murojaatlar/{$ticket->id}", ['reply' => ''])->assertSessionHasErrors('reply');
    $this->post("/admin/murojaatlar/{$ticket->id}", ['reply' => 'Usta bilan gaplashdik'])->assertSessionHas('status');
    $this->post("/admin/murojaatlar/{$ticket->id}", ['reply' => 'Ikkinchi javob'])->assertSessionHas('error');
    expect($ticket->refresh()->reply)->toBe('Usta bilan gaplashdik')->and(collect($this->sms->sent)->where('phone', $this->buyer->phone))->toHaveCount(1);
    $this->actingAs($this->buyer)->get('/yordam')->assertInertia(fn ($p) => $p->where('tickets.0.reply', 'Usta bilan gaplashdik'));
});

it('lets a guest who cannot log in ask for help, with a valid phone and a limit', function () {
    $send = fn (string $phone) => $this->withoutMiddleware(ThrottleRequests::class)->post('/yordam', ['topic' => 'login', 'phone' => $phone, 'body' => 'SMS kod kelmayapti, nima qilay']);
    $this->get('/yordam')->assertOk();
    $send('123')->assertSessionHasErrors('phone');
    foreach (range(1, SupportTicket::MAX_OPEN) as $_) {
        $send('+998 90 000 00 01')->assertSessionHasNoErrors();
    }
    $send('+998 90 000 00 01')->assertSessionHasErrors('body');
    expect(SupportTicket::whereNull('user_id')->where('phone', '998900000001')->count())->toBe(SupportTicket::MAX_OPEN);

    $this->actingAs($this->mod)->post('/admin/murojaatlar/'.SupportTicket::value('id'), ['reply' => 'Telefon qilindi']);
    expect($this->sms->sent)->toBeEmpty();
});
