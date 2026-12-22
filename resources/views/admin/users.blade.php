@extends('layouts.admin')

@section('title', 'Manajemen User — Panel Admin TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Administrator</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Manajemen User</span>
@endsection

@section('content')
  <style>
    .admin-users-card input,
    .admin-users-card input::placeholder,
    .admin-users-card select {
      font-family: 'JetBrains Mono', monospace;
      font-size: 13px;
    }
    .admin-users-card button {
      font-family: inherit;
    }
  </style>
  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Manajemen User</h1>
          <span class="role-pill is-admin">Admin</span>
        </div>
        <p class="section-sub">Kelola akun pengguna, role, dan sinkronisasi user dari SSO Damai Jaya</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <button type="button" id="btn-open-erp-sync" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">
        Tarik User dari SSO
      </button>
      <span class="badge-status connected">
        <span class="dot"></span>
        <span>{{ $users->count() }} user terdaftar</span>
      </span>
    </div>
  </div>

  @if (session('status'))
    <div class="alert-banner is-success" style="margin-bottom:14px;">{{ session('status') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert-banner is-danger" style="margin-bottom:14px;">{{ $errors->first() }}</div>
  @endif

  <section class="card bulk-section admin-users-card" style="margin-bottom:16px;">
    <div class="bulk-section-head" style="margin-bottom:12px;">
      <h2 class="bulk-section-title" style="margin:0;font-size:15px;">Tambah User Baru</h2>
    </div>
    <form method="POST" action="{{ route('admin.users.store') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;align-items:end;">
      @csrf
      <div>
        <label style="display:block;font-size:12.5px;font-weight:600;margin-bottom:4px;color:var(--heading);" for="new-user-name">Nama Lengkap</label>
        <input id="new-user-name" type="text" name="name" placeholder="Nama lengkap" required style="width:100%;height:38px;padding:0 12px;border:1px solid var(--border);border-radius:8px;box-sizing:border-box;" />
      </div>
      <div>
        <label style="display:block;font-size:12.5px;font-weight:600;margin-bottom:4px;color:var(--heading);" for="new-user-email">Email</label>
        <input id="new-user-email" type="email" name="email" placeholder="nama@email.com" required style="width:100%;height:38px;padding:0 12px;border:1px solid var(--border);border-radius:8px;box-sizing:border-box;" />
      </div>
      <div>
        <label style="display:block;font-size:12.5px;font-weight:600;margin-bottom:4px;color:var(--heading);" for="new-user-pass">Password</label>
        <input id="new-user-pass" type="password" name="password" placeholder="Minimal 6 karakter" required style="width:100%;height:38px;padding:0 12px;border:1px solid var(--border);border-radius:8px;box-sizing:border-box;" />
      </div>
      <div>
        <label style="display:block;font-size:12.5px;font-weight:600;margin-bottom:4px;color:var(--heading);" for="new-user-role">Role</label>
        <select id="new-user-role" name="role" style="width:100%;height:38px;padding:0 10px;border:1px solid var(--border);border-radius:8px;box-sizing:border-box;background:#fff;">
          <option value="user">User</option>
          <option value="admin">Admin</option>
        </select>
      </div>
      <div>
        <button type="submit" class="btn-primary" style="width:100%;height:38px;justify-content:center;">+ Tambah User</button>
      </div>
    </form>
  </section>

  <section class="card" style="padding:0;overflow:hidden;">
    <div style="overflow-x:auto;">
      <table style="width:100%;border-collapse:collapse;font-size:13.5px;">
        <thead>
          <tr style="background:var(--surface-subtle,#f8fafc);border-bottom:1px solid var(--border);text-align:left;color:var(--muted-text);font-size:12px;text-transform:uppercase;letter-spacing:0.03em;">
            <th style="padding:12px 16px;">Nama</th>
            <th style="padding:12px 16px;">Email</th>
            <th style="padding:12px 16px;">Role</th>
            <th style="padding:12px 16px;">Status</th>
            <th style="padding:12px 16px;text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($users as $u)
            <tr style="border-bottom:1px solid var(--border-subtle,#f1f5f9);">
              <td style="padding:12px 16px;font-weight:600;color:var(--heading);">{{ $u->name }}</td>
              <td style="padding:12px 16px;color:var(--muted-text);">{{ $u->email }}</td>
              <td style="padding:12px 16px;">
                <span class="role-pill {{ strtolower((string) ($u->role ?? 'user')) === 'admin' ? 'is-admin' : '' }}">
                  {{ strtoupper((string) ($u->role ?? 'user')) }}
                </span>
              </td>
              <td style="padding:12px 16px;">
                @if ($u->is_active ?? true)
                  <span class="badge-status connected"><span class="dot"></span><span>Aktif</span></span>
                @else
                  <span class="badge-status disconnected"><span class="dot"></span><span>Nonaktif</span></span>
                @endif
              </td>
              <td style="padding:12px 16px;text-align:right;">
                <form method="POST" action="{{ route('admin.users.destroy', $u) }}" style="display:inline;" class="js-delete-user-form" data-user-name="{{ $u->name }}">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;color:#b91c1c;">Hapus</button>
                </form>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="5" style="text-align:center;color:var(--muted-text);padding:24px;">Belum ada user.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <!-- Modal Tarik User dari SSO -->
  <div id="erp-sync-modal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.45);z-index:100;align-items:center;justify-content:center;padding:16px;">
    <div style="background:#fff;border-radius:14px;width:100%;max-width:560px;padding:20px;box-shadow:0 20px 40px rgba(15,23,42,0.18);">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
        <h3 style="margin:0;font-size:16px;font-weight:700;">Tarik User dari SSO Damai Jaya</h3>
        <button type="button" id="btn-close-erp-sync" class="btn-secondary" style="height:28px;padding:0 10px;font-size:12px;">Tutup</button>
      </div>
      <div style="display:flex;gap:8px;margin-bottom:12px;">
        <input type="text" id="erp-api-key-input" placeholder="API Key ERP (opsional jika sudah tersimpan)" style="flex:1;height:36px;padding:0 10px;border:1px solid var(--border);border-radius:8px;" />
        <button type="button" id="btn-fetch-erp" class="btn-primary" style="height:36px;padding:0 14px;">Muat User</button>
      </div>
      <div id="erp-users-list" style="max-height:280px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;"></div>
    </div>
  </div>

  <script>
    (() => {
      const modal = document.getElementById('erp-sync-modal');
      const btnOpen = document.getElementById('btn-open-erp-sync');
      const btnClose = document.getElementById('btn-close-erp-sync');
      const btnFetch = document.getElementById('btn-fetch-erp');
      const keyInput = document.getElementById('erp-api-key-input');
      const listEl = document.getElementById('erp-users-list');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

      async function loadErpUsers() {
        listEl.innerHTML = '<div style="font-size:13px;color:var(--muted-text);">Mengambil daftar user dari SSO...</div>';
        const res = await fetch('{{ route('admin.users.erp') }}', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ erp_api_key: keyInput.value.trim() }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          listEl.innerHTML = `<div style="font-size:13px;color:#b91c1c;">${data.message || 'Gagal mengambil user SSO.'}</div>`;
          return;
        }
        const users = data.users || [];
        if (!users.length) {
          listEl.innerHTML = '<div style="font-size:13px;color:var(--muted-text);">Tidak ada user ditemukan.</div>';
          return;
        }
        listEl.innerHTML = users.map((u, idx) => `
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 10px;border:1px solid var(--border);border-radius:8px;">
            <div style="min-width:0;">
              <div style="font-size:13px;font-weight:600;">${u.name}</div>
              <div style="font-size:12px;color:var(--muted-text);">${u.email} · ${u.role.toUpperCase()}</div>
            </div>
            <button type="button" class="btn-primary" data-import-idx="${idx}" ${u.already_registered ? 'disabled style="opacity:.5;height:30px;padding:0 10px;font-size:12px;"' : 'style="height:30px;padding:0 10px;font-size:12px;"'}>
              ${u.already_registered ? 'Terdaftar' : 'Import'}
            </button>
          </div>
        `).join('');

        listEl.querySelectorAll('[data-import-idx]').forEach((b) => {
          b.addEventListener('click', async () => {
            const u = users[Number(b.dataset.importIdx)];
            b.disabled = true;
            const impRes = await fetch('{{ route('admin.users.import-erp') }}', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
              body: JSON.stringify({ users: [u] }),
            });
            if (impRes.ok) {
              b.textContent = 'Terdaftar';
              window.location.reload();
            } else {
              b.disabled = false;
            }
          });
        });
      }

      btnOpen.addEventListener('click', () => { modal.style.display = 'flex'; loadErpUsers(); });
      btnClose.addEventListener('click', () => { modal.style.display = 'none'; });
      btnFetch.addEventListener('click', loadErpUsers);

      document.querySelectorAll('.js-delete-user-form').forEach((form) => {
        form.addEventListener('submit', (e) => {
          if (form.dataset.confirmed === '1') return;
          e.preventDefault();
          const name = form.dataset.userName || 'user ini';
          if (typeof Swal !== 'undefined') {
            Swal.fire({
              icon: 'warning',
              title: 'Hapus User?',
              text: `Yakin ingin menghapus ${name}?`,
              showCancelButton: true,
              confirmButtonText: 'Ya, Hapus',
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
              if (r.isConfirmed) {
                form.dataset.confirmed = '1';
                form.submit();
              }
            });
          }
        });
      });
    })();
  </script>
@endsection
