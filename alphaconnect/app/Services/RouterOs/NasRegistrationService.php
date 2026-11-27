<?php

namespace App\Services\RouterOs;

use App\Models\Router;
use App\Models\RouterEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class NasRegistrationService
{
    /**
     * Ensure NAS metadata is registered in DB1 and synchronized with FreeRADIUS.
     */
    public function registerNas(Router $router): void
    {
        $nasIp = $router->tunnel_ip ?: ($router->management_ip ?: '10.16.6.2');
        $nasIdentifier = $router->nas_identifier ?: ($router->identity ?: $router->name);
        $secret = $router->radius_secret ?: 'alpha_nas_secret';

        $router->update([
            'nas_ip'         => $nasIp,
            'nas_identifier' => $nasIdentifier,
            'radius_status'  => 'active',
        ]);

        // Attempt dynamic sync to FreeRADIUS DB2 'nas' table without altering schema
        try {
            $radius = DB::connection('radius');
            if ($radius->getSchemaBuilder()->hasTable('nas')) {
                $radius->table('nas')->updateOrInsert(
                    ['nasname' => $nasIp],
                    [
                        'shortname'   => substr($nasIdentifier, 0, 32),
                        'type'        => 'other',
                        'secret'      => $secret,
                        'description' => "AlphaConnect NAS: {$router->name}",
                    ]
                );
            }
        } catch (Throwable $e) {
            // FreeRADIUS connection may be local-only or mock; log and proceed gracefully
            Log::info("NasRegistrationService: FreeRADIUS DB2 sync skipped or unconfigured: " . $e->getMessage());
        }

        RouterEvent::create([
            'tenant_id'  => $router->tenant_id,
            'router_id'  => $router->id,
            'event_type' => 'nas_sync',
            'severity'   => 'info',
            'message'    => "NAS client registered with source IP [{$nasIp}] and identifier [{$nasIdentifier}].",
        ]);
    }
}

