@extends('layouts.app')

@section('title', 'Grup Target & Riset Keyword DM — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('automations.index') }}">Automations</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Instagram Grouping (Grup Target)</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;color:var(--foreground);">Grup Target DM</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">{{ count($targetGroups) }} grup tersimpan</p>
    </div>
    <button type="button" class="btn-primary js-open-research-modal" style="height:32px;padding:0 12px;font-size:12px;" {{ $senders->isEmpty() ? 'disabled' : '' }}>+ Riset Target</button>
  </header>
@endsection

@section('content')
  @include('dm._nav', [
    'subtitle' => 'Kelola Grup Target hasil riset keyword untuk dipakai ulang pada Campaign DM.',
    'primaryActionLabel' => '+ Riset Target via Keyword',
    'primaryActionId' => 'btn-open-research-modal',
    'primaryActionDisabled' => $senders->isEmpty(),
  ])

  @include('partials.filter-toolbar', [
    'searchId' => 'search-dm-groups',
    'searchPlaceholder' => 'Cari nama grup, keyword, atau akun pencari...',
    'modalTitle' => 'Filter Grup Target',
  ])

  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="dm-groups-table" @if(count($targetGroups) === 0) style="display:none;" @endif>
        <thead>
          <tr>
            <th>Nama Grup Target</th>
            <th>Keyword &amp; Akun Pencari</th>
            <th>Jumlah Target</th>
            <th>Pemakaian</th>
            <th>Dibuat</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody id="dm-groups-tbody">
          @foreach ($targetGroups as $g)
            <tr
              data-group-id="{{ $g['id'] }}"
              data-search="{{ strtolower($g['name'].' '.($g['keyword'] ?? '').' '.$g['search_account'].' '.$g['search_source']) }}"
              data-ready="{{ $g['selected_count'] > 0 ? 'ready' : 'empty' }}"
              data-used="{{ $g['campaigns_count'] > 0 ? 'used' : 'unused' }}"
            >
              <td>
                <a href="{{ $g['detail_url'] }}" style="font-weight:700;color:var(--heading);text-decoration:none;">{{ $g['name'] }}</a>
              </td>
              <td>
                <div style="font-weight:600;color:var(--body);font-size:12.5px;">{{ $g['keyword'] ?: '-' }}</div>
                <div style="font-size:11.5px;color:var(--muted-text);">{{ $g['search_account'] }} &middot; {{ $g['search_source'] }}</div>
              </td>
              <td>
                <strong style="color:var(--success-text);font-size:13px;">{{ $g['selected_count'] }}</strong>
                <span style="font-size:12px;color:var(--muted-text);">siap / {{ $g['total_count'] }} total</span>
              </td>
              <td>
                @if ($g['campaigns_count'] > 0)
                  <span class="badge-type" style="background:var(--surface-blue-tint);color:var(--primary);">{{ $g['campaigns_count'] }} campaign</span>
                @else
                  <span class="badge-type">Belum dipakai</span>
                @endif
              </td>
              <td style="font-size:12px;color:var(--muted-text);">{{ $g['created_wib'] }}</td>
              <td style="text-align:right;white-space:nowrap;">
                <div style="display:inline-flex;gap:6px;">
                  <button
                    type="button"
                    class="btn-secondary js-grp-edit"
                    data-id="{{ $g['id'] }}"
                    data-name="{{ $g['name'] }}"
                    data-keyword="{{ $g['keyword'] ?? '' }}"
                    data-detail-url="{{ $g['detail_url'] }}"
                    style="height:28px;padding:0 10px;font-size:11.5px;"
                  >Edit</button>
                  <a href="{{ $g['detail_url'] }}" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;text-decoration:none;display:inline-flex;align-items:center;">Detail / Kurasi</a>
                  <a href="{{ route('dm.campaigns.create', ['group_id' => $g['id']]) }}" class="btn-primary" style="height:28px;padding:0 10px;font-size:11.5px;text-decoration:none;display:inline-flex;align-items:center;">Buat Campaign</a>
                  <button type="button" class="btn-secondary js-grp-del" data-id="{{ $g['id'] }}" data-name="{{ $g['name'] }}" style="height:28px;padding:0 9px;font-size:11.5px;color:#b91c1c;">Hapus</button>
                </div>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <div class="empty-state" id="dm-groups-empty" @if(count($targetGroups) > 0) hidden @endif>
        <strong>Belum ada Grup Target ditemukan</strong>
        <span>Klik tombol <strong>+ Riset Target via Keyword</strong> untuk mencari akun Instagram lewat keyword lalu simpan ke grup.</span>
      </div>
    </div>

    <div class="table-footer">
      <span id="dm-groups-footer-count">{{ count($targetGroups) }} dari {{ count($targetGroups) }} grup target ditampilkan</span>
      <span class="font-mono">Sumber: Database Lokal Workspace</span>
    </div>
  </section>

  @include('dm._research-modal')

  <!-- Modal Static: Edit Grup Target -->
  <div class="modal-backdrop" id="dm-group-edit-modal" role="dialog" aria-modal="true" aria-labelledby="dm-group-edit-title" data-backdrop="static">
    <div class="modal-card" style="max-width:460px;width:100%;">
      <div class="modal-head">
        <div>
          <h3 id="dm-group-edit-title" style="margin:0;">Edit Grup Target</h3>
          <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Perbarui nama grup dan keyword catatan untuk memudahkan pencarian.</p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-group-edit-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <form id="dm-group-edit-form">
        <div class="modal-body" style="gap:12px;">
          <input type="hidden" id="edit-group-id" value="" />
          <div class="field-group">
            <label for="edit-group-name">Nama Grup Target</label>
            <input type="text" id="edit-group-name" class="field-control" required maxlength="180" placeholder="cth: Prospek Seragam SMA Malang" />
          </div>
          <div class="field-group">
            <label for="edit-group-keyword">Keyword / Catatan Sumber <span style="font-weight:400;color:var(--muted-text);">(opsional)</span></label>
            <input type="text" id="edit-group-keyword" class="field-control" maxlength="180" placeholder="cth: sma malang" />
          </div>
          <div id="edit-group-error" style="display:none;padding:8px 10px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:12px;"></div>
        </div>

        <div class="modal-foot" style="justify-content:space-between;">
          <a href="#" id="link-edit-group-detail" class="filter-clear-link" style="font-size:12px;text-decoration:none;">Kelola Daftar Target &rarr;</a>
          <div style="display:flex;gap:8px;">
            <button type="button" class="btn-secondary" id="btn-cancel-group-edit-modal">Batal</button>
            <button type="submit" class="btn-primary" id="btn-save-group-edit">Simpan Perubahan</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const groupBase = @json(url('/api/dm-automation/targets/groups'));
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      document.getElementById('btn-open-research-modal')?.addEventListener('click', () => window.openDmResearchModal?.());
      document.querySelectorAll('.js-open-research-modal').forEach((b) => b.addEventListener('click', () => window.openDmResearchModal?.()));

      const rows = Array.from(document.querySelectorAll('#dm-groups-tbody tr'));
      const tableEl = document.getElementById('dm-groups-table');
      const emptyEl = document.getElementById('dm-groups-empty');
      const footerEl = document.getElementById('dm-groups-footer-count');

      const readyCount = rows.filter((r) => r.dataset.ready === 'ready').length;
      const emptyCount = rows.filter((r) => r.dataset.ready === 'empty').length;
      const usedCount = rows.filter((r) => r.dataset.used === 'used').length;
      const unusedCount = rows.filter((r) => r.dataset.used === 'unused').length;

      function applyGroupFilter(state) {
        const q = (state.search || '').toLowerCase();
        const readySel = state.ready || [];
        const usedSel = state.used || [];
        let visible = 0;

        rows.forEach((tr) => {
          const matchQ = !q || (tr.dataset.search || '').includes(q);
          const matchReady = readySel.length === 0 || readySel.includes(tr.dataset.ready);
          const matchUsed = usedSel.length === 0 || usedSel.includes(tr.dataset.used);
          const show = matchQ && matchReady && matchUsed;
          tr.style.display = show ? '' : 'none';
          if (show) visible++;
        });

        if (tableEl) tableEl.style.display = visible === 0 ? 'none' : '';
        if (emptyEl) emptyEl.hidden = visible > 0;
        if (footerEl) footerEl.textContent = `${visible} dari ${rows.length} grup target ditampilkan`;
      }

      window.TebarDmFilter({
        searchId: 'search-dm-groups',
        state: { search: '', ready: [], used: [] },
        groups: [
          {
            key: 'ready',
            title: 'Kesiapan Target',
            options: [
              { key: 'ready', label: 'Siap DM (> 0 target)', count: readyCount },
              { key: 'empty', label: 'Kosong (0 target)', count: emptyCount },
            ],
          },
          {
            key: 'used',
            title: 'Pemakaian Campaign',
            options: [
              { key: 'used', label: 'Sudah dipakai campaign', count: usedCount },
              { key: 'unused', label: 'Belum dipakai', count: unusedCount },
            ],
          },
        ],
        onChange: applyGroupFilter,
      });

      const editModal = document.getElementById('dm-group-edit-modal');
      const editModalCard = editModal?.querySelector('.modal-card');
      const editForm = document.getElementById('dm-group-edit-form');
      const editIdEl = document.getElementById('edit-group-id');
      const editNameEl = document.getElementById('edit-group-name');
      const editKwEl = document.getElementById('edit-group-keyword');
      const editErrEl = document.getElementById('edit-group-error');
      const editSaveBtn = document.getElementById('btn-save-group-edit');
      const editDetailLink = document.getElementById('link-edit-group-detail');

      function closeEditModal() {
        editModal?.classList.remove('open');
      }

      document.getElementById('btn-close-group-edit-modal')?.addEventListener('click', closeEditModal);
      document.getElementById('btn-cancel-group-edit-modal')?.addEventListener('click', closeEditModal);
      editModal?.addEventListener('click', (e) => {
        if (e.target === editModal && editModalCard) {
          editModalCard.classList.remove('dm-static-nudge');
          void editModalCard.offsetWidth;
          editModalCard.classList.add('dm-static-nudge');
        }
      });

      document.querySelectorAll('.js-grp-edit').forEach((btn) => {
        btn.addEventListener('click', () => {
          if (editIdEl) editIdEl.value = btn.dataset.id || '';
          if (editNameEl) editNameEl.value = btn.dataset.name || '';
          if (editKwEl) editKwEl.value = btn.dataset.keyword || '';
          if (editDetailLink) editDetailLink.href = btn.dataset.detailUrl || '#';
          if (editErrEl) {
            editErrEl.style.display = 'none';
            editErrEl.textContent = '';
          }
          editModal?.classList.add('open');
          setTimeout(() => editNameEl?.focus(), 40);
        });
      });

      editForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = editIdEl?.value || '';
        const name = (editNameEl?.value || '').trim();
        const keyword = (editKwEl?.value || '').trim();
        if (!id || !name) return;

        if (editErrEl) {
          editErrEl.style.display = 'none';
          editErrEl.textContent = '';
        }
        if (editSaveBtn) {
          editSaveBtn.disabled = true;
          editSaveBtn.textContent = 'Menyimpan...';
        }

        try {
          const r = await fetch(`${groupBase}/${id}`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ name, keyword: keyword || null }),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) {
            throw new Error(d.message || 'Gagal memperbarui grup target.');
          }
          closeEditModal();
          await Swal.fire({
            toast: true,
            position: 'top-end',
            backdrop: false,
            icon: 'success',
            title: d.message || 'Grup target diperbarui',
            showConfirmButton: false,
            timer: 1800,
            timerProgressBar: true,
            buttonsStyling: false,
            customClass: {
              container: 'tebar-swal-toast-container',
              popup: 'tebar-swal-popup tebar-swal-toast',
              title: 'tebar-swal-title',
            },
          });
          window.location.reload();
        } catch (err) {
          if (editErrEl) {
            editErrEl.style.display = 'block';
            editErrEl.textContent = err.message || 'Gagal memperbarui grup target.';
          }
        } finally {
          if (editSaveBtn) {
            editSaveBtn.disabled = false;
            editSaveBtn.textContent = 'Simpan Perubahan';
          }
        }
      });

      document.querySelectorAll('.js-grp-del').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const c = await Swal.fire({
            icon: 'warning',
            title: 'Hapus Grup Target?',
            text: `Grup "${btn.dataset.name}" akan dihapus permanen. Campaign yang sudah berjalan tetap aman.`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (!c.isConfirmed) return;
          const r = await fetch(`${groupBase}/${btn.dataset.id}`, {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          });
          if (r.ok) window.location.reload();
        });
      });
    })();
  </script>
@endsection
