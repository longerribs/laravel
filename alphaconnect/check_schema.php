<?php
// Schema inspection for fixture creation
define('LARAVEL_START', microtime(true));
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

$tables = ['tenants', 'routers', 'hotspot_sites', 'plans', 'customers', 'hotspot_accesses', 'trans_actions_ke', 'payments'];
foreach ($tables as $tbl) {
    if (Schema::hasTable($tbl)) {
        echo "TABLE: {$tbl}\n";
        $cols = Schema::getColumnListing($tbl);
        // Get column types too
        $colDetails = DB::select("DESCRIBE `{$tbl}`");
        foreach ($colDetails as $col) {
            echo "  {$col->Field} | {$col->Type} | null={$col->Null} | default={$col->Default}\n";
        }
        echo "\n";
    } else {
        echo "TABLE: {$tbl} - DOES NOT EXIST\n\n";
    }
}
