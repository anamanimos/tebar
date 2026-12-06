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
    <button type="button" class="btn-primary" data-open-create-ws>
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      <span>Buat workspace</span>
    </button>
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

    <div class="page-title-actions">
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
          @endphp
          <tr>
            <td>
              <div class="ws-row-identity">
                <span class="ws-row-initial">{{ $ws['initial'] }}</span>
                <span class="ws-row-name">{{ $ws['name'] }}</span>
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

  <script>
    window.__TEBAR_WORKSPACE_ACTIVE_ID__ = @json($activeId);
    window.__TEBAR_WORKSPACE_UPDATE_BASE__ = @json(url('/workspace'));
    window.__TEBAR_WORKSPACE_SWITCH_URL__ = @json(route('workspace.switch'));
  </script>
@endsection
