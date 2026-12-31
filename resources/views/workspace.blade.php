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
              $bp = is_array($ws['business_profile'] ?? null) ? $ws['business_profile'] : null;
              $hasBiz = $bp && (! empty($bp['business_description']) || ! empty($bp['ideal_audience']) || ! empty($bp['industry']));
              $sugCount = is_array($bp['suggested_keywords'] ?? null) ? count($bp['suggested_keywords']) : 0;
            @endphp
            <tr>
              <td>
                <div class="ws-row-identity" style="flex-wrap:wrap;">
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
                <div class="js-ws-biz-summary" data-ws-biz-summary="{{ $ws['id'] }}" style="padding-left:44px;margin-top:3px;font-size:11.5px;color:var(--muted-text);">
                  @if ($hasBiz)
                    <span>{{ $bp['industry'] ?: 'Bisnis diatur' }}{{ $sugCount > 0 ? " · {$sugCount} saran keyword AI" : '' }}</span>
                  @else
                    <span>Detail bisnis belum diatur</span>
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
                <button
                  type="button"
                  class="btn-secondary js-ws-biz-open"
                  data-ws-id="{{ $ws['id'] }}"
                  style="height:32px;padding:0 11px;font-size:12px;"
                >Detail Bisnis</button>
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
    <div class="modal-card" style="max-width:620px;max-height:90vh;display:flex;flex-direction:column;">
      <div class="modal-head" style="flex-shrink:0;">
        <h3 id="edit-ws-modal-title">Edit Workspace &amp; Detail Bisnis</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-edit-ws" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form method="POST" id="edit-workspace-form" action="" style="display:flex;flex-direction:column;min-height:0;">
        @csrf
        @method('PATCH')
        <div class="modal-body" style="overflow-y:auto;gap:12px;">
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div class="field-group">
              <label for="edit-ws-name">Nama Workspace *</label>
              <input type="text" id="edit-ws-name" name="name" class="field-control" required maxlength="100" />
            </div>
            <div class="field-group">
              <label for="edit-ws-external">External ID (opsional)</label>
              <input type="text" id="edit-ws-external" name="external_id" class="field-control" maxlength="128" />
            </div>
          </div>

          <div style="border-top:1px solid var(--border-subtle);padding-top:12px;margin-top:2px;">
            <div style="font-size:12.5px;font-weight:700;color:var(--heading);margin-bottom:2px;">Detail Bisnis Workspace (Untuk Saran AI &amp; Filter Target IG)</div>
            <p style="margin:0 0 10px;font-size:11.5px;color:var(--muted-text);">Opsional: isi profil usaha di workspace ini agar AI dapat menyarankan keyword Auto-Follow &amp; Auto-Like yang relevan.</p>
            <div style="display:flex;flex-direction:column;gap:10px;">
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                <div class="field-group">
                  <label for="edit-ws-biz-name">Nama Bisnis / Brand</label>
                  <input type="text" id="edit-ws-biz-name" name="business_name" class="field-control" maxlength="180" placeholder="cth: Seragam Malang" />
                </div>
                <div class="field-group">
                  <label for="edit-ws-biz-industry">Bidang Usaha</label>
                  <input type="text" id="edit-ws-biz-industry" name="industry" class="field-control" maxlength="120" placeholder="cth: Konveksi Seragam & Wearpack" />
                </div>
              </div>
              <div class="field-group">
                <label for="edit-ws-biz-desc">Deskripsi Produk / Jasa</label>
                <textarea id="edit-ws-biz-desc" name="business_description" class="field-control" style="min-height:60px;padding:8px 10px;" placeholder="Jelaskan produk/jasa dan keunggulannya..."></textarea>
              </div>
              <div class="field-group">
                <label for="edit-ws-biz-ideal">Target Audiens Ideal</label>
                <textarea id="edit-ws-biz-ideal" name="ideal_audience" class="field-control" style="min-height:54px;padding:8px 10px;" placeholder="cth: Sekolah, pembina OSIS, HRD perusahaan, panitia acara"></textarea>
              </div>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                <div class="field-group">
                  <label for="edit-ws-biz-avoid">Pihak yang Ditolak / Blacklist</label>
                  <input type="text" id="edit-ws-biz-avoid" name="avoid_audience" class="field-control" placeholder="cth: Sesama konveksi, toko kain, reseller" />
                </div>
                <div class="field-group">
                  <label for="edit-ws-biz-loc">Area / Lokasi Fokus</label>
                  <input type="text" id="edit-ws-biz-loc" name="target_locations" class="field-control" placeholder="cth: Malang, Jawa Timur" />
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-foot" style="flex-shrink:0;">
          <button type="button" class="btn-secondary" id="btn-cancel-edit-ws">Batal</button>
          <button type="submit" class="btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Detail Bisnis Workspace & Saran Keyword AI -->
  <div class="modal-backdrop" id="ws-business-modal" role="dialog" aria-modal="true" aria-labelledby="ws-biz-modal-title" data-backdrop="static">
    <div class="modal-card" style="max-width:720px;width:100%;max-height:90vh;display:flex;flex-direction:column;">
      <div class="modal-head" style="flex-shrink:0;">
        <div>
          <div style="font-size:11.5px;font-weight:600;color:var(--muted-text);" id="ws-biz-modal-sub">Workspace</div>
          <h3 id="ws-biz-modal-title" style="margin:2px 0 0;">Detail Bisnis Workspace &amp; Saran Kata Kunci AI</h3>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-ws-biz" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:12px;overflow-y:auto;">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div class="field-group">
            <label for="ws-biz-name">Nama Bisnis / Brand *</label>
            <input type="text" id="ws-biz-name" class="field-control" placeholder="cth: Seragam Malang" />
          </div>
          <div class="field-group">
            <label for="ws-biz-industry">Bidang Usaha</label>
            <input type="text" id="ws-biz-industry" class="field-control" placeholder="cth: Konveksi Seragam" />
          </div>
        </div>
        <div class="field-group">
          <label for="ws-biz-desc">Deskripsi Produk / Jasa &amp; Keunggulan *</label>
          <textarea id="ws-biz-desc" class="field-control" style="min-height:68px;padding:8px 10px;" placeholder="Jelaskan apa yang dijual, minimal order, dan keunggulan utama..."></textarea>
        </div>
        <div class="field-group">
          <label for="ws-biz-ideal">Target Audiens Ideal *</label>
          <textarea id="ws-biz-ideal" class="field-control" style="min-height:58px;padding:8px 10px;" placeholder="cth: Sekolah, pembina OSIS, HRD perusahaan, panitia event"></textarea>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div class="field-group">
            <label for="ws-biz-avoid">Akun yang Harus Ditolak / Blacklist</label>
            <input type="text" id="ws-biz-avoid" class="field-control" placeholder="cth: Sesama konveksi, toko kain, spam" />
          </div>
          <div class="field-group">
            <label for="ws-biz-loc">Lokasi Fokus (Opsional)</label>
            <input type="text" id="ws-biz-loc" class="field-control" placeholder="cth: Malang, Jawa Timur" />
          </div>
        </div>
        <div id="ws-biz-ai-box" style="display:none;padding:12px 14px;border-radius:10px;border:1px solid var(--border-blue-tint);background:var(--surface-blue-tint);">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
            <strong style="font-size:12.5px;color:var(--primary);">&#10023; Saran Strategi &amp; Kata Kunci AI</strong>
            <a href="{{ route('automations.index') }}" id="btn-ws-biz-use-auto" class="btn-primary" style="height:28px;padding:0 11px;font-size:11.5px;text-decoration:none;display:inline-flex;align-items:center;">Pakai di Automations &rarr;</a>
          </div>
          <p id="ws-biz-ai-summary" style="margin:0 0 8px;font-size:12px;color:var(--heading);line-height:1.45;"></p>
          <div id="ws-biz-ai-keywords" style="display:flex;flex-wrap:wrap;gap:6px;"></div>
        </div>
      </div>
      <div class="modal-foot" style="justify-content:space-between;flex-shrink:0;">
        <button type="button" class="btn-secondary" id="btn-cancel-ws-biz">Tutup</button>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button type="button" class="btn-secondary" id="btn-ws-biz-save-only">Simpan Detail Saja</button>
          <button type="button" class="btn-primary" id="btn-ws-biz-save-ai">&#10023; Simpan &amp; Minta Saran AI</button>
        </div>
      </div>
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
    window.__TEBAR_WORKSPACE_BIZ_SAVE_URL__ = @json(route('api.automations.business_profile.save'));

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

    (() => {
      const bizModal = document.getElementById('ws-business-modal');
      const bizCard = bizModal?.querySelector('.modal-card');
      const subEl = document.getElementById('ws-biz-modal-sub');
      const saveUrl = window.__TEBAR_WORKSPACE_BIZ_SAVE_URL__ || '/api/automations/workspace-profile';
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };
      let currentWsId = '';

      function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      function findWorkspace(wsId) {
        const list = window.__TEBAR_DATA__?.workspaces || [];
        return list.find((w) => String(w.id) === String(wsId)) || null;
      }

      function renderAiBox(bp) {
        const box = document.getElementById('ws-biz-ai-box');
        const sumEl = document.getElementById('ws-biz-ai-summary');
        const kwEl = document.getElementById('ws-biz-ai-keywords');
        const kws = Array.isArray(bp?.suggested_keywords) ? bp.suggested_keywords : [];
        if (!box || !sumEl || !kwEl) return;
        if (kws.length === 0 && !bp?.ai_strategy_summary) {
          box.style.display = 'none';
          return;
        }
        box.style.display = 'block';
        sumEl.textContent = bp?.ai_strategy_summary || '';
        kwEl.innerHTML = kws.map((k) =>
          `<span class="badge-type" style="background:#fff;font-size:11.5px;">${esc(k.keyword)} &middot; ${esc(k.source)} (${esc(k.recommended_action || 'follow_and_like')})</span>`
        ).join('');
      }

      function openBizModal(wsId) {
        const ws = findWorkspace(wsId);
        if (!ws || !bizModal) return;
        currentWsId = String(ws.id);
        const bp = ws.business_profile || {};
        if (subEl) subEl.textContent = `Workspace: ${ws.name}`;
        document.getElementById('ws-biz-name').value = bp.business_name || ws.name || '';
        document.getElementById('ws-biz-industry').value = bp.industry || '';
        document.getElementById('ws-biz-desc').value = bp.business_description || '';
        document.getElementById('ws-biz-ideal').value = bp.ideal_audience || '';
        document.getElementById('ws-biz-avoid').value = bp.avoid_audience || '';
        document.getElementById('ws-biz-loc').value = bp.target_locations || '';
        renderAiBox(bp);
        bizModal.classList.add('open');
      }

      const btnCloseWsBiz = document.getElementById('btn-close-ws-biz');
      const btnCancelWsBiz = document.getElementById('btn-cancel-ws-biz');
      const btnSaveOnly = document.getElementById('btn-ws-biz-save-only');
      const btnSaveAi = document.getElementById('btn-ws-biz-save-ai');
      const btnUseAuto = document.getElementById('btn-ws-biz-use-auto');
      const bizInputIds = ['ws-biz-name', 'ws-biz-industry', 'ws-biz-desc', 'ws-biz-ideal', 'ws-biz-avoid', 'ws-biz-loc'];
      let isSavingWsBiz = false;

      document.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-ws-biz-open');
        if (btn && !isSavingWsBiz) openBizModal(btn.getAttribute('data-ws-id') || '');
      });
      document.addEventListener('tebar:open-ws-business', (e) => {
        if (e.detail?.id && !isSavingWsBiz) openBizModal(e.detail.id);
      });
      btnCloseWsBiz?.addEventListener('click', () => { if (!isSavingWsBiz) bizModal?.classList.remove('open'); });
      btnCancelWsBiz?.addEventListener('click', () => { if (!isSavingWsBiz) bizModal?.classList.remove('open'); });
      bizModal?.addEventListener('click', (e) => {
        if (e.target === bizModal && bizCard) {
          bizCard.classList.remove('dm-static-nudge');
          void bizCard.offsetWidth;
          bizCard.classList.add('dm-static-nudge');
        }
      });

      function setWsBizLoading(loading, generateAi) {
        isSavingWsBiz = loading;
        [btnSaveOnly, btnSaveAi, btnCancelWsBiz, btnCloseWsBiz].forEach((el) => {
          if (el) el.disabled = loading;
        });
        bizInputIds.forEach((id) => {
          const el = document.getElementById(id);
          if (el) el.disabled = loading;
        });
        if (btnUseAuto) {
          btnUseAuto.style.pointerEvents = loading ? 'none' : '';
          btnUseAuto.style.opacity = loading ? '0.48' : '';
          btnUseAuto.setAttribute('aria-disabled', loading ? 'true' : 'false');
        }
        if (btnSaveOnly) {
          btnSaveOnly.innerHTML = loading && !generateAi
            ? '<span class="tebar-inline-spinner" aria-hidden="true"></span><span>Menyimpan...</span>'
            : 'Simpan Detail Saja';
        }
        if (btnSaveAi) {
          btnSaveAi.innerHTML = loading && generateAi
            ? '<span class="tebar-inline-spinner" aria-hidden="true"></span><span>Menganalisis AI...</span>'
            : '&#10023; Simpan &amp; Minta Saran AI';
        }
      }

      async function saveWsBiz(generateAi) {
        if (isSavingWsBiz) return;
        const payload = {
          workspace_id: currentWsId,
          business_name: document.getElementById('ws-biz-name')?.value?.trim() || '',
          industry: document.getElementById('ws-biz-industry')?.value?.trim() || '',
          business_description: document.getElementById('ws-biz-desc')?.value?.trim() || '',
          ideal_audience: document.getElementById('ws-biz-ideal')?.value?.trim() || '',
          avoid_audience: document.getElementById('ws-biz-avoid')?.value?.trim() || '',
          target_locations: document.getElementById('ws-biz-loc')?.value?.trim() || '',
          generate_ai: generateAi,
        };
        setWsBizLoading(true, generateAi);
        try {
          const r = await fetch(saveUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) throw new Error(d.message || 'Gagal menyimpan detail bisnis.');

          const ws = findWorkspace(currentWsId);
          if (ws) ws.business_profile = d.profile;
          renderAiBox(d.profile);
          const sumRow = document.querySelector(`[data-ws-biz-summary="${CSS.escape(currentWsId)}"]`);
          if (sumRow) {
            const kLen = Array.isArray(d.profile?.suggested_keywords) ? d.profile.suggested_keywords.length : 0;
            sumRow.textContent = `${d.profile?.industry || 'Bisnis diatur'}${kLen > 0 ? ` · ${kLen} saran keyword AI` : ''}`;
          }

          if (typeof Swal !== 'undefined') {
            Swal.fire({
              toast: true, position: 'top-end', backdrop: false, icon: 'success',
              title: d.message || 'Detail bisnis tersimpan', showConfirmButton: false, timer: 2200, timerProgressBar: true,
              buttonsStyling: false, customClass: { container: 'tebar-swal-toast-container', popup: 'tebar-swal-popup tebar-swal-toast', title: 'tebar-swal-title' },
            });
          }
        } catch (err) {
          if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'error', title: 'Gagal Menyimpan', text: err.message, buttonsStyling: false, customClass: swalClass });
          }
        } finally {
          setWsBizLoading(false, generateAi);
        }
      }

      btnSaveOnly?.addEventListener('click', () => saveWsBiz(false));
      btnSaveAi?.addEventListener('click', () => saveWsBiz(true));
    })();
  </script>
@endsection
