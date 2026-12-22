@extends('layouts.admin')

@section('title', 'ERP Damai Jaya — Panel Admin TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Administrator</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">ERP Damai Jaya</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">ERP Damai Jaya</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Panel Admin &middot; OAuth &amp; API Key</p>
    </div>
    <a href="{{ route('admin.users') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Manajemen User</a>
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
    .admin-sso-card .form-label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      margin-bottom: 6px;
      color: var(--heading);
    }
    .admin-sso-card .form-control {
      width: 100%;
      height: 38px;
      padding: 0 12px;
      border: 1px solid var(--border);
      border-radius: 8px;
      box-sizing: border-box;
      background: #fff;
      color: var(--foreground);
    }
    .admin-sso-card input,
    .admin-sso-card input::placeholder {
      font-family: 'JetBrains Mono', monospace;
      font-size: 13px;
    }
    .admin-sso-card button {
      font-family: inherit;
    }
    @media (max-width: 960px) {
      .settings-split-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>

  @php
    $hasApiKey = ($sso['api_key'] ?? '') !== '';
    $hasClientId = ($sso['client_id'] ?? '') !== '';
  @endphp

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">ERP Damai Jaya</h1>
          <span class="role-pill is-admin">Admin</span>
        </div>
        <p class="section-sub">Atur koneksi OAuth / OIDC dan API Key untuk tarik data user dari ERP Damai Jaya</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span class="badge-status {{ $hasApiKey ? 'connected' : 'disconnected' }}" id="admin-erp-status-badge">
        <span class="dot"></span>
        <span id="admin-erp-status-text">{{ $hasApiKey ? 'API Key Terkonfigurasi' : 'API Key Belum Diisi' }}</span>
      </span>
      <a href="{{ route('admin.users') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Buka Manajemen User</a>
    </div>
  </div>

  @if (session('status'))
    <div class="alert-banner is-success" style="margin-bottom:14px;">{{ session('status') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert-banner is-danger" style="margin-bottom:14px;">{{ $errors->first() }}</div>
  @endif

  <form method="POST" action="{{ route('admin.sso.save') }}" class="settings-split-grid admin-sso-card">
    @csrf

    <aside class="settings-nav-col">
      <div class="card settings-nav-card">
        <div class="bulk-hud-section-title">Status Integrasi ERP</div>
        <div class="bulk-hud-metrics" style="margin-top:4px;">
          <div class="bulk-hud-chip {{ $hasApiKey ? 'is-highlight' : '' }}">
            <span class="bulk-hud-label">API Key Tarik User</span>
            <strong class="bulk-hud-value">{{ $hasApiKey ? 'Tersimpan' : 'Belum Diisi' }}</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">OAuth Client ID</span>
            <strong class="bulk-hud-value">{{ $hasClientId ? 'Tersimpan' : 'Belum Diisi' }}</strong>
          </div>
        </div>
        <div class="bulk-hud-divider"></div>
        <div style="font-size:11.5px;color:var(--muted-text);line-height:1.5;">
          Gunakan tombol <strong>Tes Koneksi ERP</strong> untuk memastikan endpoint <code>/api/v1/users</code> dapat dijangkau.
        </div>
      </div>
    </aside>

    <div class="settings-content-col">
      <section class="card bulk-section" style="display:flex;flex-direction:column;gap:14px;">
        <div>
          <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Konfigurasi SSO &amp; API ERP Damai Jaya</h2>
          <p style="margin:3px 0 0;font-size:12.5px;color:var(--muted-text);">Menggunakan alur Integrasi SSO Step-by-Step (<code>/auth/sso_request?app=UUID</code> &amp; <code>/api/auth/verify-sso</code>) serta API Key untuk menarik daftar user dari ERP Damai Jaya.</p>
        </div>

        <div>
          <label class="form-label" for="erp-base-url">Base URL ERP</label>
          <input id="erp-base-url" type="url" name="base_url" value="{{ $sso['base_url'] }}" required class="form-control" />
        </div>

        <div>
          <label class="form-label" for="erp-api-key">API Key ERP (untuk Tarik Data User)</label>
          <input id="erp-api-key" type="password" name="api_key" placeholder="{{ $hasApiKey ? 'Sudah tersimpan (kosongkan jika tidak diubah)' : 'Masukkan X-API-Key dari ERP Damai Jaya...' }}" class="form-control" />
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
          <div>
            <label class="form-label" for="erp-client-id">UUID Aplikasi / Client ID (SSO)</label>
            <input id="erp-client-id" type="text" name="client_id" value="{{ $sso['client_id'] }}" required class="form-control" />
          </div>
          <div>
            <label class="form-label" for="erp-client-secret">Client Secret</label>
            <input id="erp-client-secret" type="password" name="client_secret" placeholder="Kosongkan jika tidak diubah" class="form-control" />
          </div>
        </div>

        <div>
          <label class="form-label" for="erp-redirect-uri">Redirect URI (Callback)</label>
          <input id="erp-redirect-uri" type="text" value="{{ $sso['redirect_uri'] }}" readonly class="form-control" style="background:var(--surface-subtle,#f8fafc);color:var(--muted-text);" />
        </div>

        <div>
          <div style="font-size:13px;font-weight:700;color:var(--heading);">Uji Koneksi Server ERP</div>
          <p style="margin:2px 0 8px;font-size:12px;color:var(--muted-text);">Pastikan server TEBAR dapat menjangkau endpoint <code>/api/v1/users</code> dengan API Key Anda.</p>
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <button type="button" id="btn-test-erp" class="btn-secondary" style="height:34px;padding:0 14px;font-size:13px;">Tes Koneksi ERP</button>
            <span id="erp-test-result" style="font-size:12.5px;"></span>
          </div>
        </div>
      </section>

      <section class="card bulk-section" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
        <span style="font-size:12.5px;color:var(--muted-text);">Hanya Administrator yang dapat mengakses dan mengubah konfigurasi ERP Damai Jaya.</span>
        <button type="submit" class="btn-primary" style="height:36px;padding:0 16px;">Simpan Konfigurasi</button>
      </section>
    </div>
  </form>

  <script>
    (() => {
      const btn = document.getElementById('btn-test-erp');
      const resultEl = document.getElementById('erp-test-result');
      const baseEl = document.getElementById('erp-base-url');
      const keyEl = document.getElementById('erp-api-key');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

      btn?.addEventListener('click', async () => {
        btn.disabled = true;
        resultEl.textContent = 'Menguji koneksi...';
        resultEl.style.color = '#64748b';
        try {
          const res = await fetch('{{ route('admin.sso.test') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              base_url: baseEl?.value.trim() || '',
              api_key: keyEl?.value.trim() || '',
            }),
          });
          const data = await res.json();
          resultEl.textContent = data.message || (res.ok ? 'Koneksi berhasil.' : 'Koneksi gagal.');
          resultEl.style.color = res.ok && data.ok ? '#15803d' : '#b91c1c';
        } catch {
          resultEl.textContent = 'Gagal menghubungi server.';
          resultEl.style.color = '#b91c1c';
        } finally {
          btn.disabled = false;
        }
      });
    })();
  </script>
@endsection
