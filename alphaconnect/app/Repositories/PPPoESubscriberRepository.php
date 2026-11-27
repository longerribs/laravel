<?php

namespace App\Repositories;

use App\Models\PPPoEService;
use App\Models\NetworkService;
use App\Models\Customer;
use App\Models\RadiusIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Pagination\LengthAwarePaginator;
use Exception;

/**
 * PPPoESubscriberRepository
 *
 * High-level CRUD repository for PPPoE subscriber management.
 * Handles creation, updates, suspension, reactivation, and termination
 * of PPPoE services while ensuring RADIUS synchronization via observers.
 *
 * All changes to PPPoEService model trigger observers that queue sync jobs
 * to keep FreeRADIUS radcheck/radreply/radusergroup in sync.
 */
class PPPoESubscriberRepository
{
    /**
     * Create a new PPPoE subscriber
     *
     * @param Customer $customer
     * @param array $data {
     *     @param string username
     *     @param string password
     *     @param string|null mac_address (optional, for MAC-locking)
     *     @param string|null static_ip (optional, for IP assignment)
     *     @param string|null service_name (optional)
     * }
     */
    public function create(Customer $customer, array $data): PPPoEService
    {
        DB::beginTransaction();
        try {
            // 1. Create NetworkService wrapper
            $networkService = NetworkService::create([
                'tenant_id' => $customer->tenant_id,
                'customer_id' => $customer->id,
                'subscription_id' => $customer->activeSubscription?->id,
                'access_type' => 'pppoe',
                'status' => 'active',
                'provision_status' => 'pending',
            ]);

            // 2. Create PPPoE service (password is encrypted)
            $pppoeService = PPPoEService::create([
                'tenant_id' => $customer->tenant_id,
                'network_service_id' => $networkService->id,
                'username' => $data['username'],
                'password_encrypted' => Crypt::encryptString($data['password']),
                'service_name' => $data['service_name'] ?? null,
                'mac_address' => $data['mac_address'] ?? null,
                'static_ip' => $data['static_ip'] ?? null,
                'radius_username' => $data['username'], // Same as username for simplicity
            ]);

            // 3. Create RadiusIdentity bridge record (optional, for multi-auth scenarios)
            RadiusIdentity::updateOrInsert(
                [
                    'tenant_id' => $customer->tenant_id,
                    'username' => $pppoeService->username,
                ],
                [
                    'customer_id' => $customer->id,
                    'network_service_id' => $networkService->id,
                    'radius_group' => 'pppoe_default',
                    'status' => 'active',
                ]
            );

            DB::commit();

            // PPPoEService creation will trigger observer → queue ProvisionPPPoEJob
            return $pppoeService;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update PPPoE subscriber (username, password, MAC, IP)
     */
    public function update(PPPoEService $service, array $data): PPPoEService
    {
        DB::beginTransaction();
        try {
            // Prepare update data (only set fields that are provided)
            $updateData = [];

            if (isset($data['username'])) {
                $updateData['username'] = $data['username'];
            }

            if (isset($data['password'])) {
                $updateData['password_encrypted'] = Crypt::encryptString($data['password']);
            }

            if (isset($data['mac_address'])) {
                $updateData['mac_address'] = $data['mac_address'];
            }

            if (isset($data['static_ip'])) {
                $updateData['static_ip'] = $data['static_ip'];
            }

            if (isset($data['service_name'])) {
                $updateData['service_name'] = $data['service_name'];
            }

            // Update the service (will trigger observer → queue re-provision)
            $service->update($updateData);

            // Update RadiusIdentity if username changed
            if (isset($data['username']) && $data['username'] !== $service->getOriginal('username')) {
                RadiusIdentity::where('username', $service->getOriginal('username'))
                    ->update(['username' => $data['username']]);
            }

            DB::commit();
            return $service->fresh();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Suspend a PPPoE subscriber (status → suspended)
     */
    public function suspend(PPPoEService $service): PPPoEService
    {
        $networkService = $service->networkService;

        if (!$networkService) {
            throw new Exception("PPPoE service has no linked NetworkService");
        }

        // Update status (will trigger observer → queue SuspendPPPoEJob)
        $networkService->update(['status' => 'suspended']);

        return $service->fresh();
    }

    /**
     * Reactivate a suspended PPPoE subscriber (status → active)
     */
    public function reactivate(PPPoEService $service): PPPoEService
    {
        $networkService = $service->networkService;

        if (!$networkService) {
            throw new Exception("PPPoE service has no linked NetworkService");
        }

        // Update status (will trigger observer → queue ReactivatePPPoEJob)
        $networkService->update(['status' => 'active']);

        return $service->fresh();
    }

    /**
     * Terminate a PPPoE subscriber (hard delete)
     */
    public function terminate(PPPoEService $service): bool
    {
        DB::beginTransaction();
        try {
            // Update status to terminated (will trigger observer → queue DeprovisionPPPoEJob)
            $service->networkService->update(['status' => 'terminated']);

            // Delete the PPPoE service (will trigger observer → queue DeprovisionPPPoEJob again, but safe)
            $service->delete();

            // Clean up RadiusIdentity
            RadiusIdentity::where('username', $service->username)->delete();

            DB::commit();
            return true;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Get all PPPoE subscribers (paginated)
     */
    public function getAll(int $tenantId, array $filters = [], int $perPage = 50): LengthAwarePaginator
    {
        $query = PPPoEService::query()
            ->where('tenant_id', $tenantId)
            ->with(['tenant', 'networkService', 'networkService.customer']);

        // Filter by status
        if (isset($filters['status'])) {
            $query->whereHas('networkService', fn($q) => $q->where('status', $filters['status']));
        }

        // Filter by customer
        if (isset($filters['customer_id'])) {
            $query->whereHas('networkService', fn($q) => $q->where('customer_id', $filters['customer_id']));
        }

        // Search by username
        if (isset($filters['search'])) {
            $query->where('username', 'like', "%{$filters['search']}%");
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }

    /**
     * Get PPPoE subscriber by ID
     */
    public function getById(int $id): ?PPPoEService
    {
        return PPPoEService::with([
            'tenant',
            'networkService',
            'networkService.customer',
            'networkService.subscription',
        ])->find($id);
    }

    /**
     * Get PPPoE subscribers for a specific customer
     */
    public function getByCustomerId(int $customerId): array
    {
        return PPPoEService::whereHas('networkService', fn($q) => $q->where('customer_id', $customerId))
            ->with(['networkService', 'networkService.customer'])
            ->orderByDesc('created_at')
            ->get()
            ->toArray();
    }

    /**
     * Get PPPoE subscriber by username
     */
    public function getByUsername(string $username, int $tenantId): ?PPPoEService
    {
        return PPPoEService::where('tenant_id', $tenantId)
            ->where('username', $username)
            ->with(['networkService', 'networkService.customer'])
            ->first();
    }

    /**
     * Check if username is available (unique per tenant)
     */
    public function isUsernameAvailable(string $username, int $tenantId, ?int $excludeId = null): bool
    {
        $query = PPPoEService::where('tenant_id', $tenantId)
            ->where('username', $username);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->count() === 0;
    }

    /**
     * Generate a unique username from customer name
     */
    public function generateUsername(Customer $customer, ?int $attempt = 0): string
    {
        $base = Str::slug(str_replace(' ', '', $customer->name), '');
        $base = substr($base, 0, 20); // Max 20 chars base

        $username = $attempt === 0 ? $base : "{$base}{$attempt}";

        if ($this->isUsernameAvailable($username, $customer->tenant_id)) {
            return $username;
        }

        return $this->generateUsername($customer, ($attempt ?? 0) + 1);
    }

    /**
     * Generate a secure random password
     */
    public function generatePassword(int $length = 16): string
    {
        return Str::random($length);
    }
}
