@extends('layouts.app')

@section('title', 'TEBAR — Ringkasan Jaringan')

@section('breadcrumb')
  <span>Beranda</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Ringkasan Jaringan</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div style="display:flex;align-items:center;gap:10px;">
      <div class="brand-mark-sm">TB</div>
      <div>
        <div style="font-size:15px;font-weight:800;letter-spacing:1px;color:var(--primary);line-height:1.1;">TEBAR</div>
        <div style="font-size:10px;font-weight:600;color:var(--muted-text);">RINGKASAN JARINGAN</div>
      </div>
    </div>
    <a href="{{ route('akun.index') }}/" class="btn-primary">Buka /akun</a>
  </header>
@endsection

@section('content')
  @php
    $accounts = $payload['accounts'] ?? [];
    $total = count($accounts);
    $active = count(array_filter($accounts, fn ($a) => $a['status'] === 'active'));
    $reauth = count(array_filter($accounts, fn ($a) => in_array($a['status'], ['expired', 'suspended'], true)));
    $offline = count(array_filter($accounts, fn ($a) => $a['status'] === 'revoked'));
    $platformsCount = count(array_unique(array_column($accounts, 'platform')));

    $grouped = [];
    foreach ($accounts as $acc) {
        $grouped[$acc['platform']]['label'] = $acc['platform_label'];
        $grouped[$acc['platform']]['css'] = $acc['platform_css'];
        $grouped[$acc['platform']]['items'][] = $acc;
    }
    $preview = array_slice($accounts, 0, 5);
  @endphp

  <div class="page-title-row">
    <h1 class="page-h1">Beranda</h1>
    <div class="page-title-actions">
      <a href="{{ route('home') }}" class="btn-secondary">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>
        <span>Muat Ulang</span>
      </a>
      <a href="{{ route('akun.index') }}/" class="btn-primary">
        <span>Kelola Akun</span>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </a>
    </div>
  </div>

  <!-- Rounded Hero Banner with Embedded Dark Status Matrix -->
  <section class="desktop-hero-card">
    <div class="hero-grid-pattern"></div>
    <div class="hero-layout">
      <div class="hero-left">
        <div>
          <div class="hero-chips">
            <span class="hero-date-chip">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              <span>{{ \Carbon\Carbon::now('Asia/Jakarta')->translatedFormat('l, d F Y · H:i') }} WIB</span>
            </span>
            <span class="hero-online-chip">
              <span class="dot"></span>
              <span>{{ $active }}/{{ $total }} akun terhubung</span>
            </span>
          </div>

          <div style="margin-top:18px;">
            <div class="hero-eyebrow">Integrasi REST API · {{ $payload['endpoint'] }}</div>
            <h2 class="hero-title">Semua kanal sosial terpantau dalam satu panel</h2>
            <p class="hero-sub">
              @if ($payload['source'] === 'live')
                Terhubung ke Tebar REST API v1 &middot; {{ $platformsCount }} platform aktif
              @elseif ($payload['source'] === 'live_error')
                Gagal memuat data dari Tebar REST API &middot; periksa API Key Anda
              @else
                Belum terhubung ke Tebar REST API &middot; klik Set API Key untuk memuat data live
              @endif
            </p>
          </div>
        </div>

        <div class="hero-kpi-grid">
          <div class="hero-kpi-tile">
            <div class="hero-kpi-label">Akun Terhubung</div>
            <div class="hero-kpi-value">{{ $active }}<span class="hero-kpi-unit">/ {{ $total }}</span></div>
            <div class="hero-kpi-foot">Status active</div>
          </div>
          <div class="hero-kpi-tile">
            <div class="hero-kpi-label">Perlu Reauth</div>
            <div class="hero-kpi-value">{{ $reauth }}<span class="hero-kpi-unit">akun</span></div>
            <div class="hero-kpi-foot">Expired / suspended</div>
          </div>
          <div class="hero-kpi-tile">
            <div class="hero-kpi-label">Platform Aktif</div>
            <div class="hero-kpi-value">{{ $platformsCount }}<span class="hero-kpi-unit">kanal</span></div>
            <div class="hero-kpi-foot">Lintas jaringan</div>
          </div>
          <div class="hero-kpi-tile">
            <div class="hero-kpi-label">Terputus</div>
            <div class="hero-kpi-value">{{ $offline }}<span class="hero-kpi-unit">akun</span></div>
            <div class="hero-kpi-foot">Status revoked</div>
          </div>
        </div>
      </div>

      <div class="hero-matrix-panel">
        <div class="hero-matrix-head">
          <span class="hero-matrix-title">Status jaringan akun</span>
          <span class="hero-matrix-meta">{{ $active }} terhubung &middot; {{ $reauth }} reauth &middot; {{ $offline }} putus</span>
        </div>

        <div class="matrix-rows">
          @forelse ($grouped as $platKey => $group)
            @php
              $okCount = count(array_filter($group['items'], fn ($a) => $a['status'] === 'active'));
            @endphp
            <div class="matrix-row">
              <div class="matrix-label">
                <span>{{ $group['label'] }}</span>
              </div>
              <div class="matrix-squares">
                @foreach ($group['items'] as $item)
                  <span class="status-sq {{ $item['square_class'] }}" title="{{ $item['display_name'] }} ({{ $item['status_label'] }})"></span>
                @endforeach
              </div>
              <div class="matrix-count">{{ $okCount }}/{{ count($group['items']) }}</div>
            </div>
          @empty
            <p style="margin:6px 0;font-size:12px;color:#94a3b8;">Belum ada akun dimuat. Hubungkan API Key untuk menampilkan matriks status platform.</p>
          @endforelse
        </div>

        <div class="matrix-legend">
          <span class="legend-item"><span class="legend-sq" style="background:#22c55e;"></span>Terhubung</span>
          <span class="legend-item"><span class="legend-sq" style="background:#f59e0b;"></span>Perlu Reauth</span>
          <span class="legend-item"><span class="legend-sq" style="background:#64748b;"></span>Terputus</span>
        </div>
      </div>
    </div>
  </section>

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </div>
      <div>
        <h2 class="section-title">Akun Terhubung Terbaru</h2>
        <p class="section-sub">Pratinjau {{ count($preview) }} akun terbaru dari endpoint /v1/accounts</p>
      </div>
    </div>
    <a href="{{ route('akun.index') }}/" style="font-size:12.5px;font-weight:600;color:var(--primary);">Lihat semua &rarr;</a>
  </div>

  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table">
        <thead>
          <tr>
            <th>Akun</th>
            <th>Platform</th>
            <th>Terhubung Sejak</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($preview as $acc)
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
                @php
                  $statusDetail = $acc['expired_reason'] ?? (($acc['permission_issues_count'] ?? 0) > 0 ? $acc['permission_issues_count'] . ' izin perlu diperiksa' : null);
                  $isIgReloginAcc = ($acc['platform'] ?? '') === 'instagram' && !empty($acc['has_aiograpi_connection']) && ($acc['status'] ?? 'active') !== 'active';
                  $cleanAccHandle = ltrim(trim((string) ($acc['username'] ?? '')), '@');
                  $reloginAccUrl = $isIgReloginAcc ? route('akun.index', array_filter(['connect' => 'instagram', 'relogin' => $cleanAccHandle !== '' && $cleanAccHandle !== '—' ? $cleanAccHandle : null])) : '';
                @endphp
                <span class="badge-status {{ $acc['badge_class'] }}{{ $statusDetail ? ' has-detail' : '' }}"@if($statusDetail) data-status-detail="{{ $statusDetail }}" data-status-title="Detail Status Akun"@if($isIgReloginAcc) data-relogin-ig-handle="{{ $cleanAccHandle }}" data-relogin-ig-session="{{ $acc['aiograpi_session_name'] ?? '' }}" data-relogin-url="{{ $reloginAccUrl }}"@endif role="button" tabindex="0"@endif>
                  <span class="dot"></span>
                  <span>{{ $acc['status_label'] }}</span>
                  @if($statusDetail)
                    <svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                  @endif
                </span>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="4" style="text-align:center;padding:32px 16px;color:var(--muted-text);">
                Belum ada akun dimuat. Set <code>TEBAR_API_KEY</code> atau klik <strong>Set API Key</strong> untuk mengambil akun dari Tebar API.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
