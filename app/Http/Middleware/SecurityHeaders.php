<?php

namespace App\Http\Middleware;

use App\Services\Auth\SmsGate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Asosiy xavfsizlik sarlavhalari va CSP (SEC-05). */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce(); // @vite teglariga o‘zi qo‘yadi
        $response = $next($request);
        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self)',
        ]);
        // Faqat HTML: PDF ko‘ruvchi CSP bilan ochilmasligi mumkin. Vite dev serveri va Laravel’ning lokal xato sahifasi boshqa manbadan skript oladi
        if (str_starts_with((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')
            && ! Vite::isRunningHot() && ! ($response->getStatusCode() === 500 && config('app.debug'))) {
            $captcha = SmsGate::enabled() ? ' https://challenges.cloudflare.com' : '';
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-$nonce'$captcha",
                "frame-src 'self'$captcha",
                "style-src 'self' 'unsafe-inline'", // Vue :style va Inertia progress chizig‘i
                "img-src 'self' data: blob: ".config('app.url'), // rasm manzillari APP_URL dan yasaladi
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
            ]));
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
