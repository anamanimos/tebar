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
            <th>Hak Akses &amp; Anggota</th>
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
                    <span class="badge-type">Anggota</span>
                    @if (!empty($ws['owner_name']))
                      <span style="font-size:12px;color:var(--muted-text);">Pemilik: {{ $ws['owner_name'] }}</span>
                    @endif
                  @else
                    <span class="badge-status connected" style="padding:2px 8px;font-size:11px;">
                      <span class="dot"></span>
                      <span>Pemilik / Admin</span>
                    </span>
                    @if ($membersCount > 0)
                      <span style="font-size:12px;color:var(--muted-text);">{{ $membersCount }} anggota</span>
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
                  <button
                    type="button"
                    class="btn-secondary js-ws-members-open"
                    data-ws-id="{{ $ws['id'] }}"
                    style="height:32px;padding:0 11px;font-size:12px;"
                  >Anggota ({{ $membersCount }})</button>
                @endif
                <form method="POST" action="{{ route('workspace.switch') }}" style="display:inline;">
                  @csrf
                  <input type="hidden" name="profile_id" value="{{ $ws['id'] }}" />
                  <input type="hidden" name="workspace_name" value="{{ $ws['name'] }}" />
                  <input type="hidden" name="redirect_to" value="akun" />
                  <button type="submit" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Hubungkan akun</button>
                </form>

                @if ($canManage)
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
                @endif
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

  <!-- Modal Kelola Anggota Workspace -->
  <div class="modal-backdrop" id="ws-members-modal" role="dialog" aria-modal="true" aria-labelledby="ws-members-modal-title">
    <div class="modal-card" style="max-width:540px;">
      <div class="modal-head">
        <div>
          <h3 id="ws-members-modal-title">Kelola Hak Akses Workspace</h3>
          <p id="ws-members-modal-sub" style="margin:2px 0 0;font-size:12px;color:var(--muted-text);"></p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-ws-members" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:14px;">
        <form id="ws-add-member-form" style="display:flex;flex-direction:column;gap:8px;">
          <div class="field-group">
            <label for="ws-member-user-select">Pilih User Terdaftar</label>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <select id="ws-member-user-select" class="field-control" style="flex:1;min-width:220px;">
                <option value="">Memuat daftar user...</option>
              </select>
              <button type="submit" id="ws-add-member-submit" class="btn-primary" style="height:38px;padding:0 14px;flex-shrink:0;">Tambah Akses</button>
            </div>
          </div>
          <div style="font-size:11.5px;color:var(--muted-text);">
            Atau masukkan email user secara manual:
            <input type="email" id="ws-member-email-input" class="field-control" style="margin-top:5px;height:34px;font-size:12.5px;" placeholder="email@domain.com (opsional jika sudah memilih di atas)" autocomplete="off" />
          </div>
        </form>

        <div id="ws-member-feedback" style="font-size:12.5px;" hidden></div>

        <div>
          <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;color:var(--muted-text);margin-bottom:8px;">
            User dengan Akses (<span id="ws-members-count-label">0</span>)
          </div>
          <div id="ws-members-list" style="display:flex;flex-direction:column;gap:8px;max-height:260px;overflow-y:auto;"></div>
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

    (() => {
      const modal = document.getElementById('ws-members-modal');
      const subEl = document.getElementById('ws-members-modal-sub');
      const listEl = document.getElementById('ws-members-list');
      const countEl = document.getElementById('ws-members-count-label');
      const formEl = document.getElementById('ws-add-member-form');
      const userSelect = document.getElementById('ws-member-user-select');
      const emailInput = document.getElementById('ws-member-email-input');
      const submitBtn = document.getElementById('ws-add-member-submit');
      const feedbackEl = document.getElementById('ws-member-feedback');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      let activeWsId = '';

      function esc(str) {
        return String(str ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      function showFeedback(msg, isError) {
        if (!feedbackEl) return;
        feedbackEl.hidden = !msg;
        feedbackEl.textContent = msg || '';
        feedbackEl.style.color = isError ? '#b91c1c' : '#047857';
      }

      function renderMembersPayload(data) {
        if (subEl) {
          subEl.textContent = (data.workspace?.name || 'Workspace') + ' · Pemilik: ' + (data.workspace?.owner_name || '-');
        }
        const members = Array.isArray(data.members) ? data.members : [];
        if (countEl) countEl.textContent = String(members.length);

        const rowBtn = document.querySelector('.js-ws-members-open[data-ws-id="' + activeWsId + '"]');
        if (rowBtn) rowBtn.textContent = 'Anggota (' + members.length + ')';

        if (window.__TEBAR_DATA__ && Array.isArray(window.__TEBAR_DATA__.workspaces)) {
          const item = window.__TEBAR_DATA__.workspaces.find((w) => w.id === activeWsId);
          if (item) {
            item.members = members;
            item.members_count = members.length;
          }
        }

        if (userSelect) {
          const avail = Array.isArray(data.available_users) ? data.available_users : [];
          if (avail.length === 0) {
            userSelect.innerHTML = '<option value="">Semua user aktif sudah memiliki akses</option>';
          } else {
            userSelect.innerHTML = '<option value="">-- Pilih user yang ingin diberi akses --</option>' +
              avail.map((u) => '<option value="' + esc(u.email) + '">' + esc(u.name) + ' (' + esc(u.email) + ')</option>').join('');
          }
        }

        if (!listEl) return;
        if (members.length === 0) {
          listEl.innerHTML = '<div style="padding:14px;border:1px dashed var(--border);border-radius:10px;text-align:center;font-size:12.5px;color:var(--muted-text);">Belum ada user tambahan yang diberi akses ke workspace ini.</div>';
          return;
        }

        listEl.innerHTML = members.map((m) =>
          '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid var(--border-subtle);border-radius:10px;background:#f8fafc;">' +
            '<div style="min-width:0;">' +
              '<div style="font-size:13px;font-weight:600;color:var(--heading);">' + esc(m.name) + '</div>' +
              '<div style="font-size:11.5px;color:var(--muted-text);">' + esc(m.email) + '</div>' +
            '</div>' +
            '<button type="button" class="btn-secondary js-ws-remove-member" data-user-id="' + Number(m.id) + '" data-user-name="' + esc(m.name) + '" style="height:28px;padding:0 10px;font-size:11.5px;color:#b91c1c;border-color:#fecaca;background:#fef2f2;">Cabut Akses</button>' +
          '</div>'
        ).join('');
      }

      async function openMembersModal(wsId) {
        if (!wsId) return;
        activeWsId = wsId;
        showFeedback('', false);
        if (emailInput) emailInput.value = '';
        if (modal) modal.classList.add('open');
        if (listEl) listEl.innerHTML = '<div style="padding:12px;font-size:12.5px;color:var(--muted-text);">Memuat daftar anggota...</div>';

        try {
          const resp = await fetch('/workspace/' + encodeURIComponent(wsId) + '/members', {
            headers: { 'Accept': 'application/json' },
          });
          const data = await resp.json();
          if (!resp.ok || !data.ok) throw new Error(data.message || 'Gagal memuat anggota.');
          renderMembersPayload(data);
        } catch (err) {
          showFeedback(err.message || 'Gagal memuat anggota.', true);
        }
      }

      function closeMembersModal() {
        modal?.classList.remove('open');
      }

      // Event delegation works both for initial SSR rows and after search/filter re-renders
      document.addEventListener('click', (e) => {
        const trigger = e.target.closest('.js-ws-members-open');
        if (trigger) {
          openMembersModal(trigger.getAttribute('data-ws-id') || '');
        }
      });
      document.addEventListener('tebar:open-ws-members', (e) => {
        if (e.detail?.id) openMembersModal(e.detail.id);
      });
      document.getElementById('btn-close-ws-members')?.addEventListener('click', closeMembersModal);
      document.getElementById('btn-cancel-ws-members')?.addEventListener('click', closeMembersModal);
      modal?.addEventListener('click', (e) => {
        if (e.target === modal) closeMembersModal();
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal?.classList.contains('open')) closeMembersModal();
      });

      formEl?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const chosenEmail = (emailInput?.value.trim() || userSelect?.value.trim() || '');
        if (!activeWsId) return;
        if (!chosenEmail) {
          showFeedback('Pilih user terlebih dahulu atau masukkan email user.', true);
          return;
        }
        showFeedback('', false);
        if (submitBtn) submitBtn.disabled = true;
        try {
          const resp = await fetch('/workspace/' + encodeURIComponent(activeWsId) + '/members', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ email: chosenEmail }),
          });
          const data = await resp.json();
          if (!resp.ok || !data.ok) throw new Error(data.message || 'Gagal menambahkan anggota.');
          if (emailInput) emailInput.value = '';
          if (userSelect) userSelect.value = '';
          renderMembersPayload(data);
          showFeedback('Hak akses workspace berhasil diberikan.', false);
        } catch (err) {
          showFeedback(err.message || 'Gagal menambahkan anggota.', true);
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });

      listEl?.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-ws-remove-member');
        if (!btn || !activeWsId) return;
        const uid = btn.getAttribute('data-user-id');
        const uname = btn.getAttribute('data-user-name') || 'user ini';

        const runDetach = async () => {
          showFeedback('', false);
          try {
            const resp = await fetch('/workspace/' + encodeURIComponent(activeWsId) + '/members/' + encodeURIComponent(uid), {
              method: 'DELETE',
              headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) throw new Error(data.message || 'Gagal mencabut akses.');
            renderMembersPayload(data);
            showFeedback('Hak akses user dicabut.', false);
          } catch (err) {
            showFeedback(err.message || 'Gagal mencabut akses.', true);
          }
        };

        if (typeof Swal !== 'undefined') {
          Swal.fire({
            icon: 'warning',
            title: 'Cabut akses ' + uname + '?',
            text: 'User ini tidak akan bisa mengakses workspace maupun akun di dalamnya lagi.',
            showCancelButton: true,
            confirmButtonText: 'Ya, Cabut Akses',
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
            if (r.isConfirmed) runDetach();
          });
        }
      });

      function maybeOpenFromHash() {
        if (window.location.hash === '#anggota' && window.__TEBAR_WORKSPACE_ACTIVE_ID__) {
          const activeBtn = document.querySelector('.js-ws-members-open[data-ws-id="' + window.__TEBAR_WORKSPACE_ACTIVE_ID__ + '"]');
          if (activeBtn) {
            openMembersModal(window.__TEBAR_WORKSPACE_ACTIVE_ID__);
          }
        }
      }
      maybeOpenFromHash();
      window.addEventListener('hashchange', maybeOpenFromHash);
      document.getElementById('btn-popover-manage-members')?.addEventListener('click', (e) => {
        if (window.__TEBAR_WORKSPACE_ACTIVE_ID__) {
          e.preventDefault();
          document.getElementById('workspace-popover')?.classList.remove('open');
          openMembersModal(window.__TEBAR_WORKSPACE_ACTIVE_ID__);
        }
      });
    })();
  </script>
@endsection
