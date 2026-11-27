<?php

namespace App\Modules\Network\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\EquipmentInventory;
use App\Models\Router;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EquipmentController extends Controller
{
    public function index(Request $request): Response
    {
        $type   = $request->query('type');
        $status = $request->query('status');
        $search = $request->query('search');

        $query = EquipmentInventory::with(['customer', 'router'])->latest();

        if ($type && $type !== 'all') {
            $query->where('type', $type);
        }
        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%")
                  ->orWhere('mac_address', 'like', "%{$search}%")
                  ->orWhere('brand', 'like', "%{$search}%")
                  ->orWhere('model', 'like', "%{$search}%");
            });
        }

        $equipment = $query->paginate(20)->withQueryString();

        return Inertia::render('Network/Equipment', [
            'equipment'  => $equipment,
            'types'      => EquipmentInventory::$types,
            'statuses'   => EquipmentInventory::$statuses,
            'customers'  => Customer::orderBy('name')->get(['id', 'name', 'account_number']),
            'routers'    => Router::orderBy('name')->get(['id', 'name']),
            'filters'    => ['type' => $type ?? 'all', 'status' => $status ?? 'all', 'search' => $search ?? ''],
            'counts'     => [
                'total'     => EquipmentInventory::count(),
                'available' => EquipmentInventory::available()->count(),
                'deployed'  => EquipmentInventory::deployed()->count(),
                'faulty'    => EquipmentInventory::faulty()->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'           => 'required|string|max:150',
            'serial_number'  => 'nullable|string|max:100|unique:equipment_inventory,serial_number',
            'mac_address'    => 'nullable|string|max:17',
            'type'           => 'required|in:' . implode(',', array_keys(EquipmentInventory::$types)),
            'brand'          => 'nullable|string|max:80',
            'model'          => 'nullable|string|max:100',
            'status'         => 'required|in:available,deployed,faulty,retired',
            'customer_id'    => 'nullable|exists:customers,id',
            'router_id'      => 'nullable|exists:routers,id',
            'location'       => 'nullable|string|max:200',
            'purchase_price' => 'nullable|numeric|min:0',
            'purchased_at'   => 'nullable|date',
            'notes'          => 'nullable|string',
        ]);

        $data['tenant_id'] = 1;
        EquipmentInventory::create($data);

        return back()->with('success', 'Equipment added to inventory.');
    }

    public function update(Request $request, EquipmentInventory $equipment): RedirectResponse
    {
        $data = $request->validate([
            'name'        => 'sometimes|string|max:150',
            'status'      => 'sometimes|in:available,deployed,faulty,retired',
            'customer_id' => 'nullable|exists:customers,id',
            'router_id'   => 'nullable|exists:routers,id',
            'location'    => 'nullable|string|max:200',
            'notes'       => 'nullable|string',
        ]);

        $equipment->update($data);
        return back()->with('success', 'Equipment updated.');
    }

    public function destroy(EquipmentInventory $equipment): RedirectResponse
    {
        $equipment->delete();
        return back()->with('success', 'Equipment removed from inventory.');
    }
}
