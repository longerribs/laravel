<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
  <title>Preview - {{ $theme->name }}</title>
  <style>
    body{background:#111827;margin:0;display:flex;align-items:center;justify-content:center;height:100vh}
    .phone{width:360px;height:780px;border-radius:28px;box-shadow:0 20px 60px rgba(0,0,0,.6);overflow:hidden;background:#fff;display:flex;flex-direction:column}
    .top{padding:18px;text-align:center}
    .logo{height:44px;object-fit:contain}
    .hero{padding:18px;text-align:center}
    .welcome{font-weight:800;margin:8px 0}
    .cta{display:block;margin:12px auto;padding:12px 18px;border-radius:12px;background:{{ $theme->config['primary_color'] ?? '#10b981' }};color:#fff;text-decoration:none;width:85%;text-align:center;font-weight:700}
    .packages{padding:12px 18px;flex:1;overflow:auto}
    .pkg{display:flex;justify-content:space-between;align-items:center;padding:12px;border-radius:10px;background:#f7f7f8;margin-bottom:10px}
    .pkg .meta{font-weight:700}
    .pkg .price{background:#fff;padding:8px 12px;border-radius:8px;color:{{ $theme->config['primary_color'] ?? '#10b981' }};font-weight:800}
    .footer{padding:8px;text-align:center;font-size:12px;color:#666}
  </style>
  </head>
<body>
  <div class="phone" role="region" aria-label="Captive portal phone preview">
    <div class="top">
      <img class="logo" src="{{ $theme->config['logo_url'] ?? '/images/logo-default.png' }}" alt="logo">
    </div>

    <div class="hero">
      <div class="welcome" style="color:{{ $theme->config['primary_color'] ?? '#10b981' }}">{{ $theme->config['welcome_text'] ?? 'Welcome to our network' }}</div>
      <a href="#" class="cta">Connect to Network</a>
    </div>

      <div style="padding:10px;text-align:center">
        <label style="color:#666;font-size:13px">Apply theme to site:</label>
        <select id="site-select" style="margin-left:8px;padding:6px;border-radius:6px">
          <option value="">Select site...</option>
          @foreach(App\Models\HotspotSite::limit(20)->get() as $s)
            <option value="{{ $s->id }}">{{ $s->name }} ({{ $s->site_code }})</option>
          @endforeach
        </select>
        <button id="apply-theme-btn" style="margin-left:8px;padding:8px 10px;border-radius:8px;background:#111827;color:#fff;border:none">Apply</button>
        <a id="open-render" href="{{ route('hotspot.preview.render', ['id' => $theme->id, 'template' => $theme->template ?? 'aurora']) }}" target="_blank" style="margin-left:8px;padding:8px 10px;border-radius:8px;background:#efefef;color:#111827;text-decoration:none">Open full template</a>
      </div>

    <div class="packages">
      <div style="font-size:12px;color:#888;margin-bottom:8px">Available plans</div>
      @foreach($packages as $p)
        <div class="pkg">
          <div style="flex:1;margin-right:8px">
            <div class="meta">{{ $p->name }}<div style="font-size:12px;color:#999">{{ $p->duration_hours ? ($p->duration_hours . ' hours') : 'Varied' }}</div></div>
            <input type="text" name="msisdn_{{ $p->id }}" placeholder="Phone number" style="margin-top:6px;padding:8px;border-radius:8px;border:1px solid #e6eef6;width:100%">
          </div>
          <div style="width:110px;text-align:right">
            <div class="price">Ksh {{ number_format($p->price,0) }}</div>
          </div>
        </div>
      @endforeach
    </div>

    <div class="footer">Preview — {{ $theme->name }} • Template: {{ $theme->template }}</div>
  </div>
    <script>
      document.getElementById('apply-theme-btn').addEventListener('click', function(){
        const siteId = document.getElementById('site-select').value;
        if(!siteId){ alert('Select a site'); return; }
        fetch('{{ route('hotspot.preview.apply') }}', {
          method: 'POST',
          headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
          body: JSON.stringify({ site_id: siteId, theme_id: {{ $theme->id }} })
        }).then(r=>r.json()).then(j=>{
          if(j.ok) alert('Theme applied to site '+j.site_id);
          else alert('Failed');
        }).catch(e=>{ alert('Failed'); });
      });
    </script>
</body>
</html>
