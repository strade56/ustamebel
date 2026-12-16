<?php

use App\Models\AuditLog;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Plan;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\User;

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
