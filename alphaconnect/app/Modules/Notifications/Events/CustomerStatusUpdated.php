<?php

namespace App\Modules\Notifications\Events;

use App\Models\Customer;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CustomerStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Customer $customer,
        public string $previousStatus
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('customers'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'status.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->customer->id,
            'account_number' => $this->customer->account_number,
            'name' => $this->customer->name,
            'status' => $this->customer->status,
            'previous_status' => $this->previousStatus,
            'updated_at' => $this->customer->updated_at->toIso8601String(),
        ];
    }
}
