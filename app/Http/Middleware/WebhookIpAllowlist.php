<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Provayder webhooki uchun IP ro‘yxati (SEC-17). Ro‘yxat `payments.<provayder>.allowed_ips` (vergul bilan, CIDR mumkin);
 * bo‘sh bo‘lsa tekshirilmaydi — imzo/Basic auth asosiy himoya bo‘lib qoladi. IP lar provayderning rasmiy hujjatidan olinadi.
 */
class WebhookIpAllowlist
{
    public function handle(Request $request, Closure $next, string $provider): Response
    {
        $allowed = array_filter(array_map('trim', explode(',', (string) config("payments.$provider.allowed_ips"))));

        if ($allowed && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            abort(403);
        }

        return $next($request);
    }
}
