<!-- Modal Static: Riset Target via Keyword & Simpan ke Grup -->
<div class="modal-backdrop" id="dm-research-modal" role="dialog" aria-modal="true" aria-labelledby="dm-research-modal-title" data-backdrop="static">
  <div class="modal-card dm-modal-static-card">
    <div class="modal-head">
      <div>
        <h3 id="dm-research-modal-title">Riset Target via Keyword &amp; Simpan ke Grup</h3>
        <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Cari akun Instagram, kurasi target yang relevan, lalu simpan ke Grup Target (modal static agar hasil tidak hilang saat diklik di luar).</p>
      </div>
      <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-research-modal" aria-label="Tutup">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>

    <div class="modal-body" style="gap:12px;">
      <!-- Baris Input Riset Keyword -->
      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(150px, 1fr));gap:8px;align-items:end;">
        <div class="field-group">
          <label for="tgt-search-conn">Akun Pencari (Aiograpi)</label>
          <select id="tgt-search-conn" class="field-control" style="height:36px;font-size:12.5px;">
            @forelse ($senders as $s)
              <option value="{{ $s->id }}">{{ '@'.($s->username ?: $s->session_name) }} ({{ $s->display_name }})</option>
            @empty
              <option value="">Belum ada akun Aiograpi aktif</option>
            @endforelse
          </select>
        </div>
        <div class="field-group">
          <label for="tgt-search-source">Sumber Pencarian</label>
          <select id="tgt-search-source" class="field-control" style="height:36px;font-size:12.5px;">
            <option value="search_users">Cari User (Nama / Username)</option>
            <option value="hashtag_recent">Hashtag Terbaru (#tag)</option>
            <option value="hashtag_top">Hashtag Teratas (#tag)</option>
          </select>
        </div>
        <div class="field-group">
          <label for="tgt-search-keyword">Keyword</label>
          <input type="text" id="tgt-search-keyword" class="field-control" style="height:36px;font-size:13px;" placeholder="cth: konveksi malang" />
        </div>
        <div style="display:flex;gap:6px;align-items:end;">
          <select id="tgt-search-limit" class="field-control" style="width:92px;height:36px;font-size:12.5px;" aria-label="Jumlah maksimal hasil">
            <option value="20">20 akun</option>
            <option value="30" selected>30 akun</option>
            <option value="50">50 akun</option>
          </select>
          <button type="button" class="btn-primary" id="btn-tgt-search" style="flex:1;height:36px;font-size:12.5px;" {{ $senders->isEmpty() ? 'disabled' : '' }}>Cari Target</button>
        </div>
      </div>

      <!-- Toolbar Kurasi & Filter Kandidat -->
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px;border-radius:8px;background:var(--surface-subtle);border:1px solid var(--border);flex-wrap:wrap;">
        <span style="font-size:12.5px;font-weight:700;color:var(--heading);" id="tgt-selected-summary">0 target dipilih</span>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <input type="search" id="tgt-candidate-filter" class="field-control" style="width:170px;height:28px;font-size:12px;padding:0 8px;" placeholder="Filter hasil..." />
          <button type="button" class="filter-clear-link" id="btn-tgt-select-eligible">Pilih Layak</button>
          <button type="button" class="filter-clear-link" id="btn-tgt-skip-private">Buang Privat</button>
          <button type="button" class="filter-clear-link" id="btn-tgt-clear-sel" style="color:#b91c1c;">Kosongkan</button>
        </div>
      </div>

      <!-- Daftar Kandidat (Container static height agar modal tidak lompat-lompat) -->
      <div id="tgt-candidates-list" style="flex:1 1 auto;min-height:190px;border:1px solid var(--border);border-radius:10px;overflow-y:auto;background:var(--surface);">
        <div class="empty-state" style="padding:36px 20px;">
          <strong>Siap melakukan riset keyword</strong>
          <span>Pilih akun Aiograpi, masukkan keyword di atas, lalu klik <strong>Cari Target</strong> untuk mulai kurasi.</span>
        </div>
      </div>

      <!-- Opsi Simpan ke Grup -->
      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(210px, 1fr));gap:10px;padding:12px;border-radius:10px;background:var(--surface-blue-tint);border:1px solid var(--border-blue-tint);">
        <div class="field-group">
          <label for="tgt-save-existing">Simpan ke Grup Target</label>
          <select id="tgt-save-existing" class="field-control" style="height:36px;font-size:12.5px;background:var(--surface);">
            <option value="">+ Buat Grup Target Baru</option>
            @foreach (($targetGroups ?? []) as $g)
              <option value="{{ $g['id'] }}" {{ (int) ($preselectSaveGroupId ?? 0) === (int) $g['id'] ? 'selected' : '' }}>
                Tambahkan ke: {{ $g['name'] }} ({{ $g['selected_count'] }} akun)
              </option>
            @endforeach
          </select>
        </div>
        <div class="field-group" id="tgt-new-name-wrap" style="{{ !empty($preselectSaveGroupId) ? 'display:none;' : '' }}">
          <label for="tgt-group-name">Nama Grup Target Baru</label>
          <input type="text" id="tgt-group-name" class="field-control" style="height:36px;font-size:12.5px;background:var(--surface);" placeholder="cth: Prospek Konveksi Malang" />
        </div>
      </div>
    </div>

    <div class="modal-foot" style="justify-content:space-between;">
      <span style="font-size:12px;color:var(--muted-text);" id="tgt-modal-foot-hint">Target tersimpan dapat dipilih ulang kapan saja di Campaign DM.</span>
      <div style="display:flex;gap:8px;">
        <button type="button" class="btn-secondary" id="btn-cancel-research-modal">Tutup</button>
        <button type="button" class="btn-primary" id="btn-tgt-save-group" disabled>Simpan ke Grup Target</button>
      </div>
    </div>
  </div>
</div>

<script>
  (() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const searchUrl = @json(route('api.dm.search'));
    const storeGroupUrl = @json(route('api.dm.groups.store'));
    const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

    const modal = document.getElementById('dm-research-modal');
    const modalCard = modal?.querySelector('.modal-card');
    const listEl = document.getElementById('tgt-candidates-list');
    const sumEl = document.getElementById('tgt-selected-summary');
    const filterEl = document.getElementById('tgt-candidate-filter');
    const existingSel = document.getElementById('tgt-save-existing');
    const newNameWrap = document.getElementById('tgt-new-name-wrap');
    const saveBtn = document.getElementById('btn-tgt-save-group');
    let candidates = [];

    function esc(s) {
      return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    window.openDmResearchModal = function openDmResearchModal(preselectGroupId) {
      if (preselectGroupId && existingSel) {
        existingSel.value = String(preselectGroupId);
      }
      if (newNameWrap && existingSel) {
        newNameWrap.style.display = existingSel.value ? 'none' : '';
      }
      modal?.classList.add('open');
      setTimeout(() => document.getElementById('tgt-search-keyword')?.focus(), 60);
    };

    function closeModal() {
      modal?.classList.remove('open');
    }

    document.getElementById('btn-close-research-modal')?.addEventListener('click', closeModal);
    document.getElementById('btn-cancel-research-modal')?.addEventListener('click', closeModal);

    // Static modal: backdrop click does NOT close modal; gently pulses card instead
    modal?.addEventListener('click', (e) => {
      if (e.target === modal && modalCard) {
        modalCard.classList.remove('dm-static-nudge');
        void modalCard.offsetWidth;
        modalCard.classList.add('dm-static-nudge');
      }
    });

    existingSel?.addEventListener('change', () => {
      if (newNameWrap) newNameWrap.style.display = existingSel.value ? 'none' : '';
    });

    function updateCount() {
      const chosen = candidates.filter((c) => c.is_selected).length;
      if (sumEl) sumEl.textContent = `${chosen} dari ${candidates.length} target dipilih`;
      if (saveBtn) saveBtn.disabled = chosen === 0;
    }

    function renderCandidates() {
      if (!listEl) return;
      const q = (filterEl?.value || '').trim().toLowerCase();
      const visible = candidates
        .map((c, idx) => ({ c, idx }))
        .filter(({ c }) => !q || String(c.username || '').toLowerCase().includes(q) || String(c.full_name || '').toLowerCase().includes(q) || String(c.biography || '').toLowerCase().includes(q));

      if (candidates.length === 0) {
        listEl.innerHTML = '<div class="empty-state" style="padding:36px 20px;"><strong>Belum ada hasil riset</strong><span>Masukkan keyword lalu klik <strong>Cari Target</strong> untuk mengambil kandidat akun.</span></div>';
        updateCount();
        return;
      }
      if (visible.length === 0) {
        listEl.innerHTML = '<div class="empty-state" style="padding:36px 20px;"><strong>Tidak cocok dengan filter</strong><span>Coba ubah kata filter hasil di atas.</span></div>';
        updateCount();
        return;
      }

      listEl.innerHTML = visible.map(({ c, idx }) => {
        const badges = [];
        if (c.is_private) badges.push('<span class="badge-type" style="color:var(--warning-text);background:var(--warning-bg);">Privat</span>');
        if (c.is_verified) badges.push('<span class="badge-type">Verified</span>');
        if (c.already_sent_before) badges.push(`<span class="badge-type" style="color:var(--primary);background:var(--surface-blue-tint);">Sudah di-DM (${esc(c.last_sent_at_label || '')})</span>`);
        if (c.is_opted_out) badges.push('<span class="badge-type" style="color:#b91c1c;background:#fef2f2;">Diabaikan</span>');

        return `
          <label style="display:flex;align-items:center;gap:10px;padding:9px 12px;border-bottom:1px solid var(--border-subtle);cursor:pointer;${c.is_selected ? 'background:var(--surface-blue-tint);' : ''}">
            <input type="checkbox" class="tgt-cb" data-idx="${idx}" ${c.is_selected ? 'checked' : ''} style="width:16px;height:16px;accent-color:var(--primary);flex-shrink:0;" />
            ${c.avatar_url
              ? `<img src="${esc(c.avatar_url)}" alt="" style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0;" />`
              : `<div style="width:34px;height:34px;border-radius:50%;background:var(--surface-muted);color:var(--body);font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;">${esc((c.username || 'I').charAt(0).toUpperCase())}</div>`}
            <div style="min-width:0;flex:1;">
              <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                <strong style="font-size:13px;color:var(--heading);">@${esc(c.username)}</strong>
                <span style="font-size:12px;color:var(--muted-text);">${esc(c.full_name || '')}</span>
                ${badges.join('')}
              </div>
              ${c.biography ? `<div style="font-size:11.5px;color:var(--muted-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(c.biography)}</div>` : ''}
            </div>
          </label>
        `;
      }).join('');

      listEl.querySelectorAll('.tgt-cb').forEach((cb) => {
        cb.addEventListener('change', () => {
          const idx = Number(cb.dataset.idx);
          if (candidates[idx]) candidates[idx].is_selected = cb.checked;
          cb.closest('label').style.background = cb.checked ? 'var(--surface-blue-tint)' : '';
          updateCount();
        });
      });
      updateCount();
    }

    async function doSearch() {
      const searchConnId = document.getElementById('tgt-search-conn')?.value;
      const source = document.getElementById('tgt-search-source')?.value || 'search_users';
      const keyword = document.getElementById('tgt-search-keyword')?.value.trim() || '';
      const limit = Number(document.getElementById('tgt-search-limit')?.value || 30);

      if (!searchConnId || keyword.length < 2) {
        return Swal.fire({ icon: 'warning', title: 'Lengkapi Pencarian', text: 'Pilih akun Aiograpi dan isi keyword minimal 2 karakter.', buttonsStyling: false, customClass: swalClass });
      }

      const btn = document.getElementById('btn-tgt-search');
      btn.disabled = true;
      btn.textContent = 'Mencari...';
      listEl.innerHTML = '<div class="empty-state" style="padding:36px 20px;"><strong>Mencari akun Instagram...</strong><span>Mohon tunggu sebentar.</span></div>';

      try {
        const r = await fetch(searchUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ search_connection_id: Number(searchConnId), keyword, source, limit }),
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || !d.ok) throw new Error(d.message || 'Pencarian gagal.');
        candidates = (d.candidates || []).map((c) => ({ ...c, is_selected: Boolean(c.default_selected) }));
        const nameEl = document.getElementById('tgt-group-name');
        if (nameEl && !nameEl.value.trim()) nameEl.value = `Grup: ${keyword}`;
        renderCandidates();
        if (candidates.length === 0) {
          Swal.fire({ icon: 'info', title: 'Tidak Ditemukan', text: 'Tidak ada akun Instagram yang cocok dengan keyword tersebut.', buttonsStyling: false, customClass: swalClass });
        }
      } catch (err) {
        renderCandidates();
        Swal.fire({ icon: 'error', title: 'Pencarian Gagal', text: err.message, buttonsStyling: false, customClass: swalClass });
      } finally {
        btn.disabled = false;
        btn.textContent = 'Cari Target';
      }
    }

    document.getElementById('btn-tgt-search')?.addEventListener('click', doSearch);
    document.getElementById('tgt-search-keyword')?.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') { e.preventDefault(); doSearch(); }
    });
    filterEl?.addEventListener('input', renderCandidates);

    document.getElementById('btn-tgt-select-eligible')?.addEventListener('click', () => {
      candidates.forEach((c) => { c.is_selected = !c.already_sent_before && !c.is_opted_out; });
      renderCandidates();
    });
    document.getElementById('btn-tgt-skip-private')?.addEventListener('click', () => {
      candidates.forEach((c) => { if (c.is_private) c.is_selected = false; });
      renderCandidates();
    });
    document.getElementById('btn-tgt-clear-sel')?.addEventListener('click', () => {
      candidates.forEach((c) => { c.is_selected = false; });
      renderCandidates();
    });

    saveBtn?.addEventListener('click', async () => {
      const groupId = existingSel?.value ? Number(existingSel.value) : null;
      const name = document.getElementById('tgt-group-name')?.value.trim() || '';
      const chosen = candidates.filter((c) => c.is_selected);

      if (!groupId && !name) {
        return Swal.fire({ icon: 'warning', title: 'Nama Grup Kosong', text: 'Masukkan nama grup target baru atau pilih grup yang sudah ada.', buttonsStyling: false, customClass: swalClass });
      }
      if (chosen.length === 0) {
        return Swal.fire({ icon: 'warning', title: 'Belum Ada Target', text: 'Centang minimal 1 target yang ingin disimpan ke grup.', buttonsStyling: false, customClass: swalClass });
      }

      saveBtn.disabled = true;
      saveBtn.textContent = 'Menyimpan...';
      try {
        const r = await fetch(storeGroupUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({
            group_id: groupId,
            name: groupId ? null : name,
            keyword: document.getElementById('tgt-search-keyword')?.value.trim() || null,
            search_source: document.getElementById('tgt-search-source')?.value || 'search_users',
            search_connection_id: Number(document.getElementById('tgt-search-conn')?.value || 0) || null,
            targets: chosen,
          }),
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || !d.ok) throw new Error(d.message || 'Gagal menyimpan grup.');

        await Swal.fire({
          icon: 'success',
          title: 'Grup Target Disimpan',
          text: `${d.saved_count} target tersimpan ke grup.`,
          buttonsStyling: false,
          customClass: swalClass,
        });
        window.location.href = d.detail_url || window.location.href;
      } catch (err) {
        Swal.fire({ icon: 'error', title: 'Gagal Menyimpan', text: err.message, buttonsStyling: false, customClass: swalClass });
      } finally {
        saveBtn.disabled = false;
        saveBtn.textContent = 'Simpan ke Grup Target';
      }
    });
  })();
</script>
