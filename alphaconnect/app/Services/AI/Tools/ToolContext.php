<?php

namespace App\Services\AI\Tools;

use App\Models\AiConversation;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Carbon\Carbon;

final readonly class ToolContext
{
    public function __construct(
        public Tenant $tenant,
        public User $user,
        public TenantUser $membership,
        public string $role,
        public AiConversation $conversation,
        public string $requestId,
        public Carbon $now,
        public array $flags = [],
        public bool $canUseTools = true,
        public bool $liveRouter = false,
    ) {
    }

    public function timezone(): string
    {
        return $this->tenant->timezone ?: config('app.timezone', 'Africa/Nairobi');
    }

    public function currency(): string
    {
        return $this->tenant->currency ?: 'KES';
    }
}

