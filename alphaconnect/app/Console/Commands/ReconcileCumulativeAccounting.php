<?php

namespace App\Console\Commands;

use App\Models\HotspotAccess;
use App\Services\Hotspot\CumulativeAccountingReconciler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ReconcileCumulativeAccounting extends Command
{
    protected $signature = 'hotspot:reconcile-accounting {--limit=100 : Access and accounting page size}';

    protected $description = 'Reconcile FreeRADIUS radacct accounting records into active cumulative HotspotAccess balances';

    public function handle(CumulativeAccountingReconciler $reconciler): int
    {
        try {
            if (! Schema::connection('radius')->hasTable('radacct')) {
                Log::error('Cumulative accounting poll failed: radius.radacct table is unavailable.');
                $this->error('Cumulative accounting poll failed: radius.radacct table is unavailable.');

                return self::FAILURE;
            }

            $columns = Schema::connection('radius')->getColumnListing('radacct');
        } catch (Throwable $e) {
            Log::error('Cumulative accounting poll could not inspect radius.radacct.', [
                'exception' => $e->getMessage(),
            ]);
            $this->error('Cumulative accounting poll could not inspect radius.radacct.');

            return self::FAILURE;
        }

        $requiredColumns = [
            'radacctid', 'acctuniqueid', 'nasipaddress', 'username', 'acctstarttime',
            'acctsessiontime', 'acctinputoctets', 'acctoutputoctets', 'acctstoptime', 'acctupdatetime', 'class',
        ];
        $missingColumns = array_diff($requiredColumns, $columns);
        if ($missingColumns !== []) {
            Log::error('Cumulative accounting poll failed: radacct schema is missing required columns.', [
                'missing_columns' => array_values($missingColumns),
            ]);
            $this->error('Cumulative accounting poll failed: radacct schema is missing required columns.');

            return self::FAILURE;
        }

        $pageSize = max(1, (int) $this->option('limit'));
        $select = $requiredColumns;
        foreach (['acctinputgigawords', 'acctoutputgigawords'] as $optionalColumn) {
            if (in_array($optionalColumn, $columns, true)) {
                $select[] = $optionalColumn;
            }
        }

        $stats = ['records' => 0, 'skipped' => 0, 'failed' => 0];

        HotspotAccess::query()
            ->where('status', 'active')
            ->where('time_policy', 'cumulative')
            ->whereNotNull('username')
            ->with(['site.router', 'router'])
            ->chunkById($pageSize, function ($accesses) use ($reconciler, $pageSize, $select, &$stats) {
                foreach ($accesses as $access) {
                    if ($access->username !== 'hotspot_access_'.$access->id) {
                        $stats['skipped']++;
                        Log::warning('Cumulative accounting access has no unique per-access RADIUS username.', [
                            'access_id' => $access->id,
                        ]);

                        continue;
                    }

                    $site = $access->site;
                    $router = $site?->router;
                    if (! $site || ! $router
                        || (int) $site->tenant_id !== (int) $access->tenant_id
                        || ($access->router_id && (int) $access->router_id !== (int) $router->id)
                        || blank($router->nas_ip)) {
                        $stats['skipped']++;
                        Log::warning('Cumulative accounting access has no verified site/NAS mapping.', [
                            'access_id' => $access->id,
                            'site_id' => $access->site_id,
                        ]);

                        continue;
                    }

                    $query = DB::connection('radius')
                        ->table('radacct')
                        ->where('username', $access->username);
                    if ($access->starts_at) {
                        $query->where('acctstarttime', '>=', $access->starts_at);
                    }

                    $query->orderBy('radacctid')->chunkById($pageSize, function ($rows) use ($reconciler, $access, $router, $select, &$stats) {
                        foreach ($rows as $row) {
                            if ((string) $row->nasipaddress !== (string) $router->nas_ip) {
                                $stats['skipped']++;
                                Log::warning('Cumulative accounting row NAS does not match the access router.', [
                                    'access_id' => $access->id,
                                    'radacctid' => $row->radacctid,
                                    'nasipaddress' => $row->nasipaddress,
                                ]);

                                continue;
                            }

                            $inputOctets = (int) ($row->acctinputoctets ?? 0);
                            $outputOctets = (int) ($row->acctoutputoctets ?? 0);
                            if (in_array('acctinputgigawords', $select, true)) {
                                $inputOctets += (int) ($row->acctinputgigawords ?? 0) * 4294967296;
                            }
                            if (in_array('acctoutputgigawords', $select, true)) {
                                $outputOctets += (int) ($row->acctoutputgigawords ?? 0) * 4294967296;
                            }

                            try {
                                $reconciler->reconcile($access, [
                                    'nas_identity' => (string) $row->nasipaddress,
                                    'acctuniqueid' => (string) $row->acctuniqueid,
                                    'username' => (string) $row->username,
                                    'session_seconds' => (int) ($row->acctsessiontime ?? 0),
                                    'input_octets' => $inputOctets,
                                    'output_octets' => $outputOctets,
                                    'authorization_class' => (string) ($row->class ?? ''),
                                    'is_stopped' => $row->acctstoptime !== null,
                                    'acct_at' => $row->acctstoptime ?? $row->acctupdatetime ?? now(),
                                ]);
                                $stats['records']++;
                            } catch (Throwable $e) {
                                $stats['failed']++;
                                Log::error('Cumulative accounting row reconciliation failed.', [
                                    'access_id' => $access->id,
                                    'radacctid' => $row->radacctid,
                                    'exception' => $e->getMessage(),
                                ]);
                            }
                        }
                    }, 'radacctid');
                }
            });

        $this->info("Reconciled {$stats['records']} accounting record(s); skipped {$stats['skipped']}; failed {$stats['failed']}.");

        return $stats['skipped'] === 0 && $stats['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
