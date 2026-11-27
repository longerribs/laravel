<?php
// Check existing tenants, plans, and sites to inform fixture creation
define('LARAVEL_START', microtime(true));
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Plan;
use App\Models\HotspotSite;
use Illuminate\Support\Facades\DB;

echo "=== EXISTING DATA SURVEY ===\n\n";

// Tenants
$tenants = DB::table('tenants')->get();
echo "TENANTS (" . $tenants->count() . "):\n";
foreach ($tenants as $t) {
    echo "  id={$t->id} name={$t->name} status={$t->status}\n";
}

// Existing plans (all)
echo "\nALL PLANS:\n";
$plans = Plan::orderBy('id')->get(['id', 'name', 'price', 'status', 'access_type', 'is_hotspot_visible', 'tenant_id']);
foreach ($plans as $p) {
    echo "  id={$p->id} name={$p->name} price={$p->price} status={$p->status} type={$p->access_type} hotspot_vis=" . ($p->is_hotspot_visible ? 'true' : 'false') . " tenant_id={$p->tenant_id}\n";
}

// Existing hotspot sites (all)
echo "\nALL HOTSPOT SITES:\n";
$sites = HotspotSite::orderBy('id')->get(['id', 'name', 'site_code', 'status', 'tenant_id', 'router_id']);
foreach ($sites as $s) {
    echo "  id={$s->id} name={$s->name} code={$s->site_code} status={$s->status} tenant_id={$s->tenant_id} router_id={$s->router_id}\n";
}

// Check plans table columns
echo "\nPLANS TABLE COLUMNS: " . implode(', ', \Illuminate\Support\Facades\Schema::getColumnListing('plans')) . "\n";

// Check hotspot_sites table columns
echo "\nHOTSPOT_SITES TABLE COLUMNS: " . implode(', ', \Illuminate\Support\Facades\Schema::getColumnListing('hotspot_sites')) . "\n";

echo "\n=== END SURVEY ===\n";
