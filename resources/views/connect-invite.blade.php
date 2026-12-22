<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <title>Hubungkan WhatsApp — {{ $workspaceName }}</title>
  <style>
    :root {
      color-scheme: light;
      --bg: #f8fafc;
      --card: #ffffff;
      --border: #e2e8f0;
      --heading: #0f172a;
      --body: #334155;
      --muted: #64748b;
      --primary: #00795e;
      --primary-hover: #00624c;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg);
      color: var(--body);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 16px;
    }
    .card {
      width: 100%;
      max-width: 460px;
      background: var(--card);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 26px 24px;
      box-shadow: 0 12px 32px rgba(15, 23, 42, 0.06);
    }
    .badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 4px 10px;
      border-radius: 999px;
      background: rgba(0, 121, 94, 0.1);
      color: var(--primary);
      font-size: 12px;
      font-weight: 600;
      margin-bottom: 12px;
    }
    h1 { margin: 0 0 6px; font-size: 20px; color: var(--heading); }
    p { margin: 0 0 16px; font-size: 13.5px; color: var(--muted); line-height: 1.5; }
    .field { margin-bottom: 12px; }
    .field label { display: block; font-size: 12px; font-weight: 600; color: var(--heading); margin-bottom: 5px; }
    .input {
      width: 100%;
      height: 38px;
      padding: 0 12px;
      border: 1px solid var(--border);
      border-radius: 10px;
      font-size: 13.5px;
      outline: none;
    }
    .btn {
      width: 100%;
      height: 40px;
      border: none;
      border-radius: 10px;
      background: var(--primary);
      color: #fff;
      font-size: 13.5px;
      font-weight: 600;
      cursor: pointer;
    }
    .btn:hover { background: var(--primary-hover); }
    .btn:disabled { opacity: 0.6; cursor: not-allowed; }
    .btn-sec {
      width: 100%;
      height: 36px;
      border: 1px solid var(--border);
      border-radius: 10px;
      background: #fff;
      color: var(--heading);
      font-size: 12.5px;
      font-weight: 600;
      cursor: pointer;
      margin-top: 8px;
    }
    .qr-box {
      margin-top: 16px;
      padding: 16px;
      border: 1px dashed var(--border);
      border-radius: 12px;
      text-align: center;
      background: #f8fafc;
    }
    .qr-box img {
      max-width: 240px;
      width: 100%;
      height: auto;
      border-radius: 8px;
      background: #fff;
      padding: 8px;
      border: 1px solid var(--border);
    }
    .err {
      margin-top: 12px;
      padding: 10px 12px;
      border-radius: 10px;
      background: #fef2f2;
      color: #b91c1c;
      font-size: 12.5px;
      border: 1px solid #fecaca;
    }
    .ok-box {
      padding: 18px;
      border-radius: 12px;
      background: #ecfdf5;
      border: 1px solid #a7f3d0;
      color: #065f46;
      text-align: center;
    }
  </style>
</head>
<body>
  <main class="card">
    @if ($invalid)
      <h1>Link Tidak Valid</h1>
      <p>Link koneksi WhatsApp ini tidak ditemukan atau sudah kadaluarsa. Silakan minta link baru dari dashboard TEBAR.</p>
    @elseif ($invite->status === 'connected')
      <div class="ok-box">
        <strong style="display:block;font-size:16px;margin-bottom:6px;">WhatsApp Sudah Terhubung</strong>
        <span>Akun WhatsApp telah berhasil ditautkan ke workspace <strong>{{ $workspaceName }}</strong>.</span>
      </div>
    @else
      <span class="badge">Workspace: {{ $workspaceName }}</span>
      <h1>Hubungkan WhatsApp</h1>
      <p>Scan QR Code di bawah menggunakan aplikasi WhatsApp di HP Anda (<strong>Perangkat Tertaut &rarr; Tautkan Perangkat</strong>). Tidak perlu login ke TEBAR.</p>

      <div id="invite-setup-form">
        <button type="button" class="btn" id="btn-start-invite-qr">Tampilkan QR Code WhatsApp</button>
      </div>

      <div id="invite-qr-area" class="qr-box" hidden>
        <img id="invite-qr-img" src="" alt="QR Code WhatsApp" />
        <p id="invite-qr-status" style="margin:10px 0 0;font-size:12.5px;">Menunggu scan dari WhatsApp...</p>
        <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);text-align:left;">
          <label for="invite-pair-phone" style="display:block;font-size:11.5px;font-weight:600;margin-bottom:4px;">Atau gunakan Nomor HP (Pairing Code):</label>
          <div style="display:flex;gap:6px;">
            <input type="text" id="invite-pair-phone" class="input" style="height:34px;font-size:12.5px;" placeholder="08123456789" />
            <button type="button" id="btn-invite-pair" class="btn-sec" style="width:auto;margin:0;padding:0 12px;height:34px;">Kode</button>
          </div>
          <div id="invite-pair-result" style="margin-top:6px;font-size:13px;font-weight:700;color:var(--primary);" hidden></div>
        </div>
      </div>

      <div id="invite-ok-area" class="ok-box" hidden>
        <strong style="display:block;font-size:16px;margin-bottom:6px;">Berhasil Terhubung!</strong>
        <span id="invite-ok-text">Akun WhatsApp berhasil ditautkan ke workspace {{ $workspaceName }}.</span>
      </div>

      <div id="invite-err" class="err" hidden></div>
    @endif
  </main>

  @if (!$invalid && $invite->status !== 'connected')
  <script>
    (function () {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const startBtn = document.getElementById('btn-start-invite-qr');
      const setupForm = document.getElementById('invite-setup-form');
      const qrArea = document.getElementById('invite-qr-area');
      const qrImg = document.getElementById('invite-qr-img');
      const qrStatus = document.getElementById('invite-qr-status');
      const errBox = document.getElementById('invite-err');
      const okArea = document.getElementById('invite-ok-area');
      const okText = document.getElementById('invite-ok-text');
      const pairBtn = document.getElementById('btn-invite-pair');
      const pairPhone = document.getElementById('invite-pair-phone');
      const pairResult = document.getElementById('invite-pair-result');
      let pollTimer = null;

      function showErr(msg) {
        if (!errBox) return;
        errBox.textContent = msg;
        errBox.hidden = false;
      }

      async function pollStatus() {
        try {
          const res = await fetch(@json(route('connect.invite.status', ['token' => $invite->token])), {
            headers: { Accept: 'application/json' }
          });
          const data = await res.json().catch(() => ({}));
          if (data.connected) {
            clearInterval(pollTimer);
            qrArea.hidden = true;
            okArea.hidden = false;
            if (okText && data.phone) {
              okText.textContent = 'Nomor +' + data.phone + ' berhasil terhubung ke workspace {{ $workspaceName }}.';
            }
          }
        } catch {}
      }

      startBtn?.addEventListener('click', async () => {
        startBtn.disabled = true;
        errBox.hidden = true;
        try {
          const res = await fetch(@json(route('connect.invite.start', ['token' => $invite->token])), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({})
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            showErr(data.message || 'Gagal memulai sesi WhatsApp.');
            startBtn.disabled = false;
            return;
          }
          setupForm.hidden = true;
          qrArea.hidden = false;
          if (data.qr_link) qrImg.src = data.qr_link;
          pollTimer = setInterval(pollStatus, 3000);
        } catch (err) {
          showErr(err.message);
          startBtn.disabled = false;
        }
      });

      pairBtn?.addEventListener('click', async () => {
        const phone = pairPhone?.value.trim() || '';
        if (!phone) return;
        pairBtn.disabled = true;
        errBox.hidden = true;
        try {
          const res = await fetch(@json(route('connect.invite.pair', ['token' => $invite->token])), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ phone })
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            showErr(data.message || 'Gagal meminta kode pairing.');
            return;
          }
          pairResult.textContent = 'Kode Pairing: ' + data.pair_code;
          pairResult.hidden = false;
        } catch (err) {
          showErr(err.message);
        } finally {
          pairBtn.disabled = false;
        }
      });
    })();
  </script>
  @endif
</body>
</html>
