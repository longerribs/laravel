<?php

namespace App\Services\Support;

use App\Models\Customer;
use App\Models\SupportTicket;
use App\Models\Technician;
use App\Modules\Outreach\Services\SmsSendService;
use Illuminate\Support\Facades\Log;

class TicketNotificationService
{
    public function __construct(
        protected SmsSendService $smsSendService
    ) {}

    /**
     * Notify both customer and assigned technician about ticket assignment or reassignment.
     *
     * @param SupportTicket   $ticket
     * @param Technician      $technician
     * @param Technician|null $previousTechnician
     * @return array [customer_sent => bool, technician_sent => bool]
     */
    public function notifyAssignment(SupportTicket $ticket, Technician $technician, ?Technician $previousTechnician = null): array
    {
        $isReassignment = ($previousTechnician !== null && $previousTechnician->id !== $technician->id);
        $results = [
            'customer_sent'   => false,
            'technician_sent' => false,
        ];

        $tenantId = (int) $ticket->tenant_id;
        $ticketNumber = $ticket->ticket_number ?? "TKT-{$ticket->id}";
        $techName = $technician->name;
        $techPhone = $technician->phone;

        // Ensure ticket relations are loaded
        if (!$ticket->relationLoaded('customer') && $ticket->customer_id) {
            $ticket->load('customer');
        }

        $customer = $ticket->customer;
        $customerName = $customer?->name ?: 'Customer';
        $customerPhone = $customer?->phone;

        // ── 1. Dispatch SMS to Customer ─────────────────────────────
        if (!empty($customerPhone)) {
            $customerMessage = $isReassignment
                ? "Hello {$customerName}, your support ticket #{$ticketNumber} has been reassigned to {$techName}. Our technician will assist you shortly. Thank you for choosing ALPHACONNECT."
                : "Hello {$customerName}, your support ticket #{$ticketNumber} has been assigned to {$techName}. Our technician will assist you shortly. Thank you for choosing ALPHACONNECT.";

            try {
                $customerRes = $this->smsSendService->sendSingle(
                    tenantId: $tenantId,
                    recipient: $customerPhone,
                    message: $customerMessage,
                    customerId: $customer?->id
                );

                $results['customer_sent'] = (bool) ($customerRes['success'] ?? false);
                Log::channel('sms')->info("[TicketNotification] Customer assignment SMS dispatched for Ticket #{$ticketNumber} to {$customerPhone}. Success: " . ($results['customer_sent'] ? 'YES' : 'NO'));
            } catch (\Throwable $e) {
                Log::channel('sms')->error("[TicketNotification] Customer SMS failed for Ticket #{$ticketNumber}: " . $e->getMessage());
            }
        } else {
            Log::channel('sms')->info("[TicketNotification] No customer phone available for Ticket #{$ticketNumber}; skipping customer SMS.");
        }

        // ── 2. Dispatch SMS to Technician ───────────────────────────
        if (!empty($techPhone)) {
            $phoneForMessage = $customerPhone ?: 'N/A';
            $techMessage = $isReassignment
                ? "Hello {$techName}, support ticket #{$ticketNumber} has been reassigned to you. Customer: {$customerName}. Contact: {$phoneForMessage}. Issue: {$ticket->subject}. Please follow up accordingly."
                : "Hello {$techName}, a new support ticket #{$ticketNumber} has been assigned to you. Customer: {$customerName}. Contact: {$phoneForMessage}. Issue: {$ticket->subject}. Please follow up accordingly.";

            try {
                $techRes = $this->smsSendService->sendSingle(
                    tenantId: $tenantId,
                    recipient: $techPhone,
                    message: $techMessage,
                    customerId: $customer?->id
                );

                $results['technician_sent'] = (bool) ($techRes['success'] ?? false);
                Log::channel('sms')->info("[TicketNotification] Technician assignment SMS dispatched for Ticket #{$ticketNumber} to {$techPhone}. Success: " . ($results['technician_sent'] ? 'YES' : 'NO'));
            } catch (\Throwable $e) {
                Log::channel('sms')->error("[TicketNotification] Technician SMS failed for Ticket #{$ticketNumber}: " . $e->getMessage());
            }
        }

        return $results;
    }
}

