<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Bloklangan foydalanuvchining ochiq sessiyasi keyingi so‘rovdayoq yopiladi (FUNC-15). */
class RejectBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->blocked_at) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', __('auth.blocked'));
        }

        return $next($request);
    }
}
