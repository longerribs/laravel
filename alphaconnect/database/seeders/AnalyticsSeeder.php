<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TransActionKe;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * AnalyticsSeeder
 *
 * Seeds a clean, compact, balanced dataset for tenant_id = 16 (AlphaConnect Test ISP).
 * - Modest, realistic amounts (~5 - 20 KES per transaction/subscription)
 * - Low row count (~14 customers, ~55 invoices, ~75 payments across 12 months)
 * - Evenly spread across all months without artificial spikes on October
 * - Fully auditable: every transaction has a corresponding payment record
 */
class AnalyticsSeeder extends Seeder
{
    private int $tenantId = 16;
    private array $pppoePlanIds = [14];
    private array $hotspotPlanIds = [6, 9, 10, 11];
    private string $timezone = 'Africa/Nairobi';

    public function run(): void
    {
        $this->command->info('=== AnalyticsSeeder starting (compact & balanced) for tenant_id=' . $this->tenantId . ' ===');

        // Ensure Plan 14 has realistic modest test price
        $plan = Plan::where('tenant_id', $this->tenantId)->find($this->pppoePlanIds[0]);
        if ($plan) {
            $plan->update(['price' => 20.00]);
        }

        $this->command->info('>> Seeding PPPoE subscribers (9 customers, evenly spread)...');
        $this->seedPPPoESubscribers();

        $this->command->info('>> Seeding Hotspot transactions (5 customers, 2-3 tx/month)...');
        $this->seedHotspotTransactions();

        $this->command->info('Done! Compact AnalyticsSeeder complete.');
    }

    // -----------------------------------------------------------------------
    // PPPoE Subscribers, Subscriptions, Invoices & Payments
    // -----------------------------------------------------------------------

    private function seedPPPoESubscribers(): void
    {
        $now = Carbon::now($this->timezone);
        $planId = $this->pppoePlanIds[0];
        $planPrice = 20.00;

        // Cohort A: 4 Long-standing active subscribers (started 9-10 months ago)
        $longStanding = [
            ['name' => 'James Mwangi',  'phone' => '0722100001', 'email' => 'james.m@gmail.com',  'months' => 10],
            ['name' => 'Grace Wanjiku', 'phone' => '0722100002', 'email' => 'grace.w@gmail.com',  'months' => 10],
            ['name' => 'Peter Otieno',  'phone' => '0733100003', 'email' => 'peter.o@gmail.com',  'months' => 9],
            ['name' => 'Faith Njoroge', 'phone' => '0733100004', 'email' => 'faith.n@gmail.com',  'months' => 9],
        ];

        foreach ($longStanding as $idx => $d) {
            $start = $now->copy()->subMonths($d['months'])->startOfMonth();
            $cust = $this->upsertCustomer($d['name'], $d['phone'], $d['email'], 'pppoe', 'active', $start);
            $sub  = $this->upsertSubscription($cust->id, $planId, $start, null, 'active', $now);
            $this->seedSubscriberBillingHistory($cust, $sub, $start, $now, $planPrice, $idx);
        }

        // Cohort B: 2 Churned subscribers (active 4-5 months then cancelled)
        $churned = [
            ['name' => 'Kevin Odhiambo', 'phone' => '0722200001', 'email' => 'kevin.o@gmail.com', 'started' => 8, 'ended' => 4],
            ['name' => 'Lucy Ndungu',    'phone' => '0733200002', 'email' => 'lucy.n@gmail.com',  'started' => 7, 'ended' => 3],
        ];

        foreach ($churned as $d) {
            $start  = $now->copy()->subMonths($d['started'])->startOfMonth();
            $cancel = $now->copy()->subMonths($d['ended'])->endOfMonth();
            $cust = $this->upsertCustomer($d['name'], $d['phone'], $d['email'], 'pppoe', 'terminated', $start);
            $sub  = $this->upsertSubscription($cust->id, $planId, $start, $cancel, 'cancelled', $cancel);
            $this->seedSubscriberBillingHistory($cust, $sub, $start, $cancel, $planPrice, null, false);
        }

        // Cohort C: 1 Reactivated subscriber (active, stopped, rejoined)
        $reactivated = [
            ['name' => 'Alice Odhiambo', 'phone' => '0722300001', 'email' => 'alice.o@gmail.com', 'fs' => 9, 'fe' => 5, 'rs' => 2],
        ];

        foreach ($reactivated as $idx => $d) {
            $firstStart  = $now->copy()->subMonths($d['fs'])->startOfMonth();
            $firstEnd    = $now->copy()->subMonths($d['fe'])->endOfMonth();
            $rejoinStart = $now->copy()->subMonths($d['rs'])->startOfMonth();

            $cust = $this->upsertCustomer($d['name'], $d['phone'], $d['email'], 'pppoe', 'active', $firstStart);
            $subOld = $this->upsertSubscription($cust->id, $planId, $firstStart, $firstEnd, 'cancelled', $firstEnd);
            $this->seedSubscriberBillingHistory($cust, $subOld, $firstStart, $firstEnd, $planPrice, null, false);

            $subNew = $this->upsertSubscription($cust->id, $planId, $rejoinStart, null, 'active', $now);
            $this->seedSubscriberBillingHistory($cust, $subNew, $rejoinStart, $now, $planPrice, 10);
        }

        // Cohort D: 2 Recent acquisitions
        $newSubs = [
            ['name' => 'Esther Wanjiku', 'phone' => '0722400001', 'email' => 'esther.w@gmail.com', 'ago' => 2],
            ['name' => 'John Opiyo',     'phone' => '0733400002', 'email' => 'john.o@gmail.com',   'ago' => 1],
        ];

        foreach ($newSubs as $idx => $d) {
            $start = $now->copy()->subMonths($d['ago'])->startOfMonth();
            $cust = $this->upsertCustomer($d['name'], $d['phone'], $d['email'], 'pppoe', 'active', $start);
            $sub  = $this->upsertSubscription($cust->id, $planId, $start, null, 'active', $now);
            $this->seedSubscriberBillingHistory($cust, $sub, $start, $now, $planPrice, $idx + 20);
        }

        $invCount = Invoice::where('tenant_id', $this->tenantId)->count();
        $payCount = Payment::where('tenant_id', $this->tenantId)->count();
        $this->command->info("   PPPoE complete: Invoices={$invCount}, Payments={$payCount}");
    }

    private function seedSubscriberBillingHistory(
        Customer $cust,
        Subscription $sub,
        Carbon $start,
        Carbon $end,
        float $amount,
        ?int $varianceIndex = null,
        bool $isActiveToday = true
    ): void {
        $now = Carbon::now($this->timezone);
        $cursor = $start->copy()->startOfMonth();

        while ($cursor->lte($end)) {
            $isCurrentMonth = ($cursor->year === $now->year && $cursor->month === $now->month);
            $invNum = 'INV-' . $cursor->format('Ym') . '-' . str_pad($cust->id, 4, '0', STR_PAD_LEFT);

            $status = 'paid';
            if ($isCurrentMonth && $isActiveToday && $varianceIndex !== null) {
                // 1 pending and 1 overdue for current month
                if ($varianceIndex === 1) {
                    $status = 'pending';
                } elseif ($varianceIndex === 21) {
                    $status = 'overdue';
                }
            }

            $dueDate = $cursor->copy()->addDays(5);
            $paidAt = ($status === 'paid')
                ? $cursor->copy()->addDays(rand(1, 4))->setTime(rand(9, 17), rand(0, 59))
                : null;

            $invoice = Invoice::create([
                'tenant_id'       => $this->tenantId,
                'customer_id'     => $cust->id,
                'subscription_id' => $sub->id,
                'invoice_number'  => $invNum,
                'amount'          => $amount,
                'tax_amount'      => 0.00,
                'total_amount'    => $amount,
                'due_date'        => $dueDate,
                'status'          => $status,
                'paid_at'         => $paidAt,
                'created_at'      => $cursor,
                'updated_at'      => $paidAt ?? $cursor,
            ]);

            if ($status === 'paid' && $paidAt) {
                Payment::create([
                    'tenant_id'            => $this->tenantId,
                    'invoice_id'           => $invoice->id,
                    'customer_id'          => $cust->id,
                    'amount'               => $amount,
                    'payment_method'       => 'mpesa',
                    'mpesa_receipt_number' => 'R' . strtoupper(Str::random(9)),
                    'phone_number'         => $cust->phone,
                    'transaction_ref'      => 'MPS-' . strtoupper(Str::random(8)),
                    'status'               => 'completed',
                    'paid_at'              => $paidAt,
                    'created_at'           => $paidAt,
                    'updated_at'           => $paidAt,
                ]);
            }

            $cursor->addMonth()->startOfMonth();
        }
    }

    // -----------------------------------------------------------------------
    // Hotspot Transactions & Mirror Payments (Evenly Spread)
    // -----------------------------------------------------------------------

    private function seedHotspotTransactions(): void
    {
        $now = Carbon::now($this->timezone);
        $pool = $this->buildHotspotPool($now);

        // Evenly spread 2-3 purchases per month across the last 10 months
        for ($m = 9; $m >= 0; $m--) {
            $monthStart = $now->copy()->subMonths($m)->startOfMonth();
            $monthEnd   = ($m === 0) ? $now->copy() : $now->copy()->subMonths($m)->endOfMonth();

            // 2 to 3 distinct purchases in this month
            $txCount = ($m === 0) ? 2 : rand(2, 3);
            for ($k = 0; $k < $txCount; $k++) {
                $identity = $pool[$k % count($pool)];
                $txTime   = $this->randomTime($monthStart, $monthEnd);
                $planId   = $this->hotspotPlanIds[$k % count($this->hotspotPlanIds)];
                $plan     = Plan::find($planId);
                $amount   = $plan ? (float) $plan->price : 6.0;

                $this->insertHotspotTx($identity, $planId, $amount, $txTime);
            }
        }

        // 1 Reactivation scenario: customer was silent > 65 days then returned 2 days ago
        $reactivator = $pool[4];
        $this->insertHotspotTx($reactivator, 6, 20.0, $now->copy()->subDays(68));
        $this->insertHotspotTx($reactivator, 6, 20.0, $now->copy()->subDays(2));

        $totalTx  = TransActionKe::where('tenant_id', $this->tenantId)->where('status', 'completed')->count();
        $totalPay = Payment::where('tenant_id', $this->tenantId)->count();
        $this->command->info("   Hotspot complete: TX={$totalTx}, Total Payments in DB={$totalPay}");
    }

    private function buildHotspotPool(Carbon $now): array
    {
        $pool = [];
        $users = [
            ['name' => 'Tom Githinji',   'phone' => '254720500001', 'email' => 'tom.g@gmail.com'],
            ['name' => 'Cate Mwende',    'phone' => '254733500002', 'email' => 'cate.m@gmail.com'],
            ['name' => 'Hassan Abdi',    'phone' => '254720500003', 'email' => 'hassan.a@gmail.com'],
            ['name' => 'Linet Jepkoech', 'phone' => '254733500004', 'email' => 'linet.j@gmail.com'],
            ['name' => 'Eric Muriithi',  'phone' => '254720500005', 'email' => 'eric.m@gmail.com'],
        ];

        foreach ($users as $u) {
            $cust = $this->upsertCustomer($u['name'], $u['phone'], $u['email'], 'hotspot', 'active', $now->copy()->subMonths(10));
            $pool[] = ['customer_id' => $cust->id, 'msisdn' => $u['phone'], 'name' => $u['name']];
        }

        return $pool;
    }

    private function insertHotspotTx(array $identity, int $planId, float $amount, Carbon $txTime): void
    {
        $transId = 'TXN' . strtoupper(Str::random(8));
        $receipt = 'MPR' . strtoupper(Str::random(6));

        $tx = TransActionKe::create([
            'tenant_id'            => $this->tenantId,
            'customer_id'          => $identity['customer_id'],
            'plan_id'              => $planId,
            'transaction_type'     => 'hotspot_purchase',
            'trans_id'             => $transId,
            'mpesa_receipt_number' => $receipt,
            'trans_time'           => $txTime,
            'trans_amount'         => $amount,
            'business_short_code'  => '174379',
            'bill_ref_number'      => 'HS-' . $planId,
            'msisdn'               => $identity['msisdn'],
            'first_name'           => explode(' ', $identity['name'])[0] ?? 'Client',
            'status'               => 'completed',
            'provider_result_code' => '0',
            'provider_result_desc' => 'The service request is processed successfully.',
            'created_at'           => $txTime,
            'updated_at'           => $txTime,
        ]);

        Payment::create([
            'tenant_id'            => $this->tenantId,
            'customer_id'          => $identity['customer_id'],
            'amount'               => $amount,
            'payment_method'       => 'mpesa',
            'mpesa_receipt_number' => $receipt,
            'phone_number'         => $identity['msisdn'],
            'transaction_ref'      => 'TXN-' . $tx->id,
            'status'               => 'completed',
            'paid_at'              => $txTime,
            'created_at'           => $txTime,
            'updated_at'           => $txTime,
            'transaction_id'       => $tx->id,
        ]);
    }

    private function upsertCustomer(
        string $name, string $phone, string $email,
        string $connectionType, string $status, Carbon $createdAt
    ): Customer {
        return Customer::firstOrCreate(
            ['tenant_id' => $this->tenantId, 'phone' => $phone],
            [
                'account_number'  => 'AC-' . strtoupper(Str::random(6)),
                'name'            => $name,
                'email'           => $email,
                'connection_type' => $connectionType,
                'status'          => $status,
                'created_at'      => $createdAt,
                'updated_at'      => $createdAt,
            ]
        );
    }

    private function upsertSubscription(
        int $customerId, int $planId, Carbon $startsAt,
        ?Carbon $expiresAt, string $status, Carbon $updatedAt
    ): Subscription {
        $sub = Subscription::where('tenant_id', $this->tenantId)
            ->where('customer_id', $customerId)
            ->where('plan_id', $planId)
            ->where('starts_at', $startsAt)
            ->first();

        if ($sub) return $sub;

        return Subscription::create([
            'tenant_id'   => $this->tenantId,
            'customer_id' => $customerId,
            'plan_id'     => $planId,
            'status'      => $status,
            'auto_renew'  => ($status === 'active'),
            'starts_at'   => $startsAt,
            'expires_at'  => $expiresAt,
            'created_at'  => $startsAt,
            'updated_at'  => $updatedAt,
        ]);
    }

    private function randomTime(Carbon $start, Carbon $end): Carbon
    {
        $startTs = $start->timestamp;
        $endTs   = $end->timestamp;
        if ($endTs <= $startTs) return $start->copy();
        return Carbon::createFromTimestamp(rand($startTs, $endTs), $this->timezone);
    }
}
