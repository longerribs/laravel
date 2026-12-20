# Homelab Router Management, WireGuard/Tailscale and CloudPanel/Go Deployment

**Scope:** decisions for running AlphaConnect with a Go RouterOS fleet poller,
Laravel hosted in homelab CloudPanel, and MikroTik routers that are either on
the same LAN or remote.

## Executive summary

WireGuard or Tailscale is selected by **network reachability**, not by
CloudPanel's Go support:

- If the Go poller host can privately route to a MikroTik and RouterOS API
  ports `8728/8729` are permitted, no WireGuard or Tailscale route is required.
- If the Go poller cannot reach a remote MikroTik privately (common behind
  CGNAT/NAT or across sites), use WireGuard, Tailscale, SSTP, or another
  private management route.
- The MikroTik scheduler heartbeat is normally separate: it is an outbound
  request from MikroTik to Laravel and needs no management overlay if MikroTik
  can reach the Laravel HTTPS/HTTP URL.
- CloudPanel lacking native Go application support is not inherently a
  deployment bottleneck. CloudPanel can serve Laravel while a compiled Go
  poller runs as a separate binary/service on the host or another permitted
  Linux environment.

The existing code provisions SSTP for management connectivity. It does not
automatically provision WireGuard or Tailscale.

## Which direction needs reachability

There are three separate flows:

1. **Go poller to MikroTik RouterOS API** — the Go/poller host initiates an
   outbound TCP connection to the router.
2. **MikroTik scheduler to Laravel heartbeat** — the router initiates an HTTP
   request to Laravel.
3. **Laravel application operations to MikroTik** — Laravel or a Laravel-called
   worker initiates RouterOS management operations.

The first and third flows require private/public reachability **to the
MikroTik RouterOS API**. The second flow requires reachability **from
MikroTik to Laravel**.

A successful scheduler heartbeat does not prove that a server can initiate
RouterOS API calls back to a router.

## Remote MikroTik

Use a private management overlay or route if the Go poller cannot reach
MikroTik directly:

| Go poller location / router reachability | WireGuard/Tailscale/SSTP decision |
|---|---|
| Remote cloud poller cannot reach MikroTik behind CGNAT/NAT | Overlay/private route required for Go → RouterOS polling |
| Poller can reach a securely published/router-private management address | Overlay may not be required, subject to routing/firewall and security review |
| Remote MikroTik can reach Laravel publicly/privately | Scheduler heartbeat may work without the management overlay |
| Only scheduler heartbeat is needed; Laravel and the Go poller do not initiate RouterOS API calls | No overlay is required solely for the heartbeat if Laravel is reachable |
| Laravel or workers must initiate live management/API operations | Private route/overlay is normally required; do not expose RouterOS API unnecessarily |

The overlay protects the management direction. Choose based on the actual
topology:

- **WireGuard:** explicit routed subnet/tunnel policy; provision and manage
  peers/routes/firewalls.
- **Tailscale:** identity-based mesh option, where supported and where
  routing/ACL/firewall design is appropriate.
- **SSTP:** the management mechanism currently provisioned by
  [RouterProvisioningService.php](../../../app/Services/RouterOs/RouterProvisioningService.php).

WireGuard or Tailscale replaces/adapts the private routing assumptions; this
repository does not automatically configure those overlays.

## MikroTik on the homelab LAN

For a Go poller running on the homelab CloudPanel/Laravel host and MikroTik
on the same LAN or routable private network:

- No WireGuard or Tailscale route is required solely for Go polling if the
  host has routing to MikroTik and API ports `8728/8729` are permitted.
- Confirm the host can reach the MikroTik management address and API service.
- RouterOS API-SSL is preferred for exposed/private transport, subject to
  certificate and identity requirements.
- RouterOS API firewall/service exposure should remain least-privilege.
- MikroTik's scheduler heartbeat still needs DNS/routing/Internet or private
  connectivity to Laravel; it does not require a management overlay if Laravel
  is already reachable.
- SSTP can remain configured, but direct LAN routing may make SSTP unnecessary
  for this topology.

Example:

```text
MikroTik/LAN  <-- private LAN route -->  Homelab CloudPanel host
                                             |
                                             +--> Laravel/PHP-FPM
                                             +--> Go poller binary/systemd
```

No overlay is required in this diagram if routing/firewalls permit it.

## Homelab CloudPanel with Go assessment

CloudPanel lacking native Go application support should be assessed as a
**control-panel/process-management limitation**, not automatically as a
deployment bottleneck.

CloudPanel can host Laravel, while Go runs independently:

```text
CloudPanel/Nginx/PHP-FPM --> Laravel
Systemd/Docker/other supervisor --> Go poller binary
Go poller --> private MikroTik route/API
```

It is not a hard blocker when the homelab server permits:

- SSH or another shell access;
- execution of a compiled Linux binary;
- systemd, Docker, or another process supervisor;
- an environment file and restricted service account;
- routing/firewall access to MikroTik.

The repository's [alphaconnect-poller.service](../../../deploy/systemd/alphaconnect-poller.service)
is a systemd reference and must be adjusted to the actual binary, environment
file and service-user paths.

It becomes a deployment bottleneck if the host or panel only offers restricted
PHP application management and no binary/service/container execution,
persistent environment or system process supervision. In that case, use:

- a separate Linux VM or container;
- Docker on another permitted host;
- or another host that can run the poller and reach MikroTik.

## CloudPanel/Go checks

1. Confirm systemd or another supervisor is available.
2. Confirm the target OS/architecture can run a Go binary.
3. Build/test for the target OS/architecture.
4. Confirm the binary location and EnvironmentFile match the unit.
5. Confirm the service user exists and can read only required configuration.
6. Confirm private routing and API ports to MikroTik.
7. Confirm Laravel and Go share the expected poller token.
8. Restrict and protect the Laravel internal poll-target endpoint.

Do not use Cloudflare Tunnel as a substitute for private RouterOS API routing
unless it provides an explicit private TCP route compatible with the poller.

## Security and operations

- The internal poll-target endpoint returns RouterOS target credentials.
  Restrict it to trusted poller infrastructure and network paths.
- Prefer HTTPS or trusted internal transport for Laravel↔poller traffic.
- Do not expose RouterOS API directly to the Internet as a management shortcut.
- Keep the shared poller token and RouterOS secrets out of source control,
  logs and normal application responses.
- Document secret rotation and poller restart/rollback procedures.
- Run the poller shadowed/comparison-tested before making Go telemetry
  authoritative.
- The scheduler heartbeat and Go poller should be understood as two possible
  producers; deployment policy must address duplicate/stale/out-of-order
  updates.

## Decision checklist

Answer these questions:

1. Where will the Go poller run?
2. Can that host route privately to MikroTik management address?
3. Are `8728/8729` or a secure equivalent permitted?
4. Does MikroTik need to initiate a heartbeat to Laravel?
5. Can MikroTik reach Laravel's public/private URL?
6. Does Laravel or another application process need to initiate RouterOS API
   operations?
7. Can CloudPanel host Linux process supervision or a permitted separate
   VM/container?

If answers 1/2/3 are satisfied on the LAN/private network, no overlay is
needed for Go polling. If 1/2/3 are not satisfied for a remote MikroTik, select
WireGuard, Tailscale, SSTP or another private route. CloudPanel lacking a native
Go site runtime is not, by itself, proof of a deployment blocker.
