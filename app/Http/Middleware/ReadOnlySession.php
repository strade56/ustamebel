<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\NullSessionHandler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fayl va rasm so‘rovlari sessiyani saqlamaydi: aks holda forma yuborilayotganda
 * parallel yuklangan rasm bir martalik xabar va xatolarni o‘chirib yuboradi.
 */
class ReadOnlySession
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->session()->setHandler(new NullSessionHandler);

        return $next($request);
    }
}
