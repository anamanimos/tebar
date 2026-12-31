@extends('layouts.app')

@section('title', 'Statistik Instagram — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Statistik</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Statistik</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Analitik akun Instagram (Aiograpi)</p>
    </div>
    <button type="button" class="btn-primary js-sync-stats" style="height:32px;padding:0 12px;font-size:12px;" @if(!$selectedAccountId) disabled @endif>
      Perbarui
    </button>
  </header>
@endsection

@section('content')
  @php
    $summary = $stats['summary'] ?? [];
    $banners = $stats['insights_banners'] ?? [];
    $chart = $stats['chart'] ?? ['labels' => [], 'posts' => [], 'followers' => [], 'dates' => []];
    $posts = $stats['posts'] ?? [];
    $pagination = $stats['posts_pagination'] ?? ['total' => 0, 'page' => 1, 'per_page' => 10, 'last_page' => 1];
    $stories = $stats['stories'] ?? [];
    $audience = $stats['audience'] ?? ['available' => false];
    $activeRange = $stats['range'] ?? '30d';
    $hasAccount = (bool) ($stats['has_account'] ?? false);
    $hasData = (bool) ($stats['has_data'] ?? false);
    $isBusiness = (bool) ($stats['is_business'] ?? false);
    $hasInsights = (bool) ($stats['has_insights'] ?? false);

    $fmtInt = static fn ($v) => $v === null ? '—' : number_format((int) $v, 0, ',', '.');
    $fmtPct = static fn ($v) => $v === null ? null : (($v > 0 ? '+' : '').number_format((float) $v, 1, ',', '.').'%');
  @endphp

  <style>
    .stats-toolbar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      margin-bottom: 14px;
    }
    .stats-range-pills {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
    }
    .stats-range-btn {
      height: 32px;
      padding: 0 12px;
      border-radius: 8px;
      border: 1px solid var(--border);
      background: var(--surface);
      color: var(--body);
      font-size: 12.5px;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 140ms ease;
    }
    .stats-range-btn:hover {
      background: var(--surface-subtle);
      color: var(--heading);
    }
    .stats-range-btn.is-active {
      background: var(--surface-blue-tint);
      border-color: var(--border-blue-tint);
      color: var(--primary);
    }
    .stats-insight-list {
      margin-bottom: 16px;
      overflow: hidden;
    }
    .stats-insight-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 11px 16px;
      border-bottom: 1px solid var(--border-subtle);
      font-size: 13px;
      color: var(--body);
    }
    .stats-insight-row:last-child {
      border-bottom: none;
    }
    .stats-insight-left {
      display: flex;
      align-items: center;
      gap: 10px;
      min-width: 0;
    }
    .stats-insight-icon {
      width: 28px;
      height: 28px;
      border-radius: 8px;
      background: var(--surface-subtle);
      border: 1px solid var(--border-subtle);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: var(--primary);
      flex-shrink: 0;
    }
    .stats-summary-primary {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      border-bottom: 1px solid var(--border-subtle);
    }
    @media (max-width: 900px) {
      .stats-summary-primary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
    @media (max-width: 520px) {
      .stats-summary-primary {
        grid-template-columns: 1fr;
      }
    }
    .stats-kpi-big {
      padding: 16px 18px;
      border-right: 1px solid var(--border-subtle);
    }
    .stats-kpi-big:last-child {
      border-right: none;
    }
    @media (max-width: 900px) {
      .stats-kpi-big {
        border-bottom: 1px solid var(--border-subtle);
      }
    }
    .stats-kpi-label {
      font-size: 12px;
      font-weight: 600;
      color: var(--muted-text);
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .stats-kpi-val {
      margin-top: 6px;
      font-family: var(--font-mono);
      font-size: 26px;
      font-weight: 700;
      letter-spacing: -0.6px;
      color: var(--heading);
    }
    .stats-kpi-delta {
      margin-top: 4px;
      font-size: 12px;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 4px;
    }
    .stats-kpi-delta.is-up { color: #15803d; }
    .stats-kpi-delta.is-down { color: #b91c1c; }
    .stats-kpi-delta.is-flat { color: var(--muted-text); }

    .stats-summary-secondary {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
      gap: 12px;
      padding: 14px 18px;
      background: var(--surface-subtle);
    }
    .stats-mini-kpi-label {
      font-size: 11.5px;
      font-weight: 600;
      color: var(--muted-text);
      display: flex;
      align-items: center;
      gap: 4px;
      flex-wrap: wrap;
    }
    .stats-mini-kpi-val {
      margin-top: 4px;
      font-family: var(--font-mono);
      font-size: 16px;
      font-weight: 700;
      color: var(--heading);
    }
    .stats-mini-tag {
      font-size: 10px;
      padding: 1px 5px;
      border-radius: 999px;
      background: var(--surface-muted);
      color: var(--muted-text);
      font-weight: 600;
    }
    .stats-chart-wrap {
      padding: 16px 18px 14px;
      position: relative;
    }
    .stats-chart-tooltip {
      position: absolute;
      pointer-events: none;
      background: #0f172a;
      color: #ffffff;
      font-size: 11.5px;
      padding: 6px 10px;
      border-radius: 8px;
      box-shadow: 0 8px 20px rgba(15, 23, 42, 0.25);
      display: none;
      z-index: 20;
      white-space: nowrap;
    }
    .stats-outlier-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 2px 8px;
      border-radius: 999px;
      font-family: var(--font-mono);
      font-size: 11.5px;
      font-weight: 700;
      background: var(--surface-muted);
      color: var(--heading);
    }
    .stats-outlier-badge.is-high {
      background: var(--success-bg);
      color: var(--success-text);
    }
    .stats-outlier-badge.is-top {
      background: var(--surface-blue-tint);
      color: var(--primary);
      border: 1px solid var(--border-blue-tint);
    }
    .stats-stories-grid {
      display: flex;
      gap: 12px;
      padding: 16px;
      overflow-x: auto;
    }
    .stats-story-card {
      width: 146px;
      flex-shrink: 0;
      border: 1px solid var(--border);
      border-radius: 10px;
      overflow: hidden;
      background: var(--surface);
      display: flex;
      flex-direction: column;
    }
    .stats-story-thumb {
      position: relative;
      height: 200px;
      background: #0f172a;
    }
    .stats-story-thumb img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .stats-story-pill {
      position: absolute;
      top: 8px;
      left: 8px;
      padding: 2px 8px;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 600;
      background: rgba(15, 23, 42, 0.78);
      color: #ffffff;
    }
    .stats-story-meta {
      padding: 9px 10px;
      font-size: 12px;
      color: var(--body);
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    .stats-audience-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 18px;
      margin-top: 16px;
    }
    @media (max-width: 960px) {
      .stats-audience-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
    @media (max-width: 520px) {
      .stats-audience-grid {
        grid-template-columns: 1fr;
      }
    }
    .stats-bar-row {
      margin-bottom: 10px;
    }
    .stats-bar-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      font-size: 12.5px;
      margin-bottom: 4px;
    }
    .stats-bar-track {
      height: 6px;
      border-radius: 999px;
      background: var(--surface-muted);
      overflow: hidden;
    }
    .stats-bar-fill {
      height: 100%;
      border-radius: 999px;
      background: var(--primary);
    }

    /* Account Switcher Dropdown (matching reference screenshot) */
    .stats-account-switcher {
      position: relative;
      display: inline-flex;
      align-items: center;
    }
    .stats-acc-trigger {
      display: inline-flex;
      align-items: center;
      gap: 12px;
      padding: 4px 8px 4px 4px;
      border: 1px solid transparent;
      border-radius: 12px;
      background: transparent;
      cursor: pointer;
      text-align: left;
      transition: background 140ms ease, border-color 140ms ease;
    }
    .stats-acc-trigger:hover,
    .stats-acc-trigger[aria-expanded="true"] {
      background: var(--surface-subtle);
      border-color: var(--border-subtle);
    }
    .stats-acc-avatar-wrap {
      position: relative;
      width: 40px;
      height: 40px;
      flex-shrink: 0;
    }
    .stats-acc-avatar {
      width: 100%;
      height: 100%;
      border-radius: 999px;
      background: var(--surface);
      border: 1px solid var(--border);
      overflow: hidden;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 13px;
      font-weight: 700;
      color: var(--heading);
    }
    .stats-acc-avatar img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .stats-acc-ig-badge {
      position: absolute;
      right: -2px;
      bottom: -2px;
      width: 16px;
      height: 16px;
      border-radius: 5px;
      background: linear-gradient(135deg, #f58529 0%, #dd2a7b 50%, #8134af 100%);
      border: 1.5px solid #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #ffffff;
    }
    .stats-acc-title-row {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }
    .stats-acc-title {
      margin: 0;
      font-size: 19px;
      font-weight: 700;
      letter-spacing: -0.4px;
      color: var(--heading);
      line-height: 1.15;
    }
    .stats-acc-chevron {
      width: 24px;
      height: 24px;
      border-radius: 7px;
      background: var(--surface-muted);
      color: var(--body);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: transform 150ms ease, background 150ms ease;
    }
    .stats-acc-trigger[aria-expanded="true"] .stats-acc-chevron {
      transform: rotate(180deg);
      background: var(--surface-blue-tint);
      color: var(--primary);
    }
    .stats-acc-sub {
      margin-top: 2px;
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 12px;
      color: var(--muted-text);
    }
    .stats-acc-popover {
      position: absolute;
      top: calc(100% + 8px);
      left: 0;
      width: 318px;
      max-width: calc(100vw - 32px);
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 14px;
      box-shadow: 0 18px 42px rgba(15, 23, 42, 0.14), 0 2px 6px rgba(15, 23, 42, 0.05);
      padding: 10px;
      z-index: 70;
      display: none;
    }
    .stats-acc-popover.is-open {
      display: block;
    }
    .stats-acc-search-wrap {
      display: flex;
      align-items: center;
      gap: 8px;
      height: 36px;
      padding: 0 11px;
      border-radius: 10px;
      border: 1.5px solid var(--border);
      background: var(--surface);
      margin-bottom: 6px;
      transition: border-color 140ms ease, box-shadow 140ms ease;
    }
    .stats-acc-search-wrap:focus-within {
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.14);
    }
    .stats-acc-search-wrap input {
      border: none;
      outline: none;
      width: 100%;
      font-size: 13px;
      color: var(--heading);
      background: transparent;
    }
    .stats-acc-search-wrap input::placeholder {
      color: var(--subtle-text);
    }
    .stats-acc-all-row {
      width: 100%;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 9px 10px;
      border: none;
      border-bottom: 1px solid var(--border-subtle);
      background: transparent;
      cursor: pointer;
      border-radius: 8px;
      margin-bottom: 4px;
      font-size: 13.5px;
      font-weight: 600;
      color: var(--heading);
      transition: background 120ms ease;
    }
    .stats-acc-all-row:hover {
      background: var(--surface-subtle);
    }
    .stats-acc-checkbox {
      width: 18px;
      height: 18px;
      border-radius: 5px;
      border: 1.5px solid #cbd5e1;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      background: #ffffff;
    }
    .stats-acc-checkbox.is-checked {
      background: var(--primary);
      border-color: var(--primary);
      color: #ffffff;
    }
    .stats-acc-list {
      max-height: 296px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 2px;
    }
    .stats-acc-item {
      width: 100%;
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 7px 10px;
      border: none;
      border-radius: 9px;
      background: transparent;
      cursor: pointer;
      text-align: left;
      transition: background 120ms ease;
    }
    .stats-acc-item:hover {
      background: var(--surface-subtle);
    }
    .stats-acc-item.is-selected {
      background: var(--surface-blue-tint);
    }
    .stats-acc-item-avatar-wrap {
      position: relative;
      width: 30px;
      height: 30px;
      flex-shrink: 0;
    }
    .stats-acc-item-avatar {
      width: 100%;
      height: 100%;
      border-radius: 999px;
      background: var(--surface-muted);
      border: 1px solid var(--border);
      overflow: hidden;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 11px;
      font-weight: 700;
      color: var(--heading);
    }
    .stats-acc-item-avatar img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .stats-acc-item-ig-badge {
      position: absolute;
      right: -2px;
      bottom: -2px;
      width: 13px;
      height: 13px;
      border-radius: 4px;
      background: linear-gradient(135deg, #f58529 0%, #dd2a7b 50%, #8134af 100%);
      border: 1.5px solid #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #ffffff;
    }
    .stats-acc-item-name {
      flex: 1;
      min-width: 0;
      font-size: 13.5px;
      font-weight: 500;
      color: var(--heading);
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .stats-acc-item.is-selected .stats-acc-item-name {
      font-weight: 700;
      color: var(--primary);
    }
  </style>

  <!-- Standard Header Bar with Custom Account Switcher Dropdown -->
  <div class="section-header-bar" style="overflow:visible;">
    @if (count($igAccounts) > 0)
      <div class="stats-account-switcher" id="stats-account-switcher">
        <button
          type="button"
          class="stats-acc-trigger"
          id="btn-stats-acc-trigger"
          aria-haspopup="listbox"
          aria-expanded="false"
        >
          <div class="stats-acc-avatar-wrap">
            <div class="stats-acc-avatar">
              @if ($isAllAccounts)
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:var(--primary);"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>
              @elseif (!empty($selectedAccount['avatar_proxy']))
                <img src="{{ $selectedAccount['avatar_proxy'] }}" alt="{{ $selectedAccount['username'] }}" />
              @else
                <span>{{ $selectedAccount['initial'] ?? 'IG' }}</span>
              @endif
            </div>
            @if (!$isAllAccounts)
              <span class="stats-acc-ig-badge" aria-hidden="true">
                <svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/></svg>
              </span>
            @endif
          </div>

          <div>
            <div class="stats-acc-title-row">
              <h1 class="stats-acc-title">
                {{ $isAllAccounts ? 'Semua akun' : ($selectedAccount['username'] ?? 'Statistik Instagram') }}
              </h1>
              <span class="stats-acc-chevron" aria-hidden="true">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
              </span>
              @if ($hasData)
                <span class="badge-type">{{ $isAllAccounts ? count($igAccounts).' Akun' : ($isBusiness ? 'Bisnis / Kreator' : 'Akun Personal') }}</span>
              @endif
            </div>
            <div class="stats-acc-sub">
              <span>Statistik Instagram</span>
              @if (!$isAllAccounts && $selectedAccount && $selectedAccount['status'] !== 'active')
                <span class="badge-status warning" style="padding:1px 7px;font-size:11px;">
                  <span class="dot"></span>
                  <span>{{ ucfirst($selectedAccount['status']) }}</span>
                </span>
              @endif
            </div>
          </div>
        </button>

        <!-- Popover Dropdown Menu -->
        <div class="stats-acc-popover" id="stats-acc-popover" role="listbox" aria-label="Pilih akun Instagram">
          <div class="stats-acc-search-wrap">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:var(--subtle-text);flex-shrink:0;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="search" id="stats-acc-search-input" placeholder="Cari akun" autocomplete="off" />
          </div>

          <button type="button" class="stats-acc-all-row js-acc-option" data-account-id="all">
            <span style="display:inline-flex;align-items:center;gap:9px;">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" style="color:var(--muted-text);"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>
              <span>Semua akun</span>
            </span>
            <span class="stats-acc-checkbox {{ $isAllAccounts ? 'is-checked' : '' }}" aria-hidden="true">
              @if ($isAllAccounts)
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
              @endif
            </span>
          </button>

          <div class="stats-acc-list" id="stats-acc-list">
            @foreach ($igAccounts as $acc)
              @php
                $isRowSel = !$isAllAccounts && (int) $selectedAccountId === (int) $acc['id'];
              @endphp
              <button
                type="button"
                class="stats-acc-item js-acc-option {{ $isRowSel ? 'is-selected' : '' }}"
                data-account-id="{{ $acc['id'] }}"
                data-search="{{ strtolower($acc['username'].' '.$acc['display_name']) }}"
                role="option"
                aria-selected="{{ $isRowSel ? 'true' : 'false' }}"
              >
                <div class="stats-acc-item-avatar-wrap">
                  <div class="stats-acc-item-avatar">
                    @if (!empty($acc['avatar_proxy']))
                      <img src="{{ $acc['avatar_proxy'] }}" alt="{{ $acc['username'] }}" loading="lazy" />
                    @else
                      <span>{{ $acc['initial'] }}</span>
                    @endif
                  </div>
                  <span class="stats-acc-item-ig-badge" aria-hidden="true">
                    <svg width="8" height="8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/></svg>
                  </span>
                </div>
                <span class="stats-acc-item-name">{{ $acc['username'] }}</span>
                @if ($acc['status'] !== 'active')
                  <span style="width:7px;height:7px;border-radius:99px;background:#f59e0b;flex-shrink:0;" title="{{ ucfirst($acc['status']) }}"></span>
                @elseif ($isRowSel)
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" style="color:var(--primary);flex-shrink:0;"><polyline points="20 6 9 17 4 12"/></svg>
                @endif
              </button>
            @endforeach
            <div id="stats-acc-no-match" style="display:none;padding:12px;text-align:center;font-size:12px;color:var(--muted-text);">
              Akun tidak ditemukan
            </div>
          </div>
        </div>
      </div>
    @else
      <div class="section-heading-group">
        <div class="section-icon-tile">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/></svg>
        </div>
        <div>
          <h1 class="section-title" style="font-size:18px;">Statistik Instagram</h1>
          <p class="section-sub">Pantau pertumbuhan followers, performa post, story aktif, dan metrik Insights via Aiograpi.</p>
        </div>
      </div>
    @endif

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <button type="button" class="btn-primary js-sync-stats" id="btn-sync-stats" style="height:34px;padding:0 14px;font-size:12.5px;gap:6px;" @if(!$selectedAccountId) disabled @endif>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>
        <span id="btn-sync-label">Perbarui</span>
      </button>
    </div>
  </div>

  @if (!$hasAccount)
    <section class="card" style="padding:34px 24px;text-align:center;">
      <strong style="display:block;font-size:15px;color:var(--heading);margin-bottom:6px;">Belum ada akun Instagram Aiograpi di workspace ini</strong>
      <p style="margin:0 0 16px;font-size:13px;color:var(--muted-text);">Hubungkan sesi Instagram Aiograpi di halaman Akun untuk mulai merekam statistik dan grafik harian.</p>
      <a href="{{ route('akun.index') }}" class="btn-primary" style="display:inline-flex;height:34px;padding:0 16px;font-size:13px;">Hubungkan Akun Instagram</a>
    </section>
  @else
    <!-- Filter Periode & Tanggal -->
    <div class="stats-toolbar">
      <div class="stats-range-pills" role="group" aria-label="Rentang waktu statistik">
        @foreach (['7d' => '7 hari', '30d' => '30 hari', '90d' => '90 hari'] as $rKey => $rLabel)
          <button type="button" class="stats-range-btn js-range-btn {{ $activeRange === $rKey ? 'is-active' : '' }}" data-range="{{ $rKey }}">
            {{ $rLabel }}
          </button>
        @endforeach
        <button type="button" class="stats-range-btn {{ $activeRange === 'custom' ? 'is-active' : '' }}" id="btn-open-date-modal">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          <span>{{ $activeRange === 'custom' ? $stats['period_label'] : 'Pilih tanggal' }}</span>
        </button>
      </div>

      <div style="font-size:12px;color:var(--muted-text);">
        @if (!empty($stats['last_synced_wib']))
          Terakhir diperbarui: <strong style="color:var(--heading);">{{ $stats['last_synced_wib'] }}</strong>
        @else
          Belum pernah disinkronkan — klik <strong>Perbarui</strong> untuk mengambil data pertama.
        @endif
      </div>
    </div>

    @if (!$hasData)
      <section class="card" style="padding:28px 20px;margin-bottom:16px;text-align:center;">
        <strong style="display:block;font-size:14.5px;color:var(--heading);margin-bottom:6px;">Snapshot statistik belum tersedia untuk {{ $selectedAccount['handle'] }}</strong>
        <p style="margin:0 0 14px;font-size:12.5px;color:var(--muted-text);">Klik <strong>Perbarui</strong> di kanan atas untuk mengambil profil, daftar postingan terbaru, story aktif, dan snapshot follower hari ini.</p>
        <button type="button" class="btn-primary js-sync-stats" style="height:34px;padding:0 16px;font-size:12.5px;">Ambil Data Statistik Sekarang</button>
      </section>
    @endif

    <!-- Actionable Insights Banner Card -->
    <section class="card stats-insight-list" aria-label="Sorotan performa">
      <div class="stats-insight-row">
        <div class="stats-insight-left">
          <span class="stats-insight-icon">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          </span>
          <span><strong style="color:var(--heading);">{{ (int) ($banners['unanswered_comments'] ?? 0) }} komentar</strong> belum dibalas pada postingan terbaru</span>
        </div>
        <a href="{{ route('posts.index') }}" class="btn-row-action" style="text-decoration:none;">Cek Post</a>
      </div>
      <div class="stats-insight-row">
        <div class="stats-insight-left">
          <span class="stats-insight-icon">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          </span>
          <span>Jam terbaik posting: <strong style="color:var(--heading);">{{ $banners['best_hour_wib'] ?: 'Belum cukup data' }}</strong></span>
        </div>
        <a href="{{ route('posts.create') }}" class="btn-row-action" style="text-decoration:none;">Buat Post Terjadwal</a>
      </div>
      @if (!empty($banners['top_post']))
        <div class="stats-insight-row">
          <div class="stats-insight-left">
            <span class="stats-insight-icon" style="color:#ea580c;background:#fff7ed;border-color:#fed7aa;">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
            </span>
            <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
              Paling ramai: <strong style="color:var(--heading);">{{ $banners['top_post']['caption'] }}</strong>
              <span style="color:var(--muted-text);margin-left:6px;">{{ number_format((int) $banners['top_post']['interactions'], 0, ',', '.') }} interaksi</span>
            </span>
          </div>
          @if (!empty($banners['top_post']['permalink']))
            <a href="{{ $banners['top_post']['permalink'] }}" target="_blank" rel="noopener noreferrer" class="btn-row-action" style="text-decoration:none;">Lihat &nearr;</a>
          @endif
        </div>
      @endif
      @if (($banners['views_delta_pct'] ?? null) !== null)
        @php $vd = (float) $banners['views_delta_pct']; @endphp
        <div class="stats-insight-row">
          <div class="stats-insight-left">
            <span class="stats-insight-icon">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
            </span>
            <span>Tayangan <strong style="color:{{ $vd >= 0 ? '#15803d' : '#b91c1c' }};">{{ $vd > 0 ? '+' : '' }}{{ number_format($vd, 1, ',', '.') }}%</strong> dibanding periode sebelumnya</span>
          </div>
        </div>
      @endif
    </section>

    <!-- Ringkasan Section -->
    <section class="card" style="margin-bottom:16px;overflow:hidden;" aria-label="Ringkasan statistik">
      <div class="card-header" style="padding:13px 18px;border-bottom:1px solid var(--border-subtle);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
        <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Ringkasan</h2>
        <span style="font-size:12px;color:var(--muted-text);">{{ $stats['period_label'] }} &middot; dibanding {{ $stats['prev_label'] }}</span>
      </div>

      <div class="stats-summary-primary">
        <div class="stats-kpi-big">
          <div class="stats-kpi-label">Post</div>
          <div class="stats-kpi-val">{{ $fmtInt($summary['posts'] ?? 0) }}</div>
          @php $pDelta = $summary['posts_delta_pct'] ?? null; @endphp
          <div class="stats-kpi-delta {{ $pDelta === null ? 'is-flat' : ($pDelta >= 0 ? 'is-up' : 'is-down') }}">
            {{ $pDelta === null ? 'Total tersinkron: '.$fmtInt($summary['posts_total_all'] ?? 0) : $fmtPct($pDelta) }}
          </div>
        </div>

        <div class="stats-kpi-big">
          <div class="stats-kpi-label">Followers</div>
          <div class="stats-kpi-val">{{ $fmtInt($summary['followers'] ?? 0) }}</div>
          @php $fDelta = $summary['followers_delta'] ?? null; @endphp
          <div class="stats-kpi-delta {{ $fDelta === null ? 'is-flat' : ($fDelta >= 0 ? 'is-up' : 'is-down') }}">
            @if ($fDelta === null)
              Menunggu snapshot harian
            @else
              {{ $fDelta > 0 ? '+' : '' }}{{ number_format($fDelta, 0, ',', '.') }} pada periode
            @endif
          </div>
        </div>

        <div class="stats-kpi-big">
          <div class="stats-kpi-label">
            <span>Tayangan</span>
            @if (!$hasInsights)<span class="stats-mini-tag">Video/Reels</span>@endif
          </div>
          <div class="stats-kpi-val">{{ $fmtInt($summary['views'] ?? 0) }}</div>
          @php $vDelta = $summary['views_delta_pct'] ?? null; @endphp
          <div class="stats-kpi-delta {{ $vDelta === null ? 'is-flat' : ($vDelta >= 0 ? 'is-up' : 'is-down') }}">
            {{ $vDelta === null ? 'Belum ada pembanding' : $fmtPct($vDelta) }}
          </div>
        </div>

        <div class="stats-kpi-big">
          <div class="stats-kpi-label">Engagement rate</div>
          <div class="stats-kpi-val">{{ number_format((float) ($summary['engagement_rate'] ?? 0), 2, ',', '.') }}%</div>
          @php $eDelta = $summary['engagement_delta_pct'] ?? null; @endphp
          <div class="stats-kpi-delta {{ $eDelta === null ? 'is-flat' : ($eDelta >= 0 ? 'is-up' : 'is-down') }}">
            {{ $eDelta === null ? 'Rata-rata per post' : $fmtPct($eDelta) }}
          </div>
        </div>
      </div>

      <div class="stats-summary-secondary">
        <div>
          <div class="stats-mini-kpi-label">Jangkauan @if(!$isBusiness)<span class="stats-mini-tag">Bisnis</span>@endif</div>
          <div class="stats-mini-kpi-val">{{ $fmtInt($summary['reach'] ?? null) }}</div>
        </div>
        <div>
          <div class="stats-mini-kpi-label">Interaksi</div>
          <div class="stats-mini-kpi-val">{{ $fmtInt($summary['interactions'] ?? 0) }}</div>
        </div>
        <div>
          <div class="stats-mini-kpi-label">Suka</div>
          <div class="stats-mini-kpi-val">{{ $fmtInt($summary['likes'] ?? 0) }}</div>
        </div>
        <div>
          <div class="stats-mini-kpi-label">Komentar</div>
          <div class="stats-mini-kpi-val">{{ $fmtInt($summary['comments'] ?? 0) }}</div>
        </div>
        <div>
          <div class="stats-mini-kpi-label">Disimpan @if(!$isBusiness)<span class="stats-mini-tag">Bisnis</span>@endif</div>
          <div class="stats-mini-kpi-val">{{ $fmtInt($summary['saves'] ?? null) }}</div>
        </div>
        <div>
          <div class="stats-mini-kpi-label">Dibagikan @if(!$isBusiness)<span class="stats-mini-tag">Bisnis</span>@endif</div>
          <div class="stats-mini-kpi-val">{{ $fmtInt($summary['shares'] ?? null) }}</div>
        </div>
        <div>
          <div class="stats-mini-kpi-label">Klik profil @if(!$isBusiness)<span class="stats-mini-tag">Bisnis</span>@endif</div>
          <div class="stats-mini-kpi-val">{{ $fmtInt($summary['profile_clicks'] ?? null) }}</div>
        </div>
        <div>
          <div class="stats-mini-kpi-label">Follower baru</div>
          <div class="stats-mini-kpi-val">{{ $summary['new_followers'] !== null ? '+'.$fmtInt($summary['new_followers']) : '—' }}</div>
        </div>
      </div>
    </section>

    <!-- Dampak Konten Chart -->
    <section class="card" style="margin-bottom:16px;" aria-label="Grafik dampak konten">
      <div class="card-header" style="padding:13px 18px;border-bottom:1px solid var(--border-subtle);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
        <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Dampak konten</h2>
        <span style="font-size:12px;color:var(--muted-text);">Post per hari dan jumlah followers</span>
      </div>

      <div style="padding:14px 18px 0;display:flex;align-items:center;gap:22px;flex-wrap:wrap;">
        <div>
          <div style="font-size:11.5px;color:var(--muted-text);display:flex;align-items:center;gap:6px;">
            <span style="width:8px;height:8px;border-radius:99px;background:var(--primary);display:inline-block;"></span>
            <span>Post dalam periode</span>
          </div>
          <div style="font-family:var(--font-mono);font-size:20px;font-weight:700;color:var(--heading);margin-top:2px;">{{ $fmtInt($chart['total_posts'] ?? 0) }}</div>
        </div>
        <div>
          <div style="font-size:11.5px;color:var(--muted-text);display:flex;align-items:center;gap:6px;">
            <span style="width:8px;height:8px;border-radius:99px;background:#16a34a;display:inline-block;"></span>
            <span>Followers terkini</span>
          </div>
          <div style="font-family:var(--font-mono);font-size:20px;font-weight:700;color:var(--heading);margin-top:2px;">{{ $fmtInt($chart['latest_followers'] ?? 0) }}</div>
        </div>
      </div>

      <div class="stats-chart-wrap" id="stats-chart-wrap">
        <div class="stats-chart-tooltip" id="stats-chart-tooltip"></div>
        <div id="stats-chart-canvas" style="width:100%;min-height:210px;"></div>
      </div>
    </section>

    <!-- Performa per post -->
    <section class="card" style="margin-bottom:16px;" aria-label="Performa per post">
      <div class="card-header" style="padding:13px 18px;border-bottom:1px solid var(--border-subtle);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
        <div>
          <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Performa per post</h2>
          <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Semua post dalam periode &middot; {{ $pagination['total'] }} post ditemukan</p>
        </div>

        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <select id="stats-post-sort" class="field-control" style="width:170px;height:32px;font-size:12.5px;" aria-label="Urutkan post">
            <option value="newest" {{ ($stats['sort'] ?? 'newest') === 'newest' ? 'selected' : '' }}>Terbaru</option>
            <option value="outlier" {{ ($stats['sort'] ?? '') === 'outlier' ? 'selected' : '' }}>Outlier Tertinggi</option>
            <option value="interactions" {{ ($stats['sort'] ?? '') === 'interactions' ? 'selected' : '' }}>Interaksi Tertinggi</option>
            <option value="views" {{ ($stats['sort'] ?? '') === 'views' ? 'selected' : '' }}>Tayangan Tertinggi</option>
          </select>

          <label class="search-box" style="width:220px;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="search" id="stats-post-search" value="{{ $stats['q'] ?? '' }}" placeholder="Cari caption post..." autocomplete="off" />
          </label>
        </div>
      </div>

      <div class="table-wrap">
        <table class="hidro-table" @if(count($posts) === 0) style="display:none;" @endif>
          <thead>
            <tr>
              <th style="width:42px;">#</th>
              <th>Post</th>
              <th>Outlier</th>
              <th>Interaksi</th>
              <th>Komentar</th>
              <th>Eng. rate</th>
              <th>Tayangan</th>
              <th>+Follower</th>
              <th class="col-actions"></th>
            </tr>
          </thead>
          <tbody>
            @php
              $rowOffset = (((int) ($pagination['page'] ?? 1)) - 1) * ((int) ($pagination['per_page'] ?? 10));
            @endphp
            @foreach ($posts as $idx => $post)
              @php
                $outlier = (float) ($post['outlier_score'] ?? 1);
                $outlierCls = $outlier >= 5.0 ? 'is-top' : ($outlier >= 2.0 ? 'is-high' : '');
              @endphp
              <tr>
                <td style="font-family:var(--font-mono);color:var(--muted-text);font-size:12px;">{{ $rowOffset + $idx + 1 }}</td>
                <td style="min-width:280px;max-width:440px;">
                  <div style="display:flex;align-items:center;gap:10px;">
                    <div style="width:42px;height:42px;border-radius:8px;overflow:hidden;background:var(--surface-muted);flex-shrink:0;display:flex;align-items:center;justify-content:center;border:1px solid var(--border-subtle);">
                      @if (!empty($post['thumbnail_proxy']))
                        <img src="{{ $post['thumbnail_proxy'] }}" alt="Post" style="width:100%;height:100%;object-fit:cover;display:block;" loading="lazy" />
                      @else
                        <span style="font-size:11px;font-weight:700;color:var(--muted-text);">{{ strtoupper(substr($post['type_label'], 0, 2)) }}</span>
                      @endif
                    </div>
                    <div style="min-width:0;">
                      <div style="font-size:13px;font-weight:600;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:360px;">
                        {{ $post['caption_short'] }}
                      </div>
                      <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">
                        {{ $post['taken_at_wib'] }} &middot; {{ $post['type_label'] }}
                        @if ($isAllAccounts && !empty($post['account_handle']))
                          &middot; <strong style="color:var(--heading);">{{ $post['account_handle'] }}</strong>
                        @endif
                        @if ((int) ($post['unanswered_comments'] ?? 0) > 0)
                          &middot; <span style="color:#b45309;font-weight:600;">{{ $post['unanswered_comments'] }} blm dibalas</span>
                        @endif
                      </div>
                    </div>
                  </div>
                </td>
                <td>
                  <span class="stats-outlier-badge {{ $outlierCls }}">{{ number_format($outlier, 1, ',', '.') }}x</span>
                </td>
                <td style="font-family:var(--font-mono);font-weight:600;">{{ number_format((int) $post['interactions'], 0, ',', '.') }}</td>
                <td style="font-family:var(--font-mono);">{{ number_format((int) $post['comments'], 0, ',', '.') }}</td>
                <td style="font-family:var(--font-mono);">{{ number_format((float) $post['engagement_rate'], 2, ',', '.') }}%</td>
                <td style="font-family:var(--font-mono);">{{ $post['views'] > 0 ? number_format((int) $post['views'], 0, ',', '.') : '—' }}</td>
                <td style="font-family:var(--font-mono);">{{ $post['follow_gain'] !== null ? '+'.number_format((int) $post['follow_gain'], 0, ',', '.') : '—' }}</td>
                <td class="col-actions">
                  @if (!empty($post['permalink']))
                    <a href="{{ $post['permalink'] }}" target="_blank" rel="noopener noreferrer" class="btn-icon" title="Buka di Instagram" style="width:28px;height:28px;">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    </a>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>

        @if (count($posts) === 0)
          <div class="empty-state">
            <strong>Belum ada postingan pada periode ini</strong>
            <span>Ubah rentang tanggal atau klik <strong>Perbarui</strong> untuk menyinkronkan postingan terbaru dari Aiograpi.</span>
          </div>
        @endif
      </div>

      @if ((int) ($pagination['total'] ?? 0) > 0)
        @php
          $curPage = (int) $pagination['page'];
          $lastPage = max(1, (int) $pagination['last_page']);
          $perPage = (int) $pagination['per_page'];
        @endphp
        <div class="table-footer">
          <div>
            Menampilkan halaman {{ $curPage }} dari {{ $lastPage }} ({{ $pagination['total'] }} post)
          </div>
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--muted-text);">
              <span>Per halaman</span>
              <select id="stats-per-page" class="field-control" style="width:70px;height:30px;padding:0 8px;font-size:12px;">
                @foreach ([10, 25, 50] as $pp)
                  <option value="{{ $pp }}" {{ $perPage === $pp ? 'selected' : '' }}>{{ $pp }}</option>
                @endforeach
              </select>
            </label>
            <div class="posts-page-numbers" role="navigation" aria-label="Halaman performa post" @if($lastPage <= 1) hidden @endif>
              @for ($p = 1; $p <= min($lastPage, 7); $p++)
                <button type="button" class="posts-page-btn js-stats-page {{ $p === $curPage ? 'is-active' : '' }}" data-page="{{ $p }}">{{ $p }}</button>
              @endfor
              @if ($lastPage > 7)
                <button type="button" class="posts-page-btn js-stats-page {{ $curPage === $lastPage ? 'is-active' : '' }}" data-page="{{ $lastPage }}">{{ $lastPage }}</button>
              @endif
            </div>
          </div>
        </div>
      @endif
    </section>

    <!-- Story Aktif -->
    <section class="card" style="margin-bottom:16px;" aria-label="Story aktif">
      <div class="card-header" style="padding:13px 18px;border-bottom:1px solid var(--border-subtle);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
        <div style="display:flex;align-items:center;gap:8px;">
          <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Story aktif</h2>
          <span class="badge-type">{{ count($stories) }}</span>
        </div>
        <span style="font-size:12px;color:var(--muted-text);">Diambil langsung dari Story aktif akun &amp; penonton (`story_viewers`)</span>
      </div>

      @if (count($stories) > 0)
        <div class="stats-stories-grid">
          @foreach ($stories as $st)
            <div class="stats-story-card">
              <div class="stats-story-thumb">
                @if (!empty($st['thumbnail_proxy']))
                  <img src="{{ $st['thumbnail_proxy'] }}" alt="Story {{ $st['story_pk'] }}" loading="lazy" />
                @endif
                <span class="stats-story-pill">{{ $st['remaining_label'] }}</span>
              </div>
              <div class="stats-story-meta">
                <div><strong style="font-family:var(--font-mono);color:var(--heading);">{{ number_format((int) ($st['viewer_count'] ?? 0), 0, ',', '.') }}</strong> tayangan</div>
                <div style="font-size:11px;color:var(--muted-text);">
                  {{ $st['taken_at_wib'] }}
                  @if ($isAllAccounts && !empty($st['account_handle']))
                    &middot; {{ $st['account_handle'] }}
                  @endif
                </div>
                <button type="button" class="btn-secondary js-story-viewers" data-story-pk="{{ $st['story_pk'] }}" data-account-id="{{ $st['account_id'] ?? $selectedAccountId }}" style="height:26px;font-size:11.5px;margin-top:4px;width:100%;">
                  Lihat Penonton
                </button>
              </div>
            </div>
          @endforeach
        </div>
      @else
        <div style="padding:22px 18px;font-size:12.5px;color:var(--muted-text);">
          Tidak ada Story aktif saat ini (atau klik <strong>Perbarui</strong> untuk memeriksa Story terbaru).
        </div>
      @endif
    </section>

    <!-- Audiens Section (Adaptif Personal vs Bisnis/Kreator) -->
    <section class="card" style="padding:0;" aria-label="Demografi audiens">
      <div class="card-header" style="padding:13px 18px;border-bottom:1px solid var(--border-subtle);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
        <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Audiens</h2>
        <span style="font-size:12px;color:var(--muted-text);">
          {{ !empty($audience['available']) ? 'Insights akun Bisnis/Kreator dari Aiograpi' : 'Khusus akun Instagram Bisnis / Kreator' }}
        </span>
      </div>

      <div style="padding:16px 18px;">
        @if (!empty($audience['available']))
          @if (($audience['follower_pct'] ?? null) !== null || ($audience['non_follower_pct'] ?? null) !== null)
            @php
              $nonFol = (float) ($audience['non_follower_pct'] ?? 0);
              $fol = (float) ($audience['follower_pct'] ?? max(0, 100 - $nonFol));
            @endphp
            <div style="margin-bottom:14px;">
              <div style="font-size:14px;font-weight:700;color:var(--heading);margin-bottom:8px;">
                {{ number_format($fol, 0) }}% Follower &middot; {{ number_format($nonFol, 0) }}% Bukan Follower
              </div>
              <div style="height:8px;border-radius:999px;background:var(--surface-muted);overflow:hidden;display:flex;">
                <div style="width:{{ min(100, $nonFol) }}%;background:#16a34a;"></div>
                <div style="width:{{ min(100, $fol) }}%;background:var(--primary);"></div>
              </div>
            </div>
          @endif

          <div class="stats-audience-grid">
            @foreach ([
              'countries' => 'Negara',
              'cities' => 'Kota',
              'ages' => 'Umur',
              'genders' => 'Gender',
            ] as $aKey => $aTitle)
              <div>
                <div style="font-size:12px;font-weight:700;color:var(--muted-text);margin-bottom:8px;">{{ $aTitle }}</div>
                @forelse (($audience[$aKey] ?? []) as $row)
                  <div class="stats-bar-row">
                    <div class="stats-bar-head">
                      <span style="color:var(--heading);">{{ $row['label'] }}</span>
                      <strong style="font-family:var(--font-mono);font-size:12px;">{{ number_format((float) $row['pct'], 1, ',', '.') }}%</strong>
                    </div>
                    <div class="stats-bar-track">
                      <div class="stats-bar-fill" style="width:{{ min(100, max(2, (float) $row['pct'])) }}%;"></div>
                    </div>
                  </div>
                @empty
                  <div style="font-size:12px;color:var(--muted-text);">Belum ada data</div>
                @endforelse
              </div>
            @endforeach
          </div>
        @else
          <div style="display:flex;align-items:flex-start;gap:10px;padding:12px 14px;border-radius:10px;background:var(--surface-subtle);border:1px solid var(--border-subtle);font-size:12.5px;color:var(--body);">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:var(--primary);flex-shrink:0;margin-top:2px;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
            <div>
              <strong style="display:block;color:var(--heading);margin-bottom:2px;">Data Audiens &amp; Insights Lanjutan tidak tersedia</strong>
              <span>{{ $audience['reason'] ?? 'Akun Instagram Personal tidak menyediakan endpoint insights_account. Statistik dasar di atas tetap tampil penuh.' }}</span>
            </div>
          </div>
        @endif
      </div>
    </section>

    <p style="margin:12px 2px 0;font-size:11.5px;color:var(--muted-text);">
      Grafik pertumbuhan followers harian terakumulasi otomatis setiap 6 jam &amp; saat tombol <strong>Perbarui</strong> diklik (WIB).
    </p>
  @endif

  <!-- Modal Pilih Tanggal Custom -->
  <div class="modal-backdrop" id="stats-date-modal" role="dialog" aria-modal="true" aria-labelledby="stats-date-modal-title">
    <div class="modal-card" style="max-width:420px;">
      <div class="modal-head">
        <h3 id="stats-date-modal-title">Pilih Rentang Tanggal</h3>
        <button type="button" class="btn-icon js-close-date-modal" style="width:30px;height:30px;" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body">
        <div class="field-group">
          <label for="stats-start-date">Tanggal Mulai (WIB)</label>
          <input type="date" id="stats-start-date" class="field-control" value="{{ $stats['start_date'] ?? '' }}" />
        </div>
        <div class="field-group">
          <label for="stats-end-date">Tanggal Selesai (WIB)</label>
          <input type="date" id="stats-end-date" class="field-control" value="{{ $stats['end_date'] ?? '' }}" />
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn-secondary js-close-date-modal">Batal</button>
        <button type="button" class="btn-primary" id="btn-apply-date-range">Terapkan</button>
      </div>
    </div>
  </div>

  <!-- Modal Penonton Story -->
  <div class="modal-backdrop" id="story-viewers-modal" role="dialog" aria-modal="true" aria-labelledby="story-viewers-title">
    <div class="modal-card" style="max-width:440px;">
      <div class="modal-head">
        <h3 id="story-viewers-title">Penonton Story</h3>
        <button type="button" class="btn-icon js-close-viewers-modal" style="width:30px;height:30px;" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" id="story-viewers-body" style="max-height:380px;overflow-y:auto;"></div>
      <div class="modal-foot">
        <button type="button" class="btn-secondary js-close-viewers-modal">Tutup</button>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const baseUrl = @json(route('statistics.index'));
      const syncUrl = @json(route('api.statistics.sync'));
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const selectedAccountId = @json($selectedAccountId);
      const chartData = @json($chart);

      const state = {
        account_id: selectedAccountId || '',
        range: @json($activeRange),
        start_date: @json($stats['start_date'] ?? ''),
        end_date: @json($stats['end_date'] ?? ''),
        sort: @json($stats['sort'] ?? 'newest'),
        q: @json($stats['q'] ?? ''),
        per_page: @json((int) ($pagination['per_page'] ?? 10)),
        page: @json((int) ($pagination['page'] ?? 1)),
      };

      const swalTheme = {
        buttonsStyling: false,
        customClass: {
          popup: 'tebar-swal-popup',
          title: 'tebar-swal-title',
          htmlContainer: 'tebar-swal-html',
          actions: 'tebar-swal-actions',
          confirmButton: 'btn-primary',
          cancelButton: 'btn-secondary',
        },
      };

      function navigateWithState(overrides = {}) {
        const next = { ...state, ...overrides };
        const params = new URLSearchParams();
        if (next.account_id) params.set('account_id', next.account_id);
        if (next.range) params.set('range', next.range);
        if (next.range === 'custom' && next.start_date && next.end_date) {
          params.set('start_date', next.start_date);
          params.set('end_date', next.end_date);
        }
        if (next.sort && next.sort !== 'newest') params.set('sort', next.sort);
        if (next.q) params.set('q', next.q);
        if (next.per_page && Number(next.per_page) !== 10) params.set('per_page', next.per_page);
        if (next.page && Number(next.page) > 1) params.set('page', next.page);
        window.location.href = baseUrl + (params.toString() ? '?' + params.toString() : '');
      }

      // Custom Account Switcher Popover
      const accSwitcher = document.getElementById('stats-account-switcher');
      const accTrigger = document.getElementById('btn-stats-acc-trigger');
      const accPopover = document.getElementById('stats-acc-popover');
      const accSearchInput = document.getElementById('stats-acc-search-input');
      const accNoMatch = document.getElementById('stats-acc-no-match');

      const closeAccPopover = () => {
        accPopover?.classList.remove('is-open');
        accTrigger?.setAttribute('aria-expanded', 'false');
      };

      accTrigger?.addEventListener('click', (e) => {
        e.stopPropagation();
        const willOpen = !accPopover?.classList.contains('is-open');
        if (willOpen) {
          accPopover?.classList.add('is-open');
          accTrigger.setAttribute('aria-expanded', 'true');
          setTimeout(() => accSearchInput?.focus(), 40);
        } else {
          closeAccPopover();
        }
      });

      document.addEventListener('click', (e) => {
        if (accSwitcher && !accSwitcher.contains(e.target)) {
          closeAccPopover();
        }
      });

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeAccPopover();
      });

      accSearchInput?.addEventListener('input', (e) => {
        const term = String(e.target.value || '').trim().toLowerCase();
        let visible = 0;
        document.querySelectorAll('#stats-acc-list .js-acc-option').forEach((btn) => {
          const hay = btn.dataset.search || '';
          const show = term === '' || hay.includes(term);
          btn.style.display = show ? 'flex' : 'none';
          if (show) visible++;
        });
        if (accNoMatch) accNoMatch.style.display = visible === 0 ? 'block' : 'none';
      });

      document.querySelectorAll('.js-acc-option').forEach((btn) => {
        btn.addEventListener('click', () => {
          closeAccPopover();
          navigateWithState({ account_id: btn.dataset.accountId || '', page: 1 });
        });
      });

      document.querySelectorAll('.js-range-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          navigateWithState({ range: btn.dataset.range, page: 1 });
        });
      });

      document.getElementById('stats-post-sort')?.addEventListener('change', (e) => {
        navigateWithState({ sort: e.target.value, page: 1 });
      });

      document.getElementById('stats-per-page')?.addEventListener('change', (e) => {
        navigateWithState({ per_page: e.target.value, page: 1 });
      });

      document.querySelectorAll('.js-stats-page').forEach((btn) => {
        btn.addEventListener('click', () => {
          navigateWithState({ page: btn.dataset.page });
        });
      });

      let searchTimer = null;
      document.getElementById('stats-post-search')?.addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
          navigateWithState({ q: e.target.value.trim(), page: 1 });
        }, 420);
      });

      // Custom date modal
      const dateModal = document.getElementById('stats-date-modal');
      document.getElementById('btn-open-date-modal')?.addEventListener('click', () => {
        dateModal?.classList.add('open');
      });
      document.querySelectorAll('.js-close-date-modal').forEach((b) => {
        b.addEventListener('click', () => dateModal?.classList.remove('open'));
      });
      document.getElementById('btn-apply-date-range')?.addEventListener('click', () => {
        const s = document.getElementById('stats-start-date')?.value || '';
        const e = document.getElementById('stats-end-date')?.value || '';
        if (!s || !e) return;
        dateModal?.classList.remove('open');
        navigateWithState({ range: 'custom', start_date: s, end_date: e, page: 1 });
      });

      // Sync ("Perbarui")
      document.querySelectorAll('.js-sync-stats').forEach((btn) => {
        btn.addEventListener('click', async () => {
          if (!selectedAccountId) return;
          document.querySelectorAll('.js-sync-stats').forEach((b) => b.setAttribute('disabled', 'disabled'));
          const lbl = document.getElementById('btn-sync-label');
          if (lbl) lbl.textContent = 'Memperbarui...';

          try {
            const res = await fetch(syncUrl, {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
              },
              body: JSON.stringify({
                account_id: selectedAccountId,
                range: state.range,
                start_date: state.start_date || null,
                end_date: state.end_date || null,
              }),
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
              throw new Error(data.message || 'Gagal memperbarui statistik.');
            }
            if (typeof Swal !== 'undefined') {
              await Swal.fire({ ...swalTheme, icon: 'success', title: 'Statistik Diperbarui', text: data.message, timer: 1600, showConfirmButton: false });
            }
            window.location.reload();
          } catch (err) {
            if (typeof Swal !== 'undefined') {
              Swal.fire({ ...swalTheme, icon: 'error', title: 'Gagal Sinkron', text: err.message });
            }
            document.querySelectorAll('.js-sync-stats').forEach((b) => b.removeAttribute('disabled'));
            if (lbl) lbl.textContent = 'Perbarui';
          }
        });
      });

      // Story viewers modal
      const escHtml = (val) => String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

      const viewersModal = document.getElementById('story-viewers-modal');
      const viewersBody = document.getElementById('story-viewers-body');
      document.querySelectorAll('.js-close-viewers-modal').forEach((b) => {
        b.addEventListener('click', () => viewersModal?.classList.remove('open'));
      });
      document.querySelectorAll('.js-story-viewers').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const pk = btn.dataset.storyPk;
          const accId = btn.dataset.accountId || selectedAccountId;
          if (!pk || !accId || accId === 'all' || !viewersBody) return;
          viewersBody.innerHTML = '<div style="padding:16px;text-align:center;color:var(--muted-text);font-size:13px;">Memuat penonton story...</div>';
          viewersModal?.classList.add('open');
          try {
            const url = `/api/statistics/stories/${encodeURIComponent(pk)}/viewers?account_id=${encodeURIComponent(accId)}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.ok) throw new Error(data.message || 'Gagal memuat penonton.');
            const list = data.viewers || [];
            if (list.length === 0) {
              viewersBody.innerHTML = '<div style="padding:16px;text-align:center;color:var(--muted-text);font-size:13px;">Belum ada penonton tercatat.</div>';
              return;
            }
            viewersBody.innerHTML = list.map((v) => `
              <div style="display:flex;align-items:center;gap:10px;padding:7px 4px;border-bottom:1px solid var(--border-subtle);">
                <div style="width:32px;height:32px;border-radius:999px;background:var(--surface-muted);overflow:hidden;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:var(--muted-text);">
                  ${v.avatar_proxy ? `<img src="${escHtml(v.avatar_proxy)}" style="width:100%;height:100%;object-fit:cover;" />` : 'IG'}
                </div>
                <div style="min-width:0;">
                  <div style="font-size:13px;font-weight:600;color:var(--heading);">${escHtml(v.username)}</div>
                  ${v.full_name ? `<div style="font-size:11.5px;color:var(--muted-text);">${escHtml(v.full_name)}</div>` : ''}
                </div>
              </div>
            `).join('');
          } catch (err) {
            viewersBody.innerHTML = `<div style="padding:14px;color:#b91c1c;font-size:13px;">${escHtml(err.message)}</div>`;
          }
        });
      });

      // Render responsive SVG Dual Chart ("Dampak konten: Post bars + Followers line")
      const canvas = document.getElementById('stats-chart-canvas');
      const tooltip = document.getElementById('stats-chart-tooltip');
      if (canvas && Array.isArray(chartData.labels) && chartData.labels.length > 0) {
        const labels = chartData.labels;
        const posts = chartData.posts || [];
        const followers = chartData.followers || [];
        const n = labels.length;
        const W = Math.max(640, canvas.clientWidth || 720);
        const H = 220;
        const padL = 36, padR = 46, padT = 18, padB = 30;
        const innerW = W - padL - padR;
        const innerH = H - padT - padB;

        const maxPost = Math.max(2, ...posts);
        const validFol = followers.filter((v) => v !== null && v !== undefined).map(Number);
        const minFol = validFol.length ? Math.min(...validFol) : 0;
        const maxFol = validFol.length ? Math.max(...validFol) : 10;
        const folSpan = Math.max(1, maxFol - minFol);
        const yFolMin = Math.max(0, minFol - Math.ceil(folSpan * 0.25));
        const yFolMax = maxFol + Math.ceil(folSpan * 0.25);

        const stepX = innerW / Math.max(1, n);
        const barW = Math.min(18, Math.max(4, stepX * 0.48));

        let gridLines = '';
        for (let i = 0; i <= 3; i++) {
          const y = padT + (innerH / 3) * i;
          const postTick = Math.round(maxPost - (maxPost / 3) * i);
          const folTick = Math.round(yFolMax - ((yFolMax - yFolMin) / 3) * i);
          gridLines += `<line x1="${padL}" y1="${y}" x2="${W - padR}" y2="${y}" stroke="#e2e8f0" stroke-dasharray="3 3" />`;
          gridLines += `<text x="${padL - 8}" y="${y + 4}" text-anchor="end" font-size="10.5" fill="#94a3b8" font-family="JetBrains Mono, monospace">${postTick}</text>`;
          if (validFol.length) {
            gridLines += `<text x="${W - padR + 8}" y="${y + 4}" text-anchor="start" font-size="10.5" fill="#94a3b8" font-family="JetBrains Mono, monospace">${folTick}</text>`;
          }
        }

        let barsSvg = '';
        let linePoints = [];
        let xLabelsSvg = '';
        let hoverZones = '';
        const labelStep = n > 15 ? Math.ceil(n / 6) : (n > 8 ? 2 : 1);

        for (let i = 0; i < n; i++) {
          const cx = padL + stepX * i + stepX / 2;
          const pVal = Number(posts[i] || 0);
          const bH = pVal > 0 ? Math.max(4, (pVal / maxPost) * (innerH * 0.7)) : 0;
          const by = padT + innerH - bH;
          if (bH > 0) {
            barsSvg += `<rect x="${cx - barW / 2}" y="${by}" width="${barW}" height="${bH}" rx="3" fill="#1d4ed8" opacity="0.22" />`;
          }
          if (followers[i] !== null && followers[i] !== undefined) {
            const fVal = Number(followers[i]);
            const fy = padT + innerH - ((fVal - yFolMin) / Math.max(1, yFolMax - yFolMin)) * innerH;
            linePoints.push(`${cx.toFixed(1)},${fy.toFixed(1)}`);
          }
          if (i === 0 || i === n - 1 || i % labelStep === 0) {
            xLabelsSvg += `<text x="${cx}" y="${H - 8}" text-anchor="middle" font-size="10.5" fill="#94a3b8">${labels[i]}</text>`;
          }
          hoverZones += `<rect x="${padL + stepX * i}" y="${padT}" width="${stepX}" height="${innerH}" fill="transparent" data-idx="${i}" class="js-chart-zone" style="cursor:crosshair;" />`;
        }

        const polylineSvg = linePoints.length > 1
          ? `<polyline fill="none" stroke="#16a34a" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" points="${linePoints.join(' ')}" />`
          : (linePoints.length === 1
            ? `<circle cx="${linePoints[0].split(',')[0]}" cy="${linePoints[0].split(',')[1]}" r="4" fill="#16a34a" />`
            : '');

        canvas.innerHTML = `<svg viewBox="0 0 ${W} ${H}" style="width:100%;height:${H}px;display:block;">${gridLines}${barsSvg}${polylineSvg}${xLabelsSvg}${hoverZones}</svg>`;

        canvas.querySelectorAll('.js-chart-zone').forEach((zone) => {
          zone.addEventListener('mouseenter', (ev) => {
            if (!tooltip) return;
            const i = Number(zone.dataset.idx);
            const fStr = followers[i] !== null && followers[i] !== undefined ? Number(followers[i]).toLocaleString('id-ID') : '—';
            tooltip.innerHTML = `<strong>${labels[i]}</strong><br/>Post: ${posts[i] || 0} &middot; Followers: ${fStr}`;
            tooltip.style.display = 'block';
          });
          zone.addEventListener('mousemove', (ev) => {
            if (!tooltip) return;
            const rect = canvas.getBoundingClientRect();
            const left = Math.min(rect.width - 170, Math.max(8, ev.clientX - rect.left + 12));
            const top = Math.max(6, ev.clientY - rect.top - 42);
            tooltip.style.left = left + 'px';
            tooltip.style.top = top + 'px';
          });
          zone.addEventListener('mouseleave', () => {
            if (tooltip) tooltip.style.display = 'none';
          });
        });
      }
    })();
  </script>
@endsection
