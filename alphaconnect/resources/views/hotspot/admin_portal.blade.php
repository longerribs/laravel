<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin Portal Theme Manager - AlphaConnect</title>
  <style>
    :root {
      --bg: #090e17;
      --card-bg: #111827;
      --card-border: rgba(255, 255, 255, 0.08);
      --accent: #0ea5e9;
      --accent-hover: #0284c7;
      --text: #f8fafc;
      --muted: #94a3b8;
      --radius: 16px;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      background: var(--bg);
      color: var(--text);
      min-height: 100vh;
      display: flex;
      flex-direction: column;
    }
    header {
      background: rgba(17, 24, 39, 0.8);
      backdrop-filter: blur(12px);
      border-bottom: 1px solid var(--card-border);
      padding: 16px 32px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      position: sticky;
      top: 0;
      z-index: 50;
    }
    .brand-title {
      font-size: 1.25rem;
      font-weight: 800;
      letter-spacing: -0.025em;
      background: linear-gradient(135deg, #38bdf8, #818cf8);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      margin: 0;
    }
    .nav-links {
      display: flex;
      gap: 12px;
      align-items: center;
    }
    .nav-btn {
      background: rgba(255, 255, 255, 0.05);
      border: 1px solid var(--card-border);
      color: var(--text);
      padding: 8px 16px;
      border-radius: 10px;
      text-decoration: none;
      font-weight: 600;
      font-size: 0.875rem;
      transition: all 0.2s;
    }
    .nav-btn:hover { background: rgba(255, 255, 255, 0.1); }
    .nav-btn.primary {
      background: var(--accent);
      color: white;
      border: none;
    }
    .nav-btn.primary:hover { background: var(--accent-hover); }

    main {
      flex: 1;
      max-width: 1400px;
      width: 100%;
      margin: 0 auto;
      padding: 32px;
      display: grid;
      grid-template-columns: 420px 1fr;
      gap: 32px;
    }
    @media (max-width: 1024px) {
      main { grid-template-columns: 1fr; padding: 16px; }
    }
    .panel {
      background: var(--card-bg);
      border: 1px solid var(--card-border);
      border-radius: var(--radius);
      padding: 24px;
      box-shadow: 0 20px 40px rgba(0,0,0,0.4);
      display: flex;
      flex-direction: column;
      gap: 20px;
    }
    .panel h2 {
      margin: 0 0 4px;
      font-size: 1.2rem;
      font-weight: 700;
    }
    .panel p {
      margin: 0;
      color: var(--muted);
      font-size: 0.875rem;
    }
    .form-group {
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    label {
      font-size: 0.8rem;
      font-weight: 600;
      color: var(--muted);
      text-transform: uppercase;
      letter-spacing: 0.05em;
    }
    select, input, textarea {
      width: 100%;
      background: #030712;
      border: 1px solid var(--card-border);
      color: var(--text);
      padding: 12px 14px;
      border-radius: 12px;
      font-family: inherit;
      font-size: 0.95rem;
      outline: none;
      transition: border-color 0.2s;
    }
    select:focus, input:focus, textarea:focus {
      border-color: var(--accent);
    }
    .color-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px;
    }
    .color-picker-wrapper {
      display: flex;
      align-items: center;
      gap: 8px;
      background: #030712;
      border: 1px solid var(--card-border);
      border-radius: 12px;
      padding: 6px 12px;
    }
    .color-picker-wrapper input[type="color"] {
      -webkit-appearance: none;
      border: none;
      width: 32px;
      height: 32px;
      border-radius: 8px;
      cursor: pointer;
      background: none;
    }
    .color-picker-wrapper input[type="color"]::-webkit-color-swatch-wrapper { padding: 0; }
    .color-picker-wrapper input[type="color"]::-webkit-color-swatch { border: 1px solid var(--card-border); border-radius: 6px; }
    
    .btn-action {
      background: linear-gradient(135deg, #0ea5e9, #2563eb);
      color: white;
      border: none;
      padding: 14px 20px;
      border-radius: 12px;
      font-weight: 700;
      font-size: 1rem;
      cursor: pointer;
      transition: opacity 0.2s, transform 0.1s;
      box-shadow: 0 8px 20px rgba(14, 165, 233, 0.3);
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
    }
    .btn-action:hover { opacity: 0.92; }
    .btn-action:active { transform: scale(0.98); }

    .preview-container {
      background: radial-gradient(circle at center, #1e293b 0%, #0f172a 100%);
      border: 1px solid var(--card-border);
      border-radius: var(--radius);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 32px;
      position: relative;
      overflow: hidden;
      min-height: 640px;
    }
    .preview-phone-frame {
      width: 390px;
      height: 740px;
      background: #000;
      border-radius: 44px;
      border: 10px solid #1e293b;
      box-shadow: 0 25px 60px rgba(0,0,0,0.6);
      overflow: hidden;
      display: flex;
      flex-direction: column;
      position: relative;
    }
    .preview-phone-frame iframe {
      width: 100%;
      height: 100%;
      border: none;
      background: white;
    }
    .status-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: rgba(34, 197, 94, 0.15);
      color: #4ade80;
      padding: 6px 12px;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 700;
    }
    .toast {
      position: fixed;
      bottom: 24px;
      right: 24px;
      background: #10b981;
      color: white;
      padding: 14px 24px;
      border-radius: 12px;
      font-weight: 700;
      box-shadow: 0 10px 25px rgba(16, 185, 129, 0.4);
      display: none;
      z-index: 100;
      animation: slideIn 0.3s ease;
    }
    @keyframes slideIn {
      from { transform: translateY(100px); opacity: 0; }
      to { transform: translateY(0); opacity: 1; }
    }
  </style>
</head>
<body>
  <header>
    <h1 class="brand-title">AlphaConnect Portal Admin</h1>
    <div class="nav-links">
      <a href="{{ route('hotspot.sites.index') }}" class="nav-btn">Sites</a>
      <a href="{{ route('hotspot.themes.index') }}" class="nav-btn">Themes</a>
      <a href="{{ route('hotspot.preview') }}" class="nav-btn primary">Full Preview</a>
    </div>
  </header>

  <main>
    <!-- Left Configuration Panel -->
    <div class="panel">
      <div>
        <h2>Live Portal Synchronizer</h2>
        <p>Select a site and theme to instantly update database bindings and MikroTik hotspot static files.</p>
      </div>

      <div class="form-group">
        <label for="select-site">Target Site</label>
        <select id="select-site" onchange="onSiteChange()">
          @foreach($sites as $site)
            <option value="{{ $site->id }}" data-code="{{ $site->site_code }}" data-theme="{{ $site->active_theme_id }}" data-brand="{{ $site->brand_name ?? '' }}" data-phone="{{ $site->contact_phone ?? '' }}">
              {{ $site->name }} ({{ $site->site_code }})
            </option>
          @endforeach
        </select>
      </div>

      <form id="theme-form" method="POST" action="" onsubmit="submitThemeUpdate(event)">
        @csrf
        @method('PUT')

        <div class="form-group" style="margin-top: 12px;">
          <label for="select-theme">Active Theme Template</label>
          <select id="select-theme" name="theme_id" onchange="onThemeSelectChange()">
            @foreach($themes as $theme)
              <option value="{{ $theme->id }}" data-template="{{ $theme->template ?? 'aurora' }}" data-name="{{ $theme->name }}" data-primary="{{ $theme->config['primary_color'] ?? '#0ea5e9' }}" data-secondary="{{ $theme->config['secondary_color'] ?? '#1d4ed8' }}" data-welcome="{{ $theme->config['welcome_text'] ?? 'Welcome to our network' }}" data-phone="{{ $theme->config['contact_phone'] ?? '' }}">
                {{ $theme->name }} [{{ $theme->template ?? 'aurora' }}]
              </option>
            @endforeach
          </select>
        </div>

        <div class="form-group" style="margin-top: 12px;">
          <label>Brand Name</label>
          <input type="text" id="input-brand" name="brand_name" value="">
        </div>

        <div class="form-group" style="margin-top: 12px;">
          <label>Contact Phone</label>
          <input type="text" id="input-phone" name="contact_phone" value="">
        </div>

        <div class="color-row" style="margin-top: 12px;">
          <div class="form-group">
            <label>Primary Color</label>
            <div class="color-picker-wrapper">
              <input type="color" id="input-primary-picker" onchange="document.getElementById('input-primary').value = this.value">
              <input type="text" id="input-primary" name="primary_color" value="#0ea5e9">
            </div>
          </div>
          <div class="form-group">
            <label>Secondary Color</label>
            <div class="color-picker-wrapper">
              <input type="color" id="input-secondary-picker" onchange="document.getElementById('input-secondary').value = this.value">
              <input type="text" id="input-secondary" name="secondary_color" value="#1d4ed8">
            </div>
          </div>
        </div>

        <div class="form-group" style="margin-top: 12px;">
          <label>Welcome Message</label>
          <input type="text" id="input-welcome" name="welcome_text" value="">
        </div>

        <div style="margin-top: 20px;">
          <button type="submit" class="btn-action">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            Deploy & Sync Portal
          </button>
        </div>
      </form>
    </div>

    <!-- Right Live Phone Preview -->
    <div class="preview-container">
      <div style="position: absolute; top: 20px; left: 24px; display: flex; align-items: center; gap: 12px;">
        <span class="status-badge">
          <span style="width: 8px; height: 8px; background: #4ade80; border-radius: 50%; display: inline-block;"></span>
          Live DB Sync Active
        </span>
        <span id="preview-site-label" style="font-size: 0.85rem; color: var(--muted); font-weight: 600;"></span>
      </div>

      <div class="preview-phone-frame">
        <iframe id="portal-preview-frame" src=""></iframe>
      </div>
    </div>
  </main>

  <div id="toast" class="toast">Portal configuration successfully saved & synced!</div>

  <script>
    const sites = @json($sites);
    const themes = @json($themes);

    function getSelectedSite() {
      const sel = document.getElementById('select-site');
      return sel.options[sel.selectedIndex];
    }

    function getSelectedTheme() {
      const sel = document.getElementById('select-theme');
      return sel.options[sel.selectedIndex];
    }

    function onSiteChange() {
      const opt = getSelectedSite();
      const themeId = opt.getAttribute('data-theme');
      if (themeId) {
        document.getElementById('select-theme').value = themeId;
      }
      document.getElementById('input-brand').value = opt.getAttribute('data-brand') || '';
      document.getElementById('input-phone').value = opt.getAttribute('data-phone') || '';
      
      onThemeSelectChange(false);
      updatePreviewFrame();
    }

    function onThemeSelectChange(updateInputs = true) {
      const opt = getSelectedTheme();
      if (!opt) return;

      const primary = opt.getAttribute('data-primary') || '#0ea5e9';
      const secondary = opt.getAttribute('data-secondary') || '#1d4ed8';
      const welcome = opt.getAttribute('data-welcome') || 'Welcome to our network';

      if (updateInputs) {
        document.getElementById('input-primary').value = primary;
        document.getElementById('input-primary-picker').value = primary;
        document.getElementById('input-secondary').value = secondary;
        document.getElementById('input-secondary-picker').value = secondary;
        if (!document.getElementById('input-welcome').value) {
          document.getElementById('input-welcome').value = welcome;
        }
      }

      updatePreviewFrame();
    }

    function updatePreviewFrame() {
      const siteOpt = getSelectedSite();
      const themeOpt = getSelectedTheme();
      if (!siteOpt || !themeOpt) return;

      const siteCode = siteOpt.getAttribute('data-code');
      const template = themeOpt.getAttribute('data-template') || 'aurora';
      const themeId = themeOpt.value;

      document.getElementById('preview-site-label').textContent = 'Site: ' + siteOpt.textContent.trim();

      const iframe = document.getElementById('portal-preview-frame');
      const url = "{{ route('hotspot.preview.render', ['id' => '__THEME__', 'template' => '__TPL__']) }}"
        .replace('__THEME__', themeId)
        .replace('__TPL__', template) + '?site_id=' + siteOpt.value + '&t=' + Date.now();
      iframe.src = url;
    }

    function submitThemeUpdate(e) {
      e.preventDefault();
      const siteOpt = getSelectedSite();
      const siteId = siteOpt.value;
      const themeId = document.getElementById('select-theme').value;

      // First apply theme to site via preview apply endpoint
      fetch("{{ route('hotspot.preview.apply') }}", {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({ site_id: siteId, theme_id: themeId })
      })
      .then(res => res.json())
      .then(data => {
        showToast();
        updatePreviewFrame();
      })
      .catch(err => {
        alert('Failed to sync portal: ' + err);
      });
    }

    function showToast() {
      const toast = document.getElementById('toast');
      toast.style.display = 'block';
      setTimeout(() => {
        toast.style.display = 'none';
      }, 3000);
    }

    document.addEventListener('DOMContentLoaded', () => {
      onSiteChange();
    });
  </script>
</body>
</html>
