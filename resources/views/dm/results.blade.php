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
    <div class="card dm-stat-card is-emerald">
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

  <div class="card" style="padding:12px 14px;margin-bottom:12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
    <input type="text" id="dm-res-search" class="field-control" style="flex:1;min-width:190px;height:34px;font-size:12.5px;" placeholder="Cari username target atau isi pesan..." />
    <select id="dm-res-status" class="field-control" style="width:145px;height:34px;font-size:12.5px;">
      <option value="all">Semua Status</option>
      <option value="sent">Terkirim</option>
      <option value="queued">Antre</option>
      <option value="skipped">Dilewati</option>
      <option value="failed">Gagal</option>
    </select>
    <select id="dm-res-campaign" class="field-control" style="width:185px;height:34px;font-size:12.5px;">
      <option value="">Semua Campaign</option>
      @foreach ($campaigns as $c)
        <option value="{{ $c['id'] }}">{{ $c['name'] }}</option>
      @endforeach
    </select>
    <select id="dm-res-sender" class="field-control" style="width:175px;height:34px;font-size:12.5px;">
      <option value="">Semua Akun Aiograpi</option>
      @foreach ($senders as $s)
        <option value="{{ $s->id }}">{{ '@'.($s->username ?: $s->session_name) }}</option>
      @endforeach
    </select>
    <button type="button" class="btn-secondary" id="btn-res-refresh" style="height:34px;padding:0 12px;font-size:12.5px;">Muat Ulang</button>
  </div>

  <section class="card" style="overflow:hidden;">
    <div class="table-wrap">
      <table class="hidro-table">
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
    </div>
  </section>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const statsUrl = @json(route('api.dm.stats'));
      const optoutUrl = @json(route('api.dm.optout'));
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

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

        const tbody = document.getElementById('dm-results-tbody');
        const rows = data.results || [];
        if (!tbody) return;
        tbody.innerHTML = rows.length === 0
          ? '<tr><td colspan="6" style="text-align:center;padding:28px;color:var(--muted-text);">Belum ada data hasil DM pada filter ini.</td></tr>'
          : rows.map((r) => {
              const badge = r.status === 'sent'
                ? '<span class="badge-status connected"><span class="dot"></span><span>Terkirim</span></span>'
                : r.status === 'failed'
                  ? '<span class="badge-status offline"><span class="dot"></span><span>Gagal</span></span>'
                  : r.status === 'skipped'
                    ? '<span class="badge-type">Dilewati</span>'
                    : '<span class="badge-type" style="background:#eff6ff;color:#1d4ed8;">Antre</span>';

              return `
                <tr>
                  <td>
                    <div style="font-weight:700;color:var(--heading);">@${esc(r.username)}</div>
                    <div style="font-size:11.5px;color:var(--muted-text);">${esc(r.full_name || '')}</div>
                  </td>
                  <td style="max-width:280px;">
                    <div style="font-size:12px;color:var(--body);white-space:normal;">${esc(r.rendered_message || '—')}</div>
                    ${r.error_message ? `<div style="font-size:11px;color:#b91c1c;margin-top:2px;">${esc(r.error_message)}</div>` : ''}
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

      async function refreshResults() {
        const qs = new URLSearchParams({
          q: document.getElementById('dm-res-search')?.value.trim() || '',
          status: document.getElementById('dm-res-status')?.value || 'all',
          campaign_id: document.getElementById('dm-res-campaign')?.value || '',
          sender_id: document.getElementById('dm-res-sender')?.value || '',
        });
        const r = await fetch(`${statsUrl}?${qs.toString()}`, { headers: { Accept: 'application/json' } });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok) renderResults(d);
      }

      document.getElementById('btn-res-refresh')?.addEventListener('click', refreshResults);
      document.getElementById('dm-res-status')?.addEventListener('change', refreshResults);
      document.getElementById('dm-res-campaign')?.addEventListener('change', refreshResults);
      document.getElementById('dm-res-sender')?.addEventListener('change', refreshResults);
      document.getElementById('dm-res-search')?.addEventListener('input', () => {
        clearTimeout(window.__dmResTimer);
        window.__dmResTimer = setTimeout(refreshResults, 300);
      });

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

      renderResults(@json($statsData));
    })();
  </script>
@endsection
