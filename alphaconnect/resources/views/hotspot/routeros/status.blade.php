<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta http-equiv="pragma" content="no-cache">
    <meta http-equiv="expires" content="-1">
    <title>Connection Status · {{ $siteCode ?? 'Wi-Fi Network' }}</title>
    <style>
        :root {
            --bg-base: #06090e;
            --card-bg: rgba(15, 23, 42, 0.85);
            --border-card: rgba(51, 65, 85, 0.5);
            --brand: #0ea5e9;
            --brand-glow: rgba(14, 165, 233, 0.25);
            --emerald: #10b981;
            --emerald-glow: rgba(16, 185, 129, 0.2);
            --cyan: #06b6d4;
            --rose: #f43f5e;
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
                radial-gradient(at 0% 0%, rgba(14, 165, 233, 0.12) 0px, transparent 50%),
                radial-gradient(at 100% 100%, rgba(16, 185, 129, 0.08) 0px, transparent 50%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            color: var(--text-main);
        }

        .container {
            width: 100%;
            max-width: 440px;
            background: var(--card-bg);
            border: 1px solid var(--border-card);
            border-radius: 24px;
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7), 0 0 40px var(--brand-glow);
            overflow: hidden;
            animation: fadeIn 0.4s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(12px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* Header */
        .header {
            padding: 24px 24px 18px;
            text-align: center;
            border-bottom: 1px solid rgba(51, 65, 85, 0.35);
            background: linear-gradient(180deg, rgba(30, 41, 59, 0.5) 0%, transparent 100%);
            position: relative;
        }

        .wifi-icon-wrap {
            width: 52px;
            height: 52px;
            border-radius: 16px;
            background: var(--brand-glow);
            border: 1px solid rgba(14, 165, 233, 0.4);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 12px;
            color: var(--brand);
            box-shadow: 0 0 20px rgba(14, 165, 233, 0.3);
        }

        .wifi-icon-wrap svg {
            width: 26px;
            height: 26px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 9999px;
            background: var(--emerald-glow);
            border: 1px solid rgba(16, 185, 129, 0.35);
            color: var(--emerald);
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 8px;
        }

        .pulse-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background-color: var(--emerald);
            box-shadow: 0 0 10px var(--emerald);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.4; transform: scale(1.3); }
        }

        .title {
            font-size: 19px;
            font-weight: 900;
            letter-spacing: -0.02em;
            color: #fff;
        }

        .subtitle {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 2px;
            font-mono: system-ui;
        }

        /* Body */
        .body {
            padding: 20px 24px;
        }

        /* Metrics Grid */
        .metrics-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 18px;
        }

        .metric-card {
            background: rgba(2, 6, 23, 0.6);
            border: 1px solid rgba(51, 65, 85, 0.4);
            border-radius: 16px;
            padding: 14px;
            position: relative;
            overflow: hidden;
            transition: border-color 0.2s;
        }

        .metric-card:hover {
            border-color: rgba(14, 165, 233, 0.4);
        }

        .metric-label {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--text-muted);
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .metric-value {
            font-size: 16px;
            font-weight: 900;
            color: #ffffff;
            font-feature-settings: "tnum";
            font-variant-numeric: tabular-nums;
        }

        .metric-value.highlight-emerald { color: #34d399; }
        .metric-value.highlight-brand { color: #38bdf8; }
        .metric-value.highlight-cyan { color: #22d3ee; }

        /* Client Details Pill Box */
        .info-list {
            background: rgba(2, 6, 23, 0.5);
            border: 1px solid rgba(51, 65, 85, 0.35);
            border-radius: 16px;
            padding: 12px 16px;
            margin-bottom: 20px;
            font-size: 12px;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 7px 0;
            border-bottom: 1px solid rgba(51, 65, 85, 0.25);
        }

        .info-row:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .info-row:first-child {
            padding-top: 0;
        }

        .info-label {
            color: var(--text-muted);
            font-weight: 600;
        }

        .info-val {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-weight: 700;
            color: #e2e8f0;
            text-align: right;
        }

        /* Buttons & Actions */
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
            box-shadow: 0 6px 20px rgba(14, 165, 233, 0.45);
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
            border-color: rgba(100, 116, 139, 0.8);
        }

        .btn-danger {
            background: rgba(244, 63, 94, 0.12);
            color: #fb7185;
            border: 1px solid rgba(244, 63, 94, 0.25);
            font-size: 12px;
            padding: 10px 14px;
        }

        .btn-danger:hover {
            background: rgba(244, 63, 94, 0.22);
            border-color: rgba(244, 63, 94, 0.45);
        }

        /* Footer */
        .footer {
            padding: 14px 24px;
            background: rgba(2, 6, 23, 0.7);
            border-top: 1px solid rgba(51, 65, 85, 0.35);
            text-align: center;
            font-size: 11px;
            color: #64748b;
        }

        .footer a {
            color: var(--brand);
            text-decoration: none;
            font-weight: 600;
        }
    </style>
    <script>
        function openDestination() {
            var dst = "$(link-orig)";
            if (dst && dst !== "" && dst !== "$(link-orig)") {
                window.location.href = dst;
            } else {
                window.location.href = "https://www.google.com";
            }
        }
    </script>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <div class="wifi-icon-wrap">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M5 13a10 10 0 0 1 14 0"></path>
                    <path d="M8.5 16.5a5 5 0 0 1 7 0"></path>
                    <path d="M2 8.82a15 15 0 0 1 20 0"></path>
                    <line x1="12" y1="20" x2="12.01" y2="20"></line>
                </svg>
            </div>
            <div class="status-badge">
                <span class="pulse-dot"></span>
                <span>Active Connection</span>
            </div>
            <h1 class="title">{{ $siteCode ?? 'High-Speed Wi-Fi' }}</h1>
            <p class="subtitle">Internet Gateway Connected</p>
        </div>

        <!-- Body -->
        <div class="body">
            <!-- 2x2 Telemetry Metric Cards -->
            <div class="metrics-grid">
                <div class="metric-card">
                    <div class="metric-label">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                        Uptime
                    </div>
                    <div class="metric-value highlight-brand">$(uptime)</div>
                </div>

                <div class="metric-card">
                    <div class="metric-label">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 8 14"></polyline></svg>
                        Time Left
                    </div>
                    <div class="metric-value highlight-emerald">$(session-time-left)</div>
                </div>

                <div class="metric-card">
                    <div class="metric-label">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        Downloaded
                    </div>
                    <div class="metric-value highlight-emerald">$(bytes-out-nice)</div>
                </div>

                <div class="metric-card">
                    <div class="metric-label">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                        Uploaded
                    </div>
                    <div class="metric-value highlight-cyan">$(bytes-in-nice)</div>
                </div>
            </div>

            <!-- Client Hardware Details -->
            <div class="info-list">
                <div class="info-row">
                    <span class="info-label">Account / Code:</span>
                    <span class="info-val">$(username)</span>
                </div>
                <div class="info-row">
                    <span class="info-label">IP Address:</span>
                    <span class="info-val">$(ip)</span>
                </div>
                <div class="info-row">
                    <span class="info-label">MAC Address:</span>
                    <span class="info-val">$(mac)</span>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="actions">
                <button type="button" onclick="openDestination()" class="btn btn-primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><polyline points="12 16 16 12 12 8"></polyline><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                    <span>Continue Browsing</span>
                </button>

                <button type="button" onclick="window.location.reload()" class="btn btn-secondary">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
                    <span>Refresh Session Stats</span>
                </button>

                <a href="$(link-logout)?erase-cookie=on" class="btn btn-danger">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                    <span>Disconnect / Log Out</span>
                </a>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            Powered by <strong>AlphaConnect</strong> · High-Speed Internet
        </div>
    </div>
</body>
</html>
