@extends('layouts.app')

@section('title', 'Workspace — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Workspace</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Workspace</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Pisahkan akun, post, dan media per klien atau brand.</p>
    </div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <button type="button" class="btn-secondary" data-sync-workspaces>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
        <span>Sinkron</span>
      </button>
      <button type="button" class="btn-primary" data-open-create-ws>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span>Buat workspace</span>
      </button>
    </div>
  </header>
@endsection

@section('content')
  @php
    $workspaces = $payload['workspaces'] ?? [];
    $activeId = $workspaceContext['active_id'] ?? '';
  @endphp

  <!-- Clean Page Header matching attached screenshot -->
  <div class="page-title-row">
    <div>
      <h1 class="page-h1">Workspace</h1>
      <p style="margin:4px 0 0;font-size:13.5px;color:var(--muted-text);">
        Pisahkan akun, post, dan media per klien atau brand.
      </p>
    </div>

    <div class="page-title-actions" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <button type="button" class="btn-secondary" data-sync-workspaces>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
        <span>Sinkronkan API Tebar</span>
      </button>
      <button type="button" class="btn-primary" data-open-create-ws>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span>Buat workspace</span>
      </button>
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
  @endif

  <!-- Standard Search + Multiselect Filter Toolbar -->
  @include('partials.filter-toolbar', [
    'searchId' => 'search-workspace',
    'searchPlaceholder' => 'Cari workspace atau akun...',
    'modalTitle' => 'Filter Workspace',
  ])

  <!-- Clean Open Workspace Table matching attached screenshot -->
  <div class="table-wrap">
    <table class="ws-clean-table" id="workspace-table" @if(count($workspaces) === 0) style="display:none;" @endif>
      <thead>
        <tr>
          <th style="padding-left:60px;">Workspace</th>
          <th>Peran &amp; Karyawan</th>
          <th>Akun</th>
          <th class="col-actions" aria-label="Aksi"></th>
        </tr>
      </thead>
      <tbody id="workspace-tbody">
        @foreach ($workspaces as $ws)
          @php
            $isActive = $activeId === $ws['id'];
            $accounts = $ws['accounts'] ?? [];
            $shownAccounts = array_slice($accounts, 0, 5);
            $extraAccounts = max(0, count($accounts) - 5);
            $canManage = ! empty($ws['can_manage']);
            $accessRole = $ws['access_role'] ?? ($canManage ? 'owner' : 'employee');
            $membersCount = (int) ($ws['members_count'] ?? 0);
          @endphp
          <tr>
            <td>
              <div class="ws-row-identity">
                <span class="ws-row-initial">{{ $ws['initial'] }}</span>
                <span class="ws-row-name">{{ $ws['name'] }}</span>
                @if (($ws['source'] ?? 'local') === 'tebar')
                  <span style="font-size:11px;font-weight:600;padding:2px 7px;border-radius:999px;background:rgba(37,99,235,.08);color:#2563eb;border:1px solid rgba(37,99,235,.2);">Tebar API</span>
                @else
                  <span style="font-size:11px;font-weight:600;padding:2px 7px;border-radius:999px;background:rgba(245,158,11,.10);color:#b45309;border:1px solid rgba(245,158,11,.25);">Lokal</span>
                @endif
                @if ($ws['is_default'])
                  <span class="ws-pill-default">Bawaan</span>
                @endif
                @if ($isActive)
                  <span class="ws-pill-active">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                    <span>Aktif</span>
                  </span>
                @endif
              </div>
            </td>
            <td>
              <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                @if ($accessRole === 'employee')
                  <span class="ws-role-chip is-employee">Karyawan</span>
                  @if (!empty($ws['owner_name']))
                    <span style="font-size:12px;color:var(--muted-text);">Pemilik: {{ $ws['owner_name'] }}</span>
                  @endif
                @else
                  <span class="ws-role-chip is-owner">Pemilik</span>
                  @if ($membersCount > 0)
                    <span style="font-size:12px;color:var(--muted-text);">{{ $membersCount }} karyawan</span>
                  @endif
                @endif
              </div>
            </td>
            <td>
              @if (count($accounts) > 0)
                <div class="ws-avatar-stack">
                  @foreach ($shownAccounts as $acc)
                    <span class="ws-avatar-stack-item" title="{{ $acc['display_name'] }} ({{ $acc['username'] }} · {{ $acc['platform_label'] }})">
                      <img src="{{ $acc['avatar_url'] }}" alt="{{ $acc['display_name'] }}" onerror="this.onerror=null;this.src='{{ $acc['fallback_avatar'] }}';" />
                    </span>
                  @endforeach
                  @if ($extraAccounts > 0)
                    <span class="ws-avatar-more">+{{ $extraAccounts }}</span>
                  @endif
                </div>
              @else
                <span style="font-size:13px;color:var(--muted-text);">Belum ada akun</span>
              @endif
            </td>
            <td style="text-align:right;">
              <div class="ws-row-actions">
                @if ($canManage)
                  <button type="button" class="btn-secondary" data-ws-members-open="{{ $ws['id'] }}" style="height:32px;padding:0 11px;font-size:12px;">Karyawan ({{ $membersCount }})</button>
                @endif
                <form method="POST" action="{{ route('workspace.switch') }}" style="display:inline;">
                  @csrf
                  <input type="hidden" name="profile_id" value="{{ $ws['id'] }}" />
                  <input type="hidden" name="workspace_name" value="{{ $ws['name'] }}" />
                  <input type="hidden" name="redirect_to" value="akun" />
                  <button type="submit" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Hubungkan akun</button>
                </form>

                <button
                  type="button"
                  class="ws-dots-btn"
                  data-ws-action-trigger="{{ $ws['id'] }}"
                  aria-haspopup="menu"
                  aria-expanded="false"
                  aria-label="Opsi workspace {{ $ws['name'] }}"
                >
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
                </button>
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>

    <div class="empty-state" id="workspace-empty" @if(count($workspaces) > 0) hidden @endif>
      <strong>Belum ada workspace</strong>
      <span>Klik tombol <strong>Buat workspace</strong> di kanan atas untuk membuat workspace pertama Anda.</span>
    </div>
  </div>

  <!-- Shared Floating Workspace Row Dropdown Menu -->
  <div class="action-dropdown-menu" id="ws-action-menu" role="menu"></div>

  <!-- Hidden Forms for Switch & Delete actions from dropdown -->
  <form method="POST" id="ws-switch-form" action="{{ route('workspace.switch') }}" hidden>
    @csrf
    <input type="hidden" name="profile_id" id="ws-switch-id" value="" />
    <input type="hidden" name="workspace_name" id="ws-switch-name" value="" />
  </form>

  <form method="POST" id="ws-delete-form" action="" hidden>
    @csrf
    @method('DELETE')
  </form>

  <!-- Modal Edit Workspace -->
  <div class="modal-backdrop" id="edit-workspace-modal" role="dialog" aria-modal="true" aria-labelledby="edit-ws-modal-title">
    <div class="modal-card">
      <div class="modal-head">
        <h3 id="edit-ws-modal-title">Edit Workspace</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-edit-ws" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form method="POST" id="edit-workspace-form" action="">
        @csrf
        @method('PATCH')
        <div class="modal-body">
          <div class="field-group">
            <label for="edit-ws-name">Nama Workspace</label>
            <input type="text" id="edit-ws-name" name="name" class="field-control" required maxlength="100" />
          </div>
          <div class="field-group">
            <label for="edit-ws-external">External ID (opsional)</label>
            <input type="text" id="edit-ws-external" name="external_id" class="field-control" maxlength="128" />
          </div>
        </div>
        <div class="modal-foot">
          <button type="button" class="btn-secondary" id="btn-cancel-edit-ws">Batal</button>
          <button type="submit" class="btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Kelola Karyawan Workspace -->
  <div class="modal-backdrop" id="ws-members-modal" role="dialog" aria-modal="true" aria-labelledby="ws-members-modal-title">
    <div class="modal-card" style="max-width:540px;">
      <div class="modal-head">
        <div>
          <h3 id="ws-members-modal-title">Kelola Karyawan Workspace</h3>
          <p id="ws-members-modal-sub" style="margin:2px 0 0;font-size:12px;color:var(--muted-text);"></p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-ws-members" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:14px;">
        <form id="ws-add-member-form" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap;">
          <div class="field-group" style="flex:1;min-width:220px;">
            <label for="ws-member-email-input">Tambah Karyawan (Masukkan Email)</label>
            <input type="email" id="ws-member-email-input" class="field-control" placeholder="Masukkan email user terdaftar..." autocomplete="off" required />
          </div>
          <button type="submit" class="btn-primary" style="height:38px;padding:0 14px;">Tambah Karyawan</button>
        </form>

        <div>
          <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;color:var(--muted-text);margin-bottom:8px;">Daftar Karyawan (<span id="ws-members-count-label">0</span>)</div>
          <div id="ws-members-list" class="ws-members-list"></div>
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn-secondary" id="btn-cancel-ws-members">Tutup</button>
      </div>
    </div>
  </div>

  <script>
    window.__TEBAR_WORKSPACE_ACTIVE_ID__ = @json($activeId);
    window.__TEBAR_WORKSPACE_UPDATE_BASE__ = @json(url('/workspace'));
    window.__TEBAR_WORKSPACE_SWITCH_URL__ = @json(route('workspace.switch'));
    window.__TEBAR_WORKSPACE_SYNC_URL__ = @json(route('workspace.sync'));
  </script>
@endsection
