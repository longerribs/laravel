<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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

// Retry any SMS requests still left in a pending state after the inline fast-path attempt.
// This keeps the service resilient without a persistent queue worker dependency.
Schedule::command('sms:process-pending --limit=50')->everyTwoMinutes();

// PPPoE subscription lifecycle: advance states, send lifecycle SMS.
// Runs once daily at 08:00 EAT (05:00 UTC).
Schedule::command('pppoe:lifecycle-tick')->dailyAt('05:00');

// Mark subscriber invoices overdue and send tenant-opted-in reminders.
Schedule::command('billing:notify-overdue-invoices --limit=500')->dailyAt('06:00');

// Generate upcoming platform license invoices and evaluate expired licenses.
Schedule::command('platform:process-licensing')->dailyAt('06:15');

// Remove retained AI chat content daily; the command supports --dry-run for review.
Schedule::command('ai:prune-messages')->dailyAt('03:15');

