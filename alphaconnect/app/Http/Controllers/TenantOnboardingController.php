<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantOnboarding;
use App\Models\TenantUser;
use App\Services\Tenants\TenantRegistrationService;
use App\Services\Tenants\TenantWelcomeSmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TenantOnboardingController extends Controller
{
    /**
     * Retrieve the real-time onboarding and provisioning state of the active tenant.
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user?->tenant_id;
        abort_unless($tenantId, 403, 'An active tenant membership is required.');

        $onboarding = TenantOnboarding::query()->where('tenant_id', $tenantId)->first();

        $completedSteps = $onboarding?->completed_steps ?? [];
        $currentStage = $onboarding?->current_stage;
        $status = $onboarding?->status ?? 'pending';

        $resolveStageStatus = function (string $key) use ($status, $completedSteps, $currentStage): string {
            if ($status === 'ready' || in_array($key, $completedSteps, true)) {
                return 'completed';
            }
            if ($status === 'failed' && $currentStage === $key) {
                return 'failed';
            }
            if ($status === 'provisioning' && $currentStage === $key) {
                return 'in_progress';
            }

            return 'pending';
        };

        $stages = [
            [
                'key' => 'identity',
                'title' => 'Tenant & Account Identity',
                'desc' => 'Organization isolated workspace and administrator credentials created',
                'status' => 'completed',
            ],
            [
                'key' => 'workspace',
                'title' => 'Starter Network Workspace',
                'desc' => 'Hotspot & PPPoE plan defaults and preview captive portal theme seeded',
                'status' => $resolveStageStatus('workspace'),
            ],
            [
                'key' => 'sms',
                'title' => 'SMS Allowance Ledger',
                'desc' => '10 welcome units credited to your dedicated tenant SMS wallet',
                'status' => $resolveStageStatus('sms'),
            ],
            [
                'key' => 'license',
                'title' => 'Evaluation Trial License',
                'desc' => '14-day full feature trial license generated and activated',
                'status' => $resolveStageStatus('license'),
            ],
            [
                'key' => 'ai',
                'title' => 'ELARA AI Welcome Tier',
                'desc' => '20 free welcome AI credits & metered safety ceiling provisioned',
                'status' => $resolveStageStatus('ai'),
            ],
        ];

        return response()->json([
            'status' => $status,
            'current_stage' => $currentStage,
            'completed_steps' => $completedSteps,
            'attempts' => $onboarding?->attempts ?? 1,
            'failure_code' => $onboarding?->failure_code,
            'failure_message' => $onboarding?->failure_message,
            'welcome_sms_sent_at' => $onboarding?->welcome_sms_sent_at?->toISOString(),
            'welcome_sms_error' => $onboarding?->welcome_sms_error,
            'stages' => $stages,
            'is_ready' => $status === 'ready',
        ]);
    }

    /**
     * Retry tenant workspace provisioning if a stage previously failed.
     */
    public function retry(
        Request $request,
        TenantRegistrationService $registration,
        TenantWelcomeSmsService $welcomeSms,
    ): JsonResponse|RedirectResponse {
        $user = $request->user();
        $tenantId = $user?->tenant_id;
        abort_unless($tenantId, 403, 'An active tenant membership is required.');

        $isOwner = TenantUser::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->where('role', 'owner')
            ->where('status', 'active')
            ->exists();
        abort_unless($isOwner, 403, 'Only the active tenant owner can retry setup.');

        $tenant = Tenant::query()
            ->whereKey($tenantId)
            ->whereIn('status', ['active', 'trial'])
            ->firstOrFail();

        $onboarding = $registration->provision($tenant);

        if ($onboarding->status === 'ready') {
            $welcomeSms->sendOnce($tenant, $user->name);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => $onboarding->status === 'ready',
                'status' => $onboarding->status,
                'failure_message' => $onboarding->failure_message,
                'current_stage' => $onboarding->current_stage,
                'completed_steps' => $onboarding->completed_steps ?? [],
            ]);
        }

        if ($onboarding->status === 'ready') {
            return redirect()->route('dashboard')->with('status', 'Tenant setup is ready.');
        }

        if ($onboarding->status === 'provisioning') {
            return redirect()->route('dashboard')->with('status', 'Tenant setup is already in progress.');
        }

        return redirect()->route('dashboard')->with(
            'status',
            $onboarding->failure_message ?? 'Setup could not finish. Please contact support.'
        );
    }
}
