<?php

namespace App\Modules\Leads\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    public function index(Request $request): Response
    {
        $stage = $request->query('stage');
        $search = $request->query('search');

        $query = Lead::with(['interestedPlan', 'assignedTo'])->latest();

        if ($stage && $stage !== 'all') {
            $query->where('stage', $stage);
        }
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $leads = $query->paginate(15)->withQueryString();

        return Inertia::render('Leads/Index', [
            'leads'  => $leads,
            'plans'  => Plan::active()->get(['id', 'name', 'access_type', 'price']),
            'stages' => Lead::$stages,
            'filters'=> ['stage' => $stage ?? 'all', 'search' => $search ?? ''],
            'counts' => [
                'all'       => Lead::count(),
                'new'       => Lead::where('stage', 'new')->count(),
                'active'    => Lead::whereNotIn('stage', ['converted', 'lost'])->count(),
                'converted' => Lead::where('stage', 'converted')->count(),
                'lost'      => Lead::where('stage', 'lost')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'                      => 'required|string|max:150',
            'phone'                     => 'nullable|string|max:30',
            'email'                     => 'nullable|email|max:150',
            'address'                   => 'nullable|string',
            'stage'                     => 'required|in:new,contacted,interested,quoted,converted,lost',
            'preferred_connection_type' => 'nullable|in:pppoe,hotspot',
            'interested_plan_id'        => 'nullable|exists:plans,id',
            'notes'                     => 'nullable|string',
            'source'                    => 'nullable|string|max:80',
        ]);

        $data['tenant_id'] = $request->user()?->tenant_id ?? \App\Models\Tenant::first()?->id;
        Lead::create($data);

        return back()->with('success', 'Lead added to pipeline.');
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'name'                      => 'sometimes|string|max:150',
            'phone'                     => 'nullable|string|max:30',
            'email'                     => 'nullable|email|max:150',
            'address'                   => 'nullable|string',
            'id_number'                 => 'nullable|string|max:50',
            'stage'                     => 'sometimes|in:new,contacted,interested,quoted,converted,lost',
            'preferred_connection_type' => 'nullable|in:pppoe,hotspot',
            'interested_plan_id'        => 'nullable|exists:plans,id',
            'notes'                     => 'nullable|string',
            'source'                    => 'nullable|string|max:80',
        ]);

        $lead->update($data);

        return back()->with('success', 'Lead updated.');
    }

    /** Convert a lead into a full Subscriber (Customer) */
    public function convert(Lead $lead): RedirectResponse
    {
        if ($lead->is_converted) {
            return back()->with('error', 'Lead already converted.');
        }

        $customer = Customer::create([
            'tenant_id'       => $lead->tenant_id,
            'name'            => $lead->name,
            'phone'           => $lead->phone,
            'email'           => $lead->email,
            'address'         => $lead->address,
            'id_number'       => $lead->id_number,
            'connection_type' => $lead->preferred_connection_type ?? 'pppoe',
            'account_number'  => strtoupper(substr($lead->preferred_connection_type ?? 'ALP', 0, 3)) . '-' . rand(10000, 99999),
            'status'          => 'pending',
        ]);

        $lead->update([
            'stage'                 => 'converted',
            'converted_customer_id' => $customer->id,
            'converted_at'          => now(),
        ]);

        return redirect()->route('subscribers.index')->with('success', "Lead \"{$lead->name}\" converted to Subscriber #{$customer->account_number}.");
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        $lead->delete();
        return back()->with('success', 'Lead removed from pipeline.');
    }
}
