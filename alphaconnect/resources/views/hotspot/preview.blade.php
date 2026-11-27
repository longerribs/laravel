<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Captive Portal Theme Preview</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    :root {
      --bg: #090d16;
      --card: #0f172a;
      --card-border: #1e293b;
      --text-main: #f8fafc;
      --text-muted: #94a3b8;
      --brand: #d97706;
      --brand-glow: rgba(217, 119, 6, 0.25);
    }
    * { box-sizing: border-box; }
    body {
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      margin: 0;
      background: var(--bg);
      color: var(--text-main);
      padding: 24px 20px;
    }
    .header {
      max-width: 1400px;
      margin: 0 auto 24px;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      border-bottom: 1px solid var(--card-border);
      padding-bottom: 16px;
    }
    .title h2 { margin: 0 0 4px; font-size: 20px; font-weight: 800; color: #fff; }
    .title p { margin: 0; font-size: 13px; color: var(--text-muted); }
    
    .site-bar {
      display: flex;
      align-items: center;
      gap: 12px;
      background: var(--card);
      padding: 8px 14px;
      border-radius: 12px;
      border: 1px solid var(--card-border);
    }
    .site-bar label { font-size: 12px; font-weight: 700; text-transform: uppercase; color: var(--text-muted); }
    .site-select {
      background: #030712;
      color: #fff;
      border: 1px solid #334155;
      padding: 6px 12px;
      border-radius: 8px;
      font-size: 13px;
      outline: none;
    }

    .gallery-grid {
      max-width: 1400px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
      gap: 24px;
    }

    .phone-card {
      display: flex;
      flex-direction: column;
      align-items: center;
      background: var(--card);
      border: 1px solid var(--card-border);
      border-radius: 24px;
      padding: 16px 12px 14px;
      transition: all 0.25s ease;
      position: relative;
    }
    .phone-card:hover {
      border-color: #475569;
      transform: translateY(-2px);
      box-shadow: 0 16px 32px rgba(0,0,0,0.5);
    }
    .phone-card.active-site-theme {
      border-color: #10b981;
      box-shadow: 0 0 20px rgba(16, 185, 129, 0.2);
    }

    /* Phone Shell */
    .phone-mockup {
      width: 100%;
      height: 380px;
      background: #030712;
      border-radius: 24px;
      border: 6px solid #1e293b;
      box-shadow: 0 12px 28px rgba(0,0,0,0.6);
      position: relative;
      overflow: hidden;
      display: flex;
      flex-direction: column;
    }
    .phone-mockup .notch {
      position: absolute;
      top: 4px;
      left: 50%;
      transform: translateX(-50%);
      width: 50px;
      height: 8px;
      background: #030712;
      border-radius: 6px;
      z-index: 10;
    }
    .phone-mockup .expand-btn {
      position: absolute;
      top: 8px;
      right: 8px;
      width: 26px;
      height: 26px;
      border-radius: 50%;
      background: rgba(0,0,0,0.7);
      color: #fff;
      border: 1px solid rgba(255,255,255,0.2);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 12px;
      cursor: pointer;
      z-index: 15;
      text-decoration: none;
      transition: transform 0.2s;
    }
    .phone-mockup .expand-btn:hover {
      transform: scale(1.15);
      background: #000;
    }

    .phone-screen {
      flex: 1;
      background: #fff;
      display: flex;
      flex-direction: column;
      overflow: hidden;
    }
    .screen-header {
      padding: 18px 8px 6px;
      text-align: center;
      border-bottom: 1px solid #f1f5f9;
    }
    .screen-brand {
      font-size: 11px;
      font-weight: 900;
      letter-spacing: -0.02em;
    }
    .screen-welcome {
      font-size: 7px;
      color: #64748b;
      margin-top: 2px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .screen-body {
      flex: 1;
      padding: 6px;
      background: #f8fafc;
      display: flex;
      flex-direction: column;
      gap: 5px;
      overflow: hidden;
    }
    .mini-card {
      background: #fff;
      border-radius: 6px;
      border: 1px solid #e2e8f0;
      padding: 4px 6px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    .mini-pkg-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 4px;
    }
    .mini-pkg {
      background: #fff;
      border-radius: 6px;
      border: 1px solid #e2e8f0;
      padding: 4px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }
    .mini-pkg-title { font-size: 7px; font-weight: 700; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mini-pkg-price { font-size: 8.5px; font-weight: 900; margin-top: 2px; }
    .mini-buy-btn {
      width: 100%;
      border: none;
      border-radius: 4px;
      color: #fff;
      font-size: 6px;
      font-weight: 800;
      padding: 2px 0;
      margin-top: 3px;
      text-align: center;
      text-transform: uppercase;
    }

    .theme-meta {
      margin-top: 10px;
      text-align: center;
      width: 100%;
    }
    .theme-name {
      font-size: 13px;
      font-weight: 700;
      color: #fff;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
    }
    .badge-inuse {
      font-size: 9px;
      font-weight: 800;
      padding: 1px 6px;
      border-radius: 4px;
      background: rgba(16, 185, 129, 0.2);
      border: 1px solid rgba(16, 185, 129, 0.4);
      color: #6ee7b7;
    }
    .badge-default {
      font-size: 9px;
      font-weight: 800;
      padding: 1px 6px;
      border-radius: 4px;
      background: rgba(217, 119, 6, 0.2);
      border: 1px solid rgba(217, 119, 6, 0.4);
      color: #fcd34d;
    }
    .apply-btn {
      margin-top: 8px;
      width: 100%;
      padding: 6px 0;
      background: #1e293b;
      color: #e2e8f0;
      border: 1px solid #334155;
      border-radius: 8px;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.2s;
    }
    .apply-btn:hover {
      background: var(--brand);
      color: #030712;
      border-color: var(--brand);
    }
    .apply-btn.active {
      background: rgba(16, 185, 129, 0.15);
      color: #6ee7b7;
      border-color: rgba(16, 185, 129, 0.3);
      cursor: default;
    }
  </style>
</head>
<body>
  <div class="header">
    <div class="title">
      <h2>Captive Portal Templates</h2>
      <p>Pick a look. Tap the expand button on any phone to preview full-screen or apply directly to your site.</p>
    </div>
    <div class="site-bar">
      <label for="site-select">Site:</label>
      <select id="site-select" class="site-select">
        @foreach($sites as $s)
          <option value="{{ $s->id }}" {{ ($selectedSite && $selectedSite->id == $s->id) ? 'selected' : '' }}>
            {{ $s->name }} ({{ $s->site_code }})
          </option>
        @endforeach
      </select>
    </div>
  </div>

  <div class="gallery-grid">
    @foreach($themes as $t)
      @php
        $cfg = $t->config ?? [];
        $pColor = $cfg['primary_color'] ?? '#d97706';
        $sColor = $cfg['secondary_color'] ?? '#b45309';
        $surfColor = $cfg['surface_color'] ?? '#ffffff';
        $txtColor = $cfg['text_color'] ?? '#0f172a';
        $cardBg = $cfg['card_bg'] ?? ($surfColor === '#ffffff' ? '#f8fafc' : $surfColor);
        $cardBorder = $cfg['card_border'] ?? ($surfColor === '#ffffff' ? '#e2e8f0' : '#27272a');
        $isActive = ($selectedSite && $selectedSite->active_theme_id == $t->id);
      @endphp
      <div class="phone-card {{ $isActive ? 'active-site-theme' : '' }}" data-theme-id="{{ $t->id }}">
        <div class="phone-mockup" style="background: {{ $cfg['background_color'] ?? '#030712' }};">
          <div class="notch"></div>
          <a href="{{ route('hotspot.preview.theme', ['id' => $t->id]) }}?site_id={{ $selectedSite->id ?? '' }}" target="_blank" class="expand-btn" title="Expand Fullscreen">⛶</a>
          
          <div class="phone-screen" style="background: {{ $surfColor }}; color: {{ $txtColor }};">
            <!-- Header -->
            <div class="screen-header" style="background: {{ $surfColor }}; border-bottom-color: {{ $cardBorder }};">
              <div class="screen-brand" style="color: {{ $pColor }}">{{ $selectedSite->brand_name ?? 'ALPHANET' }}</div>
              <div class="screen-welcome" style="color: {{ $txtColor }}cc;">{{ $cfg['welcome_text'] ?? 'Welcome to our network' }}</div>
            </div>

            <!-- Body -->
            <div class="screen-body" style="background: {{ $cardBg }};">
              <div class="mini-card" style="background: {{ $surfColor }}; border-color: {{ $cardBorder }}; color: {{ $txtColor }};">
                <span style="font-size:7px;font-weight:700;">🔑 Quick Connect</span>
                <span style="font-size:6.5px;color: {{ $pColor }};">›</span>
              </div>

              <div class="mini-pkg-grid">
                @foreach($packages->take(4) as $pkg)
                  <div class="mini-pkg" style="background: {{ $surfColor }}; border-color: {{ $cardBorder }}; color: {{ $txtColor }};">
                    <div>
                      <div class="mini-pkg-title" style="color: {{ $txtColor }};">{{ $pkg->name }}</div>
                      <div class="mini-pkg-price" style="color: {{ $pColor }}">KES {{ number_format($pkg->price,0) }}</div>
                    </div>
                    <div class="mini-buy-btn" style="background: {{ $pColor }}">{{ $cfg['cta_label'] ?? 'Buy Now' }}</div>
                  </div>
                @endforeach
              </div>
            </div>

            <!-- Footer -->
            <div style="padding: 4px; font-size: 6px; text-align: center; background: {{ $surfColor }}; border-top: 1px solid {{ $cardBorder }}; color: {{ $txtColor }}99; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
              {{ $cfg['footer_text'] ?? 'Powered by AlphaConnect' }}
            </div>
          </div>
        </div>

        <div class="theme-meta">
          <div class="theme-name">
            {{ $t->name }}
            @if($t->slug === 'vera-rubin' || $t->is_default)
              <span class="badge-default">DEFAULT</span>
            @elseif($isActive)
              <span class="badge-inuse">IN USE</span>
            @endif
          </div>
          
          <button 
            class="apply-btn {{ $isActive ? 'active' : '' }}" 
            onclick="applyTheme({{ $t->id }}, '{{ addslashes($t->name) }}')"
            {{ $isActive ? 'disabled' : '' }}
          >
            {{ $isActive ? '✓ Active on Site' : 'Apply Theme' }}
          </button>
        </div>
      </div>
    @endforeach
  </div>

  <script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    document.getElementById('site-select').addEventListener('change', function(e) {
      const siteId = e.target.value;
      const url = new URL(window.location.href);
      url.searchParams.set('site_id', siteId);
      window.location.href = url.toString();
    });

    async function applyTheme(themeId, themeName) {
      const siteSelect = document.getElementById('site-select');
      const siteId = siteSelect.value;
      if (!siteId) { alert('Please select a site'); return; }

      try {
        const res = await fetch('{{ route('hotspot.preview.apply') }}', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
          },
          body: JSON.stringify({ site_id: parseInt(siteId, 10), theme_id: parseInt(themeId, 10) })
        });

        const data = await res.json();
        if (data.ok) {
          alert(`Theme "${themeName}" applied successfully!`);
          window.location.reload();
        } else {
          alert('Failed to apply theme: ' + (data.message || 'Unknown error'));
        }
      } catch (err) {
        console.error(err);
        alert('Error applying theme');
      }
    }
  </script>
</body>
</html>
