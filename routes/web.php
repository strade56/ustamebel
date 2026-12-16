<?php

use App\Http\Controllers\Auth\PhoneLoginController;
use App\Http\Controllers\CalculatorController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ServiceRequestController;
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
