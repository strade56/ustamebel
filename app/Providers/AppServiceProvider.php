<?php

namespace App\Providers;

use App\Console\Commands\SystemCheck;
use App\Domain\Orders\CuttingMapExporter;
use App\Domain\Orders\StubCuttingMapExporter;
use App\Domain\Payouts\FakePayoutProvider;
use App\Domain\Payouts\ManualPayoutProvider;
use App\Domain\Payouts\PayoutProvider;
use App\Domain\Refunds\FakeRefundProvider;
use App\Domain\Refunds\RefundProvider;
use App\Domain\Refunds\RoutingRefundProvider;
use App\Services\Auth\SmsGate;
use App\Services\Captcha\Captcha;
use App\Services\Captcha\TurnstileCaptcha;
use App\Services\Sms\BudgetedSmsSender;
use App\Services\Sms\EskizSmsSender;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Telegram\BotApiTelegramNotifier;
use App\Services\Telegram\LogTelegramNotifier;
use App\Services\Telegram\TelegramNotifier;
use App\Support\Phone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SmsSender::class, fn () => new BudgetedSmsSender(match (config('services.sms.driver')) {
            'eskiz' => new EskizSmsSender(
                (string) config('services.eskiz.email'),
                (string) config('services.eskiz.password'),
                (string) config('services.eskiz.from'),
            ),
            default => new LogSmsSender,
        }, (int) config('services.sms.daily_limit')));
        $this->app->bind(Captcha::class, fn () => new TurnstileCaptcha((string) config('services.turnstile.secret')));
        $this->app->singleton(TelegramNotifier::class, fn () => config('services.telegram.driver') === 'bot'
            ? new BotApiTelegramNotifier((string) config('services.telegram.token'))
            : new LogTelegramNotifier);
        // Prodda soxta provayder ishlatilmaydi: onlayn kanal ulanmaguncha pulni xodim bank orqali o‘tkazadi
        $this->app->bind(PayoutProvider::class, fn () => $this->app->isProduction() || ! config('payments.sandbox') ? new ManualPayoutProvider : new FakePayoutProvider);
        $this->app->bind(RefundProvider::class, fn () => config('payments.sandbox') ? new FakeRefundProvider : new RoutingRefundProvider);
        $this->app->bind(CuttingMapExporter::class, StubCuttingMapExporter::class);
    }

    public function boot(): void
    {
        // Lokalda xato; prodda sahifani buzmaymiz, faqat logga yozamiz (N+1 ko‘rinsin, ARCH-17)
        Model::preventLazyLoading();
        Model::preventSilentlyDiscardingAttributes(); // yopiq maydonga yozish jimgina yo‘qolmasin (SEC-19)
        if ($this->app->isProduction()) {
            Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => logger()->warning('Lazy loading', ['model' => $model::class, 'relation' => $relation]));
        }

        // Prodda xavfli sozlamalar bilan ishga tushmaymiz (SEC-04, SEC-13): soxta to‘lov va OTP'ni logga yozish
        if ($this->app->isProduction() && ! $this->app->runningInConsole()) {
            throw_if(config('payments.sandbox'), \RuntimeException::class, 'Prodda PAYMENTS_SANDBOX o‘chiq bo‘lishi shart.');
            throw_if(config('services.sms.driver') !== 'eskiz', \RuntimeException::class, 'Prodda SMS_DRIVER=eskiz bo‘lishi shart (OTP logga yozilmasin).');
            throw_if(config('app.debug'), \RuntimeException::class, 'Prodda APP_DEBUG=false bo‘lishi shart.');
            throw_unless(config('session.secure'), \RuntimeException::class, 'Prodda SESSION_SECURE_COOKIE=true bo‘lishi shart.');
        }

        // `/up`: baza javob beradimi va rejalashtiruvchi tirikmi (ARCH-21); birinchi ishga tushishda belgi hali yo‘q
        Event::listen(DiagnosingHealth::class, function () {
            DB::select('select 1');
            $beat = Cache::get(SystemCheck::HEARTBEAT);
            throw_if($beat && $beat < now()->subMinutes(20)->timestamp, \RuntimeException::class, 'Rejalashtiruvchi (scheduler) to‘xtagan.');
        });

        // SMS: bir raqamga soatiga 5 ta, bir IP dan soatiga 20 ta
        RateLimiter::for('sms', fn (Request $r) => array_filter([
            Limit::perHour(5)->by('sms:'.(Phone::normalize($r->input('phone')) ?? 'x')),
            Limit::perHour(20)->by('sms-ip:'.$r->ip()),
            // Taqsimlangan IP bilan SMS byudjetini yoqib yuborishdan himoya (SEC-07). CAPTCHA yoqilgan bo‘lsa umumiy chegarani SmsGate tekshiradi: hujum paytida odamlar kira oladi
            SmsGate::enabled() ? null : Limit::perMinute(60)->by('sms-global'),
        ]));
        // Tasdiqlash: IP bo‘yicha va (bo‘lsa) telefon bo‘yicha — botnet bitta raqamni ko‘p IP dan terib bo‘lmasin
        RateLimiter::for('sms-verify', fn (Request $r) => array_filter([
            Limit::perMinute(10)->by('smsv:'.$r->ip()),
            ($phone = Phone::normalize((string) ($r->input('phone') ?: $r->session()->get('sms_phone')))) ? Limit::perHour(30)->by('smsv-phone:'.$phone) : null,
        ]));
    }
}
