<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Hotspot Themes</title>
  <style>
    body{font-family:Inter,Arial,sans-serif;margin:0;background:#0b1220;color:#e5eef9}
    main{max-width:1200px;margin:32px auto;padding:0 18px}
    .header{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px}
    .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px}
    .card{background:#121b2d;border:1px solid rgba(255,255,255,.08);border-radius:16px;padding:16px;box-shadow:0 16px 30px rgba(15,23,42,.18)}
    .swatch{height:10px;border-radius:999px;margin:14px 0;display:block}
    .meta{color:#a9b7d0;font-size:12px}
    .badge{display:inline-block;padding:4px 8px;border-radius:999px;background:rgba(96,165,250,.12);color:#93c5fd;font-size:11px}
    .muted{color:#93a6bf}
    form{display:grid;gap:12px}
    .row{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px}
    input,select{width:100%;padding:8px 10px;border-radius:8px;border:1px solid rgba(148,163,184,.35);background:#0f172a;color:#e2e8f0}
    button{padding:9px 14px;border:0;border-radius:8px;background:#3b82f6;color:white;font-weight:700;cursor:pointer}
    label{font-size:12px;color:#a5b4cf;display:block;margin-bottom:6px}
    .packages{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;margin-top:12px}
    .package-box{display:flex;align-items:center;gap:8px;background:#0f172a;padding:8px;border:1px solid rgba(148,163,184,.2);border-radius:8px}
    .package-box input{width:auto}
  </style>
</head>
<body>
  <main>
    <div style="display:flex;align-items:center;gap:12px;margin-bottom:14px">
      <div>
        <h1 style="margin:0">Hotspot Themes</h1>
        <div class="muted">Branding, welcome message, colors and portal template config</div>
      </div>
      <div style="flex:1"></div>
      <a href="{{ route('hotspot.sites.index') }}" class="nav-btn" style="margin-right:8px">Sites</a>
      <a href="{{ route('hotspot.preview') }}" class="nav-btn primary">Preview</a>
      <span style="margin-left:12px" class="badge">{{ $themes->total() }} themes</span>
    </div>

    @if(session('success'))
      <div style="margin-bottom:16px;padding:10px 12px;border-radius:8px;background:#052e16;color:#dcfce7;border:1px solid rgba(34,197,94,.3)">{{ session('success') }}</div>
    @endif

    <div class="grid">
      @foreach($themes as $t)
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center">
          <strong>{{ $t->name }}</strong>
          <span class="badge">{{ $t->template ?? 'classic' }}</span>
        </div>
        <div class="swatch" style="background:{{ $t->config['primary_color'] ?? '#0d6efd' }}"></div>
        <div class="meta">Slug: {{ $t->slug }}</div>
        <div class="meta">Tenant: {{ $t->tenant?->name ?? 'N/A' }}</div>
        <div class="meta">Welcome: {{ $t->config['welcome_text'] ?? 'Welcome' }}</div>
        <div class="meta">Contact: {{ $t->config['contact_phone'] ?? '+254700000000' }}</div>

        <form method="POST" action="{{ route('hotspot.themes.update', ['theme' => $t->id]) }}" style="margin-top:14px;">
          @csrf
          @method('PUT')
          <div class="row">
            <div>
              <label>Name</label>
              <input name="name" value="{{ $t->name }}">
            </div>
            <div>
              <label>Slug</label>
              <input name="slug" value="{{ $t->slug }}">
            </div>
          </div>
          <div class="row" style="margin-top:10px;">
            <div>
              <label>Template</label>
              <select name="template">
                @foreach(['aurora','badge','classic'] as $tpl)
                  <option value="{{ $tpl }}" {{ ($t->template ?? 'classic') === $tpl ? 'selected' : '' }}>{{ $tpl }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label>Layout</label>
              <select name="layout">
                @foreach(['classic','modern','minimal','enterprise'] as $layout)
                  <option value="{{ $layout }}" {{ ($t->layout ?? 'classic') === $layout ? 'selected' : '' }}>{{ $layout }}</option>
                @endforeach
              </select>
            </div>
          </div>
          <div class="row" style="margin-top:10px;">
            <div>
              <label>Primary color</label>
              <input name="primary_color" value="{{ $t->config['primary_color'] ?? '#0ea5e9' }}">
            </div>
            <div>
              <label>Secondary color</label>
              <input name="secondary_color" value="{{ $t->config['secondary_color'] ?? '#1d4ed8' }}">
            </div>
          </div>
          <div class="row" style="margin-top:10px;">
            <div>
              <label>Logo url</label>
              <input name="logo_url" value="{{ $t->config['logo_url'] ?? '/images/logo-default.png' }}">
            </div>
            <div>
              <label>Contact phone</label>
              <input name="contact_phone" value="{{ $t->config['contact_phone'] ?? '+254700000000' }}">
            </div>
          </div>
          <div style="margin-top:10px;">
            <label>Welcome text</label>
            <input name="welcome_text" value="{{ $t->config['welcome_text'] ?? 'Welcome to our network' }}">
          </div>
          <div style="margin-top:10px;">
            <label>Footer text</label>
            <input name="footer_text" value="{{ $t->config['footer_text'] ?? 'Powered by AlphaConnect' }}">
          </div>
          <div style="margin-top:10px;">
            <label>CTA label</label>
            <input name="cta_label" value="{{ $t->config['cta_label'] ?? 'Connect now' }}">
          </div>
          <div style="margin-top:12px;display:flex;justify-content:space-between;align-items:center">
            <button type="submit">Save theme</button>
            <a href="{{ route('hotspot.preview.theme', ['id' => $t->id]) }}" target="_blank" style="color:#7dd3fc;text-decoration:none">Preview</a>
          </div>
        </form>

        <form method="POST" action="{{ route('hotspot.themes.packages', ['theme' => $t->id]) }}" style="margin-top:16px;">
          @csrf
          <label>Package assignments</label>
          <div class="packages">
            @foreach($packages as $p)
              <label class="package-box">
                <input type="checkbox" name="packages[]" value="{{ $p->id }}" {{ $t->packages->contains($p->id) ? 'checked' : '' }}>
                <span>{{ $p->name }}</span>
              </label>
            @endforeach
          </div>
          <div style="margin-top:12px;"><button type="submit">Update packages</button></div>
        </form>
      </div>
      @endforeach
    </div>

    <div style="margin-top:16px;">
      {{ $themes->links() }}
    </div>
  </main>
</body>
</html>
