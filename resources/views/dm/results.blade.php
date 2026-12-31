@extends('layouts.app')

@section('title', 'Statistik & Data Hasil DM — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('dm.index') }}">DM Instagram</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Statistik &amp; Data Hasil</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;color:var(--foreground);">Hasil DM</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Statistik &amp; riwayat DM</p>
    </div>
    <a href="{{ route('dm.export') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">CSV</a>
  </header>
@endsection

@section('content')
  @php
    $summary = $statsData['summary'] ?? [];
    $campaigns = $statsData['campaigns'] ?? [];
  @endphp

  @include('dm._nav', ['subtitle' => 'Statistik pengiriman DM Instagram dan data lengkap seluruh target yang pernah diproses.'])

  <div class="dm-stats-grid">
    <div class="card dm-stat-card is-accent">
      <span class="dm-stat-label">DM Terkirim Total</span>
      <strong class="dm-stat-val" id="res-stat-sent">{{ $summary['total_sent'] ?? 0 }}</strong>
      <span class="dm-stat-sub">Success rate: <strong id="res-stat-rate">{{ $summary['success_rate'] ?? 0 }}%</strong></span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Hari Ini / 1 Jam</span>
      <strong class="dm-stat-val"><span id="res-stat-today">{{ $summary['sent_today'] ?? 0 }}</span> <span style="font-size:13px;font-weight:500;color:var(--muted-text);">/ <span id="res-stat-hour">{{ $summary['sent_last_hour'] ?? 0 }}</span> jam ini</span></strong>
      <span class="dm-stat-sub">Akun Aiograpi aktif: {{ $senders->count() }}</span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Dalam Antrean</span>
      <strong class="dm-stat-val" id="res-stat-queued">{{ $summary['queued'] ?? 0 }}</strong>
      <span class="dm-stat-sub">Campaign berjalan: <strong id="res-stat-running">{{ $summary['running_campaigns'] ?? 0 }}</strong></span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Dilewati / Gagal</span>
      <strong class="dm-stat-val"><span id="res-stat-skipped">{{ $summary['skipped'] ?? 0 }}</span> <span style="font-size:13px;color:#b91c1c;">/ <span id="res-stat-failed">{{ $summary['failed'] ?? 0 }}</span> gagal</span></strong>
      <span class="dm-stat-sub">Daftar abaikan: <strong id="res-stat-optouts">{{ $summary['optouts'] ?? 0 }}</strong></span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Total Campaign</span>
      <strong class="dm-stat-val" id="res-stat-campaigns">{{ $summary['total_campaigns'] ?? 0 }}</strong>
      <span class="dm-stat-sub">Tercatat di workspace ini</span>
    </div>
  </div>

  @include('partials.filter-toolbar', [
    'searchId' => 'dm-res-search',
    'searchPlaceholder' => 'Cari username target, campaign, atau isi pesan...',
    'modalTitle' => 'Filter Data Hasil DM',
  ])

  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="dm-results-table">
        <thead>
          <tr>
            <th>Target Instagram</th>
            <th>Pesan Terkirim</th>
            <th>Pengirim (Aiograpi)</th>
            <th>Campaign</th>
            <th>Waktu / Status</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody id="dm-results-tbody"></tbody>
      </table>
      <div class="empty-state" id="dm-results-empty" hidden>
        <strong>Belum ada data hasil DM pada filter ini</strong>
        <span>Ubah kriteria filter atau pencarian di atas untuk melihat data lainnya.</span>
      </div>
    </div>

    <div class="table-footer">
      <span id="dm-results-footer-count">0 data ditampilkan</span>
      <button type="button" class="filter-clear-link" id="btn-res-refresh">Muat Ulang Data</button>
    </div>
  </section>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const statsUrl = @json(route('api.dm.stats'));
      const optoutUrl = @json(route('api.dm.optout'));
      const campaignList = @json($campaigns);
      const senderList = @json($senders->map(fn ($s) => ['id' => $s->id, 'label' => '@'.($s->username ?: $s->session_name)])->values());
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      let latestData = @json($statsData);
      const filterState = { search: '', status: [], campaign: [], sender: [] };

      function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      function renderResults(data) {
        const s = data.summary || {};
        document.getElementById('res-stat-sent').textContent = s.total_sent ?? 0;
        document.getElementById('res-stat-rate').textContent = (s.success_rate ?? 0) + '%';
        document.getElementById('res-stat-today').textContent = s.sent_today ?? 0;
        document.getElementById('res-stat-hour').textContent = s.sent_last_hour ?? 0;
        document.getElementById('res-stat-queued').textContent = s.queued ?? 0;
        document.getElementById('res-stat-running').textContent = s.running_campaigns ?? 0;
        document.getElementById('res-stat-skipped').textContent = s.skipped ?? 0;
        document.getElementById('res-stat-failed').textContent = s.failed ?? 0;
        document.getElementById('res-stat-optouts').textContent = s.optouts ?? 0;
        document.getElementById('res-stat-campaigns').textContent = s.total_campaigns ?? 0;

        const q = (filterState.search || '').toLowerCase();
        const stF = filterState.status || [];
        const campF = filterState.campaign || [];
        const sndF = filterState.sender || [];

        const allRows = data.results || [];
        const rows = allRows.filter((r) => {
          const matchSt = stF.length === 0 || stF.includes(r.status);
          const matchCamp = campF.length === 0 || campF.includes(String(r.campaign_id));
          const matchSnd = sndF.length === 0 || sndF.includes(String(r.sender_label));
          const matchQ = !q || `${r.username} ${r.full_name || ''} ${r.campaign_name || ''} ${r.rendered_message || ''}`.toLowerCase().includes(q);
          return matchSt && matchCamp && matchSnd && matchQ;
        });

        const tableEl = document.getElementById('dm-results-table');
        const emptyEl = document.getElementById('dm-results-empty');
        const footerEl = document.getElementById('dm-results-footer-count');
        const tbody = document.getElementById('dm-results-tbody');

        if (tableEl) tableEl.style.display = rows.length === 0 ? 'none' : '';
        if (emptyEl) emptyEl.hidden = rows.length > 0;
        if (footerEl) footerEl.textContent = `${rows.length} dari ${allRows.length} data hasil DM ditampilkan`;
        if (!tbody) return;

        tbody.innerHTML = rows.map((r) => {
          const errDetail = String(r.error_message || '').trim();
          const infoSvg = errDetail ? '<svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>' : '';
          const detTitle = r.status === 'failed' ? 'Alasan Gagal Kirim DM' : 'Alasan Target Dilewati';
          const detAttrs = errDetail ? ` data-status-detail="${esc(errDetail)}" data-status-title="${detTitle}" role="button" tabindex="0"` : '';
          const badge = r.status === 'sent'
            ? '<span class="badge-status connected"><span class="dot"></span><span>Terkirim</span></span>'
            : r.status === 'failed'
              ? `<span class="badge-status danger${errDetail ? ' has-detail' : ''}"${detAttrs}><span class="dot"></span><span>Gagal</span>${infoSvg}</span>`
              : r.status === 'skipped'
                ? `<span class="badge-type${errDetail ? ' has-detail' : ''}"${detAttrs}${errDetail ? ' style="cursor:pointer;"' : ''}>Dilewati${infoSvg}</span>`
                : '<span class="badge-type" style="background:var(--surface-blue-tint);color:var(--primary);">Antre</span>';

          return `
            <tr>
              <td>
                <div style="font-weight:700;color:var(--heading);">@${esc(r.username)}</div>
                <div style="font-size:11.5px;color:var(--muted-text);">${esc(r.full_name || '')}</div>
              </td>
              <td style="max-width:280px;">
                <div style="font-size:12px;color:var(--body);white-space:normal;">${esc(r.rendered_message || '—')}</div>
              </td>
              <td><span class="font-mono" style="font-size:12px;">${esc(r.sender_label)}</span></td>
              <td style="font-size:12px;"><a href="/dm-automation/campaigns/${r.campaign_id}" style="color:var(--primary);text-decoration:none;font-weight:600;">${esc(r.campaign_name)}</a></td>
              <td>
                ${badge}
                ${r.sent_at_wib ? `<div style="font-size:11px;color:var(--muted-text);margin-top:3px;">${esc(r.sent_at_wib)}</div>` : ''}
              </td>
              <td style="text-align:right;">
                <button type="button" class="btn-secondary js-dm-optout" data-ig-id="${esc(r.ig_user_id)}" data-username="${esc(r.username)}" style="height:28px;padding:0 9px;font-size:11px;">Jangan DM Lagi</button>
              </td>
            </tr>
          `;
        }).join('');
      }

      window.TebarDmFilter({
        searchId: 'dm-res-search',
        state: filterState,
        getGroups: () => {
          const all = latestData?.results || [];
          return [
            {
              key: 'status',
              title: 'Status DM',
              options: [
                { key: 'sent', label: 'Terkirim', count: all.filter((r) => r.status === 'sent').length },
                { key: 'queued', label: 'Antre', count: all.filter((r) => r.status === 'queued').length },
                { key: 'skipped', label: 'Dilewati', count: all.filter((r) => r.status === 'skipped').length },
                { key: 'failed', label: 'Gagal', count: all.filter((r) => r.status === 'failed').length },
              ],
            },
            {
              key: 'campaign',
              title: 'Campaign',
              options: campaignList.map((c) => ({
                key: String(c.id),
                label: c.name,
                count: all.filter((r) => Number(r.campaign_id) === Number(c.id)).length,
              })),
            },
            {
              key: 'sender',
              title: 'Akun Pengirim (Aiograpi)',
              options: senderList.map((s) => ({
                key: s.label,
                label: s.label,
                count: all.filter((r) => r.sender_label === s.label).length,
              })),
            },
          ];
        },
        onChange: () => renderResults(latestData),
      });

      async function refreshResults() {
        const r = await fetch(statsUrl, { headers: { Accept: 'application/json' } });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok) {
          latestData = d;
          renderResults(d);
        }
      }

      document.getElementById('btn-res-refresh')?.addEventListener('click', refreshResults);

      document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.js-dm-optout');
        if (!btn) return;
        const c = await Swal.fire({
          icon: 'warning',
          title: 'Tandai Jangan DM Lagi?',
          text: `Tambahkan @${btn.dataset.username} ke daftar abaikan workspace ini?`,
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
          body: JSON.stringify({ ig_user_id: btn.dataset.igId, username: btn.dataset.username }),
        });
        if (r.ok) {
          Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Ditambahkan ke daftar abaikan', showConfirmButton: false, timer: 2000, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' } });
          refreshResults();
        }
      });

      renderResults(latestData);
    })();
  </script>
@endsection
