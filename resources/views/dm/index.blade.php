@extends('layouts.app')

@section('title', 'Campaign DM Instagram — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('automations.index') }}">Automations</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">DM Automation</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">DM Instagram</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Campaign &amp; Progress DM</p>
    </div>
    <a href="{{ route('dm.campaigns.create') }}" class="btn-primary" style="height:32px;padding:0 12px;font-size:12px;text-decoration:none;">+ Campaign</a>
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
    'primaryActionHref' => route('dm.campaigns.create'),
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
      <span class="dm-stat-sub">Pilih grup langsung saat membuat campaign</span>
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
        <span><strong>Belum ada Grup Target tersimpan.</strong> Buat grup target di halaman <a href="{{ route('dm.targets.index') }}" style="color:var(--primary);font-weight:600;">Instagram Grouping</a> terlebih dahulu sebelum membuat campaign DM.</span>
      </div>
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
                <div style="color:var(--muted-text);">Jeda {{ $c['delay_min_seconds'] }}&ndash;{{ $c['delay_max_seconds'] }} dtk @if(!empty($c['follow_before_dm'])) &middot; Follow dulu @endif</div>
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
                @php
                  $pauseDetail = trim((string) ($c['pause_reason'] ?? ''));
                  $hasPauseDetail = $pauseDetail !== '';
                  $pauseTitle = $c['status'] === 'error_paused' ? 'Alasan Auto-Pause Campaign' : 'Alasan Jeda Campaign';
                @endphp
                @if ($c['status'] === 'running')
                  <span class="badge-status connected"><span class="dot"></span><span>Berjalan</span></span>
                @elseif ($c['status'] === 'completed')
                  <span class="badge-status connected"><span class="dot"></span><span>Selesai</span></span>
                @elseif ($c['status'] === 'error_paused')
                  <span class="badge-status danger{{ $hasPauseDetail ? ' has-detail' : '' }}"@if($hasPauseDetail) data-status-detail="{{ $pauseDetail }}" data-status-title="{{ $pauseTitle }}" role="button" tabindex="0"@endif>
                    <span class="dot"></span>
                    <span>Auto-Pause</span>
                    @if ($hasPauseDetail)
                      <svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                    @endif
                  </span>
                @else
                  <span class="badge-type{{ $hasPauseDetail ? ' has-detail' : '' }}"@if($hasPauseDetail) data-status-detail="{{ $pauseDetail }}" data-status-title="{{ $pauseTitle }}" role="button" tabindex="0" style="cursor:pointer;"@endif>
                    {{ $c['status'] === 'paused' ? 'Dijeda' : 'Draft' }}
                    @if ($hasPauseDetail)
                      <svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="vertical-align:-2px;margin-left:3px;" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                    @endif
                  </span>
                @endif
                @if (!empty($c['next_run_wib']))
                  <div style="font-size:11px;color:var(--muted-text);margin-top:3px;">Next: {{ $c['next_run_wib'] }}</div>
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
        <span>Klik <a href="{{ route('dm.campaigns.create') }}" style="color:var(--primary);font-weight:600;text-decoration:none;">+ Buat Campaign DM</a> untuk menjalankan pengiriman DM ke Grup Target pilihan Anda.</span>
      </div>
    </div>

    <div class="table-footer">
      <span id="dm-campaigns-footer-count">{{ count($campaigns) }} dari {{ count($campaigns) }} campaign ditampilkan</span>
      <span class="font-mono">Scheduler: tiap 1 menit</span>
    </div>
  </section>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const campBase = @json(url('/api/dm-automation/campaigns'));
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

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
