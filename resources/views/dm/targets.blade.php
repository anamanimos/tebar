@extends('layouts.app')

@section('title', 'Grup Target & Riset Keyword DM — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('dm.index') }}">DM Instagram</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Grup Target</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;color:var(--foreground);">Grup Target DM</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Riset keyword &amp; kurasi</p>
    </div>
    <a href="{{ route('dm.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">Campaign</a>
  </header>
@endsection

@section('content')
  @include('dm._nav', ['subtitle' => 'Cari akun Instagram lewat keyword, kurasi yang relevan, lalu simpan menjadi Grup Target untuk dipakai di campaign kapan saja.'])

  <div style="display:grid;grid-template-columns:1fr;gap:14px;">
    <!-- Bagian 1: Riset Keyword & Kurasi Target -->
    <section class="card" style="padding:16px 18px;display:flex;flex-direction:column;gap:12px;">
      <div>
        <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Riset Target via Keyword &amp; Simpan ke Grup</h2>
        <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Hasil pencarian bisa dikurasi terlebih dahulu lalu disimpan sebagai Grup Target tanpa harus langsung membuat campaign.</p>
      </div>

      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(170px, 1fr));gap:8px;align-items:end;">
        <div>
          <label for="tgt-search-conn" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Akun Pencari (Aiograpi)</label>
          <select id="tgt-search-conn" class="field-control" style="width:100%;height:36px;font-size:12.5px;">
            @forelse ($senders as $s)
              <option value="{{ $s->id }}">{{ '@'.($s->username ?: $s->session_name) }} ({{ $s->display_name }})</option>
            @empty
              <option value="">Belum ada akun Aiograpi aktif</option>
            @endforelse
          </select>
        </div>
        <div>
          <label for="tgt-search-source" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Sumber Pencarian</label>
          <select id="tgt-search-source" class="field-control" style="width:100%;height:36px;font-size:12.5px;">
            <option value="search_users">Cari User (Nama / Username)</option>
            <option value="hashtag_recent">Hashtag Terbaru (#tag)</option>
            <option value="hashtag_top">Hashtag Teratas (#tag)</option>
          </select>
        </div>
        <div>
          <label for="tgt-search-keyword" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Keyword</label>
          <input type="text" id="tgt-search-keyword" class="field-control" style="width:100%;height:36px;font-size:13px;" placeholder="cth: konveksi malang" />
        </div>
        <div style="display:flex;gap:8px;">
          <select id="tgt-search-limit" class="field-control" style="width:95px;height:36px;font-size:12.5px;">
            <option value="20">20 akun</option>
            <option value="30" selected>30 akun</option>
            <option value="50">50 akun</option>
          </select>
          <button type="button" class="btn-primary" id="btn-tgt-search" style="flex:1;height:36px;" {{ $senders->isEmpty() ? 'disabled' : '' }}>Cari Target</button>
        </div>
      </div>

      <div id="tgt-curation-wrap" style="display:none;flex-direction:column;gap:10px;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px;border-radius:9px;background:#f8fafc;border:1px solid var(--border);flex-wrap:wrap;">
          <span style="font-size:12.5px;font-weight:700;color:var(--heading);" id="tgt-selected-summary">0 target dipilih</span>
          <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <button type="button" class="filter-clear-link" id="btn-tgt-select-eligible" style="font-size:12px;">Pilih Semua Layak</button>
            <button type="button" class="filter-clear-link" id="btn-tgt-skip-private" style="font-size:12px;">Buang Akun Privat</button>
            <button type="button" class="filter-clear-link" id="btn-tgt-clear-sel" style="font-size:12px;color:#b91c1c;">Kosongkan</button>
          </div>
        </div>

        <div id="tgt-candidates-list" style="border:1px solid var(--border);border-radius:10px;max-height:360px;overflow-y:auto;"></div>

        <!-- Simpan ke Grup Baru atau Tambah ke Grup Existing -->
        <div style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;padding:12px;border-radius:10px;background:#f0fdfa;border:1px solid #99f6e4;">
          <div style="flex:1;min-width:190px;">
            <label for="tgt-save-existing" style="display:block;font-size:11.5px;font-weight:600;margin-bottom:4px;">Simpan ke</label>
            <select id="tgt-save-existing" class="field-control" style="width:100%;height:36px;font-size:12.5px;">
              <option value="">+ Buat Grup Target Baru</option>
              @foreach ($targetGroups as $g)
                <option value="{{ $g['id'] }}">Tambahkan ke: {{ $g['name'] }} ({{ $g['selected_count'] }} akun)</option>
              @endforeach
            </select>
          </div>
          <div id="tgt-new-name-wrap" style="flex:1;min-width:200px;">
            <label for="tgt-group-name" style="display:block;font-size:11.5px;font-weight:600;margin-bottom:4px;">Nama Grup Target Baru</label>
            <input type="text" id="tgt-group-name" class="field-control" style="width:100%;height:36px;font-size:12.5px;" placeholder="cth: Prospek Konveksi Malang" />
          </div>
          <button type="button" class="btn-primary" id="btn-tgt-save-group" style="height:36px;padding:0 16px;">Simpan ke Grup Target</button>
        </div>
      </div>
    </section>

    <!-- Bagian 2: Daftar Grup Target Tersimpan -->
    <section class="card" style="overflow:hidden;">
      <div style="padding:14px 16px;border-bottom:1px solid var(--border-subtle);display:flex;justify-content:space-between;align-items:center;">
        <strong style="font-size:14.5px;color:var(--heading);">Daftar Grup Target Tersimpan ({{ count($targetGroups) }})</strong>
      </div>
      <div class="table-wrap">
        <table class="hidro-table">
          <thead>
            <tr>
              <th>Nama Grup Target</th>
              <th>Keyword &amp; Pencari</th>
              <th>Jumlah Target</th>
              <th>Dipakai Campaign</th>
              <th>Dibuat</th>
              <th style="text-align:right;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($targetGroups as $g)
              <tr>
                <td>
                  <a href="{{ $g['detail_url'] }}" style="font-weight:700;color:var(--heading);text-decoration:none;">{{ $g['name'] }}</a>
                </td>
                <td style="font-size:12px;">
                  <div>{{ $g['keyword'] ?: '-' }}</div>
                  <div style="color:var(--muted-text);">{{ $g['search_account'] }}</div>
                </td>
                <td style="font-size:12.5px;">
                  <strong style="color:#047857;">{{ $g['selected_count'] }}</strong> siap
                  <span style="color:var(--muted-text);">/ {{ $g['total_count'] }} total</span>
                </td>
                <td style="font-size:12px;">{{ $g['campaigns_count'] }} campaign</td>
                <td style="font-size:12px;color:var(--muted-text);">{{ $g['created_wib'] }}</td>
                <td style="text-align:right;white-space:nowrap;">
                  <div style="display:inline-flex;gap:6px;">
                    <a href="{{ $g['detail_url'] }}" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;text-decoration:none;display:inline-flex;align-items:center;">Detail / Kurasi</a>
                    <a href="{{ route('dm.index', ['group_id' => $g['id']]) }}" class="btn-primary" style="height:28px;padding:0 10px;font-size:11.5px;text-decoration:none;display:inline-flex;align-items:center;">Buat Campaign</a>
                    <button type="button" class="btn-secondary js-grp-del" data-id="{{ $g['id'] }}" data-name="{{ $g['name'] }}" style="height:28px;padding:0 9px;font-size:11.5px;color:#b91c1c;">Hapus</button>
                  </div>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="6" style="text-align:center;padding:28px;color:var(--muted-text);">Belum ada Grup Target tersimpan. Cari keyword di atas lalu simpan hasilnya.</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const searchUrl = @json(route('api.dm.search'));
      const storeGroupUrl = @json(route('api.dm.groups.store'));
      const groupBase = @json(url('/api/dm-automation/targets/groups'));
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      let candidates = [];
      const curationWrap = document.getElementById('tgt-curation-wrap');
      const listEl = document.getElementById('tgt-candidates-list');
      const sumEl = document.getElementById('tgt-selected-summary');
      const existingSel = document.getElementById('tgt-save-existing');
      const newNameWrap = document.getElementById('tgt-new-name-wrap');

      function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      existingSel?.addEventListener('change', () => {
        if (newNameWrap) newNameWrap.style.display = existingSel.value ? 'none' : '';
      });

      function updateCount() {
        const chosen = candidates.filter((c) => c.is_selected).length;
        if (sumEl) sumEl.textContent = `${chosen} dari ${candidates.length} target dipilih`;
      }

      function renderCandidates() {
        if (!listEl) return;
        if (candidates.length === 0) {
          if (curationWrap) curationWrap.style.display = 'none';
          return;
        }
        if (curationWrap) curationWrap.style.display = 'flex';
        listEl.innerHTML = candidates.map((c, idx) => {
          const badges = [];
          if (c.is_private) badges.push('<span class="badge-type" style="color:#b45309;background:#fffbeb;">Privat</span>');
          if (c.is_verified) badges.push('<span class="badge-type">Verified</span>');
          if (c.already_sent_before) badges.push(`<span class="badge-type" style="color:#1d4ed8;background:#eff6ff;">Sudah di-DM (${esc(c.last_sent_at_label || '')})</span>`);
          if (c.is_opted_out) badges.push('<span class="badge-type" style="color:#b91c1c;background:#fef2f2;">Diabaikan</span>');

          return `
            <label style="display:flex;align-items:center;gap:10px;padding:9px 12px;border-bottom:1px solid var(--border-subtle);cursor:pointer;${c.is_selected ? 'background:#f0fdfa;' : ''}">
              <input type="checkbox" class="tgt-cb" data-idx="${idx}" ${c.is_selected ? 'checked' : ''} style="width:16px;height:16px;accent-color:var(--primary);flex-shrink:0;" />
              ${c.avatar_url
                ? `<img src="${esc(c.avatar_url)}" alt="" style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0;" />`
                : `<div style="width:34px;height:34px;border-radius:50%;background:#e2e8f0;color:#334155;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;">${esc((c.username || 'I').charAt(0).toUpperCase())}</div>`}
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
            cb.closest('label').style.background = cb.checked ? '#f0fdfa' : '';
            updateCount();
          });
        });
        updateCount();
      }

      document.getElementById('btn-tgt-search')?.addEventListener('click', async () => {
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
          Swal.fire({ icon: 'error', title: 'Pencarian Gagal', text: err.message, buttonsStyling: false, customClass: swalClass });
        } finally {
          btn.disabled = false;
          btn.textContent = 'Cari Target';
        }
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

      document.getElementById('btn-tgt-save-group')?.addEventListener('click', async () => {
        const groupId = existingSel?.value ? Number(existingSel.value) : null;
        const name = document.getElementById('tgt-group-name')?.value.trim() || '';
        const chosen = candidates.filter((c) => c.is_selected);

        if (!groupId && !name) {
          return Swal.fire({ icon: 'warning', title: 'Nama Grup Kosong', text: 'Masukkan nama grup target baru atau pilih grup yang sudah ada.', buttonsStyling: false, customClass: swalClass });
        }
        if (chosen.length === 0) {
          return Swal.fire({ icon: 'warning', title: 'Belum Ada Target', text: 'Centang minimal 1 target yang ingin disimpan ke grup.', buttonsStyling: false, customClass: swalClass });
        }

        const btn = document.getElementById('btn-tgt-save-group');
        btn.disabled = true;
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
          await Swal.fire({ icon: 'success', title: 'Grup Target Tersimpan', text: d.message, buttonsStyling: false, customClass: swalClass });
          window.location.href = d.detail_url || window.location.href;
        } catch (err) {
          Swal.fire({ icon: 'error', title: 'Gagal', text: err.message, buttonsStyling: false, customClass: swalClass });
        } finally {
          btn.disabled = false;
        }
      });

      document.addEventListener('click', async (e) => {
        const delBtn = e.target.closest('.js-grp-del');
        if (!delBtn) return;
        const c = await Swal.fire({
          icon: 'warning',
          title: 'Hapus Grup Target?',
          text: `Hapus grup "${delBtn.dataset.name}"?`,
          showCancelButton: true,
          confirmButtonText: 'Ya, Hapus',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!c.isConfirmed) return;
        const r = await fetch(`${groupBase}/${delBtn.dataset.id}`, {
          method: 'DELETE',
          headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        if (r.ok) window.location.reload();
      });
    })();
  </script>
@endsection
