<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta http-equiv="refresh" content="2; url=$(link-orig)">
    <title>Advertisement · {{ $siteCode ?? 'Wi-Fi Network' }}</title>
    <style>
        :root {
            --bg-base: #06090e;
            --card-bg: rgba(15, 23, 42, 0.85);
            --border-card: rgba(51, 65, 85, 0.5);
            --brand: #0ea5e9;
            --brand-glow: rgba(14, 165, 233, 0.25);
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }

        body {
            background-color: var(--bg-base);
            background-image: radial-gradient(at 50% 20%, rgba(14, 165, 233, 0.12) 0px, transparent 60%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            color: var(--text-main);
        }

        .container {
            width: 100%;
            max-width: 400px;
            background: var(--card-bg);
            border: 1px solid var(--border-card);
            border-radius: 24px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7), 0 0 40px var(--brand-glow);
            padding: 32px 24px;
            text-align: center;
        }

        .spinner {
            width: 44px;
            height: 44px;
            margin: 0 auto 16px;
            border: 3px solid rgba(14, 165, 233, 0.2);
            border-top-color: var(--brand);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        @keyframes spin { to { transform: rotate(360deg); } }

        h2 { font-size: 18px; font-weight: 700; margin-bottom: 8px; color: #fff; }
        p { font-size: 13px; color: var(--text-muted); margin-bottom: 20px; }
        a { color: var(--brand); text-decoration: none; font-weight: 600; font-size: 13px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="spinner"></div>
        <h2>Continuing to your destination</h2>
        <p>You are connected to the network. Redirecting shortly...</p>
        <a href="$(link-orig)">Click here if you are not redirected automatically</a>
    </div>
</body>
</html>
