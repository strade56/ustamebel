<?php

use App\Domain\Orders\OrderService;
use App\Domain\Reviews\ReviewService;
use App\Http\Controllers\ChatController;
use App\Models\AuditLog;
use App\Models\FurnitureType;
use App\Models\MeasurementReport;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Review;
use App\Models\Seller;
use App\Models\SellerReport;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\User;
use App\Services\Telegram\LogTelegramNotifier;
use App\Services\Telegram\TelegramNotifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->buyer = User::firstWhere('phone', '998934562108');
    $this->seller = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $req = ServiceRequest::where('buyer_id', $this->buyer->id)->where('status', 'open')->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();
    $this->order = app(OrderService::class)->select(Offer::where('request_id', $req->id)->where('seller_id', $this->seller->id)->sole(), $this->buyer);
});

function crClose(Order $o): void
{
    DB::table('orders')->where('id', $o->id)->update(['status' => 'closed', 'closed_at' => now()]);
}

function crReview(array $o = []): array
{
    return ['rating' => 5, 'quality' => 5, 'deadline' => 4, 'communication' => 5, 'cleanliness' => 4, 'tags' => ['polite'], 'body' => 'Zo‘r', ...$o];
}

it('lets buyer and seller chat, with read receipts and photo access', function () {
    $this->actingAs($this->buyer)->postJson("/buyurtma/{$this->order->id}/chat", ['body' => 'Salom'])->assertCreated();
    $photo = $this->actingAs($this->buyer)->postJson("/buyurtma/{$this->order->id}/chat", ['photo' => UploadedFile::fake()->image('a.jpg'), 'caption' => 'Korpus'])->assertCreated()->json('message.photo');
    expect($photo)->not->toBeNull();

    $sellerUser = User::find($this->seller->user_id);
    $r = $this->actingAs($sellerUser)->getJson("/buyurtma/{$this->order->id}/chat/xabarlar?after=0")->assertOk();
    expect($r->json('messages'))->toHaveCount(2)->and($r->json('messages.0.mine'))->toBeFalse();
    $this->actingAs($sellerUser)->get($photo)->assertOk();

    // Xaridor keyingi so‘rovda o‘z xabarlari o‘qilganini ko‘radi
    $mine = $this->actingAs($this->buyer)->getJson("/buyurtma/{$this->order->id}/chat/xabarlar?after=0")->json('messages');
    expect($mine[0]['read'])->toBeTrue();
});

it('opens a long chat at the newest messages and pages back (ARCH-22)', function () {
    foreach (range(1, ChatController::PAGE + 5) as $i) {
        Message::create(['order_id' => $this->order->id, 'user_id' => $this->buyer->id, 'body' => "m$i"]);
    }
    $this->actingAs($this->buyer)->get("/buyurtma/{$this->order->id}/chat")
        ->assertInertia(fn ($p) => $p->where('more', true)->has('messages', ChatController::PAGE)->where('messages.0.text', 'm6'));
    $first = Message::firstWhere('body', 'm6')->id;
    $old = $this->getJson("/buyurtma/{$this->order->id}/chat/xabarlar?before=$first")->json('messages');
    expect(array_column($old, 'text'))->toBe(['m1', 'm2', 'm3', 'm4', 'm5']);
    $next = $this->getJson("/buyurtma/{$this->order->id}/chat/xabarlar?after=$first")->json('messages');
    expect($next[0]['text'])->toBe('m7');
});

it('hides the chat from strangers and validates input', function () {
    $stranger = User::factory()->create();
    $this->actingAs($stranger)->get("/buyurtma/{$this->order->id}/chat")->assertNotFound();
    $this->actingAs($stranger)->postJson("/buyurtma/{$this->order->id}/chat", ['body' => 'x'])->assertNotFound();
    $this->actingAs($this->buyer)->postJson("/buyurtma/{$this->order->id}/chat", [])->assertUnprocessable();
    expect(Message::count())->toBe(0);
});

it('renders the chat page for the buyer', function () {
    $this->actingAs($this->buyer)->get("/buyurtma/{$this->order->id}/chat")->assertOk()->assertInertia(fn ($p) => $p->component('Orders/Chat')->where('role', 'buyer')->where('estimate', null));
});

it('serves the estimate pdf once measuring is done', function () {
    $this->actingAs($this->buyer)->get("/buyurtma/{$this->order->id}/smeta.pdf")->assertNotFound();
    DB::table('orders')->where('id', $this->order->id)->update(['status' => 'estimate_approval']);
    $this->order->stage('estimate')->update(['status' => 'awaiting_confirmation', 'submitted_at' => now()]);
    $res = $this->actingAs($this->buyer)->get("/buyurtma/{$this->order->id}/smeta.pdf")->assertOk();
    expect($res->headers->get('Content-Type'))->toBe('application/pdf')->and(str_starts_with($res->getContent(), '%PDF'))->toBeTrue();
});

it('prints the measured size on the estimate, not the calculator one', function () {
    DB::table('orders')->where('id', $this->order->id)->update(['status' => 'estimate_approval']);
    $this->order->stage('estimate')->update(['status' => 'awaiting_confirmation', 'submitted_at' => now()]);
    MeasurementReport::updateOrCreate(['order_id' => $this->order->id], ['measurer_id' => User::role('measurer')->value('id'), 'width_mm' => 2411, 'height_mm' => 2622, 'depth_mm' => 633, 'socket_height_mm' => 300, 'plinth_mm' => 80, 'signer_name' => 'QA', 'signed_at' => now()]);
    $dims = null;
    View::composer('pdf.estimate', function ($v) use (&$dims) {
        $dims = $v->getData()['dims'];
    });
    $this->actingAs($this->buyer)->get("/buyurtma/{$this->order->id}/smeta.pdf")->assertOk();
    expect($dims)->toBe('2411 × 2622 × 633 mm');
});

it('lets the buyer review a closed order once and recomputes the seller rating', function () {
    $before = Review::where('seller_id', $this->seller->id)->count();
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview())->assertSessionHasErrors('review');

    crClose($this->order);
    $this->actingAs($this->buyer)->get("/buyurtma/{$this->order->id}/sharh")->assertOk();
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 4, 'photos' => [UploadedFile::fake()->image('r.jpg')]]))->assertRedirect("/buyurtma/{$this->order->id}");

    $seller = $this->seller->fresh();
    expect($seller->rating_count)->toBe($before + 1)
        ->and($seller->rating_avg)->toBe((float) round((float) Review::where('seller_id', $seller->id)->avg('rating'), 2))
        ->and(Review::first()->getMedia('photos'))->toHaveCount(1);

    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview())->assertSessionHasErrors('review');
    expect(Review::count())->toBe($before + 1);
});

it('lets a moderator hide a reported review, drops it from the rating and can restore it (FUNC-17)', function () {
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 1, 'body' => 'Haqorat matni']));
    $review = Review::where('order_id', $this->order->id)->sole();
    $count = $this->seller->fresh()->rating_count;
    $url = "/ustalar/{$this->seller->id}/shikoyat";

    // Ustaning o‘zi ham aniq sharhga shikoyat qila oladi, begona ustaning sharhiga esa yo‘q
    $this->actingAs($this->seller->user)->post($url, ['reason' => 'other', 'review_id' => $review->id, 'note' => 'Haqorat'])->assertSessionHasNoErrors();
    $this->post($url, ['reason' => 'other', 'review_id' => $review->id])->assertSessionHasErrors('reason');
    $other = Seller::whereKeyNot($this->seller->id)->where('status', 'verified')->firstOrFail();
    $this->post("/ustalar/{$other->id}/shikoyat", ['reason' => 'other', 'review_id' => $review->id])->assertSessionHasErrors('review_id');
    $this->get('/usta/profil')->assertInertia(fn ($p) => $p->has('reports', 0));

    $report = SellerReport::sole();
    $this->post("/admin/shikoyatlar/{$report->id}/sharh")->assertForbidden();
    $this->actingAs(User::firstWhere('phone', '998901112233'))->get('/admin/shikoyatlar')->assertInertia(fn ($p) => $p->where('rows.0.review.body', 'Haqorat matni'));
    $this->post("/admin/shikoyatlar/{$report->id}/sharh")->assertRedirect();

    expect($this->seller->fresh()->rating_count)->toBe($count - 1)->and(Review::find($review->id))->toBeNull()
        ->and(AuditLog::where('event', 'review.hidden')->count())->toBe(1);
    $this->get("/ustalar/{$this->seller->id}")->assertDontSee('Haqorat matni');
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview())->assertSessionHasErrors('review'); // o‘rniga yangisi yozilmaydi

    $this->actingAs(User::firstWhere('phone', '998901112233'))->post("/admin/shikoyatlar/{$report->id}/sharh");
    expect($this->seller->fresh()->rating_count)->toBe($count)->and(Review::find($review->id))->not->toBeNull();
});

it('needs only the overall score, the four criteria are optional (UX-123)', function () {
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", ['quality' => 5])->assertSessionHasErrors('rating');
    $this->post("/buyurtma/{$this->order->id}/sharh", ['rating' => 4, 'quality' => null])->assertSessionHasNoErrors();
    expect(Review::where('order_id', $this->order->id)->sole()->only('rating', 'quality'))->toBe(['rating' => 4, 'quality' => null]);
});

it('renders share tags for a master on the server (UX-121)', function () {
    $this->get("/ustalar/{$this->seller->id}")->assertSee('<meta property="og:title" content="Akmal Mebel">', false)->assertSee('og:description', false);
    $this->get('/ustalar')->assertDontSee('og:title', false);
});

it('gives search engines a canonical url, a description and structured data (COMP-03)', function () {
    $this->seller->forceFill(['brand_name' => '</script><b>"x"', 'rating_avg' => 4.9, 'rating_count' => 7])->save();
    $url = route('masters.show', $this->seller);
    $html = $this->get($url.'?baho=5')->assertSee('<link rel="canonical" href="'.$url.'">', false)->getContent();
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    expect(json_decode($m[1], true))->toMatchArray(['name' => '</script><b>"x"', 'url' => $url, 'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => 4.9, 'reviewCount' => 7]]);

    foreach (['/' => 'home.hero_text_lead', '/ustalar' => 'masters.meta', '/kalkulyator' => 'calc.lead'] as $path => $key) {
        $this->get($path)->assertSee('<meta name="description" content="'.e(__($key)).'">', false);
    }
    $this->get('/kirish')->assertDontSee('rel="canonical"', false);
});

it('serves each language at its own address for search engines (COMP-03)', function () {
    $url = url('/ustalar');
    $this->get('/ustalar')->assertSee('<link rel="canonical" href="'.$url.'">', false)->assertSee('hreflang="uz-Cyrl" href="'.$url.'?til=uz-Cyrl"', false);
    $this->get('/ustalar?til=ru&turi=oshxona')->assertSee('<html lang="ru">', false)->assertSee('<link rel="canonical" href="'.$url.'?til=ru">', false)
        ->assertSee(e(__('masters.meta', [], 'ru')), false);
    $this->get('/')->assertSee('<html lang="ru">', false);
    $this->get('/ustalar?til=xx')->assertOk();
    $this->get('/ustalar?til[]=ru')->assertOk();

    // Til tugmasi ?til= li manzilda ham ishlaydi, boshqa filtrlar qoladi
    $this->from('/ustalar?til=ru&turi=oshxona')->post('/til/uz_Cyrl')->assertRedirect('/ustalar?turi=oshxona');
    $this->get('/ustalar?turi=oshxona')->assertSee('<html lang="uz-Cyrl">', false);
});

it('stores uploads on the configured disk (ARCH-20)', function () {
    config(['filesystems.media_private' => 'boshqa', 'filesystems.disks.boshqa' => config('filesystems.disks.local')]);
    Storage::fake('boshqa');
    $media = Message::create(['order_id' => $this->order->id, 'user_id' => $this->buyer->id, 'body' => 'x'])
        ->addMedia(UploadedFile::fake()->image('a.png'))->toMediaCollection('photo');
    expect($media->disk)->toBe('boshqa');
});

it('rejects links in names that go into official messages (SEC-108)', function (string $name, bool $ok) {
    $r = $this->actingAs($this->buyer)->put('/hisob', ['name' => $name]);
    $ok ? $r->assertSessionHasNoErrors() : $r->assertSessionHasErrors('name');
})->with([['Nodira Rahimova', true], ['Sh. Aliyev', true], ['kir: evil.uz/x', false], ['t.me/firib', false], ['@firib_bot', false]]);

it('rejects out-of-range scores and other people’s reviews', function () {
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['quality' => 6]))->assertSessionHasErrors('quality');
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['tags' => ['nope']]))->assertSessionHasErrors('tags.0');
    $this->actingAs(User::factory()->create())->post("/buyurtma/{$this->order->id}/sharh", crReview())->assertNotFound();
});

it('recomputes the seller rating from stored reviews, resetting to zero without any', function () {
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 4]));
    expect($this->seller->fresh()->rating_avg)->toBe(4.0);

    Review::query()->update(['rating' => 5]);
    app(ReviewService::class)->recalculate($this->seller->id);
    expect($this->seller->fresh()->rating_avg)->toBe(5.0);

    Review::query()->delete();
    app(ReviewService::class)->recalculate($this->seller->id);
    expect($this->seller->fresh()->rating_count)->toBe(0)->and($this->seller->fresh()->rating_avg)->toBe(0.0);
});

it('offers the review link on the master profile only for a closed, unreviewed order', function () {
    $url = "/ustalar/{$this->seller->id}";
    $this->get($url)->assertInertia(fn ($p) => $p->where('reviewOrderId', null));
    $this->actingAs($this->buyer)->get($url)->assertInertia(fn ($p) => $p->where('reviewOrderId', null));

    crClose($this->order);
    $this->actingAs($this->buyer)->get($url)->assertInertia(fn ($p) => $p->where('reviewOrderId', $this->order->id));

    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview());
    $this->actingAs($this->buyer)->get($url)->assertInertia(fn ($p) => $p->where('reviewOrderId', null));
});

it('shows review photos publicly only on the verified owner master profile', function () {
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['photos' => [UploadedFile::fake()->image('r.jpg')]]));
    auth()->logout();
    $media = Review::where('order_id', $this->order->id)->sole()->getFirstMedia('photos');
    $url = route('masters.review-photo', [$this->seller, $media], false);

    $this->get("/ustalar/{$this->seller->id}")->assertInertia(fn ($p) => $p
        ->where('reviews', fn ($r) => collect($r)->firstWhere('id', $media->model_id)['photos'] === [url($url)]));
    $this->get($url)->assertOk();

    $other = Seller::where('status', 'verified')->where('id', '!=', $this->seller->id)->first();
    $this->get("/ustalar/{$other->id}/sharh-rasm/{$media->id}")->assertNotFound();
    $this->seller->forceFill(['status' => 'pending'])->save();
    $this->get($url)->assertNotFound();
});

it('strips EXIF from review photos but keeps their orientation', function () {
    // 20x10 JPEG + APP1 EXIF: Orientation=6 (90° CW) va "SECRETCAM" qurilma nomi
    ob_start();
    imagejpeg(imagecreatetruecolor(20, 10));
    $jpeg = (string) ob_get_clean();
    $tiff = "II*\x00\x08\x00\x00\x00".pack('v', 1).pack('vvVv', 0x0112, 3, 1, 6)."\x00\x00\x00\x00\x00\x00SECRETCAM";
    $app1 = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\x00\x00".$tiff;
    $path = tempnam(sys_get_temp_dir(), 'exif').'.jpg';
    file_put_contents($path, substr($jpeg, 0, 2).$app1.substr($jpeg, 2));
    expect(file_get_contents($path))->toContain('SECRETCAM');

    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['photos' => [new UploadedFile($path, 'cam.jpg', 'image/jpeg', null, true)]]))->assertRedirect();

    $media = Review::where('order_id', $this->order->id)->sole()->getFirstMedia('photos');
    $bytes = file_get_contents($media->getPath());
    expect($bytes)->not->toContain('SECRETCAM')->and($bytes)->not->toContain('Exif')
        ->and(getimagesizefromstring($bytes)[0])->toBe(10);
});

it('shows the rating distribution on the master profile', function () {
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 4]));

    $this->get("/ustalar/{$this->seller->id}")->assertInertia(fn ($p) => $p
        ->where('distribution', [['stars' => 5, 'count' => 0], ['stars' => 4, 'count' => 1], ['stars' => 3, 'count' => 0], ['stars' => 2, 'count' => 0], ['stars' => 1, 'count' => 0]]));
});

it('shows the master phone only to a buyer who has paid the advance to that master (COMP-13)', function () {
    $url = "/ustalar/{$this->seller->id}";
    $this->get($url)->assertInertia(fn ($p) => $p->where('phone', null));

    $stranger = User::firstWhere('phone', '998901112233');
    $this->actingAs($stranger)->get($url)->assertInertia(fn ($p) => $p->where('phone', null));

    $this->order->stage('advance')->update(['funded_at' => null]);
    $this->actingAs($this->buyer)->get($url)->assertInertia(fn ($p) => $p->where('phone', null));
    $this->get("/buyurtma/{$this->order->id}")->assertInertia(fn ($p) => $p->where('order.master.phone', null));

    $this->order->stage('advance')->update(['funded_at' => now()]);
    $this->get($url)->assertInertia(fn ($p) => $p->where('phone', fn ($v) => str_contains((string) $v, '90 123 45 67')));
    $this->get("/buyurtma/{$this->order->id}")->assertInertia(fn ($p) => $p->where('order.master.phone', fn ($v) => str_contains((string) $v, '90 123 45 67')));

    DB::table('orders')->where('id', $this->order->id)->update(['status' => 'cancelled']);
    $this->actingAs($this->buyer)->get($url)->assertInertia(fn ($p) => $p->where('phone', null));
});

it('filters profile reviews by stars and by photo', function () {
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 4, 'photos' => [UploadedFile::fake()->image('r.jpg')]]));
    auth()->logout();
    $url = "/ustalar/{$this->seller->id}";
    $count = fn (string $q) => collect($this->get($url.$q)->viewData('page')['props']['reviews'])->count();

    expect($count(''))->toBe(1)->and($count('?baho=4'))->toBe(1)->and($count('?baho=5'))->toBe(0)
        ->and($count('?foto=1'))->toBe(1)->and($count('?baho=4&foto=1'))->toBe(1)->and($count('?baho=9'))->toBe(1);
});

it('derives master prices from confirmed orders only', function () {
    $prices = fn () => collect($this->get("/ustalar/{$this->seller->id}")->viewData('page')['props']['prices']);

    expect($prices())->toHaveCount(0); // yangi buyurtma hali tasdiqlanmagan

    DB::table('orders')->where('id', $this->order->id)->update(['status' => 'production']);
    expect($prices())->toHaveCount(1)
        ->and($prices()[0]['min'])->toBe($this->order->total_tiyin)->and($prices()[0]['max'])->toBe($this->order->total_tiyin)->and($prices()[0]['count'])->toBe(1);
});

it('shows a question publicly only after the master answers it', function () {
    $url = "/ustalar/{$this->seller->id}";
    $public = fn () => collect($this->get($url)->viewData('page')['props']['questions']);

    $this->actingAs($this->buyer)->post("$url/savol", ['body' => 'Kafolat necha oy?'])->assertSessionHasNoErrors();
    expect($public())->toHaveCount(0);
    $this->post("$url/savol", ['body' => 'x'])->assertSessionHasErrors('body');

    $q = $this->seller->questions()->first();
    $this->put("/usta/savollar/{$q->id}", ['answer' => '24 oy'])->assertForbidden(); // xaridor javob bera olmaydi

    $this->actingAs(User::find($this->seller->user_id))->put("/usta/savollar/{$q->id}", ['answer' => '24 oy'])->assertRedirect();
    expect($public())->toHaveCount(1)->and($public()[0]['answer'])->toBe('24 oy');

    $this->actingAs(User::find($this->seller->user_id))->post("$url/savol", ['body' => 'O‘zimga savol'])->assertSessionHasErrors('body');
    auth()->logout();
    $this->post("$url/savol", ['body' => 'Mehmon savoli'])->assertRedirect('/kirish');
});

it('lists specialties with completed orders and rating per furniture type', function () {
    $spec = fn () => collect($this->get("/ustalar/{$this->seller->id}")->viewData('page')['props']['specialties']);
    $before = $spec()->sum('done');

    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 4]));
    auth()->logout();

    $row = $spec()->firstWhere('name', $this->order->request->furnitureType->localizedName());
    expect($spec()->sum('done'))->toBe($before + 1)->and($row['done'])->toBeGreaterThanOrEqual(1)->and($row['rating'])->toBe(4.0);
});

it('lets the master set working hours and shows them publicly', function () {
    $url = "/ustalar/{$this->seller->id}";
    $hours = fn () => $this->get($url)->viewData('page')['props']['hours'];
    expect($hours())->toBeNull();

    $seller = User::find($this->seller->user_id);
    $this->actingAs($seller)->put('/usta/profil/soatlar', ['work_days' => [3, 1, 2], 'work_from' => '09:00', 'work_to' => '18:00'])->assertSessionHasNoErrors();
    expect($hours())->toBe(['days' => [1, 2, 3], 'from' => '09:00', 'to' => '18:00']);

    $this->put('/usta/profil/soatlar', ['work_days' => [1], 'work_from' => '18:00', 'work_to' => '09:00'])->assertSessionHasErrors('work_to');
    $this->put('/usta/profil/soatlar', ['work_days' => [8], 'work_from' => '09:00', 'work_to' => '18:00'])->assertSessionHasErrors('work_days.0');

    $this->put('/usta/profil/soatlar', ['work_days' => []])->assertSessionHasNoErrors();
    expect($hours())->toBeNull();
});

it('lets the master set a lead time and shows it publicly', function () {
    $url = "/ustalar/{$this->seller->id}";
    $lead = fn () => $this->get($url)->viewData('page')['props']['lead'];
    expect($lead())->toBeNull();

    $this->actingAs(User::find($this->seller->user_id));
    $this->put('/usta/profil/muddat', ['lead_days_min' => 14, 'lead_days_max' => 30])->assertSessionHasNoErrors();
    expect($lead())->toBe(['min' => 14, 'max' => 30]);

    $this->put('/usta/profil/muddat', ['lead_days_min' => 30, 'lead_days_max' => 14])->assertSessionHasErrors('lead_days_max');
    $this->put('/usta/profil/muddat', ['lead_days_min' => 14])->assertSessionHasErrors('lead_days_max');

    $this->put('/usta/profil/muddat', ['lead_days_min' => null, 'lead_days_max' => null])->assertSessionHasNoErrors();
    expect($lead())->toBeNull();
});

it('lets the master write warranty terms and shows them publicly', function () {
    $url = "/ustalar/{$this->seller->id}";
    $terms = fn () => $this->get($url)->viewData('page')['props']['warrantyTerms'];
    expect($terms())->toBeNull();

    $this->actingAs(User::find($this->seller->user_id));
    $this->put('/usta/profil/kafolat', ['warranty_terms' => 'Furnitura bepul tuzatiladi'])->assertSessionHasNoErrors();
    expect($terms())->toBe('Furnitura bepul tuzatiladi');

    $this->put('/usta/profil/kafolat', ['warranty_terms' => str_repeat('a', 1001)])->assertSessionHasErrors('warranty_terms');
});

it('shows telegram and instagram only to buyers who have an order with the master', function () {
    $this->order->stage('advance')->update(['funded_at' => now()]);
    $url = "/ustalar/{$this->seller->id}";
    $this->actingAs(User::find($this->seller->user_id));
    $this->put('/usta/profil/tarmoqlar', ['telegram_username' => '@akmal_mebel', 'instagram_username' => 'akmal.mebel'])->assertSessionHasNoErrors();
    expect($this->seller->fresh()->telegram_username)->toBe('akmal_mebel');
    $this->put('/usta/profil/tarmoqlar', ['telegram_username' => 'a b', 'instagram_username' => ''])->assertSessionHasErrors('telegram_username');

    auth()->logout();
    $this->get($url)->assertInertia(fn ($p) => $p->where('social', []));
    $this->actingAs($this->buyer)->get($url)->assertInertia(fn ($p) => $p
        ->where('social.0.url', 'https://t.me/akmal_mebel')->where('social.1.url', 'https://instagram.com/akmal.mebel'));
});

it('lets a signed-in user save masters to favorites and lists them', function () {
    $user = $this->buyer;
    $seller = $this->seller;

    $this->post("/ustalar/{$seller->id}/saralash")->assertRedirect('/kirish');
    $this->actingAs($user)->get("/ustalar/{$seller->id}")->assertInertia(fn ($p) => $p->where('favorite', false));
    $this->post("/ustalar/{$seller->id}/saralash");
    $this->get("/ustalar/{$seller->id}")->assertInertia(fn ($p) => $p->where('favorite', true));
    $this->get('/saralanganlar')->assertInertia(fn ($p) => $p->component('Masters/Favorites')->where('masters.0.id', $seller->id));
    $this->post("/ustalar/{$seller->id}/saralash");
    $this->get('/saralanganlar')->assertInertia(fn ($p) => $p->has('masters', 0));
});

it('derives response speed from real offers and hides it with fewer than three', function () {
    $url = "/ustalar/{$this->seller->id}";
    $resp = fn () => $this->get($url)->viewData('page')['props']['response'];
    $retime = function () {
        foreach (DB::table('offers')->where('seller_id', $this->seller->id)->get() as $o) {
            $r = DB::table('requests')->where('id', $o->request_id)->value('created_at');
            DB::table('offers')->where('id', $o->id)->update(['created_at' => Carbon\Carbon::parse($r)->addHours(2)]);
        }
    };

    $retime();
    expect(DB::table('offers')->where('seller_id', $this->seller->id)->count())->toBe(2)->and($resp())->toBeNull();

    // uchinchi taklif: boshqa so‘rovga
    $offer = DB::table('offers')->where('seller_id', $this->seller->id)->first();
    $req = (array) DB::table('requests')->where('id', $offer->request_id)->first();
    unset($req['id']);
    $req['number'] = 'T-'.substr(uniqid(), -10);
    $newReq = DB::table('requests')->insertGetId($req);
    DB::table('offers')->insert([...Arr::except((array) $offer, 'id'), 'request_id' => $newReq]);
    $retime();

    expect($resp())->toBe(['minutes' => 120, 'count' => 3]);
});

it('lets the master publish a starting price per specialty', function () {
    $url = "/ustalar/{$this->seller->id}";
    $spec = fn () => collect($this->get($url)->viewData('page')['props']['specialties']);
    $typeId = $this->seller->furnitureTypes()->first()->id;
    $foreign = FurnitureType::whereNotIn('id', $this->seller->furnitureTypes()->pluck('furniture_types.id'))->first();

    expect($spec()->pluck('from')->filter())->toBeEmpty();
    $this->actingAs(User::find($this->seller->user_id));
    $this->put('/usta/profil/narxlar', ['prices' => [$typeId => 3500000, ($foreign?->id ?? 9999) => 1000000]])->assertSessionHasNoErrors();
    expect($spec()->pluck('from')->filter()->values()->all())->toBe([350000000]); // so‘m → tiyin, begona tur e‘tiborga olinmaydi

    $this->put('/usta/profil/narxlar', ['prices' => [$typeId => 5]])->assertSessionHasErrors('prices.'.$typeId);
    $this->put('/usta/profil/narxlar', ['prices' => [$typeId => null]])->assertSessionHasNoErrors();
    expect($spec()->pluck('from')->filter())->toBeEmpty();
});

it('notifies the master in the cabinet about questions and lets them mark all as read', function () {
    $this->actingAs($this->buyer)->post("/ustalar/{$this->seller->id}/savol", ['body' => 'Kafolat necha oy?']);
    $owner = User::find($this->seller->user_id);
    $notices = fn () => collect($this->actingAs($owner)->get('/usta/profil')->viewData('page')['props']['notices']);

    expect($notices())->toHaveCount(1)->and($notices()[0]['unread'])->toBeTrue()->and($notices()[0]['text'])->toContain('Kafolat necha oy?');
    $this->post('/usta/bildirishnomalar/oqildi')->assertRedirect();
    expect($notices()[0]['unread'])->toBeFalse();
});

it('gives the master a 6-month report with offers, won, closed turnover and rating, plus CSV', function () {
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 4]));
    $this->actingAs(User::find($this->seller->user_id));

    $rows = collect($this->get('/usta/hisobotlar')->viewData('page')['props']['rows']);
    $now = $rows->first();
    expect($rows)->toHaveCount(6)->and($now['month'])->toBe(now()->format('Y-m'))
        ->and($now['offers'])->toBeGreaterThanOrEqual(1)->and($now['won'])->toBeGreaterThanOrEqual(1)
        ->and($now['closed'])->toBe(1)->and($now['turnover'])->toBe($this->order->total_tiyin)
        ->and($now['rating'])->toBe(4.0);

    DB::table('orders')->where('id', $this->order->id)->update(['total_tiyin' => 777_777_777]);
    $csv = $this->get('/usta/hisobotlar/eksport.csv');
    $csv->assertOk()->assertDownload();
    expect($csv->streamedContent())->toContain('Oy,"Yuborilgan takliflar"')->toContain('"Aylanma, so‘m"')->toContain(now()->format('Y-m'))->toContain(',7777777.77,');

    auth()->logout();
    $this->get('/usta/hisobotlar')->assertRedirect();
});

it('derives master statistics from real orders and hides the smooth-rate under five orders', function () {
    $stats = fn () => $this->get("/ustalar/{$this->seller->id}")->viewData('page')['props']['stats'];
    $before = $stats();
    expect($before['closed'])->toBeInt()->and($before['repeat'])->toBeInt();

    crClose($this->order);
    $after = $stats();
    expect($after['closed'])->toBe($before['closed'] + 1);

    $started = DB::table('orders')->where('seller_id', $this->seller->id)->whereIn('status', ['production', 'installation', 'acceptance', 'closed', 'disputed'])->count();
    expect($after['smooth'])->toBe($started >= 5 ? 100 : null);
});

it('awards master badges automatically from real thresholds', function () {
    $awards = fn () => $this->get("/ustalar/{$this->seller->id}")->viewData('page')['props']['awards'];
    $this->seller->forceFill(['rating_count' => 3, 'rating_avg' => 4.9, 'experience_since' => now()->year - 1])->save();
    expect($awards())->not->toContain('top_rated')->not->toContain('veteran');

    $this->seller->forceFill(['rating_count' => 10, 'rating_avg' => 4.7])->save();
    expect($awards())->not->toContain('top_rated');

    $this->seller->forceFill(['rating_count' => 10, 'rating_avg' => 4.8, 'experience_since' => now()->year - 5])->save();
    expect($awards())->toContain('top_rated')->toContain('veteran')->not->toContain('certified');
});

it('lists closed orders in the master work history without buyer, address or price', function () {
    $hist = fn () => $this->get("/ustalar/{$this->seller->id}")->viewData('page')['props']['history'];
    $before = count($hist());

    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 5]));
    auth()->logout();

    $h = collect($hist());
    expect($h)->toHaveCount($before + 1)
        ->and($h->firstWhere('id', $this->order->id))->toHaveKeys(['id', 'month', 'type', 'district', 'rating'])
        ->and($h->firstWhere('id', $this->order->id)['rating'])->toBe(5)
        ->and(json_encode($h))->not->toContain((string) $this->order->total_tiyin);
});

it('shows the recommendation share only from five reviews and quotes positive written reviews', function () {
    $rec = fn () => $this->get("/ustalar/{$this->seller->id}")->viewData('page')['props']['recommend'];
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 5, 'body' => 'Juda yaxshi ishladi, vaqtida topshirdi']));
    auth()->logout();

    $r = $rec();
    expect($r['total'])->toBe(1)->and($r['percent'])->toBeNull()
        ->and($r['quotes'])->toHaveCount(1)->and($r['quotes'][0]['body'])->toContain('vaqtida');

    // 5 ta sharh: 4 ta ijobiy, 1 ta salbiy → 80%
    // SQLite: FK tekshiruvi tranzaksiya oxirigacha kechiktiriladi; PostgreSQL: SET LOCAL replica (superuser) FK’ni o‘chiradi
    DB::statement(DB::getDriverName() === 'pgsql' ? 'SET LOCAL session_replication_role = replica' : 'PRAGMA defer_foreign_keys = ON'); // tayyor sharhlar uchun buyurtma yaratib o‘tirmaymiz; test tranzaksiyasi bekor qilinadi
    foreach ([5, 4, 4, 2] as $i => $rating) {
        DB::table('reviews')->insert(['order_id' => 9000 + $i, 'seller_id' => $this->seller->id, 'buyer_id' => $this->buyer->id, 'rating' => $rating, 'quality' => 5, 'deadline' => 5, 'communication' => 5, 'cleanliness' => 5, 'created_at' => now(), 'updated_at' => now()]);
    }
    expect($rec()['percent'])->toBe(80);
});

it('shows the real escrow split on the master pay-guarantee section', function () {
    $shares = fn () => $this->get("/ustalar/{$this->seller->id}")->viewData('page')['props']['payShares'];
    expect($shares())->toBe([30, 50, 20]);

    Setting::put('escrow_split_bps', [2000, 6000, 2000]);
    expect($shares())->toBe([20, 60, 20]);
});

it('lets the master switch off telegram notification groups but keeps the cabinet list', function () {
    $owner = User::find($this->seller->user_id);
    $owner->update(['telegram_chat_id' => 555111]);
    $sent = [];
    app()->instance(TelegramNotifier::class, new class($sent) implements TelegramNotifier
    {
        public function __construct(public array &$log) {}

        public function send(string $chatId, string $text): void
        {
            $this->log[] = $text;
        }
    });
    $ask = fn (string $t) => $this->actingAs($this->buyer)->post("/ustalar/{$this->seller->id}/savol", ['body' => $t]);

    $ask('Birinchi savol matni');
    expect($sent)->toHaveCount(1);

    $this->actingAs($owner)->put('/usta/bildirishnomalar/sozlamalar', ['on' => ['requests']])->assertSessionHasNoErrors();
    expect($this->seller->fresh()->notify_off)->toBe(['questions', 'certificates']);
    $ask('Ikkinchi savol matni');
    expect($sent)->toHaveCount(1)->and($this->seller->notices()->count())->toBe(2); // Telegram jim, kabinetda yozilgan

    $this->actingAs($owner)->put('/usta/bildirishnomalar/sozlamalar', ['on' => ['xato']])->assertSessionHasErrors('on.0');
    $this->put('/usta/bildirishnomalar/sozlamalar', ['on' => ['requests', 'questions', 'certificates']]);
    expect($this->seller->fresh()->notify_off)->toBeNull();
});

it('lets the master reply publicly to their own review, and only theirs', function () {
    $this->buyer->update(['telegram_chat_id' => 4343]);
    $tg = new LogTelegramNotifier;
    app()->instance(TelegramNotifier::class, $tg);
    crClose($this->order);
    $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/sharh", crReview(['rating' => 4]));
    $review = Review::sole();
    $owner = User::find($this->seller->user_id);
    $public = fn () => $this->get("/ustalar/{$this->seller->id}")->viewData('page')['props']['reviews'][0]['reply'];

    $this->actingAs($this->buyer)->put("/usta/sharhlar/{$review->id}/javob", ['reply' => 'Rahmat'])->assertForbidden();
    $this->actingAs($owner)->put("/usta/sharhlar/{$review->id}/javob", ['reply' => ''])->assertSessionHasErrors('reply');
    $this->put("/usta/sharhlar/{$review->id}/javob", ['reply' => 'Rahmat, yana kutamiz'])->assertRedirect();
    expect($public())->toBe('Rahmat, yana kutamiz')->and($tg->sent)->toHaveCount(1)->and($tg->sent[0]['chat'])->toBe('4343');
    $this->put("/usta/sharhlar/{$review->id}/javob", ['reply' => 'Rahmat, yana kutamiz!']);
    expect($tg->sent)->toHaveCount(1); // tahrirda takroriy xabar yo‘q

    $other = Seller::where('id', '!=', $this->seller->id)->where('status', 'verified')->first();
    $this->actingAs(User::find($other->user_id))->put("/usta/sharhlar/{$review->id}/javob", ['reply' => 'Begona'])->assertNotFound();

    $this->actingAs($owner)->delete("/usta/sharhlar/{$review->id}/javob")->assertRedirect();
    expect($public())->toBeNull();
});
