<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterTenantRequest;
use App\Services\Tenants\TenantRegistrationService;
use App\Services\Tenants\TenantWelcomeSmsService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register', [
            'registrationRoute' => request()->routeIs('onboarding.register') ? 'onboarding.register' : 'register',
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(RegisterTenantRequest $request, TenantRegistrationService $registration): RedirectResponse
    {
        [$user, $tenant] = $registration->register($request->safe()->only([
            'business_name',
            'name',
            'email',
            'phone',
            'password',
        ]));

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('active_tenant_id', $tenant->id);

        if ($tenant->onboarding?->status === 'ready') {
            app(TenantWelcomeSmsService::class)->sendOnce($tenant, $user->name);
        }

        return redirect(route('dashboard', absolute: false));
    }
}
