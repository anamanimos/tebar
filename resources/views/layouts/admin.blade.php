<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <title>@yield('title', 'Administrator — TEBAR')</title>
  <link rel="icon" type="image/png" href="{{ asset('assets/images/tebar-icon.png') }}?v={{ filemtime(public_path('assets/images/tebar-icon.png')) }}" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Schibsted+Grotesk:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}?v={{ filemtime(public_path('assets/css/theme.css')) }}" />
  <style>
    .sidebar-user-wrap { position: relative; margin-top: auto; padding-top: 10px; }
    .sidebar-user-trigger { width: 100%; display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 10px; border: 1px solid var(--border-subtle, #e2e8f0); background: #fff; cursor: pointer; text-align: left; font-family: inherit; }
    .sidebar-user-trigger:hover { background: var(--surface-subtle, #f8fafc); }
    .sidebar-user-popover { position: absolute; left: 0; right: 0; bottom: calc(100% + 8px); background: #fff; border: 1px solid var(--border-subtle, #e2e8f0); border-radius: 12px; box-shadow: 0 14px 34px rgba(15, 23, 42, 0.14); padding: 6px; z-index: 80; display: none; }
    .sidebar-user-popover.is-open { display: block; }
    .sidebar-user-pop-head { display: flex; align-items: center; gap: 10px; padding: 8px 10px 10px; border-bottom: 1px solid var(--border-subtle, #f1f5f9); margin-bottom: 4px; }
    .sidebar-user-pop-item { width: 100%; display: flex; align-items: center; gap: 9px; padding: 8px 10px; border-radius: 8px; border: none; background: transparent; font-size: 13px; font-weight: 500; color: var(--heading, #0f172a); text-decoration: none; cursor: pointer; font-family: inherit; text-align: left; }
    .sidebar-user-pop-item:hover { background: var(--surface-subtle, #f8fafc); }
    .sidebar-user-pop-item.is-danger { color: #dc2626; }
    .section-header-bar { margin-bottom: 18px !important; }
    .card.bulk-section { padding: 18px 20px !important; }
  </style>
</head>
<body>
  @php
    $authUser = auth()->user();
    $authName = $authUser?->name ?: 'Admin Tebar';
    $authEmail = $authUser?->email ?: '';
    $authRole = ucfirst(strtolower((string) ($authUser?->role ?? 'user')));
    $authInitial = mb_strtoupper(mb_substr(trim((string) $authName), 0, 1) ?: 'U');
  @endphp

  <div class="app-shell" id="app-shell">
    <aside class="app-sidebar" aria-label="Sidebar Administrator TEBAR">
      <div class="workspace-switcher-wrap">
        <a href="{{ route('admin.sso') }}" class="workspace-switcher-btn" style="text-decoration:none;">
          <span class="workspace-switcher-icon" style="background:transparent;border:none;padding:0;width:44px;height:44px;box-shadow:none;">
            <img src="{{ asset('assets/images/tebar-icon.png') }}?v={{ filemtime(public_path('assets/images/tebar-icon.png')) }}" alt="TEBAR DAMAIJAYA" style="width:100%;height:100%;object-fit:contain;display:block;" />
          </span>
          <span class="workspace-switcher-meta">
            <span class="workspace-switcher-name" style="display:block;font-weight:800;letter-spacing:-0.2px;">TEBAR DAMAIJAYA</span>
            <span class="workspace-switcher-sub" style="display:block;">Administrator</span>
          </span>
        </a>
      </div>

      <nav class="sidebar-nav">
        <div style="margin-bottom:10px;">
          <a href="{{ route('home') }}" class="sidebar-link" style="color:var(--muted-text);">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
            <span>Kembali ke Aplikasi Utama</span>
          </a>
        </div>

        <div>
          <div class="sidebar-group-label">Pengaturan</div>
          <div class="sidebar-group-items">
            <a href="{{ route('admin.sso') }}" class="sidebar-link {{ ($activeNav ?? '') === 'admin.sso' ? 'active' : '' }}">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
              <span>ERP Damai Jaya</span>
              @if (($activeNav ?? '') === 'admin.sso')
                <span class="sidebar-link-arrow">&rarr;</span>
              @endif
            </a>
            <a href="{{ route('admin.users') }}" class="sidebar-link {{ ($activeNav ?? '') === 'admin.users' ? 'active' : '' }}">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
              <span>Manajemen User</span>
              @if (($activeNav ?? '') === 'admin.users')
                <span class="sidebar-link-arrow">&rarr;</span>
              @endif
            </a>
            <a href="{{ route('admin.whatsapp') }}" class="sidebar-link {{ ($activeNav ?? '') === 'admin.whatsapp' ? 'active' : '' }}">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
              <span>WhatsApp (GOWA)</span>
              @if (($activeNav ?? '') === 'admin.whatsapp')
                <span class="sidebar-link-arrow">&rarr;</span>
              @endif
            </a>
            <a href="{{ route('admin.instagram') }}" class="sidebar-link {{ ($activeNav ?? '') === 'admin.instagram' ? 'active' : '' }}">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>
              <span>Instagram (Aiograpi)</span>
              @if (($activeNav ?? '') === 'admin.instagram')
                <span class="sidebar-link-arrow">&rarr;</span>
              @endif
            </a>
          </div>
        </div>

        <div style="margin-top:14px;">
          <div class="sidebar-group-label">Aplikasi Pendamping</div>
          <div class="sidebar-group-items">
            <a href="{{ route('admin.menus') }}" class="sidebar-link {{ ($activeNav ?? '') === 'admin.menus' ? 'active' : '' }}">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
              <span>Menu Builder JSON</span>
              @if (($activeNav ?? '') === 'admin.menus')
                <span class="sidebar-link-arrow">&rarr;</span>
              @endif
            </a>
            <a href="{{ route('admin.claude-media') }}" class="sidebar-link {{ ($activeNav ?? '') === 'admin.claude-media' ? 'active' : '' }}">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
              <span>Claude MCP</span>
              @if (($activeNav ?? '') === 'admin.claude-media')
                <span class="sidebar-link-arrow">&rarr;</span>
              @endif
            </a>
          </div>
        </div>
      </nav>

      <div class="sidebar-user-wrap">
        <div class="sidebar-user-popover" id="sidebar-user-popover">
          <div class="sidebar-user-pop-head">
            <div class="sidebar-user-avatar" style="background:#fff7ed;color:#ea580c;border:1px solid #fed7aa;">{{ $authInitial }}</div>
            <div style="min-width:0;">
              <div style="font-size:13px;font-weight:700;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $authName }}</div>
              <div style="font-size:11.5px;color:var(--muted-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $authEmail }}</div>
            </div>
          </div>
          <a href="{{ route('settings.index') }}" class="sidebar-user-pop-item">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            <span>Pengaturan (API &amp; AI)</span>
          </a>
          <a href="{{ route('admin.sso') }}" class="sidebar-user-pop-item">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span>Panel Administrator</span>
          </a>
          <form method="POST" action="{{ route('logout') }}" id="sidebar-logout-form" style="margin:0;">
            @csrf
            <button type="button" id="btn-sidebar-logout" class="sidebar-user-pop-item is-danger">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
              <span>Keluar</span>
            </button>
          </form>
        </div>

        <button type="button" class="sidebar-user-trigger" id="btn-sidebar-user-menu">
          <div class="sidebar-user-avatar" style="background:#fff7ed;color:#ea580c;border:1px solid #fed7aa;">{{ $authInitial }}</div>
          <div style="flex:1;min-width:0;display:flex;align-items:center;gap:6px;">
            <span style="font-size:13px;font-weight:700;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $authName }}</span>
            <span style="font-size:11px;color:var(--muted-text);flex-shrink:0;">{{ $authRole }}</span>
          </div>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:var(--muted-text);flex-shrink:0;"><polyline points="6 9 12 15 18 9"/></svg>
        </button>
      </div>
    </aside>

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
          <span class="live-pill">
            <span class="dot"></span>
            <span>Panel Admin &middot; {{ now()->timezone('Asia/Jakarta')->format('H:i:s') }} WIB</span>
          </span>
          <a href="{{ route('home') }}" class="btn-icon" title="Kembali ke Aplikasi Utama">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18"/><path d="M9 10v10"/></svg>
          </a>
        </div>
      </header>

      @yield('mobile-header')

      <main class="app-main">
        <div class="page-container">
          @yield('content')
        </div>
      </main>
    </div>

    <div class="toast" id="app-toast" role="status" aria-live="polite"></div>
  </div>

  <script>
    window.__TEBAR_FLASH__ = @json(session('toast'));
  </script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="{{ asset('assets/js/app.js') }}?v={{ filemtime(public_path('assets/js/app.js')) }}"></script>
  <script>
    (() => {
      const btn = document.getElementById('btn-sidebar-user-menu');
      const pop = document.getElementById('sidebar-user-popover');
      btn?.addEventListener('click', (e) => {
        e.stopPropagation();
        pop?.classList.toggle('is-open');
      });
      document.addEventListener('click', (e) => {
        if (pop && !pop.contains(e.target) && !btn?.contains(e.target)) {
          pop.classList.remove('is-open');
        }
      });
      document.getElementById('btn-sidebar-logout')?.addEventListener('click', () => {
        const form = document.getElementById('sidebar-logout-form');
        if (!form) return;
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
      });
    })();
  </script>
</body>
</html>
