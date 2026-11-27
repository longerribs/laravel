<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\SmsSetting;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Modules\Outreach\Services\SmsSendService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Artisan command: pppoe:lifecycle-tick
 *
 * Runs daily via Laravel Scheduler (routes/console.php) at 05:00 UTC (08:00 EAT).
 * Drives the PPPoE 5-stage lifecycle state machine:
 *   Active -> Grace (Days 0-7) -> Suspended (Days 8-30) -> Dormant (Days 31-89) -> Churned (Day 90+)
 *
 * Dispatches automated lifecycle SMS messages idempotently using the subscription's
 * `lifecycle_sms_sent` JSON flags.
 */
class PppoeLifecycleTick extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'pppoe:lifecycle-tick 
                            {--tenant= : Specific tenant ID to process}
                            {--customer= : Specific customer ID to process (requires --tenant)}
                            {--dry-run : Simulate transitions without modifying DB or sending SMS}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Advance PPPoE subscriber lifecycle states and send automated grace/expiry SMS';

    /**
     * Default template messages if not configured in sms_settings.settings JSON.
     *
     * @var array<string, string>
     */
    protected array $defaultTemplates = [
        'sms_renewal_reminder_d5' => 'Hi @first_name, your @plan_name plan expires on @expiry_date. Renew now to avoid interruption. - @sender',
        'sms_renewal_reminder_d3' => 'Hi @first_name, 3 days left on your @plan_name plan (expires @expiry_date). Renew today! - @sender',
        'sms_renewal_reminder_d1' => 'Hi @first_name, your internet plan expires TOMORROW (@expiry_date). Renew now to stay connected. - @sender',
        'sms_expired_grace'       => 'Hi @first_name, your @plan_name plan has expired. You have a 7-day grace period until @grace_end_date to renew without reconnection fees. - @sender',
        'sms_suspended'           => 'Hi @first_name, your internet access has been suspended. Renew your @plan_name plan to reconnect. Contact us for assistance. - @sender',
        'sms_dormant_warning'     => 'Hi @first_name, your account has been dormant for over 30 days. Renew your plan before day 90 to avoid account closure. - @sender',
    ];

    /**
     * Execute the console command.
     */
    public function handle(SmsSendService $smsSendService): int
    {
        $tenantId = $this->option('tenant');
        $customerId = $this->option('customer');
        $isDryRun = (bool) $this->option('dry-run');

        if ($customerId && !$tenantId) {
            $this->error('The --customer option requires --tenant.');
            return self::FAILURE;
        }

        $this->info(sprintf(
            '[pppoe:lifecycle-tick] Starting run at %s %s',
            now()->toDateTimeString(),
            $isDryRun ? '(DRY-RUN MODE)' : ''
        ));

        $tenantsQuery = Tenant::query();
        if ($tenantId) {
            $tenantsQuery->where('id', $tenantId);
        }

        $tenants = $tenantsQuery->get();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants found to process.');
            return 0;
        }

        $totalProcessed = 0;
        $totalSmsSent = 0;
        $totalSuspended = 0;
        $totalDormant = 0;

        foreach ($tenants as $tenant) {
            $this->info("Processing Tenant: {$tenant->name} (#{$tenant->id})");

            $smsSetting = SmsSetting::firstOrNew(
                ['tenant_id' => $tenant->id],
                [
                    'default_sender_id' => 'TALKSASA',
                    'auto_notify_subscription_expiry' => true,
                    'settings' => [
                        'pppoe_grace_days' => 7,
                        'pppoe_churn_days' => 90,
                        'reminder_days_before_expiry' => [5, 3, 1],
                    ],
                ]
            );
            if (!$isDryRun && !$smsSetting->exists) {
                $smsSetting->save();
            }

            $settingsData = (array) ($smsSetting->settings ?? []);
            $pppoeGraceDays = (int) ($settingsData['pppoe_grace_days'] ?? 7);
            $pppoeChurnDays = (int) ($settingsData['pppoe_churn_days'] ?? 90);
            $reminderDays = (array) ($settingsData['reminder_days_before_expiry'] ?? [5, 3, 1]);
            $autoNotify = (bool) ($smsSetting->auto_notify_subscription_expiry ?? true);
            $senderId = $smsSetting->default_sender_id ?: 'TALKSASA';
            $templates = array_merge($this->defaultTemplates, (array) ($settingsData['templates'] ?? []));

            $customers = Customer::where('tenant_id', $tenant->id)
                ->whereIn('connection_type', ['pppoe', 'both'])
                ->when($customerId, fn ($query) => $query->whereKey($customerId))
                ->with(['subscriptions' => fn ($q) => $q->with('plan')->orderByDesc('expires_at')->orderByDesc('id')])
                ->get();

            foreach ($customers as $customer) {
                $totalProcessed++;
                try {
                    // Explicit termination: account permanently closed, skip lifecycle
                    if ($customer->status === 'terminated') {
                        continue;
                    }

                    // 1. Check if customer has an active subscription covering now
                    $activeSub = $customer->subscriptions
                        ->filter(function (Subscription $s) {
                            return $s->status === 'active'
                                && $s->starts_at?->lte(now())
                                && ($s->expires_at === null || $s->expires_at->gt(now()));
                        })
                        ->first();

                    if ($activeSub) {
                        // If customer was marked suspended or dormant, auto-heal to active
                        if ($customer->status === 'suspended' || $customer->dormant_since !== null) {
                            if (!$isDryRun) {
                                $customer->status = 'active';
                                $customer->dormant_since = null;
                                $customer->save();
                            }
                            $this->line("Customer #{$customer->id} ({$customer->account_number}) restored to active.");
                        }

                        // Evaluate pre-expiry reminders for this active subscription
                        if ($activeSub->expires_at !== null) {
                            $daysUntilExpiry = (int) ceil(now()->diffInSeconds($activeSub->expires_at, false) / 86400);

                            foreach ($reminderDays as $remindDay) {
                                $remindKey = "d_minus_{$remindDay}";
                                $sentFlags = (array) ($activeSub->lifecycle_sms_sent ?? []);

                                // Trigger if within reminder window and not already sent
                                if ($daysUntilExpiry <= $remindDay && $daysUntilExpiry > ($remindDay - 1) && empty($sentFlags[$remindKey])) {
                                    $templateKey = "sms_renewal_reminder_d{$remindDay}";
                                    $template = $templates[$templateKey] ?? ($this->defaultTemplates[$templateKey] ?? null);

                                    if ($template && $autoNotify && !$isDryRun) {
                                        $sent = $this->dispatchLifecycleSms(
                                            $smsSendService,
                                            $tenant->id,
                                            $customer,
                                            $activeSub,
                                            $template,
                                            $senderId,
                                            [
                                                'days_overdue' => 0,
                                                'days_left'    => $daysUntilExpiry,
                                                'grace_days'   => $pppoeGraceDays,
                                            ]
                                        );
                                        if ($sent) {
                                            $sentFlags[$remindKey] = true;
                                            $activeSub->lifecycle_sms_sent = $sentFlags;
                                            $activeSub->save();
                                            $totalSmsSent++;
                                        }
                                    } elseif ($isDryRun) {
                                        $this->line("[DRY-RUN] Pre-expiry D-{$remindDay} SMS would send to {$customer->phone}");
                                    }
                                }
                            }
                        }

                        continue;
                    }

                    // 2. Customer has NO active subscription covering now.
                    // Evaluate latest subscription.
                    $latestSub = $customer->subscriptions->first();

                    // If no subscription exists, or it never expires, or explicit cancellation, skip
                    if (!$latestSub || $latestSub->expires_at === null || $latestSub->status === 'cancelled') {
                        continue;
                    }

                    // Days since expiry
                    $daysSinceExpiry = (int) floor($latestSub->expires_at->diffInSeconds(now(), false) / 86400);

                    // Not yet expired in seconds
                    if ($daysSinceExpiry < 0) {
                        continue;
                    }

                    $subDirty = false;
                    $sentFlags = (array) ($latestSub->lifecycle_sms_sent ?? []);

                    // Populate lifecycle timestamps if missing
                    if (!$latestSub->grace_ends_at) {
                        $latestSub->grace_ends_at = $latestSub->expires_at->copy()->addDays($pppoeGraceDays);
                        $subDirty = true;
                    }
                    if (!$latestSub->churn_eligible_at) {
                        $latestSub->churn_eligible_at = $latestSub->expires_at->copy()->addDays($pppoeChurnDays);
                        $subDirty = true;
                    }

                    // ─── STAGE 1: GRACE PERIOD (0 - graceDays) ───────────────────
                    if ($daysSinceExpiry <= $pppoeGraceDays && $pppoeGraceDays > 0) {
                        if ($latestSub->status === 'active') {
                            $latestSub->status = 'expired';
                            $subDirty = true;
                        }

                        // Send Grace notification on day 0
                        if (empty($sentFlags['grace'])) {
                            $template = $templates['sms_expired_grace'] ?? $this->defaultTemplates['sms_expired_grace'];
                            if ($template && $autoNotify && !$isDryRun) {
                                $sent = $this->dispatchLifecycleSms(
                                    $smsSendService,
                                    $tenant->id,
                                    $customer,
                                    $latestSub,
                                    $template,
                                    $senderId,
                                    [
                                        'days_overdue' => $daysSinceExpiry,
                                        'grace_days'   => $pppoeGraceDays,
                                    ]
                                );
                                if ($sent) {
                                    $sentFlags['grace'] = true;
                                    $latestSub->lifecycle_sms_sent = $sentFlags;
                                    $subDirty = true;
                                    $totalSmsSent++;
                                }
                            } elseif ($isDryRun) {
                                $this->line("[DRY-RUN] Grace period SMS would send to {$customer->phone}");
                            }
                        }
                    }

                    // ─── STAGE 2: SUSPENDED (graceDays+1 to 30) ──────────────────
                    elseif ($daysSinceExpiry > $pppoeGraceDays && $daysSinceExpiry <= 30) {
                        if ($latestSub->status !== 'expired' && $latestSub->status !== 'suspended') {
                            $latestSub->status = 'expired';
                            $subDirty = true;
                        }

                        if (!$latestSub->suspended_at) {
                            $latestSub->suspended_at = now();
                            $subDirty = true;
                        }

                        if ($customer->status !== 'suspended' && $customer->status !== 'terminated') {
                            if (!$isDryRun) {
                                $customer->status = 'suspended';
                                $customer->save();
                            }
                            $totalSuspended++;
                            $this->line("Customer #{$customer->id} ({$customer->account_number}) marked SUSPENDED.");
                        }

                        // Send Suspended notification
                        if (empty($sentFlags['suspended'])) {
                            $template = $templates['sms_suspended'] ?? $this->defaultTemplates['sms_suspended'];
                            if ($template && $autoNotify && !$isDryRun) {
                                $sent = $this->dispatchLifecycleSms(
                                    $smsSendService,
                                    $tenant->id,
                                    $customer,
                                    $latestSub,
                                    $template,
                                    $senderId,
                                    [
                                        'days_overdue' => $daysSinceExpiry,
                                        'grace_days'   => $pppoeGraceDays,
                                    ]
                                );
                                if ($sent) {
                                    $sentFlags['suspended'] = true;
                                    $latestSub->lifecycle_sms_sent = $sentFlags;
                                    $subDirty = true;
                                    $totalSmsSent++;
                                }
                            } elseif ($isDryRun) {
                                $this->line("[DRY-RUN] Suspension SMS would send to {$customer->phone}");
                            }
                        }
                    }

                    // ─── STAGE 3: DORMANT (31 to churnDays-1) ────────────────────
                    elseif ($daysSinceExpiry >= 31 && $daysSinceExpiry < $pppoeChurnDays) {
                        if (!$customer->dormant_since) {
                            if (!$isDryRun) {
                                $customer->dormant_since = now();
                                if ($customer->status !== 'suspended' && $customer->status !== 'terminated') {
                                    $customer->status = 'suspended';
                                }
                                $customer->save();
                            }
                            $totalDormant++;
                            $this->line("Customer #{$customer->id} ({$customer->account_number}) marked DORMANT.");
                        }

                        if (!$latestSub->suspended_at) {
                            $latestSub->suspended_at = now();
                            $subDirty = true;
                        }

                        // Send Dormant warning notification
                        if (empty($sentFlags['dormant_warning'])) {
                            $template = $templates['sms_dormant_warning'] ?? $this->defaultTemplates['sms_dormant_warning'];
                            if ($template && $autoNotify && !$isDryRun) {
                                $sent = $this->dispatchLifecycleSms(
                                    $smsSendService,
                                    $tenant->id,
                                    $customer,
                                    $latestSub,
                                    $template,
                                    $senderId,
                                    [
                                        'days_overdue' => $daysSinceExpiry,
                                        'grace_days'   => $pppoeGraceDays,
                                    ]
                                );
                                if ($sent) {
                                    $sentFlags['dormant_warning'] = true;
                                    $latestSub->lifecycle_sms_sent = $sentFlags;
                                    $subDirty = true;
                                    $totalSmsSent++;
                                }
                            } elseif ($isDryRun) {
                                $this->line("[DRY-RUN] Dormant warning SMS would send to {$customer->phone}");
                            }
                        }
                    }

                    // ─── STAGE 4: CHURN ELIGIBLE (churnDays+) ───────────────────
                    elseif ($daysSinceExpiry >= $pppoeChurnDays) {
                        // Analytics service marks churned. Ensure timestamps are in place.
                        if (!$latestSub->suspended_at) {
                            $latestSub->suspended_at = now();
                            $subDirty = true;
                        }
                    }

                    if ($subDirty && !$isDryRun) {
                        $latestSub->save();
                    }
                } catch (\Throwable $e) {
                    Log::error("PppoeLifecycleTick error for Customer #{$customer->id}: " . $e->getMessage(), [
                        'trace' => $e->getTraceAsString(),
                    ]);
                    $this->error("Failed processing Customer #{$customer->id}: {$e->getMessage()}");
                }
            }
        }

        $this->info(sprintf(
            '[pppoe:lifecycle-tick] Finished. Processed: %d, SMS Sent: %d, Suspended: %d, Dormant: %d',
            $totalProcessed,
            $totalSmsSent,
            $totalSuspended,
            $totalDormant
        ));

        return 0;
    }

    /**
     * Dispatch single lifecycle SMS message with placeholder replacements.
     */
    protected function dispatchLifecycleSms(
        SmsSendService $smsSendService,
        int $tenantId,
        Customer $customer,
        Subscription $subscription,
        string $template,
        string $senderId,
        array $extraParams = []
    ): bool {
        if (empty($customer->phone)) {
            Log::warning("PppoeLifecycleTick: Customer #{$customer->id} ({$customer->account_number}) has no phone number. Skipping SMS.");
            return false;
        }

        $planName = $subscription->plan?->name ?? 'Internet';
        $expiryStr = $subscription->expires_at ? $subscription->expires_at->format('d M Y') : 'N/A';
        $graceDays = (int) ($extraParams['grace_days'] ?? 7);
        $graceEndStr = $subscription->grace_ends_at
            ? $subscription->grace_ends_at->format('d M Y')
            : ($subscription->expires_at ? $subscription->expires_at->copy()->addDays($graceDays)->format('d M Y') : 'N/A');
        $suspendedStr = $subscription->suspended_at
            ? $subscription->suspended_at->format('d M Y')
            : now()->format('d M Y');

        $nameParts = explode(' ', trim($customer->name));
        $firstName = $nameParts[0] ?? 'Subscriber';

        $params = array_merge([
            'first_name'       => $firstName,
            'name'             => $customer->name,
            'account_number'   => $customer->account_number,
            'phone'            => $customer->phone,
            'plan_name'        => $planName,
            'expiry_date'      => $expiryStr,
            'grace_end_date'   => $graceEndStr,
            'suspension_date'  => $suspendedStr,
            'days_overdue'     => $extraParams['days_overdue'] ?? '0',
            'sender'           => $senderId,
            'sender_id'        => $senderId,
        ], $extraParams);

        $message = $smsSendService->replacePlaceholders($template, $params);

        $result = $smsSendService->sendSingle(
            $tenantId,
            $customer->phone,
            $message,
            $senderId,
            $customer->id
        );

        $smsRequest = $result['sms_request'] ?? null;
        if (!empty($result['success']) && $smsRequest && in_array($smsRequest->status, ['accepted', 'completed'], true)) {
            Log::info("PppoeLifecycleTick: SMS dispatched to {$customer->phone} (Customer #{$customer->id}).");
            return true;
        }

        $smsRequest = $result['sms_request'] ?? null;
        if ($smsRequest && $smsRequest->status === 'failed') {
            Log::warning("PppoeLifecycleTick: SMS to {$customer->phone} reached the 3-attempt retry limit without provider acceptance. No false success was recorded.");
        } else {
            Log::warning("PppoeLifecycleTick: Failed to dispatch SMS to {$customer->phone}: " . ($result['message'] ?? 'Unknown error'));
        }

        return false;
    }
}
