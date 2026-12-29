<!-- Modal Static: Riset Target via Keyword & Simpan ke Grup -->
<div class="modal-backdrop" id="dm-research-modal" role="dialog" aria-modal="true" aria-labelledby="dm-research-modal-title" data-backdrop="static">
  <div class="modal-card dm-modal-static-card">
    <div class="modal-head">
      <div>
        <h3 id="dm-research-modal-title">Riset Target via Keyword &amp; Simpan ke Grup</h3>
        <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Cari akun Instagram berdasarkan keyword, kurasi hasilnya, lalu simpan menjadi Grup Target.</p>
      </div>
      <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-research-modal" aria-label="Tutup">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>

    <div class="modal-body" style="gap:14px;">
      <!-- Form Pencarian: 2 baris yang lega dan proporsional -->
      <div style="display:flex;flex-direction:column;gap:10px;padding:12px 14px;border-radius:10px;background:var(--surface-subtle);border:1px solid var(--border);">
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:10px;">
          <div class="field-group">
            <label for="tgt-search-conn">Akun Pencari (Aiograpi)</label>
            <select id="tgt-search-conn" class="field-control">
              @forelse ($senders as $s)
                <option value="{{ $s->id }}">{{ '@'.($s->username ?: $s->session_name) }} &middot; {{ $s->display_name }}</option>
              @empty
                <option value="">Belum ada akun Aiograpi aktif</option>
              @endforelse
            </select>
          </div>
          <div class="field-group">
            <label for="tgt-search-source">Sumber Pencarian (Aiograpi)</label>
            <select id="tgt-search-source" class="field-control">
              <optgroup label="Pencarian Keyword &amp; Konten">
                <option value="search_users">Cari User (Nama / Username)</option>
                <option value="hashtag_recent">Hashtag Terbaru (#tag)</option>
                <option value="hashtag_top">Hashtag Teratas (#tag)</option>
                <option value="media_search">Cari Post / Reels (Keyword)</option>
              </optgroup>
              <optgroup label="Lokasi / Wilayah">
                <option value="location_top">Lokasi / Tempat Teratas (Kota/Area)</option>
                <option value="location_recent">Lokasi / Tempat Terbaru (Kota/Area)</option>
              </optgroup>
              <optgroup label="Interaksi Postingan (URL / ID Media)">
                <option value="post_likers">User yang Like Postingan (Likers)</option>
                <option value="post_comments">Komentator Postingan (Comments)</option>
              </optgroup>
              <optgroup label="Jaringan Akun (@username / URL)">
                <option value="user_followers">Followers dari Akun Target</option>
                <option value="user_following">Following dari Akun Target</option>
              </optgroup>
            </select>
          </div>
        </div>

        <div style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;">
          <div class="field-group" style="flex:1 1 240px;">
            <label for="tgt-search-keyword" id="tgt-keyword-label">Keyword Pencarian</label>
            <input type="text" id="tgt-search-keyword" class="field-control" placeholder="cth: konveksi malang atau sma negeri" />
          </div>
          <div class="field-group" style="width:112px;flex-shrink:0;">
            <label for="tgt-search-limit">Jumlah</label>
            <select id="tgt-search-limit" class="field-control">
              <option value="20">20 akun</option>
              <option value="30" selected>30 akun</option>
              <option value="50">50 akun</option>
              <option value="60">60 akun</option>
            </select>
          </div>
          <button type="button" class="btn-primary" id="btn-tgt-search" style="height:38px;padding:0 16px;white-space:nowrap;flex-shrink:0;" {{ $senders->isEmpty() ? 'disabled' : '' }}>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <span>Cari Target</span>
          </button>
        </div>
        <div id="tgt-search-hint" style="font-size:11.5px;color:var(--muted-text);line-height:1.4;">Masukkan nama brand, instansi, sekolah, atau niche yang ingin dicari di Instagram.</div>
        <div id="tgt-resolved-note" style="display:none;padding:6px 10px;border-radius:7px;background:var(--surface-blue-tint);border:1px solid var(--border-blue-tint);color:var(--primary);font-size:11.5px;font-weight:600;"></div>
      </div>

      <!-- Toolbar Kurasi & Filter Kandidat -->
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
        <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="tgt-check-all-candidates" style="width:15px;height:15px;accent-color:var(--primary);" disabled />
          <span style="font-size:13px;font-weight:700;color:var(--heading);" id="tgt-selected-summary">0 target dipilih</span>
        </label>

        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <label class="search-box" style="width:185px;height:32px;">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="search" id="tgt-candidate-filter" placeholder="Filter hasil..." autocomplete="off" style="font-size:12px;" />
          </label>
          <button type="button" class="filter-clear-link" id="btn-tgt-select-eligible">Pilih Layak</button>
          <button type="button" class="filter-clear-link" id="btn-tgt-skip-private">Buang Privat</button>
          <button type="button" class="filter-clear-link" id="btn-tgt-clear-sel" style="color:#b91c1c;">Kosongkan</button>
        </div>
      </div>

      <!-- Daftar Kandidat (tinggi tetap agar ukuran modal stabil) -->
      <div id="tgt-candidates-list" style="height:245px;border:1px solid var(--border);border-radius:10px;overflow-y:auto;background:var(--surface);">
        <div style="height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;text-align:center;color:var(--muted-text);">
          <div style="width:38px;height:38px;border-radius:10px;background:var(--surface-blue-tint);color:var(--primary);display:flex;align-items:center;justify-content:center;margin-bottom:8px;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          </div>
          <strong style="font-size:13.5px;color:var(--heading);margin-bottom:3px;">Siap melakukan riset keyword</strong>
          <span style="font-size:12px;max-width:360px;">Pilih akun Aiograpi, masukkan keyword di atas, lalu klik <strong>Cari Target</strong> untuk menampilkan daftar akun Instagram.</span>
        </div>
      </div>

      <!-- Simpan ke Grup Target -->
      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:10px;padding:12px 14px;border-radius:10px;background:var(--surface-subtle);border:1px solid var(--border);">
        <div class="field-group">
          <label for="tgt-save-existing">Tujuan Penyimpanan</label>
          <select id="tgt-save-existing" class="field-control">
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
          <input type="text" id="tgt-group-name" class="field-control" placeholder="cth: Prospek Konveksi Malang" />
        </div>
      </div>
    </div>

    <div class="modal-foot" style="justify-content:space-between;">
      <span style="font-size:12px;color:var(--muted-text);" id="tgt-modal-foot-hint">Grup tersimpan bisa dipilih ulang di Campaign DM.</span>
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
    const avatarProxyBase = @json(route('api.dm.avatar'));
    const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

    const modal = document.getElementById('dm-research-modal');
    const modalCard = modal?.querySelector('.modal-card');
    const listEl = document.getElementById('tgt-candidates-list');
    const sumEl = document.getElementById('tgt-selected-summary');
    const checkAllEl = document.getElementById('tgt-check-all-candidates');
    const filterEl = document.getElementById('tgt-candidate-filter');
    const existingSel = document.getElementById('tgt-save-existing');
    const newNameWrap = document.getElementById('tgt-new-name-wrap');
    const saveBtn = document.getElementById('btn-tgt-save-group');
    let candidates = [];

    function esc(s) {
      return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function avatarProxyUrl(rawUrl, username) {
      return `${avatarProxyBase}?u=${encodeURIComponent(rawUrl || '')}&n=${encodeURIComponent(username || 'I')}`;
    }

    function emptyBox(title, subtitle) {
      return `
        <div style="height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;text-align:center;color:var(--muted-text);">
          <strong style="font-size:13.5px;color:var(--heading);margin-bottom:3px;">${esc(title)}</strong>
          <span style="font-size:12px;max-width:360px;">${subtitle}</span>
        </div>
      `;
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

    // Static backdrop: tidak menutup saat klik luar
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
      if (checkAllEl) {
        checkAllEl.disabled = candidates.length === 0;
        checkAllEl.checked = candidates.length > 0 && chosen === candidates.length;
        checkAllEl.indeterminate = chosen > 0 && chosen < candidates.length;
      }
    }

    function renderCandidates() {
      if (!listEl) return;
      const q = (filterEl?.value || '').trim().toLowerCase();
      const visible = candidates
        .map((c, idx) => ({ c, idx }))
        .filter(({ c }) => !q || String(c.username || '').toLowerCase().includes(q) || String(c.full_name || '').toLowerCase().includes(q) || String(c.biography || '').toLowerCase().includes(q));

      if (candidates.length === 0) {
        listEl.innerHTML = emptyBox('Siap melakukan riset keyword', 'Pilih akun Aiograpi, masukkan keyword di atas, lalu klik <strong>Cari Target</strong>.');
        updateCount();
        return;
      }
      if (visible.length === 0) {
        listEl.innerHTML = emptyBox('Tidak cocok dengan filter', 'Coba ubah kata kunci filter hasil di atas.');
        updateCount();
        return;
      }

      listEl.innerHTML = visible.map(({ c, idx }) => {
        const badges = [];
        if (c.is_private) badges.push('<span class="badge-type" style="color:var(--warning-text);background:var(--warning-bg);border-color:#fde68a;">Privat</span>');
        if (c.is_verified) badges.push('<span class="badge-type">Verified</span>');
        if (c.already_sent_before) badges.push(`<span class="badge-type">Sudah di-DM (${esc(c.last_sent_at_label || '')})</span>`);
        if (c.is_opted_out) badges.push('<span class="badge-type" style="color:#b91c1c;background:#fef2f2;border-color:#fecaca;">Diabaikan</span>');

        const cleanUsername = String(c.username || '').replace(/^@+/, '');
        const igUrl = `https://www.instagram.com/${encodeURIComponent(cleanUsername)}/`;
        const initialLetter = esc((cleanUsername || 'I').charAt(0).toUpperCase());
        const avatarHtml = c.avatar_url
          ? `<img src="${esc(avatarProxyUrl(c.avatar_url, cleanUsername))}" alt="" loading="lazy" style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0;background:var(--surface-blue-tint);" onerror="this.style.display='none';if(this.nextElementSibling)this.nextElementSibling.style.display='flex';" /><div class="ws-row-initial" style="width:36px;height:36px;font-size:13px;flex-shrink:0;display:none;">${initialLetter}</div>`
          : `<div class="ws-row-initial" style="width:36px;height:36px;font-size:13px;flex-shrink:0;">${initialLetter}</div>`;

        return `
          <div class="dm-candidate-row ${c.is_selected ? 'is-selected' : ''}" style="justify-content:space-between;">
            <label style="display:flex;align-items:center;gap:11px;flex:1;min-width:0;cursor:pointer;">
              <input type="checkbox" class="tgt-cb" data-idx="${idx}" ${c.is_selected ? 'checked' : ''} style="width:16px;height:16px;accent-color:var(--primary);flex-shrink:0;" />
              ${avatarHtml}
              <div style="min-width:0;flex:1;">
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                  <strong style="font-size:13px;color:var(--heading);">@${esc(cleanUsername)}</strong>
                  <span style="font-size:12px;color:var(--muted-text);">${esc(c.full_name || '')}</span>
                  ${badges.join('')}
                </div>
                ${c.biography ? `<div style="font-size:11.5px;color:var(--muted-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px;">${esc(c.biography)}</div>` : ''}
              </div>
            </label>
            <a href="${esc(igUrl)}" target="_blank" rel="noopener noreferrer" class="btn-secondary js-check-ig-profile" title="Buka profil @${esc(cleanUsername)} di Instagram" style="height:28px;padding:0 10px;font-size:11.5px;text-decoration:none;display:inline-flex;align-items:center;gap:5px;flex-shrink:0;white-space:nowrap;">
              <span>Cek Profil IG</span>
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
            </a>
          </div>
        `;
      }).join('');

      listEl.querySelectorAll('.tgt-cb').forEach((cb) => {
        cb.addEventListener('change', () => {
          const idx = Number(cb.dataset.idx);
          if (candidates[idx]) candidates[idx].is_selected = cb.checked;
          cb.closest('.dm-candidate-row')?.classList.toggle('is-selected', cb.checked);
          updateCount();
        });
      });
      updateCount();
    }

    const sourceSel = document.getElementById('tgt-search-source');
    const keywordEl = document.getElementById('tgt-search-keyword');
    const keywordLabelEl = document.getElementById('tgt-keyword-label');
    const searchHintEl = document.getElementById('tgt-search-hint');
    const resolvedNoteEl = document.getElementById('tgt-resolved-note');

    const SOURCE_META = {
      search_users: { label: 'Keyword Pencarian', placeholder: 'cth: konveksi malang atau sma negeri', hint: 'Mencari profil akun Instagram lewat nama atau username (search_users).' },
      hashtag_recent: { label: 'Hashtag Target', placeholder: 'cth: seragamsekolah atau #eventmalang', hint: 'Mengambil pemilik postingan terbaru pada hashtag tersebut (hashtag_medias_recent).' },
      hashtag_top: { label: 'Hashtag Target', placeholder: 'cth: seragamsekolah atau #eventmalang', hint: 'Mengambil pemilik postingan teratas pada hashtag tersebut (hashtag_medias_top).' },
      media_search: { label: 'Kata Kunci Konten / Reels', placeholder: 'cth: grosir seragam atau futsal sekolah', hint: 'Mencari postingan/Reels sesuai kata kunci lalu mengambil akun pembuatnya (media_search).' },
      location_top: { label: 'Nama Lokasi / Kota / Tempat', placeholder: 'cth: Malang atau Universitas Brawijaya (atau ID lokasi)', hint: 'Mencari lokasi via location_search_name lalu mengambil akun dari postingan teratas lokasi tersebut.' },
      location_recent: { label: 'Nama Lokasi / Kota / Tempat', placeholder: 'cth: Surabaya atau Gedung Balai Kota', hint: 'Mencari lokasi via location_search_name lalu mengambil akun dari postingan terbaru lokasi tersebut.' },
      post_likers: { label: 'URL Postingan / Reels Instagram', placeholder: 'cth: https://www.instagram.com/p/DheXg-LDA6t/ atau media_pk', hint: 'Mengambil daftar akun yang menyukai (like) postingan/Reels tertentu via media_pk_from_url + media_likers_gql.' },
      post_comments: { label: 'URL Postingan / Reels Instagram', placeholder: 'cth: https://www.instagram.com/p/DheXg-LDA6t/ atau media_id', hint: 'Mengambil daftar akun yang berkomentar di postingan tersebut beserta cuplikan komentarnya (media_comments).' },
      user_followers: { label: 'Username Akun Sumber', placeholder: 'cth: @kompetitor_seragam atau https://www.instagram.com/akun/', hint: 'Mengambil daftar followers dari akun target/kompetitor tertentu (user_info_by_username + user_followers).' },
      user_following: { label: 'Username Akun Sumber', placeholder: 'cth: @asosiasi_bisnis atau https://www.instagram.com/akun/', hint: 'Mengambil daftar akun yang di-follow oleh akun tertentu (user_info_by_username + user_following).' },
    };

    function syncSourceMeta() {
      const m = SOURCE_META[sourceSel?.value || 'search_users'] || SOURCE_META.search_users;
      if (keywordLabelEl) keywordLabelEl.textContent = m.label;
      if (keywordEl) keywordEl.placeholder = m.placeholder;
      if (searchHintEl) searchHintEl.textContent = m.hint;
    }

    sourceSel?.addEventListener('change', syncSourceMeta);
    syncSourceMeta();

    async function doSearch() {
      const searchConnId = document.getElementById('tgt-search-conn')?.value;
      const source = sourceSel?.value || 'search_users';
      const keyword = keywordEl?.value.trim() || '';
      const limit = Number(document.getElementById('tgt-search-limit')?.value || 30);

      if (!searchConnId || keyword.length < 2) {
        return Swal.fire({ icon: 'warning', title: 'Lengkapi Pencarian', text: 'Pilih akun Aiograpi dan isi input pencarian minimal 2 karakter.', buttonsStyling: false, customClass: swalClass });
      }

      const btn = document.getElementById('btn-tgt-search');
      const btnText = btn?.querySelector('span');
      if (btn) btn.disabled = true;
      if (btnText) btnText.textContent = 'Mencari...';
      if (resolvedNoteEl) resolvedNoteEl.style.display = 'none';
      listEl.innerHTML = emptyBox('Mencari akun Instagram...', 'Mohon tunggu sebentar, sedang mengambil hasil dari Aiograpi.');

      try {
        const r = await fetch(searchUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ search_connection_id: Number(searchConnId), keyword, source, limit }),
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || !d.ok) throw new Error(d.message || 'Pencarian gagal.');
        candidates = (d.candidates || []).map((c) => ({ ...c, is_selected: Boolean(c.default_selected) }));
        if (resolvedNoteEl) {
          if (d.resolved_note) {
            resolvedNoteEl.textContent = d.resolved_note;
            resolvedNoteEl.style.display = 'block';
          } else {
            resolvedNoteEl.style.display = 'none';
          }
        }
        const nameEl = document.getElementById('tgt-group-name');
        if (nameEl && !nameEl.value.trim()) {
          const prefixMap = {
            location_top: 'Lokasi: ',
            location_recent: 'Lokasi: ',
            post_likers: 'Likers: ',
            post_comments: 'Komentator: ',
            user_followers: 'Followers: ',
            user_following: 'Following: ',
            media_search: 'Konten: ',
          };
          const shortKw = keyword.replace(/^https?:\/\/(?:www\.)?instagram\.com\//i, '').replace(/\/+$/, '').slice(0, 45);
          nameEl.value = (prefixMap[source] || 'Grup: ') + shortKw;
        }
        renderCandidates();
        if (candidates.length === 0) {
          Swal.fire({ icon: 'info', title: 'Tidak Ditemukan', text: 'Tidak ada akun Instagram yang cocok dengan pencarian tersebut.', buttonsStyling: false, customClass: swalClass });
        }
      } catch (err) {
        renderCandidates();
        Swal.fire({ icon: 'error', title: 'Pencarian Gagal', text: err.message, buttonsStyling: false, customClass: swalClass });
      } finally {
        if (btn) btn.disabled = false;
        if (btnText) btnText.textContent = 'Cari Target';
      }
    }

    document.getElementById('btn-tgt-search')?.addEventListener('click', doSearch);
    document.getElementById('tgt-search-keyword')?.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') { e.preventDefault(); doSearch(); }
    });
    filterEl?.addEventListener('input', renderCandidates);

    checkAllEl?.addEventListener('change', () => {
      candidates.forEach((c) => { c.is_selected = checkAllEl.checked; });
      renderCandidates();
    });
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
