<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\CertificateController as AdminCertificateController;
use App\Http\Controllers\Admin\DisputeController as AdminDisputeController;
use App\Http\Controllers\Admin\FinanceController as AdminFinanceController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PayoutController as AdminPayoutController;
use App\Http\Controllers\Admin\RefundController as AdminRefundController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\SupportController as AdminSupportController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VerificationController as AdminVerificationController;
use App\Http\Controllers\Auth\ConsentController;
use App\Http\Controllers\Auth\PhoneLoginController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\CalculatorController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DisputeController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MasterCompareController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\MasterFavoriteController;
use App\Http\Controllers\MasterProfileController;
use App\Http\Controllers\MasterQuestionController;
use App\Http\Controllers\MasterReportController;
use App\Http\Controllers\Measurer\TaskController as MeasurerTaskController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\Seller\CertificateController as SellerCertificateController;
use App\Http\Controllers\Seller\FeedController;
use App\Http\Controllers\Seller\FinanceController;
use App\Http\Controllers\Seller\OfferController;
use App\Http\Controllers\Seller\OnboardingController;
use App\Http\Controllers\Seller\OrderController as SellerOrderController;
use App\Http\Controllers\Seller\ProfileController;
use App\Http\Controllers\Seller\QuestionController as SellerQuestionController;
use App\Http\Controllers\Seller\ReportController as SellerReportController;
use App\Http\Controllers\Seller\ReviewReplyController as SellerReviewReplyController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TelegramController;
use App\Http\Controllers\WarrantyController;
use App\Http\Controllers\Webhooks\ClickController;
use App\Http\Controllers\Webhooks\PaymeController;
use App\Http\Middleware\ReadOnlySession;
use App\Http\Middleware\SetLocale;
use App\Models\Seller;
use App\Support\Dates;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Uri;
use Inertia\Inertia;

Route::get('/', HomeController::class)->name('home');
Route::get('/sitemap.xml', function () {
    $urls = collect([route('home'), route('masters.index'), route('calculator')])
        ->merge(Seller::where('status', 'verified')->pluck('id')->map(fn ($id) => route('masters.show', $id)));
    $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'
        .$urls->map(function (string $u) {
            $langs = collect(SetLocale::alternates($u));
            $links = $langs->map(fn ($href, $lang) => '<xhtml:link rel="alternate" hreflang="'.$lang.'" href="'.e($href).'"/>')->implode('');

            return $langs->unique()->map(fn ($href) => '<url><loc>'.e($href)."</loc>$links</url>")->implode('');
        })->implode('').'</urlset>';

    return response($xml, 200, ['Content-Type' => 'application/xml']);
})->name('sitemap');
Route::get('/ustalar', MasterController::class)->name('masters.index');
Route::get('/ustalar/solishtirish', MasterCompareController::class)->name('masters.compare');
Route::get('/ustalar/{seller}', MasterProfileController::class)->whereNumber('seller')->name('masters.show');
Route::get('/saralanganlar', [MasterFavoriteController::class, 'index'])->middleware('auth')->name('masters.favorites');
Route::post('/ustalar/{seller}/saralash', [MasterFavoriteController::class, 'toggle'])->whereNumber('seller')->middleware(['auth', 'throttle:60,1'])->name('masters.favorite');
Route::post('/ustalar/{seller}/shikoyat', MasterReportController::class)->whereNumber('seller')->middleware(['auth', 'throttle:5,1'])->name('masters.report');
Route::post('/ustalar/{seller}/savol', MasterQuestionController::class)->whereNumber('seller')->middleware(['auth', 'throttle:10,1'])->name('masters.question');
Route::get('/ustalar/{seller}/sertifikat/{certificate}', [MasterProfileController::class, 'certificateFile'])->whereNumber(['seller', 'certificate'])->middleware(['throttle:120,1', ReadOnlySession::class])->name('masters.certificate');
Route::get('/ustalar/{seller}/sharh-rasm/{media}', [MasterProfileController::class, 'reviewPhoto'])->whereNumber(['seller', 'media'])->middleware(['throttle:120,1', ReadOnlySession::class])->name('masters.review-photo');

Route::get('/oferta', fn () => Inertia::render('Legal/Offer', ['updated' => Dates::day(Carbon::parse(config('app.offer_updated')), year: true), 'operator' => array_filter(config('app.operator'))]))->name('offer');
Route::get('/yordam', [SupportController::class, 'show'])->name('support');
Route::post('/yordam', [SupportController::class, 'store'])->middleware('throttle:5,1,support')->name('support.store');
Route::get('/kalkulyator/{type?}', [CalculatorController::class, 'show'])->name('calculator');
Route::post('/narx-hisobi', [CalculatorController::class, 'store'])->middleware('throttle:30,1')->name('estimates.store');
Route::get('/sorov/yangi', [ServiceRequestController::class, 'create'])->name('requests.create');
Route::post('/sorov', [ServiceRequestController::class, 'store'])->middleware('throttle:sms-verify')->name('requests.store');
Route::post('/sorov/{serviceRequest}/yopish', [ServiceRequestController::class, 'close'])->middleware(['auth', 'throttle:20,1'])->name('requests.close');
Route::get('/sorov/{serviceRequest}/takliflar', [ServiceRequestController::class, 'offers'])->middleware('auth')->name('requests.offers');
Route::middleware('auth')->group(function () {
    Route::post('/sorov/{serviceRequest}/qayta-ochish', [ServiceRequestController::class, 'reopen'])->middleware('throttle:10,1')->name('requests.reopen');
    Route::get('/hisob', [AccountController::class, 'show'])->name('account');
    Route::post('/rozilik', [ConsentController::class, 'store'])->middleware('throttle:10,1')->name('consent');
    Route::get('/2fa', [TwoFactorController::class, 'show'])->name('2fa');
    Route::post('/2fa', [TwoFactorController::class, 'verify'])->middleware('throttle:5,1')->name('2fa.verify');
    Route::get('/usta-bolish', [OnboardingController::class, 'create'])->name('seller.onboarding');
    Route::post('/usta-bolish', [OnboardingController::class, 'store'])->middleware('throttle:5,1')->name('seller.onboarding.store');
    Route::put('/hisob', [AccountController::class, 'update'])->middleware('throttle:20,1')->name('account.update');
    Route::post('/hisob/ochirish', [AccountController::class, 'requestDeletion'])->middleware('throttle:5,1')->name('account.deletion');
    Route::get('/hisob/telegram', [TelegramController::class, 'connect'])->middleware('throttle:10,1')->name('account.telegram');
    Route::delete('/hisob/telegram', [AccountController::class, 'disconnectTelegram'])->middleware('throttle:10,1')->name('account.telegram.off');
    Route::post('/takliflar/{offer}/tanlash', [OrderController::class, 'select'])->middleware('throttle:10,1')->name('offers.select');
    Route::get('/buyurtmalarim', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/buyurtma/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/buyurtma/{order}/fayl/{media}', [OrderController::class, 'file'])->middleware(ReadOnlySession::class)->name('orders.file');
    Route::get('/buyurtma/{order}/chat', [ChatController::class, 'show'])->name('chat.show');
    Route::get('/buyurtma/{order}/chat/xabarlar', [ChatController::class, 'poll'])->middleware('throttle:120,1')->name('chat.poll');
    Route::post('/buyurtma/{order}/chat', [ChatController::class, 'store'])->middleware('throttle:30,1')->name('chat.store');
    Route::get('/buyurtma/{order}/smeta.pdf', [ChatController::class, 'estimatePdf'])->middleware(ReadOnlySession::class)->name('orders.estimate.pdf');
    Route::get('/buyurtma/{order}/sharh', [ReviewController::class, 'create'])->name('reviews.create');
    Route::post('/buyurtma/{order}/sharh', [ReviewController::class, 'store'])->middleware('throttle:10,1')->name('reviews.store');
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/buyurtma/{order}/smeta/tasdiq', [OrderController::class, 'approveEstimate'])->name('orders.estimate.approve');
        Route::post('/buyurtma/{order}/smeta/narx-qabul', [OrderController::class, 'acceptRevision'])->name('orders.revision.accept');
        Route::post('/buyurtma/{order}/smeta/narx-rad', [OrderController::class, 'declineRevision'])->name('orders.revision.decline');
        Route::post('/buyurtma/{order}/bekor', [OrderController::class, 'cancel'])->name('orders.cancel');
        Route::post('/buyurtma/{order}/bekor/taklif', [OrderController::class, 'proposeCancel'])->name('orders.cancel.propose');
        Route::post('/buyurtma/{order}/bekor/qabul', [OrderController::class, 'acceptCancel'])->name('orders.cancel.accept');
        Route::post('/buyurtma/{order}/bekor/rad', [OrderController::class, 'declineCancel'])->name('orders.cancel.decline');
        Route::post('/buyurtma/{order}/smeta/rad', [OrderController::class, 'rejectEstimate'])->name('orders.estimate.reject');
        Route::post('/buyurtma/{order}/bosqich/{stage:code}/tasdiq', [OrderController::class, 'confirmStage'])->scopeBindings()->name('orders.stage.confirm');
        Route::post('/buyurtma/{order}/tolov/{stage:code}', [PaymentController::class, 'start'])->scopeBindings()->name('payments.start');
        Route::post('/buyurtma/{order}/nizo', [DisputeController::class, 'store'])->name('disputes.store');
        Route::post('/buyurtma/{order}/kafolat', [WarrantyController::class, 'store'])->name('warranty.store');
        Route::post('/kafolat/{claim}/javob', [WarrantyController::class, 'answer'])->name('warranty.answer');
        Route::post('/kafolat/{claim}/hal', [WarrantyController::class, 'resolve'])->name('warranty.resolve');
        Route::post('/kafolat/{claim}/moderator', [WarrantyController::class, 'escalate'])->name('warranty.escalate');
        Route::post('/nizo/{dispute}/dalil', [DisputeController::class, 'evidence'])->name('disputes.evidence');
        Route::post('/nizo/{dispute}/shikoyat', [DisputeController::class, 'appeal'])->name('disputes.appeal');
        Route::post('/nizo/{dispute}/yopish', [DisputeController::class, 'withdraw'])->name('disputes.withdraw');
        Route::post('/tolov/sinov/{payment}', [PaymentController::class, 'sandboxComplete'])->name('payments.sandbox.complete');
    });
    Route::get('/buyurtma/{order}/tolov/{stage:code}', [PaymentController::class, 'show'])->scopeBindings()->name('payments.show');
    Route::get('/buyurtma/{order}/tolov-natija/{payment}', [PaymentController::class, 'returned'])->scopeBindings()->name('payments.return');
    Route::get('/buyurtma/{order}/nizo', [DisputeController::class, 'create'])->name('disputes.create');
    Route::get('/tolov/sinov/{payment}', [PaymentController::class, 'sandbox'])->name('payments.sandbox');
});

// Sotuvchi kabineti
Route::middleware(['auth', 'role:seller'])->prefix('usta')->name('seller.')->group(function () {
    Route::get('/sorovlar', [FeedController::class, 'index'])->name('feed');
    Route::get('/sorovlar/{serviceRequest}/taklif', [OfferController::class, 'create'])->name('offers.create');
    Route::post('/sorovlar/{serviceRequest}/taklif', [OfferController::class, 'store'])->middleware('throttle:20,1')->name('offers.store');
    Route::put('/takliflar/{offer}', [OfferController::class, 'update'])->middleware('throttle:20,1')->name('offers.update');
    Route::delete('/takliflar/{offer}', [OfferController::class, 'withdraw'])->middleware('throttle:20,1')->name('offers.withdraw');
    Route::get('/buyurtmalar', [SellerOrderController::class, 'index'])->name('orders');
    Route::post('/buyurtmalar/{order}/yopish', [SellerOrderController::class, 'submit'])->middleware('throttle:20,1')->name('orders.submit');
    Route::post('/buyurtmalar/{order}/smeta', [SellerOrderController::class, 'estimate'])->middleware('throttle:20,1')->name('orders.estimate');
    Route::post('/buyurtmalar/{order}/narx', [SellerOrderController::class, 'revise'])->middleware('throttle:20,1')->name('orders.revise');
    Route::post('/buyurtmalar/{order}/ican', [SellerOrderController::class, 'ican'])->middleware('throttle:20,1')->name('orders.ican');
    Route::get('/hisobotlar', [SellerReportController::class, 'show'])->name('reports');
    Route::get('/hisobotlar/eksport.csv', [SellerReportController::class, 'csv'])->middleware('throttle:10,1')->name('reports.csv');
    Route::get('/moliya', [FinanceController::class, 'show'])->name('finance');
    Route::put('/moliya/rekvizit', [FinanceController::class, 'account'])->middleware('throttle:10,1')->name('finance.account');
    Route::post('/moliya/yechish', [FinanceController::class, 'withdraw'])->middleware('throttle:10,1')->name('finance.withdraw');
    Route::post('/moliya/toldirish', [FinanceController::class, 'topup'])->middleware('throttle:10,1')->name('finance.topup');
    Route::put('/moliya/tarif', [FinanceController::class, 'plan'])->middleware('throttle:10,1')->name('finance.plan');
    Route::get('/profil', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profil', [ProfileController::class, 'update'])->middleware('throttle:30,1')->name('profile.update');
    Route::put('/profil/soatlar', [ProfileController::class, 'hours'])->middleware('throttle:30,1')->name('profile.hours');
    Route::put('/profil/muddat', [ProfileController::class, 'leadTime'])->middleware('throttle:30,1')->name('profile.lead');
    Route::put('/profil/kafolat', [ProfileController::class, 'warrantyTerms'])->middleware('throttle:30,1')->name('profile.warranty');
    Route::put('/profil/tarmoqlar', [ProfileController::class, 'social'])->middleware('throttle:30,1')->name('profile.social');
    Route::put('/profil/narxlar', [ProfileController::class, 'typePrices'])->middleware('throttle:30,1')->name('profile.prices');
    Route::put('/bildirishnomalar/sozlamalar', [ProfileController::class, 'notifySettings'])->middleware('throttle:30,1')->name('notices.settings');
    Route::post('/bildirishnomalar/oqildi', [ProfileController::class, 'noticesRead'])->middleware('throttle:60,1')->name('notices.read');
    Route::put('/profil/hududlar', [ProfileController::class, 'areas'])->middleware('throttle:30,1')->name('profile.areas');
    Route::post('/profil/hujjatlar/{type}', [ProfileController::class, 'document'])->middleware('throttle:20,1')->name('profile.document');
    Route::post('/portfolio', [ProfileController::class, 'portfolioStore'])->middleware('throttle:30,1')->name('portfolio.store');
    Route::delete('/portfolio/{item}', [ProfileController::class, 'portfolioDestroy'])->middleware('throttle:30,1')->name('portfolio.destroy');
    Route::post('/sertifikatlar', [SellerCertificateController::class, 'store'])->middleware('throttle:20,1')->name('certificates.store');
    Route::delete('/sertifikatlar/{certificate}', [SellerCertificateController::class, 'destroy'])->middleware('throttle:30,1')->name('certificates.destroy');
    Route::put('/sharhlar/{review}/javob', [SellerReviewReplyController::class, 'update'])->whereNumber('review')->middleware('throttle:60,1')->name('reviews.reply');
    Route::delete('/sharhlar/{review}/javob', [SellerReviewReplyController::class, 'destroy'])->whereNumber('review')->middleware('throttle:60,1')->name('reviews.reply.destroy');
    Route::put('/savollar/{question}', [SellerQuestionController::class, 'answer'])->middleware('throttle:60,1')->name('questions.answer');
    Route::delete('/savollar/{question}', [SellerQuestionController::class, 'destroy'])->middleware('throttle:60,1')->name('questions.destroy');
    Route::get('/telegram/ulash', [TelegramController::class, 'connect'])->name('telegram');
});

// O‘lchovchi PWA
Route::middleware(['auth', 'role:measurer'])->prefix('olchovchi')->name('measurer.')->group(function () {
    Route::get('/', [MeasurerTaskController::class, 'today'])->name('today');
    Route::get('/jadval', [MeasurerTaskController::class, 'schedule'])->name('schedule');
    Route::get('/dalolatnomalar', [MeasurerTaskController::class, 'reports'])->name('reports');
    Route::get('/profil', [MeasurerTaskController::class, 'profile'])->name('profile');
    Route::get('/buyurtma/{order}/dalolatnoma', [MeasurerTaskController::class, 'form'])->name('report');
    Route::post('/buyurtma/{order}/dalolatnoma', [MeasurerTaskController::class, 'submit'])->middleware('throttle:60,1')->name('report.submit');
});

// To‘lov provayderlari: CSRF’siz, imzo/Basic auth bilan (Webhooks\*)
Route::post('/webhooks/payme', PaymeController::class)->middleware(['webhook.ip:payme', 'throttle:600,1'])->name('webhooks.payme');
Route::post('/webhooks/click/prepare', [ClickController::class, 'prepare'])->middleware(['webhook.ip:click', 'throttle:600,1'])->name('webhooks.click.prepare');
Route::post('/webhooks/click/complete', [ClickController::class, 'complete'])->middleware(['webhook.ip:click', 'throttle:600,1'])->name('webhooks.click.complete');
Route::post('/webhooks/telegram', [TelegramController::class, 'webhook'])->middleware('throttle:120,1')->name('webhooks.telegram');

Route::post('/til/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, SetLocale::LOCALES, true), 404);
    $request->session()->put('locale', $locale);
    $request->user()?->update(['locale' => $locale]);

    return redirect((string) Uri::of(url()->previous())->withoutQuery(SetLocale::QUERY)); // aks holda ?til= tanlovni qaytarib yuboradi
})->middleware('throttle:30,1')->name('locale');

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

// Admin (moderator / admin)
Route::middleware(['auth', 'role:moderator|admin', 'staff2fa'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn () => to_route('admin.verification'))->name('home');
    Route::get('/tekshirish', [AdminVerificationController::class, 'index'])->name('verification');
    Route::post('/tekshirish/{seller}/tasdiq', [AdminVerificationController::class, 'approve'])->middleware('throttle:30,1')->name('verification.approve');
    Route::post('/tekshirish/{seller}/qoshimcha', [AdminVerificationController::class, 'info'])->middleware('throttle:30,1')->name('verification.info');
    Route::post('/tekshirish/{seller}/rad', [AdminVerificationController::class, 'reject'])->middleware('throttle:30,1')->name('verification.reject');
    Route::get('/hujjat/{media}', [AdminVerificationController::class, 'file'])->middleware(ReadOnlySession::class)->name('verification.file');
    Route::get('/nizolar', [AdminDisputeController::class, 'index'])->name('disputes');
    Route::post('/nizolar/{dispute}/qaror', [AdminDisputeController::class, 'resolve'])->middleware('throttle:30,1')->name('disputes.resolve');
    Route::post('/nizolar/{dispute}/uzaytirish', [AdminDisputeController::class, 'extend'])->middleware('throttle:30,1')->name('disputes.extend');
    Route::get('/buyurtmalar', [AdminOrderController::class, 'index'])->name('orders');
    Route::get('/buyurtmalar/{order}', [AdminOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
    Route::post('/buyurtmalar/{order}/olchovchi', [AdminOrderController::class, 'measurer'])->middleware('throttle:30,1')->name('orders.measurer');
    Route::post('/buyurtmalar/{order}/qayta-olchash', [AdminOrderController::class, 'remeasure'])->middleware('throttle:30,1')->name('orders.remeasure');
    Route::get('/foydalanuvchilar', [AdminUserController::class, 'index'])->name('users');
    Route::get('/foydalanuvchilar/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::post('/foydalanuvchilar/{user}/bloklash', [AdminUserController::class, 'block'])->middleware(['role:admin', 'throttle:30,1'])->name('users.block');
    Route::post('/foydalanuvchilar/{user}/ochish', [AdminUserController::class, 'unblock'])->middleware(['role:admin', 'throttle:30,1'])->name('users.unblock');
    Route::post('/ustalar/{seller}/toxtatish', [AdminUserController::class, 'suspend'])->middleware('throttle:30,1')->name('sellers.suspend');
    Route::post('/ustalar/{seller}/tiklash', [AdminUserController::class, 'restore'])->middleware('throttle:30,1')->name('sellers.restore');
    Route::get('/shikoyatlar', [AdminReportController::class, 'index'])->name('reports');
    Route::post('/shikoyatlar/{report}/korildi', [AdminReportController::class, 'review'])->middleware('throttle:60,1')->name('reports.review');
    Route::post('/shikoyatlar/{report}/sharh', [AdminReportController::class, 'toggleReview'])->middleware('throttle:60,1')->name('reports.toggle-review');
    Route::get('/murojaatlar', [AdminSupportController::class, 'index'])->name('support');
    Route::post('/murojaatlar/{ticket}', [AdminSupportController::class, 'reply'])->middleware('throttle:60,1')->name('support.reply');
    Route::post('/murojaatlar/{ticket}/anonim', [AdminSupportController::class, 'anonymize'])->middleware(['role:admin', 'throttle:10,1'])->name('support.anonymize');
    Route::get('/sertifikatlar', [AdminCertificateController::class, 'index'])->name('certificates');
    Route::get('/sertifikatlar/{certificate}/fayl', [AdminCertificateController::class, 'file'])->middleware(ReadOnlySession::class)->name('certificates.file');
    Route::post('/sertifikatlar/{certificate}', [AdminCertificateController::class, 'decide'])->middleware('throttle:60,1')->name('certificates.decide');
    Route::get('/qaytarishlar', [AdminRefundController::class, 'index'])->name('refunds');
    Route::post('/qaytarishlar/{refund}/qolda', [AdminRefundController::class, 'manual'])->middleware(['role:admin', 'throttle:30,1'])->name('refunds.manual');
    Route::post('/qaytarishlar/{refund}/qayta', [AdminRefundController::class, 'retry'])->middleware('throttle:30,1')->name('refunds.retry');
    Route::get('/yechishlar', [AdminPayoutController::class, 'index'])->name('payouts');
    Route::post('/yechishlar/rekvizit/{seller}', [AdminPayoutController::class, 'account'])->middleware(['role:admin', 'throttle:30,1'])->name('payouts.account');
    Route::post('/yechishlar/{payout}', [AdminPayoutController::class, 'decide'])->middleware(['role:admin', 'throttle:30,1'])->name('payouts.decide');
    Route::get('/moliya', [AdminFinanceController::class, 'index'])->middleware('role:admin')->name('finance');
    Route::get('/moliya/eksport.xlsx', [AdminFinanceController::class, 'export'])->middleware(['role:admin', 'throttle:10,1'])->name('finance.export');
    Route::get('/moliya/jurnal.xlsx', [AdminFinanceController::class, 'journal'])->middleware(['role:admin', 'throttle:10,1'])->name('finance.journal');
    Route::get('/sozlamalar', [AdminSettingsController::class, 'index'])->middleware('role:admin')->name('settings');
    Route::post('/sozlamalar', [AdminSettingsController::class, 'update'])->middleware(['role:admin', 'throttle:30,1'])->name('settings.update');
});

// Mos yo‘l topilmasa ham web middleware (sessiya, til) ishlaydi: 404 sahifasi tanlangan tilda chiqadi
Route::fallback(fn () => abort(404));
