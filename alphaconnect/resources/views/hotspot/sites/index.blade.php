<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Hotspot Sites</title>
  <style>
    :root{--bg:#0b1220;--card:#0f172a;--muted:#9aa0b0;--accent:#0ea5a4}
    body{font-family:Inter,Arial,Helvetica,sans-serif;margin:0;background:var(--bg);color:#e2e8f0}
    main{max-width:1100px;margin:20px auto;padding:0 16px}
    .topnav{display:flex;gap:10px;align-items:center;margin-bottom:14px}
    .nav-btn{background:transparent;border:1px solid rgba(255,255,255,.04);color:#e6eef6;padding:8px 12px;border-radius:10px;text-decoration:none;font-weight:600}
    .nav-btn.primary{background:var(--accent);color:#04201c;border:none}
    .table-wrap{overflow:auto;border-radius:10px}
    table{width:100%;min-width:720px;border-collapse:collapse;margin-top:6px;background:#111827;border:1px solid rgba(148,163,184,.06)}
    th,td{padding:10px 12px;border-bottom:1px solid rgba(148,163,184,.04);text-align:left}
    th{background:var(--card);font-weight:700}
    form{background:var(--card);border:1px solid rgba(148,163,184,.04);border-radius:12px;padding:14px;margin-top:18px}
    .row{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}
    input,select,textarea{width:100%;padding:8px 10px;border-radius:8px;border:1px solid rgba(148,163,184,.08);background:#071024;color:#e2e8f0}
    textarea{min-height:100px}
    label{display:block;font-size:12px;color:#cbd5e1;margin-bottom:6px}
    button{padding:9px 14px;border:0;border-radius:8px;background:var(--accent);color:#04201c;font-weight:700;cursor:pointer}
    @media (max-width:780px){
      table{min-width:0}
      .row{grid-template-columns:1fr}
    }
  </style>
</head>
<body>
  <main>
    <div class="topnav">
      <h1 style="margin:0">Hotspot Sites</h1>
      <div style="flex:1"></div>
      <a href="{{ route('hotspot.themes.index') }}" class="nav-btn">Themes</a>
      <a href="{{ route('hotspot.preview') }}" class="nav-btn primary">Live Preview</a>
    </div>

    @if(session('success'))
      <div style="margin:12px 0;padding:10px 12px;border-radius:8px;background:#052e16;color:#dcfce7;border:1px solid rgba(34,197,94,.3)">{{ session('success') }}</div>
    @endif

    <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Site Code</th>
          <th>Name</th>
          <th>Theme</th>
          <th>Router</th>
          <th>Mode</th>
        </tr>
      </thead>
      <tbody>
        @foreach($sites as $s)
        <tr>
          <td>{{ $s->id }}</td>
          <td>{{ $s->site_code }}</td>
          <td>{{ $s->name }}</td>
          <td>{{ $s->theme?->name }}</td>
          <td>{{ $s->router?->name }}</td>
          <td>{{ $s->portal_mode ?? 'live' }}</td>
        </tr>
        @endforeach
      </tbody>
    </table>
    </div>

    @foreach($sites as $site)
      <form method="POST" action="{{ route('hotspot.sites.update', ['site' => $site->id]) }}">
        @csrf
        @method('PUT')
        <h3 style="margin:0 0 12px;">Edit {{ $site->name }}</h3>
        <div class="row">
          <div>
            <label>Name</label>
            <input name="name" value="{{ $site->name }}">
          </div>
          <div>
            <label>Site code</label>
            <input name="site_code" value="{{ $site->site_code }}">
          </div>
          <div>
            <label>Brand name</label>
            <input name="brand_name" value="{{ $site->brand_name ?? '' }}">
          </div>
        </div>
        <div class="row" style="margin-top:12px;">
          <div>
            <label>Contact phone</label>
            <input name="contact_phone" value="{{ $site->contact_phone ?? '' }}">
          </div>
          <div>
            <label>Portal mode</label>
            <select name="portal_mode">
              @foreach(['live','static','preview'] as $mode)
                <option value="{{ $mode }}" {{ ($site->portal_mode ?? 'live') === $mode ? 'selected' : '' }}>{{ $mode }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label>Active theme</label>
            <select name="active_theme_id">
              <option value="">-- use default --</option>
              @foreach($themes as $theme)
                <option value="{{ $theme->id }}" {{ ($site->active_theme_id ?? null) == $theme->id ? 'selected' : '' }}>{{ $theme->name }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <div style="margin-top:12px;">
          <label>Custom CSS</label>
          <textarea name="custom_css">{{ $site->custom_css ?? '' }}</textarea>
        </div>
        <div style="margin-top:14px;"><button type="submit">Save site settings</button></div>
      </form>
    @endforeach

    <div style="margin-top:12px;">
      {{ $sites->links() }}
    </div>
  </main>
</body>
</html>
