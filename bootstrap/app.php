<?php

use App\Http\Middleware\EnsurePeran;
use App\Http\Middleware\EnsureStatusTutor;
use App\Http\Middleware\JalankanTugasTerjadwal;
use App\Http\Middleware\LepasPenahananKedaluwarsa;
use App\Http\Middleware\PastikanAkunAktif;
use App\Http\Middleware\PastikanModeQa;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'peran' => EnsurePeran::class,
            'status-tutor' => EnsureStatusTutor::class,
            'lepas-penahanan' => LepasPenahananKedaluwarsa::class,
            'mode-qa' => PastikanModeQa::class,
        ]);

        // A tunnel such as ngrok runs on this machine and forwards HTTPS as plain
        // HTTP with X-Forwarded-* headers. Trusting only the local proxy makes
        // URLs (CSS, JS, links) come out as https without letting outside
        // clients spoof those headers.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1,::1') === '*' ? '*' : explode(',', env('TRUSTED_PROXIES', '127.0.0.1,::1')));

        // The payment gateway cannot send a CSRF token; webhooks are checked by signature.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        // Logs out any session that still holds an old password hash, so a
        // password change or reset ends the account's other sessions.
        $middleware->web(append: [AuthenticateSession::class, PastikanAkunAktif::class, JalankanTugasTerjadwal::class]);

        $middleware->redirectGuestsTo(fn (): string => route('login'));
        $middleware->redirectUsersTo(fn (Request $request): string => route($request->user()->peran->homeRoute()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
