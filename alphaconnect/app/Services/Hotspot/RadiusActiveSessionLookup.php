<?php

namespace App\Services\Hotspot;

use App\Models\HotspotAccountingSession;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class RadiusActiveSessionLookup
{
    private const MAX_ACCOUNTING_ROWS = 500;

    /**
     * Reject if RADIUS has an open session or a stopped session not yet reflected
     * in the application's per-session high-water marks.
     */
    public function hasUnreconciledSession(
        string $username,
        string $nasIp,
        ?CarbonInterface $accessStartedAt,
        int $hotspotAccessId
    ): bool {
        $connection = DB::connection('radius');
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('Cumulative authorization requires a timeout-capable MySQL RADIUS lookup.');
        }

        $timeoutMs = (int) config('hotspot.radius_authorization_query_timeout_ms', 1000);
        if ($timeoutMs < 1 || $timeoutMs > 3000) {
            throw new RuntimeException('Cumulative authorization RADIUS lookup timeout is not within the allowed bound.');
        }

        $columns = Schema::connection('radius')->getColumnListing('radacct');
        $selectColumns = [
            'acctuniqueid',
            'acctstoptime',
            'acctsessiontime',
            'acctinputoctets',
            'acctoutputoctets',
        ];
        $hasInputGigawords = in_array('acctinputgigawords', $columns, true);
        $hasOutputGigawords = in_array('acctoutputgigawords', $columns, true);
        if ($hasInputGigawords) {
            $selectColumns[] = 'acctinputgigawords';
        }
        if ($hasOutputGigawords) {
            $selectColumns[] = 'acctoutputgigawords';
        }

        try {
            $connection->statement('SET SESSION max_execution_time = '.$timeoutMs);
        } catch (\Throwable) {
            // MariaDB / older MySQL fallback relies on optimizer hint below
        }

        $query = $connection
            ->table('radacct')
            ->where('username', $username)
            ->where('nasipaddress', $nasIp);

        if ($accessStartedAt) {
            $query->where('acctstarttime', '>=', $accessStartedAt);
        }

        $orderColumn = in_array('radacctid', $columns, true)
            ? 'radacctid'
            : (in_array('id', $columns, true) ? 'id' : 'acctstarttime');

        $rows = $query
            ->orderBy($orderColumn)
            ->limit(self::MAX_ACCOUNTING_ROWS + 1)
            ->selectRaw('/*+ MAX_EXECUTION_TIME('.$timeoutMs.') */ '.implode(', ', $selectColumns))
            ->get();

        if ($rows->count() > self::MAX_ACCOUNTING_ROWS || $rows->contains(fn ($row) => $row->acctstoptime === null)) {
            return true;
        }

        if ($rows->isEmpty()) {
            return false;
        }

        $sessions = HotspotAccountingSession::query()
            ->where('hotspot_access_id', $hotspotAccessId)
            ->where('nas_identity', $nasIp)
            ->where('username', $username)
            ->whereIn('acctuniqueid', $rows->pluck('acctuniqueid')->unique()->values())
            ->get()
            ->keyBy('acctuniqueid');

        foreach ($rows as $row) {
            $session = $sessions->get((string) $row->acctuniqueid);
            $inputOctets = (int) ($row->acctinputoctets ?? 0)
                + ($hasInputGigawords ? (int) ($row->acctinputgigawords ?? 0) * 4294967296 : 0);
            $outputOctets = (int) ($row->acctoutputoctets ?? 0)
                + ($hasOutputGigawords ? (int) ($row->acctoutputgigawords ?? 0) * 4294967296 : 0);

            if (! $session
                || ! $session->is_stopped
                || ! $session->last_acct_at
                || Carbon::parse($row->acctstoptime)->greaterThan($session->last_acct_at)
                || (int) ($row->acctsessiontime ?? 0) > (int) $session->observed_session_seconds
                || $inputOctets > (int) $session->observed_input_octets
                || $outputOctets > (int) $session->observed_output_octets) {
                return true;
            }
        }

        return false;
    }
}
