<?php

namespace App\Modules\Customers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Router;
use App\Models\Subscription;
use App\Modules\Customers\Repositories\CustomerRepository;
use App\Modules\Customers\Requests\CustomerRequest;
use App\Modules\Customers\Services\CustomerService;
use App\Services\Radius\PPPoESyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(
        protected CustomerRepository $repository,
        protected CustomerService $service
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $connectionType = $request->query('connection_type');
        $view = $request->query('view');
        $routerId = $request->query('router_id');
        $userId = $request->query('user') ?? $request->query('subscriber_id');
        $tab = $request->query('tab', 'all');

        $customers = $this->repository->getAllPaginated(15, $search, $status, $connectionType, $view, $routerId);
        $plans = Plan::all();
        $routers = Router::all();
        $counts = $this->repository->getCountsByStatus();

        $selectedSubscriber = null;
        if ($userId) {
            $selectedSubscriber = $this->repository->findWithFullProfile($userId);
        }

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'customers' => $customers,
                'counts' => $counts,
                'selectedSubscriber' => $selectedSubscriber,
            ]);
        }

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'plans' => $plans,
            'routers' => $routers,
            'filters' => [
                'search' => $search ?? '',
                'status' => $status ?? '',
                'connection_type' => $connectionType ?? '',
                'view' => $view ?? '',
                'router_id' => $routerId ?? '',
                'user' => $userId ?? '',
                'tab' => $tab,
            ],
            'counts' => $counts,
            'selectedSubscriber' => $selectedSubscriber,
        ]);
    }

    public function show(Request $request, Customer $customer): Response|JsonResponse
    {
        $subscriber = $this->repository->findWithFullProfile($customer->id);

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'subscriber' => $subscriber,
            ]);
        }

        $plans = Plan::all();
        $routers = Router::all();
        $counts = $this->repository->getCountsByStatus();

        return Inertia::render('Customers/Index', [
            'customers' => $this->repository->getAllPaginated(15),
            'plans' => $plans,
            'routers' => $routers,
            'filters' => [
                'search' => '',
                'status' => '',
                'connection_type' => '',
                'view' => '',
                'router_id' => '',
                'user' => $customer->id,
                'tab' => 'profile',
            ],
            'counts' => $counts,
            'selectedSubscriber' => $subscriber,
        ]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $this->service->createCustomer($request->validated());

        return redirect()->back()->with('success', 'Subscriber account registered successfully.');
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->service->updateCustomer($customer, $request->validated());

        return redirect()->back()->with('success', 'Subscriber profile updated successfully.');
    }

    public function extendValidity(Request $request, Customer $customer): RedirectResponse|JsonResponse
    {
        $request->validate([
            'hours' => 'nullable|numeric|min:0.5',
            'days' => 'nullable|numeric|min:1',
            'reason' => 'nullable|string|max:255',
        ]);

        $sub = $customer->activeSubscription ?? $customer->latestSubscription;

        $hoursToAdd = 0;
        if ($request->filled('hours')) {
            $hoursToAdd = (float) $request->input('hours');
        } elseif ($request->filled('days')) {
            $hoursToAdd = (float) $request->input('days') * 24;
        } else {
            $hoursToAdd = 24; // Default 1 day
        }

        if (!$sub) {
            $plan = $customer->plan ?? Plan::first();
            $sub = Subscription::create([
                'tenant_id' => $customer->tenant_id,
                'customer_id' => $customer->id,
                'plan_id' => $plan?->id ?? 1,
                'status' => 'active',
                'starts_at' => now(),
                'expires_at' => now()->addHours($hoursToAdd),
            ]);
        } else {
            $baseTime = ($sub->expires_at && $sub->expires_at->isFuture()) ? $sub->expires_at : now();
            $sub->update([
                'status' => 'active',
                'expires_at' => $baseTime->addHours($hoursToAdd),
            ]);
        }

        // Reactivate customer if suspended
        if ($customer->status !== 'active') {
            $customer->update(['status' => 'active']);
        }

        $readable = $hoursToAdd >= 24 
            ? round($hoursToAdd / 24, 1) . ' day(s)' 
            : $hoursToAdd . ' hour(s)';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Successfully extended validity by {$readable} for {$customer->name}.",
                'expires_at' => $sub->expires_at->toIso8601String(),
            ]);
        }

        return redirect()->back()->with('success', "Extended validity by {$readable} for {$customer->name}.");
    }

    public function changePackage(Request $request, Customer $customer): RedirectResponse|JsonResponse
    {
        $request->validate([
            'plan_id' => 'required|exists:plans,id',
            'apply_mode' => 'nullable|in:immediate,next_cycle',
        ]);

        $plan = Plan::findOrFail($request->input('plan_id'));
        $sub = $customer->activeSubscription ?? $customer->latestSubscription;

        if ($sub) {
            $sub->update(['plan_id' => $plan->id]);
        } else {
            Subscription::create([
                'tenant_id' => $customer->tenant_id,
                'customer_id' => $customer->id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => now(),
                'expires_at' => now()->addMonth(),
            ]);
        }

        // Sync with FreeRADIUS if subscriber has PPPoE service
        $pppoe = $customer->networkServices()->whereHas('pppoeService')->first()?->pppoeService;
        if ($pppoe) {
            try {
                $syncService = app(PPPoESyncService::class);
                $syncService->sync($pppoe);
            } catch (\Exception $e) {
                // Ignore background sync errors
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Package successfully changed to {$plan->name}.",
                'plan' => $plan,
            ]);
        }

        return redirect()->back()->with('success', "Package successfully changed to {$plan->name}.");
    }

    public function compensate(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'hours' => 'required|numeric|min:0.5',
            'target' => 'required|in:selected,at_risk,all_active,hotspot,pppoe,expiring_soon',
            'customer_ids' => 'nullable|array',
            'reason' => 'nullable|string|max:255',
        ]);

        $hours = (float) $request->input('hours');
        $target = $request->input('target');
        $customerIds = $request->input('customer_ids', []);

        $query = Customer::query();
        if ($target === 'selected' && !empty($customerIds)) {
            $query->whereIn('id', $customerIds);
        } elseif ($target === 'hotspot') {
            $query->where('connection_type', 'hotspot');
        } elseif ($target === 'pppoe') {
            $query->where('connection_type', 'pppoe');
        } elseif ($target === 'expiring_soon') {
            $query->whereHas('subscriptions', function ($sq) {
                $sq->where('status', 'active')
                   ->whereBetween('expires_at', [now(), now()->addDays(7)]);
            });
        } elseif ($target === 'at_risk') {
            $thirtyDaysAgo = now()->subDays(30);
            $query->where('status', 'active')
                  ->where(function ($q) use ($thirtyDaysAgo) {
                      $q->whereDoesntHave('payments', function ($pq) use ($thirtyDaysAgo) {
                          $pq->where('created_at', '>=', $thirtyDaysAgo);
                      })
                      ->orWhereHas('subscriptions', function ($sq) {
                          $sq->where('expires_at', '<', now());
                      });
                  });
        } elseif ($target === 'all_active') {
            $query->where('status', 'active');
        }

        $affectedCount = 0;
        $customers = $query->get();

        foreach ($customers as $cust) {
            $sub = $cust->activeSubscription ?? $cust->latestSubscription;
            if ($sub) {
                $baseTime = ($sub->expires_at && $sub->expires_at->isFuture()) ? $sub->expires_at : now();
                $sub->update([
                    'status' => 'active',
                    'expires_at' => $baseTime->addHours($hours),
                ]);
                $affectedCount++;
            }
        }

        $readable = $hours >= 24 ? round($hours / 24, 1) . ' day(s)' : "{$hours} hour(s)";
        $msg = "Successfully compensated {$affectedCount} subscriber(s) with {$readable} of service.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'affected_count' => $affectedCount,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    public function storeNote(Request $request, Customer $customer): JsonResponse|RedirectResponse
    {
        $request->validate([
            'note' => 'required|string|max:2000',
        ]);

        $note = \App\Models\CustomerNote::create([
            'tenant_id' => $customer->tenant_id,
            'customer_id' => $customer->id,
            'user_id' => auth()->id(),
            'author_name' => auth()->user()?->name ?? 'Admin',
            'note' => trim($request->input('note')),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Note recorded successfully.',
                'note' => [
                    'id' => $note->id,
                    'author_name' => $note->author_name,
                    'note' => $note->note,
                    'created_at_formatted' => $note->created_at->format('M d, Y · h:i A'),
                    'created_at_relative' => $note->created_at->diffForHumans(),
                ],
            ]);
        }

        return redirect()->back()->with('success', 'Note recorded successfully.');
    }

    public function sendSms(Request $request, Customer $customer): JsonResponse|RedirectResponse
    {
        $request->validate([
            'message' => 'required|string|max:500',
        ]);

        $phone = $customer->phone;
        if (!$phone) {
            return response()->json(['success' => false, 'message' => 'Subscriber does not have a valid phone number.'], 422);
        }

        $message  = trim($request->input('message'));
        $tenantId = (int) $customer->tenant_id;

        // Use SmsSendService so wallet reserve → debit (on success) / refund (on failure) runs correctly
        /** @var \App\Modules\Outreach\Services\SmsSendService $smsSendService */
        $smsSendService = app(\App\Modules\Outreach\Services\SmsSendService::class);
        $result         = $smsSendService->sendSingle($tenantId, $phone, $message, null, $customer->id);
        $smsRequest     = $result['sms_request'];

        if ($request->wantsJson()) {
            // Return fresh wallet balance so the top-bar updates immediately on the frontend
            /** @var \App\Modules\Outreach\Services\SmsWalletService $walletService */
            $walletService = app(\App\Modules\Outreach\Services\SmsWalletService::class);
            $wallet        = $walletService->getBalance($tenantId);

            return response()->json([
                'success' => $result['success'],
                'message' => $result['message'],
                'wallet'  => $wallet,
                'sms'     => $smsRequest ? [
                    'id'                   => $smsRequest->id,
                    'recipient'            => $smsRequest->recipient,
                    'sender_id'            => $smsRequest->sender_id,
                    'message'              => $smsRequest->message,
                    'status'               => $smsRequest->status,
                    'delivery_status'      => $smsRequest->delivery_status,
                    'created_at_formatted' => $smsRequest->created_at->format('M d, Y · h:i A'),
                    'created_at_relative'  => $smsRequest->created_at->diffForHumans(),
                ] : null,
            ], $result['success'] ? 200 : 422);
        }

        return redirect()->back()->with('success', $result['message'] ?? 'SMS dispatched successfully.');
    }

    public function toggleStatus(Request $request, Customer $customer): RedirectResponse
    {
        $request->validate([
            'status' => ['required', 'in:active,suspended,pending'],
        ]);

        $this->service->updateStatus($customer, $request->input('status'));

        return redirect()->back()->with('success', "Subscriber status updated to {$customer->status}.");
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $this->service->deleteCustomer($customer);

        return redirect()->back()->with('success', 'Subscriber account removed successfully.');
    }
}

