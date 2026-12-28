<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => \App\Http\Middleware\EnsureRole::class, 'nostore' => \App\Http\Middleware\NoStore::class]);
        // Sesi dan kuki "ingat saya" tamat apabila kata laluan akaun itu ditukar atau ditetapkan semula
        $middleware->authenticateSessions();
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('anak', 'anak/*') ? route('kids.entry') : route('login'));
        $middleware->redirectUsersTo(fn () => \App\Support\Ctx::home());
        // Peranti keluarga: kuki kod keluarga tidak perlu disulitkan
        $middleware->encryptCookies(except: ['ghiras_family']);
        // Raspberry Pi / proksi tempatan: percayai pengepala X-Forwarded-* dan kekalkan hos:port pelayar
        $middleware->trustProxies(at: '*');
        $middleware->append(\App\Http\Middleware\RelativeRedirects::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['pin', 'pin_confirmation', 'current_pin', 'secret']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
