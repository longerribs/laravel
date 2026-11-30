<?php

namespace App\Services\Tenants;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\TenantOnboarding;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AI\AiMeteredBillingService;
use App\Services\Licensing\PlatformLicensingService;
use Database\Seeders\OutreachSmsSeeder;
use Database\Seeders\TenantStarterWorkspaceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TenantRegistrationService
{
    private const MAX_ATTEMPTS = 5;

    private const STALE_AFTER_MINUTES = 10;

    private const RESERVED_SUBDOMAINS = [
        'www',
        'admin',
        'api',
        'app',
        'mail',
        'smtp',
        'portal',
        'billing',
        'support',
        'status',
        'docs',
        'cdn',
        'static',
        'assets',
        'localhost',
        'ns1',
        'ns2',
    ];

    public function __construct(
        private readonly PlatformLicensingService $licensingService,
        private readonly TenantStarterWorkspaceSeeder $workspaceSeeder,
        private readonly OutreachSmsSeeder $smsSeeder,
        private readonly AiMeteredBillingService $aiBillingService,
        private readonly TenantResolver $tenantResolver,
    ) {}

    public function register(array $data): array
    {
        try {
            [$user, $tenant] = DB::transaction(function () use ($data): array {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => Hash::make($data['password']),
                ]);

                $tenant = $this->createTenant($data);

                TenantUser::create([
                    'tenant_id' => $tenant->id,
                    'user_id' => $user->id,
                    'role' => 'owner',
                    'status' => 'active',
                ]);

                TenantOnboarding::create([
                    'tenant_id' => $tenant->id,
                    'status' => 'pending',
                    'completed_steps' => [],
                ]);

                return [$user, $tenant];
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'email' => 'We could not complete registration with those details. Please sign in or review the information and try again.',
            ]);
        }

        $this->provision($tenant);

        return [$user->fresh(), $tenant->fresh()];
    }

    public function provision(Tenant $tenant): TenantOnboarding
    {
        $onboardingId = DB::transaction(function () use ($tenant): ?int {
            $onboarding = TenantOnboarding::query()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($onboarding->status === 'ready') {
                return null;
            }

            $isStale = $onboarding->status === 'provisioning'
                && $onboarding->started_at?->lt(now()->subMinutes(self::STALE_AFTER_MINUTES));

            if ($onboarding->status === 'provisioning' && ! $isStale) {
                return null;
            }

            if ($onboarding->attempts >= self::MAX_ATTEMPTS) {
                $onboarding->update([
                    'status' => 'failed',
                    'failed_at' => now(),
                    'failure_code' => 'retry_limit_reached',
                    'failure_message' => 'Setup has reached its retry limit. Please contact support.',
                ]);

                return null;
            }

            $onboarding->update([
                'status' => 'provisioning',
                'current_stage' => $this->nextStage($onboarding->completed_steps ?? []),
                'attempts' => $onboarding->attempts + 1,
                'started_at' => now(),
                'completed_at' => null,
                'failed_at' => null,
                'failure_code' => null,
                'failure_message' => null,
            ]);

            return $onboarding->id;
        });

        $onboarding = TenantOnboarding::query()->where('tenant_id', $tenant->id)->firstOrFail();
        if ($onboardingId === null) {
            return $onboarding;
        }

        $stages = [
            'domain' => fn () => $this->ensurePrimaryDomain($tenant),
            'workspace' => fn () => $this->workspaceSeeder->run($tenant->id),
            'sms' => fn () => $this->smsSeeder->run($tenant->id),
            'license' => fn () => $this->licensingService->getOrInitLicense($tenant),
            'ai' => fn () => $this->aiBillingService->getBillingStatus($tenant),
        ];

        foreach ($stages as $stage => $initialize) {
            $onboarding->refresh();
            if (in_array($stage, $onboarding->completed_steps ?? [], true)) {
                continue;
            }

            $onboarding->update(['current_stage' => $stage]);

            try {
                $initialize();
            } catch (Throwable $exception) {
                Log::error('Tenant onboarding stage failed.', [
                    'tenant_id' => $tenant->id,
                    'stage' => $stage,
                    'exception' => get_class($exception),
                ]);

                $onboarding->update([
                    'status' => 'failed',
                    'failed_at' => now(),
                    'failure_code' => $stage.'_failed',
                    'failure_message' => $this->failureMessage($stage),
                ]);

                return $onboarding->fresh();
            }

            $completedSteps = $onboarding->completed_steps ?? [];
            $completedSteps[] = $stage;
            $onboarding->update(['completed_steps' => $completedSteps]);
        }

        $onboarding->update([
            'status' => 'ready',
            'current_stage' => null,
            'completed_at' => now(),
            'failed_at' => null,
            'failure_code' => null,
            'failure_message' => null,
        ]);

        return $onboarding->fresh();
    }

    private function nextStage(array $completedSteps): string
    {
        foreach (['domain', 'workspace', 'sms', 'license', 'ai'] as $stage) {
            if (! in_array($stage, $completedSteps, true)) {
                return $stage;
            }
        }

        return 'ai';
    }

    private function failureMessage(string $stage): string
    {
        return match ($stage) {
            'domain' => 'Subdomain routing setup could not finish. Please retry setup.',
            'workspace' => 'Workspace setup could not finish. Please retry setup.',
            'sms' => 'SMS setup could not finish. Please retry setup.',
            'license' => 'Trial setup could not finish. Please retry setup.',
            'ai' => 'AI assistant setup could not finish. Please retry setup.',
            default => 'Setup could not finish. Please retry setup.',
        };
    }

    private function createTenant(array $data): Tenant
    {
        $baseDomain = $this->baseDomain();
        $baseSlug = Str::slug($data['business_name']);
        $baseSlug = $baseSlug !== '' ? mb_substr($baseSlug, 0, 80) : 'isp';
        $isReserved = in_array($baseSlug, self::RESERVED_SUBDOMAINS, true);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $slug = ($attempt === 0 && ! $isReserved)
                ? $baseSlug
                : mb_substr($baseSlug, 0, 73).'-'.Str::lower(Str::random(6));

            $domainName = "{$slug}.{$baseDomain}";

            if (
                Tenant::query()->where('slug', $slug)->exists()
                || Domain::query()->where('domain', $domainName)->exists()
            ) {
                continue;
            }

            try {
                $tenant = DB::transaction(function () use ($data, $slug, $domainName): Tenant {
                    $tenant = Tenant::create([
                        'uuid' => (string) Str::uuid(),
                        'name' => $data['business_name'],
                        'slug' => $slug,
                        'email' => $data['email'],
                        'phone' => $data['phone'],
                        'status' => 'trial',
                        'timezone' => 'Africa/Nairobi',
                        'currency' => 'KES',
                        'ai_monthly_budget_ceiling_kes' => 2000.00,
                        'ai_pricing_multiplier' => 1.0000,
                        'ai_free_tier_credits' => 20,
                        'ai_metered_billing_enabled' => true,
                    ]);

                    Domain::create([
                        'tenant_id' => $tenant->id,
                        'domain' => $domainName,
                        'is_primary' => true,
                    ]);

                    return $tenant;
                });

                $this->tenantResolver->flushDomainCache($domainName);

                return $tenant;
            } catch (QueryException $exception) {
                if (! $this->isUniqueConstraintViolation($exception)) {
                    throw $exception;
                }
            }
        }

        throw ValidationException::withMessages([
            'business_name' => 'We could not create an account with that business name. Please try again.',
        ]);
    }

    private function ensurePrimaryDomain(Tenant $tenant): void
    {
        $domainName = "{$tenant->slug}.{$this->baseDomain()}";

        $domain = Domain::query()->firstOrCreate(
            ['domain' => $domainName],
            [
                'tenant_id' => $tenant->id,
                'is_primary' => true,
            ],
        );

        if ((int) $domain->tenant_id !== (int) $tenant->id) {
            throw new \RuntimeException('Primary domain is already assigned to another tenant.');
        }

        $this->tenantResolver->flushDomainCache($domainName);
    }

    private function baseDomain(): string
    {
        return strtolower(trim((string) config('app.tenant_base_domain', 'alphaconnect.co.ke')));
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        return in_array((string) $exception->getCode(), ['23000', '23505'], true);
    }
}
