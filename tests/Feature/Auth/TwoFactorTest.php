<?php

use App\Domain\Orders\OrderService;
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

    $this->post('/2fa', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/2fa', ['code' => Totp::code($secret, Totp::step())])->assertRedirect('/admin');
    expect($this->mod->refresh()->totp_confirmed_at)->not->toBeNull()->and($this->mod->totp_secret)->toBe($secret);
    $this->get('/admin/tekshirish')->assertOk();

    // Yangi sessiya: sozlash emas, kod so‘raladi; shu qadamning kodi qayta ishlatilmaydi
    $this->flushSession();
    $this->actingAs($this->mod)->get('/admin/tekshirish')->assertRedirect(route('2fa'));
    $this->post('/2fa', ['code' => Totp::code($secret, Totp::step())])->assertSessionHasErrors('code');
    $this->post('/2fa', ['code' => Totp::code($secret, Totp::step() + 1)])->assertRedirect('/admin/tekshirish'); // kirishdan oldingi manzilga qaytadi
});

it('resets 2FA from the console', function () {
    $this->mod->forceFill(['totp_secret' => Totp::secret(), 'totp_confirmed_at' => now()])->save();
    $this->artisan('user:reset-2fa', ['phone' => '998901112233'])->assertSuccessful();
    expect($this->mod->refresh()->totp_confirmed_at)->toBeNull()->and($this->mod->totp_secret)->toBeNull();
});

it('does not treat staff as moderator on order pages until 2FA passes (NEW-001)', function () {
    $offer = Offer::where('status', 'sent')->firstOrFail();
    $order = app(OrderService::class)->select($offer, $offer->request->buyer);

    $this->actingAs($this->mod)->get(route('orders.show', $order))->assertNotFound();

    $this->withSession(['2fa_ok' => true])->get(route('orders.show', $order))->assertOk();
});
