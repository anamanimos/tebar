@extends('layouts.app')

@section('title', 'SSO Damai Jaya — Panel Admin TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Admin</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">SSO Damai Jaya</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">SSO Damai Jaya</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Panel Admin &middot; app.damaijaya.my.id</p>
    </div>
    <a href="{{ route('admin.users.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Users</a>
  </header>
@endsection

@section('content')
  @php
    $ssoConfigured = !empty($ssoSettings['enabled']) && trim((string) ($ssoSettings['app_uuid'] ?? '')) !== '';
  @endphp

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2 4 5v6.09c0 5.05 3.41 9.76 8 10.91 4.59-1.15 8-5.86 8-10.91V5l-8-3z"/><path d="m9 12 2 2 4-4"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Single Sign-On (app.damaijaya.my.id)</h1>
          <span class="role-pill is-admin">Admin</span>
        </div>
        <p class="section-sub">Kelola login karyawan &amp; admin terpusat dari portal Damai Jaya Super App</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span class="badge-status {{ $ssoConfigured ? 'connected' : 'disconnected' }}" id="admin-sso-status-badge">
        <span class="dot"></span>
        <span>{{ $ssoConfigured ? 'SSO Aktif & Siap' : 'Butuh App UUID' }}</span>
      </span>
      <a href="{{ route('admin.users.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Manajemen User</a>
    </div>
  </div>

  <form method="POST" action="{{ route('admin.sso.update') }}" id="admin-sso-form" class="settings-split-grid">
    @csrf

    <aside class="settings-nav-col">
      <div class="card settings-nav-card">
        <div class="bulk-hud-section-title">Panel Admin SSO</div>
        <div class="bulk-hud-metrics" style="margin-top:4px;">
          <div class="bulk-hud-chip {{ ($ssoSettings['enabled'] ?? true) ? 'is-highlight' : '' }}">
            <span class="bulk-hud-label">Tombol Login</span>
            <strong class="bulk-hud-value">{{ ($ssoSettings['enabled'] ?? true) ? 'Ditampilkan' : 'Disembunyikan' }}</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">Mode Aktif</span>
            <strong class="bulk-hud-value">{{ ($ssoSettings['mode'] ?? 'token') === 'oidc' ? 'OAuth2 / OIDC' : 'Custom SSO Token' }}</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">App UUID</span>
            <strong class="bulk-hud-value font-mono" style="font-size:11.5px;">{{ !empty($ssoSettings['app_uuid']) ? \Illuminate\Support\Str::limit($ssoSettings['app_uuid'], 18) : 'Belum diisi' }}</strong>
          </div>
        </div>

        <div class="bulk-hud-divider"></div>
        <div class="bulk-hud-section-title">Callback URL TEBAR</div>
        <div style="display:flex;flex-direction:column;gap:8px;font-size:11.5px;color:var(--muted-text);line-height:1.45;">
          <div>
            <div style="font-weight:600;color:var(--heading);">Custom Token Mode:</div>
            <code class="font-mono" style="word-break:break-all;">{{ $ssoSettings['callback_token_url'] }}</code>
          </div>
          <div>
            <div style="font-weight:600;color:var(--heading);">OIDC / OAuth2 Mode:</div>
            <code class="font-mono" style="word-break:break-all;">{{ $ssoSettings['callback_oidc_url'] }}</code>
          </div>
        </div>
      </div>
    </aside>

    <div class="settings-content-col">
      <section class="card bulk-section" style="display:flex;flex-direction:column;gap:14px;">
        <div class="bulk-step-head" style="margin-bottom:2px;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Konfigurasi Kredensial SSO</h2>
            <p class="section-sub">Daftarkan TEBAR di <code>https://app.damaijaya.my.id/connected_apps</code> lalu masukkan UUID dan Mode di bawah</p>
          </div>
        </div>

        <label class="option-check-row" style="font-size:13px;font-weight:600;color:var(--heading);">
          <input type="checkbox" name="sso_enabled" id="sso-enabled-cb" value="1" {{ ($ssoSettings['enabled'] ?? true) ? 'checked' : '' }} />
          <span>Tampilkan tombol &ldquo;Masuk dengan SSO Damai Jaya&rdquo; di halaman Login</span>
        </label>

        <div class="bulk-two-col">
          <div class="field-group">
            <label for="sso-url">URL Server SSO</label>
            <input type="url" id="sso-url" name="sso_url" class="field-control font-mono" value="{{ old('sso_url', $ssoSettings['url'] ?? 'https://app.damaijaya.my.id') }}" required />
          </div>
          <div class="field-group">
            <label for="sso-mode">Mode Autentikasi SSO</label>
            <select id="sso-mode" name="sso_mode" class="field-control">
              <option value="token" {{ ($ssoSettings['mode'] ?? 'token') === 'token' ? 'selected' : '' }}>Custom SSO Token (/auth/sso_request + /api/auth/verify-sso)</option>
              <option value="oidc" {{ ($ssoSettings['mode'] ?? 'token') === 'oidc' ? 'selected' : '' }}>OAuth2 / OIDC Standard (/oauth/authorize + Client Secret)</option>
            </select>
          </div>
        </div>

        <div class="bulk-two-col">
          <div class="field-group">
            <label for="sso-app-uuid">Client ID / App UUID (dari Connected Apps)</label>
            <input type="text" id="sso-app-uuid" name="sso_app_uuid" class="field-control font-mono" value="{{ old('sso_app_uuid', $ssoSettings['app_uuid'] ?? '') }}" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" />
          </div>
          <div class="field-group">
            <label for="sso-client-secret">Client Secret {{ !empty($ssoSettings['has_client_secret']) ? '('.$ssoSettings['masked_client_secret'].')' : '(Wajib untuk mode OIDC)' }}</label>
            <input type="password" id="sso-client-secret" name="sso_client_secret" class="field-control font-mono" placeholder="{{ !empty($ssoSettings['has_client_secret']) ? 'Kosongkan jika tidak ingin mengubah' : 'sk_... (opsional di Mode Token)' }}" />
            @if (!empty($ssoSettings['has_client_secret']))
              <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
                <input type="checkbox" name="clear_sso_secret" value="1" />
                <span>Hapus Client Secret tersimpan</span>
              </label>
            @endif
          </div>
        </div>

        <div class="field-group">
          <label for="sso-api-key">API Key ERP (X-API-Key — untuk ambil/import user dari app.damaijaya.my.id) {{ !empty($ssoSettings['has_api_key']) ? '('.$ssoSettings['masked_api_key'].')' : '' }}</label>
          <input type="password" id="sso-api-key" name="sso_api_key" class="field-control font-mono" placeholder="{{ !empty($ssoSettings['has_api_key']) ? 'Kosongkan jika tidak ingin mengubah' : 'Buat API Key di app.damaijaya.my.id/api_management (akses Read Users)...' }}" />
          @if (!empty($ssoSettings['has_api_key']))
            <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
              <input type="checkbox" name="clear_sso_api_key" value="1" />
              <span>Hapus API Key ERP tersimpan</span>
            </label>
          @endif
        </div>

        <div class="ai-test-panel" style="gap:8px;">
          <strong style="font-size:12.5px;color:var(--heading);">Uji Koneksi Server app.damaijaya.my.id</strong>
          <div style="font-size:11.5px;color:var(--muted-text);line-height:1.5;">
            Pastikan server TEBAR dapat menjangkau endpoint OIDC &amp; API verifikasi milik <code>app.damaijaya.my.id</code>.
          </div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn-secondary" id="btn-test-sso" style="height:34px;padding:0 13px;font-size:12.5px;">Tes Koneksi Server SSO</button>
            <span id="sso-test-result" style="font-size:11.5px;color:var(--muted-text);"></span>
          </div>
        </div>
      </section>

      <div class="card bulk-wizard-footer">
        <span style="font-size:12.5px;color:var(--muted-text);">Pengaturan berlaku global untuk seluruh user &amp; halaman login.</span>
        <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan Konfigurasi SSO</button>
      </div>
    </div>
  </form>

  <script>
    (function () {
      const form = document.getElementById('admin-sso-form');
      const testBtn = document.getElementById('btn-test-sso');
      const testResEl = document.getElementById('sso-test-result');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const appSwal = () => window.TebarApp || {};

      form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        appSwal().swalLoading?.('Menyimpan Konfigurasi SSO...', 'Menyimpan pengaturan SSO Damai Jaya...');
        try {
          const res = await fetch(form.getAttribute('action'), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: new FormData(form)
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
            await appSwal().swalAlert?.('error', 'Gagal Menyimpan SSO', firstErr || data?.message || `HTTP ${res.status}`);
            return;
          }
          await appSwal().swalAlert?.('success', 'Konfigurasi SSO Tersimpan', data.message);
          window.location.reload();
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Error Jaringan', err.message);
        }
      });

      testBtn?.addEventListener('click', async () => {
        testBtn.disabled = true;
        if (testResEl) {
          testResEl.style.color = 'var(--muted-text)';
          testResEl.textContent = 'Menghubungi server SSO...';
        }
        appSwal().swalLoading?.('Menguji Koneksi SSO', 'Memeriksa endpoint app.damaijaya.my.id...');
        try {
          const res = await fetch(@json(route('admin.sso.test')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              sso_url: document.getElementById('sso-url')?.value || ''
            })
          });
          const data = await res.json().catch(() => ({}));
          const ok = res.ok && data.ok;
          const msg = data.message || (ok ? 'Server SSO aktif.' : 'Gagal menghubungi server SSO.');
          if (testResEl) {
            testResEl.style.color = ok ? '#047857' : '#b91c1c';
            testResEl.textContent = msg;
          }
          await appSwal().swalAlert?.(ok ? 'success' : 'error', ok ? 'Server SSO Terhubung' : 'Koneksi SSO Gagal', msg);
        } catch (err) {
          if (testResEl) {
            testResEl.style.color = '#b91c1c';
            testResEl.textContent = 'Error: ' + err.message;
          }
          await appSwal().swalAlert?.('error', 'Koneksi SSO Gagal', err.message);
        } finally {
          testBtn.disabled = false;
        }
      });
    })();
  </script>
@endsection
