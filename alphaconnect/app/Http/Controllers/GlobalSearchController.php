<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\HotspotService;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PPPoEService;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\TransActionKe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        $tenantId = $this->tenantId($request);

        if (mb_strlen($query) < 2) {
            return response()->json(['results' => []]);
        }

        $term = '%' . addcslashes($query, '%_') . '%';
        $results = collect();

        Customer::where('tenant_id', $tenantId)
            ->where(function ($builder) use ($term) {
                $builder->where('name', 'like', $term)
                    ->orWhere('account_number', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('id_number', 'like', $term);
            })
            ->limit(5)
            ->get(['id', 'name', 'account_number', 'phone', 'connection_type'])
            ->each(function (Customer $customer) use ($results) {
                $results->push($this->result(
                    'subscriber',
                    $customer->name,
                    trim(($customer->account_number ?: 'Subscriber') . ' • ' . ($customer->phone ?: $customer->connection_type)),
                    route('customers.index', ['search' => $customer->name]),
                ));
            });

        PPPoEService::where('tenant_id', $tenantId)
            ->where(function ($builder) use ($term) {
                $builder->where('username', 'like', $term)
                    ->orWhere('radius_username', 'like', $term)
                    ->orWhere('static_ip', 'like', $term)
                    ->orWhere('mac_address', 'like', $term);
            })
            ->limit(5)
            ->get(['id', 'username', 'radius_username', 'static_ip', 'mac_address'])
            ->each(function (PPPoEService $service) use ($results) {
                $results->push($this->result(
                    'pppoe',
                    $service->username ?: $service->radius_username,
                    trim(($service->static_ip ?: 'No IP') . ' • ' . ($service->mac_address ?: 'No MAC')),
                    route('pppoe.index'),
                ));
            });

        HotspotService::where('tenant_id', $tenantId)
            ->where(function ($builder) use ($term) {
                $builder->where('username', 'like', $term)
                    ->orWhere('radius_username', 'like', $term)
                    ->orWhere('mac_address', 'like', $term)
                    ->orWhere('voucher_code', 'like', $term);
            })
            ->limit(5)
            ->get(['id', 'username', 'radius_username', 'mac_address', 'voucher_code'])
            ->each(function (HotspotService $service) use ($results) {
                $results->push($this->result(
                    'hotspot',
                    $service->username ?: $service->radius_username,
                    trim(($service->mac_address ?: 'No MAC') . ' • Voucher: ' . ($service->voucher_code ?: 'None')),
                    route('hotspot.sessions.index'),
                ));
            });

        Router::where('tenant_id', $tenantId)
            ->where(function ($builder) use ($term) {
                $builder->where('name', 'like', $term)
                    ->orWhere('hostname', 'like', $term)
                    ->orWhere('management_ip', 'like', $term)
                    ->orWhere('api_username', 'like', $term);
            })
            ->limit(5)
            ->get(['id', 'name', 'hostname', 'management_ip', 'status'])
            ->each(function (Router $router) use ($results) {
                $results->push($this->result(
                    'router',
                    $router->name,
                    trim(($router->management_ip ?: $router->hostname ?: 'No endpoint') . ' • ' . $router->status),
                    route('routers.index', ['search' => $router->name]),
                ));
            });

        Invoice::where('tenant_id', $tenantId)
            ->where(function ($builder) use ($term, $tenantId) {
                $builder->where('invoice_number', 'like', $term)
                    ->orWhereHas('customer', function ($customerQuery) use ($term, $tenantId) {
                        $customerQuery->where('tenant_id', $tenantId)
                            ->where(function ($customer) use ($term) {
                                $customer->where('name', 'like', $term)
                                    ->orWhere('account_number', 'like', $term);
                            });
                    });
            })
            ->limit(5)
            ->get(['id', 'invoice_number', 'total_amount', 'status'])
            ->each(function (Invoice $invoice) use ($results) {
                $results->push($this->result(
                    'invoice',
                    $invoice->invoice_number,
                    'KES ' . number_format((float) $invoice->total_amount, 2) . ' • ' . $invoice->status,
                    route('invoices.index', ['search' => $invoice->invoice_number]),
                ));
            });

        Payment::where('tenant_id', $tenantId)
            ->where(function ($builder) use ($term) {
                $builder->where('mpesa_receipt_number', 'like', $term)
                    ->orWhere('phone_number', 'like', $term)
                    ->orWhere('transaction_ref', 'like', $term);
            })
            ->limit(5)
            ->get(['id', 'invoice_id', 'amount', 'payment_method', 'transaction_ref', 'mpesa_receipt_number', 'status'])
            ->each(function (Payment $payment) use ($results) {
                $reference = $payment->mpesa_receipt_number ?: ($payment->transaction_ref ?: 'Payment #' . $payment->id);
                $results->push($this->result(
                    'payment',
                    $reference,
                    'KES ' . number_format((float) $payment->amount, 2) . ' • ' . $payment->status,
                    route('invoices.index', ['search' => $reference]),
                ));
            });

        TransActionKe::where('tenant_id', $tenantId)
            ->where(function ($builder) use ($term) {
                $builder->where('trans_id', 'like', $term)
                    ->orWhere('mpesa_receipt_number', 'like', $term)
                    ->orWhere('invoice_number', 'like', $term)
                    ->orWhere('msisdn', 'like', $term)
                    ->orWhere('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term);
            })
            ->limit(5)
            ->get(['id', 'trans_id', 'mpesa_receipt_number', 'invoice_number', 'msisdn', 'trans_amount', 'status'])
            ->each(function (TransActionKe $transaction) use ($results) {
                $reference = $transaction->mpesa_receipt_number ?: ($transaction->trans_id ?: 'Transaction #' . $transaction->id);
                $results->push($this->result(
                    'transaction',
                    $reference,
                    'KES ' . number_format((float) $transaction->trans_amount, 2) . ' • ' . $transaction->status,
                    route('invoices.index', ['search' => $reference]),
                ));
            });

        $results->push(...$this->operatorResults($tenantId, $term));

        return response()->json(['results' => $results->take(30)->values()]);
    }

    private function operatorResults(int $tenantId, string $term): array
    {
        return TenantUser::query()
            ->join('users', 'users.id', '=', 'tenant_users.user_id')
            ->where('tenant_users.tenant_id', $tenantId)
            ->where('tenant_users.status', 'active')
            ->where(function ($builder) use ($term) {
                $builder->where('users.name', 'like', $term)
                    ->orWhere('users.email', 'like', $term);
            })
            ->limit(5)
            ->get(['users.id', 'users.name', 'users.email'])
            ->map(fn ($user) => $this->result(
                'operator',
                $user->name,
                $user->email,
                route('profile.edit'),
            ))
            ->all();
    }

    private function result(string $type, string $label, string $subtitle, string $url): array
    {
        return compact('type', 'label', 'subtitle', 'url');
    }

    private function tenantId(Request $request): int
    {
        $user = $request->user();
        $tenantId = $user?->current_tenant_id ?? $user?->tenant_id;

        if (!$tenantId && $user) {
            $tenantId = TenantUser::where('user_id', $user->id)
                ->where('status', 'active')
                ->value('tenant_id');
        }

        if (!$tenantId && Tenant::count() === 1) {
            $tenantId = Tenant::value('id');
        }

        abort_unless($tenantId, 403, 'No active tenant is available for this account.');

        return (int) $tenantId;
    }

}