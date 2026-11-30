<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterTenantRequest;
use App\Services\Tenants\TenantRegistrationService;
use App\Services\Tenants\TenantWelcomeSmsService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register', [
            'registrationRoute' => request()->routeIs('onboarding.register') ? 'onboarding.register' : 'register',
            'tenantBaseDomain' => (string) config('app.tenant_base_domain', 'alphaconnect.co.ke'),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(
        RegisterTenantRequest $request,
        TenantRegistrationService $registration,
        TenantWelcomeSmsService $welcomeSms,
    ): HttpResponse {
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
            $welcomeSms->sendOnce($tenant, $user->name);
        }

        $primaryDomain = $tenant->primaryDomain()->value('domain');
        if (config('app.subdomain_routing') && $primaryDomain) {
            return Inertia::location($request->getScheme().'://'.$primaryDomain.'/dashboard');
        }

        return redirect(route('dashboard', absolute: false));
    }
}
