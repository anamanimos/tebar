@extends('layouts.app')

@section('title', match ($settingsSection) {
  'ai' => 'Pengaturan Provider AI — TEBAR',
  'storage' => 'Pengaturan Storage & Retensi — TEBAR',
  default => 'Pengaturan API Tebar — TEBAR',
})

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('settings.index') }}">Pengaturan</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">
    {{ $settingsSection === 'ai' ? 'Provider AI' : ($settingsSection === 'storage' ? 'Storage & Retensi' : 'API Tebar') }}
  </span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Pengaturan</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">
        {{ $settingsSection === 'ai' ? 'Provider AI' : ($settingsSection === 'storage' ? 'Storage & Retensi' : 'API Tebar') }}
      </p>
    </div>
    <a href="{{ route('posts.bulk') }}" class="btn-secondary">Bulk Post</a>
  </header>
@endsection

@section('content')
  <style>
    .settings-split-grid {
      display: grid;
      grid-template-columns: 260px 1fr;
      gap: 16px;
      align-items: start;
    }
    .settings-nav-card {
      padding: 10px;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    .settings-subnav-link {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 10px 12px;
      border-radius: 10px;
      text-decoration: none;
      font-size: 13.5px;
      font-weight: 600;
      color: var(--muted-text);
      transition: background .15s, color .15s;
    }
    .settings-subnav-link:hover {
      background: var(--surface-subtle, #f8fafc);
      color: var(--heading);
    }
    .settings-subnav-link.active {
      background: #eff6ff;
      color: #1d4ed8;
    }
    .settings-content-col {
      display: flex;
      flex-direction: column;
      gap: 14px;
    }
    .ai-test-result-box {
      display: none;
      padding: 12px 14px;
      border-radius: 10px;
      border: 1px solid var(--border-subtle, #e2e8f0);
      background: var(--surface-subtle, #f8fafc);
      font-size: 13px;
      line-height: 1.5;
    }
    .ai-test-result-box.is-ok {
      display: block;
      border-color: #bbf7d0;
      background: #f0fdf4;
      color: #14532d;
    }
    .ai-test-result-box.is-error {
      display: block;
      border-color: #fecaca;
      background: #fef2f2;
      color: #991b1b;
    }
    .tebar-switch-wrap {
      display: inline-flex;
      align-items: center;
      gap: 7px;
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
      background: #16a34a;
    }
    .tebar-switch-wrap input:checked + .tebar-switch-track::after {
      transform: translateX(14px);
    }
    .ai-roles-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 12px;
    }
    @media (min-width: 1024px) {
      .ai-roles-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
      }
    }
    .ai-role-card {
      padding: 14px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: var(--surface-subtle);
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 10px;
      transition: opacity 150ms ease;
    }
    .ai-role-card.is-off {
      opacity: 0.65;
    }
    .ai-route-slot {
      padding: 10px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--surface);
      display: flex;
      flex-direction: column;
      gap: 7px;
    }
    @media (max-width: 900px) {
      .settings-split-grid {
        grid-template-columns: 1fr;
      }
      .settings-nav-card {
        flex-direction: row;
        overflow-x: auto;
      }
    }
  </style>

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">
          @if ($settingsSection === 'ai')
            Pengaturan Provider AI
          @elseif ($settingsSection === 'storage')
            Pengaturan Storage &amp; Retensi Media
          @else
            Pengaturan API Tebar
          @endif
        </h1>
        <p class="section-sub">Setiap kategori pengaturan terpisah dan tersimpan permanen di database.</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span class="badge-status {{ $tebarSettings['has_api_key'] ? 'connected' : '' }}">
        <span class="dot"></span>
        <span>{{ $tebarSettings['has_api_key'] ? 'Tebar API Siap' : 'Tebar API Kosong' }}</span>
      </span>
      <span class="badge-type">{{ count($aiProviders ?? []) > 0 ? count($aiProviders).' Provider AI' : ($aiSettings['provider'] === 'cloudflare' ? 'AI: Cloudflare' : 'AI: OpenAI') }}</span>
    </div>
  </div>

  @if ($errors->any())
    <div class="api-notice is-error" role="alert" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <span>{{ $errors->first() }}</span>
      </div>
    </div>
  @endif

  @if (session('toast'))
    <div class="alert-banner is-success" style="margin-bottom:14px;">{{ session('toast') }}</div>
  @endif

  <div class="settings-split-grid">
    <aside>
      <nav class="card settings-nav-card" aria-label="Menu Pengaturan">
        <a href="{{ route('settings.tebar') }}" class="settings-subnav-link {{ $settingsSection === 'tebar' ? 'active' : '' }}">
          <span>API Tebar</span>
          @if ($settingsSection === 'tebar') <span>&rarr;</span> @endif
        </a>
        <a href="{{ route('settings.ai') }}" class="settings-subnav-link {{ $settingsSection === 'ai' ? 'active' : '' }}">
          <span>Provider AI</span>
          @if ($settingsSection === 'ai') <span>&rarr;</span> @endif
        </a>
        <a href="{{ route('settings.storage') }}" class="settings-subnav-link {{ $settingsSection === 'storage' ? 'active' : '' }}">
          <span>Storage &amp; Retensi</span>
          @if ($settingsSection === 'storage') <span>&rarr;</span> @endif
        </a>
      </nav>
    </aside>

    <div class="settings-content-col">
      @if ($settingsSection === 'tebar')
        <form method="POST" action="{{ route('settings.update') }}" style="display:flex;flex-direction:column;gap:14px;">
          @csrf
          <input type="hidden" name="section" value="tebar" />

          <section class="card bulk-section" style="display:flex;flex-direction:column;gap:12px;">
            <div class="bulk-step-head" style="margin-bottom:2px;">
              <div>
                <h2 class="section-title" style="font-size:15px;">Konfigurasi API Tebar</h2>
                <p class="section-sub">Kredensial utama untuk memuat akun, workspace, dan menerbitkan post</p>
              </div>
              <span class="badge-status {{ $tebarSettings['has_api_key'] ? 'connected' : '' }}">
                <span class="dot"></span>
                <span>{{ $tebarSettings['has_api_key'] ? 'Terhubung' : 'Belum diisi' }}</span>
              </span>
            </div>

            <div class="field-group">
              <label for="tebar-base-url">Tebar Base URL</label>
              <input type="url" id="tebar-base-url" name="tebar_base_url" class="field-control font-mono" value="{{ old('tebar_base_url', $tebarSettings['base_url']) }}" placeholder="https://api.tebar.app/v1" />
            </div>

            <div class="field-group">
              <label for="tebar-api-key">Tebar API Key {{ $tebarSettings['has_api_key'] ? '('.$tebarSettings['masked_key'].')' : '' }}</label>
              <input type="password" id="tebar-api-key" name="tebar_api_key" class="field-control" placeholder="{{ $tebarSettings['has_api_key'] ? 'Kosongkan jika tidak ingin mengubah key' : 'tb_live_...' }}" />
              @if ($tebarSettings['has_api_key'])
                <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
                  <input type="checkbox" name="clear_tebar_key" value="1" />
                  <span>Hapus Tebar API Key tersimpan</span>
                </label>
              @endif
            </div>

            <div class="field-group">
              <label for="tebar-profile-id">Default Profile / Workspace ID (opsional)</label>
              <input type="text" id="tebar-profile-id" name="tebar_profile_id" class="field-control font-mono" value="{{ old('tebar_profile_id', $tebarSettings['profile_id']) }}" placeholder="Kosongkan untuk semua profile" />
            </div>
          </section>

          <section class="card bulk-section" style="display:flex;align-items:center;justify-content:flex-end;gap:10px;">
            <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan API Tebar</button>
          </section>
        </form>
      @elseif ($settingsSection === 'ai')
        @php
          $aiList = $aiProviders ?? [];
          $activeAiCount = count(array_filter($aiList, fn ($p) => !empty($p['is_active'])));
          $defaultAiProvider = collect($aiList)->firstWhere('is_default', true);
        @endphp

        <!-- Header Card & KPI Multi-Provider -->
        <section class="card bulk-section" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Multi-Provider AI (Agent, DM AI &amp; Bulk Generator)</h2>
            <p class="section-sub">Tambahkan sebanyak mungkin provider AI dengan berbagai protokol &amp; spesifikasi. Urutan prioritas aktif otomatis dipakai sebagai fallback jika provider utama gagal.</p>
          </div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <span class="badge-status {{ $activeAiCount > 0 ? 'connected' : 'offline' }}">
              <span class="dot"></span>
              <span>{{ $activeAiCount }}/{{ count($aiList) }} aktif</span>
            </span>
            @if ($defaultAiProvider)
              <span class="badge-type">Utama: {{ $defaultAiProvider['name'] }}</span>
            @endif
            <button type="button" id="btn-open-add-ai-provider" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;">
              + Tambah Provider AI
            </button>
          </div>
        </section>

        @php
          $roleMetaList = [
            'agent' => [
              'title' => 'AI Agent & Chat CS',
              'desc' => 'Menjawab pesan Inbox WhatsApp & uji coba Agent AI.',
              'onlyImage' => false,
            ],
            'text' => [
              'title' => 'AI Copywriting & DM',
              'desc' => 'Membuat variasi DM Instagram & artikel/caption Bulk Post.',
              'onlyImage' => false,
            ],
            'image' => [
              'title' => 'AI Generate Gambar',
              'desc' => 'Membuat variasi gambar promosi pada Bulk Generator.',
              'onlyImage' => true,
            ],
          ];
          $roleRoutesMap = $aiRoleRoutes ?? ['agent' => [], 'text' => [], 'image' => []];
          $roleStatusMap = $aiRoleStatuses ?? ['agent' => true, 'text' => true, 'image' => true];
        @endphp

        <!-- Switcher Pembagian Peran & Failover Routing (seperti /aremastyle) -->
        <section class="card bulk-section" style="display:flex;flex-direction:column;gap:12px;" id="ai-role-switcher-section">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;border-bottom:1px solid var(--border-subtle);padding-bottom:10px;">
            <div>
              <h3 style="margin:0;font-size:14.5px;font-weight:700;color:var(--heading);">Pembagian Peran AI Provider &amp; Switcher Routing Failover</h3>
              <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Aktif/matikan tiap peran AI dan atur urutan provider #1 Utama, #2 Cadangan, #3 Cadangan (otomatis pindah bila gagal/limit).</p>
            </div>
            <span class="badge-type">Auto-Failover Routing</span>
          </div>

          <div class="ai-roles-grid">
            @foreach ($roleMetaList as $rKey => $rMeta)
              @php
                $isRoleOn = (bool) ($roleStatusMap[$rKey] ?? true);
                $rSlots = $roleRoutesMap[$rKey] ?? [];
                $capableProviders = collect($aiList)->filter(fn ($p) => !empty($p['is_active']) && ($rMeta['onlyImage'] ? !empty($p['supports_image']) : !empty($p['supports_text'])))->values();
              @endphp
              <div class="ai-role-card {{ $isRoleOn ? '' : 'is-off' }}" id="ai-role-card-{{ $rKey }}">
                <div style="display:flex;flex-direction:column;gap:6px;">
                  <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                    <strong style="font-size:13px;color:var(--heading);">{{ $rMeta['title'] }}</strong>
                    <label class="tebar-switch-wrap" title="Aktif/Matikan peran ini">
                      <input type="checkbox" class="js-role-switch-toggle" data-role="{{ $rKey }}" {{ $isRoleOn ? 'checked' : '' }} />
                      <span class="tebar-switch-track"></span>
                      <span id="ai-role-badge-{{ $rKey }}" class="badge-type" style="font-size:10px;{{ $isRoleOn ? 'background:#dcfce7;color:#15803d;border-color:#bbf7d0;' : 'background:#fee2e2;color:#b91c1c;border-color:#fecaca;' }}">
                        {{ $isRoleOn ? 'Aktif' : 'Mati' }}
                      </span>
                    </label>
                  </div>
                  <p style="margin:0;font-size:11.5px;color:var(--muted-text);line-height:1.45;">{{ $rMeta['desc'] }}</p>
                </div>

                <div id="ai-role-routes-{{ $rKey }}" class="js-role-routes-container" data-role="{{ $rKey }}" style="display:flex;flex-direction:column;gap:8px;{{ $isRoleOn ? '' : 'opacity:0.55;pointer-events:none;' }}">
                  @forelse ($rSlots as $sIdx => $slot)
                    <div class="ai-route-slot" data-role="{{ $rKey }}">
                      <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
                        <span class="js-slot-badge badge-type" style="font-size:10px;">{{ $sIdx === 0 ? '#1 Utama' : '#'.($sIdx + 1).' Cadangan' }}</span>
                        <div style="display:inline-flex;gap:4px;">
                          <button type="button" class="btn-icon js-slot-up" title="Naikkan prioritas" style="width:24px;height:24px;font-size:11px;{{ $sIdx === 0 ? 'display:none;' : '' }}">&uarr;</button>
                          <button type="button" class="btn-icon js-slot-remove" title="Hapus rute" style="width:24px;height:24px;font-size:12px;color:#b91c1c;{{ count($rSlots) <= 1 ? 'display:none;' : '' }}">&times;</button>
                        </div>
                      </div>
                      <select class="field-control js-slot-provider" style="height:32px;font-size:12px;padding:0 8px;">
                        @foreach ($capableProviders as $cp)
                          <option value="{{ $cp['id'] }}" data-default-model="{{ $rMeta['onlyImage'] ? ($cp['image_model'] ?? '') : ($cp['text_model'] ?? '') }}" {{ (int) ($slot['provider_id'] ?? 0) === (int) $cp['id'] ? 'selected' : '' }}>
                            {{ $cp['name'] }} ({{ $cp['driver'] }})
                          </option>
                        @endforeach
                      </select>
                      <input type="text" class="field-control font-mono js-slot-model" value="{{ $slot['model'] ?? '' }}" placeholder="Model override (opsional, pakai default provider)" style="height:30px;font-size:11.5px;padding:0 8px;" />
                    </div>
                  @empty
                    <div style="padding:10px;border:1px dashed var(--border);border-radius:8px;font-size:11.5px;color:var(--muted-text);text-align:center;">
                      Belum ada provider aktif untuk peran ini.
                    </div>
                  @endforelse
                </div>

                <button type="button" class="btn-secondary js-add-role-route" data-role="{{ $rKey }}" data-only-image="{{ $rMeta['onlyImage'] ? '1' : '0' }}" style="height:30px;font-size:11.5px;width:100%;justify-content:center;border-style:dashed;" {{ $capableProviders->isEmpty() ? 'disabled' : '' }}>
                  + Tambah Cadangan (Failover)
                </button>
              </div>
            @endforeach
          </div>

          <div style="display:flex;justify-content:flex-end;">
            <button type="button" id="btn-save-ai-role-routes" class="btn-primary" style="height:34px;padding:0 16px;font-size:12.5px;" {{ count($aiList) === 0 ? 'disabled' : '' }}>
              Simpan Switcher &amp; Routing
            </button>
          </div>
        </section>

        @include('partials.filter-toolbar', [
          'searchId' => 'search-ai-providers',
          'searchPlaceholder' => 'Cari nama provider, protokol, model, atau endpoint...',
          'modalTitle' => 'Filter Daftar Provider AI',
        ])

        <!-- Tabel Daftar Provider AI -->
        <section class="card" style="overflow:hidden;">
          <div class="table-wrap">
            <table class="hidro-table" id="ai-providers-table" @if(count($aiList) === 0) style="display:none;" @endif>
              <thead>
                <tr>
                  <th>Provider &amp; Prioritas</th>
                  <th>Protokol &amp; Endpoint</th>
                  <th>Model &amp; Spesifikasi</th>
                  <th>Status &amp; Tes</th>
                  <th style="text-align:right;">Aksi</th>
                </tr>
              </thead>
              <tbody id="ai-providers-tbody">
                @foreach ($aiList as $ap)
                  <tr
                    data-provider-id="{{ $ap['id'] }}"
                    data-driver="{{ $ap['driver'] }}"
                    data-text="{{ $ap['supports_text'] ? '1' : '0' }}"
                    data-image="{{ $ap['supports_image'] ? '1' : '0' }}"
                    data-status="{{ !empty($ap['is_default']) ? 'default' : (!empty($ap['is_active']) ? 'active' : 'inactive') }}"
                    data-search="{{ strtolower($ap['name'].' '.$ap['driver_label'].' '.$ap['base_url'].' '.$ap['account_id'].' '.$ap['text_model'].' '.$ap['image_model'].' '.$ap['notes']) }}"
                  >
                    <td>
                      <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                        <strong style="font-size:13.5px;color:var(--heading);">{{ $ap['name'] }}</strong>
                        @if ($ap['is_default'])
                          <span class="badge-type" style="background:var(--surface-blue-tint);color:var(--primary);">Utama</span>
                        @endif
                      </div>
                      <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">
                        Prioritas #{{ $ap['priority'] }}
                        @if ($ap['notes'])
                          &middot; {{ \Illuminate\Support\Str::limit($ap['notes'], 48) }}
                        @endif
                      </div>
                    </td>
                    <td>
                      <span class="badge-type">{{ $ap['driver_label'] }}</span>
                      <div class="font-mono" style="font-size:11.5px;color:var(--muted-text);margin-top:4px;word-break:break-all;">
                        @if ($ap['driver'] === 'cloudflare')
                          Account: {{ $ap['account_id'] ?: '-' }}
                        @else
                          {{ $ap['base_url'] ?: 'Default Endpoint' }}
                        @endif
                      </div>
                    </td>
                    <td>
                      <div style="font-size:12px;color:var(--body);">
                        @if ($ap['supports_text'])
                          <div><span style="color:var(--muted-text);">Teks:</span> <code class="font-mono">{{ $ap['text_model'] ?: '-' }}</code></div>
                        @endif
                        @if ($ap['supports_image'] && $ap['image_model'])
                          <div><span style="color:var(--muted-text);">Gambar:</span> <code class="font-mono">{{ $ap['image_model'] }}</code></div>
                        @endif
                      </div>
                      <div style="font-size:11px;color:var(--muted-text);margin-top:3px;">
                        Temp {{ $ap['temperature'] }}
                        @if ($ap['max_tokens']) &middot; Max {{ $ap['max_tokens'] }} tok @endif
                        &middot; {{ $ap['timeout_seconds'] }} dtk
                        &middot; {{ $ap['has_api_key'] ? 'Key: '.$ap['masked_api_key'] : 'Tanpa Key' }}
                      </div>
                    </td>
                    <td>
                      <label class="tebar-switch-wrap" title="Aktif/Nonaktifkan provider ini">
                        <input type="checkbox" class="js-toggle-ai-provider" data-id="{{ $ap['id'] }}" {{ $ap['is_active'] ? 'checked' : '' }} />
                        <span class="tebar-switch-track"></span>
                        <span style="font-size:12px;font-weight:600;color:{{ $ap['is_active'] ? '#15803d' : 'var(--muted-text)' }};">{{ $ap['is_active'] ? 'Aktif' : 'Nonaktif' }}</span>
                      </label>
                      @if ($ap['last_test_ok'] !== null)
                        <div style="font-size:11px;margin-top:4px;color:{{ $ap['last_test_ok'] ? '#15803d' : '#b91c1c' }};max-width:210px;">
                          {{ $ap['last_test_message'] ?: ($ap['last_test_ok'] ? 'Tes OK' : 'Tes Gagal') }}
                        </div>
                      @endif
                    </td>
                    <td style="text-align:right;white-space:nowrap;">
                      <div style="display:inline-flex;gap:6px;flex-wrap:wrap;justify-content:flex-end;">
                        <button type="button" class="btn-secondary js-test-row-provider" data-id="{{ $ap['id'] }}" style="height:28px;padding:0 9px;font-size:11.5px;">Tes</button>
                        @if (!$ap['is_default'])
                          <button type="button" class="btn-secondary js-default-ai-provider" data-id="{{ $ap['id'] }}" style="height:28px;padding:0 9px;font-size:11.5px;color:var(--primary);">Jadikan Utama</button>
                        @endif
                        <button type="button" class="btn-secondary js-edit-ai-provider" data-provider='@json($ap)' style="height:28px;padding:0 9px;font-size:11.5px;">Edit</button>
                        <button type="button" class="btn-secondary js-delete-ai-provider" data-id="{{ $ap['id'] }}" data-name="{{ $ap['name'] }}" style="height:28px;padding:0 9px;font-size:11.5px;color:#b91c1c;">Hapus</button>
                      </div>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>

            <div class="empty-state" id="ai-providers-empty" @if(count($aiList) > 0) hidden @endif>
              <strong>Belum ada provider AI</strong>
              <span>Klik <strong>+ Tambah Provider AI</strong> untuk menambahkan endpoint OpenAI, RapRouter, Gemini, Anthropic, Groq, Cloudflare, atau Ollama lokal.</span>
            </div>
          </div>

          <div class="table-footer">
            <span id="ai-providers-footer-count">{{ count($aiList) }} dari {{ count($aiList) }} provider ditampilkan</span>
            <span class="font-mono">Failover otomatis sesuai prioritas</span>
          </div>
        </section>

        <!-- Card Quick Test -->
        <section class="card bulk-section" style="display:flex;flex-direction:column;gap:10px;">
          <div>
            <h3 style="margin:0;font-size:14.5px;font-weight:700;color:var(--heading);">Tes Koneksi API AI</h3>
            <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Pilih provider tersimpan lalu uji respon model secara langsung.</p>
          </div>
          <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <select id="ai-quick-test-provider" class="field-control" style="width:220px;height:38px;font-size:12.5px;">
              @forelse ($aiList as $ap)
                <option value="{{ $ap['id'] }}">{{ $ap['name'] }} ({{ $ap['text_model'] ?: $ap['driver'] }})</option>
              @empty
                <option value="">Belum ada provider tersimpan</option>
              @endforelse
            </select>
            <input type="text" id="ai-test-prompt" class="field-control" value="Halo AI, konfirmasi koneksi TEBAR aktif." placeholder="Prompt uji coba..." style="flex:1;min-width:210px;" />
            <button type="button" id="btn-test-ai-api" class="btn-secondary" style="height:38px;padding:0 14px;" {{ count($aiList) === 0 ? 'disabled' : '' }}>Tes API AI</button>
          </div>
          <div id="ai-test-result" class="ai-test-result-box"></div>
        </section>

        <!-- Modal Static: Tambah / Edit Provider AI & Spesifikasi -->
        <div class="modal-backdrop" id="ai-provider-modal" role="dialog" aria-modal="true" aria-labelledby="ai-provider-modal-title" data-backdrop="static">
          <div class="modal-card" style="max-width:720px;width:100%;max-height:90vh;display:flex;flex-direction:column;">
            <div class="modal-head" style="flex-shrink:0;">
              <div>
                <h3 id="ai-provider-modal-title">Tambah Provider AI</h3>
                <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Pilih preset cepat atau atur spesifikasi protokol, model, parameter, dan prioritas failover.</p>
              </div>
              <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-ai-provider-modal" aria-label="Tutup">&times;</button>
            </div>

            <div class="modal-body" style="gap:12px;overflow-y:auto;flex:1 1 auto;">
              <input type="hidden" id="aip-id" value="" />
              <input type="hidden" id="aip-preset" value="openai" />

              <!-- Preset Quick Select -->
              <div>
                <div style="font-size:12px;font-weight:700;color:var(--heading);margin-bottom:6px;">Preset Spesifikasi Cepat:</div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;" id="aip-presets-bar">
                  @foreach (($aiPresets ?? []) as $pKey => $pMeta)
                    <button type="button" class="filter-check-pill js-aip-preset" data-preset="{{ $pKey }}" style="padding:5px 10px;font-size:12px;">
                      <span>{{ $pMeta['label'] }}</span>
                    </button>
                  @endforeach
                </div>
              </div>

              <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(190px, 1fr));gap:10px;">
                <div class="field-group">
                  <label for="aip-name">Nama Provider</label>
                  <input type="text" id="aip-name" class="field-control" placeholder="cth: RapRouter Utama / Gemini Flash" required />
                </div>
                <div class="field-group">
                  <label for="aip-driver">Protokol / Driver</label>
                  <select id="aip-driver" class="field-control">
                    <option value="openai">OpenAI-Compatible (/chat/completions)</option>
                    <option value="cloudflare">Cloudflare Workers AI</option>
                    <option value="gemini">Google Gemini REST (v1beta)</option>
                    <option value="anthropic">Anthropic Claude Messages</option>
                  </select>
                </div>
                <div class="field-group">
                  <label for="aip-priority">Prioritas Fallback</label>
                  <input type="number" id="aip-priority" class="field-control" value="10" min="1" max="9999" />
                </div>
              </div>

              <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(230px, 1fr));gap:10px;">
                <div class="field-group" id="aip-baseurl-wrap">
                  <label for="aip-base-url">Base URL Endpoint</label>
                  <input type="url" id="aip-base-url" class="field-control font-mono" placeholder="https://api.openai.com/v1" />
                </div>
                <div class="field-group" id="aip-accountid-wrap" style="display:none;">
                  <label for="aip-account-id">Cloudflare Account ID</label>
                  <input type="text" id="aip-account-id" class="field-control font-mono" placeholder="32-char Cloudflare Account ID" />
                </div>
                <div class="field-group">
                  <label for="aip-api-key" id="aip-apikey-label">API Key / Bearer Token</label>
                  <input type="password" id="aip-api-key" class="field-control font-mono" placeholder="sk-... / API token" />
                  <label id="aip-clear-key-wrap" style="display:none;align-items:center;gap:6px;font-size:11.5px;color:#b91c1c;margin-top:3px;cursor:pointer;">
                    <input type="checkbox" id="aip-clear-key" />
                    <span>Hapus API Key tersimpan</span>
                  </label>
                </div>
              </div>

              <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(230px, 1fr));gap:10px;">
                <div class="field-group">
                  <label for="aip-text-model">Model Teks / Chat</label>
                  <input type="text" id="aip-text-model" class="field-control font-mono" placeholder="gpt-4o-mini" />
                </div>
                <div class="field-group">
                  <label for="aip-image-model">Model Gambar (opsional)</label>
                  <input type="text" id="aip-image-model" class="field-control font-mono" list="cf-image-models-list" placeholder="gpt-image-1 / @cf/... / kosongkan" />
                  <datalist id="cf-image-models-list">
                    <option value="gpt-image-1">OpenAI GPT Image 1</option>
                    <option value="@cf/black-forest-labs/flux-2-klein-9b">Cloudflare FLUX.2 Klein 9B</option>
                    <option value="@cf/black-forest-labs/flux-2-klein-4b">Cloudflare FLUX.2 Klein 4B</option>
                    <option value="@cf/black-forest-labs/flux-2-dev">Cloudflare FLUX.2 Dev</option>
                  </datalist>
                </div>
              </div>

              <!-- Spesifikasi Parameter & Header -->
              <div style="padding:12px;border-radius:10px;background:var(--surface-subtle);border:1px solid var(--border);display:flex;flex-direction:column;gap:10px;">
                <div style="font-size:12px;font-weight:700;color:var(--heading);">Spesifikasi Kemampuan &amp; Parameter Eksekusi</div>

                <div style="display:flex;gap:16px;flex-wrap:wrap;">
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;cursor:pointer;">
                    <input type="checkbox" id="aip-supports-text" checked style="accent-color:var(--primary);" />
                    <span>Mendukung Teks / Chat</span>
                  </label>
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;cursor:pointer;">
                    <input type="checkbox" id="aip-supports-image" style="accent-color:var(--primary);" />
                    <span>Mendukung Generate Gambar</span>
                  </label>
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;cursor:pointer;">
                    <input type="checkbox" id="aip-is-active" checked style="accent-color:var(--primary);" />
                    <span>Aktif</span>
                  </label>
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;cursor:pointer;">
                    <input type="checkbox" id="aip-is-default" style="accent-color:var(--primary);" />
                    <span>Jadikan Provider Utama</span>
                  </label>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(150px, 1fr));gap:10px;">
                  <div class="field-group">
                    <label for="aip-temperature">Temperature (0–2)</label>
                    <input type="number" id="aip-temperature" class="field-control" value="0.4" min="0" max="2" step="0.05" style="height:34px;" />
                  </div>
                  <div class="field-group">
                    <label for="aip-max-tokens">Max Tokens (opsional)</label>
                    <input type="number" id="aip-max-tokens" class="field-control" placeholder="Default model" min="1" max="128000" style="height:34px;" />
                  </div>
                  <div class="field-group">
                    <label for="aip-timeout">Timeout (detik)</label>
                    <input type="number" id="aip-timeout" class="field-control" value="45" min="5" max="300" style="height:34px;" />
                  </div>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(230px, 1fr));gap:10px;">
                  <div class="field-group">
                    <label for="aip-extra-headers">Extra HTTP Headers (JSON opsional)</label>
                    <input type="text" id="aip-extra-headers" class="field-control font-mono" placeholder='{"HTTP-Referer":"https://tebar.damaijaya.my.id"}' style="height:34px;font-size:12px;" />
                  </div>
                  <div class="field-group">
                    <label for="aip-notes">Catatan Spesifikasi (opsional)</label>
                    <input type="text" id="aip-notes" class="field-control" placeholder="cth: Kuota gratis 14rb req/hari, fallback utama" style="height:34px;font-size:12px;" />
                  </div>
                </div>
              </div>

              <div id="aip-modal-test-result" class="ai-test-result-box"></div>
            </div>

            <div class="modal-foot" style="justify-content:space-between;flex-shrink:0;">
              <button type="button" class="btn-secondary" id="btn-modal-test-ai-provider">Tes Koneksi</button>
              <div style="display:flex;gap:8px;">
                <button type="button" class="btn-secondary" id="btn-cancel-ai-provider-modal">Batal</button>
                <button type="button" class="btn-primary" id="btn-save-ai-provider">Simpan Provider</button>
              </div>
            </div>
          </div>
        </div>
      @elseif ($settingsSection === 'storage')
        <form method="POST" action="{{ route('settings.update') }}" style="display:flex;flex-direction:column;gap:14px;">
          @csrf
          <input type="hidden" name="section" value="storage" />

          <section class="card bulk-section" style="display:flex;flex-direction:column;gap:12px;">
            <div>
              <h2 class="section-title" style="font-size:15px;">Penyimpanan &amp; Retensi Media</h2>
              <p class="section-sub">Atur driver penyimpanan media (Lokal / Telegram) serta jadwal penghapusan otomatis file setelah terupload.</p>
            </div>

            <div class="field-group">
              <label for="storage-driver">Driver Penyimpanan Media</label>
              <select id="storage-driver" name="storage_driver" class="field-control">
                <option value="local" {{ $storageSettings['driver'] === 'local' ? 'selected' : '' }}>Lokal Disk</option>
                <option value="telegram" {{ $storageSettings['driver'] === 'telegram' ? 'selected' : '' }}>Telegram Storage Bot</option>
                <option value="telegram_hybrid" {{ $storageSettings['driver'] === 'telegram_hybrid' ? 'selected' : '' }}>Hybrid (Lokal + Telegram)</option>
              </select>
            </div>

            <div class="bulk-two-col">
              <div class="field-group">
                <label for="tg-bot-token">Telegram Bot Token {{ $storageSettings['has_bot_token'] ? '('.$storageSettings['masked_bot_token'].')' : '' }}</label>
                <input type="password" id="tg-bot-token" name="telegram_bot_token" class="field-control font-mono" placeholder="{{ $storageSettings['has_bot_token'] ? 'Kosongkan jika tidak mengubah' : '123456:ABC...' }}" />
                @if ($storageSettings['has_bot_token'])
                  <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
                    <input type="checkbox" name="clear_telegram_bot_token" value="1" />
                    <span>Hapus Bot Token tersimpan</span>
                  </label>
                @endif
              </div>
              <div class="field-group">
                <label for="tg-chat-id">Telegram Chat ID / Channel ID</label>
                <input type="text" id="tg-chat-id" name="telegram_chat_id" class="field-control font-mono" value="{{ old('telegram_chat_id', $storageSettings['chat_id']) }}" placeholder="-100xxxxxxxxxx" />
              </div>
            </div>

            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <button type="button" id="btn-test-tg" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">Tes Koneksi Telegram</button>
              <span id="tg-test-result" style="font-size:12.5px;"></span>
            </div>

            <div style="border-top:1px solid var(--border-subtle,#e2e8f0);padding-top:12px;">
              <div class="field-group">
                <label for="auto-delete-policy">Kebijakan Auto-Delete Media Default</label>
                <select id="auto-delete-policy" name="auto_delete_policy" class="field-control">
                  @foreach ($storageSettings['retention_options'] as $val => $label)
                    <option value="{{ $val }}" {{ $storageSettings['retention_policy'] === $val ? 'selected' : '' }}>{{ $label }}</option>
                  @endforeach
                </select>
              </div>
            </div>
          </section>

          <section class="card bulk-section" style="display:flex;align-items:center;justify-content:flex-end;gap:10px;">
            <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan Storage &amp; Retensi</button>
          </section>
        </form>
      @endif
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      @if ($settingsSection === 'ai')
        const presets = @json($aiPresets ?? []);
        const providersData = @json($aiProviders ?? []);
        const storeUrl = @json(route('settings.ai.providers.store'));
        const baseProviderUrl = @json(url('/settings/ai/providers'));
        const testProviderUrl = @json(route('settings.ai.providers.test'));

        const modal = document.getElementById('ai-provider-modal');
        const modalCard = modal?.querySelector('.modal-card');
        const idEl = document.getElementById('aip-id');
        const presetEl = document.getElementById('aip-preset');
        const nameEl = document.getElementById('aip-name');
        const driverEl = document.getElementById('aip-driver');
        const priorityEl = document.getElementById('aip-priority');
        const baseUrlWrap = document.getElementById('aip-baseurl-wrap');
        const baseUrlEl = document.getElementById('aip-base-url');
        const accIdWrap = document.getElementById('aip-accountid-wrap');
        const accIdEl = document.getElementById('aip-account-id');
        const apiKeyEl = document.getElementById('aip-api-key');
        const clearKeyWrap = document.getElementById('aip-clear-key-wrap');
        const clearKeyEl = document.getElementById('aip-clear-key');
        const textModelEl = document.getElementById('aip-text-model');
        const imageModelEl = document.getElementById('aip-image-model');
        const supTextEl = document.getElementById('aip-supports-text');
        const supImgEl = document.getElementById('aip-supports-image');
        const isActiveEl = document.getElementById('aip-is-active');
        const isDefaultEl = document.getElementById('aip-is-default');
        const tempEl = document.getElementById('aip-temperature');
        const maxTokEl = document.getElementById('aip-max-tokens');
        const timeoutEl = document.getElementById('aip-timeout');
        const headersEl = document.getElementById('aip-extra-headers');
        const notesEl = document.getElementById('aip-notes');
        const modalTestBox = document.getElementById('aip-modal-test-result');

        function syncDriverFields() {
          const drv = driverEl?.value || 'openai';
          if (baseUrlWrap) baseUrlWrap.style.display = drv === 'cloudflare' ? 'none' : '';
          if (accIdWrap) accIdWrap.style.display = drv === 'cloudflare' ? '' : 'none';
          if (baseUrlEl) {
            baseUrlEl.placeholder = drv === 'gemini'
              ? 'https://generativelanguage.googleapis.com/v1beta'
              : (drv === 'anthropic' ? 'https://api.anthropic.com/v1' : 'https://api.openai.com/v1');
          }
          if (textModelEl && !textModelEl.value.trim()) {
            textModelEl.placeholder = drv === 'gemini'
              ? 'gemini-2.5-flash'
              : (drv === 'anthropic' ? 'claude-3-5-haiku-latest' : (drv === 'cloudflare' ? '@cf/meta/llama-3.3-70b-instruct-fp8-fast' : 'gpt-4o-mini'));
          }
        }

        function highlightPreset(key) {
          if (presetEl) presetEl.value = key;
          document.querySelectorAll('.js-aip-preset').forEach((b) => {
            b.classList.toggle('checked', b.dataset.preset === key);
          });
        }

        function applyPreset(key) {
          const p = presets[key];
          highlightPreset(key);
          if (!p) return;
          if (driverEl) driverEl.value = p.driver || 'openai';
          if (!idEl.value && nameEl) nameEl.value = p.label || '';
          if (baseUrlEl) baseUrlEl.value = p.base_url || '';
          if (textModelEl) textModelEl.value = p.text_model || '';
          if (imageModelEl) imageModelEl.value = p.image_model || '';
          if (supTextEl) supTextEl.checked = Boolean(p.supports_text ?? true);
          if (supImgEl) supImgEl.checked = Boolean(p.supports_image ?? false);
          if (tempEl) tempEl.value = p.temperature ?? 0.4;
          if (maxTokEl) maxTokEl.value = p.max_tokens ?? '';
          if (timeoutEl) timeoutEl.value = p.timeout_seconds ?? 45;
          if (notesEl && p.notes) notesEl.value = p.notes;
          syncDriverFields();
        }

        function openProviderModal(provider) {
          modalTestBox.className = 'ai-test-result-box';
          modalTestBox.style.display = 'none';
          if (!provider) {
            document.getElementById('ai-provider-modal-title').textContent = 'Tambah Provider AI';
            idEl.value = '';
            apiKeyEl.value = '';
            apiKeyEl.placeholder = 'sk-... / API token';
            clearKeyWrap.style.display = 'none';
            clearKeyEl.checked = false;
            accIdEl.value = '';
            headersEl.value = '';
            priorityEl.value = String((providersData.length || 0) + 1);
            isActiveEl.checked = true;
            isDefaultEl.checked = providersData.length === 0;
            applyPreset('openai');
          } else {
            document.getElementById('ai-provider-modal-title').textContent = `Edit Provider: ${provider.name}`;
            idEl.value = String(provider.id);
            highlightPreset(provider.preset_key || 'custom');
            nameEl.value = provider.name || '';
            driverEl.value = provider.driver || 'openai';
            priorityEl.value = String(provider.priority ?? 10);
            baseUrlEl.value = provider.base_url || '';
            accIdEl.value = provider.account_id || '';
            apiKeyEl.value = '';
            apiKeyEl.placeholder = provider.has_api_key ? `Tersimpan (${provider.masked_api_key}) — kosongkan jika tidak ubah` : 'sk-... / API token';
            clearKeyWrap.style.display = provider.has_api_key ? 'inline-flex' : 'none';
            clearKeyEl.checked = false;
            textModelEl.value = provider.text_model || '';
            imageModelEl.value = provider.image_model || '';
            supTextEl.checked = Boolean(provider.supports_text);
            supImgEl.checked = Boolean(provider.supports_image);
            isActiveEl.checked = Boolean(provider.is_active);
            isDefaultEl.checked = Boolean(provider.is_default);
            tempEl.value = provider.temperature ?? 0.4;
            maxTokEl.value = provider.max_tokens ?? '';
            timeoutEl.value = provider.timeout_seconds ?? 45;
            headersEl.value = provider.extra_headers && Object.keys(provider.extra_headers).length > 0 ? JSON.stringify(provider.extra_headers) : '';
            notesEl.value = provider.notes || '';
            syncDriverFields();
          }
          modal?.classList.add('open');
        }

        function closeProviderModal() { modal?.classList.remove('open'); }
        document.getElementById('btn-open-add-ai-provider')?.addEventListener('click', () => openProviderModal(null));
        document.getElementById('btn-close-ai-provider-modal')?.addEventListener('click', closeProviderModal);
        document.getElementById('btn-cancel-ai-provider-modal')?.addEventListener('click', closeProviderModal);
        modal?.addEventListener('click', (e) => { if (e.target === modal && modalCard) { modalCard.style.transform = 'scale(1.006)'; setTimeout(() => { modalCard.style.transform = ''; }, 140); } });

        driverEl?.addEventListener('change', syncDriverFields);
        document.querySelectorAll('.js-aip-preset').forEach((btn) => btn.addEventListener('click', () => applyPreset(btn.dataset.preset)));

        function collectModalPayload() {
          return {
            name: nameEl?.value.trim() || '',
            preset_key: presetEl?.value || 'custom',
            driver: driverEl?.value || 'openai',
            priority: Number(priorityEl?.value || 10),
            base_url: baseUrlEl?.value.trim() || '',
            account_id: accIdEl?.value.trim() || '',
            api_key: apiKeyEl?.value.trim() || '',
            clear_api_key: Boolean(clearKeyEl?.checked),
            text_model: textModelEl?.value.trim() || '',
            image_model: imageModelEl?.value.trim() || '',
            supports_text: Boolean(supTextEl?.checked),
            supports_image: Boolean(supImgEl?.checked),
            is_active: Boolean(isActiveEl?.checked),
            is_default: Boolean(isDefaultEl?.checked),
            temperature: tempEl?.value !== '' ? Number(tempEl.value) : 0.4,
            max_tokens: maxTokEl?.value !== '' ? Number(maxTokEl.value) : null,
            timeout_seconds: timeoutEl?.value !== '' ? Number(timeoutEl.value) : 45,
            extra_headers: headersEl?.value.trim() || '',
            notes: notesEl?.value.trim() || '',
          };
        }

        document.getElementById('btn-save-ai-provider')?.addEventListener('click', async () => {
          const payload = collectModalPayload();
          if (!payload.name) {
            return Swal.fire({ icon: 'warning', title: 'Nama Kosong', text: 'Masukkan nama provider AI.', buttonsStyling: false, customClass: swalClass });
          }

          const saveBtn = document.getElementById('btn-save-ai-provider');
          saveBtn.disabled = true;
          saveBtn.textContent = 'Menyimpan...';
          const editId = idEl?.value;
          const url = editId ? `${baseProviderUrl}/${editId}` : storeUrl;
          const method = editId ? 'PATCH' : 'POST';

          try {
            const res = await fetch(url, {
              method,
              headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
              body: JSON.stringify(payload),
            });
            const d = await res.json().catch(() => ({}));
            if (!res.ok || !d.ok) throw new Error(d.message || 'Gagal menyimpan provider.');
            window.location.reload();
          } catch (err) {
            Swal.fire({ icon: 'error', title: 'Gagal Menyimpan', text: err.message, buttonsStyling: false, customClass: swalClass });
            saveBtn.disabled = false;
            saveBtn.textContent = 'Simpan Provider';
          }
        });

        document.getElementById('btn-modal-test-ai-provider')?.addEventListener('click', async () => {
          const btn = document.getElementById('btn-modal-test-ai-provider');
          btn.disabled = true;
          btn.textContent = 'Menguji...';
          modalTestBox.className = 'ai-test-result-box';
          modalTestBox.style.display = 'none';
          const payload = collectModalPayload();
          if (idEl?.value) payload.provider_id = Number(idEl.value);

          try {
            const res = await fetch(testProviderUrl, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
              body: JSON.stringify(payload),
            });
            const d = await res.json().catch(() => ({}));
            if (res.ok && d.ok) {
              modalTestBox.className = 'ai-test-result-box is-ok';
              modalTestBox.style.display = 'block';
              modalTestBox.innerHTML = `<div style="font-weight:700;margin-bottom:4px;">Berhasil (${d.driver} &middot; <code>${d.model}</code> &middot; ${d.elapsed_ms} ms)</div><div>${String(d.reply || '').replace(/</g, '&lt;')}</div>`;
            } else {
              modalTestBox.className = 'ai-test-result-box is-error';
              modalTestBox.style.display = 'block';
              modalTestBox.textContent = d.message || 'Gagal menguji provider AI.';
            }
          } finally {
            btn.disabled = false;
            btn.textContent = 'Tes Koneksi';
          }
        });

        // Row Actions
        document.querySelectorAll('.js-edit-ai-provider').forEach((b) => {
          b.addEventListener('click', () => openProviderModal(JSON.parse(b.dataset.provider || '{}')));
        });
        document.querySelectorAll('.js-default-ai-provider').forEach((b) => {
          b.addEventListener('click', async () => {
            b.disabled = true;
            const r = await fetch(`${baseProviderUrl}/${b.dataset.id}/default`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            if (r.ok) window.location.reload();
            else b.disabled = false;
          });
        });
        document.querySelectorAll('.js-toggle-ai-provider').forEach((b) => {
          b.addEventListener('change', async () => {
            const r = await fetch(`${baseProviderUrl}/${b.dataset.id}/toggle`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            if (r.ok) window.location.reload();
            else b.checked = !b.checked;
          });
        });
        document.querySelectorAll('.js-delete-ai-provider').forEach((b) => {
          b.addEventListener('click', async () => {
            const c = await Swal.fire({
              icon: 'warning',
              title: 'Hapus Provider AI?',
              text: `Provider "${b.dataset.name}" akan dihapus permanen.`,
              showCancelButton: true,
              confirmButtonText: 'Ya, Hapus',
              cancelButtonText: 'Batal',
              buttonsStyling: false,
              customClass: swalClass,
            });
            if (!c.isConfirmed) return;
            const r = await fetch(`${baseProviderUrl}/${b.dataset.id}`, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            if (r.ok) window.location.reload();
          });
        });

        async function runQuickTest(providerId, btnEl) {
          const box = document.getElementById('ai-test-result');
          const orig = btnEl?.textContent || 'Tes API AI';
          if (btnEl) { btnEl.disabled = true; btnEl.textContent = 'Menguji...'; }
          box.className = 'ai-test-result-box';
          box.style.display = 'none';
          const p = providersData.find((x) => Number(x.id) === Number(providerId));
          if (!p) {
            if (btnEl) { btnEl.disabled = false; btnEl.textContent = orig; }
            return;
          }
          try {
            const res = await fetch(testProviderUrl, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
              body: JSON.stringify({
                provider_id: p.id,
                driver: p.driver,
                prompt: document.getElementById('ai-test-prompt')?.value.trim() || '',
              }),
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.ok) {
              box.className = 'ai-test-result-box is-ok';
              box.style.display = 'block';
              box.innerHTML = `<div style="font-weight:700;margin-bottom:4px;">Berhasil (${p.name} &middot; <code>${data.model}</code> &middot; ${data.elapsed_ms} ms)</div><div>${String(data.reply || '').replace(/</g, '&lt;')}</div>`;
            } else {
              box.className = 'ai-test-result-box is-error';
              box.style.display = 'block';
              box.textContent = `${p.name}: ${data.message || 'Gagal menguji API AI.'}`;
            }
          } finally {
            if (btnEl) { btnEl.disabled = false; btnEl.textContent = orig; }
          }
        }

        document.getElementById('btn-test-ai-api')?.addEventListener('click', (e) => {
          const pid = document.getElementById('ai-quick-test-provider')?.value;
          runQuickTest(pid, e.currentTarget);
        });
        document.querySelectorAll('.js-test-row-provider').forEach((b) => {
          b.addEventListener('click', () => {
            const sel = document.getElementById('ai-quick-test-provider');
            if (sel) sel.value = b.dataset.id;
            runQuickTest(b.dataset.id, b);
            document.getElementById('ai-test-result')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          });
        });

        // Standard Filter & Search Toolbar for Providers Table
        (() => {
          const openBtn = document.getElementById('btn-open-filter');
          const badgeEl = document.getElementById('filter-count-badge');
          const chipsEl = document.getElementById('active-filter-chips');
          const fModal = document.getElementById('multiselect-filter-modal');
          const sectionsEl = document.getElementById('filter-modal-sections');
          const rows = Array.from(document.querySelectorAll('#ai-providers-tbody tr'));
          const tableEl = document.getElementById('ai-providers-table');
          const emptyEl = document.getElementById('ai-providers-empty');
          const footerEl = document.getElementById('ai-providers-footer-count');
          const fState = { search: '', driver: [], cap: [], status: [] };
          let draft = {};

          function applyAiFilter() {
            const q = (fState.search || '').toLowerCase();
            let visible = 0;
            rows.forEach((tr) => {
              const matchQ = !q || (tr.dataset.search || '').includes(q);
              const matchDrv = fState.driver.length === 0 || fState.driver.includes(tr.dataset.driver);
              const matchSt = fState.status.length === 0 || fState.status.includes(tr.dataset.status);
              const matchCap = fState.cap.length === 0 || fState.cap.some((c) => (c === 'text' && tr.dataset.text === '1') || (c === 'image' && tr.dataset.image === '1'));
              const show = matchQ && matchDrv && matchSt && matchCap;
              tr.style.display = show ? '' : 'none';
              if (show) visible++;
            });
            if (tableEl) tableEl.style.display = visible === 0 ? 'none' : '';
            if (emptyEl) emptyEl.hidden = visible > 0;
            if (footerEl) footerEl.textContent = `${visible} dari ${rows.length} provider ditampilkan`;
          }

          function syncAiChips() {
            const chips = [];
            [['driver', 'Protokol'], ['cap', 'Kemampuan'], ['status', 'Status']].forEach(([k, lbl]) => {
              (fState[k] || []).forEach((v) => chips.push({ k, v, label: `${lbl}: ${v}` }));
            });
            if (badgeEl) { badgeEl.textContent = String(chips.length); badgeEl.hidden = chips.length === 0; }
            openBtn?.classList.toggle('has-filters', chips.length > 0);
            if (chipsEl) {
              chipsEl.hidden = chips.length === 0;
              chipsEl.innerHTML = chips.map((c) => `<button type="button" class="active-chip" data-fk="${c.k}" data-fv="${c.v}"><span>${c.label}</span><span>&times;</span></button>`).join('');
              chipsEl.querySelectorAll('.active-chip').forEach((b) => b.addEventListener('click', () => {
                fState[b.dataset.fk] = fState[b.dataset.fk].filter((x) => x !== b.dataset.fv);
                syncAiChips();
                applyAiFilter();
              }));
            }
          }

          function renderFilterModal() {
            if (!sectionsEl) return;
            const groups = [
              { key: 'driver', title: 'Protokol / Driver', opts: [['openai', 'OpenAI-Compatible'], ['cloudflare', 'Cloudflare'], ['gemini', 'Google Gemini'], ['anthropic', 'Anthropic Claude']].map(([k, l]) => ({ k, l, c: rows.filter((r) => r.dataset.driver === k).length })) },
              { key: 'cap', title: 'Kemampuan', opts: [{ k: 'text', l: 'Teks / Chat', c: rows.filter((r) => r.dataset.text === '1').length }, { k: 'image', l: 'Gambar / Visi', c: rows.filter((r) => r.dataset.image === '1').length }] },
              { key: 'status', title: 'Status', opts: [{ k: 'default', l: 'Utama', c: rows.filter((r) => r.dataset.status === 'default').length }, { k: 'active', l: 'Aktif', c: rows.filter((r) => r.dataset.status === 'active').length }, { k: 'inactive', l: 'Nonaktif', c: rows.filter((r) => r.dataset.status === 'inactive').length }] },
            ];
            sectionsEl.innerHTML = groups.map((g) => `
              <div class="filter-modal-section">
                <div class="filter-section-head"><span class="filter-section-title">${g.title}</span></div>
                <div class="filter-options-grid">
                  ${g.opts.map((o) => {
                    const chk = (draft[g.key] || []).includes(o.k);
                    return `<label class="filter-check-pill ${chk ? 'checked' : ''}"><input type="checkbox" data-ak="${g.key}" value="${o.k}" ${chk ? 'checked' : ''} /><span>${o.l}</span><span class="filter-check-count">${o.c}</span></label>`;
                  }).join('')}
                </div>
              </div>
            `).join('');
            sectionsEl.querySelectorAll('input[type="checkbox"]').forEach((cb) => cb.addEventListener('change', () => {
              const s = new Set(draft[cb.dataset.ak] || []);
              cb.checked ? s.add(cb.value) : s.delete(cb.value);
              draft[cb.dataset.ak] = Array.from(s);
              cb.closest('.filter-check-pill')?.classList.toggle('checked', cb.checked);
            }));
          }

          openBtn?.addEventListener('click', () => {
            draft = { driver: fState.driver.slice(), cap: fState.cap.slice(), status: fState.status.slice() };
            renderFilterModal();
            fModal?.classList.add('open');
          });
          document.getElementById('btn-close-filter-modal')?.addEventListener('click', () => fModal?.classList.remove('open'));
          document.getElementById('btn-cancel-filter')?.addEventListener('click', () => fModal?.classList.remove('open'));
          fModal?.addEventListener('click', (e) => { if (e.target === fModal) fModal.classList.remove('open'); });
          document.getElementById('btn-reset-filters')?.addEventListener('click', () => {
            fState.driver = []; fState.cap = []; fState.status = [];
            fModal?.classList.remove('open');
            syncAiChips(); applyAiFilter();
          });
          document.getElementById('btn-apply-filter')?.addEventListener('click', () => {
            fState.driver = draft.driver.slice(); fState.cap = draft.cap.slice(); fState.status = draft.status.slice();
            fModal?.classList.remove('open');
            syncAiChips(); applyAiFilter();
          });
          document.getElementById('search-ai-providers')?.addEventListener('input', (e) => {
            fState.search = e.target.value.trim();
            applyAiFilter();
          });
        })();

        // Switcher & Failover Role Routing Controller
        (() => {
          const saveRoutesUrl = @json(route('settings.ai.routes.save'));

          function refreshRoleSlotsUI(role) {
            const container = document.getElementById(`ai-role-routes-${role}`);
            if (!container) return;
            const slots = Array.from(container.querySelectorAll('.ai-route-slot'));
            slots.forEach((slot, idx) => {
              const badge = slot.querySelector('.js-slot-badge');
              const upBtn = slot.querySelector('.js-slot-up');
              const rmBtn = slot.querySelector('.js-slot-remove');
              if (badge) badge.textContent = idx === 0 ? '#1 Utama' : `#${idx + 1} Cadangan`;
              if (upBtn) upBtn.style.display = idx === 0 ? 'none' : '';
              if (rmBtn) rmBtn.style.display = slots.length <= 1 ? 'none' : '';
            });
          }

          document.querySelectorAll('.js-role-switch-toggle').forEach((chk) => {
            chk.addEventListener('change', () => {
              const role = chk.dataset.role;
              const on = chk.checked;
              const card = document.getElementById(`ai-role-card-${role}`);
              const routesBox = document.getElementById(`ai-role-routes-${role}`);
              const badge = document.getElementById(`ai-role-badge-${role}`);
              card?.classList.toggle('is-off', !on);
              if (routesBox) {
                routesBox.style.opacity = on ? '' : '0.55';
                routesBox.style.pointerEvents = on ? '' : 'none';
              }
              if (badge) {
                badge.textContent = on ? 'Aktif' : 'Mati';
                badge.style.background = on ? '#dcfce7' : '#fee2e2';
                badge.style.color = on ? '#15803d' : '#b91c1c';
                badge.style.borderColor = on ? '#bbf7d0' : '#fecaca';
              }
            });
          });

          document.querySelectorAll('.js-add-role-route').forEach((btn) => {
            btn.addEventListener('click', () => {
              const role = btn.dataset.role;
              const onlyImg = btn.dataset.onlyImage === '1';
              const capable = providersData.filter((p) => p.is_active && (onlyImg ? p.supports_image : p.supports_text));
              if (capable.length === 0) return;

              const container = document.getElementById(`ai-role-routes-${role}`);
              if (!container) return;

              const slot = document.createElement('div');
              slot.className = 'ai-route-slot';
              slot.dataset.role = role;
              const escHtml = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
              slot.innerHTML = `
                <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
                  <span class="js-slot-badge badge-type" style="font-size:10px;"># Cadangan</span>
                  <div style="display:inline-flex;gap:4px;">
                    <button type="button" class="btn-icon js-slot-up" title="Naikkan prioritas" style="width:24px;height:24px;font-size:11px;">&uarr;</button>
                    <button type="button" class="btn-icon js-slot-remove" title="Hapus rute" style="width:24px;height:24px;font-size:12px;color:#b91c1c;">&times;</button>
                  </div>
                </div>
                <select class="field-control js-slot-provider" style="height:32px;font-size:12px;padding:0 8px;">
                  ${capable.map((cp) => `<option value="${cp.id}" data-default-model="${escHtml(onlyImg ? (cp.image_model || '') : (cp.text_model || ''))}">${escHtml(cp.name)} (${escHtml(cp.driver)})</option>`).join('')}
                </select>
                <input type="text" class="field-control font-mono js-slot-model" value="${escHtml(onlyImg ? (capable[0].image_model || '') : (capable[0].text_model || ''))}" placeholder="Model override (opsional, pakai default provider)" style="height:30px;font-size:11.5px;padding:0 8px;" />
              `;
              container.appendChild(slot);
              refreshRoleSlotsUI(role);
            });
          });

          document.getElementById('ai-role-switcher-section')?.addEventListener('change', (e) => {
            const sel = e.target.closest('.js-slot-provider');
            if (!sel) return;
            const slot = sel.closest('.ai-route-slot');
            const modelInp = slot?.querySelector('.js-slot-model');
            const opt = sel.selectedOptions?.[0];
            if (modelInp && opt) {
              modelInp.value = opt.dataset.defaultModel || '';
            }
          });

          document.getElementById('ai-role-switcher-section')?.addEventListener('click', (e) => {
            const up = e.target.closest('.js-slot-up');
            if (up) {
              const slot = up.closest('.ai-route-slot');
              const prev = slot?.previousElementSibling;
              if (slot && prev) {
                slot.parentElement.insertBefore(slot, prev);
                refreshRoleSlotsUI(slot.dataset.role);
              }
              return;
            }
            const rm = e.target.closest('.js-slot-remove');
            if (rm) {
              const slot = rm.closest('.ai-route-slot');
              const role = slot?.dataset.role;
              slot?.remove();
              if (role) refreshRoleSlotsUI(role);
            }
          });

          document.getElementById('btn-save-ai-role-routes')?.addEventListener('click', async () => {
            const btn = document.getElementById('btn-save-ai-role-routes');
            btn.disabled = true;
            btn.textContent = 'Menyimpan...';

            const enabled = {};
            const routes = {};
            ['agent', 'text', 'image'].forEach((role) => {
              enabled[role] = Boolean(document.querySelector(`.js-role-switch-toggle[data-role="${role}"]`)?.checked);
              const box = document.getElementById(`ai-role-routes-${role}`);
              routes[role] = Array.from(box?.querySelectorAll('.ai-route-slot') || []).map((slot) => ({
                provider_id: Number(slot.querySelector('.js-slot-provider')?.value || 0),
                model: slot.querySelector('.js-slot-model')?.value.trim() || '',
              })).filter((r) => r.provider_id > 0);
            });

            try {
              const res = await fetch(saveRoutesUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ enabled, routes }),
              });
              const d = await res.json().catch(() => ({}));
              if (!res.ok || !d.ok) throw new Error(d.message || 'Gagal menyimpan switcher.');
              Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Switcher & Routing AI disimpan', showConfirmButton: false, timer: 2200, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' } });
            } catch (err) {
              Swal.fire({ icon: 'error', title: 'Gagal', text: err.message, buttonsStyling: false, customClass: swalClass });
            } finally {
              btn.disabled = false;
              btn.textContent = 'Simpan Switcher & Routing';
            }
          });
        })();
      @endif

      const tgBtn = document.getElementById('btn-test-tg');
      const tgResult = document.getElementById('tg-test-result');
      tgBtn?.addEventListener('click', async () => {
        tgBtn.disabled = true;
        tgResult.textContent = 'Menguji Telegram...';
        tgResult.style.color = '#64748b';
        try {
          const res = await fetch('{{ route('settings.telegram.test') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              telegram_bot_token: document.getElementById('tg-bot-token')?.value.trim() || '',
              telegram_chat_id: document.getElementById('tg-chat-id')?.value.trim() || '',
            }),
          });
          const data = await res.json().catch(() => ({}));
          tgResult.textContent = data.message || (res.ok ? 'Terhubung' : 'Gagal');
          tgResult.style.color = res.ok && data.ok ? '#15803d' : '#b91c1c';
        } finally {
          tgBtn.disabled = false;
        }
      });
    })();
  </script>
@endsection
