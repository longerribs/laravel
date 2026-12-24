> **Historical reference, not the current implementation.** This document contains
> standalone PHP and SQL examples for a proposed portal. AlphaConnect's current flow
> is implemented in Laravel; endpoints such as `/hotspot/login.php` and handlers such
> as `redeem.php` and `pay.php` in this document are examples, not current app routes.
> For the live flow, see [Payment Activation and RouterOS Connection Architecture](./Payment%20Activation%20and%20RouterOS%20Connection%20Architecture.md)
> and [hotspot sequence](./hotspot%20sequence.md), and verify details against `routes/web.php`
> and the corresponding controllers/services.

Yes — the clean way to think about this is:

**MikroTik handles the redirect, your PHP app handles the portal/theme, and FreeRADIUS handles authentication + accounting.** MikroTik HotSpot can serve different servlet pages per server profile using `html-directory` or `html-override-directory`, and its `login.html` can receive `username`, `password`, `dst`, `popup`, and RADIUS passthrough fields. FreeRADIUS’s SQL schema includes the core tables `radcheck`, `radreply`, `radgroupcheck`, `radgroupreply`, `radusergroup`, `radacct`, `radpostauth`, and `nas`. ([MikroTik][1])

## 1) Keep FreeRADIUS tables separate from your custom portal tables

### FreeRADIUS side

These are the tables FreeRADIUS already expects:

* `nas` — trusted RADIUS clients; stores `nasname`, `secret`, and `description`. ([wiki.freeradius.org][2])
* `radcheck` — per-user check items such as passwords; the docs show `Cleartext-Password` being stored here. ([wiki.freeradius.org][3])
* `radreply` — per-user reply attributes. ([wiki.freeradius.org][3])
* `radusergroup` — maps a username to a group. ([wiki.freeradius.org][2])
* `radgroupcheck` / `radgroupreply` — group-level check and reply attributes. ([wiki.freeradius.org][2])
* `radacct` — accounting records, including session start/stop times, session time, input/output octets, and station IDs. ([wiki.freeradius.org][2])
* `radpostauth` — authentication logging. ([wiki.freeradius.org][2])

### Your custom app side

These are **your** tables, not FreeRADIUS’s:

* `hotspot_sites`
* `portal_themes`
* `portal_theme_settings`
* `plans`
* `customers`
* `vouchers`
* `payments`
* `usage_snapshots`

That split is the simplest because it keeps **appearance**, **billing**, and **auth** separate.

## 2) How the tables should relate

Use this as the main relationship map:

* `hotspot_sites.radius_nas_id` → `nas.id`
* `hotspot_sites.active_theme_id` → `portal_themes.id`
* `hotspot_sites.site_code` → used in the portal URL as a safe lookup key
* `plans.radius_group_name` → matches `radusergroup.GroupName` and `radgroupreply.GroupName`
* `vouchers.plan_id` → `plans.id`
* `vouchers.site_id` → `hotspot_sites.id`
* `customers.id` → linked to `vouchers.customer_id`, `payments.customer_id`, `usage_snapshots.customer_id`
* `usage_snapshots` can be filled from `radacct` or from your own app after accounting is read

The important trust rule is: **the browser never tells you which NAS to trust**. The trusted router identity lives in FreeRADIUS `nas`, which stores `nasname` and `secret`, so the safe pattern is to register the real MikroTik router there and never accept a NAS identity from query strings or form input. That is the clean anti-spoofing approach implied by the schema. ([wiki.freeradius.org][2])

## 3) Full captive portal URL

A practical portal URL looks like this:

```text
https://portal.alphanet.co.ke/hotspot/login.php?site=MOLO01&mac=AA:BB:CC:DD:EE:FF&ip=192.168.88.25&dst=https%3A%2F%2Fexample.com&link_login_only=http%3A%2F%2F192.168.88.1%2Flogin&chap_id=123&chap_challenge=abc123
```

What it means:

* `site=MOLO01` → which hotspot/site this visitor belongs to
* `mac` and `ip` → device identity for convenience and session tracking
* `dst` → the page the user originally wanted
* `link_login_only` → the MikroTik login endpoint
* `chap_id` / `chap_challenge` → needed if you use CHAP login flow

MikroTik documents `dst` as the original URL requested before redirect, and the login page can receive CHAP-related values too. ([MikroTik][1])

## 4) How the flow fits together from URL to theme rendering

1. MikroTik blocks unauthenticated traffic.
2. MikroTik sends the browser to your portal URL.
3. PHP reads `site=MOLO01`.
4. PHP looks up `hotspot_sites`.
5. PHP fetches the active theme from `portal_themes`.
6. PHP renders the page using that theme.
7. If the package is expired, PHP also queries previous usage from `radacct` or your `usage_snapshots` table and shows it above the login area.
8. User logs in or buys a voucher.
9. Your app writes to the custom tables and, where needed, to FreeRADIUS tables.
10. FreeRADIUS decides Accept/Reject.
11. MikroTik opens the session.

That is the first-principles version: **redirect → select site → select theme → authenticate → account → allow traffic**.

## 5) Simple SQL sketch for the custom side

```sql
CREATE TABLE portal_themes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(50) NOT NULL UNIQUE,
  theme_name VARCHAR(100) NOT NULL,
  primary_color VARCHAR(20) NOT NULL,
  logo_url VARCHAR(255) NOT NULL,
  welcome_text VARCHAR(255) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE hotspot_sites (
  id INT AUTO_INCREMENT PRIMARY KEY,
  site_code VARCHAR(30) NOT NULL UNIQUE,
  site_name VARCHAR(100) NOT NULL,
  radius_nas_id INT NOT NULL,
  active_theme_id INT NOT NULL,
  public_portal_url VARCHAR(255) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  CONSTRAINT fk_site_nas FOREIGN KEY (radius_nas_id) REFERENCES nas(id),
  CONSTRAINT fk_site_theme FOREIGN KEY (active_theme_id) REFERENCES portal_themes(id)
);

CREATE TABLE plans (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plan_name VARCHAR(100) NOT NULL,
  price_kes DECIMAL(10,2) NOT NULL,
  duration_minutes INT NOT NULL,
  radius_group_name VARCHAR(64) NOT NULL
);
```

You can keep `plans.radius_group_name` aligned with `radusergroup.GroupName` and `radgroupreply.GroupName`.

---

# 6) Code

Below is a minimal, commented example that matches the design above.

## A. MikroTik `redirect.html`

This is the router-side redirect page. It simply forwards the visitor to your PHP portal.

```html
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta http-equiv="refresh" content="0; url=https://portal.alphanet.co.ke/hotspot/login.php?site=MOLO01&mac=$(mac)&ip=$(ip)&dst=$(link-orig)&link_login_only=$(link-login-only)&chap_id=$(chap-id)&chap_challenge=$(chap-challenge)">
  <title>Redirecting...</title>
</head>
<body>
  <p>Redirecting to portal...</p>

  <script>
    // JS fallback if meta refresh is blocked.
    window.location.href =
      "https://portal.alphanet.co.ke/hotspot/login.php" +
      "?site=MOLO01" +
      "&mac=$(mac)" +
      "&ip=$(ip)" +
      "&dst=$(link-orig)" +
      "&link_login_only=$(link-login-only)" +
      "&chap_id=$(chap-id)" +
      "&chap_challenge=$(chap-challenge)";
  </script>
</body>
</html>
```

MikroTik’s HotSpot custom pages support `redirect.html`, `login.html`, and the `dst` / CHAP variables you see above. ([MikroTik][1])

---

## B. MikroTik `login.html`

If you still want a local fallback login page on the router, keep it simple and let it submit to the router login endpoint.

```html
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Hotspot Login</title>
  <script src="md5.js"></script>
  <script>
    // Only needed if you use http-chap.
    function doLogin() {
      var f = document.forms.login;
      f.password.value = hexMD5('$(chap-id)' + f.password.value + '$(chap-challenge)');
      return true;
    }
  </script>
</head>
<body>
  <h1>Welcome</h1>

  <!-- This posts to MikroTik's own login endpoint -->
  <form name="login" action="$(link-login-only)" method="post" onsubmit="return doLogin();">
    <input type="hidden" name="dst" value="$(link-orig)">
    <input type="hidden" name="popup" value="true">

    <label>Username</label>
    <input type="text" name="username">

    <label>Password / Voucher</label>
    <input type="password" name="password">

    <button type="submit">Login</button>
  </form>
</body>
</html>
```

The MikroTik docs state that `login.html` can receive `username`, `password`, `dst`, `popup`, and CHAP values, and that CHAP uses an MD5 hash of `chap-id`, password, and `chap-challenge`. ([MikroTik][1])

---

## C. PHP DB connection: `db.php`

```php
<?php
// db.php
// Shared PDO connection used by the portal pages.

$dsn = 'mysql:host=127.0.0.1;dbname=portal;charset=utf8mb4';
$user = 'portal_user';
$pass = 'strong_password_here';

$pdo = new PDO($dsn, $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
```

---

## D. Portal front page: `login.php`

This reads the site, loads the active theme, and shows previous usage when the package is expired.

```php
<?php
require __DIR__ . '/../db.php';

// Safe input from the redirect URL
$siteCode = $_GET['site'] ?? '';
$mac = $_GET['mac'] ?? '';
$ip  = $_GET['ip'] ?? '';
$dst = $_GET['dst'] ?? '';
$linkLoginOnly = $_GET['link_login_only'] ?? '';
$chapId = $_GET['chap_id'] ?? '';
$chapChallenge = $_GET['chap_challenge'] ?? '';

// 1) Read site + active theme
$sql = "
    SELECT
        hs.id AS site_id,
        hs.site_code,
        hs.site_name,
        hs.status,
        pt.id AS theme_id,
        pt.slug,
        pt.theme_name,
        pt.primary_color,
        pt.logo_url,
        pt.welcome_text
    FROM hotspot_sites hs
    JOIN portal_themes pt ON pt.id = hs.active_theme_id
    WHERE hs.site_code = :site_code
      AND hs.status = 'active'
      AND pt.enabled = 1
    LIMIT 1
";
$stmt = $pdo->prepare($sql);
$stmt->execute(['site_code' => $siteCode]);
$site = $stmt->fetch();

if (!$site) {
    http_response_code(404);
    exit('Unknown hotspot site.');
}

// 2) Check if the account/package is expired.
//    For simplicity, this example assumes you have a customer record by MAC.
$expired = false;
$previousUsage = null;

$usageStmt = $pdo->prepare("
    SELECT AcctStartTime, AcctStopTime, AcctSessionTime, AcctInputOctets, AcctOutputOctets
    FROM radacct
    WHERE CallingStationId = :mac
    ORDER BY AcctStopTime DESC
    LIMIT 1
");
$usageStmt->execute(['mac' => $mac]);
$previousUsage = $usageStmt->fetch();

// This is your own business rule.
// Replace it with your real expiry check from vouchers/plans/customers.
$expired = false; // set true when plan is expired

?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title><?= htmlspecialchars($site['site_name']) ?> Portal</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <style>
    :root {
      --primary: <?= htmlspecialchars($site['primary_color']) ?>;
    }

    body {
      margin: 0;
      font-family: Arial, sans-serif;
      background: #f6f7fb;
      color: #222;
    }

    .hero {
      background: var(--primary);
      color: white;
      padding: 24px;
    }

    .card {
      max-width: 520px;
      margin: -24px auto 24px;
      background: white;
      border-radius: 18px;
      padding: 20px;
      box-shadow: 0 10px 30px rgba(0,0,0,.08);
    }

    .muted { color: #666; font-size: 14px; }
    .field { margin-bottom: 12px; }
    input, button {
      width: 100%;
      padding: 12px;
      border-radius: 10px;
      border: 1px solid #ddd;
      box-sizing: border-box;
    }
    button {
      background: var(--primary);
      color: white;
      border: 0;
      font-weight: 700;
      cursor: pointer;
    }
    .usage {
      background: #fafafa;
      padding: 12px;
      border-radius: 12px;
      margin-bottom: 16px;
    }
  </style>
</head>
<body>

  <div class="hero">
    <h1><?= htmlspecialchars($site['welcome_text']) ?></h1>
    <p class="muted" style="color: rgba(255,255,255,.9);">
      <?= htmlspecialchars($site['site_name']) ?>
    </p>
  </div>

  <div class="card">
    <?php if ($expired && $previousUsage): ?>
      <div class="usage">
        <strong>Previous usage</strong><br>
        Start: <?= htmlspecialchars($previousUsage['AcctStartTime']) ?><br>
        Stop: <?= htmlspecialchars($previousUsage['AcctStopTime']) ?><br>
        Session time: <?= htmlspecialchars($previousUsage['AcctSessionTime']) ?> seconds<br>
        In: <?= htmlspecialchars($previousUsage['AcctInputOctets']) ?> bytes<br>
        Out: <?= htmlspecialchars($previousUsage['AcctOutputOctets']) ?> bytes
      </div>
    <?php endif; ?>

    <form method="post" action="redeem.php">
      <input type="hidden" name="site_code" value="<?= htmlspecialchars($siteCode) ?>">
      <input type="hidden" name="mac" value="<?= htmlspecialchars($mac) ?>">
      <input type="hidden" name="ip" value="<?= htmlspecialchars($ip) ?>">
      <input type="hidden" name="dst" value="<?= htmlspecialchars($dst) ?>">
      <input type="hidden" name="link_login_only" value="<?= htmlspecialchars($linkLoginOnly) ?>">
      <input type="hidden" name="chap_id" value="<?= htmlspecialchars($chapId) ?>">
      <input type="hidden" name="chap_challenge" value="<?= htmlspecialchars($chapChallenge) ?>">

      <div class="field">
        <label>Voucher</label>
        <input type="text" name="voucher" placeholder="Enter voucher code" required>
      </div>

      <div class="field">
        <button type="submit">Continue</button>
      </div>
    </form>

    <hr>

    <form method="post" action="pay.php">
      <input type="hidden" name="site_code" value="<?= htmlspecialchars($siteCode) ?>">
      <input type="hidden" name="mac" value="<?= htmlspecialchars($mac) ?>">
      <input type="hidden" name="ip" value="<?= htmlspecialchars($ip) ?>">

      <div class="field">
        <label>Buy access with M-Pesa</label>
        <button type="submit">Pay Now</button>
      </div>
    </form>
  </div>

</body>
</html>
```

`radacct` is the right place to read previous usage from because FreeRADIUS stores session and octet accounting there. ([wiki.freeradius.org][2])

---

## E. Voucher redeem handler: `redeem.php`

This is the simplest pattern: validate the voucher in your custom table, then create the FreeRADIUS auth record. FreeRADIUS uses `radcheck` for per-user check items, and `radusergroup` for group assignment. ([wiki.freeradius.org][3])

```php
<?php
require __DIR__ . '/../db.php';

$voucher = trim($_POST['voucher'] ?? '');
$siteCode = $_POST['site_code'] ?? '';
$mac = $_POST['mac'] ?? '';
$ip  = $_POST['ip'] ?? '';
$dst = $_POST['dst'] ?? '';
$linkLoginOnly = $_POST['link_login_only'] ?? '';
$chapId = $_POST['chap_id'] ?? '';
$chapChallenge = $_POST['chap_challenge'] ?? '';

if ($voucher === '') {
    exit('Voucher is required.');
}

// 1) Validate voucher in your custom table
$stmt = $pdo->prepare("
    SELECT v.id, v.code, p.radius_group_name
    FROM vouchers v
    JOIN plans p ON p.id = v.plan_id
    JOIN hotspot_sites hs ON hs.id = v.site_id
    WHERE v.code = :code
      AND v.status = 'unused'
      AND hs.site_code = :site_code
    LIMIT 1
");
$stmt->execute([
    'code' => $voucher,
    'site_code' => $siteCode,
]);
$row = $stmt->fetch();

if (!$row) {
    exit('Invalid or used voucher.');
}

// 2) Mark voucher as used
$upd = $pdo->prepare("UPDATE vouchers SET status = 'used', used_at = NOW() WHERE id = :id");
$upd->execute(['id' => $row['id']]);

// 3) Create a FreeRADIUS user record.
//    Simple pattern: voucher code becomes username and password.
$pdo->beginTransaction();

$check = $pdo->prepare("
    INSERT INTO radcheck (UserName, Attribute, op, Value)
    VALUES (:u, 'Cleartext-Password', ':=', :v)
");
$check->execute([
    'u' => $voucher,
    'v' => $voucher,
]);

$group = $pdo->prepare("
    INSERT INTO radusergroup (UserName, GroupName, priority)
    VALUES (:u, :g, 1)
");
$group->execute([
    'u' => $voucher,
    'g' => $row['radius_group_name'],
]);

$pdo->commit();

// 4) Send the browser to MikroTik login endpoint
//    The router will authenticate using FreeRADIUS.
header("Location: {$linkLoginOnly}?username=" . urlencode($voucher) . "&password=" . urlencode($voucher) . "&dst=" . urlencode($dst));
exit;
```

The docs show `radcheck` for per-user check items and `radusergroup` for assigning users to groups, which is why this mapping stays simple and clean. ([wiki.freeradius.org][3])

---

## F. Payment provider post: `pay.php`

Use a provider-specific checkout endpoint and callback URL. This is only a template.

```php
<?php
require __DIR__ . '/../db.php';

$siteCode = $_POST['site_code'] ?? '';
$mac = $_POST['mac'] ?? '';
$ip  = $_POST['ip'] ?? '';

$amount = 50; // example package price
$callbackUrl = 'https://portal.alphanet.co.ke/hotspot/payment-callback.php';

$payload = [
    'amount' => $amount,
    'currency' => 'KES',
    'callback_url' => $callbackUrl,
    'reference' => 'HOTSPOT-' . $siteCode . '-' . time(),
    'mac' => $mac,
    'ip' => $ip,
    'site_code' => $siteCode,
];

// Example provider URL only
$providerUrl = 'https://payments.example-provider.com/api/checkout';

$ch = curl_init($providerUrl);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode($payload),
]);

$response = curl_exec($ch);
curl_close($ch);

echo $response ?: 'Payment request sent.';
```

---

## G. Remember user method: `remember.php`

For remembering a user, use a **signed HTTP-only cookie** in your app. The router itself also supports `cookie` and `mac-cookie` HotSpot login methods, which are useful when you want the device remembered at the hotspot layer. ([MikroTik][4])

```php
<?php
require __DIR__ . '/../db.php';

// Example: after successful login, store a random token.
$customerId = (int)($_POST['customer_id'] ?? 0);
$token = bin2hex(random_bytes(32));
$tokenHash = password_hash($token, PASSWORD_DEFAULT);

$pdo->prepare("UPDATE customers SET remember_token_hash = :h WHERE id = :id")
    ->execute(['h' => $tokenHash, 'id' => $customerId]);

setcookie('remember_token', $token, [
    'expires'  => time() + 60 * 60 * 24 * 30,
    'path'     => '/',
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);

echo "Remembered.";
```

---

## H. Sync to a remote VPS: `sync_vps.php`

```php
<?php
// Send a session or billing event to your remote VPS.
// Example URL only.

$endpoint = 'https://vps.example.com/api/hotspot-sync.php';
$secret = 'shared_sync_secret';

$payload = [
    'site_code' => 'MOLO01',
    'mac' => 'AA:BB:CC:DD:EE:FF',
    'event' => 'voucher_used',
    'session_time' => 3600,
    'bytes_in' => 123456,
    'bytes_out' => 654321,
];

$ch = curl_init($endpoint);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $secret,
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
]);

$result = curl_exec($ch);
curl_close($ch);

echo $result ?: 'Synced.';
```

---

## 7) The key design choice

The simplest, cleanest design for your system is:

* **MikroTik**: only redirect and enforce access
* **FreeRADIUS**: only authenticate and account
* **Your PHP app**: only theme, billing, vouchers, and usage display
* **`nas`**: only trusted router inventory
* **`radacct`**: only accounting history
* **custom tables**: only business logic and UI control

That separation keeps the portal easy to switch by site, and it avoids trying to make one table do everything.

A network engineer would say the router is the gate, the RADIUS server is the verifier, and the portal is just the face of the system. A backend engineer would say the same thing in different words: **the database owns state, not the HTML.**

If you want, I can turn this into a **single clean ER diagram + folder structure** for `portal/`, `hotspot/`, `radius/`, and `vps-sync/`.

[1]: https://help.mikrotik.com/docs/spaces/ROS/pages/87162881/Hotspot%2Bcustomisation "Hotspot customisation - RouterOS - MikroTik Documentation"
[2]: https://wiki.freeradius.org/config/MySQL-DDL-script "config/MySQL DDL script"
[3]: https://wiki.freeradius.org/guide/SQL-HOWTO "guide/SQL HOWTO"
[4]: https://help.mikrotik.com/docs/spaces/ROS/pages/56459266/HotSpot%2B-%2BCaptive%2Bportal "HotSpot - Captive portal - RouterOS - MikroTik Documentation"
