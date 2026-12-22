@extends('layouts.admin')

@section('title', 'WhatsApp (GOWA) — Panel Admin TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Admin</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">WhatsApp (GOWA)</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">WhatsApp (GOWA)</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Panel Admin &middot; wag.nams.my.id</p>
    </div>
    <a href="{{ route('akun.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Akun</a>
  </header>
@endsection

@section('content')
  <style>
    .settings-split-grid {
      display: grid;
      grid-template-columns: 300px 1fr;
      gap: 16px;
      align-items: start;
    }
    .settings-nav-card {
      padding: 16px;
    }
    .settings-content-col {
      display: flex;
      flex-direction: column;
      gap: 14px;
    }
    @media (max-width: 960px) {
      .settings-split-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
  @php
    $isOnline = (bool) ($serverStatus['ok'] ?? false);
  @endphp

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Server WhatsApp (GOWA)</h1>
          <span class="role-pill is-admin">Admin</span>
        </div>
        <p class="section-sub">Atur autentikasi Basic Auth server <code>gowaoss.dev</code> dan pantau status server secara langsung</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span class="badge-status {{ $isOnline ? 'connected' : 'disconnected' }}" id="admin-wa-status-badge">
        <span class="dot"></span>
        <span id="admin-wa-status-text">{{ $isOnline ? 'Server Online' : 'Perlu Cek Koneksi / Auth' }}</span>
      </span>
      <a href="{{ route('akun.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Buka Halaman Akun</a>
    </div>
  </div>

  <form method="POST" action="{{ route('admin.whatsapp.update') }}" id="admin-wa-form" class="settings-split-grid">
    @csrf

    <aside class="settings-nav-col">
      <div class="card settings-nav-card">
        <div class="bulk-hud-section-title">Status Server GOWA</div>
        <div class="bulk-hud-metrics" style="margin-top:4px;">
          <div class="bulk-hud-chip {{ $isOnline ? 'is-highlight' : '' }}">
            <span class="bulk-hud-label">Koneksi Server</span>
            <strong class="bulk-hud-value" id="hud-wa-online">{{ $isOnline ? 'Online (HTTP '.$serverStatus['status_code'].')' : 'Offline / Auth Error' }}</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">Device di GOWA</span>
            <strong class="bulk-hud-value" id="hud-wa-devices">{{ $serverStatus['devices_count'] ?? 0 }} device</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">Basic Auth</span>
            <strong class="bulk-hud-value">{{ ($waSettings['username'] ?? '') !== '' ? 'Dikonfigurasi' : 'Tanpa Auth' }}</strong>
          </div>
        </div>

        <div class="bulk-hud-divider"></div>
        <div style="font-size:11.5px;color:var(--muted-text);line-height:1.5;" id="wa-server-summary-msg">
          {{ $serverStatus['message'] ?? '' }}
        </div>
      </div>
    </aside>

    <div class="settings-content-col">
      <section class="card bulk-section" style="display:flex;flex-direction:column;gap:14px;">
        <div class="bulk-step-head" style="margin-bottom:2px;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Konfigurasi Auth &amp; Endpoint GOWA</h2>
            <p class="section-sub">Kredensial ini dipakai untuk mendaftarkan device, mengambil QR Code, dan mengecek status koneksi WhatsApp.</p>
          </div>
        </div>

        <div class="field-group">
          <label for="gowa-base-url">URL Server GOWA</label>
          <input type="url" id="gowa-base-url" name="gowa_base_url" class="field-control font-mono" value="{{ old('gowa_base_url', $waSettings['base_url'] ?? 'https://wag.nams.my.id') }}" placeholder="https://wag.nams.my.id" required />
        </div>

        <div class="bulk-two-col">
          <div class="field-group">
            <label for="gowa-username">Basic Auth Username</label>
            <input type="text" id="gowa-username" name="gowa_username" class="field-control font-mono" value="{{ old('gowa_username', $waSettings['username'] ?? '') }}" placeholder="admin" />
          </div>

          <div class="field-group">
            <label for="gowa-password">Basic Auth Password {{ ($waSettings['has_password'] ?? false) ? '('.$waSettings['masked_password'].')' : '' }}</label>
            <input type="password" id="gowa-password" name="gowa_password" class="field-control font-mono" placeholder="{{ ($waSettings['has_password'] ?? false) ? 'Kosongkan jika tidak mengubah password' : 'Masukkan password Basic Auth...' }}" />
            @if ($waSettings['has_password'] ?? false)
              <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
                <input type="checkbox" name="clear_gowa_password" value="1" />
                <span>Hapus password tersimpan</span>
              </label>
            @endif
          </div>
        </div>

        <div class="ai-test-panel" style="gap:8px;">
          <strong style="font-size:12.5px;color:var(--heading);">Uji Koneksi Server GOWA</strong>
          <div style="font-size:11.5px;color:var(--muted-text);line-height:1.5;">
            Pastikan server TEBAR dapat menjangkau endpoint <code>/devices</code> serta autentikasi Basic Auth server <code>gowaoss.dev</code> Anda.
          </div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn-secondary" id="btn-test-wa-server" style="height:34px;padding:0 13px;font-size:12.5px;">Tes Koneksi Server</button>
            <span id="wa-test-result" style="font-size:11.5px;color:var(--muted-text);"></span>
          </div>
        </div>
      </section>

      <div class="card bulk-wizard-footer">
        <span style="font-size:12.5px;color:var(--muted-text);">Hanya Administrator yang dapat mengakses dan mengubah konfigurasi server WhatsApp.</span>
        <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan Konfigurasi</button>
      </div>
    </div>
  </form>

  <script>
    (function () {
      const form = document.getElementById('admin-wa-form');
      const testBtn = document.getElementById('btn-test-wa-server');
      const testResEl = document.getElementById('wa-test-result');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const appSwal = () => window.TebarApp || {};

      form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        appSwal().swalLoading?.('Menyimpan Konfigurasi...', 'Menyimpan pengaturan server WhatsApp (GOWA)...');
        try {
          const res = await fetch(form.getAttribute('action'), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: new FormData(form)
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
            await appSwal().swalAlert?.('error', 'Gagal Menyimpan', firstErr || data?.message || `HTTP ${res.status}`);
            return;
          }
          await appSwal().swalAlert?.('success', 'Konfigurasi Tersimpan', data.message);
          window.location.reload();
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Error Jaringan', err.message);
        }
      });

      testBtn?.addEventListener('click', async () => {
        testBtn.disabled = true;
        if (testResEl) {
          testResEl.style.color = 'var(--muted-text)';
          testResEl.textContent = 'Menghubungi server GOWA...';
        }
        appSwal().swalLoading?.('Menguji Koneksi Server', 'Memeriksa endpoint /devices & Basic Auth GOWA...');
        try {
          const res = await fetch(@json(route('admin.whatsapp.test')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              gowa_base_url: document.getElementById('gowa-base-url')?.value || '',
              gowa_username: document.getElementById('gowa-username')?.value || '',
              gowa_password: document.getElementById('gowa-password')?.value || ''
            })
          });
          const data = await res.json().catch(() => ({}));
          const ok = res.ok && data.ok;
          const msg = data.message || (ok ? 'Server GOWA terhubung.' : 'Gagal menghubungi server GOWA.');
          if (testResEl) {
            testResEl.style.color = ok ? '#047857' : '#b91c1c';
            testResEl.textContent = msg;
          }
          const badge = document.getElementById('admin-wa-status-badge');
          const badgeText = document.getElementById('admin-wa-status-text');
          const hudOnline = document.getElementById('hud-wa-online');
          const hudDevices = document.getElementById('hud-wa-devices');
          const summaryEl = document.getElementById('wa-server-summary-msg');
          if (badge) badge.className = 'badge-status ' + (ok ? 'connected' : 'disconnected');
          if (badgeText) badgeText.textContent = ok ? 'Server Online' : 'Perlu Cek Koneksi / Auth';
          if (hudOnline) hudOnline.textContent = ok ? ('Online (HTTP ' + (data.status_code || 200) + ')') : 'Offline / Auth Error';
          if (hudDevices && typeof data.devices_count === 'number') hudDevices.textContent = data.devices_count + ' device';
          if (summaryEl) summaryEl.textContent = msg;
          await appSwal().swalAlert?.(ok ? 'success' : 'error', ok ? 'Server GOWA Terhubung' : 'Koneksi GOWA Gagal', msg);
        } catch (err) {
          if (testResEl) {
            testResEl.style.color = '#b91c1c';
            testResEl.textContent = 'Error: ' + err.message;
          }
          await appSwal().swalAlert?.('error', 'Koneksi GOWA Gagal', err.message);
        } finally {
          testBtn.disabled = false;
        }
      });
    })();
  </script>
@endsection
