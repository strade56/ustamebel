<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin/moderator SMS-OTP dan keyin TOTP (SEC-02). Sessiyada `2fa_ok` bo‘lmasa /2fa ga yo‘naltiradi. */
class Staff2fa
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('auth.staff_2fa') && ! $request->session()->get('2fa_ok')) {
            return redirect()->guest(route('2fa'));
        }

        return $next($request);
    }
}
