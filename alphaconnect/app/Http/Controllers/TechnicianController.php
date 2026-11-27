<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTechnicianRequest;
use App\Http\Requests\UpdateTechnicianRequest;
use App\Models\Technician;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TechnicianController extends Controller
{
    public function store(StoreTechnicianRequest $request): RedirectResponse
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;

        $data = $request->validated();
        $data['tenant_id'] = $tenantId;

        $technician = Technician::create($data);

        return back()->with('success', "Technician '{$technician->name}' registered successfully.");
    }

    public function update(UpdateTechnicianRequest $request, Technician $technician): RedirectResponse
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;
        if ((int) $technician->tenant_id !== (int) $tenantId) {
            abort(403, 'Unauthorized tenant access.');
        }

        $technician->update($request->validated());

        return back()->with('success', "Technician '{$technician->name}' updated successfully.");
    }

    public function toggleStatus(Request $request, Technician $technician): RedirectResponse
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;
        if ((int) $technician->tenant_id !== (int) $tenantId) {
            abort(403, 'Unauthorized tenant access.');
        }

        $newStatus = $technician->status === 'active' ? 'inactive' : 'active';
        $technician->update(['status' => $newStatus]);

        return back()->with('success', "Technician '{$technician->name}' is now {$newStatus}.");
    }

    public function destroy(Request $request, Technician $technician): RedirectResponse
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;
        if ((int) $technician->tenant_id !== (int) $tenantId) {
            abort(403, 'Unauthorized tenant access.');
        }

        $assignedCount = $technician->tickets()->count();
        if ($assignedCount > 0) {
            $technician->update(['status' => 'inactive']);
            return back()->with('success', "Technician has {$assignedCount} associated ticket(s) and was deactivated instead of deleted.");
        }

        $technician->delete();
        return back()->with('success', 'Technician deleted successfully.');
    }
}

