<?php

namespace App\Services\PPPoE;

use App\Models\PPPoEService;
use App\Models\NetworkService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Crypt;
use Carbon\Carbon;
use Exception;

/**
 * PPPoESyncService
 *
 * Orchestrates synchronization between AlphaConnect billing database
 * and FreeRADIUS authentication/accounting database.
 *
 * This service keeps RADIUS tables (radcheck, radreply, radusergroup) in sync
 * with the billing-side PPPoEService model without modifying the RADIUS database schema.
 *
 * Key operations:
 * - provision() : Create new PPPoE user in RADIUS (on new service creation)
 * - suspend() : Mask password or add walled-garden reply (on service suspension)
 * - reactivate() : Restore password, remove blocks (on service reactivation)
 * - deprovision() : Hard delete from RADIUS (on service termination)
 * - validateSync() : Check if RADIUS state matches billing DB (for reconciliation)
 */
class PPPoESyncService
{
    // RADIUS database connection name
    const RADIUS_CONNECTION = 'radius';

    // RADIUS table names
    const TABLE_RADCHECK = 'radcheck';
    const TABLE_RADREPLY = 'radreply';
    const TABLE_RADUSERGROUP = 'radusergroup';
    const TABLE_RADGROUPREPLY = 'radgroupreply';

    // RADIUS group for all PPPoE services
    const DEFAULT_PPPOE_GROUP = 'pppoe_default';

    /**
     * Provision a new PPPoE service to RADIUS (create credentials & attributes)
     */
    public function provision(PPPoEService $service): array
    {
        $startTime = microtime(true);
        $log = [
            'action' => 'provision',
            'status' => 'success',
            'username' => $service->username,
            'details' => [
                'radius_tables' => [],
            ],
            'error_message' => null,
            'duration_ms' => 0,
        ];

        try {
            DB::beginTransaction();

            $username = $service->username;
            $password = $this->getDecryptedPassword($service->password_encrypted);

            // 1. Sync to radcheck (authentication: Cleartext-Password)
            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADCHECK)
                ->updateOrInsert(
                    ['username' => $username, 'attribute' => 'Cleartext-Password'],
                    [
                        'op' => ':=',
                        'value' => $password,
                    ]
                );
            $log['details']['radius_tables'][] = self::TABLE_RADCHECK;

            // 2. Sync to radreply (authorization: IP assignment, MAC locking)
            $replies = $this->buildRadreplyAttributes($service);
            foreach ($replies as $reply) {
                DB::connection(self::RADIUS_CONNECTION)
                    ->table(self::TABLE_RADREPLY)
                    ->updateOrInsert(
                        ['username' => $username, 'attribute' => $reply['attribute']],
                        [
                            'op' => $reply['op'],
                            'value' => $reply['value'],
                        ]
                    );
            }
            if (!empty($replies)) {
                $log['details']['radius_tables'][] = self::TABLE_RADREPLY;
            }

            // 3. Sync to radusergroup (map to default PPPoE group)
            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADUSERGROUP)
                ->updateOrInsert(
                    ['username' => $username, 'groupname' => self::DEFAULT_PPPOE_GROUP],
                    ['priority' => 1]
                );
            $log['details']['radius_tables'][] = self::TABLE_RADUSERGROUP;

            DB::commit();

            $this->logSync($service, $log);

            return ['success' => true, 'message' => "PPPoE service '{$username}' provisioned to RADIUS"];
        } catch (Exception $e) {
            DB::rollBack();

            $log['status'] = 'failed';
            $log['error_message'] = $e->getMessage();
            $this->logSync($service, $log);

            Log::error('PPPoE Provision Failed', [
                'username' => $service->username,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        } finally {
            $log['duration_ms'] = round((microtime(true) - $startTime) * 1000);
        }
    }

    /**
     * Suspend a PPPoE service (mask password, optionally add walled-garden)
     */
    public function suspend(PPPoEService $service): array
    {
        $startTime = microtime(true);
        $log = [
            'action' => 'suspend',
            'status' => 'success',
            'username' => $service->username,
            'details' => [
                'radius_tables' => [],
            ],
            'error_message' => null,
        ];

        try {
            DB::beginTransaction();

            $username = $service->username;

            // Option 1: Hard block - delete password from radcheck
            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADCHECK)
                ->where('username', $username)
                ->where('attribute', 'Cleartext-Password')
                ->delete();

            // Option 2: Add walled-garden reply (informational message)
            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADREPLY)
                ->updateOrInsert(
                    ['username' => $username, 'attribute' => 'Reply-Message'],
                    [
                        'op' => ':=',
                        'value' => 'Account suspended. Please contact support.',
                    ]
                );

            $log['details']['radius_tables'] = [self::TABLE_RADCHECK, self::TABLE_RADREPLY];

            DB::commit();
            $this->logSync($service, $log);

            return ['success' => true, 'message' => "PPPoE service '{$username}' suspended"];
        } catch (Exception $e) {
            DB::rollBack();
            $log['status'] = 'failed';
            $log['error_message'] = $e->getMessage();
            $this->logSync($service, $log);

            Log::error('PPPoE Suspend Failed', ['username' => $service->username, 'error' => $e->getMessage()]);
            throw $e;
        } finally {
            $log['duration_ms'] = round((microtime(true) - $startTime) * 1000);
        }
    }

    /**
     * Reactivate a suspended PPPoE service (restore password)
     */
    public function reactivate(PPPoEService $service): array
    {
        $startTime = microtime(true);
        $log = [
            'action' => 'reactivate',
            'status' => 'success',
            'username' => $service->username,
            'details' => ['radius_tables' => []],
            'error_message' => null,
        ];

        try {
            DB::beginTransaction();

            $username = $service->username;
            $password = $this->getDecryptedPassword($service->password_encrypted);

            // 1. Re-insert Cleartext-Password
            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADCHECK)
                ->updateOrInsert(
                    ['username' => $username, 'attribute' => 'Cleartext-Password'],
                    [
                        'op' => ':=',
                        'value' => $password,
                    ]
                );

            // 2. Remove suspension messages from radreply
            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADREPLY)
                ->where('username', $username)
                ->where('attribute', 'Reply-Message')
                ->delete();

            $log['details']['radius_tables'] = [self::TABLE_RADCHECK, self::TABLE_RADREPLY];

            DB::commit();
            $this->logSync($service, $log);

            return ['success' => true, 'message' => "PPPoE service '{$username}' reactivated"];
        } catch (Exception $e) {
            DB::rollBack();
            $log['status'] = 'failed';
            $log['error_message'] = $e->getMessage();
            $this->logSync($service, $log);

            Log::error('PPPoE Reactivate Failed', ['username' => $service->username, 'error' => $e->getMessage()]);
            throw $e;
        } finally {
            $log['duration_ms'] = round((microtime(true) - $startTime) * 1000);
        }
    }

    /**
     * Deprovision a PPPoE service (hard delete from RADIUS)
     */
    public function deprovision(PPPoEService $service): array
    {
        $startTime = microtime(true);
        $log = [
            'action' => 'deprovision',
            'status' => 'success',
            'username' => $service->username,
            'details' => ['radius_tables' => []],
            'error_message' => null,
        ];

        try {
            DB::beginTransaction();

            $username = $service->username;

            // Delete from all RADIUS tables for this username
            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADCHECK)
                ->where('username', $username)
                ->delete();

            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADREPLY)
                ->where('username', $username)
                ->delete();

            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADUSERGROUP)
                ->where('username', $username)
                ->delete();

            $log['details']['radius_tables'] = [self::TABLE_RADCHECK, self::TABLE_RADREPLY, self::TABLE_RADUSERGROUP];

            DB::commit();
            $this->logSync($service, $log);

            return ['success' => true, 'message' => "PPPoE service '{$username}' deprovisioned (hard delete)"];
        } catch (Exception $e) {
            DB::rollBack();
            $log['status'] = 'failed';
            $log['error_message'] = $e->getMessage();
            $this->logSync($service, $log);

            Log::error('PPPoE Deprovision Failed', ['username' => $service->username, 'error' => $e->getMessage()]);
            throw $e;
        } finally {
            $log['duration_ms'] = round((microtime(true) - $startTime) * 1000);
        }
    }

    /**
     * Validate that RADIUS state matches billing database
     * Used for reconciliation and troubleshooting
     */
    public function validateSync(string $username): array
    {
        $log = [
            'action' => 'validate',
            'status' => 'success',
            'username' => $username,
            'details' => [],
            'error_message' => null,
        ];

        try {
            // Check billing DB
            $billing = PPPoEService::where('username', $username)->first();
            if (!$billing) {
                $log['status'] = 'failed';
                $log['error_message'] = "Username not found in billing database";
                return ['success' => false, 'log' => $log];
            }

            // Check RADIUS DB
            $radcheck = DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADCHECK)
                ->where('username', $username)
                ->where('attribute', 'Cleartext-Password')
                ->first();

            $radusergroup = DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADUSERGROUP)
                ->where('username', $username)
                ->first();

            // Validate
            $log['details']['billing_exists'] = true;
            $log['details']['radcheck_exists'] = (bool) $radcheck;
            $log['details']['radusergroup_exists'] = (bool) $radusergroup;
            $log['details']['in_sync'] = (bool) $radcheck && (bool) $radusergroup;

            if (!$log['details']['in_sync']) {
                $log['status'] = 'failed';
                $log['error_message'] = 'RADIUS state does not match billing database';
            }

            return ['success' => $log['details']['in_sync'], 'log' => $log];
        } catch (Exception $e) {
            $log['status'] = 'failed';
            $log['error_message'] = $e->getMessage();
            return ['success' => false, 'log' => $log];
        }
    }

    /**
     * Handle username change: delete old, create new
     */
    public function handleUsernameChange(PPPoEService $service, string $oldUsername): array
    {
        $log = [
            'action' => 'update_username',
            'status' => 'success',
            'username' => $service->username,
            'details' => ['old_username' => $oldUsername],
            'error_message' => null,
        ];

        try {
            DB::beginTransaction();

            // Delete all RADIUS entries for old username
            foreach ([self::TABLE_RADCHECK, self::TABLE_RADREPLY, self::TABLE_RADUSERGROUP] as $table) {
                DB::connection(self::RADIUS_CONNECTION)
                    ->table($table)
                    ->where('username', $oldUsername)
                    ->delete();
            }

            // Create new entries for new username
            $this->provision($service);

            DB::commit();
            $this->logSync($service, $log);

            return ['success' => true, 'message' => "Username updated: {$oldUsername} → {$service->username}"];
        } catch (Exception $e) {
            DB::rollBack();
            $log['status'] = 'failed';
            $log['error_message'] = $e->getMessage();
            $this->logSync($service, $log);

            Log::error('PPPoE Username Change Failed', ['old' => $oldUsername, 'new' => $service->username, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Handle password change: update radcheck
     */
    public function handlePasswordChange(PPPoEService $service): array
    {
        $log = [
            'action' => 'update_password',
            'status' => 'success',
            'username' => $service->username,
            'details' => [],
            'error_message' => null,
        ];

        try {
            $password = $this->getDecryptedPassword($service->password_encrypted);

            DB::connection(self::RADIUS_CONNECTION)
                ->table(self::TABLE_RADCHECK)
                ->updateOrInsert(
                    ['username' => $service->username, 'attribute' => 'Cleartext-Password'],
                    ['op' => ':=', 'value' => $password]
                );

            $this->logSync($service, $log);

            return ['success' => true, 'message' => "Password updated in RADIUS"];
        } catch (Exception $e) {
            $log['status'] = 'failed';
            $log['error_message'] = $e->getMessage();
            $this->logSync($service, $log);

            Log::error('PPPoE Password Update Failed', ['username' => $service->username, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Handle MAC address change: update radreply
     */
    public function handleMacChange(PPPoEService $service, ?string $oldMac = null): array
    {
        $log = [
            'action' => 'update_mac',
            'status' => 'success',
            'username' => $service->username,
            'details' => ['old_mac' => $oldMac, 'new_mac' => $service->mac_address],
            'error_message' => null,
        ];

        try {
            // Remove old MAC restriction if it existed
            if ($oldMac) {
                DB::connection(self::RADIUS_CONNECTION)
                    ->table(self::TABLE_RADREPLY)
                    ->where('username', $service->username)
                    ->where('attribute', 'Calling-Station-Id')
                    ->delete();
            }

            // Add new MAC restriction if provided
            if ($service->mac_address) {
                DB::connection(self::RADIUS_CONNECTION)
                    ->table(self::TABLE_RADREPLY)
                    ->updateOrInsert(
                        ['username' => $service->username, 'attribute' => 'Calling-Station-Id'],
                        ['op' => ':=', 'value' => $service->mac_address]
                    );
            }

            $this->logSync($service, $log);

            return ['success' => true, 'message' => "MAC address updated in RADIUS"];
        } catch (Exception $e) {
            $log['status'] = 'failed';
            $log['error_message'] = $e->getMessage();
            $this->logSync($service, $log);

            Log::error('PPPoE MAC Update Failed', ['username' => $service->username, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Handle static IP change: update radreply
     */
    public function handleStaticIpChange(PPPoEService $service, ?string $oldIp = null): array
    {
        $log = [
            'action' => 'update_ip',
            'status' => 'success',
            'username' => $service->username,
            'details' => ['old_ip' => $oldIp, 'new_ip' => $service->static_ip],
            'error_message' => null,
        ];

        try {
            // Remove old IP assignment if it existed
            if ($oldIp) {
                DB::connection(self::RADIUS_CONNECTION)
                    ->table(self::TABLE_RADREPLY)
                    ->where('username', $service->username)
                    ->where('attribute', 'Framed-IP-Address')
                    ->delete();
            }

            // Add new IP assignment if provided
            if ($service->static_ip) {
                DB::connection(self::RADIUS_CONNECTION)
                    ->table(self::TABLE_RADREPLY)
                    ->updateOrInsert(
                        ['username' => $service->username, 'attribute' => 'Framed-IP-Address'],
                        ['op' => ':=', 'value' => $service->static_ip]
                    );
            }

            $this->logSync($service, $log);

            return ['success' => true, 'message' => "Static IP updated in RADIUS"];
        } catch (Exception $e) {
            $log['status'] = 'failed';
            $log['error_message'] = $e->getMessage();
            $this->logSync($service, $log);

            Log::error('PPPoE IP Update Failed', ['username' => $service->username, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Build radreply attributes array based on PPPoEService fields
     */
    protected function buildRadreplyAttributes(PPPoEService $service): array
    {
        $replies = [];

        if ($service->static_ip) {
            $replies[] = [
                'attribute' => 'Framed-IP-Address',
                'op' => ':=',
                'value' => $service->static_ip,
            ];
        }

        if ($service->mac_address) {
            $replies[] = [
                'attribute' => 'Calling-Station-Id',
                'op' => ':=',
                'value' => $service->mac_address,
            ];
        }

        return $replies;
    }

    /**
     * Decrypt password from pppoe_services.password_encrypted
     * Assumes Laravel's Crypt with app key
     */
    protected function getDecryptedPassword(string $encrypted): string
    {
        try {
            return Crypt::decryptString($encrypted);
        } catch (Exception $e) {
            Log::error('Failed to decrypt PPPoE password', ['error' => $e->getMessage()]);
            throw new Exception('Password decryption failed: ' . $e->getMessage());
        }
    }

    /**
     * Log sync operation to pppoe_sync_logs table
     */
    protected function logSync(PPPoEService $service, array $log): void
    {
        try {
            DB::table('pppoe_sync_logs')->insert([
                'tenant_id' => $service->tenant_id,
                'pppoe_service_id' => $service->id,
                'user_id' => auth()->id(),
                'action' => $log['action'],
                'status' => $log['status'],
                'username' => $log['username'],
                'details' => json_encode($log['details']),
                'error_message' => $log['error_message'],
                'duration_ms' => $log['duration_ms'] ?? 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Exception $e) {
            Log::error('Failed to log PPPoE sync', ['error' => $e->getMessage()]);
            // Don't throw - logging failure shouldn't block sync
        }
    }
}
