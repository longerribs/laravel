<?php

use App\Http\Middleware\EnsureTenantUser;
use App\Http\Middleware\EnsureSettingsAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireActiveLicense;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->statefulApi();

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->encryptCookies(except: [
            'alphaconnect_autoconnect',
        ]);

        $middleware->alias([
            'license.active' => RequireActiveLicense::class,
            'tenant.resolve' => ResolveTenant::class,
            'tenant.user' => EnsureTenantUser::class,
            'settings.access' => EnsureSettingsAccess::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'api/*',
            'payment/callback/*',
            'api/outreach/dlr',
            'api/outreach/topup/callback',
            'outreach/dlr',
            'logout',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() === 419) {
                // If attempting to logout, execute logout immediately without throwing 419 Page Expired
                if ($request->is('logout')) {
                    auth()->guard('web')->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return redirect()->route('login');
                }

                // If session or CSRF token expired on a form submission (e.g. password reset / forgot password)
                $request->session()->regenerateToken();

                return back()->with('error', 'Your session expired. Please submit the form again.');
            }

            return $response;
        });
    })->create();
