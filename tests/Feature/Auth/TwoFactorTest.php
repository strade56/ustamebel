<?php

use App\Domain\Orders\OrderService;
use App\Models\AuditLog;
use App\Models\Offer;
use App\Models\User;
use App\Support\Totp;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config(['auth.staff_2fa' => true]);
    $this->mod = User::firstWhere('phone', '998901112233');
});

it('matches the RFC 6238 test vector', function () {
    expect(Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', Totp::step(59)))->toBe('287082')
        ->and(Totp::verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '287082', 59))->toBe(1)
        ->and(Totp::verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '000000', 59))->toBeNull();
});

it('sends staff to 2FA before the admin area, and lets ordinary users alone', function () {
    $this->actingAs($this->mod)->get('/admin/tekshirish')->assertRedirect(route('2fa'));
    $this->actingAs(User::firstWhere('phone', '998934562108'))->get('/2fa')->assertForbidden();
});

it('enrols TOTP on first use, then asks for a fresh code each session and rejects replays', function () {
    $this->actingAs($this->mod)->get('/2fa')->assertOk();
    $secret = session('totp_pending');
    expect($secret)->toBeString();

    // Birinchi ulash: SMS’dan tashqari admin bergan bir martalik kod ham kerak (NEW-003)
    $setup = $this->mod->issueTotpSetupCode();
    $totp = Totp::code($secret, Totp::step());
    $this->post('/2fa', ['code' => '000000', 'setup_code' => $setup])->assertSessionHasErrors('code');
    $this->post('/2fa', ['code' => $totp, 'setup_code' => $setup])->assertRedirect('/admin');
    expect($this->mod->refresh()->totp_setup_code)->toBeNull();
    expect($this->mod->refresh()->totp_confirmed_at)->not->toBeNull()->and($this->mod->totp_secret)->toBe($secret);
    $this->get('/admin/tekshirish')->assertOk();

    // Yangi sessiya: sozlash emas, kod so‘raladi; shu qadamning kodi qayta ishlatilmaydi
    $this->flushSession();
    $this->actingAs($this->mod)->get('/admin/tekshirish')->assertRedirect(route('2fa'));
    $this->post('/2fa', ['code' => $totp])->assertSessionHasErrors('code');
    $this->post('/2fa', ['code' => Totp::code($secret, Totp::step() + 1)])->assertRedirect('/admin/tekshirish'); // kirishdan oldingi manzilga qaytadi
});

it('refuses a missing, wrong or expired setup code', function () {
    $setup = $this->mod->issueTotpSetupCode();
    $this->actingAs($this->mod)->get('/2fa')->assertOk();
    $try = fn (?string $code) => $this->post('/2fa', ['code' => Totp::code(session('totp_pending'), Totp::step()), 'setup_code' => $code])->assertSessionHasErrors('setup_code');

    $try(null);
    $try($setup === '00000000' ? '11111111' : '00000000');
    $this->travel(4)->days();
    $try($setup);
    expect($this->mod->refresh()->totp_confirmed_at)->toBeNull()
        ->and(AuditLog::where('event', 'auth.2fa_failed')->where('actor_id', $this->mod->id)->count())->toBe(2); // bo‘sh kod urinish emas
});

it('resets 2FA from the console', function () {
    $this->mod->forceFill(['totp_secret' => Totp::secret(), 'totp_confirmed_at' => now()])->save();
    $this->artisan('user:reset-2fa', ['phone' => '998901112233'])->assertSuccessful();
    expect($this->mod->refresh()->totp_confirmed_at)->toBeNull()->and($this->mod->totp_secret)->toBeNull()->and($this->mod->totp_setup_code)->not->toBeNull();
});

it('does not treat staff as moderator on order pages until 2FA passes (NEW-001)', function () {
    $offer = Offer::where('status', 'sent')->firstOrFail();
    $order = app(OrderService::class)->select($offer, $offer->request->buyer);

    $this->actingAs($this->mod)->get(route('orders.show', $order))->assertNotFound();

    $this->withSession(['2fa_ok' => true])->get(route('orders.show', $order))->assertOk();
});
