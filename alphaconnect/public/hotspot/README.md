HotSpot custom pages for MikroTik

Overview
- This folder contains minimal servlet page templates you can upload to a MikroTik HotSpot `html-override-directory`.
- Files are intentionally static so the router can serve them directly. The central portal handles dynamic rendering and authentication.

Before upload
- Replace `REPLACE_WITH_PORTAL_DOMAIN` in `redirect.html` and `rlogin.html` with your actual portal domain (e.g. https://portal.example.com).
- Verify the router substitution variables your RouterOS version uses; common ones: `$(link-login-only)`, `$(link-orig)`, `$(chap-id)`, `$(chap-challenge)`, `$(mac)`, `$(ip)`, `$(hotspot)`.
- The generated Phase 1 bundle contains `redirect.html`, `login.html`, `alogin.html`, `status.html`, `logout.html`, and `md5.js`. These are RouterOS servlet files, not Laravel Blade responses.
- `login.html` uses the router's `$(link-login-only)` action. Configure the HotSpot profile's `login-by` consistently: `http-chap` requires `md5.js`; HTTPS/PAP must not hash the password with this helper.
- The application-side `hotspot_sites.hotspot_server_name` identifies the RouterOS `/ip hotspot` server when a router has more than one HotSpot server. `site_code` remains the AlphaConnect deployment key.

Deployment steps
1. Zip the folder (see helper) and upload to the MikroTik using Winbox → Files or FTP.
2. In RouterOS HotSpot profile set `html-override-directory` to the uploaded folder.
3. Test by connecting a client and confirming the router serves `redirect.html` and forwards to the portal.

RouterOS API management
- The Laravel application uses `evilfreelancer/routeros-api-php` for profile inspection and controlled `html-directory-override` updates.
- Configure `routers.management_ip` or `hostname`, `api_username`, encrypted `secret_key`, `api_port` (8728 or 8729), and `api_ssl`.
- Run `php artisan hotspot:profile MOLO01` for a read-only profile inspection before any deployment.
- FreeRADIUS tables remain on the separate `radius` connection and are not renamed or migrated by this feature.

Security notes (anti-spoofing)
- Never trust `site` or `nas_id` values supplied by the browser. The portal must validate the site using server-side lookup against registered NAS entries in FreeRADIUS `nas` table or by verifying router IP.
- Recommended flow: router (registered in `nas`) → redirect to portal with router-supplied variables → portal validates router identity (by source IP and/or signed context) → lookup `hotspot_sites` and theme in DB1.
- Use HTTPS for your portal and ensure your router redirects to `https://` endpoints where possible.

Packaging helper
- Windows PowerShell:
  Compress-Archive -Path hotspot\* -DestinationPath hotspot.zip
- Linux/macOS:
  zip -r hotspot.zip hotspot/

Notes
- These are templates for easy customization. Keep router-side pages as minimal as possible and rely on your central portal for business logic.
