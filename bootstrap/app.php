<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A signed-in user who opens a guest-only page (e.g. /sell/signup) goes to their own home, not the storefront;
        // a seller mid-sign-up lands on the step they stopped at.
        $middleware->redirectUsersTo(fn ($request) => $request->user()?->homeUrl() ?? '/');
        $middleware->redirectGuestsTo(fn ($request) => $request->is('admin', 'admin/*') ? route('admin.login') : route('login'));
        $middleware->alias([
            'admin'       => \App\Http\Middleware\AdminMiddleware::class,
            'seller'      => \App\Http\Middleware\SellerMiddleware::class,
            'must-reset'  => \App\Http\Middleware\EnsurePasswordSet::class,
            'not-banned'  => \App\Http\Middleware\BlockBannedToken::class,
        ]);
        // Gmail/Outlook one-click unsubscribe POSTs the List-Unsubscribe URL with
        // no session and no token. The signature on the URL is the credential.
        $middleware->validateCsrfTokens(except: [
            'unsubscribe',
            'stripe/webhook',
        ]);
        // Meta's own cookies are written by the pixel, not Laravel, so they must reach us unencrypted.
        $middleware->encryptCookies(except: ['_fbp', '_fbc', 'pg_optout']);
        // SEO: 301 trailing-slash URLs to their slashless canonical.
        $middleware->web(prepend: [
            \App\Http\Middleware\RedirectTrailingSlash::class,
        ]);
        // SEO: noindex header on utility / private / search pages.
        // Security: CSP, HSTS, clickjacking (X-Frame-Options), COOP.
        $middleware->web(append: [
            \App\Http\Middleware\ApplyStoreSettings::class,
            \App\Http\Middleware\CaptureAttribution::class,
            \App\Http\Middleware\SeoNoindex::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\TrackLoginSession::class,
            \App\Http\Middleware\SignOutBanned::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
