<?php

use App\Models\AuditLog;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Plan;
use App\Models\Review;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

it('seeds the catalog, roles and demo data', function () {
    $this->seed();

    expect(District::count())->toBe(12)
        ->and(FurnitureType::count())->toBe(5)
        ->and(Plan::pluck('commission_bps', 'code')->all())->toBe(['free' => 700, 'standard' => 600, 'pro' => 500])
        ->and(Seller::where('status', 'verified')->count())->toBe(5)
        ->and(Setting::get('escrow_split_bps'))->toBe([3000, 5000, 2000])
        ->and(array_sum(Setting::get('escrow_split_bps')))->toBe(10000);

    $akmal = Seller::firstWhere('brand_name', 'Akmal Mebel');
    // Profil preview: tekshirilgan, lekin bank rekvizitlari hali tasdiqlanmagan -> yechib bo‘lmaydi
    expect($akmal->isVerified())->toBeTrue()
        ->and($akmal->canWithdraw())->toBeFalse()
        ->and($akmal->initials())->toBe('AM')
        ->and($akmal->serviceAreas()->count())->toBe(7);

    expect(User::role('moderator')->count())->toBe(1);
});

it('seeds only reference data in production and opens the first admin from the console', function () {
    $this->app['env'] = 'production';
    app(DatabaseSeeder::class)->setContainer($this->app)->run();
    $this->app['env'] = 'testing';
    expect(Plan::count())->toBe(3)->and(User::count())->toBe(0)->and(Seller::count())->toBe(0);

    $this->artisan('user:grant-role', ['phone' => '998900000001', 'role' => 'seller'])->assertFailed();
    $this->artisan('user:grant-role', ['phone' => '12', 'role' => 'admin'])->assertFailed();
    $this->artisan('user:grant-role', ['phone' => '998900000001', 'role' => 'admin'])->expectsOutputToContain('2FA ulash kodi')->assertSuccessful();
    expect(User::sole()->hasRole('admin'))->toBeTrue()->and(AuditLog::where('event', 'auth.role_granted')->count())->toBe(1);

    // Ketgan xodim huquqini darhol yo‘qotadi; oxirgi admin qolishi shart (COMP-16)
    $this->artisan('user:revoke-role', ['phone' => '998900000001', 'role' => 'admin'])->expectsOutputToContain('oxirgi admin')->assertFailed();
    $this->artisan('user:grant-role', ['phone' => '998900000002', 'role' => 'admin'])->assertSuccessful();
    $gone = User::where('phone', '998900000001')->sole();
    $gone->forceFill(['totp_secret' => 'JBSWY3DPEHPK3PXP', 'totp_confirmed_at' => now()])->save();
    $this->artisan('user:staff')->expectsOutputToContain('998900000001')->assertSuccessful();
    $this->artisan('user:revoke-role', ['phone' => '998900000001', 'role' => 'moderator'])->assertFailed();
    $this->artisan('user:revoke-role', ['phone' => '998900000001', 'role' => 'admin'])->assertSuccessful();
    $gone = $gone->fresh();
    expect($gone->getRoleNames())->toBeEmpty()->and($gone->totp_confirmed_at)->toBeNull()
        ->and(AuditLog::where('event', 'auth.role_revoked')->sole()->subject_id)->toBe($gone->id);
    $this->actingAs($gone)->get('/admin/tekshirish')->assertForbidden();
});

it('renders the component gallery', function () {
    $this->get('/ui')->assertOk()->assertInertia(fn ($p) => $p->component('Ui')->where('locale', 'uz'));
});

it('switches the interface language', function (string $locale) {
    $this->post("/til/$locale")->assertRedirect();
    $this->get('/')->assertInertia(fn ($p) => $p->where('locale', $locale));
})->with(['uz', 'uz_Cyrl', 'ru']);

it('rejects an unknown language', function () {
    $this->post('/til/en')->assertNotFound();
});

it('remembers the language on the user', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post('/til/ru');
    expect($user->fresh()->locale)->toBe('ru');
});

it('keeps the three translation files in sync', function () {
    $keys = fn (string $l) => array_keys(json_decode(file_get_contents(lang_path("$l.json")), true));
    expect($keys('ru'))->toEqualCanonicalizing($keys('uz'))
        ->and($keys('uz_Cyrl'))->toEqualCanonicalizing($keys('uz'));
});

it('uses typographic apostrophes in Uzbek Latin', function () {
    // o‘ va g‘ uchun U+2018, tutuq belgisi uchun U+2019; oddiy ' ishlatilmaydi
    $bad = array_filter(json_decode(file_get_contents(lang_path('uz.json')), true), fn ($v) => preg_match("/[og]'|`/u", $v));
    expect($bad)->toBeEmpty();
});

it('keeps the audit log append-only', function () {
    $log = AuditLog::record('test.event');
    expect(fn () => $log->update(['event' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('names every validated field and rule in each language', function (string $locale) {
    app()->setLocale($locale);
    $json = json_decode((string) file_get_contents(lang_path("$locale.json")), true);
    foreach (['note', 'owner', 'stir', 'areas', 'justification', 'body', 'lead_days_max', 'work_to', 'telegram_username'] as $field) {
        $msg = Validator::make([], [$field => 'required'])->errors()->first($field);
        expect($msg)->not->toContain(str_replace('_', ' ', $field));
    }
    foreach (['split', 'prices'] as $list) {
        expect(Validator::make([$list => [null]], ["$list.*" => 'required'])->errors()->first())->not->toContain($list);
    }
    expect($json)->toHaveKeys(['validation.uploaded', 'validation.required_without']);
    // Yangi forma maydoni nomsiz qolmasin: nomlar controllerlarning o‘zidan o‘qiladi (QA3-002, QA4-004)
    $fields = ['rating', ...Review::CRITERIA];
    foreach ([...File::allFiles(app_path('Http/Controllers')), app_path('Services/Pricing/WardrobeCalculator.php')] as $file) {
        preg_match_all("/'([a-z_.*]+)' => \[(?:'(?:required|nullable|sometimes|present|accepted|array|boolean|date|image|file|integer|numeric|string)\b|[\$]\w+ \? '|Rule::)/", (string) file_get_contents((string) $file), $m);
        $fields = [...$fields, ...$m[1]];
    }
    expect(count(array_unique($fields)))->toBeGreaterThan(80)
        ->and(array_values(array_unique(array_filter($fields, fn ($f) => ! isset($json["validation.attributes.$f"])))))->toBe([]);
})->with(['uz', 'uz_Cyrl', 'ru']);

it('shows the 404 page in the chosen language', function (string $url) {
    $this->withSession(['locale' => 'ru'])->get($url)->assertNotFound()
        ->assertInertia(fn ($p) => $p->component('Error')->where('status', 404)->where('locale', 'ru'));
})->with(['yo‘l yo‘q' => '/bunday-sahifa-yoq', 'model topilmadi' => '/ustalar/999999']);
