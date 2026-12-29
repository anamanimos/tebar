@extends('layouts.app')

@section('title', 'Log Aktivitas & Warm-Up — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Log Aktivitas</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.4px;color:var(--foreground);">Log Aktivitas</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Engagement Warm-Up, Auto DM &amp; AI Agent</p>
    </div>
    <button type="button" class="btn-secondary js-logs-refresh" style="height:32px;padding:0 12px;font-size:12px;">Muat Ulang</button>
  </header>
@endsection

@section('content')
  @php
    $activeCat = $filters['category'] ?? 'all';
    $activeStatus = $filters['status'] ?? 'all';
    $activeDate = $filters['date_range'] ?? 'all';
    $activeAcc = (int) ($filters['account_id'] ?? 0);
    $activeQ = (string) ($filters['q'] ?? '');
    $activePerPage = (int) ($filters['per_page'] ?? 50);

    $baseQuery = array_filter([
        'status' => $activeStatus !== 'all' ? $activeStatus : null,
        'date_range' => $activeDate !== 'all' ? $activeDate : null,
        'account_id' => $activeAcc > 0 ? $activeAcc : null,
        'q' => $activeQ !== '' ? $activeQ : null,
        'per_page' => $activePerPage !== 50 ? $activePerPage : null,
    ]);

    $catTabs = [
        'all' => 'Semua Aktivitas',
        'scroll_like' => 'Engagement & Warm-Up',
        'ig_automation' => 'Auto DM & Follower',
        'dm_campaign' => 'Campaign DM IG',
        'agent_run' => 'AI Agent',
    ];
  @endphp

  <style>
    .logs-stack {
      display: flex;
      flex-direction: column;
      gap: 16px;
    }
    .logs-kpi-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 12px;
    }
    @media (max-width: 960px) {
      .logs-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
    @media (max-width: 560px) {
      .logs-kpi-grid {
        grid-template-columns: 1fr;
      }
    }
    .logs-kpi-card {
      background: var(--surface, #ffffff);
      border: 1px solid var(--border-subtle, #eef2f6);
      border-radius: 14px;
      padding: 14px 16px;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
    }
    .logs-kpi-label {
      font-size: 12px;
      font-weight: 600;
      color: var(--muted-text, #64748b);
    }
    .logs-kpi-value {
      font-size: 24px;
      font-weight: 800;
      letter-spacing: -0.5px;
      color: var(--foreground, #0f172a);
      margin-top: 4px;
    }
    .logs-kpi-sub {
      font-size: 11.5px;
      color: var(--muted-text, #64748b);
      margin-top: 2px;
    }
    .logs-warmup-strip {
      background: var(--surface, #ffffff);
      border: 1px solid var(--border-subtle, #eef2f6);
      border-radius: 14px;
      padding: 14px 16px;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
    }
    .logs-warmup-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 10px;
      margin-top: 10px;
    }
    .logs-warmup-card {
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 11px 13px;
      background: #f8fafc;
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    .logs-warmup-card.is-on {
      background: #f0fdf4;
      border-color: #bbf7d0;
    }
    .logs-tabs {
      display: flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
      border-bottom: 1px solid var(--border-subtle, #eef2f6);
      padding-bottom: 10px;
    }
    .logs-tab {
      display: inline-flex;
      align-items: center;
      height: 34px;
      padding: 0 13px;
      border-radius: 999px;
      font-size: 12.5px;
      font-weight: 600;
      color: var(--muted-text, #64748b);
      background: #f1f5f9;
      text-decoration: none;
      transition: background 140ms ease, color 140ms ease;
    }
    .logs-tab:hover {
      background: #e2e8f0;
      color: var(--foreground, #0f172a);
    }
    .logs-tab.is-active {
      background: #16a34a;
      color: #ffffff;
    }
    .logs-filter-bar {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }
    .logs-table-wrap {
      background: var(--surface, #ffffff);
      border: 1px solid var(--border-subtle, #eef2f6);
      border-radius: 14px;
      overflow-x: auto;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
    }
    .logs-table {
      width: 100%;
      border-collapse: collapse;
      min-width: 820px;
      font-size: 13px;
    }
    .logs-table th {
      text-align: left;
      font-size: 11.5px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.03em;
      color: var(--muted-text, #64748b);
      padding: 11px 14px;
      border-bottom: 1px solid var(--border-subtle, #eef2f6);
      background: #f8fafc;
      white-space: nowrap;
    }
    .logs-table td {
      padding: 12px 14px;
      border-bottom: 1px solid var(--border-subtle, #f1f5f9);
      vertical-align: top;
      color: var(--foreground, #0f172a);
    }
    .logs-table tr:last-child td {
      border-bottom: 0;
    }
    .logs-cat-pill {
      display: inline-flex;
      align-items: center;
      padding: 3px 9px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 700;
      white-space: nowrap;
    }
    .logs-cat-scroll_like {
      background: #fdf2f8;
      color: #be185d;
      border: 1px solid #fbcfe8;
    }
    .logs-cat-ig_automation {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }
    .logs-cat-dm_campaign {
      background: #f0fdf4;
      color: #15803d;
      border: 1px solid #bbf7d0;
    }
    .logs-cat-agent_run {
      background: #f5f3ff;
      color: #6d28d9;
      border: 1px solid #ddd6fe;
    }
    .logs-status-pill {
      display: inline-flex;
      align-items: center;
      padding: 3px 9px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 600;
      white-space: nowrap;
    }
    .logs-status-success {
      background: #dcfce7;
      color: #166534;
    }
    .logs-status-failed {
      background: #fee2e2;
      color: #b91c1c;
    }
    .logs-status-skipped {
      background: #fef3c7;
      color: #92400e;
    }
    .logs-auto-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      height: 36px;
      padding: 0 12px;
      border-radius: 10px;
      border: 1px solid var(--border-subtle, #e2e8f0);
      background: #ffffff;
      font-size: 12.5px;
      font-weight: 500;
      color: var(--foreground, #0f172a);
      cursor: pointer;
    }
    .logs-auto-pill.is-on {
      border-color: #86efac;
      background: #f0fdf4;
      color: #15803d;
    }
    .logs-auto-dot {
      width: 8px;
      height: 8px;
      border-radius: 999px;
      background: #94a3b8;
    }
    .logs-auto-pill.is-on .logs-auto-dot {
      background: #16a34a;
    }
    .logs-pagination {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      font-size: 12.5px;
      color: var(--muted-text, #64748b);
    }
    .logs-page-numbers {
      display: flex;
      align-items: center;
      gap: 4px;
      flex-wrap: wrap;
    }
    .logs-page-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 32px;
      height: 32px;
      padding: 0 9px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      color: var(--foreground, #0f172a);
      font-size: 12.5px;
      font-weight: 600;
      text-decoration: none;
    }
    .logs-page-btn.is-active {
      background: #16a34a;
      border-color: #16a34a;
      color: #ffffff;
    }
    .logs-modal-backdrop {
      position: fixed;
      inset: 0;
      z-index: 60;
      background: rgba(15, 23, 42, 0.6);
      display: none;
      align-items: center;
      justify-content: center;
      padding: 18px;
    }
    .logs-modal-backdrop.is-open {
      display: flex;
    }
    .logs-modal-panel {
      background: #ffffff;
      border-radius: 16px;
      width: 100%;
      max-width: 560px;
      max-height: 85vh;
      overflow-y: auto;
      padding: 20px;
      box-shadow: 0 24px 48px rgba(15, 23, 42, 0.22);
    }
  </style>

  <div class="logs-stack">
    <!-- Page Header -->
    <div class="section-header-bar">
      <div>
        <h1 class="section-title" style="font-size:22px;margin:0 0 2px;">Log Aktivitas &amp; Warm-Up</h1>
        <p class="section-sub" style="margin:0;">Pantau histori eksekusi Engagement &amp; Warm-Up (Scroll &amp; Auto-Like), Auto DM, Campaign DM IG, dan AI Agent.</p>
      </div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <button type="button" class="logs-auto-pill" id="logs-auto-toggle" aria-pressed="false">
          <span class="logs-auto-dot"></span>
          <span>Auto-Refresh 10 dtk</span>
        </button>
        <button type="button" class="btn-secondary js-logs-refresh" style="height:36px;padding:0 14px;">
          Muat Ulang
        </button>
        <a href="{{ route('automations.index') }}" class="btn-primary" style="height:36px;padding:0 14px;display:inline-flex;align-items:center;text-decoration:none;">
          Atur Automation
        </a>
      </div>
    </div>

    <!-- KPI Strip (Hari Ini WIB) -->
    <section class="logs-kpi-grid" aria-label="Ringkasan aktivitas hari ini">
      <div class="logs-kpi-card">
        <div class="logs-kpi-label">Warm-Up (Scroll &amp; Auto-Like)</div>
        <div class="logs-kpi-value" id="kpi-scroll-like">{{ $kpis['scroll_like_success'] }}</div>
        <div class="logs-kpi-sub">Like berhasil hari ini (<span id="kpi-scroll-like-fail">{{ $kpis['scroll_like_failed'] }}</span> gagal)</div>
      </div>
      <div class="logs-kpi-card">
        <div class="logs-kpi-label">Auto DM &amp; Sambut Follower</div>
        <div class="logs-kpi-value" id="kpi-auto-dm">{{ $kpis['auto_dm_success'] }}</div>
        <div class="logs-kpi-sub">Eksekusi berhasil hari ini</div>
      </div>
      <div class="logs-kpi-card">
        <div class="logs-kpi-label">Campaign DM IG &amp; AI Agent</div>
        <div class="logs-kpi-value" id="kpi-campaign-agent">{{ $kpis['campaign_dm_success'] + $kpis['agent_success'] }}</div>
        <div class="logs-kpi-sub">{{ $kpis['campaign_dm_success'] }} DM IG &bull; {{ $kpis['agent_success'] }} AI Agent hari ini</div>
      </div>
      <div class="logs-kpi-card">
        <div class="logs-kpi-label">Total Gagal / Error</div>
        <div class="logs-kpi-value" id="kpi-total-failed" style="color:{{ $kpis['total_failed'] > 0 ? '#dc2626' : 'var(--foreground, #0f172a)' }};">{{ $kpis['total_failed'] }}</div>
        <div class="logs-kpi-sub">Seluruh modul hari ini</div>
      </div>
    </section>

    <!-- Warm-Up Status Strip -->
    @if (!empty($warmUpAccounts) && in_array($activeCat, ['all', 'scroll_like'], true))
      <section class="logs-warmup-strip" aria-label="Status Engagement & Warm-Up per akun">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
          <div>
            <h2 style="margin:0;font-size:14.5px;font-weight:700;color:var(--foreground);">Status Engagement &amp; Warm-Up (Scroll &amp; Auto-Like)</h2>
            <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Ringkasan kuota per jam, kuota harian, sumber scroll, dan jadwal berikutnya tiap akun Instagram.</p>
          </div>
          <a href="{{ route('automations.index') }}" style="font-size:12.5px;font-weight:600;color:#15803d;text-decoration:none;">Kelola Aturan Warm-Up &rarr;</a>
        </div>
        <div class="logs-warmup-grid" id="logs-warmup-grid">
          @foreach ($warmUpAccounts as $wu)
            <div class="logs-warmup-card {{ $wu['is_enabled'] ? 'is-on' : '' }}">
              <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                <strong style="font-size:13px;color:#0f172a;">{{ $wu['handle'] }}</strong>
                <span class="logs-status-pill {{ $wu['is_enabled'] ? 'logs-status-success' : 'logs-status-skipped' }}">
                  {{ $wu['is_enabled'] ? 'Aktif' : 'Nonaktif' }}
                </span>
              </div>
              <div style="font-size:12px;color:#475569;">
                Sumber: <strong>{{ $wu['source_label'] }}</strong> &bull; Jam: {{ $wu['active_hours'] }}
              </div>
              <div style="font-size:12px;color:#0f172a;">
                1 Jam: <strong>{{ $wu['likes_hour'] }}/{{ $wu['max_hour'] }}</strong> &bull;
                Hari Ini: <strong>{{ $wu['likes_day'] }}/{{ $wu['max_day'] }}</strong>
              </div>
              @if ($wu['next_run_wib'])
                <div style="font-size:11.5px;color:#64748b;">Berikutnya: {{ $wu['next_run_wib'] }}</div>
              @endif
              @if ($wu['last_error'])
                <div style="font-size:11.5px;color:#b91c1c;background:#fef2f2;padding:4px 7px;border-radius:6px;">
                  {{ \Illuminate\Support\Str::limit($wu['last_error'], 90) }}
                </div>
              @endif
            </div>
          @endforeach
        </div>
      </section>
    @endif

    <!-- Category Tabs & Filters -->
    <nav class="logs-tabs" aria-label="Filter kategori log">
      @foreach ($catTabs as $catKey => $catLabel)
        @php
          $tabQuery = array_merge($baseQuery, $catKey !== 'all' ? ['category' => $catKey] : []);
        @endphp
        <a href="{{ route('logs.index', $tabQuery) }}" class="logs-tab {{ $activeCat === $catKey ? 'is-active' : '' }}">
          {{ $catLabel }}
        </a>
      @endforeach
    </nav>

    <form method="GET" action="{{ route('logs.index') }}" class="logs-filter-bar" id="logs-filter-form">
      @if ($activeCat !== 'all')
        <input type="hidden" name="category" value="{{ $activeCat }}" />
      @endif
      <input type="search" name="q" value="{{ $activeQ }}" class="field-control" placeholder="Cari akun, target, tautan post, pesan, error..." style="flex:1 1 240px;height:36px;" />

      <select name="account_id" class="field-control" style="width:170px;height:36px;" aria-label="Akun Instagram">
        <option value="0">Semua Akun IG</option>
        @foreach ($igConnections as $conn)
          <option value="{{ $conn->id }}" {{ $activeAcc === (int) $conn->id ? 'selected' : '' }}>
            {{ '@' . ($conn->username ?: $conn->session_name) }}
          </option>
        @endforeach
      </select>

      <select name="status" class="field-control" style="width:148px;height:36px;" aria-label="Status">
        <option value="all" {{ $activeStatus === 'all' ? 'selected' : '' }}>Semua Status</option>
        <option value="success" {{ $activeStatus === 'success' ? 'selected' : '' }}>Berhasil</option>
        <option value="failed" {{ $activeStatus === 'failed' ? 'selected' : '' }}>Gagal / Error</option>
        <option value="skipped" {{ $activeStatus === 'skipped' ? 'selected' : '' }}>Dilewati / Handoff</option>
      </select>

      <select name="date_range" class="field-control" style="width:148px;height:36px;" aria-label="Rentang Tanggal">
        <option value="all" {{ $activeDate === 'all' ? 'selected' : '' }}>Semua Waktu</option>
        <option value="today" {{ $activeDate === 'today' ? 'selected' : '' }}>Hari Ini (WIB)</option>
        <option value="7d" {{ $activeDate === '7d' ? 'selected' : '' }}>7 Hari Terakhir</option>
        <option value="30d" {{ $activeDate === '30d' ? 'selected' : '' }}>30 Hari Terakhir</option>
      </select>

      <select name="per_page" class="field-control" style="width:110px;height:36px;" aria-label="Per halaman">
        @foreach ([25, 50, 100] as $pp)
          <option value="{{ $pp }}" {{ $activePerPage === $pp ? 'selected' : '' }}>{{ $pp }} / hal</option>
        @endforeach
      </select>

      <button type="submit" class="btn-primary" style="height:36px;padding:0 14px;">Terapkan</button>
      @if ($activeCat !== 'all' || $activeStatus !== 'all' || $activeDate !== 'all' || $activeAcc > 0 || $activeQ !== '')
        <a href="{{ route('logs.index') }}" class="btn-secondary" style="height:36px;padding:0 12px;display:inline-flex;align-items:center;text-decoration:none;">Reset</a>
      @endif
    </form>

    <!-- Logs Table -->
    <div class="logs-table-wrap">
      <table class="logs-table">
        <thead>
          <tr>
            <th>Waktu (WIB)</th>
            <th>Kategori &amp; Aksi</th>
            <th>Akun / Agen</th>
            <th>Target / Postingan</th>
            <th>Detail &amp; Konteks</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody id="logs-table-body">
          @forelse ($items as $item)
            <tr>
              <td style="white-space:nowrap;font-size:12px;color:var(--muted-text);">{{ $item['timestamp_wib'] }}</td>
              <td>
                <span class="logs-cat-pill logs-cat-{{ $item['category'] }}">{{ $item['category_label'] }}</span>
                <div style="font-size:12px;color:#475569;margin-top:4px;font-weight:500;">{{ $item['action_label'] }}</div>
              </td>
              <td style="white-space:nowrap;font-weight:600;color:#0f172a;">{{ $item['account_handle'] }}</td>
              <td>
                <div style="font-weight:600;color:#0f172a;">{{ $item['target_label'] }}</div>
                @if (!empty($item['target_url']))
                  <a href="{{ $item['target_url'] }}" target="_blank" rel="noopener noreferrer" style="font-size:11.5px;color:#15803d;word-break:break-all;">
                    {{ \Illuminate\Support\Str::limit($item['target_url'], 38) }} &nearr;
                  </a>
                @endif
              </td>
              <td style="max-width:340px;">
                @if ($item['context_text'] !== '')
                  <div style="font-size:12px;color:#475569;margin-bottom:3px;">{{ \Illuminate\Support\Str::limit($item['context_text'], 90) }}</div>
                @endif
                @if ($item['detail_text'] !== '')
                  <div style="font-size:12.5px;color:#0f172a;">{{ \Illuminate\Support\Str::limit($item['detail_text'], 110) }}</div>
                @endif
                @if ($item['error_text'] !== '')
                  <div style="font-size:12px;color:#b91c1c;margin-top:3px;">{{ \Illuminate\Support\Str::limit($item['error_text'], 110) }}</div>
                @endif
              </td>
              <td>
                <span class="logs-status-pill logs-status-{{ $item['status_norm'] }}">{{ $item['status_label'] }}</span>
              </td>
              <td style="white-space:nowrap;">
                <button
                  type="button"
                  class="btn-secondary js-log-detail"
                  data-item='@json($item)'
                  style="height:28px;padding:0 10px;font-size:11.5px;"
                >
                  Detail
                </button>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="7" style="text-align:center;padding:36px 16px;color:var(--muted-text);">
                Belum ada catatan log yang cocok dengan filter saat ini.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    <!-- Numbered Pagination -->
    @if ($pagination['total'] > 0)
      <div class="logs-pagination">
        <div>
          Menampilkan <strong>{{ count($items) }}</strong> dari <strong>{{ $pagination['total'] }}</strong> entri log (Halaman {{ $pagination['page'] }} dari {{ $pagination['last_page'] }})
        </div>
        @if ($pagination['last_page'] > 1)
          <div class="logs-page-numbers" role="navigation" aria-label="Halaman log">
            @for ($p = 1; $p <= $pagination['last_page']; $p++)
              @php
                $pageQuery = array_merge($baseQuery, $activeCat !== 'all' ? ['category' => $activeCat] : [], ['page' => $p]);
              @endphp
              <a href="{{ route('logs.index', $pageQuery) }}" class="logs-page-btn {{ $p === $pagination['page'] ? 'is-active' : '' }}">
                {{ $p }}
              </a>
            @endfor
          </div>
        @endif
      </div>
    @endif
  </div>

  <!-- Detail Modal -->
  <div class="logs-modal-backdrop" id="log-detail-modal" role="dialog" aria-modal="true" aria-labelledby="log-detail-title">
    <div class="logs-modal-panel">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;">
        <h3 id="log-detail-title" style="margin:0;font-size:16px;font-weight:700;">Detail Log Aktivitas</h3>
        <button type="button" class="btn-secondary js-close-log-modal" style="height:30px;padding:0 10px;">Tutup</button>
      </div>
      <div id="log-detail-body" style="display:flex;flex-direction:column;gap:10px;font-size:13px;"></div>
    </div>
  </div>

  <script>
    (() => {
      const apiUrl = @json(route('api.logs.index'));
      const modal = document.getElementById('log-detail-modal');
      const modalBody = document.getElementById('log-detail-body');
      const tbody = document.getElementById('logs-table-body');
      const autoBtn = document.getElementById('logs-auto-toggle');

      let autoEnabled = false;
      let autoTimer = null;

      function esc(val) {
        return String(val ?? '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#039;');
      }

      function truncate(text, maxLen) {
        const s = String(text ?? '');
        return s.length > maxLen ? s.slice(0, maxLen) + '...' : s;
      }

      function openDetail(item) {
        if (!modal || !modalBody || !item) return;
        const linkHtml = item.target_url
          ? `<div><a href="${esc(item.target_url)}" target="_blank" rel="noopener noreferrer" style="color:#15803d;word-break:break-all;">${esc(item.target_url)} &nearr;</a></div>`
          : '';
        modalBody.innerHTML = `
          <div><strong>Waktu:</strong> ${esc(item.timestamp_wib)}</div>
          <div><strong>Kategori:</strong> ${esc(item.category_label)} — ${esc(item.action_label)}</div>
          <div><strong>Akun / Agen:</strong> ${esc(item.account_handle)}</div>
          <div><strong>Target:</strong> ${esc(item.target_label)}</div>
          ${linkHtml}
          <div><strong>Status:</strong> <span class="logs-status-pill logs-status-${esc(item.status_norm)}">${esc(item.status_label)}</span></div>
          ${item.context_text ? `<div><strong>Konteks / Pesan Masuk:</strong><div style="background:#f8fafc;padding:10px;border-radius:10px;margin-top:4px;white-space:pre-wrap;">${esc(item.context_text)}</div></div>` : ''}
          ${item.detail_text ? `<div><strong>Aksi / Balasan:</strong><div style="background:#f0fdf4;padding:10px;border-radius:10px;margin-top:4px;white-space:pre-wrap;">${esc(item.detail_text)}</div></div>` : ''}
          ${item.error_text ? `<div><strong>Error / Catatan:</strong><div style="background:#fef2f2;color:#b91c1c;padding:10px;border-radius:10px;margin-top:4px;white-space:pre-wrap;">${esc(item.error_text)}</div></div>` : ''}
        `;
        modal.classList.add('is-open');
      }

      document.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-log-detail');
        if (btn) {
          try {
            openDetail(JSON.parse(btn.dataset.item || '{}'));
          } catch {}
        }
        if (e.target.closest('.js-close-log-modal') || e.target === modal) {
          modal?.classList.remove('is-open');
        }
      });

      async function refreshLogs(showToast) {
        try {
          const qs = window.location.search || '';
          const res = await fetch(apiUrl + qs, { headers: { Accept: 'application/json' } });
          if (!res.ok) return;
          const data = await res.json();
          if (!data || !data.ok) return;

          if (data.kpis) {
            const setText = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = String(v ?? 0); };
            setText('kpi-scroll-like', data.kpis.scroll_like_success);
            setText('kpi-scroll-like-fail', data.kpis.scroll_like_failed);
            setText('kpi-auto-dm', data.kpis.auto_dm_success);
            setText('kpi-campaign-agent', Number(data.kpis.campaign_dm_success || 0) + Number(data.kpis.agent_success || 0));
            setText('kpi-total-failed', data.kpis.total_failed);
          }

          if (tbody && Array.isArray(data.items)) {
            if (data.items.length === 0) {
              tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:36px 16px;color:var(--muted-text);">Belum ada catatan log yang cocok dengan filter saat ini.</td></tr>';
            } else {
              tbody.innerHTML = data.items.map((item) => {
                const targetUrlHtml = item.target_url
                  ? `<a href="${esc(item.target_url)}" target="_blank" rel="noopener noreferrer" style="font-size:11.5px;color:#15803d;word-break:break-all;">${esc(truncate(item.target_url, 38))} &nearr;</a>`
                  : '';
                const jsonAttr = esc(JSON.stringify(item));
                return `
                  <tr>
                    <td style="white-space:nowrap;font-size:12px;color:var(--muted-text);">${esc(item.timestamp_wib)}</td>
                    <td>
                      <span class="logs-cat-pill logs-cat-${esc(item.category)}">${esc(item.category_label)}</span>
                      <div style="font-size:12px;color:#475569;margin-top:4px;font-weight:500;">${esc(item.action_label)}</div>
                    </td>
                    <td style="white-space:nowrap;font-weight:600;color:#0f172a;">${esc(item.account_handle)}</td>
                    <td>
                      <div style="font-weight:600;color:#0f172a;">${esc(item.target_label)}</div>
                      ${targetUrlHtml}
                    </td>
                    <td style="max-width:340px;">
                      ${item.context_text ? `<div style="font-size:12px;color:#475569;margin-bottom:3px;">${esc(truncate(item.context_text, 90))}</div>` : ''}
                      ${item.detail_text ? `<div style="font-size:12.5px;color:#0f172a;">${esc(truncate(item.detail_text, 110))}</div>` : ''}
                      ${item.error_text ? `<div style="font-size:12px;color:#b91c1c;margin-top:3px;">${esc(truncate(item.error_text, 110))}</div>` : ''}
                    </td>
                    <td><span class="logs-status-pill logs-status-${esc(item.status_norm)}">${esc(item.status_label)}</span></td>
                    <td style="white-space:nowrap;"><button type="button" class="btn-secondary js-log-detail" data-item="${jsonAttr}" style="height:28px;padding:0 10px;font-size:11.5px;">Detail</button></td>
                  </tr>`;
              }).join('');
            }
          }

          if (showToast && window.Swal) {
            window.Swal.fire({
              toast: true,
              position: 'top-end',
              icon: 'success',
              title: 'Log diperbarui.',
              showConfirmButton: false,
              timer: 2000,
              timerProgressBar: true,
            });
          }
        } catch {}
      }

      document.querySelectorAll('.js-logs-refresh').forEach((btn) => {
        btn.addEventListener('click', () => refreshLogs(true));
      });

      autoBtn?.addEventListener('click', () => {
        autoEnabled = !autoEnabled;
        autoBtn.classList.toggle('is-on', autoEnabled);
        autoBtn.setAttribute('aria-pressed', autoEnabled ? 'true' : 'false');
        if (autoTimer) clearInterval(autoTimer);
        if (autoEnabled) {
          autoTimer = setInterval(() => {
            if (!document.hidden) refreshLogs(false);
          }, 10000);
        }
      });
    })();
  </script>
@endsection
