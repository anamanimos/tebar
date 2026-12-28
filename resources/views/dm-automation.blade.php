@extends('layouts.app')

@section('title', 'DM Instagram Automation — TEBAR')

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
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Automation DM aman via Aiograpi</p>
    </div>
    <a href="{{ route('dm.export') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">CSV</a>
  </header>
@endsection

@section('content')
  @php
    $summary = $statsData['summary'] ?? [];
    $campaigns = $statsData['campaigns'] ?? [];
    $results = $statsData['results'] ?? [];
  @endphp

  <style>
    .dm-stats-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
      margin-bottom: 14px;
    }
    @media (min-width: 960px) {
      .dm-stats-grid {
        grid-template-columns: repeat(5, minmax(0, 1fr));
      }
    }
    .dm-stat-card { padding: 12px 15px; }
    .dm-stat-card.is-emerald { background: #ecfdf5; border-color: #a7f3d0; }
    .dm-stat-label { display: block; font-size: 11px; font-weight: 600; color: var(--muted-text); text-transform: uppercase; letter-spacing: 0.3px; }
    .dm-stat-val { display: block; font-size: 20px; font-weight: 700; color: var(--foreground); margin-top: 2px; }
    .dm-stat-sub { display: block; font-size: 11px; color: var(--muted-text); margin-top: 2px; }
    .dm-tabs {
      display: inline-flex;
      gap: 4px;
      padding: 4px;
      border-radius: 10px;
      background: #f1f5f9;
      border: 1px solid var(--border);
      margin-bottom: 14px;
      flex-wrap: wrap;
    }
    .dm-tab-btn {
      height: 32px;
      padding: 0 14px;
      border: 0;
      border-radius: 7px;
      background: transparent;
      color: var(--muted-text);
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
    }
    .dm-tab-btn.is-active {
      background: #ffffff;
      color: var(--foreground);
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
    }
    .dm-grid-2 {
      display: grid;
      grid-template-columns: 1fr;
      gap: 14px;
    }
    @media (min-width: 1024px) {
      .dm-grid-2 {
        grid-template-columns: 1.2fr 1fr;
        align-items: start;
      }
    }
    .dm-candidate-row {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 9px 12px;
      border-bottom: 1px solid var(--border-subtle);
    }
    .dm-candidate-row:last-child { border-bottom: 0; }
    .dm-variant-row {
      display: flex;
      gap: 8px;
      align-items: flex-start;
      margin-bottom: 8px;
    }
    .dm-variant-row textarea {
      flex: 1;
      min-height: 68px;
      resize: vertical;
      font-size: 12.5px;
    }
  </style>

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Automation DM Instagram</h1>
          <span class="badge-type">Aiograpi Only</span>
        </div>
        <p class="section-sub">Cari target lewat keyword, pilih target yang masuk, pakai template multi-varian, dan kirim otomatis dengan batas per jam &amp; jeda acak.</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <a href="{{ route('akun.index') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">Kelola Akun Aiograpi</a>
      <a href="{{ route('dm.export') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">Export Hasil CSV</a>
    </div>
  </div>

  @if ($senders->isEmpty())
    <div class="api-notice is-error" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span><strong>Belum ada akun Instagram Aiograpi aktif.</strong> Fitur Automation DM hanya dapat memakai akun Instagram yang terkoneksi ke aplikasi Aiograpi (bukan akun Tebar API saja).</span>
      </div>
      <a href="{{ route('akun.index') }}" class="btn-primary" style="height:30px;padding:0 12px;font-size:12px;text-decoration:none;">Hubungkan di /akun</a>
    </div>
  @endif

  <!-- KPI Statistik DM -->
  <div class="dm-stats-grid">
    <div class="card dm-stat-card is-emerald">
      <span class="dm-stat-label">DM Terkirim Total</span>
      <strong class="dm-stat-val" id="dm-stat-total-sent">{{ $summary['total_sent'] ?? 0 }}</strong>
      <span class="dm-stat-sub">Success rate: <strong id="dm-stat-rate">{{ $summary['success_rate'] ?? 0 }}%</strong></span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Hari Ini / 1 Jam</span>
      <strong class="dm-stat-val"><span id="dm-stat-today">{{ $summary['sent_today'] ?? 0 }}</span> <span style="font-size:13px;font-weight:500;color:var(--muted-text);">/ <span id="dm-stat-hour">{{ $summary['sent_last_hour'] ?? 0 }}</span> jam ini</span></strong>
      <span class="dm-stat-sub">Akun aktif Aiograpi: {{ $senders->count() }}</span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Dalam Antrean</span>
      <strong class="dm-stat-val" id="dm-stat-queued">{{ $summary['queued'] ?? 0 }}</strong>
      <span class="dm-stat-sub">Campaign aktif: <strong id="dm-stat-running">{{ $summary['running_campaigns'] ?? 0 }}</strong></span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Dilewati / Gagal</span>
      <strong class="dm-stat-val"><span id="dm-stat-skipped">{{ $summary['skipped'] ?? 0 }}</span> <span style="font-size:13px;color:#b91c1c;">/ <span id="dm-stat-failed">{{ $summary['failed'] ?? 0 }}</span> gagal</span></strong>
      <span class="dm-stat-sub">Daftar abaikan: <strong id="dm-stat-optouts">{{ $summary['optouts'] ?? 0 }}</strong></span>
    </div>
    <div class="card dm-stat-card">
      <span class="dm-stat-label">Total Campaign</span>
      <strong class="dm-stat-val" id="dm-stat-campaigns">{{ $summary['total_campaigns'] ?? 0 }}</strong>
      <span class="dm-stat-sub">Diproses otomatis tiap menit</span>
    </div>
  </div>

  <!-- Navigasi Tab -->
  <div class="dm-tabs" role="tablist">
    <button type="button" class="dm-tab-btn is-active" data-dm-tab="builder">1. Buat Campaign DM</button>
    <button type="button" class="dm-tab-btn" data-dm-tab="campaigns">2. Daftar Campaign (<span id="dm-tab-camp-count">{{ count($campaigns) }}</span>)</button>
    <button type="button" class="dm-tab-btn" data-dm-tab="results">3. Statistik &amp; Data Hasil DM</button>
  </div>

  <!-- TAB 1: BUILDER (Keyword Search -> Kurasi -> Akun -> Template -> Safety Rules) -->
  <div id="dm-panel-builder" class="dm-grid-2">
    <!-- Kiri: Langkah 1 & 2 (Search Keyword & Kurasi Target) -->
    <section class="card" style="padding:16px;display:flex;flex-direction:column;gap:12px;">
      <div>
        <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Langkah 1 &amp; 2: Cari Target Keyword &amp; Kurasi</h2>
        <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Cari target akun Instagram via Aiograpi, lalu centang mana yang masuk campaign dan mana yang dilewati.</p>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <div>
          <label for="dm-search-conn" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Akun Pencari (Aiograpi)</label>
          <select id="dm-search-conn" class="field-control" style="width:100%;height:36px;font-size:12.5px;">
            @forelse ($senders as $s)
              <option value="{{ $s->id }}">{{ '@'.($s->username ?: $s->session_name) }} ({{ $s->display_name }})</option>
            @empty
              <option value="">Belum ada akun Aiograpi aktif</option>
            @endforelse
          </select>
        </div>
        <div>
          <label for="dm-search-source" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Metode Pencarian</label>
          <select id="dm-search-source" class="field-control" style="width:100%;height:36px;font-size:12.5px;">
            <option value="search_users">Cari User (Nama / Username)</option>
            <option value="hashtag_recent">Hashtag Terbaru (#tag)</option>
            <option value="hashtag_top">Hashtag Teratas (#tag)</option>
          </select>
        </div>
      </div>

      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <input type="text" id="dm-search-keyword" class="field-control" style="flex:1;min-width:180px;height:36px;font-size:13px;" placeholder="Masukkan keyword, cth: konveksi malang" />
        <select id="dm-search-limit" class="field-control" style="width:95px;height:36px;font-size:12.5px;">
          <option value="20">20 akun</option>
          <option value="30" selected>30 akun</option>
          <option value="50">50 akun</option>
        </select>
        <button type="button" class="btn-primary" id="btn-dm-search" style="height:36px;padding:0 14px;" {{ $senders->isEmpty() ? 'disabled' : '' }}>Cari Target</button>
      </div>

      <div id="dm-curation-toolbar" style="display:none;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;border-radius:9px;background:#f8fafc;border:1px solid var(--border);flex-wrap:wrap;">
        <span style="font-size:12px;font-weight:600;color:var(--heading);" id="dm-selected-summary">0 target dipilih</span>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button type="button" class="filter-clear-link" id="btn-dm-select-eligible" style="font-size:11.5px;">Pilih Semua Layak</button>
          <button type="button" class="filter-clear-link" id="btn-dm-skip-private" style="font-size:11.5px;">Buang Akun Privat</button>
          <button type="button" class="filter-clear-link" id="btn-dm-clear-targets" style="font-size:11.5px;color:#b91c1c;">Kosongkan</button>
        </div>
      </div>

      <div id="dm-candidates-box" style="border:1px solid var(--border);border-radius:10px;max-height:430px;overflow-y:auto;">
        <div style="padding:28px 14px;text-align:center;font-size:12.5px;color:var(--muted-text);">
          Masukkan keyword lalu klik <strong>Cari Target</strong> untuk menampilkan daftar akun Instagram kandidat.
        </div>
      </div>
    </section>

    <!-- Kanan: Langkah 3, 4 & 5 (Akun Pengirim, Template, Keamanan Rate Limit) -->
    <section class="card" style="padding:16px;display:flex;flex-direction:column;gap:12px;">
      <div>
        <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Langkah 3–5: Pengirim, Template &amp; Keamanan</h2>
        <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Pilih akun pengirim Aiograpi, variasi template DM, serta batas aman per jam &amp; jeda acak.</p>
      </div>

      <div>
        <label for="dm-campaign-name" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Nama Campaign</label>
        <input type="text" id="dm-campaign-name" class="field-control" style="width:100%;height:36px;font-size:12.5px;" placeholder="cth: Outreach Konveksi Batch 1" />
      </div>

      <div>
        <label for="dm-sender-conn" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">Akun Pengirim DM (Khusus Akun Aiograpi)</label>
        <select id="dm-sender-conn" class="field-control" style="width:100%;height:36px;font-size:12.5px;">
          @forelse ($senders as $s)
            <option value="{{ $s->id }}">{{ '@'.($s->username ?: $s->session_name) }} · {{ $s->display_name }} (Aiograpi)</option>
          @empty
            <option value="">Belum ada akun Aiograpi aktif</option>
          @endforelse
        </select>
      </div>

      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px;">
          <label for="dm-template-select" style="font-size:12px;font-weight:600;">Template Pesan DM</label>
          <a href="{{ route('templates.index') }}" style="font-size:11.5px;color:var(--primary);">Kelola Template &rarr;</a>
        </div>
        <select id="dm-template-select" class="field-control" style="width:100%;height:36px;font-size:12.5px;">
          <option value="">Tulis Varian Pesan Kustom di Bawah</option>
          @foreach ($templates as $tpl)
            <option value="{{ $tpl->id }}">{{ $tpl->name }} ({{ count((array) $tpl->variants) }} varian)</option>
          @endforeach
        </select>
      </div>

      <div id="dm-custom-variants-wrap">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
          <span style="font-size:12px;font-weight:600;color:var(--heading);">Varian Teks DM <span style="font-weight:400;color:var(--muted-text);">(rolling otomatis)</span></span>
          <button type="button" class="filter-clear-link" id="btn-dm-add-variant" style="font-size:12px;">+ Tambah Varian</button>
        </div>
        <div id="dm-variants-list">
          <div class="dm-variant-row">
            <textarea class="field-control dm-variant-input" placeholder="Halo Kak @{{nama}}, kami dari Seragam Malang..."></textarea>
          </div>
          <div class="dm-variant-row">
            <textarea class="field-control dm-variant-input" placeholder="Permisi @{{username}}, mau info katalog terbaru kami..."></textarea>
          </div>
        </div>
        <div style="font-size:11px;color:var(--muted-text);">Variabel tersedia: <code>@{{nama}}</code>, <code>@{{username}}</code>, <code>@{{keyword}}</code></div>
      </div>

      <div style="padding:12px;border-radius:10px;background:#f8fafc;border:1px solid var(--border);display:flex;flex-direction:column;gap:10px;">
        <strong style="font-size:12.5px;color:var(--heading);">Pengaturan Keamanan Akun (Anti-Spam)</strong>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
          <div>
            <label for="dm-hourly-limit" style="display:block;font-size:11.5px;font-weight:600;margin-bottom:3px;">Batas DM / Jam</label>
            <input type="number" id="dm-hourly-limit" class="field-control" value="8" min="1" max="40" style="width:100%;height:34px;" />
          </div>
          <div>
            <label for="dm-daily-limit" style="display:block;font-size:11.5px;font-weight:600;margin-bottom:3px;">Batas DM / Hari</label>
            <input type="number" id="dm-daily-limit" class="field-control" value="30" min="1" max="150" style="width:100%;height:34px;" />
          </div>
          <div>
            <label for="dm-delay-min" style="display:block;font-size:11.5px;font-weight:600;margin-bottom:3px;">Jeda Acak Min (detik)</label>
            <input type="number" id="dm-delay-min" class="field-control" value="90" min="15" max="3600" style="width:100%;height:34px;" />
          </div>
          <div>
            <label for="dm-delay-max" style="display:block;font-size:11.5px;font-weight:600;margin-bottom:3px;">Jeda Acak Max (detik)</label>
            <input type="number" id="dm-delay-max" class="field-control" value="240" min="15" max="3600" style="width:100%;height:34px;" />
          </div>
          <div>
            <label for="dm-active-start" style="display:block;font-size:11.5px;font-weight:600;margin-bottom:3px;">Jam Aktif Mulai (WIB)</label>
            <input type="time" id="dm-active-start" class="field-control" value="08:00" style="width:100%;height:34px;" />
          </div>
          <div>
            <label for="dm-active-end" style="display:block;font-size:11.5px;font-weight:600;margin-bottom:3px;">Jam Aktif Selesai (WIB)</label>
            <input type="time" id="dm-active-end" class="field-control" value="21:00" style="width:100%;height:34px;" />
          </div>
        </div>
        <label style="display:inline-flex;align-items:center;gap:7px;font-size:12px;color:var(--body);cursor:pointer;">
          <input type="checkbox" id="dm-skip-dmed" checked />
          <span>Otomatis lewati akun yang sudah pernah di-DM sebelumnya</span>
        </label>
      </div>

      <div style="display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;padding-top:4px;">
        <button type="button" class="btn-secondary" id="btn-dm-save-draft" {{ $senders->isEmpty() ? 'disabled' : '' }}>Simpan Draft</button>
        <button type="button" class="btn-primary" id="btn-dm-start-campaign" {{ $senders->isEmpty() ? 'disabled' : '' }}>Mulai Campaign DM</button>
      </div>
    </section>
  </div>

  <!-- TAB 2: DAFTAR CAMPAIGN -->
  <div id="dm-panel-campaigns" style="display:none;">
    <section class="card" style="overflow:hidden;">
      <div class="table-wrap">
        <table class="hidro-table">
          <thead>
            <tr>
              <th>Campaign &amp; Keyword</th>
              <th>Akun Pengirim</th>
              <th>Aturan Keamanan</th>
              <th>Progress Target</th>
              <th>Status</th>
              <th style="text-align:right;">Aksi</th>
            </tr>
          </thead>
          <tbody id="dm-campaigns-tbody"></tbody>
        </table>
      </div>
    </section>
  </div>

  <!-- TAB 3: STATISTIK & DATA HASIL DM -->
  <div id="dm-panel-results" style="display:none;">
    <div class="card" style="padding:12px 14px;margin-bottom:12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <input type="text" id="dm-res-search" class="field-control" style="flex:1;min-width:190px;height:34px;font-size:12.5px;" placeholder="Cari username target atau isi pesan..." />
      <select id="dm-res-status" class="field-control" style="width:145px;height:34px;font-size:12.5px;">
        <option value="all">Semua Status</option>
        <option value="sent">Terkirim</option>
        <option value="queued">Antre</option>
        <option value="skipped">Dilewati</option>
        <option value="failed">Gagal</option>
      </select>
      <select id="dm-res-campaign" class="field-control" style="width:180px;height:34px;font-size:12.5px;">
        <option value="">Semua Campaign</option>
      </select>
      <button type="button" class="btn-secondary" id="btn-dm-refresh-stats" style="height:34px;padding:0 12px;font-size:12.5px;">Muat Ulang</button>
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
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const routes = {
        search: @json(route('api.dm.search')),
        storeCampaign: @json(route('api.dm.campaigns.store')),
        campaignBase: @json(url('/api/dm-automation/campaigns')),
        stats: @json(route('api.dm.stats')),
        optout: @json(route('api.dm.optout')),
      };

      const swalClass = {
        popup: 'tebar-swal-popup',
        title: 'tebar-swal-title',
        htmlContainer: 'tebar-swal-html',
        actions: 'tebar-swal-actions',
        confirmButton: 'btn-primary',
        cancelButton: 'btn-secondary',
      };

      function esc(str) {
        return String(str ?? '')
          .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      function toast(icon, title) {
        if (typeof Swal !== 'undefined') {
          Swal.fire({ toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 2500, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' } });
        }
      }

      function alertBox(icon, title, text) {
        if (typeof Swal !== 'undefined') {
          return Swal.fire({ icon, title, text, buttonsStyling: false, customClass: swalClass });
        }
        return Promise.resolve();
      }

      // Tabs switching
      const tabBtns = Array.from(document.querySelectorAll('[data-dm-tab]'));
      const tabPanels = {
        builder: document.getElementById('dm-panel-builder'),
        campaigns: document.getElementById('dm-panel-campaigns'),
        results: document.getElementById('dm-panel-results'),
      };

      function switchTab(name) {
        tabBtns.forEach((b) => b.classList.toggle('is-active', b.getAttribute('data-dm-tab') === name));
        Object.entries(tabPanels).forEach(([k, el]) => {
          if (el) el.style.display = k === name ? (k === 'builder' ? 'grid' : 'block') : 'none';
        });
        if (name !== 'builder') {
          refreshStats();
        }
      }

      tabBtns.forEach((b) => b.addEventListener('click', () => switchTab(b.getAttribute('data-dm-tab'))));

      // Candidates state & curation
      let candidates = [];
      const candBox = document.getElementById('dm-candidates-box');
      const curationBar = document.getElementById('dm-curation-toolbar');
      const selectedSummaryEl = document.getElementById('dm-selected-summary');

      function updateSelectionCount() {
        const chosen = candidates.filter((c) => c.is_selected).length;
        if (selectedSummaryEl) selectedSummaryEl.textContent = `${chosen} dari ${candidates.length} target dipilih`;
      }

      function renderCandidates() {
        if (!candBox) return;
        if (candidates.length === 0) {
          if (curationBar) curationBar.style.display = 'none';
          candBox.innerHTML = '<div style="padding:28px 14px;text-align:center;font-size:12.5px;color:var(--muted-text);">Belum ada kandidat.</div>';
          return;
        }
        if (curationBar) curationBar.style.display = 'flex';
        candBox.innerHTML = candidates.map((c, idx) => {
          const badges = [];
          if (c.is_private) badges.push('<span class="badge-type" style="color:#b45309;background:#fffbeb;">Privat</span>');
          if (c.is_verified) badges.push('<span class="badge-type">Verified</span>');
          if (c.already_sent_before) badges.push(`<span class="badge-type" style="color:#1d4ed8;background:#eff6ff;">Sudah di-DM (${esc(c.last_sent_at_label || '')})</span>`);
          if (c.is_opted_out) badges.push('<span class="badge-type" style="color:#b91c1c;background:#fef2f2;">Diabaikan</span>');

          return `
            <label class="dm-candidate-row" style="cursor:pointer;${c.is_selected ? 'background:#f0fdfa;' : ''}">
              <input type="checkbox" class="dm-cand-cb" data-idx="${idx}" ${c.is_selected ? 'checked' : ''} style="width:16px;height:16px;accent-color:var(--primary);flex-shrink:0;" />
              ${c.avatar_url
                ? `<img src="${esc(c.avatar_url)}" alt="" style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0;" />`
                : `<div style="width:36px;height:36px;border-radius:50%;background:#e2e8f0;color:#334155;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;">${esc((c.username || 'I').charAt(0).toUpperCase())}</div>`}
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

        candBox.querySelectorAll('.dm-cand-cb').forEach((cb) => {
          cb.addEventListener('change', () => {
            const idx = Number(cb.dataset.idx);
            if (candidates[idx]) candidates[idx].is_selected = cb.checked;
            cb.closest('.dm-candidate-row').style.background = cb.checked ? '#f0fdfa' : '';
            updateSelectionCount();
          });
        });

        updateSelectionCount();
      }

      document.getElementById('btn-dm-search')?.addEventListener('click', async () => {
        const searchConnId = document.getElementById('dm-search-conn')?.value;
        const source = document.getElementById('dm-search-source')?.value || 'search_users';
        const keyword = document.getElementById('dm-search-keyword')?.value.trim() || '';
        const limit = Number(document.getElementById('dm-search-limit')?.value || 30);

        if (!searchConnId) return alertBox('error', 'Akun Aiograpi Kosong', 'Hubungkan akun Instagram via Aiograpi terlebih dahulu.');
        if (keyword.length < 2) return alertBox('warning', 'Keyword Kurang', 'Masukkan kata kunci minimal 2 karakter.');

        const btn = document.getElementById('btn-dm-search');
        btn.disabled = true;
        btn.textContent = 'Mencari...';
        candBox.innerHTML = '<div style="padding:28px 14px;text-align:center;font-size:12.5px;color:var(--muted-text);">Mencari target Instagram via Aiograpi...</div>';

        try {
          const res = await fetch(routes.search, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ search_connection_id: Number(searchConnId), keyword, source, limit }),
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) throw new Error(data.message || 'Gagal mencari target.');
          candidates = (data.candidates || []).map((c) => ({ ...c, is_selected: Boolean(c.default_selected) }));
          renderCandidates();
          const nameEl = document.getElementById('dm-campaign-name');
          if (nameEl && !nameEl.value.trim()) nameEl.value = `DM Keyword: ${keyword}`;
          toast('success', `Ditemukan ${candidates.length} kandidat`);
        } catch (err) {
          candBox.innerHTML = `<div style="padding:24px 14px;text-align:center;font-size:12.5px;color:#b91c1c;">${esc(err.message)}</div>`;
        } finally {
          btn.disabled = false;
          btn.textContent = 'Cari Target';
        }
      });

      document.getElementById('btn-dm-select-eligible')?.addEventListener('click', () => {
        candidates.forEach((c) => { c.is_selected = !c.already_sent_before && !c.is_opted_out; });
        renderCandidates();
      });
      document.getElementById('btn-dm-skip-private')?.addEventListener('click', () => {
        candidates.forEach((c) => { if (c.is_private) c.is_selected = false; });
        renderCandidates();
      });
      document.getElementById('btn-dm-clear-targets')?.addEventListener('click', () => {
        candidates.forEach((c) => { c.is_selected = false; });
        renderCandidates();
      });

      // Template & Custom Variants
      const tplSelect = document.getElementById('dm-template-select');
      const customVariantsWrap = document.getElementById('dm-custom-variants-wrap');
      tplSelect?.addEventListener('change', () => {
        if (customVariantsWrap) customVariantsWrap.style.display = tplSelect.value ? 'none' : '';
      });

      document.getElementById('btn-dm-add-variant')?.addEventListener('click', () => {
        const list = document.getElementById('dm-variants-list');
        if (!list) return;
        const row = document.createElement('div');
        row.className = 'dm-variant-row';
        row.innerHTML = '<textarea class="field-control dm-variant-input" placeholder="Tulis varian pesan DM lainnya..."></textarea><button type="button" class="btn-secondary" onclick="this.parentElement.remove()" style="height:32px;padding:0 10px;color:#b91c1c;">&times;</button>';
        list.appendChild(row);
      });

      async function saveCampaign(startNow) {
        const name = document.getElementById('dm-campaign-name')?.value.trim() || '';
        const senderId = Number(document.getElementById('dm-sender-conn')?.value || 0);
        const searchConnId = Number(document.getElementById('dm-search-conn')?.value || 0);
        const keyword = document.getElementById('dm-search-keyword')?.value.trim() || '';
        const source = document.getElementById('dm-search-source')?.value || 'search_users';
        const tplId = tplSelect?.value ? Number(tplSelect.value) : null;
        const variants = Array.from(document.querySelectorAll('.dm-variant-input')).map((t) => t.value.trim()).filter(Boolean);

        if (!name) return alertBox('warning', 'Nama Campaign Kosong', 'Masukkan nama campaign DM terlebih dahulu.');
        if (!senderId) return alertBox('error', 'Akun Pengirim Tidak Valid', 'Pilih akun Instagram Aiograpi sebagai pengirim DM.');
        if (!candidates.some((c) => c.is_selected)) return alertBox('warning', 'Belum Ada Target Dipilih', 'Cari dan pilih minimal 1 target Instagram.');

        const payload = {
          name,
          keyword: keyword || null,
          search_source: source,
          search_connection_id: searchConnId || null,
          sender_connection_id: senderId,
          wa_template_id: tplId,
          message_variants: tplId ? [] : variants,
          hourly_limit: Number(document.getElementById('dm-hourly-limit')?.value || 8),
          daily_limit: Number(document.getElementById('dm-daily-limit')?.value || 30),
          delay_min_seconds: Number(document.getElementById('dm-delay-min')?.value || 90),
          delay_max_seconds: Number(document.getElementById('dm-delay-max')?.value || 240),
          active_hours_start: document.getElementById('dm-active-start')?.value || null,
          active_hours_end: document.getElementById('dm-active-end')?.value || null,
          skip_already_dmed: Boolean(document.getElementById('dm-skip-dmed')?.checked),
          start_immediately: startNow,
          targets: candidates,
        };

        try {
          const res = await fetch(routes.storeCampaign, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) throw new Error(data.message || 'Gagal menyimpan campaign.');
          await alertBox('success', 'Campaign Tersimpan', data.message);
          switchTab('campaigns');
        } catch (err) {
          alertBox('error', 'Gagal', err.message);
        }
      }

      document.getElementById('btn-dm-save-draft')?.addEventListener('click', () => saveCampaign(false));
      document.getElementById('btn-dm-start-campaign')?.addEventListener('click', () => saveCampaign(true));

      // Render Campaigns & Results + Stats
      let latestData = @json($statsData);

      function renderStatsAndTables(data) {
        const s = data.summary || {};
        document.getElementById('dm-stat-total-sent').textContent = s.total_sent ?? 0;
        document.getElementById('dm-stat-rate').textContent = (s.success_rate ?? 0) + '%';
        document.getElementById('dm-stat-today').textContent = s.sent_today ?? 0;
        document.getElementById('dm-stat-hour').textContent = s.sent_last_hour ?? 0;
        document.getElementById('dm-stat-queued').textContent = s.queued ?? 0;
        document.getElementById('dm-stat-running').textContent = s.running_campaigns ?? 0;
        document.getElementById('dm-stat-skipped').textContent = s.skipped ?? 0;
        document.getElementById('dm-stat-failed').textContent = s.failed ?? 0;
        document.getElementById('dm-stat-optouts').textContent = s.optouts ?? 0;
        document.getElementById('dm-stat-campaigns').textContent = s.total_campaigns ?? 0;

        const camps = data.campaigns || [];
        document.getElementById('dm-tab-camp-count').textContent = camps.length;

        const campSelect = document.getElementById('dm-res-campaign');
        if (campSelect) {
          const cur = campSelect.value;
          campSelect.innerHTML = '<option value="">Semua Campaign</option>' + camps.map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
          if (cur) campSelect.value = cur;
        }

        const cBody = document.getElementById('dm-campaigns-tbody');
        if (cBody) {
          cBody.innerHTML = camps.length === 0
            ? '<tr><td colspan="6" style="text-align:center;padding:28px;color:var(--muted-text);">Belum ada campaign DM Instagram.</td></tr>'
            : camps.map((c) => {
                const stBadge = c.status === 'running'
                  ? '<span class="badge-status connected"><span class="dot"></span><span>Berjalan</span></span>'
                  : c.status === 'completed'
                    ? '<span class="badge-type" style="background:#ecfdf5;color:#047857;">Selesai</span>'
                    : c.status === 'error_paused'
                      ? '<span class="badge-status offline"><span class="dot"></span><span>Auto-Pause</span></span>'
                      : `<span class="badge-type">${esc(c.status === 'paused' ? 'Dijeda' : 'Draft')}</span>`;

                const toggleAction = c.status === 'running'
                  ? `<button type="button" class="btn-secondary js-camp-act" data-id="${c.id}" data-act="pause" style="height:28px;padding:0 9px;font-size:11.5px;">Jeda</button>`
                  : c.status !== 'completed'
                    ? `<button type="button" class="btn-primary js-camp-act" data-id="${c.id}" data-act="start" style="height:28px;padding:0 9px;font-size:11.5px;">Jalankan</button>`
                    : '';

                const stepBtn = c.status !== 'completed'
                  ? `<button type="button" class="btn-secondary js-camp-act" data-id="${c.id}" data-act="run_now" style="height:28px;padding:0 9px;font-size:11.5px;" title="Kirim 1 target sekarang (tetap patuh rate limit)">Kirim 1</button>`
                  : '';

                return `
                  <tr>
                    <td>
                      <div style="font-weight:700;color:var(--heading);">${esc(c.name)}</div>
                      <div style="font-size:11.5px;color:var(--muted-text);">Keyword: ${esc(c.keyword || '-')} &middot; ${esc(c.template_name)}</div>
                    </td>
                    <td><span class="font-mono" style="font-size:12.5px;">${esc(c.sender_label)}</span></td>
                    <td style="font-size:11.5px;color:var(--body);">
                      <div>${c.hourly_limit}/jam &middot; ${c.daily_limit}/hari</div>
                      <div style="color:var(--muted-text);">Jeda ${c.delay_min_seconds}–${c.delay_max_seconds} dtk</div>
                    </td>
                    <td style="font-size:12px;">
                      <div><strong style="color:#047857;">${c.sent_count} terkirim</strong> &middot; ${c.queued_count} antre</div>
                      <div style="font-size:11px;color:var(--muted-text);">${c.skipped_count} dilewati &middot; ${c.failed_count} gagal</div>
                    </td>
                    <td>
                      ${stBadge}
                      ${c.next_run_wib ? `<div style="font-size:11px;color:var(--muted-text);margin-top:3px;">Next: ${esc(c.next_run_wib)}</div>` : ''}
                      ${c.pause_reason ? `<div style="font-size:11px;color:#b45309;max-width:220px;margin-top:3px;">${esc(c.pause_reason)}</div>` : ''}
                    </td>
                    <td style="text-align:right;white-space:nowrap;">
                      <div style="display:inline-flex;gap:6px;">
                        ${toggleAction}
                        ${stepBtn}
                        <button type="button" class="btn-secondary js-camp-del" data-id="${c.id}" data-name="${esc(c.name)}" style="height:28px;padding:0 9px;font-size:11.5px;color:#b91c1c;">Hapus</button>
                      </div>
                    </td>
                  </tr>
                `;
              }).join('');
        }

        const rBody = document.getElementById('dm-results-tbody');
        const rows = data.results || [];
        if (rBody) {
          rBody.innerHTML = rows.length === 0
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
                    <td style="font-size:12px;">${esc(r.campaign_name)}</td>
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
      }

      async function refreshStats() {
        const params = new URLSearchParams({
          q: document.getElementById('dm-res-search')?.value.trim() || '',
          status: document.getElementById('dm-res-status')?.value || 'all',
          campaign_id: document.getElementById('dm-res-campaign')?.value || '',
        });
        const res = await fetch(`${routes.stats}?${params.toString()}`, { headers: { Accept: 'application/json' } });
        const data = await res.json().catch(() => ({}));
        if (res.ok && data.ok) {
          latestData = data;
          renderStatsAndTables(data);
        }
      }

      document.getElementById('btn-dm-refresh-stats')?.addEventListener('click', refreshStats);
      document.getElementById('dm-res-status')?.addEventListener('change', refreshStats);
      document.getElementById('dm-res-campaign')?.addEventListener('change', refreshStats);
      document.getElementById('dm-res-search')?.addEventListener('input', () => {
        clearTimeout(window.__dmSearchTimer);
        window.__dmSearchTimer = setTimeout(refreshStats, 300);
      });

      document.addEventListener('click', async (e) => {
        const actBtn = e.target.closest('.js-camp-act');
        if (actBtn) {
          actBtn.disabled = true;
          const id = actBtn.dataset.id;
          const action = actBtn.dataset.act;
          const res = await fetch(`${routes.campaignBase}/${id}/status`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ action }),
          });
          const data = await res.json().catch(() => ({}));
          if (res.ok && data.ok) toast('success', data.message || 'Status diperbarui.');
          else alertBox('error', 'Info Campaign', data.message || 'Gagal memperbarui campaign.');
          refreshStats();
          return;
        }

        const delBtn = e.target.closest('.js-camp-del');
        if (delBtn) {
          const id = delBtn.dataset.id;
          const name = delBtn.dataset.name || 'campaign ini';
          const c = await Swal.fire({
            icon: 'warning',
            title: 'Hapus Campaign DM?',
            text: `Hapus "${name}" beserta antrean targetnya?`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (!c.isConfirmed) return;
          const res = await fetch(`${routes.campaignBase}/${id}`, {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          });
          if (res.ok) {
            toast('success', 'Campaign dihapus.');
            refreshStats();
          }
          return;
        }

        const optBtn = e.target.closest('.js-dm-optout');
        if (optBtn) {
          const igUserId = optBtn.dataset.igId;
          const username = optBtn.dataset.username;
          const c = await Swal.fire({
            icon: 'warning',
            title: 'Tandai Jangan DM Lagi?',
            text: `Tambahkan @${username} ke daftar abaikan workspace ini?`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Tandai',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (!c.isConfirmed) return;
          const res = await fetch(routes.optout, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ ig_user_id: igUserId, username }),
          });
          const data = await res.json().catch(() => ({}));
          if (res.ok && data.ok) {
            toast('success', data.message);
            refreshStats();
          }
        }
      });

      renderStatsAndTables(latestData);
    })();
  </script>
@endsection
