<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public const LOCALES = ['uz', 'uz_Cyrl', 'ru'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale') ?? $request->user()->locale ?? config('app.locale');
        app()->setLocale(in_array($locale, self::LOCALES, true) ? $locale : 'uz');

        return $next($request);
    }
}
