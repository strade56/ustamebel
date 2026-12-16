<?php

use App\Http\Controllers\Auth\PhoneLoginController;
use App\Http\Controllers\CalculatorController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\Seller\FeedController;
use App\Http\Controllers\Seller\OfferController;
use App\Http\Controllers\Seller\ProfileController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\TelegramController;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', HomeController::class)->name('home');

Route::get('/kalkulyator/{type?}', [CalculatorController::class, 'show'])->name('calculator');
Route::post('/narx-hisobi', [CalculatorController::class, 'store'])->middleware('throttle:30,1')->name('estimates.store');
Route::get('/sorov/yangi', [ServiceRequestController::class, 'create'])->name('requests.create');
Route::post('/sorov', [ServiceRequestController::class, 'store'])->middleware('throttle:sms-verify')->name('requests.store');
Route::get('/sorov/{serviceRequest}/takliflar', [ServiceRequestController::class, 'offers'])->middleware('auth')->name('requests.offers');
Route::middleware('auth')->group(function () {
    Route::post('/takliflar/{offer}/tanlash', [OrderController::class, 'select'])->middleware('throttle:10,1')->name('offers.select');
    Route::get('/buyurtma/{order}', [OrderController::class, 'show'])->name('orders.show');
});

// Sotuvchi kabineti
Route::middleware(['auth', 'role:seller'])->prefix('usta')->name('seller.')->group(function () {
    Route::get('/sorovlar', [FeedController::class, 'index'])->name('feed');
    Route::get('/sorovlar/{serviceRequest}/taklif', [OfferController::class, 'create'])->name('offers.create');
    Route::post('/sorovlar/{serviceRequest}/taklif', [OfferController::class, 'store'])->middleware('throttle:20,1')->name('offers.store');
    Route::get('/profil', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profil/hududlar', [ProfileController::class, 'areas'])->name('profile.areas');
    Route::post('/profil/hujjatlar/{type}', [ProfileController::class, 'document'])->middleware('throttle:20,1')->name('profile.document');
    Route::post('/portfolio', [ProfileController::class, 'portfolioStore'])->middleware('throttle:30,1')->name('portfolio.store');
    Route::delete('/portfolio/{item}', [ProfileController::class, 'portfolioDestroy'])->name('portfolio.destroy');
    Route::get('/telegram/ulash', [TelegramController::class, 'connect'])->name('telegram');
});

Route::post('/webhooks/telegram', [TelegramController::class, 'webhook'])->middleware('throttle:120,1')->name('webhooks.telegram');

Route::post('/til/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, SetLocale::LOCALES, true), 404);
    $request->session()->put('locale', $locale);
    $request->user()?->update(['locale' => $locale]);

    return back();
})->name('locale');

Route::middleware('guest')->group(function () {
    Route::get('/kirish', [PhoneLoginController::class, 'create'])->name('login');
    Route::post('/kirish/sms', [PhoneLoginController::class, 'sendCode'])->middleware('throttle:sms')->name('login.sms');
    Route::post('/kirish/tasdiq', [PhoneLoginController::class, 'verify'])->middleware('throttle:sms-verify')->name('login.verify');
});
Route::post('/chiqish', [PhoneLoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Komponentlar galereyasi — faqat lokal va staging
if (! app()->isProduction()) {
    Route::get('/ui', fn () => Inertia::render('Ui'))->name('ui');
}
