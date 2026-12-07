<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'is_super_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_super_admin')->default(false)->after('password');
            });
        }

        if (Schema::hasTable('sms_topup_transactions')) {
            Schema::table('sms_topup_transactions', function (Blueprint $table) {
                if (! Schema::hasColumn('sms_topup_transactions', 'provider_amount')) {
                    $table->decimal('provider_amount', 10, 2)->nullable()->after('amount');
                }
                if (! Schema::hasColumn('sms_topup_transactions', 'callback_source_ip')) {
                    $table->string('callback_source_ip', 45)->nullable()->after('callback_payload');
                }
            });

            $this->deduplicateColumn('sms_topup_transactions', 'checkout_request_id', 64);
            $this->deduplicateColumn('sms_topup_transactions', 'mpesa_receipt_number', 64);

            Schema::table('sms_topup_transactions', function (Blueprint $table) {
                if ($this->hasIndex('sms_topup_transactions', 'sms_topup_transactions_checkout_request_id_index')) {
                    $table->dropIndex('sms_topup_transactions_checkout_request_id_index');
                }
                if ($this->hasIndex('sms_topup_transactions', 'sms_topup_transactions_mpesa_receipt_number_index')) {
                    $table->dropIndex('sms_topup_transactions_mpesa_receipt_number_index');
                }

                if (! $this->hasIndex('sms_topup_transactions', 'sms_topup_transactions_checkout_request_id_unique')) {
                    $table->unique('checkout_request_id', 'sms_topup_transactions_checkout_request_id_unique');
                }
                if (! $this->hasIndex('sms_topup_transactions', 'sms_topup_transactions_mpesa_receipt_number_unique')) {
                    $table->unique('mpesa_receipt_number', 'sms_topup_transactions_mpesa_receipt_number_unique');
                }
            });
        }

        if (Schema::hasTable('sms_wallet_ledger')) {
            $this->deduplicateLedgerReferences();

            Schema::table('sms_wallet_ledger', function (Blueprint $table) {
                if (! $this->hasIndex('sms_wallet_ledger', 'sms_wallet_ledger_tenant_type_ref_unique')) {
                    $table->unique(['tenant_id', 'entry_type', 'reference'], 'sms_wallet_ledger_tenant_type_ref_unique');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sms_wallet_ledger')) {
            Schema::table('sms_wallet_ledger', function (Blueprint $table) {
                if ($this->hasIndex('sms_wallet_ledger', 'sms_wallet_ledger_tenant_type_ref_unique')) {
                    $table->dropUnique('sms_wallet_ledger_tenant_type_ref_unique');
                }
            });
        }

        if (Schema::hasTable('sms_topup_transactions')) {
            Schema::table('sms_topup_transactions', function (Blueprint $table) {
                if ($this->hasIndex('sms_topup_transactions', 'sms_topup_transactions_checkout_request_id_unique')) {
                    $table->dropUnique('sms_topup_transactions_checkout_request_id_unique');
                    $table->index('checkout_request_id', 'sms_topup_transactions_checkout_request_id_index');
                }
                if ($this->hasIndex('sms_topup_transactions', 'sms_topup_transactions_mpesa_receipt_number_unique')) {
                    $table->dropUnique('sms_topup_transactions_mpesa_receipt_number_unique');
                    $table->index('mpesa_receipt_number', 'sms_topup_transactions_mpesa_receipt_number_index');
                }
                if (Schema::hasColumn('sms_topup_transactions', 'callback_source_ip')) {
                    $table->dropColumn('callback_source_ip');
                }
                if (Schema::hasColumn('sms_topup_transactions', 'provider_amount')) {
                    $table->dropColumn('provider_amount');
                }
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'is_super_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_super_admin');
            });
        }
    }

    private function deduplicateColumn(string $table, string $column, int $maxLength): void
    {
        $duplicates = DB::table($table)
            ->select($column)
            ->whereNotNull($column)
            ->groupBy($column)
            ->havingRaw('COUNT(*) > 1')
            ->pluck($column);

        foreach ($duplicates as $value) {
            $ids = DB::table($table)
                ->where($column, $value)
                ->orderBy('id')
                ->pluck('id');

            // Keep the earliest row intact; suffix subsequent duplicates.
            foreach ($ids->skip(1) as $id) {
                $suffix = '_dup_' . $id;
                $newValue = substr((string) $value, 0, max(1, $maxLength - strlen($suffix))) . $suffix;
                DB::table($table)->where('id', $id)->update([$column => $newValue]);
            }
        }
    }

    private function deduplicateLedgerReferences(): void
    {
        $duplicates = DB::table('sms_wallet_ledger')
            ->select('tenant_id', 'entry_type', 'reference')
            ->whereNotNull('reference')
            ->groupBy('tenant_id', 'entry_type', 'reference')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            $ids = DB::table('sms_wallet_ledger')
                ->where('tenant_id', $dup->tenant_id)
                ->where('entry_type', $dup->entry_type)
                ->where('reference', $dup->reference)
                ->orderBy('id')
                ->pluck('id');

            foreach ($ids->skip(1) as $id) {
                $suffix = '_dup_' . $id;
                $newRef = substr((string) $dup->reference, 0, max(1, 128 - strlen($suffix))) . $suffix;
                DB::table('sms_wallet_ledger')->where('id', $id)->update(['reference' => $newRef]);
            }
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        $indexes = Schema::getIndexes($table);
        foreach ($indexes as $index) {
            if (($index['name'] ?? null) === $indexName) {
                return true;
            }
        }

        return false;
    }
};

