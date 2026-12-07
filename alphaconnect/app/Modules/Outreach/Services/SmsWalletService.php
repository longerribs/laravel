<?php

namespace App\Modules\Outreach\Services;

use App\Models\SmsWallet;
use App\Models\SmsWalletLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SmsWalletService
 *
 * Handles atomic SMS unit wallet accounting, reservations, debits, credits,
 * and ledger audit trails per tenant.
 */
class SmsWalletService
{
    /**
     * Retrieve or initialize an SMS wallet for a given tenant.
     *
     * @param int $tenantId
     * @return SmsWallet
     */
    public function getOrCreateWallet(int $tenantId): SmsWallet
    {
        return SmsWallet::firstOrCreate(
            ['tenant_id' => $tenantId],
            ['balance_units' => 0.0000, 'reserved_units' => 0.0000]
        );
    }

    /**
     * Get wallet balance snapshot for a tenant.
     *
     * @param int $tenantId
     * @return array
     */
    public function getBalance(int $tenantId): array
    {
        $wallet = $this->getOrCreateWallet($tenantId);

        return [
            'tenant_id' => $tenantId,
            'balance_units' => (float) $wallet->balance_units,
            'reserved_units' => (float) $wallet->reserved_units,
            'available_units' => (float) $wallet->available_units,
        ];
    }

    /**
     * Reserve units prior to sending an SMS batch or message.
     * Prevents race conditions by locking the wallet row.
     *
     * @param int $tenantId
     * @param float $units
     * @param string $reference
     * @param string $note
     * @return bool
     */
    public function reserveUnits(int $tenantId, float $units, string $reference = '', string $note = ''): bool
    {
        if ($units <= 0) {
            return true;
        }

        return DB::transaction(function () use ($tenantId, $units, $reference, $note) {
            $wallet = SmsWallet::where('tenant_id', $tenantId)->lockForUpdate()->first();

            if (!$wallet) {
                $wallet = SmsWallet::create([
                    'tenant_id' => $tenantId,
                    'balance_units' => 0.0000,
                    'reserved_units' => 0.0000,
                ]);
            }

            // Check if available balance is sufficient
            if ($wallet->available_units < $units) {
                Log::warning("SmsWalletService: Insufficient balance for tenant {$tenantId}. Required: {$units}, Available: {$wallet->available_units}");
                return false;
            }

            // Increment reserved bucket
            $wallet->reserved_units += $units;
            $wallet->save();

            // Record reservation in ledger
            SmsWalletLedger::create([
                'tenant_id' => $tenantId,
                'entry_type' => 'reserved',
                'units' => $units,
                'reference' => $reference,
                'note' => $note ?: "Reserved {$units} units for SMS request {$reference}",
            ]);

            return true;
        });
    }

    /**
     * Debit wallet balance directly (used after provider acceptance/delivery).
     *
     * @param int $tenantId
     * @param float $units
     * @param string $reference
     * @param string $note
     * @param bool $wasReserved Whether these units were previously held in reserved_units
     * @return bool
     */
    public function debitUnits(int $tenantId, float $units, string $reference = '', string $note = '', bool $wasReserved = true): bool
    {
        if ($units <= 0) {
            return true;
        }

        return DB::transaction(function () use ($tenantId, $units, $reference, $note, $wasReserved) {
            $wallet = SmsWallet::where('tenant_id', $tenantId)->lockForUpdate()->first();

            if (!$wallet) {
                Log::error("SmsWalletService: Wallet not found for tenant {$tenantId} during debit.");
                return false;
            }

            // Deduct from balance
            $wallet->balance_units = max(0.0, (float) $wallet->balance_units - $units);

            if ($wasReserved) {
                $wallet->reserved_units = max(0.0, (float) $wallet->reserved_units - $units);
            }

            $wallet->save();

            // Record debit in ledger
            SmsWalletLedger::create([
                'tenant_id' => $tenantId,
                'entry_type' => 'debit',
                'units' => $units,
                'reference' => $reference,
                'note' => $note ?: "SMS delivered/accepted - {$units} units debited",
            ]);

            return true;
        });
    }

    /**
     * Refund reserved or debited units on delivery failure or cancellation.
     *
     * @param int $tenantId
     * @param float $units
     * @param string $reference
     * @param string $reason
     * @param bool $wasReserved Whether these units were in the reserved bucket
     * @return bool
     */
    public function refundUnits(int $tenantId, float $units, string $reference = '', string $reason = '', bool $wasReserved = true): bool
    {
        if ($units <= 0) {
            return true;
        }

        return DB::transaction(function () use ($tenantId, $units, $reference, $reason, $wasReserved) {
            $wallet = SmsWallet::where('tenant_id', $tenantId)->lockForUpdate()->first();

            if (!$wallet) {
                return false;
            }

            if ($wasReserved) {
                // If units were only reserved, we simply release the reservation
                $wallet->reserved_units = max(0.0, (float) $wallet->reserved_units - $units);
            } else {
                // If units were already deducted from balance, restore balance
                $wallet->balance_units += $units;
            }

            $wallet->save();

            // Record refund in ledger
            SmsWalletLedger::create([
                'tenant_id' => $tenantId,
                'entry_type' => 'refund',
                'units' => $units,
                'reference' => $reference,
                'note' => $reason ?: "SMS failed - {$units} units refunded/released",
            ]);

            return true;
        });
    }

    /**
     * Credit wallet with new units (e.g. via M-Pesa topup or admin award).
     *
     * @param int $tenantId
     * @param float $units
     * @param string $reference
     * @param string $note
     * @return bool
     */
    public function creditUnits(int $tenantId, float $units, string $reference = '', string $note = ''): bool
    {
        if ($units <= 0) {
            return false;
        }

        return DB::transaction(function () use ($tenantId, $units, $reference, $note) {
            $wallet = SmsWallet::firstOrCreate(
                ['tenant_id' => $tenantId],
                ['balance_units' => 0.0000, 'reserved_units' => 0.0000]
            );

            // Lock row for update before checking ledger idempotency
            $wallet = SmsWallet::where('id', $wallet->id)->lockForUpdate()->first();

            if ($reference !== '') {
                $alreadyCredited = SmsWalletLedger::where('tenant_id', $tenantId)
                    ->where('entry_type', 'credit')
                    ->where('reference', $reference)
                    ->exists();

                if ($alreadyCredited) {
                    Log::info("SmsWalletService: Duplicate credit skipped for tenant {$tenantId} with reference [{$reference}]");
                    return false;
                }
            }

            $wallet->balance_units += $units;
            $wallet->save();

            // Record credit in ledger
            SmsWalletLedger::create([
                'tenant_id' => $tenantId,
                'entry_type' => 'credit',
                'units' => $units,
                'reference' => $reference !== '' ? $reference : null,
                'note' => $note ?: "Wallet topup - {$units} units credited",
            ]);

            Log::info("SmsWalletService: Credited {$units} units to tenant {$tenantId}. New balance: {$wallet->balance_units}");
            return true;
        });
    }

    /**
     * Get paginated wallet ledger for a tenant.
     *
     * @param int $tenantId
     * @param int $limit
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getLedger(int $tenantId, int $limit = 20)
    {
        return SmsWalletLedger::where('tenant_id', $tenantId)
            ->latest('created_at')
            ->paginate($limit);
    }
}
