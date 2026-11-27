<?php

namespace App\Services\RouterOs;

use App\Models\Router;
use App\Models\RouterEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class RouterProvisioningService
{
    /**
     * Generate a cryptographically secure, time-limited provisioning token for a router.
     */
    public function generateToken(Router $router, int $ttlMinutes = 60): string
    {
        $rawToken = Str::random(48);
        $tokenHash = hash('sha256', $rawToken);

        $router->update([
            'provisioning_token_hash'       => $tokenHash,
            'provisioning_token_expires_at' => Carbon::now()->addMinutes($ttlMinutes),
            'provisioning_status'           => 'pending',
        ]);

        RouterEvent::create([
            'tenant_id'  => $router->tenant_id,
            'router_id'  => $router->id,
            'event_type' => 'provision',
            'severity'   => 'info',
            'message'    => "Provisioning script generated with {$ttlMinutes}m expiry.",
            'metadata'   => ['expires_at' => $router->provisioning_token_expires_at->toIso8601String()],
        ]);

        return $rawToken;
    }

    /**
     * Locate a router using the raw provisioning token.
     */
    public function findRouterByToken(string $rawToken): ?Router
    {
        $hash = hash('sha256', $rawToken);

        return Router::where('provisioning_token_hash', $hash)
            ->where('provisioning_token_expires_at', '>', Carbon::now())
            ->first();
    }

    /**
     * Generate a parameterized, idempotent RouterOS v7 configuration script (.rsc).
     */
    public function generateScript(Router $router): string
    {
        $domain = request()->getHost();
        $scheme = request()->getScheme();
        $vpnEndpoint = config('routeros.vpn_endpoint', "vpn.{$domain}");
        $identity = $router->identity ?: $router->name;
        $tunnelUser = $router->tunnel_username ?: "alpha_r_{$router->id}";
        $tunnelPass = $router->tunnel_password ?: Str::random(24);
        $radiusSecret = $router->radius_secret ?: Str::random(20);
        $radiusServerIp = config('routeros.radius_server_ip', '10.16.6.1');
        $heartbeatUrl = "{$scheme}://{$domain}/api/routers/heartbeat";
        $callbackUrl = "{$scheme}://{$domain}/api/routers/provision/callback";

        // Save generated credentials if not previously set
        if (! $router->tunnel_username || ! $router->tunnel_password || ! $router->radius_secret) {
            $router->update([
                'tunnel_username' => $tunnelUser,
                'tunnel_password' => $tunnelPass,
                'radius_secret'   => $radiusSecret,
            ]);
        }

        $interfaces = $router->interfaces_config ?: [];
        $services = $router->services_config ?: ['hotspot' => true, 'pppoe' => false];

        $lines = [];
        $lines[] = "# ====================================================================";
        $lines[] = "# ALPHACONNECT — MikroTik RouterOS v7 Provisioning Script";
        $lines[] = "# Router Identity: {$identity}";
        $lines[] = "# Generated At: " . Carbon::now()->toIso8601String();
        $lines[] = "# NOTICE: This script is idempotent and non-destructive.";
        $lines[] = "# ====================================================================";
        $lines[] = "";

        // 1. Router Identity
        $lines[] = "# --- Step 1: Set Router Identity ---";
        $lines[] = "/system identity set name=\"{$identity}\"";
        $lines[] = "";

        // 2. Bridge & Interfaces
        $lines[] = "# --- Step 2: Bridge Configuration ---";
        $lines[] = ":if ([:len [/interface/bridge/find name=\"bridge-lan\"]] = 0) do={";
        $lines[] = "    /interface/bridge add name=\"bridge-lan\" comment=\"ALPHACONNECT LAN Bridge\" auto-mac=yes";
        $lines[] = "}";
        $lines[] = "";

        // Map LAN ports to bridge
        $lines[] = "# --- Step 3: Bridge Ports Mapping ---";
        foreach ($interfaces as $iface) {
            $name = $iface['name'] ?? null;
            $role = $iface['role'] ?? 'LAN';
            $bridge = $iface['bridge'] ?? 'bridge-lan';

            if ($name && $role !== 'WAN' && $role !== 'Reserved' && $bridge) {
                $lines[] = ":if ([:len [/interface/bridge/port/find interface=\"{$name}\"]] = 0) do={";
                $lines[] = "    /interface/bridge/port add bridge=\"{$bridge}\" interface=\"{$name}\" comment=\"ALPHACONNECT Port {$role}\"";
                $lines[] = "}";
            }
        }
        $lines[] = "";

        // 3. RADIUS Configuration
        $lines[] = "# --- Step 4: RADIUS Server AAA Setup ---";
        $lines[] = ":if ([:len [/radius/find address=\"{$radiusServerIp}\"]] = 0) do={";
        $lines[] = "    /radius add service=hotspot,ppp address=\"{$radiusServerIp}\" secret=\"{$radiusSecret}\" timeout=2500ms comment=\"ALPHACONNECT FreeRADIUS\"";
        $lines[] = "} else={";
        $lines[] = "    /radius set [find address=\"{$radiusServerIp}\"] secret=\"{$radiusSecret}\" service=hotspot,ppp timeout=2500ms";
        $lines[] = "}";
        $lines[] = "/radius incoming set accept=yes port=3799";
        $lines[] = "";

        // 4. Hotspot Configuration (if enabled)
        if (! empty($services['hotspot'])) {
            $lines[] = "# --- Step 5: Hotspot & Captive Portal Setup ---";
            $lines[] = ":if ([:len [/ip/hotspot/profile/find name=\"hsp-alphaconnect\"]] = 0) do={";
            $lines[] = "    /ip/hotspot/profile add name=\"hsp-alphaconnect\" use-radius=yes radius-accounting=yes radius-interim-update=5m login-by=http-chap,http-pap,cookie";
            $lines[] = "}";
            $lines[] = ":if ([:len [/ip/hotspot/find name=\"hs-alphaconnect\"]] = 0) do={";
            $lines[] = "    /ip/hotspot add name=\"hs-alphaconnect\" interface=\"bridge-lan\" profile=\"hsp-alphaconnect\" disabled=no";
            $lines[] = "}";
            $lines[] = "";
        }

        // 5. PPPoE Configuration (if enabled)
        if (! empty($services['pppoe'])) {
            $lines[] = "# --- Step 6: PPPoE Server Setup ---";
            $lines[] = ":if ([:len [/ppp/profile/find name=\"profile-alphaconnect\"]] = 0) do={";
            $lines[] = "    /ppp/profile add name=\"profile-alphaconnect\" use-ipv6=no only-one=yes";
            $lines[] = "}";
            $lines[] = ":if ([:len [/interface/pppoe-server/server/find service-name=\"pppoe-alphaconnect\"]] = 0) do={";
            $lines[] = "    /interface/pppoe-server/server add service-name=\"pppoe-alphaconnect\" interface=\"bridge-lan\" default-profile=\"profile-alphaconnect\" authentication=pap,chap,mschap2 one-session-per-host=yes disabled=no";
            $lines[] = "}";
            $lines[] = "/ppp aaa set use-radius=yes accounting=yes interim-update=5m";
            $lines[] = "";
        }

        // 6. Secure Remote Management Tunnel (SSTP)
        $lines[] = "# --- Step 7: Secure Management Tunnel (SSTP Client) ---";
        $lines[] = ":if ([:len [/interface/sstp-client/find name=\"alphaconnect-sstp\"]] = 0) do={";
        $lines[] = "    /interface/sstp-client add name=\"alphaconnect-sstp\" connect-to=\"{$vpnEndpoint}\" user=\"{$tunnelUser}\" password=\"{$tunnelPass}\" profile=default-encryption add-default-route=no comment=\"ALPHACONNECT Secure Tunnel\" disabled=no";
        $lines[] = "} else={";
        $lines[] = "    /interface/sstp-client set [find name=\"alphaconnect-sstp\"] connect-to=\"{$vpnEndpoint}\" user=\"{$tunnelUser}\" password=\"{$tunnelPass}\" disabled=no";
        $lines[] = "}";
        $lines[] = "";

        // 7. RouterOS API-SSL Management Service
        $lines[] = "# --- Step 8: Management API Service ---";
        $lines[] = "/ip service set api-ssl port=8729 disabled=no";
        $lines[] = "/ip service set api port=8728 disabled=no";
        $lines[] = "";

        // 8. Management Firewall Filter Rules
        $lines[] = "# --- Step 9: Management Firewall Rules ---";
        $lines[] = ":if ([:len [/ip/firewall/filter/find comment=\"ALPHACONNECT Allow SSTP\"]] = 0) do={";
        $lines[] = "    /ip/firewall/filter add chain=input protocol=tcp dst-port=8728,8729 in-interface=alphaconnect-sstp action=accept comment=\"ALPHACONNECT Allow API over Tunnel\" place-before=0";
        $lines[] = "}";
        $lines[] = "";

        // 9. Heartbeat & Telemetry Cron
        $lines[] = "# --- Step 10: Automatic Heartbeat & Metric Reporting ---";
        $lines[] = ":local hbScript \"/tool fetch url=\\\"{$heartbeatUrl}\\\" http-method=post http-header-field=\\\"Content-Type: application/json\\\" http-data=\\\"{\\\\\\\"router_id\\\\\\\":{$router->id},\\\\\\\"token\\\\\\\":\\\\\\\"{$tunnelPass}\\\\\\\"}\\\" keep-result=no\"";
        $lines[] = ":if ([:len [/system/scheduler/find name=\"alphaconnect-heartbeat\"]] = 0) do={";
        $lines[] = "    /system/scheduler add name=\"alphaconnect-heartbeat\" interval=2m on-event=\$hbScript start-time=startup comment=\"ALPHACONNECT Telemetry Heartbeat\"";
        $lines[] = "}";
        $lines[] = "";

        // 10. Provisioning Completion Callback
        $lines[] = "# --- Step 11: Notify ALPHACONNECT of Successful Import ---";
        $lines[] = "/tool fetch url=\"{$callbackUrl}\" http-method=post http-header-field=\"Content-Type: application/json\" http-data=\"{\\\"router_id\\\":{$router->id},\\\"status\\\":\\\"applied\\\"}\" keep-result=no";
        $lines[] = "";
        $lines[] = ":put \"[OK] ALPHACONNECT Configuration Applied Successfully.\"";

        return implode("\n", $lines);
    }

    /**
     * Build the RouterOS CLI fetch and import commands.
     */
    public function getCliCommands(Router $router, string $rawToken): array
    {
        $domain = request()->getHost();
        $scheme = request()->getScheme();
        $filename = "ALPHACONNECT-" . Str::slug($router->identity ?: $router->name) . ".rsc";
        $url = "{$scheme}://{$domain}/routers/provision/{$rawToken}/{$filename}";

        return [
            'url'          => $url,
            'fetch_cmd'    => "/tool fetch url=\"{$url}\" dst-path=\"{$filename}\" check-certificate=yes",
            'import_cmd'   => "/import file-name=\"{$filename}\" verbose=yes",
            'combined_cmd' => "/tool fetch url=\"{$url}\" dst-path=\"{$filename}\" check-certificate=yes; /import file-name=\"{$filename}\" verbose=yes",
        ];
    }
}

