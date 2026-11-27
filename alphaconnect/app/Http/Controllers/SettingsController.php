<?php

namespace App\Http\Controllers;

use App\Models\Technician;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;
        $tenant = Tenant::find($tenantId);

        $search = $request->query('search');
        $status = $request->query('status', 'all');

        $query = Technician::query()
            ->where('tenant_id', $tenantId)
            ->withCount(['tickets', 'openTickets'])
            ->latest();

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $technicians = $query->paginate(15)->withQueryString();

        $stats = [
            'total'    => Technician::where('tenant_id', $tenantId)->count(),
            'active'   => Technician::where('tenant_id', $tenantId)->where('status', 'active')->count(),
            'inactive' => Technician::where('tenant_id', $tenantId)->where('status', 'inactive')->count(),
        ];

        return Inertia::render('Settings/Index', [
            'tenant'      => $tenant,
            'technicians' => $technicians,
            'stats'       => $stats,
            'filters'     => [
                'search' => $search ?? '',
                'status' => $status,
                'tab'    => $request->query('tab', 'technicians'),
            ],
        ]);
    }
}

