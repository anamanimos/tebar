@extends('layouts.app')

@section('title', 'Akun Terhubung — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Akun Terhubung</span>
@endsection

@section('mobile-header')
  @php
    $accounts = $payload['accounts'] ?? [];
    $activeCount = count(array_filter($accounts, fn ($a) => $a['status'] === 'active'));
  @endphp
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Akun</h1>
      <div style="display:flex;align-items:center;gap:6px;margin-top:4px;">
        <span class="badge-type">/v1/accounts</span>
        <span class="badge-status connected">
          <span class="dot"></span>
          <span id="mobile-connected-text">{{ $activeCount }} terhubung</span>
        </span>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:8px;">
      <button type="button" class="btn-icon" id="btn-sync-mobile" title="Muat ulang">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>
      </button>
      <button type="button" class="btn-primary" id="btn-open-connect-modal-mobile" style="height:32px;padding:0 12px;font-size:12.5px;">+ Hubungkan</button>
    </div>
  </header>
@endsection

@section('content')
  @php
    $accounts = $payload['accounts'] ?? [];
    $total = count($accounts);
    $activeCount = count(array_filter($accounts, fn ($a) => $a['status'] === 'active'));
    $hasActiveWaForNewsletter = collect($accounts)->contains(function ($a) {
        return ($a['platform'] ?? '') === 'whatsapp'
            && ($a['provider'] ?? '') === 'gowa_whatsapp'
            && ($a['status'] ?? '') === 'active';
    });
    $wsActiveName = $workspaceContext['active_name'] ?? 'Workspace Utama';
    $isAdminUser = auth()->user()?->isAdmin() ?? false;
    $aiograpiConfigured = app(\App\Services\AiograpiService::class)->resolveConfig()['is_configured'];
  @endphp

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Daftar Akun Terhubung</h1>
          <span class="badge-type" id="table-count-pill">{{ $total }} akun</span>
        </div>
        <p class="section-sub" id="table-summary">Menampilkan {{ $total }} dari {{ $total }} akun &middot; Sumber: {{ $payload['endpoint'] }}</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
      <span style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--success-text);">
        <span style="width:7px;height:7px;border-radius:9999px;background:var(--success-dot);"></span>
        <span id="section-ratio-text">{{ $activeCount }}/{{ $total }} terhubung</span>
      </span>
      <button type="button" id="btn-open-connect-modal" class="btn-primary" style="height:32px;padding:0 12px;font-size:12px;">
        <span>+ Hubungkan akun</span>
      </button>
      <a href="{{ route('akun.export') }}" class="btn-secondary" style="height:32px;padding:0 11px;font-size:12px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        <span>CSV</span>
      </a>
    </div>
  </div>

  @if ($payload['source'] === 'live_error' && $payload['error'])
    <div class="api-notice is-error" role="alert">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span>
          <strong>Gagal memuat dari <code>{{ $payload['endpoint'] }}</code></strong> —
          <code>{{ $payload['error']['code'] }}</code>: {{ $payload['error']['message'] }}
        </span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Perbarui API Key</button>
    </div>
  @elseif ($payload['source'] === 'unconfigured')
    <div class="api-notice">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <span>
          Belum ada <code>TEBAR_API_KEY</code>. Isi di file <code>.env</code> atau klik <strong>Set API Key</strong> untuk mengambil akun langsung dari <code>GET {{ $payload['endpoint'] }}</code>.
        </span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Set API Key</button>
    </div>
  @endif

  @if (session('tebar_connect_status'))
    <div class="api-notice" style="background:#f0fdf4;border-color:#bbf7d0;color:#166534;" role="status">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        <span>{{ session('tebar_connect_status') }}</span>
      </div>
    </div>
  @elseif (session('tebar_connect_error'))
    <div class="api-notice is-error" role="alert">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span>{{ session('tebar_connect_error') }}</span>
      </div>
    </div>
  @endif

  @include('partials.filter-toolbar', [
    'searchId' => 'search-akun',
    'searchPlaceholder' => 'Cari nama atau @username...',
    'modalTitle' => 'Filter Daftar Akun',
  ])

  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="accounts-table" @if($total === 0) style="display:none;" @endif>
        <thead>
          <tr>
            <th class="sortable" data-sort="display_name">
              <span class="th-inner">
                <span>Akun</span>
                <span class="sort-indicator" data-sort-icon="display_name">&#8597;</span>
              </span>
            </th>
            <th class="sortable" data-sort="platform">
              <span class="th-inner">
                <span>Platform</span>
                <span class="sort-indicator" data-sort-icon="platform">&#8597;</span>
              </span>
            </th>
            <th class="sortable" data-sort="connected_ts">
              <span class="th-inner">
                <span>Terhubung Sejak</span>
                <span class="sort-indicator" data-sort-icon="connected_ts">&#8597;</span>
              </span>
            </th>
            <th class="sortable" data-sort="status">
              <span class="th-inner">
                <span>Status</span>
                <span class="sort-indicator" data-sort-icon="status">&#8597;</span>
              </span>
            </th>
            <th style="width:48px;"></th>
          </tr>
        </thead>
        <tbody id="accounts-tbody">
          @foreach ($accounts as $acc)
            <tr>
              <td>
                <div class="akun-cell">
                  <div class="akun-avatar">
                    <img src="{{ $acc['avatar_url'] }}" alt="Avatar {{ $acc['display_name'] }}" onerror="this.onerror=null;this.src='{{ $acc['fallback_avatar'] }}';" />
                  </div>
                  <div class="akun-info">
                    <span class="akun-name">{{ $acc['display_name'] }}</span>
                    <span class="akun-username">{{ $acc['username'] }}</span>
                  </div>
                </div>
              </td>
              <td>
                <span class="platform-badge">
                  <span>{{ $acc['platform_label'] }}</span>
                </span>
                @if (! empty($acc['connections']) && is_array($acc['connections']))
                  <div class="akun-conn-pills">
                    @foreach ($acc['connections'] as $cIdx => $connBadge)
                      @php
                        $cCls = ($connBadge['status'] ?? '') === 'active' ? 'is-ok' : 'is-warn';
                        $cPrefix = count($acc['connections']) > 1 ? ($cIdx + 1).'. ' : '';
                      @endphp
                      <span class="akun-conn-pill {{ $cCls }}">{{ $cPrefix }}{{ $connBadge['label'] ?? ($connBadge['key'] ?? '') }}</span>
                    @endforeach
                  </div>
                @endif
              </td>
              <td>
                <div class="connected-date">{{ $acc['connected_at_formatted'] }}</div>
                <div class="connected-ago">{{ $acc['connected_at_relative'] }}</div>
              </td>
              <td>
                @php
                  $statusDetail = $acc['expired_reason'] ?? (($acc['permission_issues_count'] ?? 0) > 0 ? $acc['permission_issues_count'] . ' izin perlu diperiksa' : null);
                  $isIgReloginAcc = ($acc['platform'] ?? '') === 'instagram' && !empty($acc['has_aiograpi_connection']) && ($acc['status'] ?? 'active') !== 'active';
                  $cleanAccHandle = ltrim(trim((string) ($acc['username'] ?? '')), '@');
                  $reloginAccUrl = $isIgReloginAcc ? route('akun.index', array_filter(['connect' => 'instagram', 'relogin' => $cleanAccHandle !== '' && $cleanAccHandle !== '—' ? $cleanAccHandle : null])) : '';
                @endphp
                <span
                  class="badge-status {{ $acc['badge_class'] }}{{ $statusDetail ? ' has-detail' : '' }}"
                  @if($statusDetail)
                    data-status-detail="{{ $statusDetail }}"
                    data-status-title="Detail Status Akun"
                    @if($isIgReloginAcc)
                      data-relogin-ig-handle="{{ $cleanAccHandle }}"
                      data-relogin-ig-session="{{ $acc['aiograpi_session_name'] ?? '' }}"
                      data-relogin-url="{{ $reloginAccUrl }}"
                    @endif
                    role="button"
                    tabindex="0"
                  @endif
                >
                  <span class="dot"></span>
                  <span>{{ $acc['status_label'] }}</span>
                  @if($statusDetail)
                    <svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                  @endif
                </span>
              </td>
              <td style="width:48px;"></td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <div class="empty-state" id="accounts-empty" @if($total > 0) hidden @endif>
        <strong>{{ $payload['source'] === 'unconfigured' ? 'Belum ada koneksi Tebar API' : ($payload['source'] === 'live_error' ? 'Gagal memuat data akun' : 'Tidak ada akun ditemukan') }}</strong>
        <span>
          @if ($payload['source'] === 'unconfigured')
            Klik tombol <strong>Hubungkan API Key</strong> atau isi <code>TEBAR_API_KEY</code> di <code>.env</code> untuk memuat daftar akun dari <code>GET {{ $payload['endpoint'] }}</code>.
          @else
            Tidak ada akun yang cocok dengan filter atau belum ada akun sosial terhubung.
          @endif
        </span>
      </div>
    </div>

    <div class="table-footer">
      <span id="table-footer-count">{{ $total }} dari {{ $total }} akun ditampilkan</span>
      <span class="font-mono" id="last-updated-label">Diperbarui {{ $payload['fetched_at'] }}</span>
    </div>
  </section>

  <!-- Modal Hubungkan Akun Baru (WhatsApp GOWA, Aiograpi Instagram, Tebar Connect, Remote Link) -->
  @php
    $tebarConnectOptions = [
      'threads' => ['label' => 'Threads', 'color' => '#0f172a', 'bg' => '#f1f5f9'],
      'facebook' => ['label' => 'Facebook', 'color' => '#1d4ed8', 'bg' => '#eff6ff'],
      'tiktok' => ['label' => 'TikTok', 'color' => '#0f172a', 'bg' => '#f8fafc'],
      'youtube' => ['label' => 'YouTube', 'color' => '#dc2626', 'bg' => '#fef2f2'],
      'linkedin' => ['label' => 'LinkedIn', 'color' => '#0369a1', 'bg' => '#f0f9ff'],
      'linkedin_page' => ['label' => 'LinkedIn Page', 'color' => '#0369a1', 'bg' => '#f0f9ff'],
      'x' => ['label' => 'X (Twitter)', 'color' => '#0f172a', 'bg' => '#f1f5f9'],
      'pinterest' => ['label' => 'Pinterest', 'color' => '#be123c', 'bg' => '#fff1f2'],
      'discord' => ['label' => 'Discord', 'color' => '#4338ca', 'bg' => '#eef2ff'],
    ];
  @endphp
  <div class="modal-backdrop" id="connect-account-modal" role="dialog" aria-modal="true" aria-labelledby="connect-account-title">
    <div class="modal-card" id="connect-account-modal-card" style="max-width:560px;transition:max-width 0.18s ease;">
      <div class="modal-head">
        <h3 id="connect-account-title">Hubungkan akun baru</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-connect-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <!-- Step 1: Pilih Platform / Opsi Link -->
      <div class="modal-body" id="connect-step-1" style="gap:14px;">
        <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(135px, 1fr));gap:10px;">
          <button type="button" id="btn-choose-wa-direct" style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:16px 12px;border:1px solid var(--border);border-radius:12px;background:var(--surface, #fff);cursor:pointer;text-align:center;">
            <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WhatsApp" style="width:38px;height:38px;border-radius:9999px;object-fit:cover;box-shadow:0 2px 6px rgba(0,0,0,0.08);" />
            <div>
              <strong style="display:block;font-size:13.5px;color:var(--heading);">WhatsApp</strong>
              <span style="font-size:11.5px;color:var(--muted-text);">Scan QR / Pairing</span>
            </div>
          </button>

          <button type="button" id="btn-choose-wa-newsletter" {{ $hasActiveWaForNewsletter ? '' : 'disabled' }} title="{{ $hasActiveWaForNewsletter ? 'Pilih WA Newsletter' : 'Hubungkan akun WhatsApp terlebih dahulu' }}" style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:16px 12px;border:1px solid var(--border);border-radius:12px;background:var(--surface, #fff);cursor:{{ $hasActiveWaForNewsletter ? 'pointer' : 'not-allowed' }};opacity:{{ $hasActiveWaForNewsletter ? '1' : '0.45' }};text-align:center;">
            <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WA Newsletter" style="width:38px;height:38px;border-radius:9999px;object-fit:cover;box-shadow:0 2px 6px rgba(0,0,0,0.08);" />
            <div>
              <strong style="display:block;font-size:13.5px;color:var(--heading);">WA Newsletter</strong>
              <span style="font-size:11.5px;color:var(--muted-text);">{{ $hasActiveWaForNewsletter ? 'Channel Admin' : 'Butuh WA Terhubung' }}</span>
            </div>
          </button>

          <button type="button" id="btn-choose-ig-aiograpi" style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:16px 12px;border:1px solid var(--border);border-radius:12px;background:var(--surface, #fff);cursor:pointer;text-align:center;">
            <span style="width:38px;height:38px;border-radius:11px;background:linear-gradient(135deg,#F58529,#DD2A7B,#8134AF);display:flex;align-items:center;justify-content:center;color:#fff;box-shadow:0 2px 6px rgba(221,42,123,0.28);">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>
            </span>
            <div>
              <strong style="display:block;font-size:13.5px;color:var(--heading);">Instagram</strong>
              <span style="font-size:11.5px;color:var(--muted-text);">Aiograpi · 2 Koneksi</span>
            </div>
          </button>
        </div>

        <div style="border-top:1px solid var(--border-subtle);padding-top:12px;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px;flex-wrap:wrap;">
            <div>
              <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Media Sosial via Tebar Connect</div>
              <div style="font-size:11px;color:var(--muted-text);">Otorisasi OAuth resmi ke workspace <strong>{{ $wsActiveName }}</strong> (kecuali Instagram &rarr; Aiograpi).</div>
            </div>
            <button type="button" data-tebar-connect-platform="all" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;">Semua Platform</button>
          </div>
          <div id="tebar-connect-platform-grid" style="display:grid;grid-template-columns:repeat(auto-fill, minmax(112px, 1fr));gap:8px;">
            @foreach ($tebarConnectOptions as $pKey => $pMeta)
              <button
                type="button"
                data-tebar-connect-platform="{{ $pKey }}"
                style="display:flex;align-items:center;gap:8px;padding:9px 10px;border:1px solid var(--border);border-radius:10px;background:#fff;cursor:pointer;text-align:left;transition:border-color 0.15s,background 0.15s;"
              >
                <span style="width:26px;height:26px;border-radius:8px;background:{{ $pMeta['bg'] }};color:{{ $pMeta['color'] }};display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;">
                  @include('partials.platform-icon', ['platform' => $pKey, 'size' => 14])
                </span>
                <span style="font-size:12px;font-weight:600;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $pMeta['label'] }}</span>
              </button>
            @endforeach
          </div>
        </div>

        <button type="button" id="btn-open-remote-link-step" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 15px;border:1px solid var(--border);border-radius:12px;background:var(--surface-subtle, #f8fafc);cursor:pointer;text-align:left;width:100%;">
          <div style="display:flex;align-items:flex-start;gap:10px;">
            <span style="color:var(--muted-text);margin-top:2px;">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
            </span>
            <div>
              <div style="font-size:13px;font-weight:600;color:var(--heading);">Akunnya login di HP atau komputer lain?</div>
              <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">Kirim link sekali pakai ke perangkat itu atau ke klienmu (WhatsApp maupun platform Tebar Connect).</div>
            </div>
          </div>
          <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
        </button>
      </div>

      <!-- Step Tebar Connect Links API (Threads, FB, TikTok, YouTube, LinkedIn, X, Pinterest, Discord — Tanpa Instagram) -->
      <div class="modal-body" id="connect-step-tebar" style="display:none;gap:12px;">
        <div style="font-size:12.5px;color:var(--muted-text);line-height:1.5;">
          Hubungkan akun media sosial ke workspace <strong>{{ $wsActiveName }}</strong> menggunakan Tebar Connect OAuth. Setelah otorisasi selesai, Anda otomatis diarahkan kembali ke halaman ini.
        </div>

        <div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;">
            <span style="font-size:12px;font-weight:600;color:var(--heading);">Platform yang Diizinkan (selain Instagram)</span>
            <button type="button" class="filter-clear-link" id="btn-tebar-select-all" style="font-size:11.5px;">Pilih Semua</button>
          </div>
          <div id="tebar-connect-chips" style="display:flex;flex-wrap:wrap;gap:6px;">
            @foreach ($tebarConnectOptions as $pKey => $pMeta)
              <button
                type="button"
                class="tebar-chip-btn"
                data-tebar-chip="{{ $pKey }}"
                style="display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border-radius:999px;border:1px solid var(--border);background:#fff;color:var(--heading);font-size:12px;font-weight:600;cursor:pointer;"
              >
                <span style="color:{{ $pMeta['color'] }};display:inline-flex;">
                  @include('partials.platform-icon', ['platform' => $pKey, 'size' => 13])
                </span>
                <span>{{ $pMeta['label'] }}</span>
              </button>
            @endforeach
          </div>
          <div style="font-size:11px;color:var(--muted-text);margin-top:6px;">
            Instagram sengaja tidak disertakan di Tebar Connect karena dikelola lewat <strong>Aiograpi</strong>.
          </div>
        </div>

        <div id="tebar-connect-error" style="display:none;padding:9px 11px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:12px;line-height:1.45;"></div>

        <div id="tebar-connect-link-box" style="display:none;flex-direction:column;gap:8px;padding:10px 12px;border-radius:10px;background:#f8fafc;border:1px solid var(--border);">
          <div style="font-size:12px;font-weight:600;color:var(--heading);">Link Koneksi Sekali Pakai Siap Digunakan:</div>
          <div style="display:flex;gap:8px;align-items:center;">
            <input type="text" id="tebar-connect-link-url" readonly class="field-control font-mono" style="flex:1;height:34px;font-size:11.5px;background:#fff;" />
            <button type="button" id="btn-copy-tebar-connect-link" class="btn-secondary" style="height:34px;padding:0 11px;font-size:12px;">Salin</button>
            <a id="tebar-connect-open-tab" href="#" target="_blank" rel="noopener noreferrer" class="btn-primary" style="height:34px;padding:0 11px;font-size:12px;display:inline-flex;align-items:center;">Buka &nearr;</a>
          </div>
          <div id="tebar-connect-link-exp" style="font-size:11px;color:var(--muted-text);"></div>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;border-top:1px solid var(--border-subtle);padding-top:10px;">
          <button type="button" class="btn-secondary" id="btn-tebar-connect-back">Kembali</button>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn-secondary" id="btn-tebar-connect-copy">Buat &amp; Salin Link</button>
            <button type="button" class="btn-primary" id="btn-tebar-connect-now">Hubungkan Sekarang &rarr;</button>
          </div>
        </div>
      </div>

      <!-- Step 2: Instagram (Aiograpi) Standalone -->
      <div class="modal-body" id="connect-step-instagram" style="display:none;gap:12px;">
        <div id="ig-relogin-banner" style="display:none;padding:9px 12px;border-radius:10px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;font-size:12px;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
          <span id="ig-relogin-banner-text">Login ulang akun Instagram</span>
          <button type="button" class="filter-clear-link" id="btn-ig-clear-relogin" style="font-size:11.5px;">Buat Sesi Baru Saja</button>
        </div>
        @if (! $aiograpiConfigured)
          <div style="padding:10px 12px;border-radius:10px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:12.5px;line-height:1.5;">
            Server Instagram (Aiograpi) belum dikonfigurasi.
            @if ($isAdminUser)
              <a href="{{ route('admin.instagram') }}" style="color:#b45309;font-weight:700;text-decoration:underline;margin-left:4px;">Atur di Panel Admin &rarr;</a>
            @else
              Hubungi Administrator untuk mengisi API Key Aiograpi.
            @endif
          </div>
        @endif

        <div class="ig-auth-tabs" role="tablist" aria-label="Metode Login Instagram">
          <button type="button" class="ig-auth-tab is-active" data-ig-tab="browser" style="display:inline-flex;align-items:center;gap:5px;">
            <span>Login Browser (Live)</span>
            <span style="font-size:10px;padding:1px 6px;border-radius:999px;background:#dcfce7;color:#166534;font-weight:700;">Aman</span>
          </button>
          <button type="button" class="ig-auth-tab" data-ig-tab="sessionid">Session ID</button>
          <button type="button" class="ig-auth-tab" data-ig-tab="import">Import / Export JSON</button>
          @if ($isAdminUser)
            <button type="button" class="ig-auth-tab" data-ig-tab="server">Sesi Server</button>
          @endif
        </div>

        <!-- Tab 1 (Recommended): Live Interactive Browser (WSS CDP Screencast via Ticket) -->
        <div id="ig-panel-browser" style="display:flex;flex-direction:column;gap:8px;">
          <div style="font-size:11.5px;color:#047857;background:#ecfdf5;border:1px solid #a7f3d0;padding:8px 10px;border-radius:8px;line-height:1.45;">
            <strong>Direkomendasikan:</strong> Login langsung lewat browser server. Setelah <code>sessionid</code> tertangkap (profil Android Indonesia <code>id_ID / GMT+07:00</code>), browser otomatis ditutup sehingga sesi tidak bentrok.
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
            <span id="ig-browser-status-badge" class="akun-conn-pill" style="font-size:11.5px;">Siap memulai browser login</span>
            <div style="display:flex;gap:6px;align-items:center;">
              <input type="text" id="ig-browser-proxy" class="field-control font-mono" style="width:195px;height:30px;font-size:11.5px;" placeholder="Proxy Residential ID (opsional)..." />
              <button type="button" class="btn-primary" id="btn-ig-browser-start" style="height:30px;padding:0 11px;font-size:12px;">Buka Browser IG</button>
              <button type="button" class="btn-secondary" id="btn-ig-browser-stop" style="display:none;height:30px;padding:0 10px;font-size:12px;">Tutup</button>
            </div>
          </div>

          <div id="ig-browser-stage" style="position:relative;width:100%;aspect-ratio:4/3;max-height:58vh;background:#0f172a;border:1px solid var(--border);border-radius:10px;overflow:hidden;display:flex;align-items:center;justify-content:center;outline:none;cursor:pointer;" tabindex="0">
            <img id="ig-browser-frame" alt="Live Instagram Browser" style="display:none;width:100%;height:100%;object-fit:contain;user-select:none;-webkit-user-drag:none;" draggable="false" />
            <div id="ig-browser-placeholder" style="text-align:center;color:#94a3b8;padding:18px;font-size:12.5px;line-height:1.5;">
              Klik <strong>Buka Browser IG</strong> untuk menampilkan browser login Instagram di server.<br />
              Setelah berhasil login, cookie <code>sessionid</code> otomatis tersimpan &amp; browser langsung ditutup.
            </div>
          </div>

          <div id="ig-browser-controls" style="display:none;gap:6px;align-items:center;flex-wrap:wrap;">
            <input type="text" id="ig-browser-type-input" class="field-control" style="flex:1;min-width:170px;height:32px;font-size:12px;" placeholder="Ketik / tempel username, password, atau OTP lalu klik Kirim..." />
            <button type="button" class="btn-secondary" id="btn-ig-browser-send-text" style="height:32px;padding:0 10px;font-size:12px;">Kirim Teks</button>
            <button type="button" class="btn-secondary" id="btn-ig-browser-enter" style="height:32px;padding:0 9px;font-size:11.5px;">Enter</button>
            <button type="button" class="btn-secondary" id="btn-ig-browser-tab" style="height:32px;padding:0 9px;font-size:11.5px;">Tab</button>
            <button type="button" class="btn-secondary" id="btn-ig-browser-backspace" style="height:32px;padding:0 9px;font-size:11.5px;">Backspace</button>
            <button type="button" class="btn-secondary" id="btn-ig-browser-reload-ig" style="height:32px;padding:0 9px;font-size:11.5px;" title="Kembali ke halaman login Instagram">Halaman Login</button>
          </div>
          <div id="ig-browser-hint" style="display:none;font-size:11px;color:var(--muted-text);line-height:1.4;">
            Klik area layar browser di atas lalu ketik langsung lewat keyboard, atau gunakan kolom bantu di atas jika ingin menempel (paste) teks/kode OTP.
          </div>
        </div>

        <!-- Tab 2: Session ID (with mandatory Incognito security warning) -->
        <div id="ig-panel-sessionid" style="display:none;flex-direction:column;gap:8px;">
          <div style="font-size:11.5px;color:#92400e;background:#fffbeb;border:1px solid #fcd34d;padding:9px 11px;border-radius:8px;line-height:1.45;">
            <strong>Peringatan Keamanan Session:</strong> Wajib ambil <code>sessionid</code> dari jendela <strong>Incognito / Private Browser</strong>, lalu <strong>langsung tutup jendela Incognito tersebut</strong> setelah berhasil terhubung.<br />
            Jangan memakai <code>sessionid</code> yang sama di browser pribadi dan Aiograpi secara bersamaan (bentrok fingerprint Web vs Android <code>id_ID / GMT+07:00</code> memicu <em>checkpoint / account review</em>).
          </div>
          <div>
            <label for="ig-sessionid" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:4px;">Cookie <code>sessionid</code></label>
            <input type="text" id="ig-sessionid" class="field-control font-mono" style="width:100%;height:36px;font-size:12px;" placeholder="Tempel nilai cookie sessionid Instagram dari Incognito..." />
          </div>
          <div>
            <label for="ig-proxy-sid" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:4px;">Proxy Residential/Mobile Indonesia <span style="font-weight:400;color:var(--muted-text);">(opsional, sesuaikan GMT+07:00)</span></label>
            <input type="text" id="ig-proxy-sid" class="field-control font-mono" style="width:100%;height:34px;font-size:12px;" placeholder="http://user:pass@ip-indonesia:port" />
          </div>
          <label style="display:flex;align-items:flex-start;gap:7px;font-size:11.5px;color:var(--heading);cursor:pointer;padding:6px 8px;background:#f8fafc;border:1px solid var(--border);border-radius:8px;">
            <input type="checkbox" id="ig-sid-incognito-confirm" style="margin-top:2px;flex-shrink:0;" />
            <span>Saya mengambil <code>sessionid</code> dari jendela <strong>Incognito / Private</strong> dan akan langsung menutup jendela tersebut setelah terhubung.</span>
          </label>
        </div>

        <!-- Tab 2: Import & Export JSON -->
        <div id="ig-panel-import" style="display:none;flex-direction:column;gap:10px;">
          <div>
            <label for="ig-import-file" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:4px;">Upload File <code>.json</code> Session</label>
            <input type="file" id="ig-import-file" accept=".json,application/json" class="field-control" style="width:100%;padding:6px 8px;font-size:12px;" />
          </div>
          <div>
            <label for="ig-import-json" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:4px;">Atau Tempel JSON Settings Session</label>
            <textarea id="ig-import-json" class="field-control font-mono" style="width:100%;height:82px;padding:8px 10px;font-size:11.5px;resize:vertical;" placeholder='{"uuids": {...}, "cookies": {...}}'></textarea>
          </div>
          <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--muted-text);cursor:pointer;">
            <input type="checkbox" id="ig-override-app-ver" />
            <span>Override versi aplikasi (<code>override_app_version</code>)</span>
          </label>

          <div id="ig-export-section" style="display:none;flex-direction:column;gap:7px;padding:10px 12px;border-radius:10px;background:#f8fafc;border:1px solid var(--border);">
            <div style="font-size:12px;font-weight:700;color:var(--heading);">Ekspor Session JSON Akun Terhubung</div>
            <div style="font-size:11px;color:#92400e;line-height:1.4;">
              Simpan file backup ini secara aman. Jangan jalankan session yang sama secara bersamaan di 2 server/perangkat berbeda sekaligus.
            </div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <select id="ig-export-account-select" class="field-control" style="flex:1;min-width:160px;height:34px;font-size:12px;"></select>
              <button type="button" class="btn-secondary" id="btn-ig-export-copy" style="height:34px;padding:0 10px;font-size:12px;">Salin JSON</button>
              <button type="button" class="btn-secondary" id="btn-ig-export-download" style="height:34px;padding:0 10px;font-size:12px;">Unduh .json</button>
            </div>
          </div>
        </div>

        <!-- Tab 3 (Admin Only): Pilih Session Tersimpan di Server -->
        @if ($isAdminUser)
          <div id="ig-panel-server" style="display:none;flex-direction:column;gap:8px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
              <span style="font-size:12px;color:var(--muted-text);">Session yang sudah tersimpan di server Aiograpi:</span>
              <button type="button" class="filter-clear-link" id="btn-ig-refresh-sessions" style="font-size:12px;">Muat Ulang</button>
            </div>
            <div id="ig-server-sessions-list" style="display:flex;flex-direction:column;gap:8px;max-height:210px;overflow-y:auto;"></div>
          </div>
        @endif

        <div id="ig-connect-error" style="display:none;padding:9px 11px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:12px;line-height:1.45;"></div>

        <div style="display:flex;justify-content:flex-end;gap:8px;border-top:1px solid var(--border-subtle);padding-top:10px;">
          <button type="button" class="btn-secondary" id="btn-ig-back">Kembali</button>
          <button type="button" class="btn-primary" id="btn-ig-submit" {{ $aiograpiConfigured ? '' : 'disabled' }}>Hubungkan Instagram</button>
        </div>
      </div>

      <!-- Step 2 (Admin): Pilih Ambil dari GOWA atau Tambah Baru -->
      @if ($isAdminUser)
      <div class="modal-body" id="connect-step-wa-choice" style="display:none;gap:14px;">
        <div style="font-size:13px;color:var(--muted-text);line-height:1.5;">
          Akun WhatsApp baru akan otomatis diberi nama sesuai workspace <strong>{{ $wsActiveName }}</strong>.
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;">
          <button type="button" class="btn-secondary" id="btn-wa-choice-back">Kembali</button>
          <button type="button" class="btn-secondary" id="btn-wa-pick-gowa">Ambil dari Akun GOWA</button>
          <button type="button" class="btn-primary" id="btn-wa-new-qr">Tambah Baru (Scan QR)</button>
        </div>
      </div>

      <!-- Step 2b (Admin): List Device dari Server GOWA -->
      <div class="modal-body" id="connect-step-gowa-list" style="display:none;gap:12px;">
        <div style="font-size:13px;font-weight:600;color:var(--heading);">Pilih Device dari Server GOWA</div>
        <div id="gowa-devices-list" style="display:flex;flex-direction:column;gap:8px;max-height:290px;overflow-y:auto;"></div>
        <div style="display:flex;justify-content:flex-end;gap:8px;border-top:1px solid var(--border-subtle);padding-top:10px;">
          <button type="button" class="btn-secondary" id="btn-gowa-list-back">Kembali</button>
        </div>
      </div>
      @endif

      <!-- Step QR & Pairing WhatsApp -->
      <div class="modal-body" id="connect-step-wa-qr" style="display:none;gap:12px;">
        <div id="wa-qr-status-text" style="font-size:13px;color:var(--muted-text);">Mempersiapkan sesi WhatsApp...</div>
        <div id="wa-qr-box" style="display:flex;align-items:center;justify-content:center;padding:14px;border:1px solid var(--border);border-radius:12px;background:#fff;min-height:210px;">
          <span style="font-size:12.5px;color:var(--muted-text);">Memuat QR Code...</span>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
          <input type="text" id="wa-pair-phone" class="field-control" placeholder="Atau masukkan No WA (cth: 62812...)" style="flex:1;height:36px;padding:0 10px;border:1px solid var(--border);border-radius:8px;font-size:12.5px;" />
          <button type="button" id="btn-wa-pair" class="btn-secondary" style="height:36px;padding:0 12px;font-size:12px;">Kode Pairing</button>
        </div>
        <div id="wa-pair-code-box" style="display:none;padding:10px;border-radius:8px;background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;font-family:'JetBrains Mono',monospace;font-size:16px;font-weight:700;text-align:center;letter-spacing:2px;"></div>
        <div id="wa-post-connect-actions" style="display:none;padding:10px 12px;border-radius:10px;background:#eff6ff;border:1px solid #bfdbfe;gap:8px;flex-direction:column;">
          <div style="font-size:12.5px;font-weight:600;color:#1e3a8a;">WhatsApp terhubung! Mau sekalian hubungkan WA Newsletter yang Anda kelola?</div>
          <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button type="button" class="btn-secondary" id="btn-wa-post-reload" style="height:32px;font-size:12px;">Nanti Saja</button>
            <button type="button" class="btn-primary" id="btn-wa-post-newsletter" style="height:32px;font-size:12px;">Pilih WA Newsletter</button>
          </div>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-wa-qr-back">Kembali</button>
          <button type="button" class="btn-secondary" id="btn-wa-qr-refresh">Refresh QR</button>
        </div>
      </div>

      <!-- Step Remote Connect Link -->
      <div class="modal-body" id="connect-step-remote" style="display:none;gap:12px;">
        <div style="font-size:13px;color:var(--muted-text);line-height:1.5;">
          Untuk akun yang login di HP atau komputer lain. Buka link di perangkat itu, pilih platform, lalu beri izin. Tidak perlu login ke TEBAR di sana.<br>
          Akunnya masuk ke workspace <strong>{{ $wsActiveName }}</strong>.
        </div>
        <div>
          <div style="font-size:12px;font-weight:600;color:var(--heading);margin-bottom:6px;">Pilih Platform (Instagram tetap via Aiograpi)</div>
          <div id="remote-platform-list" style="display:flex;flex-wrap:wrap;gap:6px;">
            <button type="button" class="remote-plat-btn is-selected" data-remote-platform="whatsapp" style="display:inline-flex;align-items:center;gap:6px;padding:6px 11px;border-radius:8px;border:1px solid #16a34a;background:#f0fdf4;color:#166534;font-size:12px;font-weight:600;cursor:pointer;">
              <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="" style="width:15px;height:15px;border-radius:9999px;object-fit:cover;" />
              <span>WhatsApp</span>
            </button>
            <button type="button" class="remote-plat-btn" data-remote-platform="all_tebar" style="display:inline-flex;align-items:center;gap:6px;padding:6px 11px;border-radius:8px;border:1px solid var(--border);background:#fff;color:var(--heading);font-size:12px;font-weight:600;cursor:pointer;">
              <span>Semua Sosmed (Tebar)</span>
            </button>
            @foreach ($tebarConnectOptions as $pKey => $pMeta)
              <button type="button" class="remote-plat-btn" data-remote-platform="{{ $pKey }}" style="display:inline-flex;align-items:center;gap:6px;padding:6px 11px;border-radius:8px;border:1px solid var(--border);background:#fff;color:var(--heading);font-size:12px;font-weight:600;cursor:pointer;">
                <span style="color:{{ $pMeta['color'] }};display:inline-flex;">@include('partials.platform-icon', ['platform' => $pKey, 'size' => 13])</span>
                <span>{{ $pMeta['label'] }}</span>
              </button>
            @endforeach
          </div>
        </div>
        <div id="remote-link-error" style="display:none;padding:8px 10px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:12px;"></div>
        <div id="remote-link-result" style="display:none;gap:8px;flex-direction:column;">
          <div style="display:flex;gap:8px;">
            <input type="text" id="remote-link-url" readonly style="flex:1;height:36px;padding:0 10px;border:1px solid var(--border);border-radius:8px;font-family:'JetBrains Mono',monospace;font-size:12px;background:#f8fafc;" />
            <button type="button" id="btn-copy-remote-link" class="btn-primary" style="height:36px;padding:0 12px;font-size:12px;">Salin</button>
          </div>
          <div id="remote-link-exp" style="font-size:11.5px;color:var(--muted-text);"></div>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-remote-back">Kembali</button>
          <button type="button" class="btn-primary" id="btn-create-remote-link">Buat link</button>
        </div>
      </div>

      <!-- Step WA Newsletter -->
      <div class="modal-body" id="connect-step-newsletter" style="display:none;gap:12px;">
        <div style="font-size:13px;color:var(--muted-text);">Pilih WA Newsletter yang Anda kelola (Admin/Owner) untuk dihubungkan ke workspace ini:</div>
        <div id="wa-newsletter-list" style="display:flex;flex-direction:column;gap:8px;max-height:280px;overflow-y:auto;"></div>
        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px;">
          <button type="button" class="btn-secondary" id="btn-nl-back">Kembali</button>
          <button type="button" class="btn-primary" id="btn-nl-done">Selesai</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal Khusus Koneksi ke-2 Instagram (Tebar API <-> Aiograpi) -->
  <div class="modal-backdrop" id="ig-dual-link-modal" role="dialog" aria-modal="true" aria-labelledby="ig-dual-link-title">
    <div class="modal-card" id="ig-dual-link-modal-card" style="max-width:500px;transition:max-width 0.18s ease;">
      <div class="modal-head">
        <div>
          <h3 id="ig-dual-link-title" style="margin:0;">Hubungkan Koneksi ke-2</h3>
          <p id="ig-dual-link-subtitle" style="margin:2px 0 0;font-size:12px;color:var(--muted-text);"></p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-dual-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <!-- Mode A: Tambah koneksi Aiograpi ke akun Tebar -->
      <div class="modal-body" id="dual-mode-add-aiograpi" style="display:none;gap:12px;">
        <div id="dual-existing-standalone-box" style="display:none;flex-direction:column;gap:8px;padding:10px 12px;border-radius:10px;background:#f0fdfa;border:1px solid #99f6e4;">
          <div style="font-size:12px;font-weight:700;color:#0f766e;">Tautkan dari Akun Aiograpi yang Sudah Ada</div>
          <div style="display:flex;gap:8px;align-items:center;">
            <select id="dual-existing-aiograpi-select" class="field-control" style="flex:1;height:34px;font-size:12.5px;"></select>
            <button type="button" class="btn-primary" id="btn-dual-pair-existing" style="height:34px;padding:0 12px;font-size:12px;flex-shrink:0;">Tautkan</button>
          </div>
        </div>

        <div class="ig-auth-tabs" role="tablist" aria-label="Metode Koneksi ke-2 Aiograpi">
          <button type="button" class="ig-auth-tab is-active" data-dual-tab="browser" style="display:inline-flex;align-items:center;gap:5px;">
            <span>Login Browser</span>
            <span style="font-size:10px;padding:1px 6px;border-radius:999px;background:#dcfce7;color:#166534;font-weight:700;">Aman</span>
          </button>
          <button type="button" class="ig-auth-tab" data-dual-tab="sessionid">Session ID</button>
          <button type="button" class="ig-auth-tab" data-dual-tab="import">Import JSON</button>
          @if ($isAdminUser)
            <button type="button" class="ig-auth-tab" data-dual-tab="server">Sesi Server</button>
          @endif
        </div>

        <div id="dual-panel-browser" style="display:flex;flex-direction:column;gap:8px;">
          <div style="font-size:11.5px;color:#047857;background:#ecfdf5;border:1px solid #a7f3d0;padding:8px 10px;border-radius:8px;line-height:1.45;">
            <strong>Direkomendasikan:</strong> Login langsung di browser server (profil Android <code>id_ID / GMT+07:00</code>); jendela otomatis ditutup saat selesai.
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
            <span id="dual-browser-status-badge" class="akun-conn-pill" style="font-size:11.5px;">Siap memulai browser login</span>
            <div style="display:flex;gap:6px;align-items:center;">
              <input type="text" id="dual-browser-proxy" class="field-control font-mono" style="width:185px;height:30px;font-size:11.5px;" placeholder="Proxy Residential ID (opsional)..." />
              <button type="button" class="btn-primary" id="btn-dual-browser-start" style="height:30px;padding:0 11px;font-size:12px;">Buka Browser IG</button>
              <button type="button" class="btn-secondary" id="btn-dual-browser-stop" style="display:none;height:30px;padding:0 10px;font-size:12px;">Tutup</button>
            </div>
          </div>

          <div id="dual-browser-stage" style="position:relative;width:100%;aspect-ratio:4/3;max-height:56vh;background:#0f172a;border:1px solid var(--border);border-radius:10px;overflow:hidden;display:flex;align-items:center;justify-content:center;outline:none;cursor:pointer;" tabindex="0">
            <img id="dual-browser-frame" alt="Live Instagram Browser" style="display:none;width:100%;height:100%;object-fit:contain;user-select:none;-webkit-user-drag:none;" draggable="false" />
            <div id="dual-browser-placeholder" style="text-align:center;color:#94a3b8;padding:18px;font-size:12.5px;line-height:1.5;">
              Klik <strong>Buka Browser IG</strong> untuk login langsung akun ini.
            </div>
          </div>

          <div id="dual-browser-controls" style="display:none;gap:6px;align-items:center;flex-wrap:wrap;">
            <input type="text" id="dual-browser-type-input" class="field-control" style="flex:1;min-width:170px;height:32px;font-size:12px;" placeholder="Ketik / tempel teks atau OTP..." />
            <button type="button" class="btn-secondary" id="btn-dual-browser-send-text" style="height:32px;padding:0 10px;font-size:12px;">Kirim Teks</button>
            <button type="button" class="btn-secondary" id="btn-dual-browser-enter" style="height:32px;padding:0 9px;font-size:11.5px;">Enter</button>
            <button type="button" class="btn-secondary" id="btn-dual-browser-tab" style="height:32px;padding:0 9px;font-size:11.5px;">Tab</button>
            <button type="button" class="btn-secondary" id="btn-dual-browser-backspace" style="height:32px;padding:0 9px;font-size:11.5px;">Backspace</button>
          </div>
        </div>

        <div id="dual-panel-sessionid" style="display:none;flex-direction:column;gap:8px;">
          <div style="font-size:11.5px;color:#92400e;background:#fffbeb;border:1px solid #fcd34d;padding:8px 10px;border-radius:8px;line-height:1.45;">
            <strong>Wajib Incognito:</strong> Ambil <code>sessionid</code> di jendela Incognito lalu langsung tutup jendela tersebut setelah terhubung agar tidak bentrok dengan fingerprint Android <code>id_ID / GMT+07:00</code>.
          </div>
          <div>
            <label for="dual-ig-sessionid" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:4px;">Cookie <code>sessionid</code> Instagram</label>
            <input type="text" id="dual-ig-sessionid" class="field-control font-mono" style="width:100%;height:36px;font-size:12px;" placeholder="Tempel cookie sessionid dari Incognito..." />
          </div>
          <div>
            <label for="dual-ig-proxy" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:4px;">Proxy Residential/Mobile Indonesia <span style="font-weight:400;color:var(--muted-text);">(opsional)</span></label>
            <input type="text" id="dual-ig-proxy" class="field-control font-mono" style="width:100%;height:34px;font-size:12px;" placeholder="http://user:pass@ip-indonesia:port" />
          </div>
          <label style="display:flex;align-items:flex-start;gap:7px;font-size:11.5px;color:var(--heading);cursor:pointer;padding:6px 8px;background:#f8fafc;border:1px solid var(--border);border-radius:8px;">
            <input type="checkbox" id="dual-ig-sid-incognito-confirm" style="margin-top:2px;flex-shrink:0;" />
            <span>Saya mengambil <code>sessionid</code> dari jendela <strong>Incognito</strong> &amp; akan langsung menutupnya.</span>
          </label>
        </div>

        <div id="dual-panel-import" style="display:none;flex-direction:column;gap:8px;">
          <div>
            <label for="dual-ig-import-file" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:4px;">Upload File <code>.json</code> Session</label>
            <input type="file" id="dual-ig-import-file" accept=".json,application/json" class="field-control" style="width:100%;padding:6px 8px;font-size:12px;" />
          </div>
          <div>
            <label for="dual-ig-import-json" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:4px;">Atau Tempel JSON Settings Session</label>
            <textarea id="dual-ig-import-json" class="field-control font-mono" style="width:100%;height:82px;padding:8px 10px;font-size:11.5px;resize:vertical;" placeholder='{"uuids": {...}, "cookies": {...}}'></textarea>
          </div>
          <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--muted-text);cursor:pointer;">
            <input type="checkbox" id="dual-ig-override-ver" />
            <span>Override versi aplikasi (<code>override_app_version</code>)</span>
          </label>
        </div>

        @if ($isAdminUser)
          <div id="dual-panel-server" style="display:none;flex-direction:column;gap:8px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
              <span style="font-size:12px;color:var(--muted-text);">Pilih sesi server yang belum terhubung:</span>
              <button type="button" class="filter-clear-link" id="btn-dual-refresh-sessions" style="font-size:12px;">Muat Ulang</button>
            </div>
            <div id="dual-server-sessions-list" style="display:flex;flex-direction:column;gap:8px;max-height:210px;overflow-y:auto;"></div>
          </div>
        @endif

        <div id="dual-connect-error" style="display:none;padding:9px 11px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:12px;line-height:1.45;"></div>

        <div style="display:flex;justify-content:flex-end;gap:8px;border-top:1px solid var(--border-subtle);padding-top:10px;">
          <button type="button" class="btn-secondary" id="btn-dual-cancel-a">Batal</button>
          <button type="button" class="btn-primary" id="btn-dual-submit-aiograpi" {{ $aiograpiConfigured ? '' : 'disabled' }}>Hubungkan (2 Koneksi)</button>
        </div>
      </div>

      <!-- Mode B: Tautkan akun Aiograpi standalone ke akun Tebar yang sudah ada -->
      <div class="modal-body" id="dual-mode-pair-tebar" style="display:none;gap:12px;">
        <div style="font-size:12.5px;color:var(--muted-text);line-height:1.5;">
          Pilih akun Instagram dari Tebar API yang ingin ditautkan agar akun ini memiliki <strong>2 koneksi</strong> (Tebar API &amp; Aiograpi).
        </div>
        <div>
          <label for="dual-pair-tebar-select" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:5px;">Akun Instagram Tebar Tujuan</label>
          <select id="dual-pair-tebar-select" class="field-control" style="width:100%;height:38px;font-size:12.5px;"></select>
        </div>
        <div id="dual-pair-error" style="display:none;padding:9px 11px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:12px;line-height:1.45;"></div>
        <div style="display:flex;justify-content:flex-end;gap:8px;border-top:1px solid var(--border-subtle);padding-top:10px;">
          <button type="button" class="btn-secondary" id="btn-dual-cancel-b">Batal</button>
          <button type="button" class="btn-primary" id="btn-dual-submit-pair">Tautkan (2 Koneksi)</button>
        </div>
      </div>
    </div>
  </div>

  <div class="action-dropdown-menu" id="row-action-menu" role="menu" aria-label="Menu Aksi Akun"></div>

  <script>
    window.__TEBAR_WA_CONNECT_URL__ = @json(route('api.whatsapp.connect'));
    window.__TEBAR_WA_GOWA_DEVICES_URL__ = @json(route('api.whatsapp.gowa-devices'));
    window.__TEBAR_WA_ATTACH_URL__ = @json(route('api.whatsapp.attach-existing'));
    window.__TEBAR_WA_BASE__ = @json(url('/api/whatsapp'));
    window.__TEBAR_WA_DELETE_BASE__ = @json(url('/whatsapp/connections'));
    window.__TEBAR_CONNECT_INVITE_URL__ = @json(route('api.connect-invites.store'));
    window.__TEBAR_CONNECT_LINK_URL__ = @json(route('api.accounts.connect-link'));
    window.__TEBAR_CONNECT_PLATFORMS__ = @json(\App\Services\TebarAccountService::TEBAR_CONNECT_PLATFORMS);
    window.__TEBAR_WA_NEWSLETTERS_AVAILABLE_URL__ = @json(route('api.whatsapp.newsletters.available'));
    window.__TEBAR_WA_NEWSLETTERS_STORE_URL__ = @json(route('api.whatsapp.newsletters.store'));
    window.__TEBAR_WORKSPACES_LIST__ = @json($workspaceContext['workspaces'] ?? []);
    window.__TEBAR_ACTIVE_WORKSPACE_ID__ = @json($payload['profile_id'] ?? ($workspaceContext['active_id'] ?? ''));
    window.__TEBAR_IS_ADMIN__ = @json($isAdminUser);
    window.__TEBAR_ACTIVE_WS_NAME__ = @json($wsActiveName);
    window.__TEBAR_IG_SESSIONS_URL__ = @json(route('api.instagram.sessions'));
    window.__TEBAR_IG_BROWSER_TICKET_URL__ = @json(route('api.instagram.browser-login.ticket'));
    window.__TEBAR_IG_CONNECT_URL__ = @json(route('api.instagram.connect'));
    window.__TEBAR_IG_BASE__ = @json(url('/api/instagram'));
    window.__TEBAR_IG_DELETE_BASE__ = @json(url('/instagram/connections'));

    (() => {
      const modal = document.getElementById('connect-account-modal');
      const modalCard = document.getElementById('connect-account-modal-card');
      const dualModalCard = document.getElementById('ig-dual-link-modal-card');
      const openBtn = document.getElementById('btn-open-connect-modal');
      const openMobileBtn = document.getElementById('btn-open-connect-modal-mobile');
      const closeBtn = document.getElementById('btn-close-connect-modal');
      const step1 = document.getElementById('connect-step-1');
      const stepTebar = document.getElementById('connect-step-tebar');
      const stepIg = document.getElementById('connect-step-instagram');
      const stepWaChoice = document.getElementById('connect-step-wa-choice');
      const stepGowaList = document.getElementById('connect-step-gowa-list');
      const stepWaQr = document.getElementById('connect-step-wa-qr');
      const stepRemote = document.getElementById('connect-step-remote');
      const stepNl = document.getElementById('connect-step-newsletter');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

      let pollTimer = null;
      let currentConnId = null;
      let igActiveTab = 'browser';

      function hideAllSteps() {
        [step1, stepTebar, stepIg, stepWaChoice, stepGowaList, stepWaQr, stepRemote, stepNl].forEach((el) => {
          if (el) el.style.display = 'none';
        });
      }

      function showStep(el) {
        hideAllSteps();
        if (el) el.style.display = 'flex';
      }

      function stopPoll() {
        if (pollTimer) {
          clearInterval(pollTimer);
          pollTimer = null;
        }
      }

      function openModal() {
        showStep(step1);
        if (modalCard) modalCard.style.maxWidth = '560px';
        modal?.classList.add('open');
      }

      function closeModal() {
        stopPoll();
        mainBrowserCtrl?.stop();
        if (modalCard) modalCard.style.maxWidth = '560px';
        modal?.classList.remove('open');
      }

      openBtn?.addEventListener('click', openModal);
      openMobileBtn?.addEventListener('click', openModal);
      closeBtn?.addEventListener('click', closeModal);
      modal?.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
      });

      // Step 1 -> WhatsApp
      document.getElementById('btn-choose-wa-direct')?.addEventListener('click', () => {
        if (window.__TEBAR_IS_ADMIN__ && stepWaChoice) {
          showStep(stepWaChoice);
        } else {
          startNewWaQr();
        }
      });

      document.getElementById('btn-wa-choice-back')?.addEventListener('click', () => showStep(step1));
      document.getElementById('btn-wa-new-qr')?.addEventListener('click', startNewWaQr);
      document.getElementById('btn-wa-pick-gowa')?.addEventListener('click', () => {
        showStep(stepGowaList);
        loadGowaDevices();
      });
      document.getElementById('btn-gowa-list-back')?.addEventListener('click', () => showStep(stepWaChoice));

      async function loadGowaDevices() {
        const listEl = document.getElementById('gowa-devices-list');
        if (!listEl) return;
        listEl.innerHTML = '<div style="font-size:13px;color:var(--muted-text);padding:12px 0;">Memuat device dari server GOWA...</div>';
        try {
          const res = await fetch(window.__TEBAR_WA_GOWA_DEVICES_URL__, { headers: { Accept: 'application/json' } });
          const data = await res.json();
          const devices = data.devices || [];
          if (!res.ok || !devices.length) {
            listEl.innerHTML = `<div style="font-size:13px;color:var(--muted-text);">${data.message || 'Belum ada device di GOWA.'}</div>`;
            return;
          }
          listEl.innerHTML = devices.map((d, i) => {
            const stateText = d.is_logged_in ? '<span style="color:#16a34a;">Logged in</span>' : '<span style="color:#b45309;">Disconnected</span>';
            const subInfo = [d.phone ? '+' + d.phone : d.device_id, stateText, d.linked_workspace_name ? 'Workspace: ' + d.linked_workspace_name : ''].filter(Boolean).join(' · ');
            return `
              <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                <div style="min-width:0;">
                  <div style="font-size:13px;font-weight:600;color:var(--heading);">${d.name || d.device_id}</div>
                  <div style="font-size:11.5px;color:var(--muted-text);">${subInfo}</div>
                </div>
                <button type="button" class="btn-primary" data-attach-idx="${i}" style="height:32px;padding:0 12px;font-size:12px;flex-shrink:0;">Hubungkan</button>
              </div>
            `;
          }).join('');

          listEl.querySelectorAll('[data-attach-idx]').forEach((b) => {
            b.addEventListener('click', async () => {
              const d = devices[Number(b.dataset.attachIdx)];
              if (!d) return;
              b.disabled = true;
              b.textContent = 'Menghubungkan...';
              const r = await fetch(window.__TEBAR_WA_ATTACH_URL__, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ device_id: d.device_id, workspace_id: window.__TEBAR_ACTIVE_WORKSPACE_ID__ }),
              });
              if (r.ok) {
                window.location.reload();
              } else {
                const err = await r.json().catch(() => ({}));
                if (typeof Swal !== 'undefined') {
                  Swal.fire({ icon: 'error', title: 'Gagal Menghubungkan', text: err.message || 'Gagal menghubungkan device.', buttonsStyling: false, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary' } });
                }
                b.disabled = false;
                b.textContent = 'Hubungkan';
              }
            });
          });
        } catch {
          listEl.innerHTML = '<div style="font-size:13px;color:#dc2626;">Gagal terhubung ke server.</div>';
        }
      }

      async function startNewWaQr() {
        showStep(stepWaQr);
        stopPoll();
        const statusEl = document.getElementById('wa-qr-status-text');
        const qrBox = document.getElementById('wa-qr-box');
        const pairBox = document.getElementById('wa-pair-code-box');
        const postBox = document.getElementById('wa-post-connect-actions');
        if (pairBox) pairBox.style.display = 'none';
        if (postBox) postBox.style.display = 'none';
        statusEl.textContent = `Membuat sesi WhatsApp untuk ${window.__TEBAR_ACTIVE_WS_NAME__}...`;
        qrBox.innerHTML = '<span style="font-size:12.5px;color:var(--muted-text);">Memuat QR Code...</span>';

        try {
          const res = await fetch(window.__TEBAR_WA_CONNECT_URL__, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ label: window.__TEBAR_ACTIVE_WS_NAME__, workspace_id: window.__TEBAR_ACTIVE_WORKSPACE_ID__ }),
          });
          const data = await res.json();
          if (!res.ok || !data.ok) {
            statusEl.textContent = data.message || 'Gagal membuat sesi WhatsApp.';
            qrBox.innerHTML = '';
            return;
          }
          currentConnId = data.connection_id;
          statusEl.textContent = 'Scan QR Code berikut dari WhatsApp di HP Anda (Perangkat Tertaut):';
          qrBox.innerHTML = data.qr_link ? `<img src="${data.qr_link}" alt="QR WhatsApp" style="max-width:210px;max-height:210px;display:block;" />` : 'QR belum tersedia.';

          pollTimer = setInterval(async () => {
            if (!currentConnId) return;
            const stRes = await fetch(`${window.__TEBAR_WA_BASE__}/${currentConnId}/status`, { headers: { Accept: 'application/json' } });
            const st = await stRes.json().catch(() => ({}));
            if (st.connected) {
              stopPoll();
              statusEl.textContent = `WhatsApp ${st.display_name || ''} berhasil terhubung!`;
              qrBox.innerHTML = '<div style="color:#16a34a;font-weight:700;font-size:14px;">Terhubung</div>';
              if (postBox) postBox.style.display = 'flex';
            }
          }, 3000);
        } catch {
          statusEl.textContent = 'Gagal menghubungi server.';
        }
      }

      document.getElementById('btn-wa-qr-back')?.addEventListener('click', () => {
        stopPoll();
        showStep(window.__TEBAR_IS_ADMIN__ && stepWaChoice ? stepWaChoice : step1);
      });

      document.getElementById('btn-wa-qr-refresh')?.addEventListener('click', async () => {
        if (!currentConnId) return startNewWaQr();
        const res = await fetch(`${window.__TEBAR_WA_BASE__}/${currentConnId}/qr`, {
          method: 'POST',
          headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok && data.qr_link) {
          document.getElementById('wa-qr-box').innerHTML = `<img src="${data.qr_link}" alt="QR WhatsApp" style="max-width:210px;max-height:210px;display:block;" />`;
        }
      });

      document.getElementById('btn-wa-pair')?.addEventListener('click', async () => {
        const phone = document.getElementById('wa-pair-phone')?.value.trim() || '';
        if (!phone || !currentConnId) return;
        const res = await fetch(`${window.__TEBAR_WA_BASE__}/${currentConnId}/pair`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ phone }),
        });
        const data = await res.json().catch(() => ({}));
        const box = document.getElementById('wa-pair-code-box');
        if (res.ok && data.pair_code && box) {
          box.style.display = 'block';
          box.textContent = data.pair_code;
        }
      });

      document.getElementById('btn-wa-post-reload')?.addEventListener('click', () => window.location.reload());
      document.getElementById('btn-wa-post-newsletter')?.addEventListener('click', () => {
        showStep(stepNl);
        loadNewsletters();
      });

      // Tebar Connect Links API (Non-Instagram Platforms)
      const tebarConnectSupported = Array.isArray(window.__TEBAR_CONNECT_PLATFORMS__)
        ? window.__TEBAR_CONNECT_PLATFORMS__
        : ['threads', 'facebook', 'tiktok', 'youtube', 'linkedin', 'linkedin_page', 'x', 'pinterest', 'discord'];
      let selectedTebarPlatforms = new Set(['threads']);

      const tebarChips = Array.from(document.querySelectorAll('[data-tebar-chip]'));
      const tebarErrEl = document.getElementById('tebar-connect-error');
      const tebarLinkBox = document.getElementById('tebar-connect-link-box');
      const tebarLinkUrl = document.getElementById('tebar-connect-link-url');
      const tebarOpenTab = document.getElementById('tebar-connect-open-tab');
      const tebarLinkExp = document.getElementById('tebar-connect-link-exp');
      const tebarNowBtn = document.getElementById('btn-tebar-connect-now');
      const tebarCopyBtn = document.getElementById('btn-tebar-connect-copy');

      function renderTebarChips() {
        tebarChips.forEach((chip) => {
          const plat = chip.getAttribute('data-tebar-chip') || '';
          const active = selectedTebarPlatforms.has(plat);
          chip.style.borderColor = active ? '#ea580c' : 'var(--border)';
          chip.style.background = active ? '#fff7ed' : '#fff';
          chip.style.color = active ? '#c2410c' : 'var(--heading)';
        });
      }

      function showTebarConnectError(msg) {
        if (!tebarErrEl) return;
        if (!msg) {
          tebarErrEl.style.display = 'none';
          tebarErrEl.textContent = '';
        } else {
          tebarErrEl.style.display = 'block';
          tebarErrEl.textContent = msg;
        }
      }

      function openTebarConnectStep(initialPlatform) {
        const key = String(initialPlatform || '').toLowerCase().trim();
        if (key === 'all' || key === 'tebar') {
          selectedTebarPlatforms = new Set(tebarConnectSupported);
        } else if (tebarConnectSupported.includes(key)) {
          selectedTebarPlatforms = new Set([key]);
        } else {
          selectedTebarPlatforms = new Set(tebarConnectSupported);
        }
        renderTebarChips();
        showTebarConnectError('');
        if (tebarLinkBox) tebarLinkBox.style.display = 'none';
        if (modalCard) modalCard.style.maxWidth = '560px';
        modal?.classList.add('open');
        showStep(stepTebar);
      }

      document.querySelectorAll('[data-tebar-connect-platform]').forEach((btn) => {
        btn.addEventListener('click', () => {
          openTebarConnectStep(btn.getAttribute('data-tebar-connect-platform'));
        });
      });

      tebarChips.forEach((chip) => {
        chip.addEventListener('click', () => {
          const plat = chip.getAttribute('data-tebar-chip') || '';
          if (!plat) return;
          if (selectedTebarPlatforms.has(plat)) {
            if (selectedTebarPlatforms.size > 1) selectedTebarPlatforms.delete(plat);
          } else {
            selectedTebarPlatforms.add(plat);
          }
          renderTebarChips();
          showTebarConnectError('');
        });
      });

      document.getElementById('btn-tebar-select-all')?.addEventListener('click', () => {
        selectedTebarPlatforms = new Set(tebarConnectSupported);
        renderTebarChips();
        showTebarConnectError('');
      });

      document.getElementById('btn-tebar-connect-back')?.addEventListener('click', () => showStep(step1));

      async function generateTebarConnectLink(redirectNow) {
        const platforms = Array.from(selectedTebarPlatforms);
        if (!platforms.length) {
          showTebarConnectError('Pilih minimal 1 platform untuk dihubungkan.');
          return;
        }
        showTebarConnectError('');
        if (tebarNowBtn) tebarNowBtn.disabled = true;
        if (tebarCopyBtn) tebarCopyBtn.disabled = true;
        const activeBtn = redirectNow ? tebarNowBtn : tebarCopyBtn;
        const origLabel = activeBtn?.textContent || '';
        if (activeBtn) activeBtn.textContent = 'Memproses...';

        try {
          const res = await fetch(window.__TEBAR_CONNECT_LINK_URL__, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              platforms,
              workspace_id: window.__TEBAR_ACTIVE_WORKSPACE_ID__,
            }),
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok || !data.url) {
            showTebarConnectError(data.message || 'Gagal membuat Tebar Connect Link.');
            return;
          }

          if (redirectNow) {
            window.location.href = data.url;
            return;
          }

          if (tebarLinkBox) tebarLinkBox.style.display = 'flex';
          if (tebarLinkUrl) tebarLinkUrl.value = data.url;
          if (tebarOpenTab) tebarOpenTab.href = data.url;
          if (tebarLinkExp) {
            tebarLinkExp.textContent = `Berlaku hingga ${data.expires_at_wib || data.expires_at || 'selesai digunakan'} (sekali pakai).`;
          }
        } catch {
          showTebarConnectError('Gagal menghubungi server aplikasi.');
        } finally {
          if (tebarNowBtn) tebarNowBtn.disabled = false;
          if (tebarCopyBtn) tebarCopyBtn.disabled = false;
          if (activeBtn && origLabel) activeBtn.textContent = origLabel;
        }
      }

      tebarNowBtn?.addEventListener('click', () => generateTebarConnectLink(true));
      tebarCopyBtn?.addEventListener('click', () => generateTebarConnectLink(false));

      document.getElementById('btn-copy-tebar-connect-link')?.addEventListener('click', async () => {
        if (!tebarLinkUrl?.value) return;
        await navigator.clipboard?.writeText(tebarLinkUrl.value).catch(() => {});
        const copyBtn = document.getElementById('btn-copy-tebar-connect-link');
        if (copyBtn) {
          copyBtn.textContent = 'Tersalin!';
          setTimeout(() => { copyBtn.textContent = 'Salin'; }, 1600);
        }
      });

      // Remote connect link (WhatsApp invite + Tebar Connect platforms)
      let remoteSelectedPlatform = 'whatsapp';
      const remotePlatBtns = Array.from(document.querySelectorAll('[data-remote-platform]'));
      const remoteErrEl = document.getElementById('remote-link-error');

      function updateRemotePlatformSelection(key) {
        remoteSelectedPlatform = key || 'whatsapp';
        remotePlatBtns.forEach((b) => {
          const isMatch = b.getAttribute('data-remote-platform') === remoteSelectedPlatform;
          if (isMatch) {
            b.style.borderColor = remoteSelectedPlatform === 'whatsapp' ? '#16a34a' : '#ea580c';
            b.style.background = remoteSelectedPlatform === 'whatsapp' ? '#f0fdf4' : '#fff7ed';
            b.style.color = remoteSelectedPlatform === 'whatsapp' ? '#166534' : '#c2410c';
          } else {
            b.style.borderColor = 'var(--border)';
            b.style.background = '#fff';
            b.style.color = 'var(--heading)';
          }
        });
        if (remoteErrEl) remoteErrEl.style.display = 'none';
      }

      remotePlatBtns.forEach((b) => {
        b.addEventListener('click', () => updateRemotePlatformSelection(b.getAttribute('data-remote-platform') || 'whatsapp'));
      });

      document.getElementById('btn-open-remote-link-step')?.addEventListener('click', () => {
        document.getElementById('remote-link-result').style.display = 'none';
        if (remoteErrEl) remoteErrEl.style.display = 'none';
        showStep(stepRemote);
      });
      document.getElementById('btn-remote-back')?.addEventListener('click', () => showStep(step1));
      document.getElementById('btn-create-remote-link')?.addEventListener('click', async () => {
        const createBtn = document.getElementById('btn-create-remote-link');
        if (remoteErrEl) remoteErrEl.style.display = 'none';
        if (createBtn) {
          createBtn.disabled = true;
          createBtn.textContent = 'Membuat link...';
        }
        try {
          let res;
          if (remoteSelectedPlatform === 'whatsapp') {
            res = await fetch(window.__TEBAR_CONNECT_INVITE_URL__, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
              body: JSON.stringify({ platform: 'whatsapp', workspace_id: window.__TEBAR_ACTIVE_WORKSPACE_ID__ }),
            });
          } else {
            const plats = remoteSelectedPlatform === 'all_tebar' ? tebarConnectSupported : [remoteSelectedPlatform];
            res = await fetch(window.__TEBAR_CONNECT_LINK_URL__, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
              body: JSON.stringify({ platforms: plats, workspace_id: window.__TEBAR_ACTIVE_WORKSPACE_ID__ }),
            });
          }
          const data = await res.json().catch(() => ({}));
          if (res.ok && data.url) {
            document.getElementById('remote-link-result').style.display = 'flex';
            document.getElementById('remote-link-url').value = data.url;
            document.getElementById('remote-link-exp').textContent = `Berlaku hingga ${data.expires_at_wib || data.expires_at || '24 jam'}`;
          } else if (remoteErrEl) {
            remoteErrEl.style.display = 'block';
            remoteErrEl.textContent = data.message || 'Gagal membuat link koneksi.';
          }
        } catch {
          if (remoteErrEl) {
            remoteErrEl.style.display = 'block';
            remoteErrEl.textContent = 'Gagal menghubungi server.';
          }
        } finally {
          if (createBtn) {
            createBtn.disabled = false;
            createBtn.textContent = 'Buat link';
          }
        }
      });
      document.getElementById('btn-copy-remote-link')?.addEventListener('click', () => {
        const el = document.getElementById('remote-link-url');
        if (!el) return;
        navigator.clipboard?.writeText(el.value);
        const copyBtn = document.getElementById('btn-copy-remote-link');
        if (copyBtn) {
          copyBtn.textContent = 'Tersalin!';
          setTimeout(() => { copyBtn.textContent = 'Salin'; }, 1500);
        }
      });

      // WA Newsletter picker
      async function loadNewsletters() {
        const nlList = document.getElementById('wa-newsletter-list');
        if (!nlList) return;
        nlList.innerHTML = '<div style="font-size:13px;color:var(--muted-text);padding:12px 0;">Memuat daftar newsletter dari GOWA...</div>';
        try {
          const res = await fetch(window.__TEBAR_WA_NEWSLETTERS_AVAILABLE_URL__, { headers: { Accept: 'application/json' } });
          const data = await res.json();
          const items = data.newsletters || [];
          if (!items.length) {
            nlList.innerHTML = '<div style="font-size:13px;color:var(--muted-text);padding:12px 0;">Tidak ditemukan newsletter dengan role Admin/Owner pada perangkat WA yang aktif.</div>';
            return;
          }
          nlList.innerHTML = items.map((item, idx) => `
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
              <div style="display:flex;align-items:center;gap:10px;min-width:0;">
                ${item.avatar_url
                  ? `<img src="${item.avatar_url}" alt="" style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0;">`
                  : `<div style="width:34px;height:34px;border-radius:50%;background:#e2e8f0;color:#334155;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">${(item.name || 'N').charAt(0).toUpperCase()}</div>`
                }
                <div style="min-width:0;">
                  <div style="font-size:13px;font-weight:600;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${item.name}</div>
                  <div style="font-size:11.5px;color:var(--muted-text);">${item.device_label} · ${item.role}</div>
                </div>
              </div>
              <button type="button" class="${item.already_added ? 'btn-secondary' : 'btn-primary'}" data-nl-idx="${idx}" ${item.already_added ? 'disabled' : ''} style="height:32px;padding:0 12px;font-size:12px;flex-shrink:0;">
                ${item.already_added ? 'Sudah terhubung' : 'Hubungkan'}
              </button>
            </div>
          `).join('');

          nlList.querySelectorAll('[data-nl-idx]').forEach((b) => {
            b.addEventListener('click', async () => {
              const item = items[Number(b.dataset.nlIdx)];
              if (!item) return;
              b.disabled = true;
              b.textContent = 'Menghubungkan...';
              const saveRes = await fetch(window.__TEBAR_WA_NEWSLETTERS_STORE_URL__, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({
                  connection_id: item.connection_id,
                  newsletter_jid: item.newsletter_jid,
                  name: item.name,
                  avatar_url: item.avatar_url || null,
                }),
              });
              if (saveRes.ok) {
                b.className = 'btn-secondary';
                b.textContent = 'Sudah terhubung';
              } else {
                const err = await saveRes.json().catch(() => ({}));
                if (typeof Swal !== 'undefined') {
                  Swal.fire({ icon: 'error', title: 'Gagal Menghubungkan', text: err.message || 'Gagal menghubungkan newsletter.', buttonsStyling: false, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary' } });
                }
                b.disabled = false;
                b.textContent = 'Hubungkan';
              }
            });
          });
        } catch {
          nlList.innerHTML = '<div style="font-size:13px;color:#dc2626;padding:12px 0;">Gagal memuat daftar newsletter.</div>';
        }
      }

      document.getElementById('btn-choose-wa-newsletter')?.addEventListener('click', () => {
        if (document.getElementById('btn-choose-wa-newsletter')?.disabled) return;
        showStep(stepNl);
        loadNewsletters();
      });
      document.getElementById('btn-nl-back')?.addEventListener('click', () => showStep(step1));
      document.getElementById('btn-nl-done')?.addEventListener('click', () => window.location.reload());

      // Instagram (Aiograpi) Standalone Connect
      const igExportSection = document.getElementById('ig-export-section');
      const igExportSelect = document.getElementById('ig-export-account-select');
      const igErrorEl = document.getElementById('ig-connect-error');
      const igSubmitBtn = document.getElementById('btn-ig-submit');
      const igTabs = Array.from(document.querySelectorAll('[data-ig-tab]'));
      const igPanels = {
        sessionid: document.getElementById('ig-panel-sessionid'),
        browser: document.getElementById('ig-panel-browser'),
        import: document.getElementById('ig-panel-import'),
        server: document.getElementById('ig-panel-server'),
      };

      function createWssBrowserLoginController(opts) {
        const badgeEl = document.getElementById(opts.badgeId);
        const startBtn = document.getElementById(opts.startBtnId);
        const stopBtn = document.getElementById(opts.stopBtnId);
        const proxyInput = document.getElementById(opts.proxyInputId);
        const stageEl = document.getElementById(opts.stageId);
        const frameEl = document.getElementById(opts.frameId);
        const placeholderEl = document.getElementById(opts.placeholderId);
        const controlsEl = document.getElementById(opts.controlsId);
        const hintEl = opts.hintId ? document.getElementById(opts.hintId) : null;
        const typeInput = document.getElementById(opts.typeInputId);
        const sendTextBtn = document.getElementById(opts.sendTextBtnId);
        const enterBtn = document.getElementById(opts.enterBtnId);
        const tabBtn = document.getElementById(opts.tabBtnId);
        const backspaceBtn = document.getElementById(opts.backspaceBtnId);
        const reloadIgBtn = opts.reloadIgBtnId ? document.getElementById(opts.reloadIgBtnId) : null;

        let ws = null;
        let streamW = 1024;
        let streamH = 768;
        let lastMoveAt = 0;

        function setBadge(text, tone = 'neutral') {
          if (!badgeEl) return;
          badgeEl.textContent = text;
          badgeEl.className = 'akun-conn-pill' + (tone === 'ok' ? ' is-ok' : (tone === 'warn' ? ' is-warn' : ''));
        }

        function setError(msg) {
          const target = opts.getErrorEl?.();
          if (!target) return;
          target.style.display = msg ? 'block' : 'none';
          target.textContent = msg || '';
        }

        function setRunningUi(running) {
          if (startBtn) startBtn.style.display = running ? 'none' : '';
          if (stopBtn) stopBtn.style.display = running ? '' : 'none';
          if (controlsEl) controlsEl.style.display = running ? 'flex' : 'none';
          if (hintEl) hintEl.style.display = running ? 'block' : 'none';
          if (frameEl) frameEl.style.display = running ? 'block' : 'none';
          if (placeholderEl) placeholderEl.style.display = running ? 'none' : 'block';
        }

        function sendMsg(payload) {
          if (ws && ws.readyState === WebSocket.OPEN) {
            ws.send(JSON.stringify(payload));
          }
        }

        function stop(quiet = false) {
          if (ws) {
            try {
              if (ws.readyState === WebSocket.OPEN) {
                ws.send(JSON.stringify({ type: 'close' }));
              }
              ws.close();
            } catch {}
            ws = null;
          }
          setRunningUi(false);
          if (!quiet) setBadge('Siap memulai browser login', 'neutral');
        }

        function computeCoords(e) {
          const target = frameEl && frameEl.style.display !== 'none' ? frameEl : stageEl;
          if (!target) return { x: 0, y: 0 };
          const rect = target.getBoundingClientRect();
          if (!rect.width || !rect.height) return { x: 0, y: 0 };
          const rx = (e.clientX - rect.left) / rect.width;
          const ry = (e.clientY - rect.top) / rect.height;
          return {
            x: Math.max(0, Math.min(streamW - 1, Math.round(rx * streamW))),
            y: Math.max(0, Math.min(streamH - 1, Math.round(ry * streamH))),
          };
        }

        async function start() {
          stop(true);
          setError('');
          if (startBtn) startBtn.disabled = true;
          setBadge('Membuat tiket sesi browser...', 'warn');

          try {
            const linkTarget = opts.getLinkTarget?.() || null;
            const reloginSession = opts.getReloginSession?.() || null;
            const proxy = proxyInput?.value.trim() || '';
            const res = await fetch(window.__TEBAR_IG_BROWSER_TICKET_URL__, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
              body: JSON.stringify({
                workspace_id: window.__TEBAR_ACTIVE_WORKSPACE_ID__ || '',
                session_name: reloginSession || null,
                tebar_account_id: linkTarget?.id || null,
                tebar_username: linkTarget?.username ? String(linkTarget.username).replace(/^@/, '') : null,
                proxy: proxy || null,
                width: streamW,
                height: streamH,
              }),
            });
            const ticketData = await res.json().catch(() => ({}));
            if (!res.ok || !ticketData.ok || !ticketData.ws_url) {
              throw new Error(ticketData.message || 'Gagal meminta tiket browser login.');
            }

            streamW = Number(ticketData.width || 1024);
            streamH = Number(ticketData.height || 768);
            const activeSessionName = ticketData.session_name;

            setRunningUi(true);
            setBadge('Membuka Chromium headless...', 'warn');

            ws = new WebSocket(ticketData.ws_url);

            ws.onmessage = async (ev) => {
              let msg;
              try { msg = JSON.parse(ev.data); } catch { return; }

              if (msg.type === 'frame' && msg.data && frameEl) {
                frameEl.src = 'data:image/jpeg;base64,' + msg.data;
              } else if (msg.type === 'status') {
                if (msg.status === 'launching') setBadge('Meluncurkan browser Instagram...', 'warn');
                else if (msg.status === 'ready') {
                  setBadge('Siap — silakan login Instagram di layar', 'ok');
                  stageEl?.focus();
                } else if (msg.status === 'saving') {
                  setBadge('Menyimpan session Instagram...', 'warn');
                }
              } else if (msg.type === 'login_success') {
                setBadge(`Login berhasil (@${msg.username || activeSessionName}) — menautkan...`, 'ok');
                const targetSession = msg.session_name || activeSessionName;
                if (ws) {
                  try { ws.close(); } catch {}
                  ws = null;
                }
                try {
                  await sendIgConnectRequest({
                    mode: 'browser_login',
                    session_name: targetSession,
                    proxy: proxy || null,
                  }, linkTarget);
                } catch (err) {
                  setRunningUi(false);
                  setError(err.message || 'Login berhasil di server tetapi gagal menyimpan ke workspace.');
                  setBadge('Gagal menautkan ke workspace', 'warn');
                }
              } else if (msg.type === 'error') {
                setError(msg.detail || 'Browser login mengalami error.');
                stop(true);
                setBadge('Koneksi browser terputus', 'warn');
              }
            };

            ws.onerror = () => {
              setError('Koneksi WebSocket ke server Aiograpi gagal.');
              stop(true);
              setBadge('Koneksi WebSocket gagal', 'warn');
            };

            ws.onclose = () => {
              ws = null;
            };
          } catch (err) {
            setRunningUi(false);
            setError(err.message || 'Gagal memulai browser login.');
            setBadge('Gagal memulai browser', 'warn');
          } finally {
            if (startBtn) startBtn.disabled = false;
          }
        }

        startBtn?.addEventListener('click', start);
        stopBtn?.addEventListener('click', () => stop(false));

        stageEl?.addEventListener('mousedown', (e) => {
          if (!ws || ws.readyState !== WebSocket.OPEN) return;
          e.preventDefault();
          stageEl.focus();
          const { x, y } = computeCoords(e);
          const btnMap = { 0: 'left', 1: 'middle', 2: 'right' };
          sendMsg({ type: 'click', x, y, button: btnMap[e.button] || 'left', clickCount: e.detail >= 2 ? 2 : 1 });
        });

        stageEl?.addEventListener('mousemove', (e) => {
          if (!ws || ws.readyState !== WebSocket.OPEN) return;
          const now = performance.now();
          if (now - lastMoveAt < 50) return;
          lastMoveAt = now;
          const { x, y } = computeCoords(e);
          sendMsg({ type: 'move', x, y });
        });

        stageEl?.addEventListener('wheel', (e) => {
          if (!ws || ws.readyState !== WebSocket.OPEN) return;
          e.preventDefault();
          sendMsg({ type: 'wheel', deltaX: Math.round(e.deltaX), deltaY: Math.round(e.deltaY) });
        }, { passive: false });

        stageEl?.addEventListener('keydown', (e) => {
          if (!ws || ws.readyState !== WebSocket.OPEN) return;
          if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'v') return;
          e.preventDefault();
          if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
            sendMsg({ type: 'type', text: e.key });
          } else {
            const allowedSpecial = ['Enter', 'Backspace', 'Tab', 'Escape', 'Delete', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'];
            if (allowedSpecial.includes(e.key)) {
              sendMsg({ type: 'key', key: e.key });
            }
          }
        });

        stageEl?.addEventListener('paste', (e) => {
          if (!ws || ws.readyState !== WebSocket.OPEN) return;
          const pasted = e.clipboardData?.getData('text') || '';
          if (pasted) {
            e.preventDefault();
            sendMsg({ type: 'type', text: pasted });
          }
        });

        const sendHelperText = () => {
          const val = typeInput?.value || '';
          if (!val || !ws || ws.readyState !== WebSocket.OPEN) return;
          sendMsg({ type: 'type', text: val });
          typeInput.value = '';
          stageEl?.focus();
        };
        sendTextBtn?.addEventListener('click', sendHelperText);
        typeInput?.addEventListener('keydown', (e) => {
          if (e.key === 'Enter') {
            e.preventDefault();
            sendHelperText();
          }
        });
        enterBtn?.addEventListener('click', () => { sendMsg({ type: 'key', key: 'Enter' }); stageEl?.focus(); });
        tabBtn?.addEventListener('click', () => { sendMsg({ type: 'key', key: 'Tab' }); stageEl?.focus(); });
        backspaceBtn?.addEventListener('click', () => { sendMsg({ type: 'key', key: 'Backspace' }); stageEl?.focus(); });
        reloadIgBtn?.addEventListener('click', () => { sendMsg({ type: 'goto', url: 'https://www.instagram.com/accounts/login/' }); stageEl?.focus(); });

        return { stop };
      }

      let reloginTargetAcc = null;
      const reloginBannerEl = document.getElementById('ig-relogin-banner');
      const reloginBannerTextEl = document.getElementById('ig-relogin-banner-text');

      function setReloginTarget(accOrNull) {
        reloginTargetAcc = accOrNull || null;
        if (reloginBannerEl && reloginBannerTextEl) {
          if (reloginTargetAcc) {
            const handle = String(reloginTargetAcc.username || reloginTargetAcc.display_name || reloginTargetAcc.aiograpi_session_name || '').replace(/^@+/, '');
            reloginBannerTextEl.innerHTML = `<strong>Login Ulang Instagram:</strong> <code>@${handle}</code> &middot; Sesi akan diperbarui ke koneksi yang sama.`;
            reloginBannerEl.style.display = 'flex';
          } else {
            reloginBannerEl.style.display = 'none';
          }
        }
      }

      document.getElementById('btn-ig-clear-relogin')?.addEventListener('click', () => setReloginTarget(null));

      const mainBrowserCtrl = createWssBrowserLoginController({
        badgeId: 'ig-browser-status-badge',
        startBtnId: 'btn-ig-browser-start',
        stopBtnId: 'btn-ig-browser-stop',
        proxyInputId: 'ig-browser-proxy',
        stageId: 'ig-browser-stage',
        frameId: 'ig-browser-frame',
        placeholderId: 'ig-browser-placeholder',
        controlsId: 'ig-browser-controls',
        hintId: 'ig-browser-hint',
        typeInputId: 'ig-browser-type-input',
        sendTextBtnId: 'btn-ig-browser-send-text',
        enterBtnId: 'btn-ig-browser-enter',
        tabBtnId: 'btn-ig-browser-tab',
        backspaceBtnId: 'btn-ig-browser-backspace',
        reloadIgBtnId: 'btn-ig-browser-reload-ig',
        getErrorEl: () => igErrorEl,
        getLinkTarget: () => null,
        getReloginSession: () => reloginTargetAcc?.aiograpi_session_name || null,
      });

      function showIgError(msg) {
        if (!igErrorEl) return;
        if (!msg) {
          igErrorEl.style.display = 'none';
          igErrorEl.textContent = '';
        } else {
          igErrorEl.style.display = 'block';
          igErrorEl.textContent = msg;
        }
      }

      function populateIgExportOptions() {
        const rawList = Array.isArray(window.__TEBAR_DATA__?.accounts) ? window.__TEBAR_DATA__.accounts : [];
        if (igExportSection && igExportSelect) {
          const igAiAccounts = rawList.filter((a) => a.platform === 'instagram' && a.has_aiograpi_connection && a.aiograpi_connection_id);
          if (igAiAccounts.length > 0) {
            igExportSection.style.display = 'flex';
            igExportSelect.innerHTML = igAiAccounts.map((a) =>
              `<option value="${a.aiograpi_connection_id}">${a.username || a.display_name} (${a.display_name})</option>`
            ).join('');
          } else {
            igExportSection.style.display = 'none';
            igExportSelect.innerHTML = '';
          }
        }
      }

      async function handleExportResponse(fetchUrl, actionMode, errorTargetEl = igErrorEl) {
        if (errorTargetEl) { errorTargetEl.style.display = 'none'; errorTargetEl.textContent = ''; }
        try {
          const r = await fetch(fetchUrl, { headers: { Accept: 'application/json' } });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) {
            throw new Error(d.message || 'Gagal mengekspor session JSON.');
          }
          const jsonStr = JSON.stringify({ session_name: d.session_name, settings: d.settings }, null, 2);
          if (actionMode === 'download') {
            const blob = new Blob([jsonStr], { type: 'application/json' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = `${d.session_name || 'instagram-session'}.json`;
            a.click();
            URL.revokeObjectURL(a.href);
          } else {
            await navigator.clipboard?.writeText(jsonStr);
            if (typeof Swal !== 'undefined') {
              Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'JSON session disalin ke clipboard', showConfirmButton: false, timer: 2200, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' } });
            }
          }
        } catch (err) {
          if (errorTargetEl) {
            errorTargetEl.style.display = 'block';
            errorTargetEl.textContent = err.message || 'Gagal mengekspor session JSON.';
          }
        }
      }

      document.getElementById('btn-ig-export-copy')?.addEventListener('click', () => {
        const id = igExportSelect?.value;
        if (id) handleExportResponse(`${window.__TEBAR_IG_BASE__}/${id}/export`, 'copy');
      });
      document.getElementById('btn-ig-export-download')?.addEventListener('click', () => {
        const id = igExportSelect?.value;
        if (id) handleExportResponse(`${window.__TEBAR_IG_BASE__}/${id}/export`, 'download');
      });

      function switchIgTab(tab) {
        if (tab === 'server' && !window.__TEBAR_IS_ADMIN__) {
          tab = 'sessionid';
        }
        if (igActiveTab === 'browser' && tab !== 'browser') {
          mainBrowserCtrl?.stop();
        }
        igActiveTab = tab;
        showIgError('');
        igTabs.forEach((b) => b.classList.toggle('is-active', b.getAttribute('data-ig-tab') === tab));
        Object.entries(igPanels).forEach(([k, el]) => {
          if (el) el.style.display = k === tab ? 'flex' : 'none';
        });
        if (modalCard) {
          modalCard.style.maxWidth = tab === 'browser' ? '820px' : '500px';
        }
        if (igSubmitBtn) {
          igSubmitBtn.style.display = (tab === 'server' || tab === 'browser') ? 'none' : '';
        }
        if (tab === 'server') {
          loadServerSessionsInto(document.getElementById('ig-server-sessions-list'), (s) => submitIgConnect({ mode: 'server_session', session_name: s.session_name }), true, igErrorEl);
        }
      }

      igTabs.forEach((b) => {
        b.addEventListener('click', () => switchIgTab(b.getAttribute('data-ig-tab') || 'sessionid'));
      });

      async function loadServerSessionsInto(listEl, onConnectSession, showExportBtn, errTargetEl) {
        if (!listEl) return;
        listEl.innerHTML = '<div style="font-size:12.5px;color:var(--muted-text);padding:10px 0;">Memuat daftar session dari Aiograpi...</div>';
        try {
          const wsParam = encodeURIComponent(window.__TEBAR_ACTIVE_WORKSPACE_ID__ || '');
          const res = await fetch(`${window.__TEBAR_IG_SESSIONS_URL__}?workspace_id=${wsParam}`, { headers: { Accept: 'application/json' } });
          const data = await res.json().catch(() => ({}));
          const sessions = data.sessions || [];
          if (!res.ok || !data.ok) {
            listEl.innerHTML = `<div style="font-size:12.5px;color:#b91c1c;">${data.message || 'Gagal memuat daftar session.'}</div>`;
            return;
          }
          if (!sessions.length) {
            listEl.innerHTML = '<div style="font-size:12.5px;color:var(--muted-text);">Belum ada session tersimpan di server Aiograpi.</div>';
            return;
          }

          listEl.innerHTML = sessions.map((s, idx) => {
            const isLinked = Boolean(s.is_linked);
            const inActiveWs = Boolean(s.linked_in_active_workspace);
            const statusPill = isLinked
              ? (inActiveWs
                  ? '<span class="akun-conn-pill is-ok">Sudah Terhubung</span>'
                  : `<span class="akun-conn-pill is-warn">Terhubung: ${s.linked_workspace_name || 'Workspace lain'}</span>`)
              : '<span class="akun-conn-pill">Belum Terhubung</span>';
            const badges = [
              s.is_loaded ? '<span style="color:#047857;">Loaded</span>' : '<span>Idle</span>',
              s.linked_username ? '@' + s.linked_username : '',
              s.linked_tebar_account_id ? '2 Koneksi (Tebar)' : '',
            ].filter(Boolean).join(' · ');

            const exportBtnHtml = showExportBtn
              ? `<button type="button" class="btn-secondary" data-ig-srv-export="${idx}" style="height:30px;padding:0 10px;font-size:11.5px;">Ekspor</button>`
              : '';
            const connectBtnHtml = isLinked
              ? `<button type="button" class="btn-secondary" disabled title="Satu sesi server hanya bisa terhubung ke 1 workspace" style="height:30px;padding:0 11px;font-size:11.5px;opacity:0.7;cursor:not-allowed;">${inActiveWs ? 'Terhubung' : 'Dipakai'}</button>`
              : `<button type="button" class="btn-primary" data-ig-srv-idx="${idx}" style="height:30px;padding:0 11px;font-size:12px;">Hubungkan</button>`;

            return `
              <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px 11px;border:1px solid var(--border);border-radius:10px;${isLinked ? 'background:#f8fafc;' : ''}">
                <div style="min-width:0;flex:1;">
                  <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                    <span class="font-mono" style="font-size:12.5px;font-weight:700;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${s.session_name}</span>
                    ${statusPill}
                  </div>
                  <div style="font-size:11px;color:var(--muted-text);margin-top:2px;">${badges}</div>
                </div>
                <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                  ${exportBtnHtml}
                  ${connectBtnHtml}
                </div>
              </div>
            `;
          }).join('');

          listEl.querySelectorAll('[data-ig-srv-export]').forEach((btn) => {
            btn.addEventListener('click', () => {
              const s = sessions[Number(btn.dataset.igSrvExport)];
              if (!s) return;
              handleExportResponse(`${window.__TEBAR_IG_SESSIONS_URL__}/${encodeURIComponent(s.session_name)}/export`, 'download', errTargetEl);
            });
          });

          listEl.querySelectorAll('[data-ig-srv-idx]').forEach((btn) => {
            btn.addEventListener('click', async () => {
              const s = sessions[Number(btn.dataset.igSrvIdx)];
              if (!s) return;
              btn.disabled = true;
              btn.textContent = 'Menghubungkan...';
              if (errTargetEl) { errTargetEl.style.display = 'none'; errTargetEl.textContent = ''; }
              try {
                await onConnectSession(s);
              } catch (err) {
                if (errTargetEl) {
                  errTargetEl.style.display = 'block';
                  errTargetEl.textContent = err.message || 'Gagal menghubungkan session.';
                }
                btn.disabled = false;
                btn.textContent = 'Hubungkan';
              }
            });
          });
        } catch {
          listEl.innerHTML = '<div style="font-size:12.5px;color:#b91c1c;">Gagal menghubungi server.</div>';
        }
      }

      document.getElementById('btn-ig-refresh-sessions')?.addEventListener('click', () => {
        loadServerSessionsInto(document.getElementById('ig-server-sessions-list'), (s) => submitIgConnect({ mode: 'server_session', session_name: s.session_name }), true, igErrorEl);
      });

      async function sendIgConnectRequest(extraPayload, linkTarget = null) {
        const activeSessionReuse = !linkTarget && reloginTargetAcc?.aiograpi_session_name ? reloginTargetAcc.aiograpi_session_name : null;
        let res;
        if (extraPayload instanceof FormData) {
          extraPayload.append('workspace_id', window.__TEBAR_ACTIVE_WORKSPACE_ID__ || '');
          if (activeSessionReuse && !extraPayload.get('session_name')) {
            extraPayload.append('session_name', activeSessionReuse);
          }
          if (linkTarget?.id) extraPayload.append('tebar_account_id', linkTarget.id);
          if (linkTarget?.username) extraPayload.append('tebar_username', String(linkTarget.username).replace(/^@/, ''));

          res = await fetch(window.__TEBAR_IG_CONNECT_URL__, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: extraPayload,
          });
        } else {
          res = await fetch(window.__TEBAR_IG_CONNECT_URL__, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              ...extraPayload,
              session_name: extraPayload?.session_name || activeSessionReuse || undefined,
              workspace_id: window.__TEBAR_ACTIVE_WORKSPACE_ID__ || '',
              tebar_account_id: linkTarget?.id || null,
              tebar_username: linkTarget?.username ? String(linkTarget.username).replace(/^@/, '') : null,
            }),
          });
        }

        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          throw new Error(data.message || 'Gagal menghubungkan akun Instagram.');
        }

        const usedMode = extraPayload instanceof FormData ? extraPayload.get('mode') : extraPayload?.mode;
        if (usedMode === 'sessionid' && typeof Swal !== 'undefined') {
          await Swal.fire({
            icon: 'success',
            title: 'Instagram Terhubung!',
            text: 'Segera tutup jendela browser Incognito tempat Anda menyalin sessionid agar tidak bentrok dengan sesi Android Aiograpi.',
            confirmButtonText: 'Saya Mengerti',
            buttonsStyling: false,
            customClass: {
              popup: 'tebar-swal-popup',
              title: 'tebar-swal-title',
              htmlContainer: 'tebar-swal-html',
              actions: 'tebar-swal-actions',
              confirmButton: 'btn-primary',
            },
          });
        }
        window.location.reload();
      }

      function submitIgConnect(extraPayload) {
        return sendIgConnectRequest(extraPayload, null);
      }

      igSubmitBtn?.addEventListener('click', async () => {
        showIgError('');
        igSubmitBtn.disabled = true;
        const origText = igSubmitBtn.textContent;
        igSubmitBtn.textContent = 'Menghubungkan...';

        try {
          if (igActiveTab === 'sessionid') {
            const sessionid = document.getElementById('ig-sessionid')?.value.trim() || '';
            const proxy = document.getElementById('ig-proxy-sid')?.value.trim() || '';
            const confirmedIncognito = Boolean(document.getElementById('ig-sid-incognito-confirm')?.checked);
            if (!confirmedIncognito) {
              throw new Error('Centang konfirmasi bahwa sessionid diambil lewat jendela Incognito dan akan langsung ditutup.');
            }
            await submitIgConnect({ mode: 'sessionid', sessionid, proxy: proxy || null });
          } else if (igActiveTab === 'import') {
            const fileInput = document.getElementById('ig-import-file');
            const file = fileInput?.files?.[0] || null;
            const rawJson = document.getElementById('ig-import-json')?.value.trim() || '';
            const overrideVer = Boolean(document.getElementById('ig-override-app-ver')?.checked);

            if (file) {
              const fd = new FormData();
              fd.append('mode', 'import_file');
              fd.append('session_file', file);
              fd.append('override_app_version', overrideVer ? '1' : '0');
              await submitIgConnect(fd);
            } else {
              await submitIgConnect({
                mode: 'import_json',
                settings_json: rawJson,
                override_app_version: overrideVer,
              });
            }
          }
        } catch (err) {
          showIgError(err.message || 'Gagal menghubungkan akun Instagram.');
        } finally {
          igSubmitBtn.disabled = false;
          igSubmitBtn.textContent = origText;
        }
      });

      function openIgStep(reloginAcc = null) {
        setReloginTarget(reloginAcc);
        populateIgExportOptions();
        switchIgTab('browser');
        showStep(stepIg);
        modal?.classList.add('open');
      }

      window.__TEBAR_OPEN_IG_RELOGIN__ = (accOrKey) => {
        let targetAcc = null;
        if (accOrKey && typeof accOrKey === 'object') {
          targetAcc = accOrKey;
        } else if (typeof accOrKey === 'string' && accOrKey.trim() !== '') {
          const needle = accOrKey.trim().replace(/^@+/, '').toLowerCase();
          const rawList = Array.isArray(window.__TEBAR_DATA__?.accounts) ? window.__TEBAR_DATA__.accounts : [];
          targetAcc = rawList.find((a) => (
            a.platform === 'instagram'
            && a.has_aiograpi_connection
            && (
              String(a.username || '').replace(/^@+/, '').toLowerCase() === needle
              || String(a.aiograpi_session_name || '').toLowerCase() === needle
            )
          )) || null;
        }
        openIgStep(targetAcc);
      };

      document.getElementById('btn-choose-ig-aiograpi')?.addEventListener('click', () => openIgStep(reloginTargetAcc));
      document.getElementById('btn-ig-back')?.addEventListener('click', () => {
        mainBrowserCtrl?.stop();
        setReloginTarget(null);
        if (modalCard) modalCard.style.maxWidth = '500px';
        showStep(step1);
      });

      // Dedicated Dual-Connection Modal (#ig-dual-link-modal)
      const dualModal = document.getElementById('ig-dual-link-modal');
      const dualTitleEl = document.getElementById('ig-dual-link-title');
      const dualSubEl = document.getElementById('ig-dual-link-subtitle');
      const dualModeAddEl = document.getElementById('dual-mode-add-aiograpi');
      const dualModePairEl = document.getElementById('dual-mode-pair-tebar');
      const dualAddErrEl = document.getElementById('dual-connect-error');
      const dualPairErrEl = document.getElementById('dual-pair-error');
      const dualSubmitBtn = document.getElementById('btn-dual-submit-aiograpi');
      const dualPairBtn = document.getElementById('btn-dual-submit-pair');
      const dualTabs = Array.from(document.querySelectorAll('[data-dual-tab]'));
      const dualPanels = {
        sessionid: document.getElementById('dual-panel-sessionid'),
        browser: document.getElementById('dual-panel-browser'),
        import: document.getElementById('dual-panel-import'),
        server: document.getElementById('dual-panel-server'),
      };

      let dualActiveTab = 'sessionid';
      let dualTargetTebarAcc = null;
      let dualTargetAiConn = null;

      const dualBrowserCtrl = createWssBrowserLoginController({
        badgeId: 'dual-browser-status-badge',
        startBtnId: 'btn-dual-browser-start',
        stopBtnId: 'btn-dual-browser-stop',
        proxyInputId: 'dual-browser-proxy',
        stageId: 'dual-browser-stage',
        frameId: 'dual-browser-frame',
        placeholderId: 'dual-browser-placeholder',
        controlsId: 'dual-browser-controls',
        typeInputId: 'dual-browser-type-input',
        sendTextBtnId: 'btn-dual-browser-send-text',
        enterBtnId: 'btn-dual-browser-enter',
        tabBtnId: 'btn-dual-browser-tab',
        backspaceBtnId: 'btn-dual-browser-backspace',
        getErrorEl: () => dualAddErrEl,
        getLinkTarget: () => dualTargetTebarAcc,
      });

      function closeDualModal() {
        dualBrowserCtrl?.stop();
        if (dualModalCard) dualModalCard.style.maxWidth = '500px';
        dualModal?.classList.remove('open');
        dualTargetTebarAcc = null;
        dualTargetAiConn = null;
      }

      document.getElementById('btn-close-dual-modal')?.addEventListener('click', closeDualModal);
      document.getElementById('btn-dual-cancel-a')?.addEventListener('click', closeDualModal);
      document.getElementById('btn-dual-cancel-b')?.addEventListener('click', closeDualModal);
      dualModal?.addEventListener('click', (e) => {
        if (e.target === dualModal) closeDualModal();
      });

      function switchDualTab(tab) {
        if (tab === 'server' && !window.__TEBAR_IS_ADMIN__) tab = 'sessionid';
        if (dualActiveTab === 'browser' && tab !== 'browser') {
          dualBrowserCtrl?.stop();
        }
        dualActiveTab = tab;
        if (dualAddErrEl) { dualAddErrEl.style.display = 'none'; dualAddErrEl.textContent = ''; }
        dualTabs.forEach((b) => b.classList.toggle('is-active', b.getAttribute('data-dual-tab') === tab));
        Object.entries(dualPanels).forEach(([k, el]) => {
          if (el) el.style.display = k === tab ? 'flex' : 'none';
        });
        if (dualModalCard) {
          dualModalCard.style.maxWidth = tab === 'browser' ? '820px' : '500px';
        }
        if (dualSubmitBtn) dualSubmitBtn.style.display = (tab === 'server' || tab === 'browser') ? 'none' : '';
        if (tab === 'server') {
          loadServerSessionsInto(
            document.getElementById('dual-server-sessions-list'),
            (s) => sendIgConnectRequest({ mode: 'server_session', session_name: s.session_name }, dualTargetTebarAcc),
            false,
            dualAddErrEl
          );
        }
      }

      dualTabs.forEach((b) => {
        b.addEventListener('click', () => switchDualTab(b.getAttribute('data-dual-tab') || 'sessionid'));
      });

      document.getElementById('btn-dual-refresh-sessions')?.addEventListener('click', () => {
        loadServerSessionsInto(
          document.getElementById('dual-server-sessions-list'),
          (s) => sendIgConnectRequest({ mode: 'server_session', session_name: s.session_name }, dualTargetTebarAcc),
          false,
          dualAddErrEl
        );
      });

      document.getElementById('btn-dual-pair-existing')?.addEventListener('click', async () => {
        const aiConnId = document.getElementById('dual-existing-aiograpi-select')?.value;
        if (!aiConnId || !dualTargetTebarAcc) return;
        const btn = document.getElementById('btn-dual-pair-existing');
        btn.disabled = true;
        btn.textContent = 'Menautkan...';
        try {
          const r = await fetch(`${window.__TEBAR_IG_BASE__}/${aiConnId}/link-tebar`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ tebar_account_id: dualTargetTebarAcc.id }),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) throw new Error(d.message || 'Gagal menautkan akun.');
          window.location.reload();
        } catch (err) {
          if (dualAddErrEl) { dualAddErrEl.style.display = 'block'; dualAddErrEl.textContent = err.message; }
          btn.disabled = false;
          btn.textContent = 'Tautkan';
        }
      });

      dualSubmitBtn?.addEventListener('click', async () => {
        if (!dualTargetTebarAcc) return;
        if (dualAddErrEl) { dualAddErrEl.style.display = 'none'; dualAddErrEl.textContent = ''; }
        dualSubmitBtn.disabled = true;
        const orig = dualSubmitBtn.textContent;
        dualSubmitBtn.textContent = 'Menghubungkan...';
        try {
          if (dualActiveTab === 'sessionid') {
            const sessionid = document.getElementById('dual-ig-sessionid')?.value.trim() || '';
            const proxy = document.getElementById('dual-ig-proxy')?.value.trim() || '';
            const confirmedIncognito = Boolean(document.getElementById('dual-ig-sid-incognito-confirm')?.checked);
            if (!confirmedIncognito) {
              throw new Error('Centang konfirmasi bahwa sessionid diambil lewat Incognito dan akan langsung ditutup.');
            }
            await sendIgConnectRequest({ mode: 'sessionid', sessionid, proxy: proxy || null }, dualTargetTebarAcc);
          } else if (dualActiveTab === 'import') {
            const file = document.getElementById('dual-ig-import-file')?.files?.[0] || null;
            const rawJson = document.getElementById('dual-ig-import-json')?.value.trim() || '';
            const overrideVer = Boolean(document.getElementById('dual-ig-override-ver')?.checked);
            if (file) {
              const fd = new FormData();
              fd.append('mode', 'import_file');
              fd.append('session_file', file);
              fd.append('override_app_version', overrideVer ? '1' : '0');
              await sendIgConnectRequest(fd, dualTargetTebarAcc);
            } else {
              await sendIgConnectRequest({ mode: 'import_json', settings_json: rawJson, override_app_version: overrideVer }, dualTargetTebarAcc);
            }
          }
        } catch (err) {
          if (dualAddErrEl) { dualAddErrEl.style.display = 'block'; dualAddErrEl.textContent = err.message || 'Gagal menghubungkan Aiograpi.'; }
        } finally {
          dualSubmitBtn.disabled = false;
          dualSubmitBtn.textContent = orig;
        }
      });

      dualPairBtn?.addEventListener('click', async () => {
        const tebarId = document.getElementById('dual-pair-tebar-select')?.value;
        if (!dualTargetAiConn || !tebarId) return;
        if (dualPairErrEl) { dualPairErrEl.style.display = 'none'; dualPairErrEl.textContent = ''; }
        dualPairBtn.disabled = true;
        try {
          const r = await fetch(`${window.__TEBAR_IG_BASE__}/${dualTargetAiConn.aiograpi_connection_id}/link-tebar`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ tebar_account_id: tebarId }),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) throw new Error(d.message || 'Gagal menautkan ke akun Tebar.');
          window.location.reload();
        } catch (err) {
          if (dualPairErrEl) { dualPairErrEl.style.display = 'block'; dualPairErrEl.textContent = err.message; }
        } finally {
          dualPairBtn.disabled = false;
        }
      });

      // Open dedicated modal from Tebar IG row -> Add Aiograpi (2nd connection)
      window.__TEBAR_OPEN_IG_LINK__ = (acc) => {
        const targetObj = (acc && typeof acc === 'object') ? acc : { id: String(acc || ''), username: '', display_name: '' };
        dualTargetTebarAcc = targetObj;
        dualTargetAiConn = null;
        if (dualTitleEl) dualTitleEl.textContent = 'Hubungkan Aiograpi (Koneksi 2)';
        if (dualSubEl) dualSubEl.textContent = `${targetObj.username || targetObj.display_name} (${targetObj.display_name || 'Tebar API'})`;
        if (dualModeAddEl) dualModeAddEl.style.display = 'flex';
        if (dualModePairEl) dualModePairEl.style.display = 'none';

        const rawList = Array.isArray(window.__TEBAR_DATA__?.accounts) ? window.__TEBAR_DATA__.accounts : [];
        const standaloneAi = rawList.filter((a) => a.provider === 'aiograpi_instagram' && a.aiograpi_connection_id);
        const existingBox = document.getElementById('dual-existing-standalone-box');
        const existingSelect = document.getElementById('dual-existing-aiograpi-select');
        if (existingBox && existingSelect) {
          if (standaloneAi.length > 0) {
            existingBox.style.display = 'flex';
            existingSelect.innerHTML = standaloneAi.map((a) => `<option value="${a.aiograpi_connection_id}">${a.username || a.display_name} (${a.display_name})</option>`).join('');
          } else {
            existingBox.style.display = 'none';
          }
        }

        switchDualTab('browser');
        dualModal?.classList.add('open');
      };

      // Open dedicated modal from Standalone Aiograpi IG row -> Pair to Tebar account
      window.__TEBAR_OPEN_IG_PAIR__ = (acc) => {
        dualTargetAiConn = acc;
        dualTargetTebarAcc = null;
        if (dualTitleEl) dualTitleEl.textContent = 'Tautkan ke Akun Tebar';
        if (dualSubEl) dualSubEl.textContent = `${acc.username || acc.display_name} (Aiograpi)`;
        if (dualModeAddEl) dualModeAddEl.style.display = 'none';
        if (dualModePairEl) dualModePairEl.style.display = 'flex';
        if (dualPairErrEl) { dualPairErrEl.style.display = 'none'; dualPairErrEl.textContent = ''; }

        const rawList = Array.isArray(window.__TEBAR_DATA__?.accounts) ? window.__TEBAR_DATA__.accounts : [];
        const tebarIg = rawList.filter((a) => a.platform === 'instagram' && a.has_tebar_connection && !a.has_aiograpi_connection);
        const pairSelect = document.getElementById('dual-pair-tebar-select');
        if (pairSelect) {
          pairSelect.innerHTML = tebarIg.length
            ? tebarIg.map((a) => `<option value="${a.id}">${a.username || a.display_name} (${a.display_name})</option>`).join('')
            : '<option value="">Belum ada akun Instagram Tebar yang belum tertaut</option>';
        }
        if (dualPairBtn) dualPairBtn.disabled = tebarIg.length === 0;
        dualModal?.classList.add('open');
      };

      function openConnectTarget(target, reloginKey = '') {
        const key = String(target || '').toLowerCase().trim();
        if (key === 'instagram') {
          window.__TEBAR_OPEN_IG_RELOGIN__?.(reloginKey || null);
          return;
        }
        if (tebarConnectSupported.includes(key) || key === 'tebar') {
          openTebarConnectStep(key);
          return;
        }
        openModal();
        if (key === 'whatsapp') {
          document.getElementById('btn-choose-wa-direct')?.click();
        }
      }

      document.querySelectorAll('[data-sidebar-connect]').forEach((el) => {
        el.addEventListener('click', (e) => {
          e.preventDefault();
          openConnectTarget(el.getAttribute('data-sidebar-connect'));
        });
      });

      document.querySelectorAll('[data-sidebar-relogin-ig]').forEach((el) => {
        el.addEventListener('click', (e) => {
          e.preventDefault();
          openConnectTarget('instagram', el.getAttribute('data-sidebar-relogin-ig') || '');
        });
      });

      const urlParams = new URLSearchParams(window.location.search);
      const initialConnect = urlParams.get('connect');
      const initialRelogin = urlParams.get('relogin') || '';
      if (initialConnect) {
        openConnectTarget(initialConnect, initialRelogin);
      }
    })();
  </script>
@endsection
