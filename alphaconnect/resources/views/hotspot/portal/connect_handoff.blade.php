<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connecting to Internet...</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            background: #0f172a;
            color: #f8fafc;
        }
        .box {
            text-align: center;
            background: #1e293b;
            padding: 2.5rem;
            border-radius: 1rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5);
            max-width: 400px;
            width: 90%;
        }
        .spinner {
            border: 4px solid rgba(255, 255, 255, 0.1);
            width: 48px;
            height: 48px;
            border-radius: 50%;
            border-left-color: #38bdf8;
            animation: spin 1s linear infinite;
            margin: 0 auto 1.5rem;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        h2 { margin: 0 0 0.5rem; font-size: 1.25rem; }
        p { color: #94a3b8; font-size: 0.875rem; margin-bottom: 1.5rem; }
        button {
            background: #0284c7;
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            font-size: 0.875rem;
            font-weight: 600;
            border-radius: 0.5rem;
            cursor: pointer;
        }
        button:hover { background: #0369a1; }
    </style>
</head>
<body>
    <div class="box">
        <div class="spinner"></div>
        <h2>Access Granted!</h2>
        <p>Connecting your device to high-speed internet...</p>

        <!--
            RouterOS HotSpot Login Form:
            This form auto-submits client credentials to the MikroTik login servlet ($(link-login-only)).
            Supports both HTTP-CHAP and HTTP-PAP authentication modes dynamically.
        -->
        <form id="loginForm" method="POST" action="{{ $loginLink }}">
            <input type="hidden" id="usernameField" name="username" value="{{ $username }}">
            <input type="hidden" id="passwordField" name="password" value="{{ $password }}">
            <input type="hidden" name="dst" value="{{ $dst }}">
            <input type="hidden" name="popup" value="true">
            <button type="submit">Click here if not redirected automatically</button>
        </form>
    </div>

    <script>
        /**
         * Standalone MD5 implementation for RouterOS HTTP-CHAP password hashing.
         * Used by MikroTik HotSpot when login-by=http-chap is enabled on the server profile.
         */
        function hexMD5(value) {
            var words = [], bitLength = value.length * 8, a = 1732584193, b = -271733879, c = -1732584194, d = 271733878;
            value = unescape(encodeURIComponent(value));
            for (var index = 0; index < value.length; index++) words[index >> 2] |= value.charCodeAt(index) << ((index % 4) * 8);
            words[bitLength >> 5] |= 128 << (bitLength % 32);
            words[(((bitLength + 64) >>> 9) << 4) + 14] = bitLength;
            for (var offset = 0; offset < words.length; offset += 16) {
                var aa = a, bb = b, cc = c, dd = d;
                function op(q, w, s, t) { return (q + ((w << s) | (w >>> (32 - s))) + t) | 0; }
                function ff(q, w, x, y, z, s, t) { return op(q, ((w & x) | (~w & y)) + z, s, t); }
                function gg(q, w, x, y, z, s, t) { return op(q, ((w & y) | (x & ~y)) + z, s, t); }
                function hh(q, w, x, y, z, s, t) { return op(q, (w ^ x ^ y) + z, s, t); }
                function ii(q, w, x, y, z, s, t) { return op(q, (x ^ (w | ~y)) + z, s, t); }
                a=ff(a,b,c,d,words[offset]||0,7,-680876936); d=ff(d,a,b,c,words[offset+1]||0,12,-389564586); c=ff(c,d,a,b,words[offset+2]||0,17,606105819); b=ff(b,c,d,a,words[offset+3]||0,22,-1044525330);
                a=ff(a,b,c,d,words[offset+4]||0,7,-176418897); d=ff(d,a,b,c,words[offset+5]||0,12,1200080426); c=ff(c,d,a,b,words[offset+6]||0,17,-1473231341); b=ff(b,c,d,a,words[offset+7]||0,22,-45705983);
                a=ff(a,b,c,d,words[offset+8]||0,7,1770035416); d=ff(d,a,b,c,words[offset+9]||0,12,-1958414417); c=ff(c,d,a,b,words[offset+10]||0,17,-42063); b=ff(b,c,d,a,words[offset+11]||0,22,-1990404162);
                a=ff(a,b,c,d,words[offset+12]||0,7,1804603682); d=ff(d,a,b,c,words[offset+13]||0,12,-40341101); c=ff(c,d,a,b,words[offset+14]||0,17,-1502002290); b=ff(b,c,d,a,words[offset+15]||0,22,1236535329);
                a=gg(a,b,c,d,words[offset+1]||0,5,-165796510); d=gg(d,a,b,c,words[offset+6]||0,9,-1069501632); c=gg(c,d,a,b,words[offset+11]||0,14,643717713); b=gg(b,c,d,a,words[offset]||0,20,-373897302);
                a=gg(a,b,c,d,words[offset+5]||0,5,-701558691); d=gg(d,a,b,c,words[offset+10]||0,9,38016083); c=gg(c,d,a,b,words[offset+15]||0,14,-660478335); b=gg(b,c,d,a,words[offset+4]||0,20,-405537848);
                a=gg(a,b,c,d,words[offset+9]||0,5,568446438); d=gg(d,a,b,c,words[offset+14]||0,9,-1019803690); c=gg(c,d,a,b,words[offset+3]||0,14,-187363961); b=gg(b,c,d,a,words[offset+8]||0,20,1163531501);
                a=gg(a,b,c,d,words[offset+13]||0,5,-1444681467); d=gg(d,a,b,c,words[offset+2]||0,9,-51403784); c=gg(c,d,a,b,words[offset+7]||0,14,1735328473); b=gg(b,c,d,a,words[offset+12]||0,20,-1926607734);
                a=hh(a,b,c,d,words[offset+5]||0,4,-378558); d=hh(d,a,b,c,words[offset+8]||0,11,-2022574463); c=hh(c,d,a,b,words[offset+11]||0,16,1839030562); b=hh(b,c,d,a,words[offset+14]||0,23,-35309556);
                a=hh(a,b,c,d,words[offset+1]||0,4,-1530992060); d=hh(d,a,b,c,words[offset+4]||0,11,1272893353); c=hh(c,d,a,b,words[offset+7]||0,16,-155497632); b=hh(b,c,d,a,words[offset+10]||0,23,-1094730640);
                a=hh(a,b,c,d,words[offset+13]||0,4,681279174); d=hh(d,a,b,c,words[offset]||0,11,-358537222); c=hh(c,d,a,b,words[offset+3]||0,16,-722521979); b=hh(b,c,d,a,words[offset+6]||0,23,76029189);
                a=hh(a,b,c,d,words[offset+9]||0,4,-640364487); d=hh(d,a,b,c,words[offset+12]||0,11,-421815835); c=hh(c,d,a,b,words[offset+15]||0,16,530742520); b=hh(b,c,d,a,words[offset+2]||0,23,-995338651);
                a=ii(a,b,c,d,words[offset]||0,6,-198630844); d=ii(d,a,b,c,words[offset+7]||0,10,1126891415); c=ii(c,d,a,b,words[offset+14]||0,15,-1416354905); b=ii(b,c,d,a,words[offset+5]||0,21,-57434055);
                a=ii(a,b,c,d,words[offset+12]||0,6,1700485571); d=ii(d,a,b,c,words[offset+3]||0,10,-1894986606); c=ii(c,d,a,b,words[offset+10]||0,15,-1051523); b=ii(b,c,d,a,words[offset+1]||0,21,-2054922799);
                a=ii(a,b,c,d,words[offset+8]||0,6,1873313359); d=ii(d,a,b,c,words[offset+15]||0,10,-30611744); c=ii(c,d,a,b,words[offset+6]||0,15,-1560198380); b=ii(b,c,d,a,words[offset+13]||0,21,1309151649);
                a=ii(a,b,c,d,words[offset+4]||0,6,-145523070); d=ii(d,a,b,c,words[offset+11]||0,10,-1120210379); c=ii(c,d,a,b,words[offset+2]||0,15,718787259); b=ii(b,c,d,a,words[offset+9]||0,21,-343485551);
                a=(a+aa)|0;b=(b+bb)|0;c=(c+cc)|0;d=(d+dd)|0;
            }
            function hex(number) { var result=''; for (var index=0; index<4; index++) result += ('0' + ((number >>> (index * 8)) & 255).toString(16)).slice(-2); return result; }
            return hex(a)+hex(b)+hex(c)+hex(d);
        }

        document.addEventListener('DOMContentLoaded', function() {
            var chapId = @json($chapId ?? '');
            var chapChallenge = @json($chapChallenge ?? '');
            var passwordField = document.getElementById('passwordField');
            var rawPassword = passwordField.value;

            /**
             * Dynamic Protocol Adaptation:
             * 1. If RouterOS supplied chap_id & chap_challenge, the router profile has http-chap enabled.
             *    We calculate: hexMD5(chap-id + password + chap-challenge)
             * 2. If chap_id & chap_challenge are empty, the router profile uses http-pap.
             *    We transmit the password directly.
             *
             * FreeRADIUS verifies both transparently because radcheck stores Cleartext-Password.
             */
            if (chapId && chapChallenge) {
                // MikroTik HTTP-CHAP response computation
                passwordField.value = hexMD5(chapId + rawPassword + chapChallenge);
            }

            // Auto-submit after small delay to allow DOM render
            setTimeout(function() {
                document.getElementById('loginForm').submit();
            }, 600);
        });
    </script>
</body>
</html>
