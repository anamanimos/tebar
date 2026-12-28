@extends('layouts.app')

@section('title', 'Detail Campaign DM — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('dm.index') }}">DM Instagram</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">{{ $detail['campaign']['name'] }}</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:18px;font-weight:700;color:var(--foreground);">{{ $detail['campaign']['name'] }}</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Progress Campaign DM</p>
    </div>
    <a href="{{ route('dm.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">Kembali</a>
  </header>
@endsection

@section('content')
  @php
    $c = $detail['campaign'];
  @endphp

  @include('dm._nav', ['subtitle' => 'Pantau progress real-time, kuota per jam, serta status pengiriman tiap target pada campaign ini.'])

  <div class="card" style="padding:14px 18px;margin-bottom:14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
    <div>
      <a href="{{ route('dm.index') }}" style="font-size:12px;font-weight:600;color:var(--primary);text-decoration:none;">&larr; Kembali ke Daftar Campaign</a>
      <div style="display:flex;align-items:center;gap:10px;margin-top:4px;flex-wrap:wrap;">
        <h2 style="margin:0;font-size:18px;font-weight:800;color:var(--heading);">{{ $c['name'] }}</h2>
        <span id="camp-status-badge">
          @if ($c['status'] === 'running')
            <span class="badge-status connected"><span class="dot"></span><span>Berjalan</span></span>
          @elseif ($c['status'] === 'completed')
            <span class="badge-status connected"><span class="dot"></span><span>Selesai</span></span>
          @elseif ($c['status'] === 'error_paused')
            <span class="badge-status offline"><span class="dot"></span><span>Auto-Pause</span></span>
          @else
            <span class="badge-type">{{ $c['status'] === 'paused' ? 'Dijeda' : 'Draft' }}</span>
          @endif
        </span>
      </div>
      <div style="font-size:12px;color:var(--muted-text);margin-top:3px;">
        Pengirim (Aiograpi): <strong class="font-mono">{{ $c['sender_label'] }}</strong>
        @if (!empty($c['target_group_name']))
          &middot; Grup Target: <a href="{{ $c['target_group_url'] }}" style="color:var(--primary);font-weight:600;text-decoration:none;">{{ $c['target_group_name'] }}</a>
        @endif
        &middot; Template: <strong>{{ $c['template_name'] }}</strong>
      </div>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      @if ($c['status'] === 'running')
        <button type="button" class="btn-secondary js-detail-act" data-act="pause" style="height:34px;padding:0 12px;font-size:12.5px;">Jeda Campaign</button>
      @elseif ($c['status'] !== 'completed')
        <button type="button" class="btn-primary js-detail-act" data-act="start" style="height:34px;padding:0 14px;font-size:12.5px;">Jalankan Campaign</button>
      @endif
      @if ($c['status'] !== 'completed')
        <button type="button" class="btn-secondary js-detail-act" data-act="run_now" style="height:34px;padding:0 12px;font-size:12.5px;">Kirim 1 Sekarang</button>
      @endif
      <button type="button" class="btn-secondary" id="btn-detail-delete" style="height:34px;padding:0 12px;font-size:12.5px;color:#b91c1c;">Hapus</button>
    </div>
  </div>

  @php
    $pauseText = (string) ($c['pause_reason'] ?? '');
    $showRecoveryChecklist = (bool) preg_match('/AccountSuspended|challenge_required|ChallengeRequired|checkpoint|LoginRequired|suspended/i', $pauseText);
  @endphp
  <div id="camp-pause-banner" class="api-notice" style="display:{{ !empty($c['pause_reason']) ? 'flex' : 'none' }};flex-direction:column;align-items:stretch;gap:8px;margin-bottom:14px;background:var(--warning-bg);border-color:#fde68a;color:var(--warning-text);">
    <div class="api-notice-left">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <span><strong>Info / Alasan Jeda:</strong> <span id="camp-pause-text">{{ $c['pause_reason'] }}</span></span>
    </div>
    <div id="camp-recovery-guide" style="display:{{ $showRecoveryChecklist ? 'block' : 'none' }};padding:10px 12px;border-radius:8px;background:rgba(255,255,255,0.68);border:1px solid #fcd34d;font-size:12px;line-height:1.55;color:#78350f;">
      <strong>Langkah Pemulihan &amp; Pencegahan Blokir Permanen:</strong>
      <ol style="margin:4px 0 0 18px;padding:0;">
        <li><strong>Hentikan login / DM otomatis:</strong> Sistem sudah mengkarantina akun pengirim selama 24 jam agar tidak diblokir permanen.</li>
        <li><strong>Pulihkan manual:</strong> Login di aplikasi resmi Instagram di HP (IP normal / seluler) untuk klik <em>"Ini Saya"</em> atau selesaikan OTP/captcha.</li>
        <li><strong>Aktifkan 2FA (TOTP) &amp; Proxy:</strong> Aktifkan Authenticator di Instagram, lalu pasang <strong>1 Proxy Residential/Mobile khusus</strong> di <a href="{{ route('akun.index') }}" style="color:#92400e;text-decoration:underline;font-weight:700;">halaman Akun</a> &rarr; <em>Atur Proxy</em>.</li>
        <li><strong>Pakai ulang sesi (tanpa password):</strong> Hubungkan ulang lewat <em>Session ID</em> atau <em>Import Session JSON</em> terbaru.</li>
      </ol>
    </div>
  </div>

  <!-- Progress Card + KPIs -->
  <div class="card" style="padding:16px 18px;margin-bottom:14px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:8px;flex-wrap:wrap;">
      <strong style="font-size:13.5px;color:var(--heading);">Progress Pengiriman</strong>
      <span style="font-size:13px;font-weight:700;color:var(--primary);">
        <span id="camp-progress-pct">{{ $c['progress_pct'] }}%</span>
        (<span id="camp-processed-count">{{ $c['processed_count'] }}</span> / <span id="camp-selected-count">{{ $c['selected_count'] }}</span> diproses)
      </span>
    </div>
    <div class="dm-progress-track" style="height:9px;margin-bottom:12px;">
      <div id="camp-progress-bar" class="dm-progress-fill {{ $c['status'] === 'completed' ? 'is-done' : '' }}" style="width:{{ $c['progress_pct'] }}%;"></div>
    </div>
    <div style="display:flex;justify-content:space-between;gap:12px;font-size:12px;color:var(--muted-text);flex-wrap:wrap;">
      <span>Batas aman: <strong>{{ $c['hourly_limit'] }}/jam</strong> &middot; <strong>{{ $c['daily_limit'] }}/hari</strong> &middot; Jeda acak <strong>{{ $c['delay_min_seconds'] }}&ndash;{{ $c['delay_max_seconds'] }} dtk</strong> @if(!empty($c['follow_before_dm'])) &middot; <span class="badge-type">Follow dulu ({{ $c['follow_delay_seconds'] ?? 5 }} dtk)</span> @endif</span>
      <span>Jadwal kirim berikutnya: <strong id="camp-next-run">{{ $c['next_run_wib'] ?: '—' }}</strong></span>
    </div>
  </div>

  <div class="dm-stats-grid">
    <div class="card dm-stat-card is-accent">
      <span class="dm-stat-label">Terkirim</span>
      <strong class="dm-stat-val" id="camp-sent-count">{{ $c['sent_count'] }}</strong>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Antrean</span>
      <strong class="dm-stat-val" id="camp-queued-count">{{ $c['queued_count'] }}</strong>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Dilewati</span>
      <strong class="dm-stat-val" id="camp-skipped-count">{{ $c['skipped_count'] }}</strong>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Gagal</span>
      <strong class="dm-stat-val" style="color:#b91c1c;" id="camp-failed-count">{{ $c['failed_count'] }}</strong>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Kuota Pengirim</span>
      <strong class="dm-stat-val"><span id="camp-rate-hour">{{ $c['sent_last_hour'] }}</span>/{{ $c['hourly_limit'] }} <span style="font-size:12px;font-weight:500;color:var(--muted-text);">jam ini</span></strong>
      <span class="dm-stat-sub">Hari ini: <strong id="camp-rate-day">{{ $c['sent_today'] }}</strong>/{{ $c['daily_limit'] }}</span>
    </div>
  </div>

  @include('partials.filter-toolbar', [
    'searchId' => 'camp-target-search',
    'searchPlaceholder' => 'Cari username target atau isi pesan DM...',
    'modalTitle' => 'Filter Target Campaign',
  ])

  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="camp-targets-table">
        <thead>
          <tr>
            <th>Target Instagram</th>
            <th>Pesan DM (Varian Terkirim)</th>
            <th>Status &amp; Waktu</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody id="camp-targets-tbody"></tbody>
      </table>
      <div class="empty-state" id="camp-targets-empty" hidden>
        <strong>Tidak ada target pada filter ini</strong>
        <span>Ubah filter status atau kata kunci pencarian di atas untuk melihat daftar target.</span>
      </div>
    </div>

    <div class="table-footer">
      <span id="camp-targets-footer-count">0 target ditampilkan</span>
      <button type="button" class="filter-clear-link" id="btn-camp-refresh">Muat Ulang Data</button>
    </div>
  </section>

  <!-- Modal Static: Kirim DM Manual / Tandai Terkirim Manual -->
  <div class="modal-backdrop" id="camp-manual-dm-modal" role="dialog" aria-modal="true" aria-labelledby="manual-dm-modal-title" data-backdrop="static">
    <div class="modal-card" style="max-width:520px;width:100%;">
      <div class="modal-head">
        <div>
          <h3 id="manual-dm-modal-title">Kirim DM Manual</h3>
          <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);" id="manual-dm-modal-sub">Target: @username</p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-manual-dm-modal" aria-label="Tutup">&times;</button>
      </div>
      <div class="modal-body" style="gap:12px;">
        <input type="hidden" id="manual-dm-target-id" value="" />
        <input type="hidden" id="manual-dm-mode" value="send" />

        <div class="field-group">
          <label for="manual-dm-message" id="manual-dm-message-label">Isi Pesan DM</label>
          <textarea id="manual-dm-message" class="field-control" style="min-height:110px;padding:10px 12px;resize:vertical;" placeholder="Tulis pesan DM untuk target ini..."></textarea>
          <span style="font-size:11.5px;color:var(--muted-text);" id="manual-dm-message-hint">Kosongkan bila ingin memakai rolling varian otomatis campaign, atau edit sesuai kebutuhan.</span>
        </div>

        <label style="display:inline-flex;align-items:center;gap:8px;font-size:12.5px;color:var(--body);cursor:pointer;">
          <input type="checkbox" id="manual-dm-follow" style="width:16px;height:16px;accent-color:var(--primary);" />
          <span id="manual-dm-follow-label">Follow target terlebih dahulu sebelum mengirim DM</span>
        </label>
      </div>
      <div class="modal-foot" style="justify-content:space-between;">
        <button type="button" class="btn-secondary" id="btn-cancel-manual-dm-modal">Batal</button>
        <button type="button" class="btn-primary" id="btn-submit-manual-dm">Kirim DM Sekarang</button>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const jsonUrl = @json(route('api.dm.campaigns.show', $c['id']));
      const statusUrl = @json(route('api.dm.campaigns.status', $c['id']));
      const deleteUrl = @json(route('api.dm.campaigns.destroy', $c['id']));
      const targetsApiBase = @json(url('/api/dm-automation/campaigns/'.$c['id'].'/targets'));
      const optoutUrl = @json(route('api.dm.optout'));
      const indexUrl = @json(route('dm.index'));
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      let currentDetail = @json($detail);
      const filterState = { search: '', status: [] };

      function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      function renderDetail(d) {
        const c = d.campaign || {};
        document.getElementById('camp-progress-pct').textContent = (c.progress_pct ?? 0) + '%';
        document.getElementById('camp-processed-count').textContent = c.processed_count ?? 0;
        document.getElementById('camp-selected-count').textContent = c.selected_count ?? 0;
        document.getElementById('camp-progress-bar').style.width = (c.progress_pct ?? 0) + '%';
        document.getElementById('camp-next-run').textContent = c.next_run_wib || '—';
        document.getElementById('camp-sent-count').textContent = c.sent_count ?? 0;
        document.getElementById('camp-queued-count').textContent = c.queued_count ?? 0;
        document.getElementById('camp-skipped-count').textContent = c.skipped_count ?? 0;
        document.getElementById('camp-failed-count').textContent = c.failed_count ?? 0;
        document.getElementById('camp-rate-hour').textContent = c.sent_last_hour ?? 0;
        document.getElementById('camp-rate-day').textContent = c.sent_today ?? 0;

        const banner = document.getElementById('camp-pause-banner');
        const pauseTxt = document.getElementById('camp-pause-text');
        const guideEl = document.getElementById('camp-recovery-guide');
        if (banner && pauseTxt) {
          banner.style.display = c.pause_reason ? 'flex' : 'none';
          pauseTxt.textContent = c.pause_reason || '';
          if (guideEl) {
            guideEl.style.display = /AccountSuspended|challenge_required|ChallengeRequired|checkpoint|LoginRequired|suspended/i.test(c.pause_reason || '') ? 'block' : 'none';
          }
        }

        const q = (filterState.search || '').toLowerCase();
        const st = filterState.status || [];
        const allRows = d.targets || [];
        const rows = allRows.filter((t) => {
          const matchSt = st.length === 0 || st.includes(t.status);
          const matchQ = !q || `${t.username} ${t.full_name || ''} ${t.rendered_message || ''}`.toLowerCase().includes(q);
          return matchSt && matchQ;
        });

        const tableEl = document.getElementById('camp-targets-table');
        const emptyEl = document.getElementById('camp-targets-empty');
        const footerEl = document.getElementById('camp-targets-footer-count');
        const tbody = document.getElementById('camp-targets-tbody');

        if (tableEl) tableEl.style.display = rows.length === 0 ? 'none' : '';
        if (emptyEl) emptyEl.hidden = rows.length > 0;
        if (footerEl) footerEl.textContent = `${rows.length} dari ${allRows.length} target ditampilkan`;
        if (!tbody) return;

        tbody.innerHTML = rows.map((t) => {
          const badge = t.status === 'sent'
            ? '<span class="badge-status connected"><span class="dot"></span><span>Terkirim</span></span>'
            : t.status === 'failed'
              ? '<span class="badge-status offline"><span class="dot"></span><span>Gagal</span></span>'
              : t.status === 'skipped'
                ? '<span class="badge-type">Dilewati</span>'
                : '<span class="badge-type" style="background:var(--surface-blue-tint);color:var(--primary);">Antre</span>';

          return `
            <tr>
              <td>
                <div style="font-weight:700;color:var(--heading);">@${esc(t.username)}</div>
                <div style="font-size:11.5px;color:var(--muted-text);">${esc(t.full_name || '')}</div>
              </td>
              <td style="max-width:340px;">
                <div style="font-size:12px;color:var(--body);white-space:normal;">${esc(t.rendered_message || 'Menunggu giliran kirim...')}</div>
                ${t.error_message ? `<div style="font-size:11px;color:#b91c1c;margin-top:2px;">${esc(t.error_message)}</div>` : ''}
              </td>
              <td>
                ${badge}
                ${t.follow_status === 'followed' ? `<span class="badge-type" style="margin-left:4px;">Followed</span>` : ''}
                ${t.sent_at_wib ? `<div style="font-size:11px;color:var(--muted-text);margin-top:3px;">${esc(t.sent_at_wib)}</div>` : ''}
              </td>
              <td style="text-align:right;white-space:nowrap;">
                <div style="display:inline-flex;gap:5px;flex-wrap:wrap;justify-content:flex-end;">
                  ${t.status !== 'sent' ? `
                    <button type="button" class="btn-primary js-manual-send-btn" data-id="${esc(t.id)}" style="height:28px;padding:0 10px;font-size:11px;">Kirim DM</button>
                    <button type="button" class="btn-secondary js-manual-mark-btn" data-id="${esc(t.id)}" style="height:28px;padding:0 9px;font-size:11px;">Tandai Terkirim</button>
                  ` : ''}
                  <button type="button" class="btn-secondary js-optout-btn" data-ig="${esc(t.ig_user_id)}" data-user="${esc(t.username)}" style="height:28px;padding:0 9px;font-size:11px;">Jangan DM Lagi</button>
                </div>
              </td>
            </tr>
          `;
        }).join('');
      }

      window.TebarDmFilter({
        searchId: 'camp-target-search',
        state: filterState,
        getGroups: () => {
          const all = currentDetail?.targets || [];
          return [
            {
              key: 'status',
              title: 'Status Target',
              options: [
                { key: 'sent', label: 'Terkirim', count: all.filter((t) => t.status === 'sent').length },
                { key: 'queued', label: 'Antre', count: all.filter((t) => t.status === 'queued').length },
                { key: 'pending', label: 'Pending', count: all.filter((t) => t.status === 'pending').length },
                { key: 'skipped', label: 'Dilewati', count: all.filter((t) => t.status === 'skipped').length },
                { key: 'failed', label: 'Gagal', count: all.filter((t) => t.status === 'failed').length },
              ],
            },
          ];
        },
        onChange: () => renderDetail(currentDetail),
      });

      async function refreshDetail() {
        const r = await fetch(jsonUrl, { headers: { Accept: 'application/json' } });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok) {
          currentDetail = d;
          renderDetail(d);
        }
      }

      document.getElementById('btn-camp-refresh')?.addEventListener('click', refreshDetail);

      document.querySelectorAll('.js-detail-act').forEach((btn) => {
        btn.addEventListener('click', async () => {
          btn.disabled = true;
          const r = await fetch(statusUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ action: btn.dataset.act }),
          });
          const d = await r.json().catch(() => ({}));
          if (btn.dataset.act === 'run_now') {
            await Swal.fire({ icon: r.ok && d.ok ? 'success' : 'error', title: 'Eksekusi 1 Langkah', text: d.message || 'Selesai.', buttonsStyling: false, customClass: swalClass });
            window.location.reload();
          } else if (r.ok && d.ok) {
            window.location.reload();
          } else {
            await Swal.fire({ icon: 'error', title: 'Gagal', text: d.message || 'Gagal memperbarui campaign.', buttonsStyling: false, customClass: swalClass });
            btn.disabled = false;
          }
        });
      });

      document.getElementById('btn-detail-delete')?.addEventListener('click', async () => {
        const c = await Swal.fire({
          icon: 'warning',
          title: 'Hapus Campaign Ini?',
          text: 'Campaign beserta daftar targetnya akan dihapus permanen.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Hapus',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!c.isConfirmed) return;
        const r = await fetch(deleteUrl, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
        if (r.ok) window.location.href = indexUrl;
      });

      document.addEventListener('click', async (e) => {
        const opt = e.target.closest('.js-optout-btn');
        if (!opt) return;
        const c = await Swal.fire({
          icon: 'warning',
          title: 'Tandai Jangan DM Lagi?',
          text: `Masukkan @${opt.dataset.user} ke daftar abaikan workspace?`,
          showCancelButton: true,
          confirmButtonText: 'Ya, Tandai',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!c.isConfirmed) return;
        const r = await fetch(optoutUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ ig_user_id: opt.dataset.ig, username: opt.dataset.user }),
        });
        if (r.ok) {
          Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Ditambahkan ke daftar abaikan', showConfirmButton: false, timer: 2000, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' } });
          refreshDetail();
        }
      });

      // Manual Send & Manual Mark Sent Modal Controller
      const manualModal = document.getElementById('camp-manual-dm-modal');
      const manualModalCard = manualModal?.querySelector('.modal-card');
      const manualTargetIdEl = document.getElementById('manual-dm-target-id');
      const manualModeEl = document.getElementById('manual-dm-mode');
      const manualMsgEl = document.getElementById('manual-dm-message');
      const manualFollowEl = document.getElementById('manual-dm-follow');
      const manualSubmitBtn = document.getElementById('btn-submit-manual-dm');

      function openManualModal(targetId, mode) {
        const target = (currentDetail?.targets || []).find((x) => Number(x.id) === Number(targetId));
        if (!target || !manualModal) return;

        manualTargetIdEl.value = String(target.id);
        manualModeEl.value = mode;
        document.getElementById('manual-dm-modal-sub').textContent = `Target: @${target.username}${target.full_name ? ' (' + target.full_name + ')' : ''}`;

        if (mode === 'send') {
          document.getElementById('manual-dm-modal-title').textContent = 'Kirim DM Manual via Aiograpi';
          document.getElementById('manual-dm-message-label').textContent = 'Isi Pesan DM';
          document.getElementById('manual-dm-message-hint').textContent = 'Pesan otomatis mengambil draf varian campaign, silakan ubah jika perlu sebelum dikirim.';
          manualMsgEl.value = target.suggested_message || target.rendered_message || '';
          manualMsgEl.placeholder = 'Tulis pesan DM untuk dikirim...';
          manualFollowEl.checked = Boolean(currentDetail?.campaign?.follow_before_dm);
          document.getElementById('manual-dm-follow-label').textContent = 'Follow akun target terlebih dahulu sebelum mengirim DM';
          manualSubmitBtn.textContent = 'Kirim DM Sekarang';
        } else {
          document.getElementById('manual-dm-modal-title').textContent = 'Tandai DM Terkirim Manual';
          document.getElementById('manual-dm-message-label').textContent = 'Catatan / Pesan yang Sudah Dikirim (Opsional)';
          document.getElementById('manual-dm-message-hint').textContent = 'Target akan langsung ditandai Terkirim sehingga tidak ikut antrean otomatis campaign.';
          manualMsgEl.value = target.suggested_message || target.rendered_message || '';
          manualMsgEl.placeholder = 'Contoh: Sudah DM manual lewat HP / app Instagram...';
          manualFollowEl.checked = false;
          document.getElementById('manual-dm-follow-label').textContent = 'Tandai juga akun ini sudah di-follow secara manual';
          manualSubmitBtn.textContent = 'Tandai Sudah Terkirim';
        }

        manualModal.classList.add('open');
        setTimeout(() => manualMsgEl?.focus(), 50);
      }

      function closeManualModal() { manualModal?.classList.remove('open'); }
      document.getElementById('btn-close-manual-dm-modal')?.addEventListener('click', closeManualModal);
      document.getElementById('btn-cancel-manual-dm-modal')?.addEventListener('click', closeManualModal);
      manualModal?.addEventListener('click', (e) => {
        if (e.target === manualModal && manualModalCard) {
          manualModalCard.classList.remove('dm-static-nudge');
          void manualModalCard.offsetWidth;
          manualModalCard.classList.add('dm-static-nudge');
        }
      });

      document.addEventListener('click', (e) => {
        const sendBtn = e.target.closest('.js-manual-send-btn');
        if (sendBtn) {
          openManualModal(sendBtn.dataset.id, 'send');
          return;
        }
        const markBtn = e.target.closest('.js-manual-mark-btn');
        if (markBtn) {
          openManualModal(markBtn.dataset.id, 'mark_sent');
        }
      });

      manualSubmitBtn?.addEventListener('click', async () => {
        const tid = Number(manualTargetIdEl?.value || 0);
        const mode = manualModeEl?.value || 'send';
        const message = manualMsgEl?.value.trim() || '';
        const followFlag = Boolean(manualFollowEl?.checked);
        if (!tid) return;

        manualSubmitBtn.disabled = true;
        manualSubmitBtn.textContent = mode === 'send' ? 'Mengirim DM...' : 'Menyimpan...';

        const endpoint = mode === 'send'
          ? `${targetsApiBase}/${tid}/send`
          : `${targetsApiBase}/${tid}/mark-sent`;
        const payload = mode === 'send'
          ? { message, follow_before_dm: followFlag }
          : { message, mark_followed: followFlag };

        try {
          const r = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
          });
          const d = await r.json().catch(() => ({}));
          if (d.detail) {
            currentDetail = d.detail;
            renderDetail(currentDetail);
          }
          if (!r.ok || !d.ok) {
            throw new Error(d.message || 'Gagal memproses target.');
          }
          closeManualModal();
          Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: d.message || 'Berhasil diproses', showConfirmButton: false, timer: 2500, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' } });
          if ((currentDetail?.campaign?.status || '') === 'completed') {
            setTimeout(() => window.location.reload(), 600);
          }
        } catch (err) {
          Swal.fire({ icon: 'error', title: mode === 'send' ? 'Gagal Mengirim DM' : 'Gagal Menandai Target', text: err.message, buttonsStyling: false, customClass: swalClass });
        } finally {
          manualSubmitBtn.disabled = false;
          manualSubmitBtn.textContent = mode === 'send' ? 'Kirim DM Sekarang' : 'Tandai Sudah Terkirim';
        }
      });

      renderDetail(currentDetail);
      if ((currentDetail?.campaign?.status || '') === 'running') {
        setInterval(refreshDetail, 10000);
      }
    })();
  </script>
@endsection
