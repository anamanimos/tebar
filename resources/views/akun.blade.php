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
      <button type="button" class="btn-primary" data-open-api-modal>
        <span>API Key</span>
      </button>
    </div>
  </header>
@endsection

@section('content')
  @php
    $accounts = $payload['accounts'] ?? [];
    $total = count($accounts);
    $activeCount = count(array_filter($accounts, fn ($a) => $a['status'] === 'active'));
  @endphp

  <!-- Section Header promoted to replace duplicate page title + action buttons -->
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

    <div style="display:flex;align-items:center;gap:10px;">
      <span style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--success-text);">
        <span style="width:7px;height:7px;border-radius:9999px;background:var(--success-dot);"></span>
        <span id="section-ratio-text">{{ $activeCount }}/{{ $total }} terhubung</span>
      </span>
      <a href="{{ route('akun.export') }}" class="btn-secondary" style="height:32px;padding:0 11px;font-size:12px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        <span>CSV</span>
      </a>
    </div>
  </div>

  <!-- API Status Notice (shown when in unconfigured mode or when live API returns an error) -->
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

  <!-- Standard Filter Bar & Multiselect Modal -->
  @include('partials.filter-toolbar', [
    'searchId' => 'search-akun',
    'searchPlaceholder' => 'Cari nama atau @username...',
    'modalTitle' => 'Filter Daftar Akun',
  ])

  <!-- Account Table Card -->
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
              </td>
              <td>
                <div class="connected-date">{{ $acc['connected_at_formatted'] }}</div>
                <div class="connected-ago">{{ $acc['connected_at_relative'] }}</div>
              </td>
              <td>
                <span class="badge-status {{ $acc['badge_class'] }}">
                  <span class="dot"></span>
                  <span>{{ $acc['status_label'] }}</span>
                </span>
              </td>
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
@endsection
