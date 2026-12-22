<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $theme->name ?? 'Aurora Portal' }}</title>
  <style>
    :root{--primary: {{ $theme->config['primary_color'] ?? '#10b981' }};--muted:#6b7280}
    body{margin:0;background:#0f172a;font-family:Inter,system-ui,Arial,sans-serif;-webkit-font-smoothing:antialiased}
    .wrap{display:flex;align-items:center;justify-content:center;min-height:100vh;padding:28px}
    .phone{width:360px;height:780px;border-radius:32px;background:linear-gradient(180deg,#fff,#fbfbfd);box-shadow:0 30px 60px rgba(2,6,23,0.6);overflow:hidden;display:flex;flex-direction:column}
    .header{padding:20px;text-align:center;background:linear-gradient(90deg, rgba(16,185,129,0.04), rgba(13,110,253,0.02))}
    .logo{height:44px;object-fit:contain}
    .hero{padding:18px;text-align:center}
    .welcome{font-weight:800;margin:6px 0;color:var(--primary);font-size:18px}
    .muted{color:var(--muted);font-size:13px}
    .cta{display:inline-block;margin-top:12px;padding:12px 18px;border-radius:14px;background:var(--primary);color:#fff;font-weight:700;text-decoration:none;box-shadow:0 8px 18px rgba(16,185,129,0.12);cursor:pointer}
    .content{padding:12px;flex:1;overflow:auto}
    .pkg{display:flex;justify-content:space-between;align-items:center;padding:12px;border-radius:12px;background:#fff;margin-bottom:12px;box-shadow:0 8px 20px rgba(2,6,23,0.04)}
    .pkg .meta{font-weight:800}
    .price{background:#fff;padding:8px 12px;border-radius:10px;color:var(--primary);font-weight:800}
    .login{display:flex;flex-direction:column;gap:10px;padding:12px;background:#f9fafb;border:1px solid #edf2f7;border-radius:12px;margin:0 12px 12px}
    .login input{width:100%;border:1px solid #dce7f5;border-radius:10px;padding:10px 12px;font-size:14px;box-sizing:border-box}
    .login button, .buy-btn{border:none;border-radius:10px;padding:11px 13px;background:var(--primary);color:#fff;font-weight:800;cursor:pointer}
    .help{padding:10px;text-align:center;color:#9aa0b0;font-size:12px}
    .footer{padding:10px;text-align:center;color:#9aa0b0;font-size:12px}
    .alert-box{padding:10px 12px;border-radius:10px;font-size:12px;font-weight:600;margin:0 12px 10px;display:none}
    .alert-danger{background:#fee2e2;color:#991b1b}
    .alert-success{background:#dcfce7;color:#166534}
    @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
  </style>
</head>
<body>
  @php
    $contact = $contact_phone ?? $theme->config['contact_phone'] ?? '+254700000000';
  @endphp
  <div class="wrap">
    <div class="phone" role="document">
      <div class="header">
        <img class="logo" src="{{ $theme->config['logo_url'] ?? '/images/logo-default.png' }}" alt="logo">
        @if(!empty($contact))
          <div style="margin-top:8px;font-size:13px;color:#0f1720;font-weight:700">Need help? Call or WhatsApp {{ $contact }}</div>
        @endif
      </div>
      <div class="hero">
        <div class="welcome">{{ $theme->config['welcome_text'] ?? 'Welcome to our network' }}</div>
        <div class="muted">Enter a voucher code or choose an M-Pesa package below.</div>
        <a class="cta" onclick="document.querySelector('.content').scrollIntoView({behavior:'smooth'})">View Packages</a>
      </div>

      <div id="portal-alert" class="alert-box"></div>

      <form class="login" onsubmit="event.preventDefault(); handleVoucherRedemption(this);">
        <input type="text" name="voucher_code" placeholder="Enter Voucher Code (e.g. VCH-123)" required style="text-transform:uppercase;font-weight:700;">
        <input type="tel" name="phone" placeholder="Phone number (Optional)">
        <button type="submit" id="btn-voucher-redeem">Connect with Voucher</button>
      </form>

      <div class="content">
        @foreach($packages as $p)
          <div class="pkg">
            <div class="meta">{{ $p->name }}
              <div style="font-size:12px;color:#9aa0b0">
                @if(($p->time_policy ?? 'fixed') === 'cumulative')
                  Connected {{ number_format((float) $p->cumulative_quota_seconds / 60, 1) }} min · use within {{ number_format((float) $p->validity_seconds / 3600, 2) }}h of activation
                @else
                  {{ $p->duration_label ?? ($p->duration_hours ? $p->duration_hours . ' hours' : 'Standard') }}
                @endif
                @if($p->data_limit_mb)
                  · {{ $p->data_limit_mb >= 1024 ? round($p->data_limit_mb/1024, 1).'GB' : $p->data_limit_mb.'MB' }}
                @endif
              </div>
            </div>
            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:8px">
              <div class="price">Ksh {{ number_format((float) $p->price, 0) }}</div>
              <form onsubmit="event.preventDefault(); initiateStk(this, '{{ $p->id }}');">
                <input type="tel" name="msisdn" placeholder="07XXXXXXXX" required style="padding:8px;border-radius:8px;border:1px solid #e6eef6;width:120px;font-size:12px;">
                <button type="submit" class="buy-btn" style="margin-top:6px;width:100%;font-size:12px;">Pay Ksh {{ number_format((float) $p->price, 0) }}</button>
              </form>
            </div>
          </div>
        @endforeach
      </div>

      <div class="footer">Powered by AlphaConnect</div>
    </div>
  </div>

  <!-- Live STK Push Status Modal -->
  <div id="status-modal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(15,23,42,0.85);align-items:center;justify-content:center;padding:16px;z-index:9999;">
    <div style="background:#fff;border-radius:16px;padding:24px;text-align:center;max-width:340px;width:100%;box-shadow:0 25px 50px -12px rgba(0,0,0,0.5);">
      <div style="border:4px solid #f1f5f9;width:38px;height:38px;border-radius:50%;border-left-color:var(--primary);animation:spin 1s linear infinite;margin:0 auto 14px;"></div>
      <h3 id="modal-title" style="margin:0 0 6px;font-size:1.05rem;color:#0f172a;">Prompt Sent!</h3>
      <p id="modal-desc" style="font-size:0.82rem;color:#64748b;margin:0 0 14px;">Please check your phone and enter your M-Pesa PIN.</p>
      <div id="modal-status-pill" style="font-size:0.75rem;font-weight:700;color:#0284c7;background:#e0f2fe;padding:4px 10px;border-radius:999px;display:inline-block;">Waiting for confirmation...</div>
    </div>
  </div>

  <script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    let pollTimer = null;

    function showAlert(msg, type = 'danger') {
      const el = document.getElementById('portal-alert');
      el.className = `alert-box alert-${type}`;
      el.textContent = msg;
      el.style.display = 'block';
    }

    function showModal(title, desc) {
      document.getElementById('modal-title').textContent = title;
      document.getElementById('modal-desc').textContent = desc;
      document.getElementById('status-modal').style.display = 'flex';
    }

    function hideModal() {
      document.getElementById('status-modal').style.display = 'none';
      if (pollTimer) clearInterval(pollTimer);
    }

    async function handleVoucherRedemption(form) {
      const code = form.voucher_code.value.trim();
      const phone = form.phone ? form.phone.value.trim() : '';
      const btn = document.getElementById('btn-voucher-redeem');

      if (!code) return;
      btn.disabled = true;
      btn.textContent = 'Verifying...';

      try {
        const res = await fetch("{{ route('hotspot.voucher.redeem') }}", {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
          body: JSON.stringify({ voucher_code: code, phone: phone })
        });
        const data = await res.json();
        if (res.ok && data.success) {
          showAlert('Voucher redeemed! Connecting...', 'success');
          setTimeout(() => { window.location.href = "{{ route('hotspot.connect') }}"; }, 1000);
        } else {
          showAlert(data.message || 'Invalid voucher code.');
        }
      } catch (err) {
        showAlert('Network error. Please try again.');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Connect with Voucher';
      }
    }

    async function initiateStk(form, planId) {
      const phone = form.msisdn.value.trim();
      const btn = form.querySelector('button');

      if (!phone || phone.length < 9) {
        showAlert('Please enter a valid phone number.');
        return;
      }

      btn.disabled = true;
      btn.textContent = 'Sending...';

      try {
        const res = await fetch("{{ route('hotspot.payment.initiate') }}", {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
          body: JSON.stringify({ plan_id: planId, msisdn: phone })
        });
        const data = await res.json();
        if (res.ok && data.success) {
          showModal('M-Pesa Prompt Sent!', data.message || 'Check your phone and enter PIN.');
          pollPayment(data.checkout_request_id, data.transaction_id);
        } else {
          showAlert(data.message || 'Failed to initiate M-Pesa STK push.');
        }
      } catch (e) {
        showAlert('Network error. Please try again.');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Pay';
      }
    }

    function pollPayment(checkoutId, transactionId) {
      let attempts = 0;
      if (pollTimer) clearInterval(pollTimer);

      pollTimer = setInterval(async () => {
        attempts++;
        try {
          const url = `{{ route('hotspot.payment.status') }}?checkout_id=${encodeURIComponent(checkoutId || '')}&transaction_id=${encodeURIComponent(transactionId || '')}`;
          const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
          const data = await res.json();

          if (data.success && data.status === 'completed') {
            clearInterval(pollTimer);
            document.getElementById('modal-title').textContent = 'Payment Confirmed!';
            document.getElementById('modal-desc').textContent = 'Connecting to internet...';
            document.getElementById('modal-status-pill').textContent = 'Success!';
            document.getElementById('modal-status-pill').style.background = '#dcfce7';
            document.getElementById('modal-status-pill').style.color = '#166534';
            setTimeout(() => { window.location.href = "{{ route('hotspot.connect') }}"; }, 1200);
          } else if (data.status === 'failed' || data.status === 'cancelled') {
            clearInterval(pollTimer);
            hideModal();
            showAlert('Payment cancelled or failed.');
          }
        } catch (e) { console.error(e); }

        if (attempts >= 30) {
          clearInterval(pollTimer);
          hideModal();
          showAlert('Payment confirmation timed out. Please refresh or contact support.');
        }
      }, 2000);
    }
  </script>
</body>
</html>
