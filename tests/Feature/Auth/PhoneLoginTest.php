<?php

use App\Models\AuditLog;
use App\Models\SmsCode;
use App\Models\User;
use App\Services\Auth\SmsCodeService;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->sms = new LogSmsSender;
    $this->app->instance(SmsSender::class, $this->sms);
});

it('shows the login page', function () {
    $this->get('/kirish')->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Login')->where('phone', null));
});

it('sends a code and logs a new buyer in', function () {
    $this->post('/kirish/sms', ['phone' => '+998 90 123 45 67'])->assertRedirect('/kirish');
    expect($this->sms->sent)->toHaveCount(1)
        ->and($this->sms->sent[0]['phone'])->toBe('998901234567');

    $this->get('/kirish')->assertInertia(fn ($p) => $p->where('phone', '998901234567')->where('resendIn', fn ($s) => $s > 50));

    $this->post('/kirish/tasdiq', ['phone' => '998901234567', 'code' => sentCode($this->sms)])->assertRedirect('/');

    $user = User::firstWhere('phone', '998901234567');
    $this->assertAuthenticatedAs($user);
    expect($user->hasRole('buyer'))->toBeTrue()
        ->and($user->phone_verified_at)->not->toBeNull()
        ->and(AuditLog::where('event', 'auth.login')->count())->toBe(1);
});

it('sends a seller to the cabinet after login (UX-103)', function () {
    $user = User::factory()->create(['phone' => '998901234567'])->assignRole('seller');
    $this->post('/kirish/sms', ['phone' => $user->phone]);
    $this->post('/kirish/tasdiq', ['phone' => $user->phone, 'code' => sentCode($this->sms)])->assertRedirect('/usta/sorovlar');
});

it('does not store the code in plain text', function () {
    $this->post('/kirish/sms', ['phone' => '+998901234567']);
    expect(SmsCode::first()->code_hash)->not->toBe(sentCode($this->sms));
});

it('rejects an invalid phone', function () {
    $this->post('/kirish/sms', ['phone' => '+7 900 123 45 67'])->assertSessionHasErrors('phone');
    expect($this->sms->sent)->toBeEmpty();
});

it('rejects a wrong code and locks after 5 attempts', function () {
    $this->post('/kirish/sms', ['phone' => '+998901234567']);
    $good = sentCode($this->sms);
    $bad = $good === '111111' ? '222222' : '111111';

    foreach (range(1, 5) as $_) {
        $this->post('/kirish/tasdiq', ['phone' => '998901234567', 'code' => $bad])->assertSessionHasErrors('code');
    }
    // 6-urinishda to‘g‘ri kod ham qabul qilinmaydi
    $this->post('/kirish/tasdiq', ['phone' => '998901234567', 'code' => $good])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('rejects an expired code', function () {
    $this->post('/kirish/sms', ['phone' => '+998901234567']);
    $this->travel(6)->minutes();
    $this->post('/kirish/tasdiq', ['phone' => '998901234567', 'code' => sentCode($this->sms)])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('does not resend within 60 seconds', function () {
    $this->post('/kirish/sms', ['phone' => '+998901234567']);
    $this->post('/kirish/sms', ['phone' => '+998901234567']);
    expect($this->sms->sent)->toHaveCount(1);

    $this->travel(61)->seconds();
    $this->post('/kirish/sms', ['phone' => '+998901234567']);
    expect($this->sms->sent)->toHaveCount(2);
});

it('rate limits sms requests per phone', function () {
    foreach (range(1, 5) as $_) {
        $this->post('/kirish/sms', ['phone' => '+998901234567'])->assertRedirect();
        $this->travel(61)->seconds();
    }
    $this->post('/kirish/sms', ['phone' => '+998901234567'])->assertTooManyRequests();
});

it('keeps the existing role of a returning user', function () {
    $seller = User::factory()->create(['phone' => '998901234567']);
    $seller->assignRole('seller');

    $this->post('/kirish/sms', ['phone' => '+998901234567']);
    $this->post('/kirish/tasdiq', ['phone' => '998901234567', 'code' => sentCode($this->sms)]);

    expect($seller->fresh()->getRoleNames()->all())->toBe(['seller']);
});

it('logs out', function () {
    $this->actingAs(User::factory()->create())->post('/chiqish')->assertRedirect('/')
        ->assertSessionHas('inertia.clear_history', true); // «Orqaga» eski sahifani ocholmaydi
    $this->assertGuest();
});

it('accepts a correct code only once', function () {
    $codes = app(SmsCodeService::class);
    $codes->send('998901234567');
    $code = sentCode($this->sms);

    expect($codes->verify('998901234567', $code))->toBeTrue()
        ->and($codes->verify('998901234567', $code))->toBeFalse()
        ->and(SmsCode::whereNotNull('used_at')->count())->toBe(1);
});

it('does not issue a remember cookie to staff', function () {
    $mod = User::factory()->create(['phone' => '998901112233']);
    $mod->assignRole('moderator');
    $this->post('/kirish/sms', ['phone' => '998901112233']);
    $res = $this->post('/kirish/tasdiq', ['phone' => '998901112233', 'code' => sentCode($this->sms)]);
    expect(collect($res->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), 'remember_web')))->toBeFalse()
        ->and($mod->refresh()->remember_token)->toBeNull();
});
