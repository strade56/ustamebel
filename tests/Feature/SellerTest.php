<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerException;
use App\Domain\Offers\LeadPricing;
use App\Domain\Offers\OfferService;
use App\Domain\Offers\SubscriptionService;
use App\Domain\Orders\OrderNotifier;
use App\Domain\Orders\OrderService;
use App\Jobs\DeliverMessage;
use App\Jobs\NotifySellersOfRequest;
use App\Jobs\SendOrderNotification;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Plan;
use App\Models\Seller;
use App\Models\SellerDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Services\Telegram\LogTelegramNotifier;
use App\Services\Telegram\TelegramNotifier;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->ledger = app(Ledger::class);
    $this->akmal = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $this->telegram = new LogTelegramNotifier;
    $this->app->instance(TelegramNotifier::class, $this->telegram);
});

/** Akmal xizmat qiladigan ochiq so‘rov (byudjet so‘mda). */
function openRequest(int $highSom = 9_400_000, string $district = 'sergeli', string $type = 'shkaf-kupe'): ServiceRequest
{
    return ServiceRequest::create([
        'buyer_id' => User::firstWhere('phone', '998934562108')->id,
        'furniture_type_id' => FurnitureType::firstWhere('slug', $type)->id,
        'district_id' => District::firstWhere('slug', $district)->id,
        'address' => 'Sergeli, 5-mavze, 12-uy',
        'budget_low_tiyin' => Money::fromSom(7_800_000),
        'budget_high_tiyin' => Money::fromSom($highSom),
        'preferred_date' => today()->addDays(2),
        'preferred_slot' => '12-15',
        'closes_at' => now()->addHours(ServiceRequest::OPEN_HOURS),
    ]);
}

function offerData(int $som = 8_100_000): array
{
    return ['price_tiyin' => Money::fromSom($som), 'duration_days' => 14, 'comment' => null, 'portfolio_item_ids' => []];
}

describe('ledger', function () {
    it('posts balanced transfers and keeps the books at zero', function () {
        $wallet = Ledger::leadWallet($this->akmal->id);
        $this->ledger->transfer('t1', 'lead.topup', 'clearing:payme', $wallet, 50_000_00);

        expect($this->ledger->balance($wallet))->toBe(Money::fromSom(240_000 + 50_000))
            ->and((int) DB::table('ledger_entries')->where('side', 'debit')->sum('amount_tiyin'))
            ->toBe((int) DB::table('ledger_entries')->where('side', 'credit')->sum('amount_tiyin'));
    });

    it('is idempotent by key', function () {
        $wallet = Ledger::leadWallet($this->akmal->id);
        $a = $this->ledger->transfer('same', 'lead.topup', 'clearing:payme', $wallet, 1_000_00);
        $b = $this->ledger->transfer('same', 'lead.topup', 'clearing:payme', $wallet, 1_000_00);

        expect($a->id)->toBe($b->id)->and($this->ledger->balance($wallet))->toBe(Money::fromSom(241_000));
    });

    it('rejects unbalanced or non-positive lines', function (array $lines) {
        $this->ledger->post('bad', 'x', $lines);
    })->throws(InvalidArgumentException::class)->with([
        'unbalanced' => [[['account' => 'clearing:payme', 'side' => 'debit', 'amount' => 100], ['account' => 'platform:leads', 'side' => 'credit', 'amount' => 90]]],
        'zero' => [[['account' => 'clearing:payme', 'side' => 'debit', 'amount' => 0], ['account' => 'platform:leads', 'side' => 'credit', 'amount' => 0]]],
    ]);

    it('never lets a wallet go negative and rolls back', function () {
        $wallet = Ledger::leadWallet($this->akmal->id);
        $count = DB::table('ledger_transactions')->count();

        expect(fn () => $this->ledger->transfer('over', 'lead.charge', $wallet, 'platform:leads', Money::fromSom(240_001)))
            ->toThrow(LedgerException::class);
        expect($this->ledger->balance($wallet))->toBe(Money::fromSom(240_000))
            ->and(DB::table('ledger_transactions')->count())->toBe($count);
    });

    it('blocks debits from a frozen account but allows credits', function () {
        $wallet = Ledger::leadWallet($this->akmal->id);
        $this->ledger->freeze($wallet);

        expect(fn () => $this->ledger->transfer('f1', 'lead.charge', $wallet, 'platform:leads', 100))->toThrow(LedgerException::class);
        $this->ledger->transfer('f2', 'lead.topup', 'clearing:payme', $wallet, 100);
        $this->ledger->unfreeze($wallet);
        $this->ledger->transfer('f3', 'lead.charge', $wallet, 'platform:leads', 100);

        expect($this->ledger->balance($wallet))->toBe(Money::fromSom(240_000));
    });

    it('is guarded by the database too', function () {
        expect(fn () => DB::table('ledger_accounts')->where('code', Ledger::leadWallet($this->akmal->id))->update(['balance_tiyin' => -1]))
            ->toThrow(Exception::class);
    });
});

describe('lead pricing', function () {
    it('uses the budget matrix and the plan discount', function () {
        $pricing = app(LeadPricing::class);
        $sardor = Seller::firstWhere('brand_name', 'Sardor Wood'); // standard

        expect($pricing->quote($this->akmal, openRequest(6_000_000))['price'])->toBe(Money::fromSom(16_000)) // Pro −20%
            ->and($pricing->quote($this->akmal, openRequest(9_400_000))['base'])->toBe(Money::fromSom(25_000))
            ->and($pricing->quote($this->akmal, openRequest(30_000_000))['base'])->toBe(Money::fromSom(45_000))
            ->and($pricing->quote($sardor, openRequest(9_400_000))['price'])
            ->toBe(Money::fromSom(25_000) - intdiv(Money::fromSom(25_000) * $sardor->plan()->lead_discount_bps, 10_000));
    });

    it('counts the monthly quota (Pro is unlimited)', function () {
        $pricing = app(LeadPricing::class);
        $free = Seller::firstWhere('brand_name', 'Mebel Lux Sergeli');

        expect($pricing->quotaLeft($this->akmal))->toBeNull()
            ->and($pricing->quotaLeft($free))->toBe(Plan::firstWhere('code', 'free')->monthly_lead_quota);
    });
});

describe('offer service', function () {
    it('creates the offer, charges the lead from the wallet and records it', function () {
        $req = openRequest();
        $offer = app(OfferService::class)->submit($this->akmal, $req, offerData());

        $lead = Lead::firstWhere('offer_id', $offer->id);
        expect($offer->price_tiyin)->toBe(Money::fromSom(8_100_000))
            ->and($lead->price_tiyin)->toBe(Money::fromSom(20_000))
            ->and($this->ledger->balance(Ledger::leadWallet($this->akmal->id)))->toBe(Money::fromSom(220_000))
            ->and($this->ledger->balance('platform:leads'))->toBeGreaterThanOrEqual(Money::fromSom(20_000))
            ->and($req->fresh()->offers_count)->toBe(1);
    });

    it('refuses with a translated reason', function (Closure $setup, string $key) {
        $req = openRequest();
        $seller = $setup($this->akmal, $req);

        try {
            app(OfferService::class)->submit($seller, $req->fresh(), offerData());
            $this->fail('kutilgan xato yo‘q');
        } catch (ValidationException $e) {
            expect($e->errors()['offer'][0])->toBe(__($key));
        }
        expect(Offer::where('request_id', $req->id)->where('seller_id', $seller->id)->count())->toBeLessThanOrEqual(1);
    })->with([
        'not verified' => [fn (Seller $s) => tap($s, fn () => $s->forceFill(['status' => 'pending'])->save()), 'offer.error.not_verified'],
        'closed' => [fn (Seller $s, ServiceRequest $r) => tap($s, fn () => $r->update(['status' => 'closed'])), 'offer.error.closed'],
        'expired' => [fn (Seller $s, ServiceRequest $r) => tap($s, fn () => $r->update(['closes_at' => now()->subMinute()])), 'offer.error.closed'],
        'other district' => [fn (Seller $s, ServiceRequest $r) => tap($s, fn () => $r->update(['district_id' => District::firstWhere('slug', 'yunusobod')->id])), 'offer.error.not_matching'],
        'duplicate' => [fn (Seller $s, ServiceRequest $r) => tap($s, fn () => app(OfferService::class)->submit($s, $r, offerData())), 'offer.error.duplicate'],
        'no balance' => [fn (Seller $s) => tap($s, fn () => app(Ledger::class)->transfer('drain', 'lead.refund', Ledger::leadWallet($s->id), 'clearing:payme', Money::fromSom(240_000))), 'offer.error.balance'],
    ]);

    it('rolls the offer back when the lead cannot be paid', function () {
        $req = openRequest();
        $this->ledger->transfer('drain', 'lead.refund', Ledger::leadWallet($this->akmal->id), 'clearing:payme', Money::fromSom(240_000));

        expect(fn () => app(OfferService::class)->submit($this->akmal, $req, offerData()))->toThrow(ValidationException::class);
        expect(Offer::where('request_id', $req->id)->count())->toBe(0)->and($req->fresh()->offers_count)->toBe(0);
    });

    it('enforces the monthly quota of the free plan', function () {
        $free = Seller::firstWhere('brand_name', 'Mebel Lux Sergeli');
        $quota = Plan::firstWhere('code', 'free')->monthly_lead_quota;
        $this->ledger->transfer('more', 'lead.topup', 'clearing:payme', Ledger::leadWallet($free->id), Money::fromSom(1_000_000));
        foreach (range(1, $quota) as $i) {
            app(OfferService::class)->submit($free, openRequest(), offerData());
        }

        expect(fn () => app(OfferService::class)->submit($free, openRequest(), offerData()))
            ->toThrow(ValidationException::class, __('offer.error.quota'));
    });

    it('closes the request at the fifth offer', function () {
        $req = openRequest(9_400_000, 'chilonzor');
        foreach (['Sardor Wood', 'DreamHouse Mebel', 'Mebel Lux Sergeli', 'Komfort Korpus'] as $brand) {
            Offer::create(['request_id' => $req->id, 'seller_id' => Seller::firstWhere('brand_name', $brand)->id, 'price_tiyin' => 1, 'duration_days' => 1, 'warranty_months' => 1]);
        }
        $req->update(['offers_count' => 4]);

        app(OfferService::class)->submit($this->akmal, $req->fresh(), offerData());

        expect($req->fresh()->status)->toBe('closed')->and($req->fresh()->offers_count)->toBe(5);
    });
});

describe('seller pages', function () {
    beforeEach(fn () => $this->actingAs($this->akmal->user));

    it('shows the feed with lead prices and my sent offer', function () {
        $this->get('/usta/sorovlar')->assertOk()->assertInertia(fn ($p) => $p->component('Seller/Feed')
            ->where('balance', Money::fromSom(240_000))
            ->has('items', 5)
            ->where('items', fn ($items) => collect($items)->contains(fn ($i) => $i['myOffer'] === Money::fromSom(8_100_000))
                && collect($items)->every(fn ($i) => ! str_contains($i['place'], '-uy')))
            ->where('seller.name', 'Akmal Mebel'));
    });

    it('filters by budget and district', function () {
        $sergeli = District::firstWhere('slug', 'sergeli')->id;
        $this->get("/usta/sorovlar?tuman[]={$sergeli}&byudjet=12-18")->assertInertia(fn ($p) => $p->has('items', 1)
            ->where('filters.districts', [$sergeli])->where('filters.budget', '12-18'));
    });

    it('keeps buyers and guests out', function () {
        // byudjeti yo‘q so‘rov oxirida (PostgreSQL null’ni tepaga qo‘yadi)
        $noBudget = openRequest();
        $noBudget->update(['budget_high_tiyin' => null]);
        $this->get('/usta/sorovlar?saralash=budget')->assertInertia(fn ($p) => $p->where('items', fn ($i) => count($i) > 1 && collect($i)->last()['id'] === $noBudget->id));

        $this->actingAs(User::firstWhere('phone', '998934562108'))->get('/usta/sorovlar')->assertForbidden();
        auth()->logout();
        $this->get('/usta/sorovlar')->assertRedirect('/kirish');
    });

    it('notifies the buyer on Telegram only about the first offer', function () {
        $req = openRequest();
        User::find($req->buyer_id)->update(['telegram_chat_id' => '555']);

        $this->post("/usta/sorovlar/{$req->id}/taklif", ['price' => 8_100_000, 'duration_days' => 14])->assertSessionHasNoErrors();
        expect($this->telegram->sent)->toHaveCount(1)->and($this->telegram->sent[0]['chat'])->toBe('555')
            ->and($this->telegram->sent[0]['text'])->toContain($req->number);

        $this->post("/usta/sorovlar/{$req->id}/taklif", ['price' => 8_000_000, 'duration_days' => 10]);
        expect($this->telegram->sent)->toHaveCount(1);
    });

    it('sends an offer from the form', function () {
        $req = openRequest();
        $photos = $this->akmal->portfolio()->limit(2)->pluck('id')->all();

        $this->get("/usta/sorovlar/{$req->id}/taklif")->assertOk()->assertInertia(fn ($p) => $p->component('Seller/OfferForm')
            ->where('quote.price', Money::fromSom(20_000))->where('quote.plan', 'pro')->where('others', null));
        $this->post("/usta/sorovlar/{$req->id}/taklif", ['price' => 8_100_000, 'duration_days' => 14, 'comment' => 'Egger', 'portfolio_item_ids' => $photos])
            ->assertRedirect('/usta/sorovlar')->assertSessionHas('status');

        expect(Offer::where('request_id', $req->id)->sole()->portfolio_item_ids)->toBe($photos);
        $this->get("/usta/sorovlar/{$req->id}/taklif")->assertRedirect('/usta/sorovlar');
    });

    it('rejects foreign portfolio photos and requests outside my areas', function () {
        $req = openRequest();
        $foreign = Seller::firstWhere('brand_name', 'Sardor Wood')->portfolio()->create([])->id;

        $this->post("/usta/sorovlar/{$req->id}/taklif", ['price' => 8_100_000, 'duration_days' => 14, 'portfolio_item_ids' => [$foreign]])
            ->assertSessionHasErrors('portfolio_item_ids.0');
        $this->get('/usta/sorovlar/'.openRequest(9_000_000, 'yunusobod')->id.'/taklif')->assertNotFound();
    });

    it('updates profile, areas and uploads documents for review', function () {
        Storage::fake('local');
        $this->put('/usta/profil', ['brand_name' => 'Akmal Mebel Pro', 'warranty_months' => 36])->assertSessionHasNoErrors();
        $this->put('/usta/profil/hududlar', ['district_ids' => [District::firstWhere('slug', 'sergeli')->id], 'furniture_type_ids' => [FurnitureType::firstWhere('slug', 'oshxona')->id]])
            ->assertSessionHasNoErrors();

        $this->post('/usta/profil/hujjatlar/bank_details', ['file' => UploadedFile::fake()->create('bank.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
        $this->post('/usta/profil/hujjatlar/passport', ['file' => UploadedFile::fake()->image('p.jpg')])->assertSessionHasErrors('file'); // tasdiqlangan
        $this->post('/usta/profil/hujjatlar/unknown', ['file' => UploadedFile::fake()->image('p.jpg')])->assertNotFound();

        $seller = $this->akmal->fresh();
        expect($seller->brand_name)->toBe('Akmal Mebel Pro')->and($seller->warranty_months)->toBe(36)
            ->and($seller->serviceAreas()->count())->toBe(1)
            ->and(SellerDocument::where('seller_id', $seller->id)->where('type', 'bank_details')->sole()->getFirstMedia('file')->disk)->toBe('local');
        $this->get('/usta/profil')->assertInertia(fn ($p) => $p->component('Seller/Profile')->where('profile.name', 'Akmal Mebel Pro')->has('documents', 4));
    });

    it('keeps seller documents encrypted on disk and opens them only for moderators (SEC-23)', function () {
        Storage::fake('local');
        $pdf = "%PDF-1.4\nQA maxfiy hisob\n%%EOF";
        $this->post('/usta/profil/hujjatlar/bank_details', ['file' => UploadedFile::fake()->createWithContent('bank.pdf', $pdf)])->assertSessionHasNoErrors();
        $media = SellerDocument::where('seller_id', $this->akmal->id)->where('type', 'bank_details')->sole()->getFirstMedia('file');
        $url = "/admin/hujjat/{$media->id}";

        expect(Storage::disk('local')->get($media->getPathRelativeToRoot()))->not->toContain('maxfiy')->and($media->file_name)->not->toContain('bank');
        $this->get($url)->assertForbidden();
        $this->actingAs(User::firstWhere('phone', '998901112233'))->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertContent($pdf);

        // Shifrlashdan oldin yuklangan fayl ham ochiladi
        $media->forgetCustomProperty('mime')->save();
        Storage::disk('local')->put($media->getPathRelativeToRoot(), $pdf);
        expect($this->get($url)->assertOk()->streamedContent())->toBe($pdf);
    });

    it('moves a draft seller to moderation once all four documents are in', function () {
        Storage::fake('local');
        $user = User::factory()->create(['phone' => '998901119988']);
        $user->assignRole('seller');
        $seller = Seller::forceCreate(['user_id' => $user->id, 'brand_name' => 'Yangi Usta', 'legal_type' => 'yatt', 'status' => 'draft', 'warranty_months' => 12]);
        $this->actingAs($user);

        foreach (SellerDocument::TYPES as $i => $type) {
            expect($seller->fresh()->status)->toBe('draft');
            $this->post("/usta/profil/hujjatlar/{$type}", ['file' => UploadedFile::fake()->image("{$i}.jpg")])->assertSessionHasNoErrors();
        }
        expect($seller->fresh()->status)->toBe('pending');
    });

    it('shows the moderator note and lets a returned seller replace a document', function (string $status) {
        Storage::fake('local');
        $user = User::factory()->create(['phone' => '998901119988']);
        $user->assignRole('seller');
        $seller = Seller::forceCreate(['user_id' => $user->id, 'brand_name' => 'Yangi Usta', 'legal_type' => 'yatt', 'status' => $status, 'review_note' => 'Pasport xira', 'submitted_at' => now()->subDays(3), 'warranty_months' => 12]);
        foreach (SellerDocument::TYPES as $type) {
            $seller->documents()->create(['type' => $type, 'status' => 'pending']);
        }

        $this->actingAs($user)->get('/usta/profil')->assertInertia(fn ($p) => $p->where('profile.reviewNote', 'Pasport xira'));
        $this->post('/usta/profil/hujjatlar/passport', ['file' => UploadedFile::fake()->image('p.jpg')])->assertSessionHasNoErrors();
        // Navbatga yangi muddat bilan qaytadi, aks holda moderatorda darhol «kechikkan» ko‘rinadi
        expect($seller->fresh()->status)->toBe('pending')->and($seller->fresh()->submitted_at->isToday())->toBeTrue();
    })->with(['needs_info', 'rejected']);

    it('adds and deletes portfolio photos of my own only', function () {
        Storage::fake('public');
        $this->post('/usta/portfolio', ['photo' => UploadedFile::fake()->image('k.jpg', 800, 600), 'caption' => 'Oshxona'])->assertSessionHasNoErrors();
        $item = $this->akmal->portfolio()->latest('id')->first();
        expect($item->caption)->toBe('Oshxona')->and($item->getFirstMedia('photo')->disk)->toBe('public');

        // Mijoz bergan nom va kengaytma ommaviy diskka tushmaydi, EXIF ham qolmaydi
        $jpeg = UploadedFile::fake()->image('a.jpg', 40, 30)->getContent();
        $exif = "Exif\0\0GPS-SINOV";
        $raw = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $this->post('/usta/portfolio', ['photo' => UploadedFile::fake()->createWithContent('rasm.html', $raw)->mimeType('image/jpeg')])->assertSessionHasNoErrors();
        $media = $this->akmal->portfolio()->latest('id')->first()->getFirstMedia('photo');
        expect($media->file_name)->toMatch('/^[A-Za-z0-9]{20}\.jpg$/')
            ->and(Storage::disk('public')->get($media->getPathRelativeToRoot()))->not->toContain('GPS-SINOV');

        $foreign = Seller::firstWhere('brand_name', 'Sardor Wood')->portfolio()->create([]);
        $this->delete("/usta/portfolio/{$foreign->id}")->assertNotFound();
        $this->delete("/usta/portfolio/{$item->id}")->assertRedirect();
        expect($item->fresh())->toBeNull()->and(AuditLog::where('event', 'seller.portfolio_deleted')->sole()->meta)->toBe(['caption' => 'Oshxona']);
    });
});

describe('telegram and timer', function () {
    it('links a chat through the deep-link token and a signed webhook', function () {
        config(['services.telegram.bot' => 'ustamebel_bot', 'services.telegram.webhook_secret' => 'sekret']);
        $redirect = $this->actingAs($this->akmal->user)->get('/usta/telegram/ulash')->headers->get('Location');
        expect($redirect)->toStartWith('https://t.me/ustamebel_bot?start=');
        $token = substr($redirect, strrpos($redirect, '=') + 1);
        $update = ['message' => ['chat' => ['id' => 777, 'type' => 'private'], 'text' => "/start {$token}"]];

        $this->postJson('/webhooks/telegram', $update, ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])->assertForbidden();
        $this->postJson('/webhooks/telegram', $update, ['X-Telegram-Bot-Api-Secret-Token' => 'sekret'])->assertOk();
        $this->postJson('/webhooks/telegram', $update, ['X-Telegram-Bot-Api-Secret-Token' => 'sekret'])->assertOk(); // token bir martalik

        expect($this->akmal->user->fresh()->telegram_chat_id)->toBe('777')->and($this->telegram->sent)->toHaveCount(1);

        // Guruh chati bog‘lanmaydi; band chat (777) boshqa hisobga o‘tmaydi (SEC-20)
        $buyer = User::firstWhere('phone', '998934562108');
        foreach ([['id' => -100, 'type' => 'group'], ['id' => 777, 'type' => 'private']] as $i => $chat) {
            Cache::put("tg-link:tok{$i}".str_repeat('a', 28), $buyer->id, 60);
            $this->postJson('/webhooks/telegram', ['message' => ['chat' => $chat, 'text' => "/start tok{$i}".str_repeat('a', 28)]], ['X-Telegram-Bot-Api-Secret-Token' => 'sekret'])->assertOk();
            expect($buyer->fresh()->telegram_chat_id)->toBeNull();
        }
    });

    it('tells the seller when the bot is not configured', function () {
        config(['services.telegram.bot' => null]);
        $this->actingAs($this->akmal->user)->from('/usta/sorovlar')->get('/usta/telegram/ulash')
            ->assertRedirect('/usta/sorovlar')->assertSessionHas('error');
    });

    it('notifies matching verified sellers with a chat', function () {
        $this->akmal->user->update(['telegram_chat_id' => '111']);
        Seller::firstWhere('brand_name', 'Sardor Wood')->user->update(['telegram_chat_id' => '222']); // Sergeli’ga xizmat qilmaydi

        NotifySellersOfRequest::dispatchSync(openRequest()->id);

        expect($this->telegram->sent)->toHaveCount(1)
            ->and($this->telegram->sent[0]['chat'])->toBe('111');
    });

    it('lets the invited master answer outside their area (FUNC-107)', function () {
        $seller = Seller::where('status', 'verified')->firstOrFail();
        $request = ServiceRequest::where('status', 'open')->whereDoesntHave('offers', fn ($q) => $q->where('seller_id', $seller->id))->where('buyer_id', '!=', $seller->user_id)->firstOrFail();
        $seller->serviceAreas()->detach();
        expect($seller->fresh()->serves($request))->toBeFalse();
        $request->invited_seller_id = $seller->id;
        expect($seller->fresh()->serves($request))->toBeTrue();
    });

    it('also notifies the invited master, with the direct-request text, even outside their area', function () {
        $this->akmal->user->update(['telegram_chat_id' => '111']);
        $sardor = Seller::firstWhere('brand_name', 'Sardor Wood');
        $sardor->user->update(['telegram_chat_id' => '222']); // Sergeli’ga xizmat qilmaydi
        $req = openRequest();
        $req->update(['invited_seller_id' => $sardor->id]);

        NotifySellersOfRequest::dispatchSync($req->id);

        expect(collect($this->telegram->sent)->pluck('chat')->sort()->values()->all())->toBe(['111', '222'])
            ->and(collect($this->telegram->sent)->firstWhere('chat', '222')['text'])->toContain('alohida murojaat')
            ->and(collect($this->telegram->sent)->firstWhere('chat', '111')['text'])->not->toContain('alohida murojaat');
    });

    it('texts the invited master who has no Telegram, and lists it in the cabinet (COMP-102)', function () {
        $sms = Mockery::spy(SmsSender::class);
        app()->instance(SmsSender::class, $sms);
        $req = openRequest();
        NotifySellersOfRequest::dispatchSync($req->id);
        $sms->shouldNotHaveReceived('send'); // umumiy lenta uchun SMS yo‘q

        $req->update(['invited_seller_id' => $this->akmal->id]);
        NotifySellersOfRequest::dispatchSync($req->id);
        $sms->shouldHaveReceived('send')->once()->withArgs(fn (string $to, string $text) => $to === $this->akmal->user->phone && str_contains($text, "/usta/sorovlar/{$req->id}/taklif"));
        expect($this->akmal->notices()->where('kind', 'invited_request')->count())->toBe(1);
    });

    it('retries each message on its own, so a broken Telegram does not lose the SMS (ARCH-08)', function () {
        $this->app->bind(TelegramNotifier::class, fn () => new class implements TelegramNotifier
        {
            public function send(string $chatId, string $text): void
            {
                throw new RuntimeException('telegram');
            }
        });
        $sms = Mockery::spy(SmsSender::class);
        app()->instance(SmsSender::class, $sms);
        $this->akmal->user->update(['telegram_chat_id' => '111']);
        $offer = Offer::where('status', 'sent')->firstOrFail();
        $order = app(OrderService::class)->select($offer, $offer->request->buyer);

        SendOrderNotification::dispatchSync($this->akmal->user_id, $order->id, 'late', [], true);
        $sms->shouldHaveReceived('send')->once();

        $job = new DeliverMessage('telegram', '111', 'x');
        expect($job->tries)->toBe(3)->and(fn () => app()->call([$job, 'handle']))->toThrow(RuntimeException::class);
    });

    it('serves small portfolio copies and keeps the original as a fallback (UX-114)', function () {
        Storage::fake('public');
        $this->actingAs($this->akmal->user)->post('/usta/portfolio', ['photo' => UploadedFile::fake()->image('ish.jpg', 2000, 1500)])->assertSessionHasNoErrors();
        $item = $this->akmal->portfolio()->latest('id')->firstOrFail();
        $media = $item->getFirstMedia('photo');

        expect(getimagesize($media->getPath('thumb'))[0])->toBe(400)
            ->and(getimagesize($media->getPath('large'))[0])->toBe(1200)
            ->and($item->photoUrl())->toEndWith('-thumb.webp');
        $media->update(['generated_conversions' => []]);
        expect($item->fresh()->photoUrl())->toBe($media->getUrl());
    });

    it('skips the general feed telegram when the seller switched it off, but still sends a direct invitation', function () {
        $this->akmal->user->update(['telegram_chat_id' => '111']);
        $this->akmal->update(['notify_off' => ['requests']]);
        $req = openRequest();

        NotifySellersOfRequest::dispatchSync($req->id);
        expect($this->telegram->sent)->toHaveCount(0);

        $req->update(['invited_seller_id' => $this->akmal->id]);
        NotifySellersOfRequest::dispatchSync($req->id);
        expect($this->telegram->sent)->toHaveCount(1)->and($this->telegram->sent[0]['text'])->toContain('alohida murojaat');
    });

    it('shows the invited flag in the seller card', function () {
        $req = openRequest();
        $req->update(['invited_seller_id' => $this->akmal->id]);
        $this->actingAs($this->akmal->user)->get('/usta/sorovlar')->assertInertia(fn ($p) => $p
            ->where('items', fn ($i) => collect($i)->firstWhere('id', $req->id)['invited'] === true));
    });

    it('tells sellers who already offered when the buyer closes the request', function () {
        $req = openRequest();
        app(OfferService::class)->submit($this->akmal, $req, offerData());

        $this->actingAs(User::find($req->buyer_id))->post("/sorov/{$req->id}/yopish")->assertRedirect();
        $notice = $this->akmal->notices()->where('kind', 'request_closed')->sole();
        expect($notice->params['number'])->toBe($req->number);
    });

    it('closes every expired request even past one chunk (ARCH-06)', function () {
        $base = openRequest()->toArray();
        unset($base['id'], $base['number'], $base['updated_at'], $base['created_at']);
        $rows = collect(range(1, 1200))->map(fn ($i) => array_merge($base, [
            'number' => "T-{$i}", 'status' => 'open', 'closes_at' => now()->subMinute(),
            'created_at' => now(), 'updated_at' => now(),
        ]))->all();
        foreach (array_chunk($rows, 100) as $chunk) {
            ServiceRequest::insert($chunk);
        }

        $this->artisan('requests:close');

        expect(ServiceRequest::where('status', 'open')->where('closes_at', '<=', now())->count())->toBe(0);
    });

    it('queues order notifications instead of sending inline (ARCH-08)', function () {
        Queue::fake();
        $order = new Order;
        $order->id = 99;

        app(OrderNotifier::class)->send(User::first(), $order, 'late');

        Queue::assertPushed(SendOrderNotification::class, fn ($j) => $j->orderId === $order->id && $j->key === 'late');
    });

    it('reminds the buyer once when an offered request is about to expire', function () {
        $req = openRequest();
        User::find($req->buyer_id)->update(['telegram_chat_id' => '555']);
        app(OfferService::class)->submit($this->akmal, $req, offerData());
        $this->telegram->sent = [];

        $this->artisan('requests:close');
        expect($this->telegram->sent)->toHaveCount(0);

        $req->update(['closes_at' => now()->addHours(2)]);
        $this->artisan('requests:close');
        $this->artisan('requests:close');
        expect($this->telegram->sent)->toHaveCount(1)->and($this->telegram->sent[0]['text'])->toContain($req->number);
    });

    it('lets the seller change the price of a sent offer while the request is open', function () {
        $req = openRequest();
        $offer = app(OfferService::class)->submit($this->akmal, $req, offerData());
        $this->actingAs($this->akmal->user);

        $this->get('/usta/sorovlar')->assertInertia(fn ($p) => $p->where('items', fn ($i) => collect($i)->firstWhere('id', $req->id)['myOfferId'] === $offer->id));
        $this->put("/usta/takliflar/{$offer->id}", ['price' => 50])->assertSessionHasErrors('price');
        User::find($req->buyer_id)->update(['telegram_chat_id' => '555']);
        $this->put("/usta/takliflar/{$offer->id}", ['price' => 7_900_000])->assertSessionHas('status');
        expect($this->telegram->sent)->toHaveCount(1)->and($this->telegram->sent[0]['text'])->toContain($this->akmal->brand_name);
        expect($offer->fresh()->price_tiyin)->toBe(Money::fromSom(7_900_000))->and(AuditLog::where('event', 'offer.price_changed')->count())->toBe(1);

        $this->actingAs(Seller::firstWhere('brand_name', 'DreamHouse Mebel')->user)->put("/usta/takliflar/{$offer->id}", ['price' => 7_000_000])->assertNotFound();

        $req->update(['status' => 'closed']);
        $this->actingAs($this->akmal->user)->put("/usta/takliflar/{$offer->id}", ['price' => 7_000_000])->assertSessionHasErrors('offer');
        expect($offer->fresh()->price_tiyin)->toBe(Money::fromSom(7_900_000));
    });

    it('lets the seller withdraw a sent offer, without refund or a second try', function () {
        $req = openRequest();
        $offer = app(OfferService::class)->submit($this->akmal, $req, offerData());
        $wallet = $this->ledger->balance(Ledger::leadWallet($this->akmal->id));

        $this->actingAs(Seller::firstWhere('brand_name', 'DreamHouse Mebel')->user)->delete("/usta/takliflar/{$offer->id}")->assertNotFound();
        $this->actingAs($this->akmal->user)->delete("/usta/takliflar/{$offer->id}")->assertSessionHas('status');
        expect($offer->fresh()->status)->toBe('withdrawn')->and($this->ledger->balance(Ledger::leadWallet($this->akmal->id)))->toBe($wallet);

        $this->delete("/usta/takliflar/{$offer->id}")->assertSessionHasErrors('offer');
        $this->post("/usta/sorovlar/{$req->id}/taklif", ['price' => 8_000_000, 'duration_days' => 10])->assertSessionHasErrors('offer');
        $this->actingAs(User::find($req->buyer_id))->get("/sorov/{$req->id}/takliflar")->assertInertia(fn ($p) => $p->has('offers', 0));
    });

    it('lets the buyer reopen an expired request that is not full', function () {
        $req = openRequest();
        $buyer = User::find($req->buyer_id);
        $this->actingAs($buyer)->post("/sorov/{$req->id}/qayta-ochish")->assertSessionHasErrors('request'); // hali ochiq

        $req->update(['status' => 'closed', 'closes_at' => now()->subHour()]);
        $this->get("/sorov/{$req->id}/takliflar")->assertInertia(fn ($p) => $p->where('request.reopenable', true));
        $this->actingAs($this->akmal->user)->post("/sorov/{$req->id}/qayta-ochish")->assertNotFound();
        $this->actingAs($buyer)->post("/sorov/{$req->id}/qayta-ochish")->assertSessionHas('status');
        expect($req->fresh()->status)->toBe('open')->and($req->fresh()->acceptsOffers())->toBeTrue();

        // 2 kundan eski bo‘lsa ham, qayta ochilgach usta lentasida ko‘rinadi; yopig‘i esa yo‘q
        $inFeed = fn () => $this->actingAs($this->akmal->user)->get('/usta/sorovlar')->viewData('page')['props']['items'];
        $req->forceFill(['created_at' => now()->subDays(5)])->save();
        expect(collect($inFeed())->pluck('id'))->toContain($req->id);
        $req->refresh()->update(['status' => 'closed']);
        expect(collect($inFeed())->pluck('id'))->not->toContain($req->id);
        $this->actingAs($buyer);

        $req->update(['status' => 'closed', 'offers_count' => ServiceRequest::MAX_OFFERS]);
        $this->post("/sorov/{$req->id}/qayta-ochish")->assertSessionHasErrors('request');
    });

    it('notifies sellers again only after an expired request is reopened, and never those who already offered', function () {
        $req = openRequest();
        $offer = app(OfferService::class)->submit($this->akmal, $req, offerData());
        $dream = Seller::firstWhere('brand_name', 'DreamHouse Mebel');
        $dream->serviceAreas()->syncWithoutDetaching([$req->district_id]);
        $dream->furnitureTypes()->syncWithoutDetaching([$req->furniture_type_id]);
        $this->akmal->user->update(['telegram_chat_id' => '777']);
        $dream->user->update(['telegram_chat_id' => '888']);
        $this->telegram->sent = [];
        $this->actingAs(User::find($req->buyer_id));

        $this->post("/sorov/{$req->id}/yopish");
        $this->post("/sorov/{$req->id}/qayta-ochish")->assertSessionHas('status');
        expect(collect($this->telegram->sent)->pluck('chat')->all())->not->toContain('888'); // 24 soat tugamagan: takror xabar yo‘q
        $this->telegram->sent = [];

        $req->refresh()->update(['status' => 'closed', 'closes_at' => now()->subHour(), 'preferred_date' => today()->subDay()]);
        $this->post("/sorov/{$req->id}/qayta-ochish")->assertSessionHas('status');
        expect(collect($this->telegram->sent)->pluck('chat')->all())->toContain('888')->not->toContain('777')
            ->and($req->refresh()->preferred_date->toDateString())->toBe(today()->addDay()->toDateString());

        $req->update(['status' => 'closed']);
        while (ServiceRequest::where('buyer_id', $req->buyer_id)->where('status', 'open')->count() < 3) {
            openRequest();
        }
        $this->post("/sorov/{$req->id}/qayta-ochish")->assertSessionHasErrors('request'); // ochiq so‘rovlar cheklovi

        $this->actingAs($this->akmal->user)->delete("/usta/takliflar/{$offer->id}")->assertSessionHas('status'); // yopiq so‘rovdan ham
        expect($offer->fresh()->status)->toBe('withdrawn');
    });

    it('refuses to select an offer older than 14 days until the seller renews the price (FUNC-111)', function () {
        $req = openRequest();
        $offer = app(OfferService::class)->submit($this->akmal, $req, offerData());
        $this->actingAs(User::find($req->buyer_id));
        $this->travel(15)->days();
        $req->update(['closes_at' => now()->addHours(5)]);

        $this->get("/sorov/{$req->id}/takliflar")->assertInertia(fn ($p) => $p->where('offers.0.expired', true));
        $this->post("/takliflar/{$offer->id}/tanlash")->assertSessionHasErrors('offer');

        $this->actingAs($this->akmal->user)->put("/usta/takliflar/{$offer->id}", ['price' => 8_300_000])->assertSessionHas('status');
        $this->actingAs(User::find($req->buyer_id))->post("/takliflar/{$offer->id}/tanlash")->assertSessionHasNoErrors();
        expect($offer->fresh()->status)->toBe('selected');
    });

    it('keeps the material and hardware the seller typed (FUNC-110)', function () {
        $req = openRequest();
        $this->actingAs($this->akmal->user)
            ->post("/usta/sorovlar/{$req->id}/taklif", ['price' => 8_000_000, 'duration_days' => 20, 'material' => 'LDSP Egger 18 mm', 'hardware' => 'Blum'])->assertSessionHasNoErrors();
        $this->actingAs(User::find($req->buyer_id))->get("/sorov/{$req->id}/takliflar")
            ->assertInertia(fn ($p) => $p->where('offers.0.material', 'LDSP Egger 18 mm')->where('offers.0.hardware', 'Blum'));
    });

    it('lists the buyer\'s requests that have no order yet', function () {
        $req = openRequest();
        $this->actingAs(User::find($req->buyer_id))->get('/buyurtmalarim')->assertInertia(fn ($p) => $p
            ->where('requests', fn ($r) => collect($r)->firstWhere('id', $req->id)['open'] === true));
        $this->actingAs($this->akmal->user)->get('/buyurtmalarim')->assertInertia(fn ($p) => $p->where('requests', fn ($r) => count($r) === 0));
    });

    it('tells the chosen seller about the order and the others that they were not chosen', function () {
        $req = openRequest();
        $dream = Seller::firstWhere('brand_name', 'DreamHouse Mebel');
        $dream->serviceAreas()->syncWithoutDetaching([$req->district_id]);
        $dream->furnitureTypes()->syncWithoutDetaching([$req->furniture_type_id]);
        $mine = app(OfferService::class)->submit($this->akmal, $req, offerData());
        app(OfferService::class)->submit($dream, $req->fresh(), offerData());
        $this->akmal->user->update(['telegram_chat_id' => '777']);

        $this->actingAs(User::find($req->buyer_id))->post("/takliflar/{$mine->id}/tanlash")->assertRedirect();
        expect(collect($this->telegram->sent)->pluck('chat')->all())->toContain('777')
            ->and($dream->notices()->where('kind', 'offer_not_chosen')->count())->toBe(1)
            ->and($this->akmal->notices()->where('kind', 'offer_not_chosen')->count())->toBe(0);
    });

    it('lets the buyer close their own open request early, and only theirs', function () {
        $req = openRequest();
        $buyer = User::find($req->buyer_id);

        $this->post("/sorov/{$req->id}/yopish")->assertRedirect('/kirish');
        $this->actingAs($this->akmal->user)->post("/sorov/{$req->id}/yopish")->assertNotFound();
        expect($req->fresh()->status)->toBe('open');

        $this->actingAs($buyer)->get("/sorov/{$req->id}/takliflar")->assertInertia(fn ($p) => $p->where('request.closable', true));
        $this->post("/sorov/{$req->id}/yopish")->assertRedirect()->assertSessionHas('status');
        expect($req->fresh()->status)->toBe('closed')->and(AuditLog::where('event', 'request.closed')->count())->toBe(1);
        $this->get("/sorov/{$req->id}/takliflar")->assertInertia(fn ($p) => $p->where('request.closable', false)->where('request.open', false));

        // usta yopilgan so‘rovni lentada ko‘radi, lekin taklif yubora olmaydi
        $this->actingAs($this->akmal->user)->get('/usta/sorovlar')->assertInertia(fn ($p) => $p
            ->where('items', fn ($i) => collect($i)->firstWhere('id', $req->id)['open'] === false));
        $this->post("/usta/sorovlar/{$req->id}/taklif", ['price' => 8_000_000, 'duration_days' => 20])->assertSessionHasErrors('offer');
        expect(Offer::where('request_id', $req->id)->count())->toBe(0);
    });

    it('closes expired requests on schedule', function () {
        $old = openRequest();
        $old->update(['closes_at' => now()->subMinute()]);
        $fresh = openRequest();

        $this->artisan('requests:close')->assertSuccessful();

        expect($old->fresh()->status)->toBe('closed')->and($fresh->fresh()->status)->toBe('open');
    });
});

it('tops up the lead wallet through the sandbox and ignores a failed payment', function () {
    config(['payments.sandbox' => true]);
    $user = User::find($this->akmal->user_id);
    $before = $this->ledger->balance(Ledger::leadWallet($this->akmal->id));

    $this->actingAs($user)->post('/usta/moliya/toldirish', ['amount' => 10_000, 'provider' => 'payme'])->assertSessionHasErrors('amount');
    $this->actingAs($user)->post('/usta/moliya/toldirish', ['amount' => 300_000, 'provider' => 'installment'])->assertSessionHasErrors('provider');
    $this->actingAs($user)->post('/usta/moliya/toldirish', ['amount' => 300_000, 'provider' => 'payme'])->assertRedirect();
    $p = Payment::where('purpose', 'lead_topup')->sole();
    expect($p->seller_id)->toBe($this->akmal->id)->and($p->order_id)->toBeNull();

    $this->actingAs(User::firstWhere('phone', '998934562108'))->get("/tolov/sinov/{$p->id}")->assertNotFound();
    $this->actingAs($user)->get("/tolov/sinov/{$p->id}")->assertOk();
    $this->actingAs($user)->post("/tolov/sinov/{$p->id}", ['outcome' => 'fail'])->assertRedirect('/usta/moliya');
    expect($p->refresh()->status)->toBe('failed')->and($this->ledger->balance(Ledger::leadWallet($this->akmal->id)))->toBe($before);

    $this->actingAs($user)->post('/usta/moliya/toldirish', ['amount' => 300_000, 'provider' => 'click']);
    $p2 = Payment::where('purpose', 'lead_topup')->latest('id')->first();
    $this->actingAs($user)->post("/tolov/sinov/{$p2->id}", ['outcome' => 'success'])->assertRedirect('/usta/moliya');
    $this->actingAs($user)->post("/tolov/sinov/{$p2->id}", ['outcome' => 'success']); // takror — ikki marta tushmaydi
    expect($p2->refresh()->status)->toBe('paid')->and($this->ledger->balance(Ledger::leadWallet($this->akmal->id)) - $before)->toBe(Money::fromSom(300_000));
});

describe('Usta ro‘yxatdan o‘tishi', function () {
    function onboardingPayload(array $over = []): array
    {
        return array_merge([
            'owner' => 'Rustam Karimov', 'brand_name' => 'Rustam Mebel', 'legal_type' => 'yatt', 'stir' => '312345678',
            'district_id' => District::firstWhere('slug', 'sergeli')->id, 'workshop_address' => 'Sergeli, 3-mavze',
            'areas' => [District::firstWhere('slug', 'sergeli')->id], 'types' => [FurnitureType::firstWhere('slug', 'shkaf-kupe')->id],
        ], $over);
    }

    it('yangi foydalanuvchi draft usta bo‘ladi, bepul tarif va seller roli oladi', function () {
        $user = User::factory()->create(['phone' => '998905550011']);
        $user->assignRole('buyer');

        $this->actingAs($user)->get('/usta-bolish')->assertOk();
        $this->actingAs($user)->post('/usta-bolish', onboardingPayload())->assertRedirect(route('seller.profile'));

        $seller = $user->refresh()->seller;
        expect($user->hasRole('seller'))->toBeTrue()
            ->and($seller->status)->toBe('draft')
            ->and($seller->brand_name)->toBe('Rustam Mebel')
            ->and($seller->plan()->code)->toBe('free')
            ->and($seller->serviceAreas)->toHaveCount(1)
            ->and($seller->furnitureTypes)->toHaveCount(1);
        $this->actingAs($user)->get('/usta/profil')->assertOk();
    });

    it('noto‘g‘ri STIR rad etiladi, mehmon kirishga yo‘naltiriladi, usta qayta ariza bera olmaydi, xodim kira olmaydi', function () {
        $this->get('/usta-bolish')->assertRedirect('/kirish');

        $user = User::factory()->create(['phone' => '998905550012']);
        $this->actingAs($user)->post('/usta-bolish', onboardingPayload(['stir' => '123']))->assertSessionHasErrors('stir');
        expect(Seller::where('user_id', $user->id)->exists())->toBeFalse();

        $this->actingAs($this->akmal->user)->post('/usta-bolish', onboardingPayload())->assertRedirect(route('seller.profile'));
        expect(Seller::where('user_id', $this->akmal->user_id)->count())->toBe(1);

        $mod = User::firstWhere('phone', '998901112233');
        $this->actingAs($mod)->get('/usta-bolish')->assertForbidden();
    });
});

it('blocks a seller from offering on their own request (self-dealing)', function () {
    $req = openRequest();
    $req->update(['buyer_id' => $this->akmal->user_id]);

    expect(fn () => app(OfferService::class)->submit($this->akmal, $req, offerData()))->toThrow(ValidationException::class);
    expect(Offer::where('request_id', $req->id)->count())->toBe(0);
});

it('stores STIR, bank details and request addresses encrypted at rest', function () {
    $this->akmal->forceFill(['stir' => '312345678'])->save();
    $doc = SellerDocument::firstOrCreate(['seller_id' => $this->akmal->id, 'type' => 'bank_details']);
    $doc->update(['data' => ['bank' => 'Kapitalbank', 'card_mask' => 'Humo ···· 4417']]);
    $req = ServiceRequest::first();

    expect(DB::table('sellers')->where('id', $this->akmal->id)->value('stir'))->not->toContain('312345678')
        ->and(DB::table('seller_documents')->where('id', $doc->id)->value('data'))->not->toContain('Kapitalbank')
        ->and(DB::table('requests')->where('id', $req->id)->value('address'))->not->toContain($req->address)
        ->and($this->akmal->refresh()->stir)->toBe('312345678')
        ->and($doc->refresh()->data['bank'])->toBe('Kapitalbank');
});

it('anonymizes a user on request but refuses while an order is open', function () {
    $user = User::factory()->create(['phone' => '998905550099', 'name' => 'Test Odam', 'telegram_chat_id' => '123']);
    $req = ServiceRequest::create(['buyer_id' => $user->id, 'furniture_type_id' => FurnitureType::first()->id, 'district_id' => District::first()->id,
        'address' => 'Maxfiy ko‘cha 5', 'apartment' => '12', 'budget_low_tiyin' => 1, 'budget_high_tiyin' => 2, 'preferred_date' => today()->addDay(), 'preferred_slot' => '12-15', 'closes_at' => now()->addHours(5)]);

    $this->artisan('user:anonymize', ['phone' => '998905550099'])->assertSuccessful();
    expect($user->refresh()->phone)->toBe(str_pad((string) $user->id, 12, '0', STR_PAD_LEFT))->and($user->telegram_chat_id)->toBeNull()
        ->and($req->refresh()->address)->toBe('—')->and($req->apartment)->toBeNull();

    Payout::forceCreate(['seller_id' => $this->akmal->id, 'amount_tiyin' => 100, 'card_last4' => '4417', 'source' => 'manual', 'status' => 'pending']);
    $this->artisan('user:anonymize', ['phone' => $this->akmal->user->phone])->assertFailed(); // ochiq yechish bor
    $this->artisan('user:anonymize', ['phone' => '998901112233'])->assertFailed(); // xodim
});

it('keeps the plan when a renewal breaks for another reason, and still renews the rest', function () {
    $svc = app(SubscriptionService::class);
    $subs = Seller::where('status', 'verified')->orderBy('id')->take(2)->get()->map(function (Seller $s) use ($svc) {
        $this->ledger->transfer("topup-{$s->id}", 'lead.topup', 'clearing:payme', Ledger::leadWallet($s->id), Money::fromSom(600_000));
        $svc->change($s, Plan::firstWhere('code', 'standard'));

        return tap($s->fresh()->subscription)->update(['ends_at' => now()->subMinute()]);
    });
    $this->ledger->freeze(Ledger::leadWallet($subs[0]->seller_id));

    expect($svc->renewDue())->toBe(1)
        ->and($subs[0]->refresh()->status)->toBe('active')->and($subs[0]->ends_at->isPast())->toBeTrue()
        ->and($subs[1]->refresh()->ends_at->isFuture())->toBeTrue();

    $this->ledger->unfreeze(Ledger::leadWallet($subs[0]->seller_id));
    expect($svc->renewDue())->toBe(1);
});

it('renews an expired paid plan from the lead wallet, or drops to free when funds are short (FUNC-18)', function () {
    $svc = app(SubscriptionService::class);
    $this->ledger->transfer('topup-sub', 'lead.topup', 'clearing:payme', Ledger::leadWallet($this->akmal->id), Money::fromSom(600_000));
    $svc->change($this->akmal, Plan::firstWhere('code', 'standard'));
    $sub = $this->akmal->fresh()->subscription;
    // Parallel ikkinchi so‘rov: eski (bepul tarifli) nusxa bilan kelsa ham qayta yechilmaydi
    $svc->change($this->akmal, Plan::firstWhere('code', 'standard'));
    expect($this->akmal->fresh()->subscription->id)->toBe($sub->id);
    $before = $this->ledger->balance(Ledger::leadWallet($this->akmal->id));

    expect($svc->renewDue())->toBe(0); // muddati hali tugamagan

    $sub->update(['ends_at' => now()->subMinute()]);
    expect($svc->renewDue())->toBe(1)->and($svc->renewDue())->toBe(0)
        ->and($sub->refresh()->ends_at->isFuture())->toBeTrue()
        ->and($this->ledger->balance(Ledger::leadWallet($this->akmal->id)))->toBe($before - Plan::firstWhere('code', 'standard')->price_tiyin);

    $this->ledger->transfer('drain', 'test.drain', Ledger::leadWallet($this->akmal->id), 'clearing:payme', $this->ledger->balance(Ledger::leadWallet($this->akmal->id)));
    $sub->update(['ends_at' => now()->subMinutes(2)]);
    expect($svc->renewDue())->toBe(0)->and($sub->refresh()->status)->toBe('ended')
        ->and($this->akmal->fresh()->plan()->code)->toBe('free')
        ->and($this->akmal->notices()->where('kind', 'plan_lapsed')->count())->toBe(1);
});
