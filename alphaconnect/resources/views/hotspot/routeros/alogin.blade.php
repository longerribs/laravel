<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta http-equiv="pragma" content="no-cache">
    <meta http-equiv="expires" content="-1">
    <title>Connected · {{ $siteCode ?? 'Wi-Fi Network' }}</title>
    <style>
        :root {
            --bg-base: #06090e;
            --card-bg: rgba(15, 23, 42, 0.85);
            --border-card: rgba(51, 65, 85, 0.5);
            --brand: #0ea5e9;
            --brand-glow: rgba(14, 165, 233, 0.25);
            --emerald: #10b981;
            --emerald-glow: rgba(16, 185, 129, 0.25);
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            background-color: var(--bg-base);
            background-image: 
                radial-gradient(at 50% 20%, rgba(16, 185, 129, 0.15) 0px, transparent 60%),
                radial-gradient(at 100% 100%, rgba(14, 165, 233, 0.08) 0px, transparent 50%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            color: var(--text-main);
        }

        .container {
            width: 100%;
            max-width: 420px;
            background: var(--card-bg);
            border: 1px solid var(--border-card);
            border-radius: 28px;
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7), 0 0 40px var(--emerald-glow);
            padding: 36px 28px 28px;
            text-align: center;
            animation: fadeIn 0.4s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(14px) scale(0.97); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* Success Checkmark */
        .icon-circle {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.2) 0%, rgba(5, 150, 105, 0.3) 100%);
            border: 2px solid var(--emerald);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: var(--emerald);
            box-shadow: 0 0 30px var(--emerald-glow);
            animation: bounceIn 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        @keyframes bounceIn {
            0% { transform: scale(0.3); opacity: 0; }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); opacity: 1; }
        }

        .icon-circle svg {
            width: 36px;
            height: 36px;
            stroke-dasharray: 50;
            stroke-dashoffset: 50;
            animation: drawCheck 0.6s 0.2s ease forwards;
        }

        @keyframes drawCheck {
            to { stroke-dashoffset: 0; }
        }

        .title {
            font-size: 22px;
            font-weight: 900;
            letter-spacing: -0.02em;
            color: #ffffff;
            margin-bottom: 6px;
        }

        .subtitle {
            font-size: 13px;
            color: var(--text-muted);
            line-height: 1.5;
            margin-bottom: 24px;
        }

        /* Progress Bar */
        .progress-box {
            background: rgba(2, 6, 23, 0.6);
            border: 1px solid rgba(51, 65, 85, 0.4);
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 20px;
        }

        .progress-label {
            font-size: 11px;
            color: #94a3b8;
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .progress-track {
            height: 6px;
            width: 100%;
            background: rgba(51, 65, 85, 0.4);
            border-radius: 9999px;
            overflow: hidden;
            position: relative;
        }

        .progress-bar {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #10b981 0%, #0ea5e9 100%);
            border-radius: 9999px;
            animation: fillProgress 1.8s ease-in-out forwards;
        }

        @keyframes fillProgress {
            0% { width: 0%; }
            100% { width: 100%; }
        }

        /* Actions */
        .actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 12px 18px;
            border-radius: 14px;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .btn-primary {
            background: linear-gradient(135deg, #0284c7 0%, #0ea5e9 100%);
            color: #ffffff;
            box-shadow: 0 4px 14px rgba(14, 165, 233, 0.35);
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            background: linear-gradient(135deg, #0369a1 0%, #0284c7 100%);
        }

        .btn-secondary {
            background: rgba(15, 23, 42, 0.8);
            color: #cbd5e1;
            border: 1px solid rgba(51, 65, 85, 0.6);
        }

        .btn-secondary:hover {
            background: rgba(30, 41, 59, 0.8);
            color: #ffffff;
        }

        .footer {
            margin-top: 20px;
            font-size: 11px;
            color: #64748b;
        }
    </style>
    <script>
        const targetUrl = "$(link-orig)";
        const statusUrl = "$(link-status)";

        function redirectNow() {
            if (targetUrl && targetUrl !== "" && targetUrl !== "$(link-orig)") {
                window.location.replace(targetUrl);
            } else if (statusUrl && statusUrl !== "" && statusUrl !== "$(link-status)") {
                window.location.replace(statusUrl);
            } else {
                window.location.replace("https://www.google.com");
            }
        }

        // Automatic redirect after 1.8 seconds
        setTimeout(redirectNow, 1800);
    </script>
</head>
<body>
    <div class="container">
        <!-- Success Check Icon -->
        <div class="icon-circle">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
        </div>

        <h1 class="title">You're Connected!</h1>
        <p class="subtitle">Your device has been authenticated successfully. Full internet access is now active.</p>

        <!-- Progress Box -->
        <div class="progress-box">
            <div class="progress-label">
                <span>Redirecting...</span>
                <span>Ready</span>
            </div>
            <div class="progress-track">
                <div class="progress-bar"></div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="actions">
            <button type="button" onclick="redirectNow()" class="btn btn-primary">
                <span>Continue to Internet</span>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
            </button>

            <a href="$(link-status)" class="btn btn-secondary">
                <span>View Session Status</span>
            </a>
        </div>

        <div class="footer">
            Powered by <strong>AlphaConnect</strong> · High-Speed Internet
        </div>
    </div>
</body>
</html>
