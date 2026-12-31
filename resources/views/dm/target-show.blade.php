@extends('layouts.app')

@section('title', 'Detail Grup Target — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('automations.index') }}">Automations</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('dm.targets.index') }}">Instagram Grouping</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">{{ $group->name }}</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:18px;font-weight:700;color:var(--foreground);">{{ $group->name }}</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">{{ $group->items->count() }} target</p>
    </div>
    <a href="{{ route('dm.campaigns.create', ['group_id' => $group->id]) }}" class="btn-primary" style="height:32px;padding:0 12px;font-size:12px;">Buat Campaign</a>
  </header>
@endsection

@section('content')
  @include('dm._nav', ['subtitle' => 'Kurasi akun di dalam Grup Target ini kapan saja sebelum dipakai untuk Campaign DM.'])

  <div class="card" style="padding:14px 18px;margin-bottom:14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
    <div>
      <a href="{{ route('dm.targets.index') }}" style="font-size:12px;font-weight:600;color:var(--primary);text-decoration:none;">&larr; Kembali ke Daftar Grup Target</a>
      <div style="display:flex;align-items:center;gap:8px;margin-top:4px;flex-wrap:wrap;">
        <h2 style="margin:0;font-size:18px;font-weight:800;color:var(--heading);">{{ $group->name }}</h2>
        <span class="badge-type"><span id="grp-selected-total">{{ $group->items->where('is_selected', true)->count() }}</span> / {{ $group->items->count() }} siap DM</span>
      </div>
      <div style="font-size:12px;color:var(--muted-text);margin-top:3px;">
        Keyword: <strong>{{ $group->keyword ?: '-' }}</strong> &middot; Sumber: {{ $group->search_source }}
      </div>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <button type="button" class="btn-secondary" id="btn-group-edit-meta" style="height:34px;padding:0 12px;font-size:12.5px;">Edit Grup</button>
      <button type="button" class="btn-secondary" id="btn-group-add-research" style="height:34px;padding:0 12px;font-size:12.5px;" {{ $senders->isEmpty() ? 'disabled' : '' }}>+ Tambah Target dari Keyword</button>
      <a href="{{ route('dm.campaigns.create', ['group_id' => $group->id]) }}" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;text-decoration:none;display:inline-flex;align-items:center;">Buat Campaign dari Grup Ini</a>
    </div>
  </div>

  @include('partials.filter-toolbar', [
    'searchId' => 'search-dm-group-items',
    'searchPlaceholder' => 'Cari username, nama, atau bio target...',
    'modalTitle' => 'Filter Target dalam Grup',
  ])

  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="dm-group-items-table" @if($group->items->isEmpty()) style="display:none;" @endif>
        <thead>
          <tr>
            <th style="width:46px;">Masuk</th>
            <th>Akun Instagram</th>
            <th>Bio / Catatan</th>
            <th>Riwayat DM</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody id="dm-group-items-tbody">
          @foreach ($group->items as $item)
            @php
              $hasSentBefore = isset($sentMap[$item->ig_user_id]);
            @endphp
            <tr
              data-item-row="{{ $item->id }}"
              data-search="{{ strtolower($item->username.' '.($item->full_name ?? '').' '.($item->biography ?? '')) }}"
              data-selected="{{ $item->is_selected ? 'selected' : 'unselected' }}"
              data-privacy="{{ $item->is_private ? 'private' : 'public' }}"
              data-history="{{ $hasSentBefore ? 'sent' : 'fresh' }}"
            >
              <td>
                <input type="checkbox" class="js-item-toggle" data-id="{{ $item->id }}" {{ $item->is_selected ? 'checked' : '' }} style="width:16px;height:16px;accent-color:var(--primary);cursor:pointer;" />
              </td>
              <td>
                <div class="akun-cell">
                  @if ($item->avatar_url)
                    <div class="akun-avatar">
                      <img src="{{ route('api.dm.avatar', ['u' => $item->avatar_url, 'n' => $item->username]) }}" alt="" loading="lazy" onerror="if(this.parentElement){this.parentElement.style.display='none';if(this.parentElement.nextElementSibling)this.parentElement.nextElementSibling.style.display='flex';}" />
                    </div>
                    <div class="ws-row-initial" style="width:34px;height:34px;font-size:12px;display:none;">{{ strtoupper(substr($item->username, 0, 1)) }}</div>
                  @else
                    <div class="ws-row-initial" style="width:34px;height:34px;font-size:12px;">{{ strtoupper(substr($item->username, 0, 1)) }}</div>
                  @endif
                  <div class="akun-info">
                    <span class="akun-name">
                      {{ '@'.$item->username }}
                      @if ($item->is_private)
                        <span class="badge-type" style="color:var(--warning-text);background:var(--warning-bg);margin-left:4px;">Privat</span>
                      @endif
                    </span>
                    <span class="akun-username">{{ $item->full_name ?: '—' }}</span>
                  </div>
                </div>
              </td>
              <td style="max-width:300px;font-size:12px;color:var(--muted-text);">
                <div style="white-space:normal;">{{ $item->biography ?: '—' }}</div>
              </td>
              <td style="font-size:12px;">
                @if ($hasSentBefore)
                  <span class="badge-type" style="color:var(--primary);background:var(--surface-blue-tint);">Sudah di-DM ({{ $sentMap[$item->ig_user_id] }})</span>
                @else
                  <span class="badge-type">Belum pernah di-DM</span>
                @endif
              </td>
              <td style="text-align:right;">
                <button type="button" class="btn-secondary js-item-del" data-id="{{ $item->id }}" data-user="{{ $item->username }}" style="height:28px;padding:0 10px;font-size:11.5px;color:#b91c1c;">Hapus</button>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <div class="empty-state" id="dm-group-items-empty" @if($group->items->isNotEmpty()) hidden @endif>
        <strong>Tidak ada target ditemukan</strong>
        <span>Gunakan tombol <strong>+ Tambah Target dari Keyword</strong> atau ubah filter pencarian di atas.</span>
      </div>
    </div>

    <div class="table-footer">
      <span id="dm-group-items-footer">{{ $group->items->count() }} dari {{ $group->items->count() }} target ditampilkan</span>
      <span class="font-mono">Grup ID #{{ $group->id }}</span>
    </div>
  </section>

  @include('dm._research-modal', ['preselectSaveGroupId' => $group->id])

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const baseUrl = @json(url('/api/dm-automation/targets/groups/'.$group->id.'/items'));
      const updateGroupUrl = @json(route('api.dm.groups.update', $group));
      const groupId = @json($group->id);
      const currentGroupName = @json($group->name);
      const currentGroupKeyword = @json($group->keyword ?? '');
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      document.getElementById('btn-group-edit-meta')?.addEventListener('click', async () => {
        const res = await Swal.fire({
          title: 'Edit Grup Target',
          html: `
            <div style="text-align:left;display:flex;flex-direction:column;gap:10px;margin-top:4px;">
              <div>
                <label style="display:block;font-size:12px;font-weight:600;color:#0f172a;margin-bottom:4px;">Nama Grup Target</label>
                <input id="swal-edit-grp-name" type="text" class="field-control" value="${String(currentGroupName || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;')}" style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;" />
              </div>
              <div>
                <label style="display:block;font-size:12px;font-weight:600;color:#0f172a;margin-bottom:4px;">Keyword / Catatan (opsional)</label>
                <input id="swal-edit-grp-kw" type="text" class="field-control" value="${String(currentGroupKeyword || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;')}" style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;" />
              </div>
            </div>
          `,
          showCancelButton: true,
          confirmButtonText: 'Simpan',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
          preConfirm: () => {
            const name = document.getElementById('swal-edit-grp-name')?.value.trim() || '';
            const keyword = document.getElementById('swal-edit-grp-kw')?.value.trim() || '';
            if (!name) {
              Swal.showValidationMessage('Nama grup wajib diisi.');
              return false;
            }
            return { name, keyword: keyword || null };
          },
        });
        if (!res.isConfirmed || !res.value) return;
        const r = await fetch(updateGroupUrl, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify(res.value),
        });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok) {
          window.location.reload();
        } else {
          Swal.fire({ icon: 'error', title: 'Gagal Memperbarui', text: d.message || 'Terjadi kesalahan.', buttonsStyling: false, customClass: swalClass });
        }
      });

      document.getElementById('btn-group-add-research')?.addEventListener('click', () => window.openDmResearchModal?.(groupId));

      function getRows() {
        return Array.from(document.querySelectorAll('#dm-group-items-tbody tr'));
      }

      function syncCount() {
        const cnt = document.querySelectorAll('.js-item-toggle:checked').length;
        const el = document.getElementById('grp-selected-total');
        if (el) el.textContent = String(cnt);
      }

      function applyItemFilter(state) {
        const q = (state.search || '').toLowerCase();
        const selF = state.selected || [];
        const privF = state.privacy || [];
        const histF = state.history || [];
        const rows = getRows();
        let visible = 0;

        rows.forEach((tr) => {
          const matchQ = !q || (tr.dataset.search || '').includes(q);
          const matchSel = selF.length === 0 || selF.includes(tr.dataset.selected);
          const matchPriv = privF.length === 0 || privF.includes(tr.dataset.privacy);
          const matchHist = histF.length === 0 || histF.includes(tr.dataset.history);
          const show = matchQ && matchSel && matchPriv && matchHist;
          tr.style.display = show ? '' : 'none';
          if (show) visible++;
        });

        const tableEl = document.getElementById('dm-group-items-table');
        const emptyEl = document.getElementById('dm-group-items-empty');
        const footerEl = document.getElementById('dm-group-items-footer');
        if (tableEl) tableEl.style.display = visible === 0 ? 'none' : '';
        if (emptyEl) emptyEl.hidden = visible > 0;
        if (footerEl) footerEl.textContent = `${visible} dari ${rows.length} target ditampilkan`;
      }

      const filterCtrl = window.TebarDmFilter({
        searchId: 'search-dm-group-items',
        state: { search: '', selected: [], privacy: [], history: [] },
        getGroups: () => {
          const rows = getRows();
          return [
            {
              key: 'selected',
              title: 'Status Pilihan Campaign',
              options: [
                { key: 'selected', label: 'Masuk Campaign', count: rows.filter((r) => r.dataset.selected === 'selected').length },
                { key: 'unselected', label: 'Tidak Dipilih', count: rows.filter((r) => r.dataset.selected === 'unselected').length },
              ],
            },
            {
              key: 'privacy',
              title: 'Privasi Akun',
              options: [
                { key: 'public', label: 'Akun Publik', count: rows.filter((r) => r.dataset.privacy === 'public').length },
                { key: 'private', label: 'Akun Privat', count: rows.filter((r) => r.dataset.privacy === 'private').length },
              ],
            },
            {
              key: 'history',
              title: 'Riwayat DM',
              options: [
                { key: 'fresh', label: 'Belum pernah di-DM', count: rows.filter((r) => r.dataset.history === 'fresh').length },
                { key: 'sent', label: 'Sudah pernah di-DM', count: rows.filter((r) => r.dataset.history === 'sent').length },
              ],
            },
          ];
        },
        onChange: applyItemFilter,
      });

      document.querySelectorAll('.js-item-toggle').forEach((cb) => {
        cb.addEventListener('change', async () => {
          const r = await fetch(`${baseUrl}/${cb.dataset.id}`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ is_selected: cb.checked }),
          });
          if (!r.ok) {
            cb.checked = !cb.checked;
          } else {
            const tr = cb.closest('tr');
            if (tr) tr.dataset.selected = cb.checked ? 'selected' : 'unselected';
          }
          syncCount();
          applyItemFilter(filterCtrl.state);
        });
      });

      document.querySelectorAll('.js-item-del').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const c = await Swal.fire({
            icon: 'warning',
            title: 'Hapus Target dari Grup?',
            text: `Keluarkan @${btn.dataset.user} dari grup ini?`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (!c.isConfirmed) return;
          const r = await fetch(`${baseUrl}/${btn.dataset.id}`, {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          });
          if (r.ok) {
            document.querySelector(`tr[data-item-row="${btn.dataset.id}"]`)?.remove();
            syncCount();
            applyItemFilter(filterCtrl.state);
          }
        });
      });
    })();
  </script>
@endsection
