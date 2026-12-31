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
    }
    .api-tab-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      height: 38px;
      padding: 0 14px;
      border-radius: 9px;
      border: 1px solid var(--border);
      background: var(--surface);
      color: var(--muted-text);
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      font-family: inherit;
      transition: background-color 140ms ease, color 140ms ease, border-color 140ms ease;
    }
    .api-tab-btn:hover {
      background: var(--surface-subtle);
      color: var(--heading);
    }
    .api-tab-btn.active {
      background: #eff6ff;
      color: #1d4ed8;
      border-color: #bfdbfe;
    }
    .api-split {
      display: grid;
      grid-template-columns: minmax(340px, 390px) minmax(0, 1fr);
      gap: 16px;
      align-items: start;
    }
    .api-card-body {
      padding: 18px 20px;
      display: flex;
      flex-direction: column;
      gap: 14px;
    }
    .api-field-hint {
      font-size: 11.5px;
      color: var(--muted-text);
      line-height: 1.45;
    }
    .api-access-toggle-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 10px 12px;
      border-radius: 8px;
      border: 1px solid var(--border);
      background: var(--surface-subtle);
    }
    .tebar-switch-wrap {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      cursor: pointer;
      user-select: none;
    }
    .tebar-switch-wrap input {
      position: absolute;
      opacity: 0;
      width: 0;
      height: 0;
    }
    .tebar-switch-track {
      position: relative;
      width: 34px;
      height: 20px;
      border-radius: 9999px;
      background: #cbd5e1;
      transition: background-color 160ms ease;
      flex-shrink: 0;
    }
    .tebar-switch-track::after {
      content: "";
      position: absolute;
      top: 2px;
      left: 2px;
      width: 16px;
      height: 16px;
      border-radius: 50%;
      background: #ffffff;
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.25);
      transition: transform 160ms ease;
    }
    .tebar-switch-wrap input:checked + .tebar-switch-track {
      background: var(--primary);
    }
    .tebar-switch-wrap input:checked + .tebar-switch-track::after {
      transform: translateX(14px);
    }
    .api-scope-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 6px;
      max-height: 260px;
      overflow-y: auto;
      padding: 8px;
      border: 1px solid var(--border);
      border-radius: 8px;
      background: var(--surface-subtle);
      margin-top: 8px;
    }
    .api-scope-chip {
      display: flex;
      align-items: flex-start;
      gap: 9px;
      padding: 8px 10px;
      border-radius: 8px;
      background: var(--surface);
      border: 1px solid var(--border);
      font-size: 12.5px;
      cursor: pointer;
      transition: border-color 120ms ease, background-color 120ms ease;
    }
    .api-scope-chip:hover {
      border-color: #93c5fd;
    }
    .api-scope-chip input[type="checkbox"] {
      margin-top: 2px;
      accent-color: var(--primary);
      flex-shrink: 0;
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
      border-radius: 8px;
      overflow-x: auto;
      line-height: 1.55;
      margin: 0;
    }
    .api-endpoint-card {
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 12px 14px;
      background: var(--surface);
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .api-baseurl-pill {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      background: var(--surface-subtle);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 5px 8px 5px 12px;
    }
    .field-control-textarea {
      height: auto;
      min-height: 132px;
      padding: 10px 12px;
      resize: vertical;
      line-height: 1.5;
    }
    @media (max-width: 1024px) {
      .api-split { grid-template-columns: 1fr; }
    }
  </style>

  <!-- Standard TEBAR Page Section Header -->
  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21 2-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">TEBAR Public API v1</h1>
        <p class="section-sub">Akses seluruh fungsi website secara programatik (Posts, Bulk AI, Akun IG/WA, Galeri, Ide, Inbox, Agent, Automations, Statistik &amp; Workspace).</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span class="badge-status connected">
        <span class="dot"></span>
        <span>{{ count($catalogGroups) }} Modul Siap</span>
      </span>
      <div class="api-baseurl-pill">
        <span style="font-size:11px;font-weight:700;color:var(--muted-text);text-transform:uppercase;">Base URL</span>
        <code style="font-family:'JetBrains Mono',monospace;font-size:12px;font-weight:600;color:var(--heading);" id="api-base-url-text">{{ $baseUrl }}</code>
        <button type="button" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;" data-copy-target="api-base-url-text">Salin</button>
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
    <div id="new-key-reveal-banner" class="card" style="display:none;margin-bottom:16px;background:#f0fdf4;border-color:#86efac;">
      <div class="card-header" style="align-items:flex-start;">
        <div style="flex:1;min-width:260px;">
          <div style="font-size:14px;font-weight:700;color:#14532d;margin-bottom:4px;">API Key Baru Berhasil Dibuat — Simpan Sekarang!</div>
          <div style="font-size:12px;color:#166534;margin-bottom:10px;">Token asli hanya ditampilkan satu kali demi keamanan dan tidak dapat dilihat lagi setelah halaman dimuat ulang.</div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <code id="revealed-plain-key" style="font-family:'JetBrains Mono',monospace;font-size:13px;font-weight:700;padding:8px 12px;border-radius:8px;background:#fff;border:1px solid #86efac;color:#14532d;"></code>
            <button type="button" class="btn-primary" data-copy-target="revealed-plain-key">Salin Token</button>
            <button type="button" class="btn-secondary" id="btn-use-revealed-in-playground">Pakai di Playground</button>
          </div>
        </div>
        <button type="button" class="btn-secondary" id="btn-dismiss-reveal">Tutup</button>
      </div>
    </div>

    <div class="api-split">
      <!-- Create API Key Card (Standardized) -->
      <div class="card">
        <div class="card-header" style="border-bottom:1px solid var(--border);">
          <div>
            <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Buat API Key Baru</h2>
            <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Atur nama key, workspace default, masa berlaku, dan scope izin akses.</p>
          </div>
        </div>

        <form id="form-create-api-key" class="api-card-body">
          <div class="field-group">
            <label for="api-key-name">Nama API Key <span style="color:#dc2626;">*</span></label>
            <input type="text" id="api-key-name" name="name" class="field-control" placeholder="cth: n8n Automation, Aplikasi ERP" required maxlength="120" />
          </div>

          <div class="field-group">
            <label for="api-key-workspace">Workspace Default <span style="font-weight:500;color:var(--muted-text);">(Opsional)</span></label>
            <select id="api-key-workspace" name="default_workspace_id" class="field-control">
              <option value="">Otomatis / Semua workspace yang diizinkan</option>
              @foreach ($workspaces as $ws)
                <option value="{{ $ws['id'] }}" {{ $activeWorkspaceId === $ws['id'] ? 'selected' : '' }}>
                  {{ $ws['name'] }}
                </option>
              @endforeach
            </select>
            <div class="api-field-hint">Bisa diganti per request dengan header <code>X-Workspace-Id</code>.</div>
          </div>

          <div class="field-group">
            <label for="api-key-expiry">Masa Berlaku</label>
            <select id="api-key-expiry" name="expires_in_days" class="field-control">
              <option value="">Tanpa batas waktu (Aktif selamanya)</option>
              <option value="30">30 Hari</option>
              <option value="90">90 Hari</option>
              <option value="365">1 Tahun (365 Hari)</option>
            </select>
          </div>

          <div class="field-group">
            <label>Izin Akses (Scopes)</label>
            <div class="api-access-toggle-row">
              <div>
                <div style="font-size:13px;font-weight:600;color:var(--heading);">Full Access (<code>*</code>)</div>
                <div class="api-field-hint">Izinkan semua modul sesuai hak akses akun.</div>
              </div>
              <label class="tebar-switch-wrap" title="Aktifkan Full Access atau matikan untuk memilih modul tertentu">
                <input type="checkbox" id="scope-wildcard-toggle" checked />
                <span class="tebar-switch-track"></span>
              </label>
            </div>

            <div class="api-scope-grid" id="api-scope-list" style="display:none;">
              @foreach ($availableScopes as $scopeKey => $scopeMeta)
                @if ($scopeKey !== '*')
                  <label class="api-scope-chip" title="{{ $scopeMeta['description'] }}">
                    <input type="checkbox" name="scopes[]" value="{{ $scopeKey }}" class="scope-item-checkbox" disabled />
                    <div style="min-width:0;">
                      <div style="font-weight:600;color:var(--heading);line-height:1.3;">{{ $scopeMeta['label'] }}</div>
                      <div style="font-size:11px;color:var(--muted-text);margin-top:2px;">
                        <code>{{ $scopeKey }}</code> — {{ $scopeMeta['description'] }}
                      </div>
                    </div>
                  </label>
                @endif
              @endforeach
            </div>
          </div>

          <button type="submit" class="btn-primary" id="btn-submit-create-key" style="width:100%;height:40px;">
            + Generate API Key
          </button>
        </form>
      </div>

      <!-- List API Keys Card -->
      <div class="card">
        <div class="card-header">
          <div>
            <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Daftar API Key Anda</h2>
            <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Terikat pada akun <strong>{{ auth()->user()?->email }}</strong> ({{ strtoupper((string) (auth()->user()?->role ?? 'user')) }}).</p>
          </div>
          <button type="button" class="btn-secondary" data-api-tab="guide">Baca Panduan API &rarr;</button>
        </div>

        <div class="table-wrap">
          <table class="hidro-table" id="api-keys-table" style="min-width:640px;">
            <thead>
              <tr>
                <th>NAMA &amp; PREFIX</th>
                <th>SCOPES</th>
                <th>WORKSPACE DEFAULT</th>
                <th>PEMAKAIAN TERAKHIR</th>
                <th>STATUS</th>
                <th style="text-align:right;">AKSI</th>
              </tr>
            </thead>
            <tbody id="api-keys-tbody">
              @forelse ($apiKeys as $k)
                @php
                  $wsMatch = collect($workspaces)->firstWhere('id', $k['default_workspace_id']);
                  $wsDisplay = $wsMatch['name'] ?? ($k['default_workspace_id'] ?: 'Semua / Default');
                @endphp
                <tr data-key-row-id="{{ $k['id'] }}">
                  <td style="padding:12px 18px;">
                    <div style="font-weight:700;color:var(--heading);font-size:13px;">{{ $k['name'] }}</div>
                    <code style="font-family:'JetBrains Mono',monospace;font-size:11.5px;color:var(--muted-text);">{{ $k['token_prefix'] }}••••••••</code>
                    @if (! empty($k['expires_at']))
                      <div style="font-size:11px;color:var(--muted-text);margin-top:2px;">Exp: {{ $k['expires_at'] }}</div>
                    @endif
                  </td>
                  <td style="padding:12px 18px;">
                    @foreach (($k['scopes'] ?? ['*']) as $sc)
                      <span class="badge-type" style="display:inline-block;margin:2px 3px 2px 0;{{ $sc === '*' ? 'background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;' : '' }}">
                        {{ $sc === '*' ? 'Full (*)' : $sc }}
                      </span>
                    @endforeach
                  </td>
                  <td style="padding:12px 18px;font-size:12.5px;color:var(--body);">
                    {{ $wsDisplay }}
                  </td>
                  <td style="padding:12px 18px;font-size:12px;color:var(--muted-text);">
                    @if (! empty($k['last_used_raw']))
                      <div>{{ $k['last_used_at'] }}</div>
                      @if (! empty($k['last_used_ip']))
                        <div style="font-size:11px;">IP: {{ $k['last_used_ip'] }}</div>
                      @endif
                    @else
                      <span>Belum pernah dipakai</span>
                    @endif
                  </td>
                  <td style="padding:12px 18px;">
                    @if ($k['is_expired'])
                      <span class="badge-status" style="background:#fef2f2;color:#b91c1c;border-color:#fecaca;">
                        <span class="dot" style="background:#ef4444;"></span>
                        <span>Kedaluwarsa</span>
                      </span>
                    @elseif ($k['is_active'])
                      <span class="badge-status connected">
                        <span class="dot"></span>
                        <span>Aktif</span>
                      </span>
                    @else
                      <span class="badge-status">
                        <span class="dot"></span>
                        <span>Nonaktif</span>
                      </span>
                    @endif
                  </td>
                  <td style="padding:12px 18px;text-align:right;white-space:nowrap;">
                    <button type="button" class="btn-secondary btn-toggle-api-key" data-id="{{ $k['id'] }}" data-active="{{ $k['is_active'] ? '1' : '0' }}" data-name="{{ $k['name'] }}" style="height:30px;padding:0 10px;font-size:12px;">
                      {{ $k['is_active'] ? 'Nonaktifkan' : 'Aktifkan' }}
                    </button>
                    <button type="button" class="btn-secondary btn-delete-api-key" data-id="{{ $k['id'] }}" data-name="{{ $k['name'] }}" style="height:30px;padding:0 10px;font-size:12px;color:#b91c1c;border-color:#fecaca;margin-left:4px;">
                      Hapus
                    </button>
                  </td>
                </tr>
              @empty
                <tr id="api-keys-empty-row">
                  <td colspan="6" style="padding:36px 18px;text-align:center;color:var(--muted-text);font-size:13px;">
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
    <!-- AI-Ready Export & Machine-Readable Endpoints -->
    <div class="card" style="margin-bottom:16px;border-color:#bfdbfe;background:linear-gradient(180deg,#f8fbff 0%,var(--surface) 100%);">
      <div class="card-header" style="border-bottom:1px solid var(--border);">
        <div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <h2 style="margin:0;font-size:15.5px;font-weight:700;color:var(--heading);">Spesifikasi Siap Pakai untuk AI Agent &amp; LLM</h2>
            <span class="badge-type" style="background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;">llms.txt &amp; OpenAPI 3.0</span>
          </div>
          <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Salin paket dokumentasi Markdown lengkap ini atau berikan URL spesifikasi publik ke ChatGPT, Claude, Cursor, Gemini, atau n8n AI Agent.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button type="button" class="btn-primary" id="btn-copy-ai-spec">Salin Spec Lengkap untuk AI (.md)</button>
          <a href="{{ route('profile.api.llms_txt') }}" class="btn-secondary" style="text-decoration:none;">Download llms.txt</a>
          <a href="{{ route('profile.api.openapi') }}" class="btn-secondary" style="text-decoration:none;">Download OpenAPI (.json)</a>
        </div>
      </div>

      <div class="api-card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:10px;">
          <div style="padding:10px 12px;border-radius:8px;background:var(--surface);border:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:8px;">
            <div style="min-width:0;">
              <div style="font-size:11px;font-weight:700;color:var(--muted-text);text-transform:uppercase;">URL AI Docs (llms.txt)</div>
              <code id="ai-llms-public-url" style="font-family:'JetBrains Mono',monospace;font-size:12px;color:var(--heading);word-break:break-all;">{{ $llmsUrl }}</code>
            </div>
            <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:11.5px;flex-shrink:0;" data-copy-target="ai-llms-public-url">Salin URL</button>
          </div>
          <div style="padding:10px 12px;border-radius:8px;background:var(--surface);border:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:8px;">
            <div style="min-width:0;">
              <div style="font-size:11px;font-weight:700;color:var(--muted-text);text-transform:uppercase;">URL OpenAPI Schema (JSON)</div>
              <code id="ai-openapi-public-url" style="font-family:'JetBrains Mono',monospace;font-size:12px;color:var(--heading);word-break:break-all;">{{ $openApiUrl }}</code>
            </div>
            <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:11.5px;flex-shrink:0;" data-copy-target="ai-openapi-public-url">Salin URL</button>
          </div>
        </div>

        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding-top:2px;">
          <label class="tebar-switch-wrap" style="font-size:12.5px;font-weight:600;color:var(--body);">
            <input type="checkbox" id="ai-include-ws-toggle" checked />
            <span class="tebar-switch-track"></span>
            <span>Sertakan daftar ID Workspace saya ke teks yang disalin</span>
          </label>
          <button type="button" class="btn-secondary" id="btn-toggle-ai-preview" style="height:32px;padding:0 12px;font-size:12px;">
            Lihat Preview Dokumen AI (.md)
          </button>
        </div>

        <div id="ai-llms-preview-wrap" style="display:none;">
          <pre class="api-code" id="ai-llms-preview-code" style="max-height:380px;overflow:auto;">{{ $aiPromptWithWs }}</pre>
        </div>
      </div>
    </div>

    <div class="card" style="margin-bottom:16px;">
      <div class="card-header" style="border-bottom:1px solid var(--border);">
        <div>
          <h2 style="margin:0;font-size:15.5px;font-weight:700;color:var(--heading);">Panduan Autentikasi &amp; Quick Start</h2>
          <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Seluruh endpoint berada di bawah <code>{{ $baseUrl }}</code> dan mendukung CORS lintas domain.</p>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn-primary snippet-lang-btn" data-lang="curl" style="height:32px;padding:0 11px;font-size:12px;">cURL</button>
          <button type="button" class="btn-secondary snippet-lang-btn" data-lang="js" style="height:32px;padding:0 11px;font-size:12px;">JavaScript</button>
          <button type="button" class="btn-secondary snippet-lang-btn" data-lang="python" style="height:32px;padding:0 11px;font-size:12px;">Python</button>
          <button type="button" class="btn-secondary snippet-lang-btn" data-lang="php" style="height:32px;padding:0 11px;font-size:12px;">PHP Laravel</button>
          <button type="button" class="btn-secondary" style="height:32px;padding:0 11px;font-size:12px;" data-copy-target="quickstart-code-block">Salin Contoh</button>
        </div>
      </div>

      <div class="api-card-body">
        <pre class="api-code" id="quickstart-code-block"></pre>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
          <div style="padding:12px 14px;border-radius:8px;background:var(--surface-subtle);border:1px solid var(--border);font-size:12px;line-height:1.5;">
            <div style="font-weight:700;color:var(--heading);margin-bottom:4px;">1. Header Autentikasi</div>
            Kirim <code>Authorization: Bearer tbr_live_...</code> atau <code>X-API-Key: tbr_live_...</code>.
          </div>
          <div style="padding:12px 14px;border-radius:8px;background:var(--surface-subtle);border:1px solid var(--border);font-size:12px;line-height:1.5;">
            <div style="font-weight:700;color:var(--heading);margin-bottom:4px;">2. Switch Workspace</div>
            Kirim header <code>X-Workspace-Id: &lt;id&gt;</code> untuk memilih workspace per request (sesuai hak akses).
          </div>
          <div style="padding:12px 14px;border-radius:8px;background:var(--surface-subtle);border:1px solid var(--border);font-size:12px;line-height:1.5;">
            <div style="font-weight:700;color:var(--heading);margin-bottom:4px;">3. Schema JSON Live</div>
            Panggil <code>GET /api/v1/schema</code> untuk mengunduh katalog endpoint terstruktur.
          </div>
        </div>
      </div>
    </div>

    <!-- Workflows & Error Contract for AI Agents -->
    <div class="card" style="margin-bottom:16px;">
      <div class="card-header" style="border-bottom:1px solid var(--border);">
        <div>
          <h2 style="margin:0;font-size:15.5px;font-weight:700;color:var(--heading);">Alur Kerja (Workflow Recipes) &amp; Kontrak Error JSON</h2>
          <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Panduan urutan pemanggilan endpoint dan format respon standar agar AI Agent mengeksekusi tugas dengan akurat.</p>
        </div>
      </div>
      <div class="api-card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px;">
          @foreach ($workflows as $wf)
            <div style="padding:12px 14px;border-radius:8px;background:var(--surface-subtle);border:1px solid var(--border);display:flex;flex-direction:column;gap:6px;">
              <div style="font-size:13px;font-weight:700;color:var(--heading);">{{ $wf['title'] }}</div>
              <div style="font-size:12px;color:var(--muted-text);">{{ $wf['goal'] }}</div>
              <ol style="margin:4px 0 0;padding-left:18px;font-size:12px;color:var(--body);line-height:1.55;">
                @foreach ($wf['steps'] as $step)
                  <li>{{ $step }}</li>
                @endforeach
              </ol>
            </div>
          @endforeach
        </div>

        <div class="table-wrap" style="border:1px solid var(--border);border-radius:8px;">
          <table class="hidro-table" style="min-width:560px;">
            <thead>
              <tr>
                <th>HTTP STATUS</th>
                <th>KODE ERROR</th>
                <th>ARTI &amp; PENANGANAN</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($errorContract as $err)
                <tr>
                  <td style="padding:9px 16px;"><code style="font-family:'JetBrains Mono',monospace;font-weight:700;">{{ $err['status'] }}</code></td>
                  <td style="padding:9px 16px;"><code style="font-family:'JetBrains Mono',monospace;">{{ $err['code'] }}</code></td>
                  <td style="padding:9px 16px;font-size:12.5px;color:var(--body);">{{ $err['meaning'] }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Filter & Search Endpoints -->
    <div class="card" style="padding:14px 18px;margin-bottom:16px;">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <input type="search" id="guide-search-input" class="field-control" placeholder="Cari endpoint, path, atau kata kunci fitur (cth: posts, instagram, dm, agent, contacts)..." style="flex:1;min-width:240px;" />
        <select id="guide-module-filter" class="field-control" style="min-width:240px;">
          <option value="all">Semua Modul ({{ count($catalogGroups) }})</option>
          @foreach ($catalogGroups as $grp)
            <option value="{{ $grp['id'] }}">{{ $grp['title'] }}</option>
          @endforeach
        </select>
      </div>
    </div>

    <div id="guide-groups-container" style="display:flex;flex-direction:column;gap:16px;">
      @foreach ($catalogGroups as $grp)
        <div class="card guide-group-card" data-group-id="{{ $grp['id'] }}">
          <div class="card-header" style="border-bottom:1px solid var(--border);">
            <div>
              <h3 style="margin:0;font-size:15.5px;font-weight:700;color:var(--heading);">{{ $grp['title'] }}</h3>
              <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">{{ $grp['description'] }}</p>
            </div>
            <span class="badge-type">Scope default: <code>{{ $grp['scope'] }}</code></span>
          </div>

          <div class="api-card-body" style="gap:10px;">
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
                    <span class="badge-type" style="background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;">scope: {{ $epScope }}</span>
                  </div>
                  <div style="display:flex;gap:6px;flex-shrink:0;">
                    <button type="button" class="btn-secondary btn-copy-curl"
                      data-method="{{ $ep['method'] }}"
                      data-path="{{ $ep['path'] }}"
                      data-body="{{ $epSampleJson }}"
                      style="height:30px;padding:0 10px;font-size:11.5px;">Copy cURL</button>
                    <button type="button" class="btn-primary btn-try-playground"
                      data-method="{{ $ep['method'] }}"
                      data-path="{{ $ep['path'] }}"
                      data-body="{{ $epSampleJson }}"
                      style="height:30px;padding:0 10px;font-size:11.5px;">Uji Coba</button>
                  </div>
                </div>
                <div style="font-size:12.5px;color:var(--body);">{{ $ep['summary'] }}</div>
                @if (! empty($ep['params']))
                  <div style="font-size:11.5px;color:var(--muted-text);display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                    <strong>Parameter:</strong>
                    @foreach ($ep['params'] as $pKey => $pDesc)
                      <span style="background:var(--surface-subtle);border:1px solid var(--border);padding:2px 8px;border-radius:6px;">
                        <code>{{ $pKey }}</code>: {{ $pDesc }}
                      </span>
                    @endforeach
                  </div>
                @endif
                @if ($epSampleJson !== '')
                  <pre class="api-code" style="font-size:11.5px;padding:10px 12px;">{{ $epSampleJson }}</pre>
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
      <div class="card">
        <div class="card-header" style="border-bottom:1px solid var(--border);">
          <div>
            <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Request Tester</h2>
            <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Uji endpoint `/api/v1/*` langsung dengan API Key Anda.</p>
          </div>
        </div>

        <div class="api-card-body">
          <div class="field-group">
            <label for="pg-api-key">API Key (Bearer) <span style="color:#dc2626;">*</span></label>
            <input type="text" id="pg-api-key" class="field-control" placeholder="Tempel key tbr_live_... Anda di sini" style="font-family:'JetBrains Mono',monospace;font-size:12.5px;" />
          </div>

          <div class="field-group">
            <label for="pg-workspace-id">Header <code>X-Workspace-Id</code> (Opsional)</label>
            <select id="pg-workspace-id" class="field-control">
              <option value="">Ikuti default API Key</option>
              @foreach ($workspaces as $ws)
                <option value="{{ $ws['id'] }}" {{ $activeWorkspaceId === $ws['id'] ? 'selected' : '' }}>{{ $ws['name'] }}</option>
              @endforeach
            </select>
          </div>

          <div style="display:grid;grid-template-columns:110px 1fr;gap:10px;">
            <div class="field-group">
              <label for="pg-method">Method</label>
              <select id="pg-method" class="field-control">
                <option value="GET">GET</option>
                <option value="POST">POST</option>
                <option value="PATCH">PATCH</option>
                <option value="DELETE">DELETE</option>
              </select>
            </div>
            <div class="field-group">
              <label for="pg-path">Endpoint Path</label>
              <input type="text" id="pg-path" class="field-control" value="/api/v1/me" style="font-family:'JetBrains Mono',monospace;font-size:12.5px;" />
            </div>
          </div>

          <div class="field-group">
            <label for="pg-body">JSON Body (untuk POST / PATCH / DELETE)</label>
            <textarea id="pg-body" rows="6" class="field-control field-control-textarea" style="font-family:'JetBrains Mono',monospace;font-size:12.5px;" placeholder='{"name": "Contoh"}'></textarea>
          </div>

          <button type="button" id="btn-pg-send" class="btn-primary" style="width:100%;height:40px;">Kirim Request ke API</button>
        </div>
      </div>

      <div class="card">
        <div class="card-header" style="border-bottom:1px solid var(--border);">
          <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Response Output</h2>
          <span id="pg-status-badge" class="badge-type">Siap</span>
        </div>
        <div class="api-card-body">
          <pre class="api-code" id="pg-response-output" style="min-height:360px;max-height:580px;overflow:auto;">// Klik "Kirim Request ke API" untuk melihat hasil JSON di sini.</pre>
        </div>
      </div>
    </div>
  </section>

  <script>
    (function () {
      const BASE_URL = @json($baseUrl);
      const ORIGIN_URL = @json(url('/'));
      const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const WORKSPACE_NAMES = @json(collect($workspaces)->pluck('name', 'id')->all());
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
      const scopeListBox = document.getElementById('api-scope-list');
      const scopeCheckboxes = document.querySelectorAll('.scope-item-checkbox');
      function syncScopeCheckboxes() {
        const isAll = !!wildcardToggle?.checked;
        if (scopeListBox) {
          scopeListBox.style.display = isAll ? 'none' : 'grid';
        }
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
          const extra = isAll ? 'background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;' : '';
          return `<span class="badge-type" style="display:inline-block;margin:2px 3px 2px 0;${extra}">${isAll ? 'Full (*)' : escapeHtml(sc)}</span>`;
        }).join('');

        const wsName = k.default_workspace_id ? (WORKSPACE_NAMES[k.default_workspace_id] || k.default_workspace_id) : 'Semua / Default';

        const tr = document.createElement('tr');
        tr.dataset.keyRowId = k.id;
        tr.innerHTML = `
          <td style="padding:12px 18px;">
            <div style="font-weight:700;color:var(--heading);font-size:13px;">${escapeHtml(k.name)}</div>
            <code style="font-family:'JetBrains Mono',monospace;font-size:11.5px;color:var(--muted-text);">${escapeHtml(k.token_prefix)}••••••••</code>
            ${k.expires_at ? `<div style="font-size:11px;color:var(--muted-text);margin-top:2px;">Exp: ${escapeHtml(k.expires_at)}</div>` : ''}
          </td>
          <td style="padding:12px 18px;">${scopesHtml}</td>
          <td style="padding:12px 18px;font-size:12.5px;color:var(--body);">${escapeHtml(wsName)}</td>
          <td style="padding:12px 18px;font-size:12px;color:var(--muted-text);">Baru dibuat</td>
          <td style="padding:12px 18px;">
            <span class="badge-status connected"><span class="dot"></span><span>Aktif</span></span>
          </td>
          <td style="padding:12px 18px;text-align:right;white-space:nowrap;">
            <button type="button" class="btn-secondary btn-toggle-api-key" data-id="${k.id}" data-active="1" data-name="${escapeHtml(k.name)}" style="height:30px;padding:0 10px;font-size:12px;">Nonaktifkan</button>
            <button type="button" class="btn-secondary btn-delete-api-key" data-id="${k.id}" data-name="${escapeHtml(k.name)}" style="height:30px;padding:0 10px;font-size:12px;color:#b91c1c;border-color:#fecaca;margin-left:4px;">Hapus</button>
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
          statusEl.style.borderColor = '#fde68a';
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
            statusEl.style.borderColor = res.ok ? '#a7f3d0' : '#fecaca';
          }
        } catch (err) {
          if (outEl) outEl.textContent = String(err);
          if (statusEl) {
            statusEl.textContent = 'Network Error';
            statusEl.style.background = '#fef2f2';
            statusEl.style.color = '#b91c1c';
            statusEl.style.borderColor = '#fecaca';
          }
        }
      });

      // AI-ready documentation helpers
      const AI_PROMPT_WITH_WS = @json($aiPromptWithWs);
      const AI_PROMPT_NO_WS = @json($aiPromptNoWs);
      const aiWsToggle = document.getElementById('ai-include-ws-toggle');
      const aiPreviewCode = document.getElementById('ai-llms-preview-code');
      const aiPreviewWrap = document.getElementById('ai-llms-preview-wrap');
      const btnTogglePreview = document.getElementById('btn-toggle-ai-preview');

      function getCurrentAiMarkdown() {
        return aiWsToggle?.checked ? AI_PROMPT_WITH_WS : AI_PROMPT_NO_WS;
      }

      aiWsToggle?.addEventListener('change', () => {
        if (aiPreviewCode) aiPreviewCode.textContent = getCurrentAiMarkdown();
      });

      btnTogglePreview?.addEventListener('click', () => {
        if (!aiPreviewWrap) return;
        const hidden = aiPreviewWrap.style.display === 'none';
        aiPreviewWrap.style.display = hidden ? '' : 'none';
        btnTogglePreview.textContent = hidden ? 'Sembunyikan Preview (.md)' : 'Lihat Preview Dokumen AI (.md)';
      });

      document.getElementById('btn-copy-ai-spec')?.addEventListener('click', function () {
        copyText(getCurrentAiMarkdown(), this);
      });
    })();
  </script>
@endsection
