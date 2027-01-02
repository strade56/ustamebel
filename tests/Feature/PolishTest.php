<?php

use App\Models\AuditLog;
use App\Models\SmsCode;
use App\Providers\AppServiceProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Validator;

function ptLang(string $l): array
{
    return json_decode(file_get_contents(base_path("lang/$l.json")), true, 512, JSON_THROW_ON_ERROR);
}

/** @return list<string> statik tarjima kalitlari: JS dagi trans('…') va PHP dagi __('…') */
function ptUsedKeys(): array
{
    $keys = [];
    $scan = function (string $dir, string $ext, string $re) use (&$keys) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() === $ext || ($ext === 'php' && str_ends_with($f->getFilename(), '.blade.php'))) {
                preg_match_all($re, file_get_contents($f->getPathname()), $m);
                array_push($keys, ...$m[1]);
            }
        }
    };
    $scan('resources/js', 'vue', "/\\btrans\\(\\s*'([a-z0-9_.]+)'/");
    $scan('resources/js', 'ts', "/\\btrans\\(\\s*'([a-z0-9_.]+)'/");
    $scan('app', 'php', "/\\b__\\(\\s*'([a-z0-9_]+\\.[a-z0-9_.]+)'/");

    return array_values(array_unique($keys));
}

it('keeps uz, ru and uz_Cyrl translations in sync', function () {
    $uz = array_keys(ptLang('uz'));
    foreach (['ru', 'uz_Cyrl'] as $l) {
        $other = array_keys(ptLang($l));
        expect(array_values(array_diff($uz, $other)))->toBe([], "$l da yetishmaydi")
            ->and(array_values(array_diff($other, $uz)))->toBe([], "$l da ortiqcha");
    }
});

it('has a uz translation for every statically used key', function () {
    $missing = array_values(array_filter(ptUsedKeys(), fn ($k) => ! str_ends_with($k, '.') && ! array_key_exists($k, ptLang('uz'))));
    expect($missing)->toBe([]);
});

it('translates every validation rule type in use, no raw validation.* keys (QA2-003)', function (string $locale) {
    app()->setLocale($locale);
    $cases = [
        ['min:5', 3, 'integer'], ['min:5', 'ab', 'string'], ['min:2', [1], 'array'], ['max:5', 9, 'numeric'], ['max:5', 'abcdefg', 'string'],
        ['between:3,5', 'a', 'string'], ['between:3,5', 9, 'integer'], ['between:2,3', [1], 'array'], ['size:5', 'ab', 'string'], ['size:5', 9, 'integer'],
        ['gte:5', 3, 'numeric'], ['string', 5, null], ['url', 'x', null], ['date', 'x', null], ['date_format:Y-m-d', 'x', null], ['after:2999-01-01', '2000-01-01', 'date'],
        ['before_or_equal:2000-01-01', '2999-01-01', 'date'], ['regex:/^a$/', 'b', null], ['accepted', 'no', null], ['boolean', 'x', null], ['confirmed', 'x', null],
        ['required_if:k,1', null, null], ['present', null, null],
    ];
    foreach ($cases as [$rule, $value, $type]) {
        $rules = array_filter([$type, $rule]);
        $data = $rule === 'present' ? ['k' => 1] : ['f' => $value, 'k' => 1];
        $v = Validator::make($data, ['f' => $rules, 'f_confirmation' => []]);
        $msg = implode(' ', $v->errors()->get('f'));
        expect($msg)->not->toBe('')->and($msg)->not->toContain('validation.');
    }
})->with(['uz', 'ru', 'uz_Cyrl']);

it('keeps placeholders identical across languages', function () {
    $uz = ptLang('uz');
    foreach (['ru', 'uz_Cyrl'] as $l) {
        foreach (ptLang($l) as $k => $v) {
            preg_match_all('/:[a-z_]+/', $uz[$k] ?? '', $a);
            preg_match_all('/:[a-z_]+/', $v, $b);
            expect(collect($b[0])->sort()->values()->all())->toBe(collect($a[0])->sort()->values()->all(), "$l: $k");
        }
    }
});

it('throttles every mutating web route except an explicit allowlist', function () {
    $allowed = ['chiqish', 'storage/{path}'];
    $bare = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($r) => array_diff($r->methods(), ['GET', 'HEAD']) !== [])
        ->reject(fn ($r) => in_array($r->uri(), $allowed, true))
        ->reject(fn ($r) => collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_contains($m, 'throttle')))
        ->map(fn ($r) => $r->uri())->values()->all();
    expect($bare)->toBe([]);
});

it('limits every uploaded file rule with a max size', function () {
    $bad = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Http/Controllers'), FilesystemIterator::SKIP_DOTS)) as $f) {
        foreach (file($f->getPathname()) as $i => $line) {
            if (preg_match("/[\[,]\s*'(image|file)'\s*[,\]]/", $line) && ! str_contains($line, "'max:")) {
                $bad[] = $f->getFilename().':'.($i + 1);
            }
        }
    }
    expect($bad)->toBe([]);
});

it('renders friendly error pages and keeps audit_log append-only', function () {
    $this->get('/yoq-sahifa')->assertNotFound()->assertInertia(fn ($p) => $p->component('Error')->where('status', 404));
    $this->seed(DatabaseSeeder::class);
    $log = AuditLog::record('test.event');
    expect(fn () => $log->update(['event' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('keeps the generated Cyrillic file clean: no stray apostrophes or mixed-script words', function () {
    foreach (ptLang('uz_Cyrl') as $k => $v) {
        expect($v)->not->toMatch('/(?<!ICan)[‘’]/u', $k);
        foreach (preg_split('/[^\p{L}\p{N}]+/u', preg_replace('/:[a-z_]+/', '', $v)) as $w) {
            expect(preg_match('/[A-Za-z]/', $w) && preg_match('/\p{Cyrillic}/u', $w))->toBeFalse("$k: $w");
        }
    }
});

it('shows the offer with its edit date and the operator details once they are set (COMP-101)', function () {
    $this->get('/oferta')->assertInertia(fn ($p) => $p->where('updated', '2-yanvar, 2027')->where('operator', []));
    config(['app.operator' => ['name' => '«QA» MChJ', 'stir' => '312345678', 'address' => null, 'email' => null]]);
    $this->get('/oferta')->assertInertia(fn ($p) => $p->where('operator', ['name' => '«QA» MChJ', 'stir' => '312345678']));
});

it('sends security headers on every page', function () {
    $this->get('/')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Referrer-Policy');
    $page = $this->get('/');
    preg_match("/'nonce-([^']+)'/", (string) $page->headers->get('Content-Security-Policy'), $m);
    expect($m[1] ?? '')->not->toBe('')->and($page->headers->get('Content-Security-Policy'))->toContain("object-src 'none'");
});

it('prunes sms codes older than a day', function () {
    SmsCode::create(['phone' => '998901234567', 'code_hash' => 'x', 'expires_at' => now()->subDays(2)]);
    SmsCode::create(['phone' => '998901234568', 'code_hash' => 'x', 'expires_at' => now()->addMinutes(5)]);
    $this->artisan('sms:prune')->assertSuccessful();
    expect(SmsCode::count())->toBe(1);
});

it('requires staff 2FA everywhere except local and testing (SEC-02)', function (?string $env, bool $on) {
    $set = function (?string $v): void {
        unset($_SERVER['APP_ENV'], $_ENV['APP_ENV']);
        putenv($v === null ? 'APP_ENV' : "APP_ENV=$v");
        $v === null ?: $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $v;
    };
    $set($env);
    try {
        expect((require config_path('auth.php'))['staff_2fa'])->toBe($on);
    } finally {
        $set('testing');
    }
})->with([['local', false], ['testing', false], ['staging', true], ['production', true], [null, true]]);

it('refuses to serve production with debug on or an insecure session cookie (SEC-12)', function (string $key, bool $value) {
    config(['payments.sandbox' => false, 'services.sms.driver' => 'eskiz', 'app.debug' => false, 'session.secure' => true]);
    app()->detectEnvironment(fn () => 'production');
    (fn () => $this->isRunningInConsole = false)->call(app());
    $boot = fn () => (new AppServiceProvider(app()))->boot();
    expect($boot)->not->toThrow(RuntimeException::class);
    config([$key => $value]);
    expect($boot)->toThrow(RuntimeException::class);
})->with([['app.debug', true], ['session.secure', false]]);

it('ships installable app manifests with real icons', function (string $file) {
    $m = json_decode(file_get_contents(public_path($file)), true, 512, JSON_THROW_ON_ERROR);
    expect($m['start_url'])->toStartWith($m['scope']);
    $this->get($m['start_url'])->assertRedirect('/kirish'); // manzil mavjud, kirish so‘raladi
    foreach ($m['icons'] as $icon) {
        expect(public_path($icon['src']))->toBeFile();
        if ($icon['type'] === 'image/png') {
            [$w, $h] = getimagesize(public_path($icon['src']));
            expect("{$w}x{$h}")->toBe($icon['sizes']);
        }
    }
})->with(['usta.webmanifest', 'manifest.webmanifest']);
