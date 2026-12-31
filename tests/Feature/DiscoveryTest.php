<?php

use App\Http\Controllers\ServiceRequestController;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\PriceEstimate;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\User;
use App\Services\Pricing\WardrobeCalculator;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    // MarketSeeder’siz: bu testlar so‘rov/taxmin sonini noldan sanaydi
    $this->seed([RoleSeeder::class, CatalogSeeder::class, SettingsSeeder::class, DemoSeeder::class]);
    $this->sms = new LogSmsSender;
    $this->app->instance(SmsSender::class, $this->sms);
    Storage::fake('local');
});

const PREVIEW = ['w' => 2400, 'h' => 2600, 'd' => 600, 'doors' => 3, 'material' => 'LDSP', 'color' => 0];

function requestPayload(array $over = []): array
{
    return [
        'furniture_type_id' => FurnitureType::firstWhere('slug', 'shkaf-kupe')->id,
        'district_id' => District::firstWhere('slug', 'chilonzor')->id,
        'address' => 'Chilonzor, 9-kvartal, 14-uy',
        'apartment' => '37',
        'floor' => '5 / 9 · lift bor',
        'preferred_date' => ServiceRequestController::dates()[0]->toDateString(),
        'preferred_slot' => '12-15',
        ...$over,
    ];
}

describe('kalkulyator formulasi', function () {
    it('gives the preview range 7,9 – 9,4 mln', function () {
        expect(app(WardrobeCalculator::class)->estimate(PREVIEW))->toBe(['low' => 786_600_000, 'high' => 940_500_000]);
    });

    it('reads coefficients from settings', function () {
        $c = Setting::get(WardrobeCalculator::KEY);
        $c['door_price'] = 0;
        $c['low_bps'] = 10_000;
        Setting::put(WardrobeCalculator::KEY, $c);

        // 6,24 m² × 1 250 000 = 7 800 000 so‘m
        expect(app(WardrobeCalculator::class)->estimate(PREVIEW)['low'])->toBe(780_000_000);
    });

    it('scales with depth and material', function () {
        $calc = app(WardrobeCalculator::class);
        $ldsp = $calc->estimate(PREVIEW)['low'];
        expect($calc->estimate([...PREVIEW, 'material' => 'Akril'])['low'])->toBeGreaterThan($ldsp)
            ->and($calc->estimate([...PREVIEW, 'd' => 450])['low'])->toBeLessThan($ldsp);
    });
});

it('renders the home page with types and top verified masters', function () {
    $this->get('/')->assertOk()->assertInertia(fn ($p) => $p->component('Home')
        ->has('types', 4)
        ->where('types.0.slug', 'shkaf-kupe')
        ->where('types.0.from', 450_000_000)
        ->has('masters', 3)
        ->where('masters.0.name', fn ($n) => Seller::where('brand_name', $n)->value('status') === 'verified')
        ->where('verifiedCount', Seller::where('status', 'verified')->count()));
});

it('lists all verified masters on /ustalar', function () {
    $n = Seller::where('status', 'verified')->count();
    $this->get('/ustalar')->assertOk()->assertInertia(fn ($p) => $p->component('Masters/Index')
        ->has('masters', $n)
        ->where('masters.0.verified', true));
});

it('filters masters by name and district', function () {
    $s = Seller::where('status', 'verified')->with('district')->first();
    $this->get('/ustalar?q='.urlencode(substr($s->brand_name, 0, 5)))->assertInertia(fn ($p) => $p
        ->where('masters', fn ($m) => collect($m)->contains('id', $s->id)));
    $this->get('/ustalar?q='.urlencode(mb_strtolower($s->brand_name)))->assertInertia(fn ($p) => $p // PostgreSQL: like harfni ajratadi
        ->where('masters', fn ($m) => collect($m)->contains('id', $s->id)));
    $this->get('/ustalar?district='.$s->district_id)->assertInertia(fn ($p) => $p
        ->where('masters', fn ($m) => collect($m)->contains('id', $s->id)
            && collect($m)->every(fn ($x) => ($sel = Seller::with('serviceAreas')->find($x['id'])) && ($sel->district_id === $s->district_id || $sel->serviceAreas->contains('id', $s->district_id)))));
    $this->get('/ustalar?q=zzzz%25')->assertInertia(fn ($p) => $p->has('masters', 0));
});

it('shows a verified master profile and hides unverified ones', function () {
    $s = Seller::where('status', 'verified')->first();
    $this->get("/ustalar/{$s->id}")->assertOk()->assertInertia(fn ($p) => $p->component('Masters/Show')
        ->where('master.name', $s->brand_name)
        ->has('portfolio')->has('reviews'));

    $s->forceFill(['status' => 'pending'])->save();
    $this->get("/ustalar/{$s->id}")->assertNotFound();
    $this->get('/ustalar/999999')->assertNotFound();
});

it('sorts masters by reviews and orders, falling back to rating', function () {
    $ids = fn ($sort) => collect($this->get('/ustalar?sort='.$sort)->viewData('page')['props']['masters']);
    $byOrders = $ids('orders');
    expect($byOrders->pluck('orders')->all())->toBe($byOrders->pluck('orders')->sortDesc()->values()->all());
    $byReviews = $ids('reviews');
    expect($byReviews->pluck('reviews')->all())->toBe($byReviews->pluck('reviews')->sortDesc()->values()->all());
    expect($ids('bogus')->pluck('id')->all())->toBe($ids('rating')->pluck('id')->all());
});

it('suggests similar verified masters, never the master itself or unverified ones', function () {
    $s = Seller::where('status', 'verified')->first();
    $hidden = Seller::where('status', 'verified')->where('id', '!=', $s->id)->first();
    $hidden->forceFill(['status' => 'pending'])->save();

    $this->get("/ustalar/{$s->id}")->assertInertia(fn ($p) => $p
        ->where('similar', fn ($m) => collect($m)->isNotEmpty() && collect($m)->count() <= 3
            && ! collect($m)->contains('id', $s->id) && ! collect($m)->contains('id', $hidden->id)));
});

it('prefills the request form for an invited verified master and ignores others', function () {
    $s = Seller::where('status', 'verified')->first();
    $this->get("/sorov/yangi?usta={$s->id}")->assertInertia(fn ($p) => $p->where('invite.id', $s->id)->where('invite.name', $s->brand_name));
    $s->forceFill(['status' => 'pending'])->save();
    $this->get("/sorov/yangi?usta={$s->id}")->assertInertia(fn ($p) => $p->where('invite', null));
});

describe('kalkulyator sahifasi', function () {
    it('shows the wardrobe calculator with the formula from settings', function () {
        $this->get('/kalkulyator?w=3000&h=9999')->assertOk()->assertInertia(fn ($p) => $p->component('Calculator')
            ->where('formula.materials.LDSP', 1_250_000)
            ->where('initial', ['w' => 3000, 'h' => 3000]));
    });

    it('sends other furniture types straight to the request form', function () {
        $this->get('/kalkulyator/oshxona')->assertRedirect('/sorov/yangi?tur=oshxona');
        $this->get('/kalkulyator/yoq-tur')->assertNotFound();
    });

    it('computes the estimate on the server and remembers it in the session', function () {
        $this->post('/narx-hisobi', [...PREVIEW, 'low' => 1])->assertRedirect('/sorov/yangi');

        $e = PriceEstimate::sole();
        expect($e->low_tiyin)->toBe(786_600_000)
            ->and($e->high_tiyin)->toBe(940_500_000)
            ->and($e->params)->toBe(PREVIEW)
            ->and($e->formula_version)->toBe(1)
            ->and(session('estimate_id'))->toBe($e->id);
    });

    it('validates the parameters', function () {
        $this->post('/narx-hisobi', [...PREVIEW, 'w' => 99999, 'material' => 'Oltin', 'doors' => 9])
            ->assertSessionHasErrors(['w', 'material', 'doors']);
        expect(PriceEstimate::count())->toBe(0);
    });
});

describe('so‘rov yuborish', function () {
    it('stores the invited master and rejects unverified ones', function () {
        $user = User::firstWhere('phone', '998934562108');
        $seller = Seller::where('status', 'verified')->first();
        $this->actingAs($user)->post('/sorov', requestPayload(['invited_seller_id' => $seller->id]))->assertSessionDoesntHaveErrors();
        expect(ServiceRequest::latest('id')->first()->invited_seller_id)->toBe($seller->id);

        $seller->forceFill(['status' => 'pending'])->save();
        $this->actingAs($user)->post('/sorov', requestPayload(['invited_seller_id' => $seller->id]))->assertSessionHasErrors('invited_seller_id');
    });

    it('lets a guest send a request with SMS confirmation and photos', function () {
        $this->post('/narx-hisobi', PREVIEW);
        $this->get('/sorov/yangi')->assertInertia(fn ($p) => $p->component('Requests/Create')
            ->where('estimate.low', 786_600_000)
            ->has('dates', 5)
            ->where('smsPhone', null));

        $this->from('/sorov/yangi')->post('/kirish/sms', ['phone' => '+998 90 777 11 22'])->assertRedirect('/sorov/yangi');
        $this->get('/sorov/yangi')->assertInertia(fn ($p) => $p->where('smsPhone', '998907771122'));

        $res = $this->post('/sorov', requestPayload([
            'phone' => '998907771122',
            'code' => sentCode($this->sms),
            'photos' => [UploadedFile::fake()->image('devor.jpg'), UploadedFile::fake()->image('burchak.png')],
            'lat' => 41.285, 'lng' => 69.204,
        ]));

        $req = ServiceRequest::sole();
        $res->assertRedirect("/sorov/{$req->id}/takliflar");
        $user = User::firstWhere('phone', '998907771122');
        $this->assertAuthenticatedAs($user);
        expect($user->hasRole('buyer'))->toBeTrue()
            ->and($req->number)->toBe('S-'.(5000 + $req->id))
            ->and($req->buyer_id)->toBe($user->id)
            ->and($req->budget_low_tiyin)->toBe(786_600_000)
            ->and($req->status)->toBe('open')
            ->and($req->closes_at->diffInHours(now()->addDay()))->toBeLessThan(1)
            ->and($req->getMedia('photos'))->toHaveCount(2)
            ->and($req->getFirstMedia('photos')->disk)->toBe('local')
            ->and(PriceEstimate::sole()->user_id)->toBe($user->id)
            ->and(AuditLog::where('event', 'request.created')->count())->toBe(1)
            ->and(session('estimate_id'))->toBeNull();

        $this->get("/sorov/{$req->id}/takliflar")->assertOk()->assertInertia(fn ($p) => $p->component('Requests/Offers')
            ->where('request.number', $req->number)
            ->where('request.matched', fn ($n) => $n >= 1));
    });

    it('rejects a wrong code without creating anything', function () {
        $this->post('/kirish/sms', ['phone' => '+998907771122']);
        $good = sentCode($this->sms);

        $this->post('/sorov', requestPayload(['phone' => '998907771122', 'code' => $good === '111111' ? '222222' : '111111']))
            ->assertSessionHasErrors('code');
        expect(ServiceRequest::count())->toBe(0);
        $this->assertGuest();
    });

    it('does not burn the code when other fields are invalid', function () {
        $this->post('/kirish/sms', ['phone' => '+998907771122']);
        $code = sentCode($this->sms);

        $this->post('/sorov', requestPayload(['phone' => '998907771122', 'code' => $code, 'address' => '']))->assertSessionHasErrors('address');
        $this->post('/sorov', requestPayload(['phone' => '998907771122', 'code' => $code]))->assertSessionDoesntHaveErrors();
        expect(ServiceRequest::count())->toBe(1);
    });

    it('requires a code from guests', function () {
        $this->post('/sorov', requestPayload())->assertSessionHasErrors('code');
    });

    it('lets a logged-in buyer send without a code, for any furniture type', function () {
        $buyer = User::firstWhere('phone', '998934562108');
        $type = FurnitureType::firstWhere('slug', 'oshxona');

        $this->actingAs($buyer)->get('/sorov/yangi?tur=oshxona')->assertInertia(fn ($p) => $p->where('typeId', $type->id)->where('estimate', null));
        $this->actingAs($buyer)->post('/sorov', requestPayload(['furniture_type_id' => $type->id]))->assertSessionDoesntHaveErrors();

        $req = ServiceRequest::sole();
        expect($req->furniture_type_id)->toBe($type->id)->and($req->budget_low_tiyin)->toBeNull();
    });

    it('keeps the request and says so when its photos cannot be stored (ARCH-27)', function () {
        Media::creating(fn () => throw new RuntimeException('disk full'));
        $this->actingAs(User::firstWhere('phone', '998934562108'))->post('/sorov', requestPayload(['photos' => [UploadedFile::fake()->image('a.jpg')]]))
            ->assertRedirect('/sorov/'.ServiceRequest::sole()->id.'/takliflar')->assertSessionHas('error');
    });

    it('validates date, slot, district and photos', function () {
        $this->actingAs(User::firstWhere('phone', '998934562108'))->post('/sorov', requestPayload([
            'preferred_date' => today()->addDays(20)->toDateString(),
            'preferred_slot' => '20-23',
            'district_id' => 999,
            'photos' => [UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')],
        ]))->assertSessionHasErrors(['preferred_date', 'preferred_slot', 'district_id', 'photos.0']);
    });

    it('ignores an estimate that belongs to someone else', function () {
        $other = PriceEstimate::create(['user_id' => User::firstWhere('phone', '998932104418')->id, 'furniture_type_id' => FurnitureType::first()->id, 'params' => PREVIEW, 'low_tiyin' => 1, 'high_tiyin' => 2, 'formula_version' => 1]);
        $this->actingAs(User::firstWhere('phone', '998934562108'))->withSession(['estimate_id' => $other->id])
            ->get('/sorov/yangi')->assertInertia(fn ($p) => $p->where('estimate', null));
    });

    it('hides a request from other users', function () {
        $this->actingAs(User::firstWhere('phone', '998934562108'))->post('/sorov', requestPayload());
        $req = ServiceRequest::sole();

        $this->actingAs(User::firstWhere('phone', '998932104418'))->get("/sorov/{$req->id}/takliflar")->assertNotFound();
    });

    it('skips Sundays in the measurement dates', function () {
        $this->travelTo('2026-12-19 10:00'); // shanba
        expect(array_map(fn ($d) => $d->toDateString(), ServiceRequestController::dates()))
            ->toBe(['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-25']);
    });

    it('skips public holidays and the dates set by the admin (FUNC-116)', function () {
        $this->travelTo('2026-12-30 10:00'); // chorshanba; 1-yanvar bayram, 3-yanvar yakshanba
        Setting::put('holidays', ['2027-01-04']);
        expect(array_map(fn ($d) => $d->toDateString(), ServiceRequestController::dates()))
            ->toBe(['2026-12-31', '2027-01-02', '2027-01-05', '2027-01-06', '2027-01-07']);
    });
});

it('compares two to three verified masters side by side', function () {
    $this->seed(DemoSeeder::class);
    $ids = Seller::where('status', 'verified')->orderBy('id')->pluck('id');
    expect($ids->count())->toBeGreaterThanOrEqual(2);

    $this->get("/ustalar/solishtirish?id[]={$ids[0]}&id[]={$ids[1]}")
        ->assertInertia(fn ($p) => $p->component('Masters/Compare')->has('masters', 2)->where('masters.0.id', $ids[0]));
    $this->get("/ustalar/solishtirish?id[]={$ids[0]}")->assertRedirect(route('masters.index'));
    $this->get('/ustalar/solishtirish')->assertRedirect(route('masters.index'));
    $this->get('/ustalar/solishtirish?id[]=abc&id[]=999999')->assertRedirect(route('masters.index'));
});

it('filters masters by furniture type and minimum rating', function () {
    $s = Seller::where('status', 'verified')->with('furnitureTypes')->first();
    $type = $s->furnitureTypes->first();
    $other = FurnitureType::whereNotIn('id', $s->furnitureTypes->pluck('id'))->first();

    $this->get('/ustalar?yonalish='.$type->id)->assertInertia(fn ($p) => $p->where('masters', fn ($m) => collect($m)->contains('id', $s->id)
        && collect($m)->every(fn ($x) => Seller::find($x['id'])->furnitureTypes()->whereKey($type->id)->exists())));
    if ($other) {
        $this->get('/ustalar?yonalish='.$other->id)->assertInertia(fn ($p) => $p->where('masters', fn ($m) => ! collect($m)->contains('id', $s->id)));
    }

    $s->forceFill(['rating_avg' => 4.6, 'rating_count' => 12])->save();
    $this->get('/ustalar?reyting=4.5')->assertInertia(fn ($p) => $p->where('masters', fn ($m) => collect($m)->contains('id', $s->id) && collect($m)->every(fn ($x) => $x['rating'] >= 4.5)));
    $s->forceFill(['rating_avg' => 4.2])->save();
    $this->get('/ustalar?reyting=4.5')->assertInertia(fn ($p) => $p->where('masters', fn ($m) => ! collect($m)->contains('id', $s->id)));
    $this->get('/ustalar?reyting=abc')->assertOk();
});

it('lets any signed-in user edit their name and manage the telegram link', function () {
    $this->get('/hisob')->assertRedirect('/kirish');
    $user = User::factory()->create(['phone' => '998977770001', 'name' => 'Eski Ism', 'telegram_chat_id' => '999']);

    $this->actingAs($user)->get('/hisob')->assertInertia(fn ($p) => $p->component('Account')->where('account.name', 'Eski Ism')->where('account.telegram', true));
    $this->put('/hisob', ['name' => ''])->assertSessionHasErrors('name');
    $this->put('/hisob', ['name' => '  Yangi Ism '])->assertSessionHas('status');
    expect($user->fresh()->name)->toBe('Yangi Ism');

    $this->delete('/hisob/telegram')->assertRedirect();
    expect($user->fresh()->telegram_chat_id)->toBeNull()->and(AuditLog::where('event', 'telegram.disconnected')->count())->toBe(1);

    config(['services.telegram.bot' => 'ustamebel_bot']);
    $this->get('/hisob/telegram')->assertRedirectContains('https://t.me/ustamebel_bot?start=');
});

it('limits open requests per buyer', function () {
    $user = User::factory()->create(['phone' => '998905550077']);
    foreach (range(1, 3) as $_) {
        ServiceRequest::create(['buyer_id' => $user->id, 'furniture_type_id' => FurnitureType::first()->id, 'district_id' => District::first()->id,
            'address' => 'x', 'budget_low_tiyin' => 1, 'budget_high_tiyin' => 2, 'preferred_date' => today()->addDay(), 'preferred_slot' => '12-15',
            'closes_at' => now()->addHours(5)]);
    }
    $this->actingAs($user)->post('/sorov', requestPayload())->assertSessionHasErrors('limit')->assertSessionDoesntHaveErrors('address');
});

it('reports the masters total and pages the catalog', function () {
    $this->get('/ustalar')->assertInertia(fn ($p) => $p->where('total', Seller::where('status', 'verified')->count())->has('masters'));
    $this->get('/ustalar?soni=1000')->assertOk();
});

it('serves the public offer page (BUG-001)', function () {
    $this->get('/oferta')->assertOk()->assertInertia(fn ($p) => $p->component('Legal/Offer'));
});

it('serves a sitemap with verified masters only (NEW-020)', function () {
    $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();
    expect($xml)->toContain('/ustalar</loc>');
    $ids = Seller::where('status', 'verified')->pluck('id');
    foreach ($ids as $id) {
        expect($xml)->toContain("/ustalar/{$id}</loc>")->toContain("/ustalar/{$id}?til=ru</loc>");
    }
    expect(preg_match_all('#/ustalar/\d+</loc>#', $xml))->toBe($ids->count())->and(simplexml_load_string($xml))->not->toBeFalse();
});
