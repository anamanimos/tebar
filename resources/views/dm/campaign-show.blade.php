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

  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;flex-wrap:wrap;">
    <div>
      <a href="{{ route('dm.index') }}" style="font-size:12.5px;color:var(--muted-text);text-decoration:none;">&larr; Kembali ke Daftar Campaign</a>
      <div style="display:flex;align-items:center;gap:10px;margin-top:4px;flex-wrap:wrap;">
        <h2 style="margin:0;font-size:20px;font-weight:800;color:var(--heading);">{{ $c['name'] }}</h2>
        <span id="camp-status-badge">
          @if ($c['status'] === 'running')
            <span class="badge-status connected"><span class="dot"></span><span>Berjalan</span></span>
          @elseif ($c['status'] === 'completed')
            <span class="badge-type" style="background:#ecfdf5;color:#047857;">Selesai</span>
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
        <button type="button" class="btn-secondary js-detail-act" data-act="pause" style="height:34px;padding:0 12px;">Jeda Campaign</button>
      @elseif ($c['status'] !== 'completed')
        <button type="button" class="btn-primary js-detail-act" data-act="start" style="height:34px;padding:0 14px;">Jalankan Campaign</button>
      @endif
      @if ($c['status'] !== 'completed')
        <button type="button" class="btn-secondary js-detail-act" data-act="run_now" style="height:34px;padding:0 12px;">Kirim 1 Sekarang</button>
      @endif
      <button type="button" class="btn-secondary" id="btn-detail-delete" style="height:34px;padding:0 12px;color:#b91c1c;">Hapus</button>
    </div>
  </div>

  <div id="camp-pause-banner" style="display:{{ !empty($c['pause_reason']) ? 'block' : 'none' }};padding:10px 14px;border-radius:10px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:12.5px;margin-bottom:14px;">
    <strong>Info / Alasan Jeda:</strong> <span id="camp-pause-text">{{ $c['pause_reason'] }}</span>
  </div>

  <!-- Progress Card + KPIs -->
  <div class="card" style="padding:16px 18px;margin-bottom:14px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:8px;flex-wrap:wrap;">
      <strong style="font-size:13.5px;color:var(--heading);">Progress Pengiriman</strong>
      <span style="font-size:13px;font-weight:700;color:#047857;">
        <span id="camp-progress-pct">{{ $c['progress_pct'] }}%</span>
        (<span id="camp-processed-count">{{ $c['processed_count'] }}</span> / <span id="camp-selected-count">{{ $c['selected_count'] }}</span> diproses)
      </span>
    </div>
    <div style="height:9px;border-radius:999px;background:#e2e8f0;overflow:hidden;margin-bottom:12px;">
      <div id="camp-progress-bar" style="height:100%;background:#047857;width:{{ $c['progress_pct'] }}%;transition:width 0.3s ease;"></div>
    </div>
    <div style="display:flex;justify-content:space-between;gap:12px;font-size:12px;color:var(--muted-text);flex-wrap:wrap;">
      <span>Batas aman: <strong>{{ $c['hourly_limit'] }}/jam</strong> &middot; <strong>{{ $c['daily_limit'] }}/hari</strong> &middot; Jeda acak <strong>{{ $c['delay_min_seconds'] }}–{{ $c['delay_max_seconds'] }} dtk</strong></span>
      <span>Jadwal kirim berikutnya: <strong id="camp-next-run">{{ $c['next_run_wib'] ?: '—' }}</strong></span>
    </div>
  </div>

  <div class="dm-stats-grid" style="margin-bottom:14px;">
    <div class="card dm-stat-card is-emerald">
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

  <!-- Filter & Targets Table -->
  <div class="card" style="padding:12px 14px;margin-bottom:12px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
    <input type="text" id="camp-target-search" class="field-control" style="flex:1;min-width:190px;height:34px;font-size:12.5px;" placeholder="Cari username atau isi pesan..." />
    <select id="camp-target-status" class="field-control" style="width:150px;height:34px;font-size:12.5px;">
      <option value="all">Semua Status</option>
      <option value="sent">Terkirim</option>
      <option value="queued">Antre</option>
      <option value="pending">Pending</option>
      <option value="skipped">Dilewati</option>
      <option value="failed">Gagal</option>
    </select>
    <button type="button" class="btn-secondary" id="btn-camp-refresh" style="height:34px;padding:0 12px;font-size:12.5px;">Muat Ulang</button>
  </div>

  <section class="card" style="overflow:hidden;">
    <div class="table-wrap">
      <table class="hidro-table">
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
    </div>
  </section>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const jsonUrl = @json(route('api.dm.campaigns.show', $c['id']));
      const statusUrl = @json(route('api.dm.campaigns.status', $c['id']));
      const deleteUrl = @json(route('api.dm.campaigns.destroy', $c['id']));
      const optoutUrl = @json(route('api.dm.optout'));
      const indexUrl = @json(route('dm.index'));
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      let currentDetail = @json($detail);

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
        if (banner && pauseTxt) {
          banner.style.display = c.pause_reason ? 'block' : 'none';
          pauseTxt.textContent = c.pause_reason || '';
        }

        const tbody = document.getElementById('camp-targets-tbody');
        const rows = d.targets || [];
        if (!tbody) return;
        tbody.innerHTML = rows.length === 0
          ? '<tr><td colspan="4" style="text-align:center;padding:28px;color:var(--muted-text);">Belum ada target pada filter ini.</td></tr>'
          : rows.map((t) => {
              const badge = t.status === 'sent'
                ? '<span class="badge-status connected"><span class="dot"></span><span>Terkirim</span></span>'
                : t.status === 'failed'
                  ? '<span class="badge-status offline"><span class="dot"></span><span>Gagal</span></span>'
                  : t.status === 'skipped'
                    ? '<span class="badge-type">Dilewati</span>'
                    : '<span class="badge-type" style="background:#eff6ff;color:#1d4ed8;">Antre</span>';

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
                    ${t.sent_at_wib ? `<div style="font-size:11px;color:var(--muted-text);margin-top:3px;">${esc(t.sent_at_wib)}</div>` : ''}
                  </td>
                  <td style="text-align:right;">
                    <button type="button" class="btn-secondary js-optout-btn" data-ig="${esc(t.ig_user_id)}" data-user="${esc(t.username)}" style="height:28px;padding:0 9px;font-size:11px;">Jangan DM Lagi</button>
                  </td>
                </tr>
              `;
            }).join('');
      }

      async function refreshDetail() {
        const qs = new URLSearchParams({
          status: document.getElementById('camp-target-status')?.value || 'all',
          q: document.getElementById('camp-target-search')?.value.trim() || '',
        });
        const r = await fetch(`${jsonUrl}?${qs.toString()}`, { headers: { Accept: 'application/json' } });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok) {
          currentDetail = d;
          renderDetail(d);
        }
      }

      document.getElementById('btn-camp-refresh')?.addEventListener('click', refreshDetail);
      document.getElementById('camp-target-status')?.addEventListener('change', refreshDetail);
      document.getElementById('camp-target-search')?.addEventListener('input', () => {
        clearTimeout(window.__campSearchTimer);
        window.__campSearchTimer = setTimeout(refreshDetail, 300);
      });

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

      renderDetail(currentDetail);
      if (currentDetail?.campaign?.status === 'running') {
        setInterval(refreshDetail, 10000);
      }
    })();
  </script>
@endsection
