<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>HotSpot login</title>
    <script src="md5.js"></script>
</head>
<body>
    <!-- RouterOS owns this form action and substitutes the login variables. -->
    <form name="login" action="$(link-login-only)" method="post" onsubmit="return doLogin();">
        <label for="username">Username or voucher</label>
        <input id="username" name="username" type="text" value="$(username)" required>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required>
        <input type="hidden" name="dst" value="$(link-orig)">
        <input type="hidden" name="popup" value="true">
        <button type="submit">Connect</button>
    </form>
    <p><a href="{{ $portalUrl }}?site_code={{ rawurlencode($siteCode) }}">Open network portal</a></p>
    <script>
        function doLogin() {
            const form = document.forms.login;
            if ('$(chap-id)' === '') return true;
            form.password.value = hexMD5('$(chap-id)' + form.password.value + '$(chap-challenge)');
            return true;
        }
    </script>
</body>
</html>
