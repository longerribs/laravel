<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ─── Scheduled Commands ──────────────────────────────────────────────────────
//
// Prerequisites (one-time VPS setup):
//   Add to Linux crontab (`crontab -e`):
//   * * * * * cd /var/www/alphaconnect && php artisan schedule:run >> /dev/null 2>&1
//
// Reconcile deferred hotspot RADIUS activations every minute.
// Retries pending/provisioning accesses where the transaction is already 'completed'.
// This is the fallback safety net for cases where the fast-path webhook activation failed.
Schedule::command('hotspot:reconcile')->everyMinute();
Schedule::command('hotspot:reconcile-accounting')->everyMinute();

// Retry any SMS requests still left in a pending state after the inline fast-path attempt.
// This keeps the service resilient without a persistent queue worker dependency.
Schedule::command('sms:process-pending --limit=50')->everyTwoMinutes();

// Reconcile stale pending SMS top-up transactions via Daraja STK Query.
Schedule::command('sms:reconcile-topups --limit=50')->everyFiveMinutes()->withoutOverlapping();

// PPPoE subscription lifecycle: advance states, send lifecycle SMS.
// Runs once daily at 08:00 EAT (05:00 UTC).
Schedule::command('pppoe:lifecycle-tick')->dailyAt('05:00');

// Mark subscriber invoices overdue and send tenant-opted-in reminders.
Schedule::command('billing:notify-overdue-invoices --limit=500')->dailyAt('06:00');

// Generate upcoming platform license invoices and evaluate expired licenses.
Schedule::command('platform:process-licensing')->dailyAt('06:15');

// Finalize any unbilled ELARA AI usage for already-expired or failed-STK expired tenants.
Schedule::command('ai:finalize-expired-usage --apply')
    ->dailyAt('06:30')
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::channel('platform_licensing_ai_billing')->error('[ELARA AI Billing] Scheduled ai:finalize-expired-usage --apply failed (anomalies or execution error).');
    });

// Reconcile safe legacy ELARA AI invoice item allocations weekly; alerts on ambiguous/unmatched items.
Schedule::command('ai:reconcile-invoice-allocations --apply')
    ->weeklyOn(0, '06:45')
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::channel('platform_licensing_ai_billing')->error('[ELARA AI Billing] Scheduled ai:reconcile-invoice-allocations --apply failed (ambiguous/unmatched items or duplicate cycles).');
    });

// Remove retained AI chat content daily; the command supports --dry-run for review.
Schedule::command('ai:prune-messages')->dailyAt('03:15');

