@extends('layouts.app')

@section('title', 'Campaign DM Instagram — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">DM Instagram</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">DM Instagram</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Campaign &amp; Progress DM</p>
    </div>
    <button type="button" class="btn-primary js-open-create-campaign" style="height:32px;padding:0 12px;font-size:12px;" {{ ($senders->isEmpty() || count($targetGroups) === 0) ? 'disabled' : '' }}>+ Campaign</button>
  </header>
@endsection

@section('content')
  @php
    $summary = $statsData['summary'] ?? [];
    $campaigns = $statsData['campaigns'] ?? [];
  @endphp

  @include('dm._nav', [
    'subtitle' => 'Pilih Grup Target tersimpan, atur template & keamanan akun, lalu pantau progress setiap campaign.',
    'primaryActionLabel' => '+ Buat Campaign DM',
    'primaryActionId' => 'btn-open-create-campaign',
    'primaryActionDisabled' => $senders->isEmpty() || count($targetGroups) === 0,
  ])

  <!-- KPI Statistik Ringkas -->
  <div class="dm-stats-grid">
    <div class="card dm-stat-card is-accent">
      <span class="dm-stat-label">DM Terkirim Total</span>
      <strong class="dm-stat-val">{{ $summary['total_sent'] ?? 0 }}</strong>
      <span class="dm-stat-sub">Success rate: <strong>{{ $summary['success_rate'] ?? 0 }}%</strong></span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Hari Ini / 1 Jam</span>
      <strong class="dm-stat-val">{{ $summary['sent_today'] ?? 0 }} <span style="font-size:13px;font-weight:500;color:var(--muted-text);">/ {{ $summary['sent_last_hour'] ?? 0 }} jam ini</span></strong>
      <span class="dm-stat-sub">Akun Aiograpi aktif: {{ $senders->count() }}</span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Dalam Antrean</span>
      <strong class="dm-stat-val">{{ $summary['queued'] ?? 0 }}</strong>
      <span class="dm-stat-sub">Campaign aktif: <strong>{{ $summary['running_campaigns'] ?? 0 }}</strong></span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Grup Target Siap</span>
      <strong class="dm-stat-val">{{ count($targetGroups) }}</strong>
      <span class="dm-stat-sub"><a href="{{ route('dm.targets.index') }}" style="color:var(--primary);text-decoration:none;font-weight:600;">Riset / Kelola Grup &rarr;</a></span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Dilewati / Gagal</span>
      <strong class="dm-stat-val">{{ $summary['skipped'] ?? 0 }} <span style="font-size:13px;color:#b91c1c;">/ {{ $summary['failed'] ?? 0 }} gagal</span></strong>
      <span class="dm-stat-sub"><a href="{{ route('dm.results') }}" style="color:var(--primary);text-decoration:none;font-weight:600;">Lihat Data Hasil &rarr;</a></span>
    </div>
  </div>

  @if (count($targetGroups) === 0)
    <div class="api-notice" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <span><strong>Belum ada Grup Target tersimpan.</strong> Lakukan riset keyword &amp; kurasi akun terlebih dahulu di halaman Grup Target sebelum membuat campaign DM.</span>
      </div>
      <a href="{{ route('dm.targets.index') }}" class="btn-primary" style="height:30px;padding:0 12px;font-size:12px;text-decoration:none;">Buka Grup Target</a>
    </div>
  @endif

  @include('partials.filter-toolbar', [
    'searchId' => 'search-dm-campaigns',
    'searchPlaceholder' => 'Cari nama campaign, grup target, template, atau akun...',
    'modalTitle' => 'Filter Daftar Campaign DM',
  ])

  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="dm-campaigns-table" @if(count($campaigns) === 0) style="display:none;" @endif>
        <thead>
          <tr>
            <th>Campaign &amp; Grup Target</th>
            <th>Akun Pengirim (Aiograpi)</th>
            <th>Aturan Keamanan</th>
            <th>Progress</th>
            <th>Status</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody id="dm-campaigns-tbody">
          @foreach ($campaigns as $c)
            <tr
              data-status="{{ $c['status'] }}"
              data-search="{{ strtolower($c['name'].' '.($c['target_group_name'] ?? '').' '.$c['template_name'].' '.$c['sender_label']) }}"
            >
              <td>
                <a href="{{ $c['detail_url'] }}" style="font-weight:700;color:var(--heading);text-decoration:none;">{{ $c['name'] }}</a>
                <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">
                  @if (!empty($c['target_group_name']))
                    Grup: <strong>{{ $c['target_group_name'] }}</strong> &middot;
                  @endif
                  {{ $c['template_name'] }}
                </div>
              </td>
              <td><span class="font-mono" style="font-size:12.5px;">{{ $c['sender_label'] }}</span></td>
              <td style="font-size:12px;">
                <div>{{ $c['hourly_limit'] }}/jam &middot; {{ $c['daily_limit'] }}/hari</div>
                <div style="color:var(--muted-text);">Jeda {{ $c['delay_min_seconds'] }}&ndash;{{ $c['delay_max_seconds'] }} dtk</div>
              </td>
              <td style="min-width:175px;">
                <div style="display:flex;justify-content:space-between;font-size:11.5px;margin-bottom:4px;">
                  <span><strong style="color:var(--heading);">{{ $c['sent_count'] }}</strong> / {{ $c['selected_count'] }} terkirim</span>
                  <span style="color:var(--muted-text);">{{ $c['progress_pct'] }}%</span>
                </div>
                <div class="dm-progress-track">
                  <div class="dm-progress-fill {{ $c['status'] === 'completed' ? 'is-done' : '' }}" style="width:{{ $c['progress_pct'] }}%;"></div>
                </div>
                <div style="font-size:11px;color:var(--muted-text);margin-top:3px;">
                  {{ $c['queued_count'] }} antre &middot; {{ $c['skipped_count'] }} skip &middot; {{ $c['failed_count'] }} gagal
                </div>
              </td>
              <td>
                @if ($c['status'] === 'running')
                  <span class="badge-status connected"><span class="dot"></span><span>Berjalan</span></span>
                @elseif ($c['status'] === 'completed')
                  <span class="badge-status connected"><span class="dot"></span><span>Selesai</span></span>
                @elseif ($c['status'] === 'error_paused')
                  <span class="badge-status offline"><span class="dot"></span><span>Auto-Pause</span></span>
                @else
                  <span class="badge-type">{{ $c['status'] === 'paused' ? 'Dijeda' : 'Draft' }}</span>
                @endif
                @if (!empty($c['next_run_wib']))
                  <div style="font-size:11px;color:var(--muted-text);margin-top:3px;">Next: {{ $c['next_run_wib'] }}</div>
                @endif
                @if (!empty($c['pause_reason']))
                  <div style="font-size:11px;color:var(--warning-text);max-width:210px;margin-top:3px;">{{ $c['pause_reason'] }}</div>
                @endif
              </td>
              <td style="text-align:right;white-space:nowrap;">
                <div style="display:inline-flex;gap:6px;">
                  <a href="{{ $c['detail_url'] }}" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;text-decoration:none;display:inline-flex;align-items:center;">Detail Progress</a>
                  @if ($c['status'] === 'running')
                    <button type="button" class="btn-secondary js-camp-act" data-id="{{ $c['id'] }}" data-act="pause" style="height:28px;padding:0 9px;font-size:11.5px;">Jeda</button>
                  @elseif ($c['status'] !== 'completed')
                    <button type="button" class="btn-primary js-camp-act" data-id="{{ $c['id'] }}" data-act="start" style="height:28px;padding:0 9px;font-size:11.5px;">Jalankan</button>
                  @endif
                  <button type="button" class="btn-secondary js-camp-del" data-id="{{ $c['id'] }}" data-name="{{ $c['name'] }}" style="height:28px;padding:0 9px;font-size:11.5px;color:#b91c1c;">Hapus</button>
                </div>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <div class="empty-state" id="dm-campaigns-empty" @if(count($campaigns) > 0) hidden @endif>
        <strong>Belum ada campaign DM ditemukan</strong>
        <span>Klik <strong>+ Buat Campaign DM</strong> untuk menjalankan pengiriman DM ke Grup Target pilihan Anda.</span>
      </div>
    </div>

    <div class="table-footer">
      <span id="dm-campaigns-footer-count">{{ count($campaigns) }} dari {{ count($campaigns) }} campaign ditampilkan</span>
      <span class="font-mono">Scheduler: tiap 1 menit</span>
    </div>
  </section>

  <!-- Modal Static: Buat Campaign DM (Pilih Grup Target) -->
  <div class="modal-backdrop" id="dm-create-campaign-modal" role="dialog" aria-modal="true" aria-labelledby="dm-create-modal-title" data-backdrop="static">
    <div class="modal-card dm-modal-static-card" style="max-width:580px;">
      <div class="modal-head">
        <div>
          <h3 id="dm-create-modal-title">Buat Campaign DM Instagram</h3>
          <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Pilih grup target tersimpan, akun Aiograpi, template pesan &amp; batas aman.</p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-create-camp" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:12px;">
        <div class="field-group">
          <label for="dm-camp-name">Nama Campaign</label>
          <input type="text" id="dm-camp-name" class="field-control" placeholder="cth: Promo Konveksi Batch 1" />
        </div>

        <div class="field-group">
          <label for="dm-camp-group">Pilih Grup Target</label>
          <select id="dm-camp-group" class="field-control">
            <option value="">-- Pilih Grup Target --</option>
            @foreach ($targetGroups as $g)
              <option value="{{ $g['id'] }}" {{ (int) ($preselectGroupId ?? 0) === (int) $g['id'] ? 'selected' : '' }}>
                {{ $g['name'] }} ({{ $g['selected_count'] }} akun siap &middot; Keyword: {{ $g['keyword'] ?: '-' }})
              </option>
            @endforeach
          </select>
        </div>

        <div class="field-group">
          <label for="dm-camp-sender">Akun Pengirim DM (Khusus Akun Aiograpi)</label>
          <select id="dm-camp-sender" class="field-control">
            @foreach ($senders as $s)
              <option value="{{ $s->id }}">{{ '@'.($s->username ?: $s->session_name) }} &middot; {{ $s->display_name }} (Aiograpi)</option>
            @endforeach
          </select>
        </div>

        <div class="field-group">
          <div style="display:flex;align-items:center;justify-content:space-between;">
            <label for="dm-camp-template">Template Pesan DM</label>
            <a href="{{ route('templates.index') }}" style="font-size:11.5px;color:var(--primary);text-decoration:none;font-weight:600;">Kelola Template &rarr;</a>
          </div>
          <select id="dm-camp-template" class="field-control">
            <option value="">Tulis Varian Pesan Kustom di Bawah</option>
            @foreach ($templates as $tpl)
              <option value="{{ $tpl->id }}">{{ $tpl->name }} ({{ count((array) $tpl->variants) }} varian)</option>
            @endforeach
          </select>
        </div>

        <div id="dm-camp-custom-wrap">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
            <span style="font-size:12.5px;font-weight:600;color:var(--body);">Varian Teks DM <span style="font-weight:400;color:var(--muted-text);">(rolling otomatis)</span></span>
            <button type="button" class="filter-clear-link" id="btn-camp-add-variant">+ Tambah Varian</button>
          </div>
          <div id="dm-camp-variants-list" style="display:flex;flex-direction:column;gap:6px;">
            <textarea class="field-control dm-camp-variant" style="min-height:62px;padding:8px 10px;" placeholder="Halo Kak @{{nama}}, kami dari Seragam Malang..."></textarea>
            <textarea class="field-control dm-camp-variant" style="min-height:62px;padding:8px 10px;" placeholder="Permisi @{{username}}, cek katalog terbaru kami ya..."></textarea>
          </div>
          <div style="font-size:11px;color:var(--muted-text);margin-top:4px;">Variabel: <code>@{{nama}}</code>, <code>@{{username}}</code>, <code>@{{keyword}}</code></div>
        </div>

        <div style="padding:12px;border-radius:10px;background:var(--surface-subtle);border:1px solid var(--border);display:grid;grid-template-columns:1fr 1fr;gap:8px;">
          <div class="field-group">
            <label for="dm-camp-hourly">Batas DM / Jam</label>
            <input type="number" id="dm-camp-hourly" class="field-control" value="8" min="1" max="40" style="height:34px;" />
          </div>
          <div class="field-group">
            <label for="dm-camp-daily">Batas DM / Hari</label>
            <input type="number" id="dm-camp-daily" class="field-control" value="30" min="1" max="150" style="height:34px;" />
          </div>
          <div class="field-group">
            <label for="dm-camp-delay-min">Jeda Acak Min (detik)</label>
            <input type="number" id="dm-camp-delay-min" class="field-control" value="90" min="15" max="3600" style="height:34px;" />
          </div>
          <div class="field-group">
            <label for="dm-camp-delay-max">Jeda Acak Max (detik)</label>
            <input type="number" id="dm-camp-delay-max" class="field-control" value="240" min="15" max="3600" style="height:34px;" />
          </div>
          <div class="field-group">
            <label for="dm-camp-start-time">Jam Aktif Mulai (WIB)</label>
            <input type="time" id="dm-camp-start-time" class="field-control" value="08:00" style="height:34px;" />
          </div>
          <div class="field-group">
            <label for="dm-camp-end-time">Jam Aktif Selesai (WIB)</label>
            <input type="time" id="dm-camp-end-time" class="field-control" value="21:00" style="height:34px;" />
          </div>
          <label style="grid-column:span 2;display:inline-flex;align-items:center;gap:7px;font-size:12px;cursor:pointer;margin-top:2px;">
            <input type="checkbox" id="dm-camp-skip-dmed" checked style="accent-color:var(--primary);" />
            <span>Otomatis lewati akun yang sudah pernah di-DM sebelumnya</span>
          </label>
        </div>
      </div>
      <div class="modal-foot" style="justify-content:space-between;">
        <button type="button" class="btn-secondary" id="btn-cancel-create-camp">Batal</button>
        <div style="display:flex;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-dm-camp-draft">Simpan Draft</button>
          <button type="button" class="btn-primary" id="btn-dm-camp-start">Mulai Campaign</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const storeUrl = @json(route('api.dm.campaigns.store'));
      const campBase = @json(url('/api/dm-automation/campaigns'));
      const preselectGroupId = @json((int) ($preselectGroupId ?? 0));
      const modal = document.getElementById('dm-create-campaign-modal');
      const modalCard = modal?.querySelector('.modal-card');
      const tplSel = document.getElementById('dm-camp-template');
      const customWrap = document.getElementById('dm-camp-custom-wrap');
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      function openModal() { modal?.classList.add('open'); }
      function closeModal() { modal?.classList.remove('open'); }
      document.getElementById('btn-open-create-campaign')?.addEventListener('click', openModal);
      document.querySelectorAll('.js-open-create-campaign').forEach((b) => b.addEventListener('click', openModal));
      document.getElementById('btn-close-create-camp')?.addEventListener('click', closeModal);
      document.getElementById('btn-cancel-create-camp')?.addEventListener('click', closeModal);
      modal?.addEventListener('click', (e) => {
        if (e.target === modal && modalCard) {
          modalCard.classList.remove('dm-static-nudge');
          void modalCard.offsetWidth;
          modalCard.classList.add('dm-static-nudge');
        }
      });
      if (preselectGroupId > 0) openModal();

      const rows = Array.from(document.querySelectorAll('#dm-campaigns-tbody tr'));
      const tableEl = document.getElementById('dm-campaigns-table');
      const emptyEl = document.getElementById('dm-campaigns-empty');
      const footerEl = document.getElementById('dm-campaigns-footer-count');

      window.TebarDmFilter({
        searchId: 'search-dm-campaigns',
        state: { search: '', status: [] },
        groups: [
          {
            key: 'status',
            title: 'Status Campaign',
            options: [
              { key: 'running', label: 'Berjalan', count: rows.filter((r) => r.dataset.status === 'running').length },
              { key: 'draft', label: 'Draft', count: rows.filter((r) => r.dataset.status === 'draft').length },
              { key: 'paused', label: 'Dijeda', count: rows.filter((r) => r.dataset.status === 'paused').length },
              { key: 'error_paused', label: 'Auto-Pause', count: rows.filter((r) => r.dataset.status === 'error_paused').length },
              { key: 'completed', label: 'Selesai', count: rows.filter((r) => r.dataset.status === 'completed').length },
            ],
          },
        ],
        onChange: (state) => {
          const q = (state.search || '').toLowerCase();
          const st = state.status || [];
          let visible = 0;
          rows.forEach((tr) => {
            const show = (!q || (tr.dataset.search || '').includes(q)) && (st.length === 0 || st.includes(tr.dataset.status));
            tr.style.display = show ? '' : 'none';
            if (show) visible++;
          });
          if (tableEl) tableEl.style.display = visible === 0 ? 'none' : '';
          if (emptyEl) emptyEl.hidden = visible > 0;
          if (footerEl) footerEl.textContent = `${visible} dari ${rows.length} campaign ditampilkan`;
        },
      });

      tplSel?.addEventListener('change', () => {
        if (customWrap) customWrap.style.display = tplSel.value ? 'none' : '';
      });
      document.getElementById('btn-camp-add-variant')?.addEventListener('click', () => {
        const list = document.getElementById('dm-camp-variants-list');
        if (!list) return;
        const ta = document.createElement('textarea');
        ta.className = 'field-control dm-camp-variant';
        ta.style.cssText = 'min-height:62px;padding:8px 10px;';
        ta.placeholder = 'Tulis varian teks pesan DM lainnya...';
        list.appendChild(ta);
      });

      async function submitCampaign(startNow) {
        const name = document.getElementById('dm-camp-name')?.value.trim() || '';
        const groupId = Number(document.getElementById('dm-camp-group')?.value || 0);
        const senderId = Number(document.getElementById('dm-camp-sender')?.value || 0);
        const tplId = tplSel?.value ? Number(tplSel.value) : null;
        const variants = Array.from(document.querySelectorAll('.dm-camp-variant')).map((e) => e.value.trim()).filter(Boolean);

        if (!name || !groupId || !senderId) {
          return Swal.fire({ icon: 'warning', title: 'Lengkapi Form', text: 'Nama campaign, Grup Target, dan Akun Aiograpi pengirim wajib diisi.', buttonsStyling: false, customClass: swalClass });
        }
        if (!tplId && variants.length === 0) {
          return Swal.fire({ icon: 'warning', title: 'Isi Pesan DM', text: 'Pilih template atau tulis minimal 1 varian pesan DM.', buttonsStyling: false, customClass: swalClass });
        }

        const payload = {
          name,
          target_group_id: groupId,
          sender_connection_id: senderId,
          wa_template_id: tplId,
          message_variants: tplId ? [] : variants,
          hourly_limit: Number(document.getElementById('dm-camp-hourly')?.value || 8),
          daily_limit: Number(document.getElementById('dm-camp-daily')?.value || 30),
          delay_min_seconds: Number(document.getElementById('dm-camp-delay-min')?.value || 90),
          delay_max_seconds: Number(document.getElementById('dm-camp-delay-max')?.value || 240),
          active_hours_start: document.getElementById('dm-camp-start-time')?.value || '08:00',
          active_hours_end: document.getElementById('dm-camp-end-time')?.value || '21:00',
          skip_already_dmed: Boolean(document.getElementById('dm-camp-skip-dmed')?.checked),
          start_now: startNow,
        };

        try {
          const r = await fetch(storeUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) throw new Error(d.message || 'Gagal menyimpan campaign.');
          window.location.href = d.detail_url || window.location.href;
        } catch (err) {
          Swal.fire({ icon: 'error', title: 'Gagal', text: err.message, buttonsStyling: false, customClass: swalClass });
        }
      }

      document.getElementById('btn-dm-camp-draft')?.addEventListener('click', () => submitCampaign(false));
      document.getElementById('btn-dm-camp-start')?.addEventListener('click', () => submitCampaign(true));

      document.querySelectorAll('.js-camp-act').forEach((btn) => {
        btn.addEventListener('click', async () => {
          btn.disabled = true;
          const r = await fetch(`${campBase}/${btn.dataset.id}/status`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ action: btn.dataset.act }),
          });
          if (r.ok) {
            window.location.reload();
          } else {
            const d = await r.json().catch(() => ({}));
            Swal.fire({ icon: 'error', title: 'Gagal', text: d.message || 'Gagal memperbarui status.', buttonsStyling: false, customClass: swalClass });
            btn.disabled = false;
          }
        });
      });

      document.querySelectorAll('.js-camp-del').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const c = await Swal.fire({
            icon: 'warning',
            title: 'Hapus Campaign?',
            text: `Campaign "${btn.dataset.name}" dan riwayat targetnya akan dihapus permanen.`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (!c.isConfirmed) return;
          const r = await fetch(`${campBase}/${btn.dataset.id}`, {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          });
          if (r.ok) window.location.reload();
        });
      });
    })();
  </script>
@endsection
