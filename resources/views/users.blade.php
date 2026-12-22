@extends('layouts.app')

@section('title', 'Manajemen User — Panel Admin TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Admin</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Manajemen User</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">User</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">{{ count($usersList) }} user terdaftar</p>
    </div>
    <button type="button" class="btn-primary" id="btn-mobile-add-user" data-open-create-user style="height:32px;padding:0 12px;font-size:12.5px;">+ User</button>
  </header>
@endsection

@section('content')
  @php
    $totalUsers = count($usersList);
    $activeUsers = count(array_filter($usersList, fn ($u) => !empty($u['is_active'])));
  @endphp

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Manajemen User &amp; Role</h1>
          <span class="badge-type" id="users-count-pill">{{ $totalUsers }} user</span>
        </div>
        <p class="section-sub" id="users-summary">Menampilkan {{ $totalUsers }} dari {{ $totalUsers }} user &middot; Khusus Admin</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--success-text);">
        <span style="width:7px;height:7px;border-radius:9999px;background:var(--success-dot);"></span>
        <span>{{ $activeUsers }}/{{ $totalUsers }} aktif</span>
      </span>
      @if ($totalUsers >= 2)
        <button type="button" class="btn-secondary" id="btn-open-merge-user" data-open-merge-user style="height:32px;padding:0 12px;font-size:12.5px;">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M6 21V9a9 9 0 0 0 9 9"/></svg>
          <span>Merge User</span>
        </button>
      @endif
      <button type="button" class="btn-secondary" id="btn-open-erp-users" data-open-erp-users style="height:32px;padding:0 12px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        <span>Ambil dari {{ $erpConfig['host'] ?? 'app.damaijaya.my.id' }}</span>
      </button>
      <button type="button" class="btn-primary" data-open-create-user style="height:32px;padding:0 13px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span>Tambah User</span>
      </button>
    </div>
  </div>

  @include('partials.filter-toolbar', [
    'searchId' => 'search-users',
    'searchPlaceholder' => 'Cari nama atau email user...',
    'modalTitle' => 'Filter User',
  ])

  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="users-table">
        <thead>
          <tr>
            <th>User</th>
            <th>Role</th>
            <th>Workspace</th>
            <th>Status</th>
            <th>Bergabung</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody id="users-tbody">
          @foreach ($usersList as $u)
            <tr>
              <td>
                <div class="akun-cell">
                  <div class="ws-row-initial" style="width:32px;height:32px;font-size:12px;">{{ mb_strtoupper(mb_substr($u['name'], 0, 1)) }}</div>
                  <div class="akun-info">
                    <span class="akun-name">{{ $u['name'] }}</span>
                    <span class="akun-username">{{ $u['email'] }}</span>
                  </div>
                </div>
              </td>
              <td>
                @if ($u['role'] === 'admin')
                  <span class="role-pill is-admin">Admin</span>
                @else
                  <span class="role-pill is-user">User</span>
                @endif
              </td>
              <td>
                <span style="font-size:12.5px;color:var(--body);">{{ $u['owned_workspaces_count'] }} Pemilik &middot; {{ $u['member_workspaces_count'] }} Karyawan</span>
              </td>
              <td>
                <span class="badge-status {{ $u['is_active'] ? 'connected' : 'disconnected' }}">
                  <span class="dot"></span>
                  <span>{{ $u['is_active'] ? 'Aktif' : 'Nonaktif' }}</span>
                </span>
              </td>
              <td>
                <span style="font-size:12.5px;color:var(--muted-text);">{{ $u['created_at_formatted'] }}</span>
              </td>
              <td style="text-align:right;">
                <div style="display:inline-flex;align-items:center;gap:6px;">
                  <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;" data-edit-user='@json($u)'>Edit</button>
                  @if ((int) auth()->id() !== (int) $u['id'])
                    <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;" data-merge-user="{{ $u['id'] }}">Merge</button>
                    <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;color:#b91c1c;border-color:#fecaca;" data-delete-user="{{ $u['id'] }}" data-delete-user-name="{{ $u['name'] }}">Hapus</button>
                  @endif
                </div>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>

  <!-- Modal Tambah / Edit User -->
  <div class="modal-backdrop" id="user-form-modal" role="dialog" aria-modal="true" aria-labelledby="user-modal-title">
    <div class="modal-card">
      <div class="modal-head">
        <h3 id="user-modal-title">Tambah User Baru</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-user-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="admin-user-form">
        <input type="hidden" id="user-form-id" value="" />
        <div class="modal-body">
          <div class="field-group">
            <label for="user-form-name">Nama Lengkap</label>
            <input type="text" id="user-form-name" name="name" class="field-control" required maxlength="120" />
          </div>
          <div class="field-group">
            <label for="user-form-email">Email</label>
            <input type="email" id="user-form-email" name="email" class="field-control" required maxlength="255" />
          </div>
          <div class="field-group">
            <label for="user-form-role">Role</label>
            <select id="user-form-role" name="role" class="field-control">
              <option value="user">User (Dapat buat workspace &amp; tambah karyawan)</option>
              <option value="admin">Admin (Akses penuh &amp; manajemen user)</option>
            </select>
          </div>
          <div class="field-group">
            <label for="user-form-password">Password <span id="user-password-hint" style="font-weight:400;color:var(--muted-text);">(minimal 6 karakter)</span></label>
            <input type="password" id="user-form-password" name="password" class="field-control" minlength="6" />
          </div>
          <label class="auth-remember">
            <input type="checkbox" id="user-form-active" name="is_active" value="1" checked />
            <span>Akun aktif (bisa login)</span>
          </label>
        </div>
        <div class="modal-foot">
          <button type="button" class="btn-secondary" id="btn-cancel-user-modal">Batal</button>
          <button type="submit" class="btn-primary" id="btn-submit-user-modal">Simpan User</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Merge User -->
  <div class="modal-backdrop" id="user-merge-modal" role="dialog" aria-modal="true" aria-labelledby="user-merge-modal-title">
    <div class="modal-card" style="max-width:500px;">
      <div class="modal-head">
        <h3 id="user-merge-modal-title">Merge / Gabung Akun User</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-merge-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="admin-user-merge-form">
        <div class="modal-body" style="gap:12px;">
          <div class="api-notice" style="background:rgba(37,99,235,0.06);border-color:rgba(37,99,235,0.2);color:var(--body);font-size:12px;line-height:1.5;">
            Seluruh <strong>Workspace (Pemilik &amp; Karyawan)</strong>, <strong>Media Galeri</strong>, <strong>Draft Bulk Post</strong>, <strong>Pengaturan yang belum ada di akun tujuan</strong>, serta tautan SSO akan dipindahkan ke Akun Tujuan. Akun Sumber akan dihapus permanen.
          </div>
          <div class="field-group">
            <label for="merge-source-user">Akun Sumber (Akan Digabungkan &amp; Dihapus)</label>
            <select id="merge-source-user" name="source_user_id" class="field-control" required></select>
          </div>
          <div class="field-group">
            <label for="merge-target-user">Akun Tujuan (Akun Utama yang Dipertahankan)</label>
            <select id="merge-target-user" name="target_user_id" class="field-control" required></select>
          </div>
        </div>
        <div class="modal-foot">
          <button type="button" class="btn-secondary" id="btn-cancel-merge-modal">Batal</button>
          <button type="submit" class="btn-primary" id="btn-submit-merge-modal">Gabungkan Sekarang</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Ambil / Buat User dari app.damaijaya.my.id -->
  <div class="modal-backdrop" id="erp-user-import-modal" role="dialog" aria-modal="true" aria-labelledby="erp-import-modal-title">
    <div class="modal-card" style="max-width:680px;">
      <div class="modal-head">
        <div>
          <h3 id="erp-import-modal-title">Ambil User dari {{ $erpConfig['host'] ?? 'app.damaijaya.my.id' }}</h3>
          <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Pilih karyawan dari ERP Damai Jaya untuk dibuatkan akun di TEBAR (otomatis tertaut SSO)</p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-erp-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:12px;">
        <div id="erp-api-key-box" {{ !empty($erpConfig['has_api_key']) ? 'hidden' : '' }} style="padding:10px 12px;border:1px solid var(--border-subtle);border-radius:8px;background:rgba(37,99,235,0.04);display:flex;flex-direction:column;gap:8px;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
            <label for="erp-import-api-key" style="font-size:12px;font-weight:600;color:var(--heading);margin:0;">API Key ERP (<code>X-API-Key</code> dari {{ $erpConfig['host'] ?? 'app.damaijaya.my.id' }}/api_management)</label>
            <a href="{{ route('admin.sso.index') }}" style="font-size:11.5px;color:var(--primary);">Kelola di Panel SSO</a>
          </div>
          <input type="password" id="erp-import-api-key" class="field-control font-mono" placeholder="Masukkan API Key ERP dengan akses Read Users..." />
        </div>

        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <input type="search" id="erp-user-search" class="field-control" style="flex:1;min-width:200px;" placeholder="Cari nama atau email user ERP..." />
          <button type="button" class="btn-primary" id="btn-fetch-erp-users" style="height:36px;padding:0 14px;font-size:12.5px;">Muat Daftar User</button>
          @if (!empty($erpConfig['has_api_key']))
            <button type="button" class="btn-secondary" id="btn-toggle-erp-key" style="height:36px;padding:0 11px;font-size:12px;">Ganti API Key</button>
          @endif
        </div>

        <div id="erp-user-status" style="font-size:12px;color:var(--muted-text);">Klik &ldquo;Muat Daftar User&rdquo; untuk mengambil daftar karyawan aktif.</div>

        <div style="max-height:310px;overflow-y:auto;border:1px solid var(--border-subtle);border-radius:8px;">
          <table class="hidro-table" id="erp-users-table" style="font-size:12.5px;">
            <thead>
              <tr>
                <th style="width:36px;"><input type="checkbox" id="erp-select-all" title="Pilih semua yang belum terdaftar" /></th>
                <th>User di {{ $erpConfig['host'] ?? 'app.damaijaya.my.id' }}</th>
                <th>Role TEBAR</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="erp-users-tbody">
              <tr><td colspan="4" style="text-align:center;padding:24px;color:var(--muted-text);">Belum ada data dimuat.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
      <div class="modal-foot" style="justify-content:space-between;">
        <span id="erp-selected-count" style="font-size:12px;color:var(--muted-text);">0 user dipilih</span>
        <div style="display:flex;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-cancel-erp-modal">Batal</button>
          <button type="button" class="btn-primary" id="btn-submit-erp-import" disabled>Buat User Terpilih</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    window.__TEBAR_USERS_LIST__ = @json($usersList);
    window.__TEBAR_USERS_BASE__ = @json(url('/admin/users'));
    window.__TEBAR_CURRENT_USER_ID__ = @json(auth()->id());
    window.__TEBAR_ERP_USER_CFG__ = @json($erpConfig ?? ['host' => 'app.damaijaya.my.id', 'has_api_key' => false]);
  </script>
@endsection
