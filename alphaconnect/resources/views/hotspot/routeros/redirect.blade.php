<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>Redirecting to portal</title>
</head>
<body>
    <p>Redirecting to the network portal...</p>
    <script>
        // RouterOS replaces these variables before serving this page.
        const portal = @json($portalUrl);
        const query = new URLSearchParams({
            site: '$(hotspot)',
            site_code: @json($siteCode),
            mac: '$(mac)',
            ip: '$(ip)',
            dst: '$(link-orig)',
            link_login_only: '$(link-login-only)',
            chap_id: '$(chap-id)',
            chap_challenge: '$(chap-challenge)'
        });
        window.location.replace(portal + '?' + query.toString());
    </script>
</body>
</html>
