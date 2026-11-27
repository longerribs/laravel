<?php

namespace App\Modules\Support\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\SupportTicket;
use App\Models\Technician;
use App\Models\Tenant;
use App\Models\TicketAssignment;
use App\Models\TicketReply;
use App\Services\Support\TicketNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SupportTicketController extends Controller
{
    public function index(Request $request): Response
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;

        $status   = $request->query('status', 'all');
        $priority = $request->query('priority');
        $search   = $request->query('search');
        $view     = $request->query('view', 'inbox'); // 'inbox' or 'analytics'

        $query = SupportTicket::with(['customer', 'technician', 'assignedTo', 'replies'])
            ->where('tenant_id', $tenantId)
            ->latest();

        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($priority) {
            $query->where('priority', $priority);
        }
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('subject', 'like', "%{$search}%")
                  ->orWhere('ticket_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('technician', fn($t) => $t->where('name', 'like', "%{$search}%"));
            });
        }

        $tickets = $query->paginate(15)->withQueryString();

        $activeTechnicians = Technician::where('tenant_id', $tenantId)
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        $openCount       = SupportTicket::where('tenant_id', $tenantId)->where('status', 'open')->count();
        $inProgressCount = SupportTicket::where('tenant_id', $tenantId)->where('status', 'in_progress')->count();
        $waitingCount    = SupportTicket::where('tenant_id', $tenantId)->where('status', 'waiting')->count();
        $urgentCount     = SupportTicket::where('tenant_id', $tenantId)->where('priority', 'urgent')->count();
        $resolvedCount   = SupportTicket::where('tenant_id', $tenantId)->where('status', 'resolved')->count();
        $closedCount     = SupportTicket::where('tenant_id', $tenantId)->where('status', 'closed')->count();
        $allCount        = SupportTicket::where('tenant_id', $tenantId)->count();

        // 14-day flow
        $twoWeeksAgo = now()->subDays(14)->startOfDay();
        $flowOpened = SupportTicket::where('tenant_id', $tenantId)->where('created_at', '>=', $twoWeeksAgo)->count();
        $flowResolved = SupportTicket::where('tenant_id', $tenantId)->where('resolved_at', '>=', $twoWeeksAgo)->count();

        // Priority breakdown
        $prioritiesBreakdown = [
            'low'    => SupportTicket::where('tenant_id', $tenantId)->where('priority', 'low')->count(),
            'normal' => SupportTicket::where('tenant_id', $tenantId)->where('priority', 'normal')->count(),
            'high'   => SupportTicket::where('tenant_id', $tenantId)->where('priority', 'high')->count(),
            'urgent' => $urgentCount,
        ];

        return Inertia::render('Support/Index', [
            'tickets'      => $tickets,
            'customers'    => Customer::where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name', 'phone', 'account_number', 'connection_type']),
            'technicians'  => $activeTechnicians,
            'statuses'     => SupportTicket::$statuses,
            'priorities'   => SupportTicket::$priorities,
            'filters'      => [
                'status'   => $status,
                'priority' => $priority ?? '',
                'search'   => $search ?? '',
                'view'     => $view,
            ],
            'counts'       => [
                'all'         => $allCount,
                'open'        => $openCount,
                'in_progress' => $inProgressCount,
                'waiting'     => $waitingCount,
                'urgent'      => $urgentCount,
                'resolved'    => $resolvedCount,
                'closed'      => $closedCount,
            ],
            'analytics'    => [
                'flow_opened'   => $flowOpened,
                'flow_resolved' => $flowResolved,
                'priorities'    => $prioritiesBreakdown,
            ],
        ]);
    }

    public function store(Request $request, TicketNotificationService $notificationService): RedirectResponse
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;

        $data = $request->validate([
            'customer_id'   => ['nullable', Rule::exists('customers', 'id')->where('tenant_id', $tenantId)],
            'technician_id' => ['nullable', Rule::exists('technicians', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId)->where('status', 'active'))],
            'subject'       => 'required|string|max:200',
            'description'   => 'required|string',
            'priority'      => 'required|in:low,normal,high,urgent',
            'category'      => 'required|in:connectivity,billing,equipment,installation,hotspot,pppoe,voucher,other',
            'notify_customer'   => 'nullable|boolean',
            'notify_technician' => 'nullable|boolean',
        ]);

        $data['tenant_id'] = $tenantId;

        $ticket = null;
        $technician = null;

        DB::transaction(function () use ($data, $tenantId, $request, &$ticket, &$technician) {
            $ticket = SupportTicket::create($data);

            if (!empty($data['technician_id'])) {
                $technician = Technician::find($data['technician_id']);

                TicketAssignment::create([
                    'ticket_id'              => $ticket->id,
                    'tenant_id'              => $tenantId,
                    'technician_id'          => $technician->id,
                    'assigned_by'            => $request->user()?->id,
                    'previous_technician_id' => null,
                    'assignment_note'        => "Initial ticket assignment to {$technician->name}",
                ]);

                TicketReply::create([
                    'ticket_id'   => $ticket->id,
                    'user_id'     => $request->user()?->id,
                    'body'        => "Ticket automatically assigned to technician {$technician->name}.",
                    'is_internal' => true,
                ]);
            }
        });

        // Trigger SMS notifications if technician is assigned
        if ($ticket && $technician) {
            $notificationService->notifyAssignment($ticket, $technician, null);
        }

        return back()->with('success', "Support ticket #{$ticket->ticket_number} created successfully.");
    }

    public function assign(Request $request, SupportTicket $ticket, TicketNotificationService $notificationService): RedirectResponse
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;

        if ((int) $ticket->tenant_id !== (int) $tenantId) {
            abort(403, 'Unauthorized ticket access.');
        }

        $request->validate([
            'technician_id' => [
                'nullable',
                Rule::exists('technicians', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId)->where('status', 'active')),
            ],
            'note' => 'nullable|string|max:500',
        ]);

        $newTechnicianId = $request->technician_id ? (int) $request->technician_id : null;
        $previousTechnicianId = $ticket->technician_id ? (int) $ticket->technician_id : null;

        // Guard against duplicate notification if assignment did not change
        if ($newTechnicianId === $previousTechnicianId) {
            return back()->with('info', 'Technician assignment unchanged.');
        }

        $previousTechnician = $previousTechnicianId ? Technician::find($previousTechnicianId) : null;
        $newTechnician = $newTechnicianId ? Technician::find($newTechnicianId) : null;

        DB::transaction(function () use ($ticket, $newTechnicianId, $previousTechnicianId, $newTechnician, $previousTechnician, $tenantId, $request) {
            $ticket->update(['technician_id' => $newTechnicianId]);

            TicketAssignment::create([
                'ticket_id'              => $ticket->id,
                'tenant_id'              => $tenantId,
                'technician_id'          => $newTechnicianId,
                'assigned_by'            => $request->user()?->id,
                'previous_technician_id' => $previousTechnicianId,
                'assignment_note'        => $request->input('note', $newTechnician ? "Assigned to {$newTechnician->name}" : "Unassigned ticket"),
            ]);

            $logMsg = $newTechnician
                ? ($previousTechnician
                    ? "Reassigned ticket from {$previousTechnician->name} to {$newTechnician->name}."
                    : "Assigned ticket to technician {$newTechnician->name}.")
                : "Removed technician assignment from ticket.";

            TicketReply::create([
                'ticket_id'   => $ticket->id,
                'user_id'     => $request->user()?->id,
                'body'        => $logMsg . ($request->filled('note') ? " Note: " . $request->input('note') : ''),
                'is_internal' => true,
            ]);
        });

        // Trigger SMS notification only when assigned to a technician
        if ($newTechnician) {
            $notificationService->notifyAssignment($ticket, $newTechnician, $previousTechnician);
        }

        $successMsg = $newTechnician
            ? "Ticket #{$ticket->ticket_number} assigned to {$newTechnician->name}."
            : "Ticket #{$ticket->ticket_number} assignment removed.";

        return back()->with('success', $successMsg);
    }

    public function updateStatus(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;
        if ((int) $ticket->tenant_id !== (int) $tenantId) {
            abort(403, 'Unauthorized ticket access.');
        }

        $request->validate(['status' => 'required|in:open,in_progress,waiting,resolved,closed']);

        $ticket->update([
            'status'      => $request->status,
            'resolved_at' => in_array($request->status, ['resolved', 'closed']) ? now() : null,
        ]);

        return back()->with('success', "Ticket #{$ticket->ticket_number} marked as {$request->status}.");
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;
        if ((int) $ticket->tenant_id !== (int) $tenantId) {
            abort(403, 'Unauthorized ticket access.');
        }

        $request->validate([
            'body'        => 'required|string',
            'is_internal' => 'boolean',
        ]);

        TicketReply::create([
            'ticket_id'   => $ticket->id,
            'user_id'     => auth()->id(),
            'body'        => $request->body,
            'is_internal' => $request->boolean('is_internal'),
        ]);

        return back()->with('success', 'Reply added to ticket.');
    }

    public function destroy(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $tenantId = $request->user()?->tenant_id ?? Tenant::first()?->id;
        if ((int) $ticket->tenant_id !== (int) $tenantId) {
            abort(403, 'Unauthorized ticket access.');
        }

        $ticket->delete();
        return back()->with('success', 'Ticket deleted.');
    }
}
