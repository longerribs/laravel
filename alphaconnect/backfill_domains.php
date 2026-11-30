<?php
// One-time backfill: create domains rows for existing tenants
require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$tenants = App\Models\Tenant::all();
$created = 0;
$skipped = 0;

foreach ($tenants as $t) {
    $domain = $t->slug . '.alphaconnect.co.ke';
    [$record, $wasCreated] = [
        App\Models\Domain::firstOrCreate(
            ['domain' => $domain],
            ['tenant_id' => $t->id, 'is_primary' => true]
        ),
        false,
    ];

    // Check if it was actually created
    if ($record->wasRecentlyCreated) {
        $created++;
        echo "  CREATED  {$domain} (tenant #{$t->id})\n";
    } else {
        $skipped++;
        echo "  EXISTS   {$domain}\n";
    }
}

echo "\nDone. Created: {$created}, Already existed: {$skipped}, Total domains: " . App\Models\Domain::count() . "\n";

