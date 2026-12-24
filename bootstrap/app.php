<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\Staff2fa;
use App\Http\Middleware\WebhookIpAllowlist;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\Inertia;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class, SetLocale::class, HandleInertiaRequests::class]);
        // Model topilmasa (404) ham til o‘rnatilgan bo‘lsin
        $middleware->prependToPriorityList(SubstituteBindings::class, SetLocale::class);
        $middleware->alias(['role' => RoleMiddleware::class, 'staff2fa' => Staff2fa::class, 'webhook.ip' => WebhookIpAllowlist::class]);
        // Proksi/load balancer ortida haqiqiy mijoz IP’si (throttle va audit_log uchun): TRUSTED_PROXIES="*" yoki "10.0.0.1,10.0.0.2"
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
        // Tashqi callback’lar imzo/maxfiy sarlavha bilan tekshiriladi, CSRF emas
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        $middleware->redirectGuestsTo('/kirish');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Xato sahifalari dizayn bo‘yicha (Inertia); 500 da debug rejimida Laravel o‘z sahifasi qoladi
        $exceptions->respond(function (SymfonyResponse $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            if ($request->expectsJson() || $request->is('webhooks/*', 'up')) {
                return $response;
            }
            if ($status === 419) {
                return back()->with('error', __('error.419.text'));
            }
            if (in_array($status, [403, 404, 429, 503], true) || ($status === 500 && ! config('app.debug'))) {
                return Inertia::render('Error', ['status' => $status, 'locale' => app()->getLocale()])->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
