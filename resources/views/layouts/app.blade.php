<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <title>@yield('title', 'TEBAR — Manajemen Akun')</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Schibsted+Grotesk:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}?v={{ filemtime(public_path('assets/css/theme.css')) }}" />
</head>
<body>
  @php
    $authUser = auth()->user();
    $isAdminUser = (bool) ($authUser?->isAdmin());
    $accountsList = $sidebarAccounts ?? ($payload['accounts'] ?? []);
    $totalCount = count($accountsList);
    $sourceMode = $payload['source'] ?? 'unconfigured';
    $liveLabel = $sourceMode === 'live'
        ? 'Live API · '.$payload['fetched_at']
        : ($sourceMode === 'live_error' ? 'API Error · '.$payload['fetched_at'] : ($sourceMode === 'local' ? 'Workspace Lokal' : 'API Belum Terhubung'));
    $wsList = $workspaceContext['workspaces'] ?? [];
    $wsActiveId = $workspaceContext['active_id'] ?? '';
    $wsActiveName = $workspaceContext['active_name'] ?? 'Workspace Utama';
    $wsActiveInitial = $workspaceContext['active_initial'] ?? 'TB';
    $igApiState = $igApiStatus ?? ['status' => 'unconfigured', 'label' => 'IG API Belum Diatur'];
    $igDotStyle = match ($igApiState['status'] ?? 'unconfigured') {
        'online' => '',
        'offline' => 'background:#ef4444;',
        default => 'background:#f59e0b;',
    };
  @endphp

  <div class="app-shell" id="app-shell">
    <!-- Desktop Left Sidebar with Workspace Switcher matching screenshot -->
    <aside class="app-sidebar" aria-label="Sidebar TEBAR">
      <div class="workspace-switcher-wrap">
        <button
          type="button"
          class="workspace-switcher-btn"
          id="btn-workspace-switcher"
          aria-haspopup="menu"
          aria-expanded="false"
        >
          <span class="workspace-switcher-icon" style="background:transparent;border:none;padding:0;width:44px;height:44px;box-shadow:none;">
            <img src="{{ asset('assets/images/tebar-icon.png') }}?v={{ filemtime(public_path('assets/images/tebar-icon.png')) }}" alt="TEBAR" style="width:100%;height:100%;object-fit:contain;display:block;" />
          </span>
          <span class="workspace-switcher-meta">
            <span class="workspace-switcher-name" style="display:block;">{{ $wsActiveName }}</span>
            <span class="workspace-switcher-sub" style="display:block;">Workspace</span>
          </span>
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:var(--muted-text);flex-shrink:0;"><path d="m7 15 5 5 5-5"/><path d="m7 9 5-5 5 5"/></svg>
        </button>
      </div>

      <nav class="sidebar-nav">
        <div>
          <div class="sidebar-group-label">Pemantauan</div>
          <div class="sidebar-group-items">
            <a href="{{ route('home') }}" class="sidebar-link {{ $activeNav === 'home' ? 'active' : '' }}">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
              <span>Beranda</span>
              @if ($activeNav === 'home')
                <span class="sidebar-link-arrow">&rarr;</span>
              @endif
            </a>
            <a href="{{ route('posts.index') }}/" class="sidebar-link {{ $activeNav === 'posts' ? 'active' : '' }}">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
              <span>Posts</span>
              @if ($activeNav === 'posts')
                <span class="sidebar-link-arrow">&rarr;</span>
              @endif
            </a>
            <a href="{{ route('inbox.index') }}" class="sidebar-link {{ $activeNav === 'inbox' ? 'active' : '' }}">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                <polyline points="22,6 12,13 2,6"></polyline>
              </svg>
              <span>Inbox</span>
              @if ($activeNav === 'inbox')
                <span class="sidebar-link-arrow">&rarr;</span>
              @endif
            </a>
            @php
              $publikasiActive = in_array($activeNav ?? '', ['ideas', 'gallery'], true);
            @endphp
            <div class="sidebar-accordion" id="sidebar-publikasi-group">
              <button
                type="button"
                class="sidebar-link {{ $publikasiActive ? 'is-parent-active' : '' }}"
                id="btn-publikasi-toggle"
                aria-expanded="{{ $publikasiActive ? 'true' : 'false' }}"
                aria-controls="publikasi-submenu"
                style="width:100%;background:transparent;cursor:pointer;text-align:left;font-family:inherit;justify-content:flex-start;"
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
                <span>Publikasi</span>
                <svg class="sidebar-publikasi-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-left:auto;transition:transform 150ms ease;{{ $publikasiActive ? 'transform:rotate(180deg);' : '' }}"><polyline points="6 9 12 15 18 9"/></svg>
              </button>
              <div
                id="publikasi-submenu"
                @if(!$publikasiActive) hidden @endif
                style="display:{{ $publikasiActive ? 'flex' : 'none' }};flex-direction:column;gap:2px;margin:2px 0 4px 16px;padding-left:10px;border-left:1px solid var(--border);"
              >
                <a href="{{ route('ideas.index') }}" class="sidebar-link {{ $activeNav === 'ideas' ? 'active' : '' }}">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/></svg>
                  <span>Ide</span>
                  @if ($activeNav === 'ideas')
                    <span class="sidebar-link-arrow">&rarr;</span>
                  @endif
                </a>
                <a href="{{ route('gallery.index') }}" class="sidebar-link {{ $activeNav === 'gallery' ? 'active' : '' }}">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                  <span>Galeri</span>
                  @if ($activeNav === 'gallery')
                    <span class="sidebar-link-arrow">&rarr;</span>
                  @endif
                </a>
              </div>
            </div>
            @php
              $interaksiActive = in_array($activeNav ?? '', ['automations', 'dm-automation', 'templates', 'agents', 'agents.knowledge', 'contacts'], true);
            @endphp
            <div class="sidebar-accordion" id="sidebar-interaksi-group">
              <button
                type="button"
                class="sidebar-link {{ $interaksiActive ? 'is-parent-active' : '' }}"
                id="btn-interaksi-toggle"
                aria-expanded="{{ $interaksiActive ? 'true' : 'false' }}"
                aria-controls="interaksi-submenu"
                style="width:100%;background:transparent;cursor:pointer;text-align:left;font-family:inherit;justify-content:flex-start;"
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span>Interaksi</span>
                <svg class="sidebar-interaksi-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-left:auto;transition:transform 150ms ease;{{ $interaksiActive ? 'transform:rotate(180deg);' : '' }}"><polyline points="6 9 12 15 18 9"/></svg>
              </button>
              <div
                id="interaksi-submenu"
                @if(!$interaksiActive) hidden @endif
                style="display:{{ $interaksiActive ? 'flex' : 'none' }};flex-direction:column;gap:2px;margin:2px 0 4px 16px;padding-left:10px;border-left:1px solid var(--border);"
              >
                <a href="{{ route('automations.index') }}" class="sidebar-link {{ in_array($activeNav ?? '', ['automations', 'dm-automation'], true) ? 'active' : '' }}">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                  </svg>
                  <span>Automation</span>
                  @if (in_array($activeNav ?? '', ['automations', 'dm-automation'], true))
                    <span class="sidebar-link-arrow">&rarr;</span>
                  @endif
                </a>
                <a href="{{ route('templates.index') }}" class="sidebar-link {{ $activeNav === 'templates' ? 'active' : '' }}">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/>
                  </svg>
                  <span>Template</span>
                  @if ($activeNav === 'templates')
                    <span class="sidebar-link-arrow">&rarr;</span>
                  @endif
                </a>
                <a href="{{ route('agents.index') }}" class="sidebar-link {{ in_array($activeNav, ['agents', 'agents.knowledge'], true) ? 'active' : '' }}">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4"/><line x1="8" y1="16" x2="8" y2="16"/><line x1="16" y1="16" x2="16" y2="16"/>
                  </svg>
                  <span>Agent</span>
                  @if (in_array($activeNav, ['agents', 'agents.knowledge'], true))
                    <span class="sidebar-link-arrow">&rarr;</span>
                  @endif
                </a>
                <a href="{{ route('contacts.index') }}" class="sidebar-link {{ $activeNav === 'contacts' ? 'active' : '' }}">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                  </svg>
                  <span>Kontak WhatsApp</span>
                  @if ($activeNav === 'contacts')
                    <span class="sidebar-link-arrow">&rarr;</span>
                  @endif
                </a>
              </div>
            </div>
          </div>
        </div>

        <div class="sidebar-group-items">
          <a href="{{ route('statistics.index') }}" class="sidebar-link {{ $activeNav === 'statistics' ? 'active' : '' }}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/></svg>
            <span>Statistik</span>
            @if ($activeNav === 'statistics')
              <span class="sidebar-link-arrow">&rarr;</span>
            @endif
          </a>
          <a href="{{ route('logs.index') }}" class="sidebar-link {{ $activeNav === 'logs' ? 'active' : '' }}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
            <span>Log Aktivitas</span>
            @if ($activeNav === 'logs')
              <span class="sidebar-link-arrow">&rarr;</span>
            @endif
          </a>
        </div>

        <div class="sidebar-accounts-section" id="sidebar-accounts-section">
          <div class="sidebar-accounts-head">
            <span class="sidebar-accounts-title">Akun</span>
            <div class="sidebar-accounts-actions">
              <a
                href="{{ route('akun.index') }}/"
                class="sidebar-accounts-action-btn {{ $activeNav === 'akun' ? 'is-active' : '' }}"
                id="btn-sidebar-account-settings"
                title="Pengaturan Akun"
                aria-label="Pengaturan Akun"
              >
                <svg width="13.5" height="13.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
              </a>
              <a
                href="{{ route('akun.index', ['connect' => 1]) }}"
                class="sidebar-accounts-action-btn"
                id="btn-sidebar-add-connection"
                data-sidebar-connect="1"
                title="Tambah Koneksi"
                aria-label="Tambah Koneksi"
              >
                <svg width="13.5" height="13.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
              </a>
            </div>
          </div>

          <div class="sidebar-accounts-list" id="sidebar-accounts-list">
            @forelse ($accountsList as $acc)
              @php
                $platKey = strtolower((string) ($acc['platform'] ?? 'default'));
                $rawHandle = ltrim(trim((string) ($acc['username'] ?? '')), '@');
                $accLabel = ($rawHandle !== '' && $rawHandle !== '—')
                    ? $rawHandle
                    : trim((string) ($acc['display_name'] ?? 'Akun'));
                $isInactive = ($acc['status'] ?? 'active') !== 'active';
              @endphp
              <a
                href="{{ route('akun.index') }}/"
                class="sidebar-account-item {{ $isInactive ? 'is-inactive' : '' }}"
                title="{{ $accLabel }} &middot; {{ $acc['platform_label'] ?? ucfirst($platKey) }} ({{ $acc['status_label'] ?? 'Terhubung' }})"
              >
                <span class="sidebar-acc-avatar-wrap">
                  <img
                    src="{{ $acc['avatar_url'] ?? ($acc['fallback_avatar'] ?? '') }}"
                    alt="{{ $accLabel }}"
                    class="sidebar-acc-avatar"
                    @if (!empty($acc['fallback_avatar']))
                      onerror="this.onerror=null;this.src='{{ $acc['fallback_avatar'] }}';"
                    @endif
                  />
                  <span class="sidebar-acc-plat-badge plat-{{ $platKey }}">
                    @include('partials.platform-icon', ['platform' => $platKey, 'size' => 8])
                  </span>
                </span>
                <span class="sidebar-acc-name">{{ $accLabel }}</span>
                @if ($isInactive)
                  <span class="sidebar-acc-status-dot" title="{{ $acc['status_label'] ?? 'Perlu perhatian' }}"></span>
                @endif
              </a>
            @empty
              <a href="{{ route('akun.index', ['connect' => 1]) }}" class="sidebar-accounts-empty" data-sidebar-connect="1">
                Belum ada akun terhubung
              </a>
            @endforelse
          </div>

          <div class="sidebar-accounts-connect">
            <div class="sidebar-accounts-connect-label">Hubungkan akun lain</div>
            <div class="sidebar-accounts-connect-row">
              @php
                $quickConnectPlatforms = [
                  ['key' => 'threads', 'label' => 'Hubungkan Threads'],
                  ['key' => 'facebook', 'label' => 'Hubungkan Facebook'],
                  ['key' => 'tiktok', 'label' => 'Hubungkan TikTok'],
                  ['key' => 'instagram', 'label' => 'Hubungkan Instagram'],
                  ['key' => 'whatsapp', 'label' => 'Hubungkan WhatsApp'],
                ];
              @endphp
              @foreach ($quickConnectPlatforms as $qp)
                <a
                  href="{{ route('akun.index', ['connect' => $qp['key']]) }}"
                  class="sidebar-connect-plat-btn plat-{{ $qp['key'] }}"
                  data-sidebar-connect="{{ $qp['key'] }}"
                  title="{{ $qp['label'] }}"
                  aria-label="{{ $qp['label'] }}"
                >
                  @include('partials.platform-icon', ['platform' => $qp['key'], 'size' => 13])
                </a>
              @endforeach
              <a
                href="{{ route('akun.index', ['connect' => 1]) }}"
                class="sidebar-connect-plat-btn is-plus"
                data-sidebar-connect="1"
                title="Tambah Koneksi Lainnya"
                aria-label="Tambah Koneksi Lainnya"
              >
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
              </a>
            </div>
          </div>
        </div>
      </nav>

      @php
        $authName = $authUser?->name ?: 'Admin Tebar';
        $authEmail = $authUser?->email ?: '';
        $authRole = ucfirst(strtolower((string) ($authUser?->role ?? 'user')));
        $authInitial = mb_strtoupper(mb_substr(trim((string) $authName), 0, 1) ?: 'U');
      @endphp
      <div style="position:relative;margin-top:8px;">
        <div id="app-user-popover" style="position:absolute;left:0;right:0;bottom:calc(100% + 8px);background:#fff;border:1px solid var(--border-subtle,#e2e8f0);border-radius:12px;box-shadow:0 14px 34px rgba(15,23,42,0.14);padding:6px;z-index:80;display:none;">
          <div style="display:flex;align-items:center;gap:10px;padding:8px 10px 10px;border-bottom:1px solid var(--border-subtle,#f1f5f9);margin-bottom:4px;">
            <div class="sidebar-user-avatar" style="background:#fff7ed;color:#ea580c;border:1px solid #fed7aa;">{{ $authInitial }}</div>
            <div style="min-width:0;">
              <div style="font-size:13px;font-weight:700;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $authName }}</div>
              <div style="font-size:11.5px;color:var(--muted-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $authEmail }}</div>
            </div>
          </div>
          @if ($isAdminUser)
            <a href="{{ route('settings.index') }}" style="width:100%;display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:8px;font-size:13px;font-weight:500;color:var(--heading);text-decoration:none;">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
              <span>Pengaturan (API &amp; AI)</span>
            </a>
            <a href="{{ route('admin.sso') }}" style="width:100%;display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:8px;font-size:13px;font-weight:500;color:var(--heading);text-decoration:none;">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
              <span>Panel Administrator</span>
            </a>
          @endif
          <form method="POST" action="{{ route('logout') }}" id="sidebar-logout-form" style="margin:0;">
            @csrf
            <button type="button" id="btn-sidebar-logout" style="width:100%;display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:8px;border:none;background:transparent;font-size:13px;font-weight:500;color:#dc2626;cursor:pointer;font-family:inherit;text-align:left;">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
              <span>Keluar</span>
            </button>
          </form>
        </div>

        <button type="button" id="btn-app-user-menu" style="width:100%;display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:10px;border:1px solid var(--border-subtle,#e2e8f0);background:#fff;cursor:pointer;text-align:left;font-family:inherit;">
          <div class="sidebar-user-avatar" style="background:#fff7ed;color:#ea580c;border:1px solid #fed7aa;">{{ $authInitial }}</div>
          <div style="flex:1;min-width:0;display:flex;align-items:center;gap:6px;">
            <span style="font-size:13px;font-weight:700;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $authName }}</span>
            <span style="font-size:11px;color:var(--muted-text);flex-shrink:0;">{{ $authRole }}</span>
          </div>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:var(--muted-text);flex-shrink:0;"><polyline points="6 9 12 15 18 9"/></svg>
        </button>
      </div>
    </aside>

    <!-- Workspace Switcher Popover (Exact match to attached screenshot) -->
    <div class="workspace-popover" id="workspace-popover" role="menu" aria-label="Pilih Workspace">
      <div class="workspace-popover-head">Workspace</div>
      <div class="workspace-popover-list">
        @forelse ($wsList as $ws)
          <form method="POST" action="{{ route('workspace.switch') }}">
            @csrf
            <input type="hidden" name="profile_id" value="{{ $ws['id'] }}" />
            <input type="hidden" name="workspace_name" value="{{ $ws['name'] }}" />
            <button type="submit" class="workspace-popover-item {{ $wsActiveId === $ws['id'] ? 'active' : '' }}" role="menuitem">
              <span class="workspace-popover-initial">{{ $ws['initial'] }}</span>
              <span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $ws['name'] }}</span>
              @if ($wsActiveId === $ws['id'])
                <span class="workspace-popover-active-tag">Aktif</span>
              @endif
            </button>
          </form>
        @empty
          <div style="padding:8px 10px;font-size:12.5px;color:var(--muted-text);">Belum ada workspace</div>
        @endforelse
      </div>

      <div class="workspace-popover-divider"></div>

      <button type="button" class="workspace-popover-action" id="btn-popover-create-ws" role="menuitem">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span>Buat workspace</span>
      </button>
      @php
        $activeWsItem = collect($wsList)->firstWhere('id', $wsActiveId);
        $canManageActiveWs = $isAdminUser || ! empty($activeWsItem['can_manage']);
      @endphp
      <a href="{{ route('workspace.index') }}/" class="workspace-popover-action" role="menuitem">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
        <span>Kelola workspace</span>
      </a>
      @if ($canManageActiveWs)
        <a href="{{ route('workspace.index') }}/#anggota" class="workspace-popover-action" id="btn-popover-manage-members" role="menuitem">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          <span>Kelola anggota</span>
        </a>
      @endif
    </div>

    <!-- Workspace Column -->
    <div class="app-workspace">
      <header class="desktop-topbar" role="banner">
        <div class="topbar-left">
          <button type="button" class="sidebar-toggle-btn" id="btn-toggle-sidebar" title="Tutup/buka sidebar">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>
          </button>
          <div class="desktop-breadcrumb">
            @yield('breadcrumb')
          </div>
        </div>

        <div class="topbar-right">
          <a
            href="{{ $isAdminUser ? route('admin.instagram') : route('akun.index') }}"
            class="live-pill"
            title="Status API Instagram (Aiograpi)"
            style="text-decoration:none;color:inherit;"
          >
            <span class="dot" style="{{ $igDotStyle }}"></span>
            <span id="topbar-ig-text">{{ $igApiState['label'] }}</span>
          </a>
          <span class="live-pill" title="Status Tebar REST API">
            <span class="dot" style="{{ $sourceMode === 'live_error' ? 'background:#ef4444;' : ($sourceMode === 'unconfigured' ? 'background:#f59e0b;' : '') }}"></span>
            <span id="topbar-live-text">{{ $liveLabel }}</span>
          </span>
        </div>
      </header>

      @yield('mobile-header')

      <main class="app-main">
        <div class="page-container">
          @yield('content')
        </div>
      </main>
    </div>

    <!-- Mobile Floating Bottom Pill Tabbar (< 1280px) -->
    <div class="tb-wrapper">
      <nav class="tb" aria-label="Navigasi utama">
        <a href="{{ route('home') }}" class="tb-tab {{ $activeNav === 'home' ? 'active' : '' }}">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
          <span>Beranda</span>
        </a>
        <a href="{{ route('akun.index') }}/" class="tb-tab {{ $activeNav === 'akun' ? 'active' : '' }}">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          <span>Akun</span>
        </a>
        <a href="{{ route('posts.index') }}/" class="tb-tab {{ $activeNav === 'posts' ? 'active' : '' }}">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
          <span>Posts</span>
        </a>
        <a href="{{ route('workspace.index') }}/" class="tb-tab {{ $activeNav === 'workspace' ? 'active' : '' }}">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18"/><path d="M9 10v10"/></svg>
          <span>Workspace</span>
        </a>
        <a href="{{ $activeNav === 'posts' ? route('posts.export') : route('akun.export') }}" class="tb-tab">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
          <span>Ekspor</span>
        </a>
      </nav>
    </div>

    <!-- Modal Buat Workspace Baru -->
    <div class="modal-backdrop" id="create-workspace-modal" role="dialog" aria-modal="true" aria-labelledby="ws-modal-title">
      <div class="modal-card">
        <div class="modal-head">
          <h3 id="ws-modal-title">Buat Workspace Baru</h3>
          <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-ws-modal" aria-label="Tutup">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </button>
        </div>
        <form method="POST" action="{{ route('workspace.store') }}">
          @csrf
          <div class="modal-body">
            <div class="field-group">
              <label for="input-ws-name">Nama Workspace</label>
              <input type="text" id="input-ws-name" name="name" class="field-control" placeholder="Contoh: Kipallakes atau Seragam Malang" required maxlength="100" />
            </div>
            <div class="field-group">
              <label for="input-ws-external">External ID (opsional)</label>
              <input type="text" id="input-ws-external" name="external_id" class="field-control" placeholder="ID klien di sistem Anda (opsional)" maxlength="128" />
            </div>
          </div>
          <div class="modal-foot">
            <button type="button" class="btn-secondary" id="btn-cancel-ws-modal">Batal</button>
            <button type="submit" class="btn-primary">Buat Workspace</button>
          </div>
        </form>
      </div>
    </div>

    @if ($isAdminUser)
    <!-- Modal Konfigurasi Tebar API Key -->
    <div class="modal-backdrop" id="api-config-modal" role="dialog" aria-modal="true" aria-labelledby="api-modal-title">
      <div class="modal-card">
        <div class="modal-head">
          <h3 id="api-modal-title">Konfigurasi Tebar REST API</h3>
          <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-modal" aria-label="Tutup">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </button>
        </div>
        <form method="POST" action="{{ route('api.tebar-config') }}">
          @csrf
          <div class="modal-body">
            <p style="margin:0;font-size:12.5px;color:var(--muted-text);line-height:1.45;">
              Mengambil data live dari <code style="font-family:var(--font-mono);font-size:11.5px;">GET {{ $payload['endpoint'] ?? 'https://api.tebar.app/v1' }}</code> menggunakan header <code style="font-family:var(--font-mono);font-size:11.5px;">Authorization: Bearer tb_live_...</code>. Disimpan permanen ke <a href="{{ route('settings.index') }}" style="color:var(--primary);text-decoration:underline;">Pengaturan</a>.
            </p>
            <div class="field-group">
              <label for="input-api-key">Tebar API Key (read/write scope)</label>
              <input type="password" id="input-api-key" name="api_key" class="field-control" placeholder="{{ ($payload['has_api_key'] ?? false) ? 'Tersimpan di Pengaturan — isi untuk mengganti' : 'tb_live_...' }}" required />
            </div>
            <div class="field-group">
              <label for="input-profile-id">Header Tebar-Profile (opsional)</label>
              <input type="text" id="input-profile-id" name="profile_id" class="field-control" value="{{ old('profile_id', $payload['profile_id'] ?? $wsActiveId) }}" placeholder="ID atau external_id workspace (kosongkan jika semua)" />
            </div>
          </div>
          <div class="modal-foot" style="justify-content:space-between;">
            <button type="submit" name="clear" value="1" formnovalidate class="btn-secondary">Hapus API Key</button>
            <div style="display:flex;gap:8px;">
              <button type="button" class="btn-secondary" id="btn-cancel-modal">Batal</button>
              <button type="submit" class="btn-primary">Simpan &amp; Muat Live</button>
            </div>
          </div>
        </form>
      </div>
    </div>
    @endif

    @include('partials.gallery-picker-modal')

    <div class="toast" id="app-toast" role="status" aria-live="polite"></div>
  </div>

  <script>
    window.__TEBAR_DATA__ = @json($payload);
    window.__TEBAR_API_PROXY__ = @json(route('api.accounts'));
    window.__TEBAR_GALLERY_API_URL__ = @json(route('api.gallery.index'));
    window.__TEBAR_INITIAL_STATUS__ = @json($initialStatus ?? 'all');
    window.__TEBAR_FLASH__ = @json(session('toast'));
  </script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="{{ asset('assets/js/app.js') }}?v={{ filemtime(public_path('assets/js/app.js')) }}"></script>
  <script>
    (() => {
      const bindSidebarAccordion = (btnId, subId, chevClass, storageKey, forceOpen) => {
        const btn = document.getElementById(btnId);
        const sub = document.getElementById(subId);
        const chev = btn?.querySelector(chevClass);
        const setOpen = (open) => {
          if (!btn || !sub) return;
          btn.setAttribute('aria-expanded', open ? 'true' : 'false');
          sub.hidden = !open;
          sub.style.display = open ? 'flex' : 'none';
          if (chev) chev.style.transform = open ? 'rotate(180deg)' : '';
        };
        if (forceOpen || window.localStorage?.getItem(storageKey) === '1') {
          setOpen(true);
        }
        btn?.addEventListener('click', () => {
          const nextOpen = btn.getAttribute('aria-expanded') !== 'true';
          setOpen(nextOpen);
          try { window.localStorage?.setItem(storageKey, nextOpen ? '1' : '0'); } catch {}
        });
      };

      bindSidebarAccordion('btn-publikasi-toggle', 'publikasi-submenu', '.sidebar-publikasi-chevron', 'tebar_sidebar_publikasi_open', @json($publikasiActive));
      bindSidebarAccordion('btn-interaksi-toggle', 'interaksi-submenu', '.sidebar-interaksi-chevron', 'tebar_sidebar_interaksi_open', @json($interaksiActive));

      const uBtn = document.getElementById('btn-app-user-menu');
      const uPop = document.getElementById('app-user-popover');
      uBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        if (uPop) uPop.style.display = uPop.style.display === 'block' ? 'none' : 'block';
      });
      document.addEventListener('click', (e) => {
        if (uPop && !uPop.contains(e.target) && !uBtn?.contains(e.target)) {
          uPop.style.display = 'none';
        }
      });
    })();
    document.getElementById('btn-sidebar-logout')?.addEventListener('click', () => {
      const form = document.getElementById('sidebar-logout-form');
      if (!form) return;
      if (typeof Swal !== 'undefined') {
        Swal.fire({
          icon: 'question',
          title: 'Keluar dari TEBAR?',
          text: 'Sesi Anda akan diakhiri.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Keluar',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: {
            popup: 'tebar-swal-popup',
            title: 'tebar-swal-title',
            htmlContainer: 'tebar-swal-html',
            actions: 'tebar-swal-actions',
            confirmButton: 'btn-primary',
            cancelButton: 'btn-secondary',
          },
        }).then((r) => {
          if (r.isConfirmed) form.submit();
        });
      } else {
        form.submit();
      }
    });
  </script>
</body>
</html>
