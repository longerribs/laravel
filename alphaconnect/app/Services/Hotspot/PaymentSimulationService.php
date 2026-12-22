<?php

namespace App\Services\Hotspot;

use App\Models\HotspotSite;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PaymentSimulationService
{
    private const SESSION_KEY = 'hotspot_payment_simulation';

    public function start(Request $request, HotspotSite $site, Plan $plan, string $phone, string $outcome): array
    {
        $normalizedPhone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($normalizedPhone, '0')) {
            $normalizedPhone = '254' . substr($normalizedPhone, 1);
        } elseif (str_starts_with($normalizedPhone, '7') || str_starts_with($normalizedPhone, '1')) {
            $normalizedPhone = '254' . $normalizedPhone;
        }

        $username = 'hs_' . ($site->tenant_id ?? 1) . '_' . rand(100, 999);
        $mockPassword = Str::random(10);
        $timePolicy = $plan->time_policy ?? 'fixed';
        $durationHours = (int) ($plan->duration_hours ?? 24);
        $validitySeconds = $plan->validity_seconds ? (int) $plan->validity_seconds : null;
        $expiresAt = $timePolicy === 'cumulative' && $validitySeconds
            ? now()->addSeconds($validitySeconds)->format('d-M H:i')
            : ($timePolicy === 'cumulative' ? 'Not configured' : now()->addHours($durationHours)->format('d-M H:i'));
        $cumulativeQuotaSeconds = $plan->cumulative_quota_seconds
            ? (int) $plan->cumulative_quota_seconds
            : null;
        $connectedQuotaLabel = $cumulativeQuotaSeconds !== null
            ? number_format((float) $cumulativeQuotaSeconds / 60, 1)
            : 'Not configured';
        $credentialText = $timePolicy === 'cumulative'
            ? "AlphaConnect: Payment received! Wi-Fi Username: {$username}, Password: {$mockPassword}. Connected quota: "
                .$connectedQuotaLabel
                .' minutes. Use by: '.$expiresAt.'.'
            : "AlphaConnect: Payment received! Wi-Fi Username: {$username}, Password: {$mockPassword}. Valid until: {$expiresAt}.";

        $state = [
            'state' => 'pending',
            'outcome' => $outcome,
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'price' => (float) $plan->price,
                'currency' => 'KES',
                'duration_hours' => $durationHours,
                'data_limit_mb' => $plan->data_limit_mb ? (int) $plan->data_limit_mb : null,
                'time_policy' => $timePolicy,
                'cumulative_quota_seconds' => $cumulativeQuotaSeconds,
                'validity_seconds' => $validitySeconds,
                'shared_users' => (int) ($plan->shared_users ?: 1),
            ],
            'site' => [
                'id' => $site->id,
                'code' => $site->site_code,
                'name' => $site->name,
            ],
            'request' => [
                'plan_id' => (int) $plan->id,
                'msisdn' => $normalizedPhone,
                'site_code' => $site->site_code,
            ],
            'provider' => [
                'checkout_request_id' => 'SIM-CO-' . Str::upper(Str::random(12)),
                'merchant_request_id' => 'SIM-MR-' . Str::upper(Str::random(12)),
                'result_code' => null,
                'result_description' => 'Mock STK prompt accepted for simulation.',
            ],
            'sms_credentials' => [
                'phone' => $normalizedPhone,
                'username' => $username,
                'password' => $mockPassword,
                'expires_at' => $expiresAt,
                'text' => $credentialText,
            ],
            'router' => [
                'hotspot_server_name' => $site->hotspot_server_name ?: 'hotspot1',
                'mac' => '4C:EB:D6:78:2A:1B',
                'ip' => '172.19.2.145',
                'dst' => 'https://www.google.com',
                'link_login_only' => 'http://192.0.2.1/login',
                'chap_id' => '',
                'chap_challenge' => '',
                'mode' => 'mocked-no-router-connection',
            ],
            'history' => [['state' => 'pending', 'label' => 'Mock STK prompt created']],
        ];

        $request->session()->put(self::SESSION_KEY, $state);

        return $state;
    }

    public function advance(Request $request): array
    {
        $state = $request->session()->get(self::SESSION_KEY);
        abort_unless($state, 404, 'No payment simulation is running.');

        $next = match ($state['state']) {
            'pending' => $this->afterPending($state),
            'callback_accepted' => $this->afterCallback($state),
            'payment_completed' => $this->afterPaymentCompleted($state),
            'provisioning' => $this->afterProvisioning($state),
            'active' => $this->transition($state, 'handoff_ready', 'Mock RouterOS login handoff ready'),
            default => $state,
        };

        $request->session()->put(self::SESSION_KEY, $next);

        return $next;
    }

    public function forceActivate(Request $request): array
    {
        $state = $request->session()->get(self::SESSION_KEY);
        abort_unless($state, 404, 'No payment simulation is running.');
        abort_unless(in_array($state['state'], ['payment_completed', 'provisioning']), 400, 'Payment must be completed in DB before force activation.');

        $state = $this->transition($state, 'active', 'Manual force-activation executed ("Start Browsing Now" clicked)');
        $request->session()->put(self::SESSION_KEY, $state);

        return $state;
    }

    public function state(Request $request): ?array
    {
        return $request->session()->get(self::SESSION_KEY);
    }

    public function reset(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    private function afterPending(array $state): array
    {
        if ($state['outcome'] === 'provider_failure') {
            return $this->fail($state, 1032, 'Mock provider failure: customer cancelled the prompt.');
        }

        return $this->transition($state, 'callback_accepted', 'Mock Daraja callback accepted (VerifyMpesaCallback IP/secret + STK Query verified)');
    }

    private function afterCallback(array $state): array
    {
        if ($state['outcome'] === 'amount_mismatch') {
            return $this->fail($state, 0, 'Amount mismatch: expected package price, received mock amount.');
        }

        return $this->transition($state, 'payment_completed', 'Payment ledger committed as completed');
    }

    private function afterPaymentCompleted(array $state): array
    {
        if (in_array($state['outcome'], ['fastpath_deferred', 'radius_failure'], true)) {
            return $this->transition($state, 'provisioning', 'Fast-path RADIUS sync deferred; pending manual button or cron retry');
        }

        // Fast-path inline execution: pending -> provisioning -> active synchronously (~20ms)
        return $this->transition($state, 'active', 'Fast-path inline RADIUS sync completed (~20ms); access active');
    }

    private function afterProvisioning(array $state): array
    {
        if ($state['outcome'] === 'radius_failure') {
            return $this->fail($state, 500, 'Mock FreeRADIUS synchronization failed.');
        }

        return $this->transition($state, 'active', 'Cron/Manual RADIUS rows synchronized; access active');
    }

    private function transition(array $state, string $next, string $label): array
    {
        $state['state'] = $next;
        $state['provider']['result_code'] = $next === 'payment_completed' ? 0 : $state['provider']['result_code'];
        $state['history'][] = ['state' => $next, 'label' => $label];

        return $state;
    }

    private function fail(array $state, int $code, string $message): array
    {
        $state['state'] = 'failed';
        $state['provider']['result_code'] = $code;
        $state['provider']['result_description'] = $message;
        $state['history'][] = ['state' => 'failed', 'label' => $message];

        return $state;
    }
}