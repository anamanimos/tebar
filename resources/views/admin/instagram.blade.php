@extends('layouts.admin')

@section('title', 'Instagram (Aiograpi) — Panel Admin TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Admin</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Instagram (Aiograpi)</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Instagram (Aiograpi)</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Panel Admin &middot; aiograpi.nams.my.id</p>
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
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Server Instagram (Aiograpi)</h1>
          <span class="role-pill is-admin">Admin</span>
        </div>
        <p class="section-sub">Atur URL &amp; <code>X-API-Key</code> REST Wrapper <code>aiograpi</code> untuk koneksi Private API Instagram</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span class="badge-status {{ $isOnline ? 'connected' : 'disconnected' }}" id="admin-ig-status-badge">
        <span class="dot"></span>
        <span id="admin-ig-status-text">{{ $isOnline ? 'Server Online' : 'Perlu Cek Koneksi / API Key' }}</span>
      </span>
      <a href="{{ route('akun.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Buka Halaman Akun</a>
    </div>
  </div>

  <form method="POST" action="{{ route('admin.instagram.update') }}" id="admin-ig-form" class="settings-split-grid">
    @csrf

    <aside class="settings-nav-col">
      <div class="card settings-nav-card">
        <div class="bulk-hud-section-title">Status Server Aiograpi</div>
        <div class="bulk-hud-metrics" style="margin-top:4px;">
          <div class="bulk-hud-chip {{ $isOnline ? 'is-highlight' : '' }}">
            <span class="bulk-hud-label">Koneksi Server</span>
            <strong class="bulk-hud-value" id="hud-ig-online">{{ $isOnline ? 'Online (HTTP '.$serverStatus['status_code'].')' : 'Offline / Auth Error' }}</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">Session di Server</span>
            <strong class="bulk-hud-value" id="hud-ig-sessions">{{ $serverStatus['sessions_count'] ?? 0 }} session</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">X-API-Key</span>
            <strong class="bulk-hud-value">{{ ($igSettings['has_api_key'] ?? false) ? 'Dikonfigurasi' : 'Belum Diisi' }}</strong>
          </div>
        </div>

        <div class="bulk-hud-divider"></div>
        <div style="font-size:11.5px;color:var(--muted-text);line-height:1.5;" id="ig-server-summary-msg">
          {{ $serverStatus['message'] ?? '' }}
        </div>
      </div>
    </aside>

    <div class="settings-content-col">
      <section class="card bulk-section" style="display:flex;flex-direction:column;gap:14px;">
        <div class="bulk-step-head" style="margin-bottom:2px;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Konfigurasi Endpoint &amp; API Key Aiograpi</h2>
            <p class="section-sub">Dipakai untuk login via Session ID, import JSON session, dan koneksi ganda dengan akun Instagram Tebar.</p>
          </div>
        </div>

        <div class="field-group">
          <label for="aiograpi-base-url">URL Server Aiograpi</label>
          <input type="url" id="aiograpi-base-url" name="aiograpi_base_url" class="field-control font-mono" value="{{ old('aiograpi_base_url', $igSettings['base_url'] ?? 'https://aiograpi.nams.my.id') }}" placeholder="https://aiograpi.nams.my.id" required />
        </div>

        <div class="field-group">
          <label for="aiograpi-api-key">API Key (<code>X-API-Key</code>) {{ ($igSettings['has_api_key'] ?? false) ? '('.$igSettings['masked_api_key'].')' : '' }}</label>
          <input type="password" id="aiograpi-api-key" name="aiograpi_api_key" class="field-control font-mono" placeholder="{{ ($igSettings['has_api_key'] ?? false) ? 'Kosongkan jika tidak mengubah API Key' : 'Masukkan API Key Aiograpi...' }}" />
          @if ($igSettings['has_api_key'] ?? false)
            <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
              <input type="checkbox" name="clear_aiograpi_api_key" value="1" />
              <span>Hapus API Key tersimpan</span>
            </label>
          @endif
        </div>

        <div class="ai-test-panel" style="gap:8px;">
          <strong style="font-size:12.5px;color:var(--heading);">Uji Koneksi Server Aiograpi</strong>
          <div style="font-size:11.5px;color:var(--muted-text);line-height:1.5;">
            Menguji endpoint <code>GET /api/session/list</code> menggunakan header <code>X-API-Key</code>.
          </div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn-secondary" id="btn-test-ig-server" style="height:34px;padding:0 13px;font-size:12.5px;">Tes Koneksi Server</button>
            <span id="ig-test-result" style="font-size:11.5px;color:var(--muted-text);"></span>
          </div>
        </div>
      </section>

      @php
        $alertCfg = $alertsStatus['data']['config'] ?? [];
        $alertRt = $alertsStatus['data']['runtime'] ?? [];
        $alertsEnabled = ! empty($alertCfg['enabled']);
        $alertInterval = (int) ($alertCfg['check_interval_minutes'] ?? 0);
      @endphp
      <section class="card bulk-section" style="display:flex;flex-direction:column;gap:12px;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Webhook Alert Akun Bermasalah (<code>session.issue</code>)</h2>
            <p class="section-sub">Otomatis menandai sesi <code>expired</code>/<code>suspended</code> dan menjeda DM/Automation jika Aiograpi mendeteksi <code>LoginRequired</code>, <code>ChallengeRequired</code>, atau <code>AccountSuspended</code>.</p>
          </div>
          <span class="badge-status {{ $alertsEnabled ? 'connected' : 'offline' }}" id="alerts-status-badge">
            <span class="dot"></span>
            <span id="alerts-status-label">{{ $alertsEnabled ? 'Aktif ('.($alertRt['status'] ?? 'running').')' : 'Nonaktif (Opt-In)' }}</span>
          </span>
        </div>

        <div style="display:grid;grid-template-columns:1fr auto;gap:10px;align-items:end;">
          <div class="field-group" style="margin:0;">
            <label for="alerts-check-interval">Interval Cek Berkala Semua Session (<code>check_interval_minutes</code>)</label>
            <select id="alerts-check-interval" class="field-control" style="height:36px;">
              <option value="0" {{ $alertInterval === 0 ? 'selected' : '' }}>0 menit (Instan hanya saat request/worker terkena error)</option>
              <option value="15" {{ $alertInterval === 15 ? 'selected' : '' }}>Setiap 15 menit</option>
              <option value="60" {{ $alertInterval === 60 ? 'selected' : '' }}>Setiap 60 menit (1 jam)</option>
              <option value="360" {{ $alertInterval === 360 ? 'selected' : '' }}>Setiap 360 menit (6 jam)</option>
              <option value="1440" {{ $alertInterval === 1440 ? 'selected' : '' }}>Setiap 1440 menit (24 jam)</option>
            </select>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn-primary" id="btn-alerts-start" style="height:36px;padding:0 14px;font-size:12.5px;" @if(!$isOnline) disabled @endif>
              {{ $alertsEnabled ? 'Perbarui Alert' : 'Aktifkan Alert' }}
            </button>
            <button type="button" class="btn-secondary" id="btn-alerts-stop" style="height:36px;padding:0 14px;font-size:12.5px;" @if(!$alertsEnabled) hidden @endif>
              Matikan Alert
            </button>
          </div>
        </div>
        <div style="font-size:11.5px;color:var(--muted-text);">
          Tujuan webhook TEBAR: <code class="font-mono">{{ route('webhooks.aiograpi') }}</code> (dilindungi signature HMAC SHA-256).
        </div>
      </section>

      <div class="card bulk-wizard-footer">
        <span style="font-size:12.5px;color:var(--muted-text);">Hanya Administrator yang dapat mengakses dan mengubah konfigurasi server Aiograpi.</span>
        <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan Konfigurasi</button>
      </div>
    </div>
  </form>

  <script>
    (function () {
      const form = document.getElementById('admin-ig-form');
      const testBtn = document.getElementById('btn-test-ig-server');
      const testResEl = document.getElementById('ig-test-result');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const appSwal = () => window.TebarApp || {};

      form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        appSwal().swalLoading?.('Menyimpan Konfigurasi...', 'Menyimpan pengaturan server Instagram (Aiograpi)...');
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
          testResEl.textContent = 'Menghubungi server Aiograpi...';
        }
        appSwal().swalLoading?.('Menguji Koneksi Server', 'Memeriksa endpoint /api/session/list...');
        try {
          const res = await fetch(@json(route('admin.instagram.test')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              aiograpi_base_url: document.getElementById('aiograpi-base-url')?.value || '',
              aiograpi_api_key: document.getElementById('aiograpi-api-key')?.value || ''
            })
          });
          const data = await res.json().catch(() => ({}));
          const ok = res.ok && data.ok;
          const msg = data.message || (ok ? 'Server Aiograpi terhubung.' : 'Gagal menghubungi server Aiograpi.');
          if (testResEl) {
            testResEl.style.color = ok ? '#047857' : '#b91c1c';
            testResEl.textContent = msg;
          }
          const badge = document.getElementById('admin-ig-status-badge');
          const badgeText = document.getElementById('admin-ig-status-text');
          const hudOnline = document.getElementById('hud-ig-online');
          const hudSessions = document.getElementById('hud-ig-sessions');
          const summaryEl = document.getElementById('ig-server-summary-msg');
          if (badge) badge.className = 'badge-status ' + (ok ? 'connected' : 'disconnected');
          if (badgeText) badgeText.textContent = ok ? 'Server Online' : 'Perlu Cek Koneksi / API Key';
          if (hudOnline) hudOnline.textContent = ok ? ('Online (HTTP ' + (data.status_code || 200) + ')') : 'Offline / Auth Error';
          if (hudSessions && typeof data.sessions_count === 'number') hudSessions.textContent = data.sessions_count + ' session';
          if (summaryEl) summaryEl.textContent = msg;
          await appSwal().swalAlert?.(ok ? 'success' : 'error', ok ? 'Server Aiograpi Terhubung' : 'Koneksi Aiograpi Gagal', msg);
        } catch (err) {
          if (testResEl) {
            testResEl.style.color = '#b91c1c';
            testResEl.textContent = 'Error: ' + err.message;
          }
          await appSwal().swalAlert?.('error', 'Koneksi Aiograpi Gagal', err.message);
        } finally {
          testBtn.disabled = false;
        }
      });

      const alertsBadge = document.getElementById('alerts-status-badge');
      const alertsLabel = document.getElementById('alerts-status-label');
      const btnStartAlerts = document.getElementById('btn-alerts-start');
      const btnStopAlerts = document.getElementById('btn-alerts-stop');

      btnStartAlerts?.addEventListener('click', async () => {
        const interval = Number(document.getElementById('alerts-check-interval')?.value || 0);
        btnStartAlerts.disabled = true;
        appSwal().swalLoading?.('Mengaktifkan Alert...', 'Menghubungkan webhook alert session.issue ke server Aiograpi...');
        try {
          const res = await fetch(@json(route('admin.instagram.alerts.start')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ check_interval_minutes: interval }),
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            await appSwal().swalAlert?.('error', 'Gagal Mengaktifkan Alert', data?.message || `HTTP ${res.status}`);
            return;
          }
          if (alertsBadge) alertsBadge.className = 'badge-status connected';
          if (alertsLabel) alertsLabel.textContent = 'Aktif (running)';
          btnStartAlerts.textContent = 'Perbarui Alert';
          if (btnStopAlerts) btnStopAlerts.hidden = false;
          await appSwal().swalAlert?.('success', 'Webhook Alert Aktif', data.message);
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Error Jaringan', err.message);
        } finally {
          btnStartAlerts.disabled = false;
        }
      });

      btnStopAlerts?.addEventListener('click', async () => {
        btnStopAlerts.disabled = true;
        appSwal().swalLoading?.('Mematikan Alert...', 'Menghentikan webhook alert Aiograpi...');
        try {
          const res = await fetch(@json(route('admin.instagram.alerts.stop')), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            await appSwal().swalAlert?.('error', 'Gagal Mematikan Alert', data?.message || `HTTP ${res.status}`);
            return;
          }
          if (alertsBadge) alertsBadge.className = 'badge-status offline';
          if (alertsLabel) alertsLabel.textContent = 'Nonaktif (Opt-In)';
          if (btnStartAlerts) btnStartAlerts.textContent = 'Aktifkan Alert';
          btnStopAlerts.hidden = true;
          await appSwal().swalAlert?.('success', 'Webhook Alert Dimatikan', data.message);
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Error Jaringan', err.message);
        } finally {
          btnStopAlerts.disabled = false;
        }
      });
    })();
  </script>
@endsection
