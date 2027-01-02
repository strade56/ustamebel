<?php

namespace App\Http\Middleware;

use App\Models\Dispute;
use App\Models\Order;
use App\Models\Payout;
use App\Models\Refund;
use App\Models\Seller;
use App\Models\SellerCertificate;
use App\Models\SellerReport;
use App\Models\ServiceRequest;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Auth\SmsGate;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'locale' => app()->getLocale(),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'initials' => $user->initials(),
                    'roles' => $user->getRoleNames(),
                ] : null,
            ],
            'captchaKey' => $user === null && SmsGate::enabled() ? config('services.turnstile.site_key') : null,
            'needsConsent' => $user !== null && $user->consent_version !== User::CONSENT_VERSION,
            'unread' => fn () => $user?->notices()->whereNull('read_at')->count() ?? 0,
            // Sotuvchi kabineti yon paneli uchun (faqat sotuvchida)
            'seller' => fn () => $user?->seller ? $this->seller($user->seller) : null,
            // Admin yon paneli hisoblagichlari (faqat moderator/admin)
            'admin' => fn () => $user?->hasAnyRole(['moderator', 'admin']) ? [
                'counts' => [
                    'verification' => Seller::where('status', 'pending')->count(),
                    'disputes' => Dispute::needsStaff()->count(),
                    'reports' => SellerReport::where('status', 'open')->count(),
                    'refunds' => Refund::needsStaff()->count(),
                    'support' => SupportTicket::where('status', 'open')->count(),
                    'payouts' => Payout::needsStaff()->count() + Seller::awaitingPayoutReview()->count(),
                    'certificates' => SellerCertificate::where('status', 'pending')->count(),
                ],
            ] : null,
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function seller(Seller $seller): array
    {
        return [
            'name' => $seller->brand_name,
            'plan' => $seller->plan()->code,
            'verified' => $seller->isVerified(),
            'telegram' => $seller->user->telegram_chat_id !== null,
            'counts' => [
                'requests' => ServiceRequest::matching($seller)->where('status', 'open')->where('closes_at', '>', now())->count(),
                'orders' => Order::where('seller_id', $seller->id)->whereNotIn('status', ['closed', 'cancelled'])->count(),
            ],
        ];
    }
}
