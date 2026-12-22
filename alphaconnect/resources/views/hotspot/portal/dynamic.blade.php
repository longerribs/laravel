<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $config['site']['brand_name'] ?? $config['branding']['brand_name'] ?? 'ALPHACONNECT' }} — Captive Portal</title>
    
    <!-- Google Fonts Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary-color: {{ $config['tokens']['primary_color'] ?? '#d97706' }};
            --secondary-color: {{ $config['tokens']['secondary_color'] ?? '#b45309' }};
            --surface-color: {{ $config['tokens']['surface_color'] ?? '#ffffff' }};
            --text-color: {{ $config['tokens']['text_color'] ?? '#0f172a' }};
            --radius: {{ $config['tokens']['radius'] ?? '20px' }};
            --font-family: 'Inter', system-ui, -apple-system, sans-serif;
            --brand-glow: {{ ($config['tokens']['primary_color'] ?? '#d97706') . '33' }};
            --body-bg: {{ $config['tokens']['background_color'] ?? 'linear-gradient(145deg, #090d16 0%, #111827 50%, #090d16 100%)' }};
            --card-bg: {{ $config['tokens']['card_bg'] ?? '#f8fafc' }};
            --card-border: {{ $config['tokens']['card_border'] ?? '#e2e8f0' }};
        }

        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        body {
            margin: 0;
            font-family: var(--font-family);
            background: var(--body-bg);
            color: var(--text-color);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px 10px;
        }

        .portal-wrapper {
            width: min(100%, 540px);
            background: var(--surface-color);
            color: var(--text-color);
            border-radius: var(--radius);
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(255, 255, 255, 0.08);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            animation: fadeIn 0.3s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Portal Header */
        .portal-header {
            background: #ffffff;
            padding: 24px 20px 14px;
            text-align: center;
            border-bottom: 1px solid #f1f5f9;
            position: relative;
        }

        .brand-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
        }

        .brand-logo {
            width: 44px;
            height: 44px;
            object-fit: contain;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 4px;
        }

        .brand-title {
            font-size: 1.35rem;
            font-weight: 900;
            margin: 0;
            letter-spacing: -0.03em;
            color: #0f172a;
        }

        .brand-subtitle {
            font-size: 0.8rem;
            color: #64748b;
            margin: 2px 0 0;
            font-weight: 500;
        }

        .portal-body {
            padding: 16px 18px 24px;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        /* Top Action Card: Quick Connect */
        .quick-connect-card {
            background: var(--surface-color);
            border: 1.5px solid var(--card-border);
            border-radius: 16px;
            padding: 14px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.02);
        }

        .quick-connect-card:hover {
            border-color: var(--primary-color);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px var(--brand-glow);
        }

        .quick-connect-title {
            font-size: 0.92rem;
            font-weight: 800;
            color: var(--text-color);
            margin: 0 0 2px;
        }

        .quick-connect-desc {
            font-size: 0.76rem;
            color: #64748b;
            margin: 0;
        }

        .quick-connect-arrow {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            color: #475569;
            font-weight: 800;
            transition: all 0.2s;
            flex-shrink: 0;
        }

        .quick-connect-card:hover .quick-connect-arrow {
            background: var(--primary-color);
            color: #ffffff;
        }

        /* Top Action Card: Smart TV / Device Setup */
        .tv-banner-card {
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
            border-radius: 16px;
            padding: 18px 16px;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
            position: relative;
            overflow: hidden;
        }

        .tv-banner-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: rgba(217, 119, 6, 0.1);
            color: var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            margin-bottom: 2px;
        }

        .tv-banner-title {
            font-size: 0.95rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0;
        }

        .tv-banner-subtitle {
            font-size: 0.78rem;
            color: #64748b;
            margin: 0 0 8px;
            max-width: 340px;
        }

        .btn-tv-setup {
            background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
            color: #ffffff;
            font-weight: 800;
            font-size: 0.82rem;
            padding: 9px 22px;
            border-radius: 12px;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 14px rgba(217, 119, 6, 0.28);
            transition: all 0.2s ease;
        }

        .btn-tv-setup:hover {
            transform: scale(1.02);
            box-shadow: 0 6px 18px rgba(217, 119, 6, 0.35);
        }

        /* Active Subscription Detected (Cookie-based Auto-Connect Banner) */
        .active-session-card {
            background: linear-gradient(135deg, #064e3b 0%, #022c22 100%);
            border: 1.5px solid #059669;
            border-radius: 16px;
            padding: 14px 16px;
            color: #ecfdf5;
            box-shadow: 0 4px 18px rgba(5, 150, 105, 0.2);
            animation: fadeInDown 0.3s ease-out;
        }

        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .active-session-header {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 6px;
        }

        .active-pulse-dot {
            width: 8px;
            height: 8px;
            background: #34d399;
            border-radius: 50%;
            box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.7);
            animation: pulseActive 1.6s infinite;
        }

        @keyframes pulseActive {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(52, 211, 153, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(52, 211, 153, 0); }
        }

        .active-session-tag {
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #6ee7b7;
        }

        .active-session-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .active-pkg-title {
            font-size: 0.95rem;
            font-weight: 900;
            margin: 0;
            color: #ffffff;
            letter-spacing: -0.01em;
        }

        .active-pkg-sub {
            font-size: 0.75rem;
            color: #a7f3d0;
            margin: 2px 0 0;
        }

        .btn-resume-session {
            background: #10b981;
            color: #064e3b;
            font-weight: 900;
            font-size: 0.82rem;
            padding: 9px 18px;
            border-radius: 12px;
            border: none;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(16, 185, 129, 0.35);
            transition: all 0.2s ease;
            white-space: nowrap;
        }

        .btn-resume-session:hover {
            background: #34d399;
            transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(52, 211, 153, 0.45);
        }

        .btn-resume-session:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        /* Section Heading */
        .section-header {
            text-align: center;
            margin: 10px 0 2px;
        }

        .section-title {
            font-size: 1.05rem;
            font-weight: 900;
            color: #0f172a;
            letter-spacing: -0.02em;
            margin: 0;
        }

        /* Packages Grid matching previewcaptive & TV.png */
        .packages-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }

        @media (max-width: 420px) {
            .packages-grid {
                grid-template-columns: 1fr;
            }
        }

        .package-box {
            background: var(--surface-color);
            border: 1.5px solid var(--card-border);
            border-radius: 16px;
            padding: 14px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            transition: all 0.2s ease;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.02);
            text-align: center;
        }

        .package-box:hover {
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px var(--brand-glow);
        }

        .package-badge-tag {
            position: absolute;
            top: -9px;
            right: 12px;
            font-size: 0.65rem;
            font-weight: 900;
            padding: 2px 8px;
            border-radius: 999px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
        }

        .tag-best-seller {
            background: var(--primary-color);
            color: #ffffff;
        }

        .tag-popular {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .tag-best-value {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .pkg-name {
            font-size: 0.88rem;
            font-weight: 800;
            color: var(--text-color);
            margin: 2px 0 6px;
            line-height: 1.25;
            min-height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .pkg-price-row {
            margin: 4px 0 6px;
        }

        .pkg-currency {
            font-size: 0.7rem;
            font-weight: 800;
            color: var(--primary-color);
            margin-right: 2px;
        }

        .pkg-amount {
            font-size: 1.5rem;
            font-weight: 900;
            color: var(--text-color);
            letter-spacing: -0.03em;
        }

        .pkg-duration {
            font-size: 0.74rem;
            color: #64748b;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .pkg-pills {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }

        .pill {
            font-size: 0.65rem;
            font-weight: 800;
            padding: 2px 6px;
            border-radius: 6px;
        }

        .pill-speed {
            background: #fef3c7;
            color: #b45309;
            border: 1px solid #fde68a;
        }

        .pill-cap {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }

        .pill-devices {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .btn-buy {
            width: 100%;
            background: #1e293b;
            color: #ffffff;
            font-weight: 800;
            font-size: 0.8rem;
            padding: 9px;
            border-radius: 10px;
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .package-box:hover .btn-buy,
        .btn-buy:hover {
            background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
            box-shadow: 0 4px 12px rgba(217, 119, 6, 0.3);
        }

        /* Session Expired Banner */
        .session-expired-card {
            background: #fff7ed;
            border: 1.5px solid #fed7aa;
            border-radius: 14px;
            padding: 12px 14px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .expired-title {
            font-size: 0.82rem;
            font-weight: 800;
            color: #9a3412;
            margin: 0;
        }

        .expired-desc {
            font-size: 0.74rem;
            color: #c2410c;
            margin: 0;
        }

        /* Modals & Overlays */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(9, 13, 22, 0.85);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 999;
        }

        .modal-card {
            background: #ffffff;
            border-radius: 20px;
            padding: 24px;
            width: min(100%, 420px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
            animation: modalPop 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes modalPop {
            from { transform: scale(0.95); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }

        .modal-close-btn {
            position: absolute;
            top: 16px;
            right: 16px;
            background: #f1f5f9;
            border: none;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            font-weight: 900;
            color: #64748b;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-title {
            font-size: 1.15rem;
            font-weight: 900;
            color: #0f172a;
            margin: 0 0 4px;
        }

        .modal-subtitle {
            font-size: 0.78rem;
            color: #64748b;
            margin: 0 0 16px;
        }

        /* Form Inputs */
        .input-label {
            display: block;
            font-size: 0.75rem;
            font-weight: 800;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 6px;
        }

        .modal-input {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1.5px solid #cbd5e1;
            font-size: 0.92rem;
            font-family: inherit;
            outline: none;
            transition: all 0.2s;
            margin-bottom: 12px;
        }

        .modal-input:focus {
            border-color: #d97706;
            box-shadow: 0 0 0 3px rgba(217, 119, 6, 0.15);
        }

        .btn-modal-submit {
            width: 100%;
            background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
            color: #ffffff;
            font-weight: 800;
            font-size: 0.92rem;
            padding: 12px;
            border-radius: 12px;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 14px rgba(217, 119, 6, 0.3);
            transition: all 0.2s ease;
        }

        .btn-modal-submit:hover:not(:disabled) {
            opacity: 0.95;
            transform: translateY(-1px);
        }

        .btn-modal-submit:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        /* MAC Guide Accordion */
        .guide-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 10px 12px;
            margin-bottom: 14px;
            font-size: 0.78rem;
        }

        .guide-item {
            margin-bottom: 6px;
            line-height: 1.35;
        }

        .guide-item strong {
            color: #0f172a;
        }

        /* Spinner & Live Status */
        .spinner {
            border: 4px solid #f1f5f9;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            border-left-color: #d97706;
            animation: spin 0.8s linear infinite;
            margin: 0 auto 16px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .btn-force-connect {
            display: block;
            width: 100%;
            padding: 12px;
            margin-top: 14px;
            border: none;
            border-radius: 12px;
            background: #16a34a;
            color: #ffffff;
            font-size: 0.9rem;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(22, 163, 74, 0.3);
            transition: background 0.2s;
        }

        .alert-box {
            padding: 10px 12px;
            border-radius: 10px;
            font-size: 0.78rem;
            font-weight: 600;
            margin-bottom: 12px;
            display: none;
        }

        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }

        /* Footer */
        .portal-footer {
            padding: 16px;
            text-align: center;
            font-size: 0.74rem;
            color: #94a3b8;
            border-top: 1px solid #f1f5f9;
            background: #ffffff;
        }
    </style>
</head>
<body>
    <div class="portal-wrapper">
        <!-- Header -->
        <div class="portal-header">
            <div class="brand-pill">
                @if(!empty($config['branding']['logo_url']))
                    <img class="brand-logo" src="{{ $config['branding']['logo_url'] }}" alt="Logo">
                @endif
                <div>
                    <h1 class="brand-title">{{ $config['site']['brand_name'] ?? $config['branding']['brand_name'] ?? 'ALPHANET' }}</h1>
                    <p class="brand-subtitle">{{ $config['branding']['welcome_text'] ?? 'Good evening! Get connected in seconds' }}</p>
                </div>
            </div>
        </div>

        <div class="portal-body">
            <!-- Active Subscription Detected (Cookie-based Auto-Connect / Resume Browsing) -->
            <div id="active-session-card" class="active-session-card" style="display: none;">
                <div class="active-session-header">
                    <span class="active-pulse-dot"></span>
                    <span class="active-session-tag">Active Subscription Detected</span>
                </div>
                <div class="active-session-content">
                    <div>
                        <h4 class="active-pkg-title" id="auto-pkg-name">Active Wi-Fi Pass</h4>
                        <p class="active-pkg-sub" id="auto-pkg-status">Valid &amp; ready to reconnect</p>
                    </div>
                    <button type="button" class="btn-resume-session" id="btn-resume-browsing" onclick="resumeBrowsingSession()">
                        ⚡ Resume Browsing
                    </button>
                </div>
            </div>

            <!-- Top Action 1: Quick Connect Card matching TV.png -->
            <div class="quick-connect-card" onclick="openQuickConnectModal()">
                <div>
                    <h3 class="quick-connect-title">Quick Connect</h3>
                    <p class="quick-connect-desc">Use a voucher or retrieve one using your phone</p>
                </div>
                <div class="quick-connect-arrow">›</div>
            </div>

            <!-- Top Action 2: Smart TV / Device Setup (rendered when TV packages exist) matching TV.png -->
            @if(!empty($config['tv_packages']))
                <div class="tv-banner-card">
                    <div class="tv-banner-icon">📺</div>
                    <h3 class="tv-banner-title">Using a Smart TV or device?</h3>
                    <p class="tv-banner-subtitle">Sign-in page won't load? Set up direct access for your device.</p>
                    <button type="button" class="btn-tv-setup" onclick="openTvSetupModal()">Set up TV / Device</button>
                </div>
            @endif

            <!-- Session Expired Notification Banner -->
            @if(isset($previousSession) && !empty($previousSession['is_expired']))
                <div class="session-expired-card">
                    <div style="font-size: 1.3rem;">⏳</div>
                    <div>
                        <h4 class="expired-title">Your session has expired</h4>
                        <p class="expired-desc">Package: <strong>{{ $previousSession['package_name'] }}</strong> · Choose a package below to get back online.</p>
                    </div>
                </div>
            @endif

            <!-- Section Title -->
            <div class="section-header">
                <h2 class="section-title">Choose a Package</h2>
            </div>

            <!-- Package Grid matching TV.png and captive.png -->
            <div class="packages-grid">
                @forelse($config['packages'] ?? [] as $package)
                    <div class="package-box">
                        <!-- Auto Tag Badge -->
                        @if(!empty($package['auto_tag']))
                            <span class="package-badge-tag {{ $package['auto_tag'] === 'BEST SELLER' ? 'tag-best-seller' : ($package['auto_tag'] === 'POPULAR' ? 'tag-popular' : 'tag-best-value') }}">
                                {{ $package['auto_tag'] === 'BEST SELLER' ? '★ BEST SELLER' : $package['auto_tag'] }}
                            </span>
                        @endif

                        <div>
                            <div class="pkg-name">{{ $package['name'] }}</div>
                            <div class="pkg-price-row">
                                <span class="pkg-currency">KES</span>
                                <span class="pkg-amount">{{ number_format((float) $package['price'], 0) }}</span>
                            </div>
                            <div class="pkg-duration">
                                @if(($package['time_policy'] ?? 'fixed') === 'cumulative')
                                    Connected {{ number_format((float) $package['cumulative_quota_seconds'] / 60, 1) }} min · use within {{ number_format((float) $package['validity_seconds'] / 3600, 2) }}h of activation
                                @else
                                    {{ $package['duration_label'] ?? ($package['duration_hours'] ? $package['duration_hours'].' Hours' : ucfirst($package['billing_cycle'])) }}
                                @endif
                            </div>

                            <div class="pkg-pills">
                                <span class="pill pill-speed">⚡ {{ $package['speed_download_mbps'] ?? 5 }}Mbps</span>
                                @if(!empty($package['data_limit_mb']))
                                    <span class="pill pill-cap">{{ $package['data_limit_mb'] >= 1024 ? round($package['data_limit_mb'] / 1024, 1).' GB' : $package['data_limit_mb'].' MB' }}</span>
                                @else
                                    <span class="pill pill-cap">✓ Unlimited</span>
                                @endif
                                @if(!empty($package['shared_users']) && $package['shared_users'] > 1)
                                    <span class="pill pill-devices">👥 {{ $package['shared_users'] }} Devices</span>
                                @endif
                            </div>
                        </div>

                        <button type="button" class="btn-buy" onclick="openCheckoutModal('{{ $package['id'] }}', '{{ addslashes($package['name']) }}', '{{ $package['price'] }}')">
                            Buy Now
                        </button>
                    </div>
                @empty
                    <p style="color: #64748b; font-size: 0.85rem; text-align: center; grid-column: 1 / -1; padding: 20px 0;">
                        No packages currently available for this hotspot.
                    </p>
                @endforelse
            </div>
        </div>

        <div class="portal-footer">
            {{ $config['branding']['footer_text'] ?? 'Powered by AlphaConnect · High-Speed Internet' }}
            @if(!empty($config['branding']['contact_phone']))
                <div style="margin-top: 4px; font-weight: 600; color: #64748b;">
                    Helpline: {{ $config['branding']['contact_phone'] }}
                </div>
            @endif
        </div>
    </div>

    <!-- 1. M-Pesa Package Checkout Modal -->
    <div id="checkout-modal" class="modal-overlay">
        <div class="modal-card">
            <button type="button" class="modal-close-btn" onclick="closeModal('checkout-modal')">×</button>
            <h3 class="modal-title" id="checkout-plan-name">Buy Package</h3>
            <p class="modal-subtitle">Enter your M-Pesa number to receive the payment prompt.</p>

            <div id="checkout-alert" class="alert-box"></div>

            <div style="background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 12px; margin-bottom: 14px; text-align: center;">
                <span style="font-size: 0.75rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Total Amount</span>
                <div style="font-size: 1.5rem; font-weight: 900; color: #d97706;" id="checkout-plan-price">KES 0</div>
            </div>

            <label class="input-label" for="checkout-phone">M-Pesa Phone Number</label>
            <input type="tel" id="checkout-phone" class="modal-input" placeholder="07XXXXXXXX or 2547XXXXXXXX" required>

            <button type="button" id="btn-submit-checkout" class="btn-modal-submit" onclick="submitMpesaPurchase()">
                Pay with M-Pesa STK
            </button>
        </div>
    </div>

    <!-- 2. Smart TV / Device Setup Modal -->
    <div id="tv-modal" class="modal-overlay">
        <div class="modal-card">
            <button type="button" class="modal-close-btn" onclick="closeModal('tv-modal')">×</button>
            <h3 class="modal-title">📺 Set up TV / Device</h3>
            <p class="modal-subtitle">Connect your Smart TV directly without captive portal popups.</p>

            <div id="tv-alert" class="alert-box"></div>

            <!-- TV MAC Location Instructions Accordion -->
            <div class="guide-box">
                <div style="font-weight: 800; color: #0f172a; margin-bottom: 6px;">How to find MAC Address on your TV:</div>
                <div class="guide-item"><strong>Samsung Tizen:</strong> Settings → General → Network → Network Status → IP/MAC</div>
                <div class="guide-item"><strong>LG webOS:</strong> Settings → All Settings → Connection → Wi-Fi → Advanced</div>
                <div class="guide-item"><strong>Android / Google TV:</strong> Settings → Network & Internet → View IP/MAC</div>
                <div class="guide-item"><strong>Apple / Fire TV:</strong> Settings → Network / About → MAC Address</div>
            </div>

            <label class="input-label" for="tv-mac">TV MAC Address <span style="color: #dc2626;">*</span></label>
            <input type="text" id="tv-mac" class="modal-input" placeholder="e.g. 4C:EB:D6:78:2A:1B" maxlength="17" style="text-transform: uppercase; font-family: monospace; font-weight: 700;" required>

            <label class="input-label" for="tv-package-select">Select TV Package <span style="color: #dc2626;">*</span></label>
            <select id="tv-package-select" class="modal-input" style="font-weight: 600;">
                @foreach($config['tv_packages'] ?? [] as $tvPkg)
                    <option value="{{ $tvPkg['id'] }}" data-price="{{ $tvPkg['price'] }}">
                        {{ $tvPkg['name'] }} — KES {{ number_format((float) $tvPkg['price'], 0) }} ({{ $tvPkg['duration_label'] ?? $tvPkg['duration_formatted'] ?? (!empty($tvPkg['duration_hours']) ? $tvPkg['duration_hours'] . ' Hours' : 'Access') }})
                    </option>
                @endforeach
            </select>

            <label class="input-label" for="tv-phone">M-Pesa Phone Number <span style="color: #dc2626;">*</span></label>
            <input type="tel" id="tv-phone" class="modal-input" placeholder="07XXXXXXXX or 2547XXXXXXXX" required>

            <button type="button" id="btn-submit-tv" class="btn-modal-submit" onclick="submitTvPurchase()">
                Pay & Connect TV Device
            </button>
        </div>
    </div>

    <!-- 3. Quick Connect Modal -->
    <div id="quick-modal" class="modal-overlay">
        <div class="modal-card">
            <button type="button" class="modal-close-btn" onclick="closeModal('quick-modal')">×</button>
            <h3 class="modal-title">⚡ Quick Connect</h3>
            <p class="modal-subtitle">Redeem a prepaid voucher or reconnect your phone account.</p>

            <div id="quick-alert" class="alert-box"></div>

            <label class="input-label" for="quick-voucher-code">Voucher Code</label>
            <input type="text" id="quick-voucher-code" class="modal-input" placeholder="e.g. VCH-12345" style="text-transform: uppercase; font-weight: 800; letter-spacing: 0.05em;">

            <div style="text-align: center; margin: 6px 0 10px; color: #94a3b8; font-size: 0.75rem; font-weight: 700;">— OR PHONE / USERNAME —</div>

            <label class="input-label" for="quick-phone">Phone Number or Username</label>
            <input type="text" id="quick-phone" class="modal-input" placeholder="07XXXXXXXX or username">

            <button type="button" id="btn-submit-quick" class="btn-modal-submit" onclick="submitQuickConnect()">
                Connect Now
            </button>
        </div>
    </div>

    <!-- 4. Unified Live Status & Polling Modal -->
    <div id="polling-modal" class="modal-overlay">
        <div class="modal-card" style="text-align: center;">
            <div class="spinner" id="poll-spinner"></div>
            <h3 class="modal-title" id="poll-title">Processing...</h3>
            <p class="modal-subtitle" id="poll-desc">Please wait while we confirm your payment.</p>

            <div id="poll-pill" style="font-size: 0.75rem; font-weight: 800; color: #b45309; background: #fef3c7; padding: 4px 12px; border-radius: 999px; display: inline-block;">
                Waiting for confirmation...
            </div>

            <!-- Recovery Start Browsing Now Button -->
            <button id="btn-force-connect" type="button" class="btn-force-connect" style="display:none;" onclick="forceConnect()">
                Start Browsing Now
            </button>
            <p id="poll-sms-hint" style="font-size: 0.75rem; color: #64748b; margin: 8px 0 0; display:none;">
                We also sent your Wi-Fi credentials via SMS.
            </p>
        </div>
    </div>

    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const siteCode = "{{ $site->site_code }}";
        let activePlanId = null;
        let pollInterval = null;
        let autoConnectUrl = null;

        // Auto-Connect Cookie Detection on Page Load
        function resumeBrowsingSession() {
            const btn = document.getElementById('btn-resume-browsing');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Connecting...';
            }
            window.location.href = autoConnectUrl || "{{ route('hotspot.connect') }}";
        }

        async function checkAutoConnectSession() {
            try {
                const res = await fetch("{{ route('hotspot.autoconnect.check') }}", {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const data = await res.json();
                if (data && data.can_autoconnect) {
                    autoConnectUrl = data.redirect_url || "{{ route('hotspot.connect') }}";
                    const card = document.getElementById('active-session-card');
                    const pkgTitle = document.getElementById('auto-pkg-name');
                    const pkgStatus = document.getElementById('auto-pkg-status');
                    
                    if (pkgTitle) pkgTitle.textContent = data.package_name || 'Active Wi-Fi Pass';
                    if (pkgStatus) {
                        const userLabel = data.customer_name ? ` · ${data.customer_name}` : (data.username ? ` · ${data.username}` : '');
                        pkgStatus.textContent = `Valid (${data.expires_at || 'Active'})${userLabel}`;
                    }
                    if (card) {
                        card.style.display = 'block';
                    }
                }
            } catch (e) {
                console.log('Auto-connect check bypassed', e);
            }
        }

        document.addEventListener('DOMContentLoaded', checkAutoConnectSession);

        // Modal Controllers
        function openCheckoutModal(id, name, price) {
            activePlanId = id;
            document.getElementById('checkout-plan-name').textContent = name;
            document.getElementById('checkout-plan-price').textContent = 'KES ' + Number(price).toLocaleString();
            hideAlert('checkout-alert');
            document.getElementById('checkout-modal').style.display = 'flex';
        }

        function openTvSetupModal() {
            hideAlert('tv-alert');
            document.getElementById('tv-modal').style.display = 'flex';
        }

        function openQuickConnectModal() {
            hideAlert('quick-alert');
            document.getElementById('quick-modal').style.display = 'flex';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        function showAlert(id, msg, type = 'error') {
            const el = document.getElementById(id);
            el.className = `alert-box alert-${type}`;
            el.textContent = msg;
            el.style.display = 'block';
        }

        function hideAlert(id) {
            const el = document.getElementById(id);
            if (el) el.style.display = 'none';
        }

        // 1. Submit Regular Package Checkout
        async function submitMpesaPurchase() {
            hideAlert('checkout-alert');
            const phone = document.getElementById('checkout-phone').value.trim();

            if (!phone || phone.length < 9) {
                showAlert('checkout-alert', 'Please enter a valid M-Pesa phone number.');
                return;
            }

            const btn = document.getElementById('btn-submit-checkout');
            btn.disabled = true;
            btn.textContent = 'Sending STK Push...';

            try {
                const res = await fetch("{{ route('hotspot.payment.initiate') }}", {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({
                        plan_id: activePlanId,
                        msisdn: phone,
                        site_code: siteCode
                    })
                });

                const data = await res.json();
                if (res.ok && data.success) {
                    closeModal('checkout-modal');
                    startPollingModal('M-Pesa Prompt Sent!', data.message || 'Check your phone and enter your PIN.', data.checkout_request_id, data.transaction_id);
                } else {
                    showAlert('checkout-alert', data.message || 'Failed to send M-Pesa prompt.');
                }
            } catch (e) {
                showAlert('checkout-alert', 'Network error. Please try again.');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Pay with M-Pesa STK';
            }
        }

        // 2. Submit Smart TV Setup & Purchase
        async function submitTvPurchase() {
            hideAlert('tv-alert');
            const mac = document.getElementById('tv-mac').value.trim();
            const planId = document.getElementById('tv-package-select').value;
            const phone = document.getElementById('tv-phone').value.trim();

            if (!mac || mac.length < 12) {
                showAlert('tv-alert', 'Please enter a valid TV MAC address (e.g. 4C:EB:D6:78:2A:1B).');
                return;
            }

            if (!phone || phone.length < 9) {
                showAlert('tv-alert', 'Please enter a valid M-Pesa phone number.');
                return;
            }

            const btn = document.getElementById('btn-submit-tv');
            btn.disabled = true;
            btn.textContent = 'Registering TV Device...';

            try {
                const res = await fetch("{{ route('hotspot.tv.initiate') }}", {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({
                        plan_id: planId,
                        tv_mac: mac,
                        msisdn: phone,
                        site_code: siteCode,
                        device_name: 'Smart TV'
                    })
                });

                const data = await res.json();
                if (res.ok && data.success) {
                    closeModal('tv-modal');
                    startPollingModal('TV Device Registered!', data.message || 'Please complete M-Pesa PIN on your phone to activate direct TV access.', data.checkout_request_id, data.transaction_id);
                } else {
                    showAlert('tv-alert', data.message || 'Failed to initiate TV setup.');
                }
            } catch (e) {
                showAlert('tv-alert', 'Network error. Please try again.');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Pay & Connect TV Device';
            }
        }

        // 3. Submit Quick Connect
        async function submitQuickConnect() {
            hideAlert('quick-alert');
            const voucher = document.getElementById('quick-voucher-code').value.trim();
            const phone = document.getElementById('quick-phone').value.trim();

            if (!voucher && !phone) {
                showAlert('quick-alert', 'Please enter a voucher code or phone number.');
                return;
            }

            const btn = document.getElementById('btn-submit-quick');
            btn.disabled = true;
            btn.textContent = 'Verifying...';

            try {
                const res = await fetch("{{ route('hotspot.quick_connect') }}", {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({
                        voucher_code: voucher,
                        phone_or_account: phone,
                        site_code: siteCode
                    })
                });

                const data = await res.json();
                if (res.ok && data.success) {
                    showAlert('quick-alert', data.message || 'Connected! Redirecting...', 'success');
                    setTimeout(() => {
                        window.location.href = data.redirect_url || "{{ route('hotspot.connect') }}";
                    }, 800);
                } else {
                    showAlert('quick-alert', data.message || 'Invalid voucher or phone record.');
                }
            } catch (e) {
                showAlert('quick-alert', 'Network error. Please try again.');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Connect Now';
            }
        }

        // 4. Polling Modal Controller
        function startPollingModal(title, desc, checkoutId, transactionId) {
            document.getElementById('poll-title').textContent = title;
            document.getElementById('poll-desc').textContent = desc;
            document.getElementById('poll-spinner').style.display = 'block';
            document.getElementById('btn-force-connect').style.display = 'none';
            document.getElementById('poll-sms-hint').style.display = 'none';
            
            const pill = document.getElementById('poll-pill');
            pill.textContent = 'Waiting for confirmation...';
            pill.style.background = '#fef3c7';
            pill.style.color = '#b45309';

            document.getElementById('polling-modal').style.display = 'flex';

            let attempts = 0;
            const maxAttempts = 30;

            if (pollInterval) clearInterval(pollInterval);

            pollInterval = setInterval(async () => {
                attempts++;
                try {
                    const url = `{{ route('hotspot.payment.status') }}?checkout_id=${encodeURIComponent(checkoutId || '')}&transaction_id=${encodeURIComponent(transactionId || '')}`;
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();

                    if (data.success && data.access_ready) {
                        clearInterval(pollInterval);
                        document.getElementById('poll-title').textContent = 'Payment Confirmed!';
                        document.getElementById('poll-desc').textContent = 'Connecting to high-speed internet...';
                        pill.textContent = 'Connected!';
                        pill.style.background = '#dcfce7';
                        pill.style.color = '#166534';
                        setTimeout(() => {
                            window.location.href = "{{ route('hotspot.connect') }}";
                        }, 1200);
                    } else if (data.success && data.status === 'completed' && !data.access_ready) {
                        clearInterval(pollInterval);
                        document.getElementById('poll-title').textContent = 'Payment Received!';
                        document.getElementById('poll-desc').textContent = 'Your payment was confirmed. Click below to activate browsing:';
                        document.getElementById('poll-spinner').style.display = 'none';
                        pill.textContent = 'Ready to connect';
                        pill.style.background = '#dcfce7';
                        pill.style.color = '#166534';
                        document.getElementById('btn-force-connect').style.display = 'block';
                        document.getElementById('poll-sms-hint').style.display = 'block';
                        window._pendingCheckoutId = checkoutId;
                        window._pendingTransactionId = transactionId;
                    } else if (data.status === 'failed' || data.status === 'cancelled') {
                        clearInterval(pollInterval);
                        document.getElementById('polling-modal').style.display = 'none';
                        alert('Payment was cancelled or failed. Please try again.');
                    }
                } catch (e) {
                    console.error('Polling error', e);
                }

                if (attempts >= maxAttempts) {
                    clearInterval(pollInterval);
                    if (pill.textContent.trim() !== 'Connected!' && pill.textContent.trim() !== 'Ready to connect') {
                        document.getElementById('polling-modal').style.display = 'none';
                        alert('Payment confirmation timed out. If you paid, please click "Quick Connect" with your phone number.');
                    }
                }
            }, 2000);
        }

        async function forceConnect() {
            const btn = document.getElementById('btn-force-connect');
            btn.disabled = true;
            btn.textContent = 'Connecting...';

            try {
                const response = await fetch("{{ route('hotspot.payment.force_activate') }}", {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({
                        checkout_id: window._pendingCheckoutId || null,
                        transaction_id: window._pendingTransactionId || null
                    })
                });

                const data = await response.json();
                if (response.ok && data.success && data.redirect_url) {
                    window.location.href = data.redirect_url;
                } else {
                    document.getElementById('poll-desc').textContent = data.message || 'Unable to connect right now. Please use the credentials sent via SMS.';
                    btn.disabled = false;
                    btn.textContent = 'Try Again';
                }
            } catch (err) {
                document.getElementById('poll-desc').textContent = 'Network error. Please check your connection and try again.';
                btn.disabled = false;
                btn.textContent = 'Try Again';
            }
        }
    </script>
</body>
</html>
