<?php

use App\Models\AuditLog;
use App\Models\SmsCode;
use App\Models\User;
use App\Services\Auth\SmsCodeService;
use App\Services\Auth\SmsGate;
use App\Services\Captcha\TurnstileCaptcha;
use App\Services\Sms\BudgetedSmsSender;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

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

it('returns the guest to the page they came from, but only inside the site (UX-117)', function (string $from, string $to) {
    $this->get('/kirish?qaytish='.urlencode($from));
    $this->post('/kirish/sms', ['phone' => '998901234567']);
    $this->post('/kirish/tasdiq', ['phone' => '998901234567', 'code' => sentCode($this->sms)])->assertRedirect($to);
})->with([['/ustalar/5', '/ustalar/5'], ['//evil.uz', '/'], ['/\\evil.uz', '/'], ['https://evil.uz', '/']]);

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
    $failed = AuditLog::where('event', 'auth.code_failed')->get();
    expect($failed)->toHaveCount(6)->and($failed[0]->meta)->toBe(['phone_last4' => '4567']);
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

it('asks for a captcha only when code requests look suspicious (SEC-07)', function () {
    $ask = fn (string $phone, string $token = '') => $this->post('/kirish/sms', ['phone' => $phone, 'captcha' => $token]);
    Http::preventStrayRequests();

    // kalit yo‘q — hech qachon so‘ramaydi
    foreach (range(1, 4) as $i) {
        $ask("99890111000$i")->assertSessionHasNoErrors();
    }
    $this->get('/kirish')->assertInertia(fn ($p) => $p->where('captchaKey', null));
    expect($this->get('/kirish')->headers->get('Content-Security-Policy'))->not->toContain('cloudflare');

    config(['services.turnstile' => ['site_key' => 'site', 'secret' => 'maxfiy']]);
    Http::fake(['challenges.cloudflare.com/*' => fn ($r) => Http::response(['success' => $r['response'] === 'odam', 'error-codes' => []])]);
    foreach (range(1, SmsGate::PER_IP_HOUR) as $i) {
        $ask("99890222000$i")->assertSessionHasNoErrors();
    }
    Http::assertNothingSent();
    $sent = count($this->sms->sent);
    $ask('998902220009')->assertSessionHasErrors('captcha');
    $ask('998902220009', 'robot')->assertSessionHasErrors('captcha');
    expect($this->sms->sent)->toHaveCount($sent);
    $ask('998902220009', 'odam')->assertSessionHasNoErrors();
    expect($this->sms->sent)->toHaveCount($sent + 1);
    Http::assertSent(fn ($r) => $r['secret'] === 'maxfiy' && ! isset($r['remoteip'])); // IP uchinchi tomonga ketmaydi
    $page = $this->get('/kirish')->assertInertia(fn ($p) => $p->where('captchaKey', 'site'));
    expect($page->headers->get('Content-Security-Policy'))->toContain("frame-src 'self' https://challenges.cloudflare.com");

    // ko‘p IP dan hujum: yangi IP ham CAPTCHA oladi
    RateLimiter::increment('sms-gate', 600, SmsGate::TOTAL_10_MIN);
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
    $ask('998903330001')->assertSessionHasErrors('captcha');
});

it('keeps login open when the captcha service is down', function () {
    Http::fake(['*' => Http::response('', 503)]);
    expect((new TurnstileCaptcha('s'))->verify('x'))->toBeTrue()->and((new TurnstileCaptcha('s'))->verify(''))->toBeFalse();
});

it('stops notices, then new numbers, then every login code as the daily SMS budget runs out (SEC-07)', function () {
    config(['services.sms.daily_limit' => 10]);
    $this->app->forgetInstance(SmsSender::class);
    expect(app(SmsSender::class))->toBeInstanceOf(BudgetedSmsSender::class);
    $this->app->instance(SmsSender::class, $sms = new BudgetedSmsSender($this->sms, 10));
    Log::spy();
    User::factory()->create(['phone' => '998901112233']);

    foreach (range(1, 9) as $i) {
        $sms->send('998900000001', 'xabar');
    }
    expect($this->sms->sent)->toHaveCount(8); // 80%: to‘qqizinchi bildirishnoma ketmadi

    $this->post('/kirish/sms', ['phone' => '998900000002'])->assertSessionHasNoErrors();
    $this->post('/kirish/sms', ['phone' => '998900000003'])->assertSessionHasErrors('phone'); // 90%: yangi raqam
    expect(SmsCode::where('phone', '998900000003')->exists())->toBeFalse();
    $this->post('/kirish/sms', ['phone' => '998901112233'])->assertSessionHasNoErrors();
    $this->travel(2)->minutes();
    $this->post('/kirish/sms', ['phone' => '998901112233'])->assertSessionHasErrors('phone'); // 100%
    expect($this->sms->sent)->toHaveCount(10);
    Log::shouldHaveReceived('critical')->twice();

    $this->travel(1)->days();
    $this->post('/kirish/sms', ['phone' => '998901112233'])->assertSessionHasNoErrors();
    expect($this->sms->sent)->toHaveCount(11);
});

it('does not issue a remember cookie to staff', function () {
    $mod = User::factory()->create(['phone' => '998901112233']);
    $mod->assignRole('moderator');
    $this->post('/kirish/sms', ['phone' => '998901112233']);
    $res = $this->post('/kirish/tasdiq', ['phone' => '998901112233', 'code' => sentCode($this->sms)]);
    expect(collect($res->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), 'remember_web')))->toBeFalse()
        ->and($mod->refresh()->remember_token)->toBeNull();
});

it('logs a remembered buyer back in after the session expires, but not once they become staff', function () {
    $this->post('/kirish/sms', ['phone' => '998901234567']);
    $res = $this->post('/kirish/tasdiq', ['phone' => '998901234567', 'code' => sentCode($this->sms)]);
    $cookie = collect($res->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web'));
    $user = User::firstWhere('phone', '998901234567');
    // Sessiya tugagan: faqat eslab qolish cookie’si qoladi
    $visit = function () use ($cookie) {
        session()->flush();
        $this->app['auth']->forgetGuards();

        return $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get('/hisob');
    };
    $visit()->assertOk();
    $this->assertAuthenticatedAs($user);

    $this->artisan('user:grant-role', ['phone' => '998901234567', 'role' => 'moderator'])->assertSuccessful();
    $visit()->assertRedirect('/kirish');
    $this->assertGuest();
});
