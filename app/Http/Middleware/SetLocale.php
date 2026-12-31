<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public const LOCALES = ['uz', 'uz_Cyrl', 'ru'];

    /** Qidiruv tizimi uchun til havolasi: ?til=ru, ?til=uz-Cyrl (COMP-03). Asosiy manzil — lotincha o‘zbekcha. */
    public const QUERY = 'til';

    /** @return array<string, string> hreflang => manzil */
    public static function alternates(string $url): array
    {
        return ['uz' => $url, 'uz-Cyrl' => "$url?".self::QUERY.'=uz-Cyrl', 'ru' => "$url?".self::QUERY.'=ru', 'x-default' => $url];
    }

    public function handle(Request $request, Closure $next): Response
    {
        $asked = $request->query(self::QUERY);
        $asked = is_string($asked) ? str_replace('-', '_', $asked) : null;
        if ($request->isMethod('GET') && in_array($asked, self::LOCALES, true)) {
            $request->session()->put('locale', $asked); // keyingi sahifalar ham shu tilda ochilsin
        }
        $locale = $request->session()->get('locale') ?? $request->user()->locale ?? config('app.locale');
        app()->setLocale(in_array($locale, self::LOCALES, true) ? $locale : 'uz');

        return $next($request);
    }
}
