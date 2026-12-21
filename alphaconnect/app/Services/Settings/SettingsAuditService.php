<?php

namespace App\Services\Settings;

use App\Models\SettingsAuditLog;
use Illuminate\Http\Request;

class SettingsAuditService
{
    public function record(
        Request $request,
        int $tenantId,
        string $resource,
        string $action,
        array $before = [],
        array $after = [],
        string $outcome = 'success',
    ): SettingsAuditLog {
        return SettingsAuditLog::create([
            'tenant_id' => $tenantId,
            'actor_id' => $request->user()?->id,
            'resource' => $resource,
            'action' => $action,
            'before_values' => $before ?: null,
            'after_values' => $after ?: null,
            'outcome' => $outcome,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 65535),
        ]);
    }
}
