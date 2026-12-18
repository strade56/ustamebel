<?php

namespace App\Providers;

use App\Domain\Orders\CuttingMapExporter;
use App\Domain\Orders\StubCuttingMapExporter;
use App\Domain\Payouts\FakePayoutProvider;
use App\Domain\Payouts\PayoutProvider;
use App\Domain\Payouts\UnconfiguredPayoutProvider;
use App\Domain\Refunds\FakeRefundProvider;
use App\Domain\Refunds\RefundProvider;
use App\Domain\Refunds\UnconfiguredRefundProvider;
use App\Services\Sms\EskizSmsSender;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Telegram\BotApiTelegramNotifier;
use App\Services\Telegram\LogTelegramNotifier;
use App\Services\Telegram\TelegramNotifier;
use App\Support\Phone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SmsSender::class, fn () => match (config('services.sms.driver')) {
            'eskiz' => new EskizSmsSender(
                (string) config('services.eskiz.email'),
                (string) config('services.eskiz.password'),
                (string) config('services.eskiz.from'),
            ),
            default => new LogSmsSender,
        });
        $this->app->singleton(TelegramNotifier::class, fn () => config('services.telegram.driver') === 'bot'
            ? new BotApiTelegramNotifier((string) config('services.telegram.token'))
            : new LogTelegramNotifier);
        // Prodda soxta provayder ishlatilmaydi: haqiqiysi ulanmaguncha yechish xato bilan tugaydi va balans qaytadi
        $this->app->bind(PayoutProvider::class, fn () => $this->app->isProduction() ? new UnconfiguredPayoutProvider : new FakePayoutProvider);
        $this->app->bind(RefundProvider::class, fn () => $this->app->isProduction() ? new UnconfiguredRefundProvider : new FakeRefundProvider);
        $this->app->bind(CuttingMapExporter::class, StubCuttingMapExporter::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        // SMS: bir raqamga soatiga 5 ta, bir IP dan soatiga 20 ta
        RateLimiter::for('sms', fn (Request $r) => [
            Limit::perHour(5)->by('sms:'.(Phone::normalize($r->input('phone')) ?? 'x')),
            Limit::perHour(20)->by('sms-ip:'.$r->ip()),
        ]);
        // Tasdiqlash: IP bo‘yicha va (bo‘lsa) telefon bo‘yicha — botnet bitta raqamni ko‘p IP dan terib bo‘lmasin
        RateLimiter::for('sms-verify', fn (Request $r) => array_filter([
            Limit::perMinute(10)->by('smsv:'.$r->ip()),
            ($phone = Phone::normalize((string) ($r->input('phone') ?: $r->session()->get('sms_phone')))) ? Limit::perHour(30)->by('smsv-phone:'.$phone) : null,
        ]));
    }
}
