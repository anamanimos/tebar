@extends('layouts.app')

@section('title', 'API Keys & Panduan — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">API Keys &amp; Panduan</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">API Keys &amp; Panduan</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">REST API v1 mencakup seluruh fitur TEBAR</p>
    </div>
    <button type="button" class="btn-primary" id="btn-mobile-new-api-key">+ Buat API Key</button>
  </header>
@endsection

@section('content')
  <style>
    .api-tabs {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      margin-bottom: 16px;
      border-bottom: 1px solid var(--border-subtle, #e2e8f0);
      padding-bottom: 10px;
    }
    .api-tab-btn {
      padding: 8px 14px;
      border-radius: 10px;
      border: 1px solid var(--border-subtle, #e2e8f0);
      background: #fff;
      color: var(--muted-text);
      font-size: 13.5px;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 7px;
      font-family: inherit;
      transition: all .15s;
    }
    .api-tab-btn:hover {
      background: #f8fafc;
      color: var(--heading);
    }
    .api-tab-btn.active {
      background: #fff7ed;
      color: #c2410c;
      border-color: #fdba74;
    }
    .api-split {
      display: grid;
      grid-template-columns: 360px 1fr;
      gap: 16px;
      align-items: start;
    }
    .api-method {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 58px;
      padding: 3px 8px;
      border-radius: 6px;
      font-family: 'JetBrains Mono', monospace;
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.3px;
    }
    .api-method-GET { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
    .api-method-POST { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
    .api-method-PATCH { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
    .api-method-DELETE { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
    .api-code {
      font-family: 'JetBrains Mono', monospace;
      font-size: 12px;
      background: #0f172a;
      color: #e2e8f0;
      padding: 12px 14px;
      border-radius: 10px;
      overflow-x: auto;
      line-height: 1.55;
      margin: 0;
    }
    .api-endpoint-card {
      border: 1px solid var(--border-subtle, #e2e8f0);
      border-radius: 10px;
      padding: 12px 14px;
      background: #fff;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .api-scope-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 6px;
      max-height: 230px;
      overflow-y: auto;
      padding: 8px;
      border: 1px solid var(--border-subtle, #e2e8f0);
      border-radius: 10px;
      background: #f8fafc;
    }
    .api-scope-chip {
      display: flex;
      align-items: flex-start;
      gap: 7px;
      padding: 6px 8px;
      border-radius: 8px;
      background: #fff;
      border: 1px solid #e2e8f0;
      font-size: 12px;
      cursor: pointer;
    }
    @media (max-width: 1024px) {
      .api-split { grid-template-columns: 1fr; }
    }
    @media (max-width: 640px) {
      .api-scope-grid { grid-template-columns: 1fr; }
    }
  </style>

  <div class="card" style="padding:18px 20px;margin-bottom:16px;">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;">
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 style="margin:0;font-size:20px;font-weight:800;color:var(--heading);">TEBAR Public API v1</h1>
          <span style="padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#fff7ed;color:#c2410c;border:1px solid #fdba74;">API Key Auth</span>
          <span style="padding:3px 9px;border-radius:999px;font-size:11px;font-weight:600;background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;">{{ count($catalogGroups) }} Modul Terintegrasi</span>
        </div>
        <p style="margin:6px 0 0;font-size:13px;color:var(--muted-text);">
          Akses seluruh fungsi website TEBAR secara programatik (Posts, Bulk AI, Akun IG/WA, Galeri, Ide, Inbox, Agent, Automations, IG DM, Statistik, Logs &amp; Workspace) menggunakan API Key Anda.
        </p>
      </div>
      <div style="display:flex;align-items:center;gap:8px;background:#f8fafc;border:1px solid var(--border-subtle,#e2e8f0);border-radius:10px;padding:8px 12px;">
        <div>
          <div style="font-size:10.5px;font-weight:700;color:var(--muted-text);text-transform:uppercase;">Base URL</div>
          <code style="font-family:'JetBrains Mono',monospace;font-size:12.5px;font-weight:600;color:var(--heading);" id="api-base-url-text">{{ $baseUrl }}</code>
        </div>
        <button type="button" class="btn-secondary" style="padding:6px 10px;font-size:12px;" data-copy-target="api-base-url-text">Salin</button>
      </div>
    </div>
  </div>

  <div class="api-tabs" role="tablist">
    <button type="button" class="api-tab-btn {{ $initialTab === 'keys' ? 'active' : '' }}" data-api-tab="keys">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21 2-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
      <span>Manajemen API Key ({{ count($apiKeys) }})</span>
    </button>
    <button type="button" class="api-tab-btn {{ $initialTab === 'guide' ? 'active' : '' }}" data-api-tab="guide">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
      <span>Panduan &amp; Referensi Endpoint</span>
    </button>
    <button type="button" class="api-tab-btn {{ $initialTab === 'playground' ? 'active' : '' }}" data-api-tab="playground">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="5 3 19 12 5 21 5 3"/></svg>
      <span>Playground Uji Coba</span>
    </button>
  </div>

  <!-- TAB 1: API KEYS MANAGER -->
  <section id="api-panel-keys" style="{{ $initialTab === 'keys' ? '' : 'display:none;' }}">
    <div id="new-key-reveal-banner" class="card" style="display:none;padding:16px 18px;margin-bottom:16px;background:#ecfdf5;border:1px solid #6ee7b7;">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;">
        <div style="flex:1;min-width:260px;">
          <div style="font-size:13.5px;font-weight:800;color:#065f46;margin-bottom:4px;">API Key Baru Berhasil Dibuat — Simpan Sekarang!</div>
          <div style="font-size:12px;color:#047857;margin-bottom:8px;">Demi keamanan, kunci asli ini hanya ditampilkan satu kali dan tidak bisa dilihat lagi setelah halaman dimuat ulang.</div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <code id="revealed-plain-key" style="font-family:'JetBrains Mono',monospace;font-size:13px;font-weight:700;padding:8px 12px;border-radius:8px;background:#fff;border:1px solid #6ee7b7;color:#064e3b;"></code>
            <button type="button" class="btn-primary" style="padding:7px 12px;font-size:12.5px;" data-copy-target="revealed-plain-key">Salin Token</button>
            <button type="button" class="btn-secondary" style="padding:7px 12px;font-size:12.5px;" id="btn-use-revealed-in-playground">Pakai di Playground</button>
          </div>
        </div>
        <button type="button" class="btn-secondary" style="padding:5px 10px;font-size:12px;" id="btn-dismiss-reveal">Tutup</button>
      </div>
    </div>

    <div class="api-split">
      <!-- Create API Key Card -->
      <div class="card" style="padding:18px;">
        <h2 style="margin:0 0 4px;font-size:15.5px;font-weight:700;color:var(--heading);">Buat API Key Baru</h2>
        <p style="margin:0 0 14px;font-size:12px;color:var(--muted-text);">Bungkus akses API berdasarkan user, workspace default, dan scope fitur.</p>

        <form id="form-create-api-key" style="display:flex;flex-direction:column;gap:12px;">
          <div>
            <label for="api-key-name" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:5px;color:var(--heading);">Nama API Key *</label>
            <input type="text" id="api-key-name" name="name" class="form-control" placeholder="cth: n8n Automation, Aplikasi ERP" required maxlength="120" style="width:100%;" />
          </div>

          <div>
            <label for="api-key-workspace" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:5px;color:var(--heading);">Workspace Default (Opsional)</label>
            <select id="api-key-workspace" name="default_workspace_id" class="form-control" style="width:100%;">
              <option value="">Otomatis / Semua workspace yang diizinkan</option>
              @foreach ($workspaces as $ws)
                <option value="{{ $ws['id'] }}" {{ $activeWorkspaceId === $ws['id'] ? 'selected' : '' }}>
                  {{ $ws['name'] }} ({{ $ws['id'] }})
                </option>
              @endforeach
            </select>
            <div style="font-size:11px;color:var(--muted-text);margin-top:4px;">Bisa di-override per request dengan header <code>X-Workspace-Id</code>.</div>
          </div>

          <div>
            <label for="api-key-expiry" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:5px;color:var(--heading);">Masa Berlaku</label>
            <select id="api-key-expiry" name="expires_in_days" class="form-control" style="width:100%;">
              <option value="">Tidak ada batas waktu</option>
              <option value="30">30 Hari</option>
              <option value="90">90 Hari</option>
              <option value="365">1 Tahun (365 Hari)</option>
            </select>
          </div>

          <div>
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:5px;">
              <label style="font-size:12.5px;font-weight:600;color:var(--heading);">Izin Akses (Scopes)</label>
              <label style="display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:600;color:#c2410c;cursor:pointer;">
                <input type="checkbox" id="scope-wildcard-toggle" checked />
                <span>Full Access (*)</span>
              </label>
            </div>
            <div class="api-scope-grid" id="api-scope-list">
              @foreach ($availableScopes as $scopeKey => $scopeMeta)
                @if ($scopeKey !== '*')
                  <label class="api-scope-chip" title="{{ $scopeMeta['description'] }}">
                    <input type="checkbox" name="scopes[]" value="{{ $scopeKey }}" class="scope-item-checkbox" disabled />
                    <div>
                      <div style="font-weight:600;color:var(--heading);">{{ $scopeMeta['label'] }}</div>
                      <div style="font-size:10.5px;color:var(--muted-text);"><code>{{ $scopeKey }}</code></div>
                    </div>
                  </label>
                @endif
              @endforeach
            </div>
          </div>

          <button type="submit" class="btn-primary" id="btn-submit-create-key" style="width:100%;justify-content:center;">
            + Generate API Key
          </button>
        </form>
      </div>

      <!-- List API Keys Card -->
      <div class="card" style="padding:18px;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;flex-wrap:wrap;">
          <div>
            <h2 style="margin:0;font-size:15.5px;font-weight:700;color:var(--heading);">Daftar API Key Anda</h2>
            <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Key terikat pada akun Anda ({{ auth()->user()?->email }}) dengan role {{ strtoupper((string) (auth()->user()?->role ?? 'user')) }}.</p>
          </div>
          <button type="button" class="btn-secondary" style="font-size:12.5px;" data-api-tab="guide">Baca Panduan API &rarr;</button>
        </div>

        <div style="overflow-x:auto;">
          <table style="width:100%;border-collapse:collapse;font-size:13px;" id="api-keys-table">
            <thead>
              <tr style="border-bottom:1px solid var(--border-subtle,#e2e8f0);text-align:left;color:var(--muted-text);font-size:11.5px;">
                <th style="padding:9px 8px;">Nama &amp; Prefix</th>
                <th style="padding:9px 8px;">Scopes</th>
                <th style="padding:9px 8px;">Workspace</th>
                <th style="padding:9px 8px;">Pemakaian Terakhir</th>
                <th style="padding:9px 8px;">Status</th>
                <th style="padding:9px 8px;text-align:right;">Aksi</th>
              </tr>
            </thead>
            <tbody id="api-keys-tbody">
              @forelse ($apiKeys as $k)
                <tr data-key-row-id="{{ $k['id'] }}" style="border-bottom:1px solid #f1f5f9;">
                  <td style="padding:10px 8px;">
                    <div style="font-weight:700;color:var(--heading);">{{ $k['name'] }}</div>
                    <code style="font-family:'JetBrains Mono',monospace;font-size:11.5px;color:var(--muted-text);">{{ $k['token_prefix'] }}••••••••</code>
                    @if (! empty($k['expires_at']))
                      <div style="font-size:11px;color:var(--muted-text);">Exp: {{ $k['expires_at'] }}</div>
                    @endif
                  </td>
                  <td style="padding:10px 8px;">
                    @foreach (($k['scopes'] ?? ['*']) as $sc)
                      <span style="display:inline-block;padding:2px 7px;margin:1px 2px 1px 0;border-radius:999px;font-size:11px;font-weight:600;background:{{ $sc === '*' ? '#fff7ed' : '#f1f5f9' }};color:{{ $sc === '*' ? '#c2410c' : '#334155' }};border:1px solid {{ $sc === '*' ? '#fdba74' : '#e2e8f0' }};">
                        {{ $sc === '*' ? 'Full (*)' : $sc }}
                      </span>
                    @endforeach
                  </td>
                  <td style="padding:10px 8px;font-size:12px;color:var(--muted-text);">
                    {{ $k['default_workspace_id'] ?: 'Semua / Default' }}
                  </td>
                  <td style="padding:10px 8px;font-size:12px;color:var(--muted-text);">
                    @if (! empty($k['last_used_raw']))
                      <div>{{ $k['last_used_at'] }}</div>
                      @if (! empty($k['last_used_ip']))
                        <div style="font-size:11px;">IP: {{ $k['last_used_ip'] }}</div>
                      @endif
                    @else
                      <span>Belum pernah dipakai</span>
                    @endif
                  </td>
                  <td style="padding:10px 8px;">
                    @if ($k['is_expired'])
                      <span style="padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;">Kedaluwarsa</span>
                    @elseif ($k['is_active'])
                      <span style="padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;">Aktif</span>
                    @else
                      <span style="padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;">Nonaktif</span>
                    @endif
                  </td>
                  <td style="padding:10px 8px;text-align:right;white-space:nowrap;">
                    <button type="button" class="btn-secondary btn-toggle-api-key" data-id="{{ $k['id'] }}" data-active="{{ $k['is_active'] ? '1' : '0' }}" data-name="{{ $k['name'] }}" style="padding:5px 9px;font-size:11.5px;">
                      {{ $k['is_active'] ? 'Nonaktifkan' : 'Aktifkan' }}
                    </button>
                    <button type="button" class="btn-secondary btn-delete-api-key" data-id="{{ $k['id'] }}" data-name="{{ $k['name'] }}" style="padding:5px 9px;font-size:11.5px;color:#b91c1c;border-color:#fecaca;margin-left:4px;">
                      Hapus
                    </button>
                  </td>
                </tr>
              @empty
                <tr id="api-keys-empty-row">
                  <td colspan="6" style="padding:26px 12px;text-align:center;color:var(--muted-text);">
                    Belum ada API Key. Buat key baru di sebelah kiri untuk mulai menggunakan API TEBAR.
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>

  <!-- TAB 2: DOCUMENTATION & REFERENCE GUIDE -->
  <section id="api-panel-guide" style="{{ $initialTab === 'guide' ? '' : 'display:none;' }}">
    <div class="card" style="padding:18px 20px;margin-bottom:16px;">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:14px;">
        <div>
          <h2 style="margin:0 0 4px;font-size:16px;font-weight:800;color:var(--heading);">Panduan Autentikasi &amp; Quick Start</h2>
          <p style="margin:0;font-size:12.5px;color:var(--muted-text);">Seluruh endpoint berada di bawah <code>{{ $baseUrl }}</code> dan mendukung CORS lintas domain.</p>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn-secondary snippet-lang-btn active" data-lang="curl" style="padding:6px 10px;font-size:12px;">cURL</button>
          <button type="button" class="btn-secondary snippet-lang-btn" data-lang="js" style="padding:6px 10px;font-size:12px;">JavaScript</button>
          <button type="button" class="btn-secondary snippet-lang-btn" data-lang="python" style="padding:6px 10px;font-size:12px;">Python</button>
          <button type="button" class="btn-secondary snippet-lang-btn" data-lang="php" style="padding:6px 10px;font-size:12px;">PHP Laravel</button>
          <button type="button" class="btn-primary" style="padding:6px 11px;font-size:12px;" data-copy-target="quickstart-code-block">Salin Contoh</button>
        </div>
      </div>

      <pre class="api-code" id="quickstart-code-block"></pre>

      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-top:12px;">
        <div style="padding:10px 12px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;font-size:12px;">
          <div style="font-weight:700;color:var(--heading);margin-bottom:3px;">1. Header Autentikasi</div>
          Gunakan <code>Authorization: Bearer tbr_live_...</code> atau <code>X-API-Key: tbr_live_...</code>.
        </div>
        <div style="padding:10px 12px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;font-size:12px;">
          <div style="font-weight:700;color:var(--heading);margin-bottom:3px;">2. Switch Workspace</div>
          Kirim header <code>X-Workspace-Id: &lt;id&gt;</code> untuk memilih workspace per request (selama user punya akses).
        </div>
        <div style="padding:10px 12px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;font-size:12px;">
          <div style="font-weight:700;color:var(--heading);margin-bottom:3px;">3. Schema JSON Live</div>
          Panggil <code>GET /api/v1/schema</code> untuk mengunduh katalog endpoint terstruktur secara otomatis.
        </div>
      </div>
    </div>

    <!-- Filter & Search Endpoints -->
    <div class="card" style="padding:14px 18px;margin-bottom:16px;">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <input type="search" id="guide-search-input" class="form-control" placeholder="Cari endpoint, path, atau kata kunci fitur (cth: posts, instagram, dm, agent, contacts)..." style="flex:1;min-width:240px;" />
        <select id="guide-module-filter" class="form-control" style="min-width:230px;">
          <option value="all">Semua Modul ({{ count($catalogGroups) }})</option>
          @foreach ($catalogGroups as $grp)
            <option value="{{ $grp['id'] }}">{{ $grp['title'] }}</option>
          @endforeach
        </select>
      </div>
    </div>

    <div id="guide-groups-container" style="display:flex;flex-direction:column;gap:16px;">
      @foreach ($catalogGroups as $grp)
        <div class="card guide-group-card" data-group-id="{{ $grp['id'] }}" style="padding:18px 20px;">
          <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
            <div>
              <h3 style="margin:0;font-size:16px;font-weight:800;color:var(--heading);">{{ $grp['title'] }}</h3>
              <p style="margin:4px 0 0;font-size:12.5px;color:var(--muted-text);">{{ $grp['description'] }}</p>
            </div>
            <span style="padding:3px 9px;border-radius:999px;font-size:11px;font-weight:600;background:#f1f5f9;color:#334155;border:1px solid #e2e8f0;">
              Scope default: <code>{{ $grp['scope'] }}</code>
            </span>
          </div>

          <div style="display:flex;flex-direction:column;gap:10px;">
            @foreach ($grp['endpoints'] as $ep)
              @php
                $epScope = $ep['scope'] ?? $grp['scope'];
                $epSampleJson = $ep['sample_body'] ? json_encode($ep['sample_body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
              @endphp
              <div class="api-endpoint-card guide-endpoint-item"
                data-search="{{ strtolower($ep['method'].' '.$ep['path'].' '.$ep['summary'].' '.$epScope) }}">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-width:0;">
                    <span class="api-method api-method-{{ $ep['method'] }}">{{ $ep['method'] }}</span>
                    <code style="font-family:'JetBrains Mono',monospace;font-size:13px;font-weight:700;color:var(--heading);word-break:break-all;">{{ $ep['path'] }}</code>
                    <span style="font-size:11px;padding:2px 7px;border-radius:999px;background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;">scope: {{ $epScope }}</span>
                  </div>
                  <div style="display:flex;gap:6px;flex-shrink:0;">
                    <button type="button" class="btn-secondary btn-copy-curl"
                      data-method="{{ $ep['method'] }}"
                      data-path="{{ $ep['path'] }}"
                      data-body="{{ $epSampleJson }}"
                      style="padding:4px 9px;font-size:11.5px;">Copy cURL</button>
                    <button type="button" class="btn-primary btn-try-playground"
                      data-method="{{ $ep['method'] }}"
                      data-path="{{ $ep['path'] }}"
                      data-body="{{ $epSampleJson }}"
                      style="padding:4px 9px;font-size:11.5px;">Uji Coba</button>
                  </div>
                </div>
                <div style="font-size:12.5px;color:var(--foreground);">{{ $ep['summary'] }}</div>
                @if (! empty($ep['params']))
                  <div style="font-size:11.5px;color:var(--muted-text);display:flex;gap:6px;flex-wrap:wrap;">
                    <strong>Parameter:</strong>
                    @foreach ($ep['params'] as $pKey => $pDesc)
                      <span style="background:#f8fafc;border:1px solid #e2e8f0;padding:1px 7px;border-radius:6px;">
                        <code>{{ $pKey }}</code>: {{ $pDesc }}
                      </span>
                    @endforeach
                  </div>
                @endif
                @if ($epSampleJson !== '')
                  <pre class="api-code" style="font-size:11.5px;padding:8px 10px;">{{ $epSampleJson }}</pre>
                @endif
              </div>
            @endforeach
          </div>
        </div>
      @endforeach
    </div>
  </section>

  <!-- TAB 3: LIVE PLAYGROUND -->
  <section id="api-panel-playground" style="{{ $initialTab === 'playground' ? '' : 'display:none;' }}">
    <div class="api-split">
      <div class="card" style="padding:18px;display:flex;flex-direction:column;gap:12px;">
        <h2 style="margin:0;font-size:15.5px;font-weight:700;color:var(--heading);">Request Tester</h2>
        <div>
          <label for="pg-api-key" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">API Key (`Bearer`) *</label>
          <input type="text" id="pg-api-key" class="form-control" placeholder="Tempel key tbr_live_... Anda di sini" style="width:100%;font-family:'JetBrains Mono',monospace;font-size:12px;" />
        </div>

        <div>
          <label for="pg-workspace-id" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Header `X-Workspace-Id` (Opsional)</label>
          <select id="pg-workspace-id" class="form-control" style="width:100%;">
            <option value="">Ikuti default API Key</option>
            @foreach ($workspaces as $ws)
              <option value="{{ $ws['id'] }}" {{ $activeWorkspaceId === $ws['id'] ? 'selected' : '' }}>{{ $ws['name'] }} ({{ $ws['id'] }})</option>
            @endforeach
          </select>
        </div>

        <div style="display:grid;grid-template-columns:110px 1fr;gap:8px;">
          <div>
            <label for="pg-method" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Method</label>
            <select id="pg-method" class="form-control" style="width:100%;">
              <option value="GET">GET</option>
              <option value="POST">POST</option>
              <option value="PATCH">PATCH</option>
              <option value="DELETE">DELETE</option>
            </select>
          </div>
          <div>
            <label for="pg-path" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Endpoint Path</label>
            <input type="text" id="pg-path" class="form-control" value="/api/v1/me" style="width:100%;font-family:'JetBrains Mono',monospace;font-size:12px;" />
          </div>
        </div>

        <div>
          <label for="pg-body" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">JSON Body (untuk POST / PATCH / DELETE)</label>
          <textarea id="pg-body" rows="6" class="form-control" style="width:100%;font-family:'JetBrains Mono',monospace;font-size:12px;" placeholder='{"name": "Contoh"}'></textarea>
        </div>

        <button type="button" id="btn-pg-send" class="btn-primary" style="width:100%;justify-content:center;">Kirim Request ke API</button>
      </div>

      <div class="card" style="padding:18px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
          <h2 style="margin:0;font-size:15.5px;font-weight:700;color:var(--heading);">Response Output</h2>
          <span id="pg-status-badge" style="padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700;background:#f1f5f9;color:#475569;">Siap</span>
        </div>
        <pre class="api-code" id="pg-response-output" style="min-height:320px;max-height:580px;overflow:auto;">// Klik "Kirim Request ke API" untuk melihat hasil JSON di sini.</pre>
      </div>
    </div>
  </section>

  <script>
    (function () {
      const BASE_URL = @json($baseUrl);
      const ORIGIN_URL = @json(url('/'));
      const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const SWAL_CLASSES = {
        popup: 'tebar-swal-popup',
        title: 'tebar-swal-title',
        htmlContainer: 'tebar-swal-html',
        actions: 'tebar-swal-actions',
        confirmButton: 'btn-primary',
        cancelButton: 'btn-secondary'
      };

      let lastRevealedKey = '';

      function switchTab(tab) {
        document.querySelectorAll('[data-api-tab].api-tab-btn').forEach((btn) => {
          btn.classList.toggle('active', btn.dataset.apiTab === tab);
        });
        ['keys', 'guide', 'playground'].forEach((name) => {
          const panel = document.getElementById('api-panel-' + name);
          if (panel) panel.style.display = (name === tab) ? '' : 'none';
        });
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab);
        window.history.replaceState({}, '', url.toString());
      }

      document.querySelectorAll('[data-api-tab]').forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.apiTab));
      });

      document.getElementById('btn-mobile-new-api-key')?.addEventListener('click', () => {
        switchTab('keys');
        document.getElementById('api-key-name')?.focus();
      });

      // Copy helpers
      async function copyText(text, btn) {
        try {
          await navigator.clipboard.writeText(text);
          if (btn) {
            const orig = btn.textContent;
            btn.textContent = 'Tersalin!';
            setTimeout(() => { btn.textContent = orig; }, 1400);
          }
        } catch (e) {
          window.Swal?.fire({
            icon: 'info',
            title: 'Salin Teks',
            text: text,
            buttonsStyling: false,
            customClass: SWAL_CLASSES
          });
        }
      }

      document.querySelectorAll('[data-copy-target]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const el = document.getElementById(btn.dataset.copyTarget);
          if (el) copyText(el.textContent.trim(), btn);
        });
      });

      // Wildcard vs granular scopes toggle
      const wildcardToggle = document.getElementById('scope-wildcard-toggle');
      const scopeCheckboxes = document.querySelectorAll('.scope-item-checkbox');
      function syncScopeCheckboxes() {
        const isAll = !!wildcardToggle?.checked;
        scopeCheckboxes.forEach((cb) => {
          cb.disabled = isAll;
          if (isAll) cb.checked = false;
        });
      }
      wildcardToggle?.addEventListener('change', syncScopeCheckboxes);
      syncScopeCheckboxes();

      // Create API Key
      const createForm = document.getElementById('form-create-api-key');
      createForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('btn-submit-create-key');
        const name = document.getElementById('api-key-name')?.value?.trim() || '';
        const defaultWs = document.getElementById('api-key-workspace')?.value || '';
        const expiry = document.getElementById('api-key-expiry')?.value || '';
        let scopes = ['*'];
        if (!wildcardToggle?.checked) {
          scopes = Array.from(scopeCheckboxes).filter((cb) => cb.checked).map((cb) => cb.value);
          if (scopes.length === 0) {
            window.Swal?.fire({
              icon: 'warning',
              title: 'Pilih Scope',
              text: 'Aktifkan Full Access (*) atau centang minimal satu scope modul.',
              buttonsStyling: false,
              customClass: SWAL_CLASSES
            });
            return;
          }
        }

        if (btn) {
          btn.disabled = true;
          btn.textContent = 'Membuat...';
        }

        try {
          const res = await fetch(@json(route('profile.api.keys.store')), {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({
              name,
              default_workspace_id: defaultWs || null,
              expires_in_days: expiry ? parseInt(expiry, 10) : null,
              scopes,
            }),
          });
          const data = await res.json();
          if (!res.ok || !data.ok) {
            throw new Error(data.message || 'Gagal membuat API Key.');
          }

          lastRevealedKey = data.plain_key;
          const revealBox = document.getElementById('new-key-reveal-banner');
          const revealCode = document.getElementById('revealed-plain-key');
          if (revealBox && revealCode) {
            revealCode.textContent = data.plain_key;
            revealBox.style.display = '';
          }
          const pgKeyInput = document.getElementById('pg-api-key');
          if (pgKeyInput && !pgKeyInput.value.trim()) {
            pgKeyInput.value = data.plain_key;
          }

          appendKeyRow(data.api_key);
          createForm.reset();
          if (wildcardToggle) wildcardToggle.checked = true;
          syncScopeCheckboxes();
        } catch (err) {
          window.Swal?.fire({
            icon: 'error',
            title: 'Gagal',
            text: err?.message || 'Terjadi kesalahan.',
            buttonsStyling: false,
            customClass: SWAL_CLASSES
          });
        } finally {
          if (btn) {
            btn.disabled = false;
            btn.textContent = '+ Generate API Key';
          }
        }
      });

      function appendKeyRow(k) {
        const tbody = document.getElementById('api-keys-tbody');
        document.getElementById('api-keys-empty-row')?.remove();
        if (!tbody || !k) return;

        const scopesHtml = (k.scopes || ['*']).map((sc) => {
          const isAll = sc === '*';
          return `<span style="display:inline-block;padding:2px 7px;margin:1px 2px 1px 0;border-radius:999px;font-size:11px;font-weight:600;background:${isAll ? '#fff7ed' : '#f1f5f9'};color:${isAll ? '#c2410c' : '#334155'};border:1px solid ${isAll ? '#fdba74' : '#e2e8f0'};">${isAll ? 'Full (*)' : escapeHtml(sc)}</span>`;
        }).join('');

        const tr = document.createElement('tr');
        tr.dataset.keyRowId = k.id;
        tr.style.borderBottom = '1px solid #f1f5f9';
        tr.innerHTML = `
          <td style="padding:10px 8px;">
            <div style="font-weight:700;color:var(--heading);">${escapeHtml(k.name)}</div>
            <code style="font-family:'JetBrains Mono',monospace;font-size:11.5px;color:var(--muted-text);">${escapeHtml(k.token_prefix)}••••••••</code>
            ${k.expires_at ? `<div style="font-size:11px;color:var(--muted-text);">Exp: ${escapeHtml(k.expires_at)}</div>` : ''}
          </td>
          <td style="padding:10px 8px;">${scopesHtml}</td>
          <td style="padding:10px 8px;font-size:12px;color:var(--muted-text);">${escapeHtml(k.default_workspace_id || 'Semua / Default')}</td>
          <td style="padding:10px 8px;font-size:12px;color:var(--muted-text);">Baru dibuat</td>
          <td style="padding:10px 8px;">
            <span style="padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;">Aktif</span>
          </td>
          <td style="padding:10px 8px;text-align:right;white-space:nowrap;">
            <button type="button" class="btn-secondary btn-toggle-api-key" data-id="${k.id}" data-active="1" data-name="${escapeHtml(k.name)}" style="padding:5px 9px;font-size:11.5px;">Nonaktifkan</button>
            <button type="button" class="btn-secondary btn-delete-api-key" data-id="${k.id}" data-name="${escapeHtml(k.name)}" style="padding:5px 9px;font-size:11.5px;color:#b91c1c;border-color:#fecaca;margin-left:4px;">Hapus</button>
          </td>
        `;
        tbody.prepend(tr);
      }

      function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, (m) => ({
          '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));
      }

      document.getElementById('btn-dismiss-reveal')?.addEventListener('click', () => {
        const box = document.getElementById('new-key-reveal-banner');
        if (box) box.style.display = 'none';
      });

      document.getElementById('btn-use-revealed-in-playground')?.addEventListener('click', () => {
        const pgKeyInput = document.getElementById('pg-api-key');
        if (pgKeyInput && lastRevealedKey) pgKeyInput.value = lastRevealedKey;
        switchTab('playground');
      });

      // Toggle & Delete handlers via event delegation (SweetAlert2)
      document.getElementById('api-keys-tbody')?.addEventListener('click', async (e) => {
        const toggleBtn = e.target.closest('.btn-toggle-api-key');
        if (toggleBtn) {
          const id = toggleBtn.dataset.id;
          const currentlyActive = toggleBtn.dataset.active === '1';
          const confirmRes = await window.Swal.fire({
            icon: 'question',
            title: currentlyActive ? 'Nonaktifkan API Key?' : 'Aktifkan API Key?',
            text: `Key "${toggleBtn.dataset.name}" akan ${currentlyActive ? 'berhenti menerima request' : 'diaktifkan kembali'}.`,
            showCancelButton: true,
            confirmButtonText: currentlyActive ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: SWAL_CLASSES,
          });
          if (!confirmRes.isConfirmed) return;

          const res = await fetch(`${ORIGIN_URL}/profile/api/keys/${id}/toggle`, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
          });
          const data = await res.json();
          if (res.ok && data.ok) {
            window.location.reload();
          } else {
            window.Swal.fire({ icon: 'error', title: 'Gagal', text: data.message || 'Gagal memperbarui status.', buttonsStyling: false, customClass: SWAL_CLASSES });
          }
          return;
        }

        const delBtn = e.target.closest('.btn-delete-api-key');
        if (delBtn) {
          const id = delBtn.dataset.id;
          const confirmRes = await window.Swal.fire({
            icon: 'warning',
            title: 'Hapus API Key Permanen?',
            text: `Integrasi yang memakai "${delBtn.dataset.name}" akan langsung terputus.`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: SWAL_CLASSES,
          });
          if (!confirmRes.isConfirmed) return;

          const res = await fetch(`${ORIGIN_URL}/profile/api/keys/${id}`, {
            method: 'DELETE',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
          });
          const data = await res.json();
          if (res.ok && data.ok) {
            document.querySelector(`[data-key-row-id="${id}"]`)?.remove();
          } else {
            window.Swal.fire({ icon: 'error', title: 'Gagal', text: data.message || 'Gagal menghapus key.', buttonsStyling: false, customClass: SWAL_CLASSES });
          }
        }
      });

      // Quickstart snippets
      const snippets = {
        curl: `curl -sS -X GET "${BASE_URL}/accounts" \\\n  -H "Authorization: Bearer tbr_live_GANTI_DENGAN_KEY_ANDA" \\\n  -H "X-Workspace-Id: ${@json($activeWorkspaceId ?: 'opsional-workspace-id')}"`,
        js: `const res = await fetch("${BASE_URL}/posts", {\n  method: "POST",\n  headers: {\n    "Authorization": "Bearer tbr_live_GANTI_DENGAN_KEY_ANDA",\n    "Content-Type": "application/json",\n    "X-Workspace-Id": ${@json($activeWorkspaceId ?: 'opsional-workspace-id')}\n  },\n  body: JSON.stringify({\n    mode: "now",\n    content: "Posting otomatis dari API TEBAR!",\n    accounts: ["ID_AKUN_TARGET"]\n  })\n});\nconst data = await res.json();`,
        python: `import requests\n\nres = requests.get(\n    "${BASE_URL}/accounts",\n    headers={\n        "X-API-Key": "tbr_live_GANTI_DENGAN_KEY_ANDA",\n        "X-Workspace-Id": ${@json($activeWorkspaceId ?: 'opsional-workspace-id')},\n    },\n    timeout=30,\n)\nprint(res.json())`,
        php: `use Illuminate\\Support\\Facades\\Http;\n\n$response = Http::withToken('tbr_live_GANTI_DENGAN_KEY_ANDA')\n    ->withHeaders(['X-Workspace-Id' => ${@json($activeWorkspaceId ?: 'opsional-workspace-id')}])\n    ->get('${BASE_URL}/accounts')\n    ->json();`
      };

      const quickBlock = document.getElementById('quickstart-code-block');
      function setSnippet(lang) {
        if (quickBlock) quickBlock.textContent = snippets[lang] || snippets.curl;
        document.querySelectorAll('.snippet-lang-btn').forEach((b) => {
          b.classList.toggle('btn-primary', b.dataset.lang === lang);
          b.classList.toggle('btn-secondary', b.dataset.lang !== lang);
        });
      }
      document.querySelectorAll('.snippet-lang-btn').forEach((b) => {
        b.addEventListener('click', () => setSnippet(b.dataset.lang));
      });
      setSnippet('curl');

      // Guide filter & search
      const searchInput = document.getElementById('guide-search-input');
      const modSelect = document.getElementById('guide-module-filter');
      function filterGuide() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const mod = modSelect?.value || 'all';
        document.querySelectorAll('.guide-group-card').forEach((card) => {
          const matchMod = mod === 'all' || card.dataset.groupId === mod;
          if (!matchMod) {
            card.style.display = 'none';
            return;
          }
          let visibleCount = 0;
          card.querySelectorAll('.guide-endpoint-item').forEach((item) => {
            const ok = !q || (item.dataset.search || '').includes(q);
            item.style.display = ok ? 'flex' : 'none';
            if (ok) visibleCount++;
          });
          card.style.display = visibleCount > 0 ? '' : 'none';
        });
      }
      searchInput?.addEventListener('input', filterGuide);
      modSelect?.addEventListener('change', filterGuide);

      // Copy cURL & Try in Playground
      document.querySelectorAll('.btn-copy-curl').forEach((btn) => {
        btn.addEventListener('click', () => {
          const method = btn.dataset.method || 'GET';
          const path = btn.dataset.path || '/api/v1/me';
          const body = btn.dataset.body || '';
          const keyHint = lastRevealedKey || 'tbr_live_KEY_ANDA';
          let cmd = `curl -sS -X ${method} "${ORIGIN_URL}${path}" \\\n  -H "Authorization: Bearer ${keyHint}"`;
          if (body) {
            cmd += ` \\\n  -H "Content-Type: application/json" \\\n  -d '${body.replace(/'/g, "\\'")}'`;
          }
          copyText(cmd, btn);
        });
      });

      document.querySelectorAll('.btn-try-playground').forEach((btn) => {
        btn.addEventListener('click', () => {
          document.getElementById('pg-method').value = btn.dataset.method || 'GET';
          document.getElementById('pg-path').value = btn.dataset.path || '/api/v1/me';
          document.getElementById('pg-body').value = btn.dataset.body || '';
          if (lastRevealedKey && !document.getElementById('pg-api-key').value.trim()) {
            document.getElementById('pg-api-key').value = lastRevealedKey;
          }
          switchTab('playground');
        });
      });

      // Playground runner
      document.getElementById('btn-pg-send')?.addEventListener('click', async () => {
        const key = document.getElementById('pg-api-key')?.value?.trim() || '';
        const ws = document.getElementById('pg-workspace-id')?.value?.trim() || '';
        const method = document.getElementById('pg-method')?.value || 'GET';
        let path = document.getElementById('pg-path')?.value?.trim() || '/api/v1/me';
        const rawBody = document.getElementById('pg-body')?.value?.trim() || '';
        const outEl = document.getElementById('pg-response-output');
        const statusEl = document.getElementById('pg-status-badge');

        if (!key) {
          window.Swal?.fire({
            icon: 'warning',
            title: 'API Key Kosong',
            text: 'Masukkan API Key Anda terlebih dahulu.',
            buttonsStyling: false,
            customClass: SWAL_CLASSES
          });
          return;
        }

        if (!path.startsWith('/')) path = '/' + path;
        const headers = {
          'Authorization': 'Bearer ' + key,
          'Accept': 'application/json',
        };
        if (ws) headers['X-Workspace-Id'] = ws;

        const opts = { method, headers };
        if (method !== 'GET' && rawBody !== '') {
          headers['Content-Type'] = 'application/json';
          opts.body = rawBody;
        }

        if (statusEl) {
          statusEl.textContent = 'Mengirim...';
          statusEl.style.background = '#fffbeb';
          statusEl.style.color = '#b45309';
        }

        try {
          const res = await fetch(ORIGIN_URL + path, opts);
          const text = await res.text();
          let formatted = text;
          try {
            formatted = JSON.stringify(JSON.parse(text), null, 2);
          } catch {}

          if (outEl) outEl.textContent = formatted;
          if (statusEl) {
            statusEl.textContent = `HTTP ${res.status}`;
            statusEl.style.background = res.ok ? '#ecfdf5' : '#fef2f2';
            statusEl.style.color = res.ok ? '#047857' : '#b91c1c';
          }
        } catch (err) {
          if (outEl) outEl.textContent = String(err);
          if (statusEl) {
            statusEl.textContent = 'Network Error';
            statusEl.style.background = '#fef2f2';
            statusEl.style.color = '#b91c1c';
          }
        }
      });
    })();
  </script>
@endsection
