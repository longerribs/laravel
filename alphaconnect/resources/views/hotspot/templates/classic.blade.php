<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $theme->name ?? 'Classic Portal' }}</title>
  <style>
    :root{--primary: {{ $theme->config['primary_color'] ?? '#f59e0b' }};--muted:#6b7280}
    body{margin:0;background:#0f172a;font-family:Inter,system-ui,Arial,sans-serif}
    .wrap{display:flex;align-items:center;justify-content:center;min-height:100vh;padding:28px}
    .phone{width:360px;height:780px;border-radius:28px;background:#fffaf6;box-shadow:0 30px 60px rgba(2,6,23,0.6);overflow:hidden;display:flex;flex-direction:column}
    .head{padding:18px;text-align:center}
    .logo{height:40px}
    .body{padding:12px;text-align:center}
    .title{margin:6px 0;color:var(--primary);font-weight:800;font-size:18px}
    .login{display:flex;flex-direction:column;gap:10px;padding:12px;background:#fff;border:1px solid #f3e9e0;border-radius:12px;margin:12px 12px 0}
    .login input{padding:10px;border-radius:8px;border:1px solid #ebeff8;width:100%;font-size:13px;box-sizing:border-box}
    .login button{padding:10px 14px;border-radius:8px;border:none;background:var(--primary);color:#fff;font-weight:800;cursor:pointer}
    .list{padding:12px;flex:1;overflow:auto}
    .item{display:flex;justify-content:space-between;align-items:center;padding:12px;background:#fff;border-radius:10px;margin-bottom:10px;border:1px solid #f3e9e0;box-shadow:0 4px 6px rgba(0,0,0,0.02)}
    .buy{background:var(--primary);color:#fff;padding:6px 12px;border-radius:8px;font-weight:800;font-size:13px}
    .footer{padding:8px;text-align:center;color:#9aa0b0;font-size:12px}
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
    <div class="phone">
      <div class="head"><img class="logo" src="{{ $theme->config['logo_url'] ?? '/images/logo-default.png' }}" alt="logo"></div>
      <div class="body">
        <div class="title">{{ $theme->config['welcome_text'] ?? 'Welcome' }}</div>
        <p style="color:#6b7280;font-size:13px;margin:4px 0 0;">Choose a package below or use a voucher to get online.</p>
        @if(!empty($contact))
          <div style="margin-top:8px;padding:8px;background:#fff8ea;border-radius:8px;display:inline-block;font-weight:700;font-size:12px;">Need help? {{ $contact }}</div>
        @endif
      </div>

      <div id="portal-alert" class="alert-box"></div>

      <form class="login" onsubmit="event.preventDefault(); handleVoucherRedemption(this);">
        <input type="text" name="voucher_code" placeholder="Enter Voucher Code (e.g. VCH-123)" required style="text-transform:uppercase;font-weight:700;">
        <button type="submit" id="btn-voucher-redeem">Connect with Voucher</button>
      </form>

      <div class="list">
        @foreach($packages as $p)
          <div class="item">
            <div>
              <div style="font-weight:700">{{ $p->name }}</div>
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
            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:6px">
              <div class="buy">KES {{ number_format((float) $p->price, 0) }}</div>
              <form onsubmit="event.preventDefault(); initiateStk(this, '{{ $p->id }}');">
                <input type="tel" name="msisdn" placeholder="07XXXXXXXX" required style="padding:6px 8px;border-radius:8px;border:1px solid #e6eef6;width:110px;font-size:12px;">
                <button type="submit" style="margin-top:4px;background:var(--primary);color:#fff;padding:6px 10px;border-radius:8px;border:0;font-weight:700;font-size:11px;cursor:pointer;width:100%;">Pay with M-Pesa</button>
              </form>
            </div>
          </div>
        @endforeach
      </div>

      <div class="footer">Alphanet Captive Portal</div>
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
      const btn = document.getElementById('btn-voucher-redeem');

      if (!code) return;
      btn.disabled = true;
      btn.textContent = 'Verifying...';

      try {
        const res = await fetch("{{ route('hotspot.voucher.redeem') }}", {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
          body: JSON.stringify({ voucher_code: code })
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
        btn.textContent = 'Pay with M-Pesa';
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
