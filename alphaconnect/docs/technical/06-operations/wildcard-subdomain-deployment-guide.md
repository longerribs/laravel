# ALPHACONNECT — Wildcard Subdomain Deployment Guide (`alphaconnect.co.ke`)

This guide documents how to deploy ALPHACONNECT's shared-database wildcard subdomain tenancy (`*.alphaconnect.co.ke`) across two real-world hosting setups:

1. **DirectAdmin VPS on HostPinnacle** (production public VPS)
2. **Homelab (Lenovo ThinkCentre M920q) running Proxmox VE + CloudPanel** (self-hosted VM/LXC)

> [!NOTE]
> Both setups use the exact same Laravel codebase (`ResolveTenant`, `TenantContext`, `BelongsToTenant`, and the `domains` table). Only the DNS, TLS, and web-server vhost layer differ.

---

## Architecture Recap

```text
Browser: https://alphanet.alphaconnect.co.ke/dashboard
   │
   ▼
DNS (*.alphaconnect.co.ke + alphaconnect.co.ke)
   │
   ▼
Web Server (DirectAdmin Nginx/Apache OR CloudPanel Nginx)
   │  Passes original Host header: Host: alphanet.alphaconnect.co.ke
   ▼
Laravel (bootstrap/app.php -> ResolveTenant -> TenantResolver)
   │  Queries `domains` table -> sets TenantContext -> BelongsToTenant scopes queries
   ▼
Shared MySQL Database (`alphaconnect`)
```

---

## Option 1: DirectAdmin VPS on HostPinnacle

### 1.1 DNS Configuration

Where you manage DNS determines how wildcard SSL is issued:

- **If using HostPinnacle / DirectAdmin as authoritative DNS** (nameservers pointed to your VPS):
  1. Log in to **DirectAdmin → Account Manager → DNS Management**.
  2. Select `alphaconnect.co.ke`.
  3. Ensure these records exist:

     | Type | Name | Value |
     |---|---|---|
     | `A` | `alphaconnect.co.ke.` | `<YOUR_VPS_IP>` |
     | `A` | `*` | `<YOUR_VPS_IP>` |

- **If using Cloudflare DNS** (recommended for DDoS protection + DNS-01 SSL):
  1. Add `A` `@` → `<YOUR_VPS_IP>`
  2. Add `A` `*` → `<YOUR_VPS_IP>`
  3. Set SSL/TLS mode in Cloudflare to **Full (strict)**.
  4. Note: Cloudflare Universal SSL automatically covers `alphaconnect.co.ke` and first-level subdomains `*.alphaconnect.co.ke`.

### 1.2 Point DocumentRoot to Laravel `public/`

1. Deploy the codebase to `/home/<da_user>/domains/alphaconnect.co.ke/app` (or `private_html`/`public_html` parent).
2. In **DirectAdmin → Account Manager → Domain Setup → `alphaconnect.co.ke`**:
   - Set **Document Root** override (or symlink `public_html` → `../app/public`):
     ```bash
     cd /home/<da_user>/domains/alphaconnect.co.ke
     rm -rf public_html
     ln -s /home/<da_user>/domains/alphaconnect.co.ke/app/public public_html
     ```

### 1.3 Enable Wildcard Subdomains in DirectAdmin Vhost

Do **not** manually create a subdomain in DirectAdmin for every ISP. Configure one wildcard vhost:

1. Log in to DirectAdmin as **Admin**.
2. Go to **Server Manager → Custom HTTPD Configurations → `alphaconnect.co.ke`**.
3. Depending on your HostPinnacle VPS web stack:

   - **Apache / OpenLiteSpeed (`httpd.conf` customization):**
     Add to **CUSTOM1** or **CUSTOM2** token:
     ```apache
     ServerAlias *.alphaconnect.co.ke
     ```
   - **Nginx (`nginx.conf` customization):**
     Ensure `server_name` includes the wildcard:
     ```nginx
     server_name alphaconnect.co.ke *.alphaconnect.co.ke;
     ```
4. Click **Save** and verify DirectAdmin rebuilds configs cleanly without errors.

### 1.4 Issue Wildcard SSL Certificate in DirectAdmin

Let's Encrypt wildcard certificates (`*.alphaconnect.co.ke`) **require DNS-01 validation** (HTTP-01 cannot issue wildcards).

1. Go to **DirectAdmin → Account Manager → SSL Certificates**.
2. Select **Get automatic certificate from ACME Provider** (Let's Encrypt).
3. Check the **Wildcard** checkbox.
4. Select both:
   - `alphaconnect.co.ke`
   - `*.alphaconnect.co.ke`
5. Click **Save**.
   - If DirectAdmin manages your DNS locally, it automatically creates the `_acme-challenge` TXT record and issues the cert.
   - If DNS is on Cloudflare, either use DirectAdmin's Cloudflare DNS-01 hook or issue a **Cloudflare Origin Certificate** (15-year validity for `alphaconnect.co.ke` and `*.alphaconnect.co.ke`) and paste it into **Paste a pre-generated certificate and key**.

---

## Option 2: Homelab (Lenovo M920q) — Proxmox VE + CloudPanel

### 2.1 Proxmox VM / LXC Topology

On your Lenovo M920q Proxmox host:
- **Guest:** Ubuntu 22.04 / 24.04 LTS VM (recommended over LXC if running Docker/Cloudflared alongside, though LXC works too) with **CloudPanel** installed.
- **Assigned LAN IP:** e.g. `192.168.1.50` (set a static DHCP lease or static IP inside `/etc/netplan/`).
- **HostPinnacle Domain:** Keep your domain registered at HostPinnacle, and decide how external traffic reaches your M920q:

#### Ingress Path A: Cloudflare Tunnel (Recommended for Homelab / CGNAT)
Use this if your home/office ISP has a dynamic IP, blocks ports 80/443, or sits behind CGNAT (Safaricom, Zuku, Faiba, etc.).

1. Point `alphaconnect.co.ke` nameservers at HostPinnacle to **Cloudflare**.
2. In **Cloudflare Zero Trust → Networks → Tunnels**, create a tunnel (e.g. `m920q-alphaconnect`).
3. Install `cloudflared` inside the CloudPanel VM (or a dedicated lightweight Proxmox LXC).
4. Add **two Public Hostname** rules in the tunnel:

   | Subdomain | Domain | Service URL |
   |---|---|---|
   | *(blank)* | `alphaconnect.co.ke` | `http://127.0.0.1:80` |
   | `*` | `alphaconnect.co.ke` | `http://127.0.0.1:80` |

   *(Or point to `https://127.0.0.1:443` with **No TLS Verify** disabled once Origin Cert is installed.)*
5. Cloudflare automatically preserves the `Host` header (`alphanet.alphaconnect.co.ke`) when forwarding to Nginx.

#### Ingress Path B: Static Public IP + Router Port Forwarding
Use this if your M920q sits behind a static public IPv4 address:
1. On your router/firewall, forward TCP ports `80` and `443` → `192.168.1.50` (the CloudPanel VM).
2. At HostPinnacle DNS (or Cloudflare DNS-only):
   - `A` `@` → `<PUBLIC_IP>`
   - `A` `*` → `<PUBLIC_IP>`

### 2.2 Create the Site in CloudPanel

1. Log in to CloudPanel (`https://192.168.1.50:8443`).
2. Click **+ Add Site → Create a PHP Site**:
   - **Domain Name:** `alphaconnect.co.ke`
   - **Site User:** `alphaconnect`
   - **PHP Version:** `8.2` or `8.3`
   - **Vhost Template:** `Laravel` (ensure root directory ends with `/public`, e.g. `/home/alphaconnect/htdocs/alphaconnect.co.ke/public`)
3. Deploy the Laravel repository into `/home/alphaconnect/htdocs/alphaconnect.co.ke`.

### 2.3 Enable Wildcard Subdomains in CloudPanel Vhost

1. In CloudPanel, open **Sites → `alphaconnect.co.ke` → Vhost**.
2. Find the `server_name` directives (both port 80 and port 443 blocks) and update them to include the wildcard:

```nginx
server {
  listen 80;
  listen [::]:80;
  listen 443 ssl http2;
  listen [::]:443 ssl http2;

  {{ssl_certificate_key}}
  {{ssl_certificate}}

  server_name alphaconnect.co.ke *.alphaconnect.co.ke;
  {{root}}

  # ... keep CloudPanel's existing PHP-FPM & try_files $uri $uri/ /index.php?$args;
}
```

3. Click **Save** (CloudPanel validates `nginx -t` and reloads Nginx automatically).

### 2.4 Wildcard SSL in CloudPanel

> [!WARNING]
> CloudPanel's built-in "New Let's Encrypt Certificate" button uses HTTP-01 and **cannot** issue wildcard (`*.alphaconnect.co.ke`) certificates.

Choose the method matching your ingress path:

- **If using Path A (Cloudflare Tunnel):**
  1. In Cloudflare Dashboard → **SSL/TLS → Origin Server → Create Certificate**.
  2. Hostnames: `alphaconnect.co.ke`, `*.alphaconnect.co.ke` (15-year validity).
  3. In CloudPanel → **Sites → `alphaconnect.co.ke` → SSL/TLS → Actions → Import Certificate**.
  4. Paste the Private Key and Origin Certificate, then set Cloudflare SSL/TLS mode to **Full (strict)**.

- **If using Path B (Direct Port Forward without Cloudflare Proxy):**
  1. Install `certbot` + DNS plugin (e.g. `python3-certbot-dns-cloudflare`) on the VM.
  2. Issue the wildcard cert via DNS-01:
     ```bash
     sudo certbot certonly --dns-cloudflare \
       --dns-cloudflare-credentials /root/.secrets/cloudflare.ini \
       -d alphaconnect.co.ke -d '*.alphaconnect.co.ke'
     ```
  3. Import `/etc/letsencrypt/live/alphaconnect.co.ke/fullchain.pem` and `privkey.pem` into CloudPanel's **SSL/TLS → Import Certificate** (or symlink in the vhost and add a `certbot renew --post-hook "systemctl reload nginx"` cron).

---

## Shared Laravel Configuration (Both Environments)

### 1. `.env` Settings

```dotenv
APP_URL=https://alphaconnect.co.ke
APP_ENV=production
APP_DEBUG=false

# Keep SESSION_DOMAIN unset (null) so cookies stay isolated per ISP subdomain.
# Setting SESSION_DOMAIN=.alphaconnect.co.ke would share cookies across tenants.

CACHE_STORE=redis
QUEUE_CONNECTION=redis
```

### 2. Trusted Proxies (Required for Cloudflare / Cloudflare Tunnel)

If traffic passes through Cloudflare or `cloudflared`, configure Laravel to trust proxy headers (`X-Forwarded-Host`, `X-Forwarded-Proto`) in `bootstrap/app.php` inside `withMiddleware(...)`:

```php
$middleware->trustProxies(at: '*');
```
*(Or restrict `at:` to Cloudflare's IP ranges / `127.0.0.1` for tighter security.)*

### 3. Database Migration & Queue Worker

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Run a persistent queue worker (Supervisor on DirectAdmin VPS or `systemd` on CloudPanel VM):

```bash
php artisan queue:work --sleep=3 --tries=3 --max-time=3600
```

> [!IMPORTANT]
> Any queued job that queries `BelongsToTenant` models must accept `$tenantId` in its constructor and wrap `handle()` with `TenantContext::set($tenant)` and `finally { $context->clear(); }`.

### 4. Go RouterOS Fleet Poller Sidecar (`services/router-poller`)

For concurrent RouterOS telemetry polling without blocking PHP-FPM:

1. Ensure `ROUTEROS_POLLER_TOKEN` is set in Laravel's `.env` and `services/router-poller/.env` (matching `LARAVEL_BASE_URL=http://127.0.0.1` on the same host, or `https://alphaconnect.co.ke` if running on a separate SSTP VPN host).
2. Build the static Linux `amd64` binary:
   ```bash
   cd services/router-poller
   GOOS=linux GOARCH=amd64 CGO_ENABLED=0 go build -ldflags="-s -w" -o /usr/local/bin/alphaconnect-poller ./cmd/poller
   ```
3. **Homelab (CloudPanel Ubuntu VM):** Install `deploy/systemd/alphaconnect-poller.service` (`User=alphaconnect`, `MemoryMax=128M`) and run `sudo systemctl enable --now alphaconnect-poller`.
4. **DirectAdmin VPS (HostPinnacle):** Run via `systemd` (`User=<da_user>`) if root/sudo is available, or via an `flock`-guarded `crontab` `@reboot` wrapper.

---

## Verification Checklist

1. **DNS resolution:**
   ```bash
   dig +short alphaconnect.co.ke
   dig +short alphanet.alphaconnect.co.ke
   ```
   Both should return your VPS IP (or Cloudflare edge IPs if proxied).

2. **Local vhost routing test (before DNS propagation):**
   ```bash
   curl -I -H "Host: alphanet.alphaconnect.co.ke" http://127.0.0.1/login
   ```
   - `404` if `alphanet.alphaconnect.co.ke` is not in the `domains` table yet (proves Laravel's `ResolveTenant` middleware received the subdomain!).
   - `200` once a tenant + `domains` row exists.

3. **TLS wildcard check:**
   ```bash
   curl -Iv https://alphanet.alphaconnect.co.ke/login 2>&1 | grep -E "subject:|issuer:|HTTP/"
   ```
   Confirm the certificate covers `*.alphaconnect.co.ke` and returns `HTTP/2 200` (or `404` for an unregistered subdomain).

