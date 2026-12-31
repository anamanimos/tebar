@extends('layouts.app')

@section('title', 'Log Aktivitas — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Log Aktivitas</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Log Aktivitas</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Engagement Warm-Up, Auto DM &amp; AI Agent</p>
    </div>
    <button type="button" class="btn-secondary js-logs-refresh" style="height:32px;padding:0 12px;font-size:12px;">Muat Ulang</button>
  </header>
@endsection

@section('content')
  @php
    $activeCat = $filters['category'] ?? 'all';
    $selectedCats = $filters['categories'] ?? [];
    $selectedStatuses = $filters['statuses'] ?? [];
    $selectedAccIds = $filters['account_ids'] ?? [];
    $activeDate = $filters['date_range'] ?? 'all';
    $activeQ = (string) ($filters['q'] ?? '');
    $activePerPage = (int) ($filters['per_page'] ?? 50);

    $totalLogs = (int) ($pagination['total'] ?? 0);
    $currentPage = (int) ($pagination['page'] ?? 1);
    $lastPage = max(1, (int) ($pagination['last_page'] ?? 1));
    $startRow = $totalLogs > 0 ? (($currentPage - 1) * $activePerPage) + 1 : 0;
    $endRow = min($totalLogs, $currentPage * $activePerPage);
    $rangeText = $totalLogs > 0 ? ($startRow === $endRow ? (string) $startRow : "{$startRow}\u{2013}{$endRow}") : '0';

    $catTabs = [
        'all' => 'Semua Aktivitas',
        'scroll_like' => 'Engagement & Warm-Up',
        'recurring_post' => 'Jadwal Berulang',
        'ig_automation' => 'Auto DM & Follower',
        'dm_campaign' => 'Campaign DM IG',
        'agent_run' => 'AI Agent',
    ];

    $igOptions = collect($igConnections ?? [])->map(fn ($c) => [
        'id' => (int) $c->id,
        'handle' => '@' . ($c->username ?: $c->session_name),
    ])->values()->all();
  @endphp

  <style>
    .logs-kpi-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 12px;
      margin-bottom: 16px;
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
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 14px 16px;
      box-shadow: var(--shadow-card);
    }
    .logs-kpi-label {
      font-size: 12px;
      font-weight: 600;
      color: var(--muted-text);
    }
    .logs-kpi-value {
      margin-top: 4px;
      font-family: var(--font-mono);
      font-size: 22px;
      font-weight: 700;
      letter-spacing: -0.4px;
      color: var(--heading);
    }
    .logs-kpi-sub {
      margin-top: 3px;
      font-size: 11.5px;
      color: var(--muted-text);
    }
    .logs-tabs {
      display: flex;
      align-items: center;
      gap: 4px;
      border-bottom: 1px solid var(--border);
      margin-bottom: 14px;
      overflow-x: auto;
    }
    .logs-tab {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 9px 14px;
      font-size: 13px;
      font-weight: 600;
      color: var(--muted-text);
      border-bottom: 2px solid transparent;
      white-space: nowrap;
      text-decoration: none;
      transition: color 140ms ease, border-color 140ms ease;
    }
    .logs-tab:hover {
      color: var(--heading);
    }
    .logs-tab.is-active {
      color: var(--primary);
      border-bottom-color: var(--primary);
    }
    .logs-warmup-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 10px;
      padding: 14px 16px;
    }
    .logs-warmup-item {
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 11px 13px;
      background: var(--surface-subtle);
      display: flex;
      flex-direction: column;
      gap: 5px;
    }
    .logs-warmup-item.is-active-rule {
      border-color: var(--border-blue-tint);
      background: var(--surface-blue-tint);
    }
    .logs-auto-btn.is-on {
      border-color: var(--border-blue-tint);
      background: var(--surface-blue-tint);
      color: var(--primary);
    }
  </style>

  <!-- Standard Header Bar -->
  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Log Aktivitas</h1>
          <span class="badge-type" id="logs-count-pill">{{ $totalLogs }} entri</span>
        </div>
        <p class="section-sub" id="logs-summary">Engagement &amp; Warm-Up (Scroll &amp; Auto-Like), Auto DM, Campaign DM IG, dan AI Agent.</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <button type="button" class="btn-secondary logs-auto-btn" id="logs-auto-toggle" aria-pressed="false" style="height:32px;padding:0 11px;font-size:12px;">
        <span>Auto-Refresh 10 dtk</span>
      </button>
      <button type="button" class="btn-secondary js-logs-refresh" style="height:32px;padding:0 11px;font-size:12px;">
        <span>Muat Ulang</span>
      </button>
      <a href="{{ route('automations.index') }}" class="btn-primary" style="height:32px;padding:0 13px;font-size:12.5px;">
        <span>Atur Automation</span>
      </a>
    </div>
  </div>

  <!-- Today KPI Strip -->
  <section class="logs-kpi-grid" aria-label="Ringkasan aktivitas hari ini">
    <div class="logs-kpi-card">
      <div class="logs-kpi-label">Warm-Up (Scroll &amp; Auto-Like)</div>
      <div class="logs-kpi-value" id="kpi-scroll-like">{{ $kpis['scroll_like_success'] }}</div>
      <div class="logs-kpi-sub">Like berhasil hari ini (<span id="kpi-scroll-like-fail">{{ $kpis['scroll_like_failed'] }}</span> gagal)</div>
    </div>
    <div class="logs-kpi-card">
      <div class="logs-kpi-label">Auto DM &amp; Follower</div>
      <div class="logs-kpi-value" id="kpi-auto-dm">{{ $kpis['auto_dm_success'] }}</div>
      <div class="logs-kpi-sub">Eksekusi berhasil hari ini</div>
    </div>
    <div class="logs-kpi-card">
      <div class="logs-kpi-label">Campaign DM IG &amp; AI Agent</div>
      <div class="logs-kpi-value" id="kpi-campaign-agent">{{ $kpis['campaign_dm_success'] + $kpis['agent_success'] }}</div>
      <div class="logs-kpi-sub">{{ $kpis['campaign_dm_success'] }} DM IG &middot; {{ $kpis['agent_success'] }} AI Agent</div>
    </div>
    <div class="logs-kpi-card">
      <div class="logs-kpi-label">Total Gagal / Error</div>
      <div class="logs-kpi-value" id="kpi-total-failed" style="{{ $kpis['total_failed'] > 0 ? 'color:#b91c1c;' : '' }}">{{ $kpis['total_failed'] }}</div>
      <div class="logs-kpi-sub">Seluruh modul hari ini</div>
    </div>
  </section>

  <!-- Warm-Up Account Quota Card -->
  @if (!empty($warmUpAccounts) && ($selectedCats === [] || in_array('scroll_like', $selectedCats, true)))
    <section class="card" style="margin-bottom:16px;" aria-label="Status Engagement Warm-Up per akun">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:13px 16px;border-bottom:1px solid var(--border-subtle);flex-wrap:wrap;">
        <div>
          <h2 style="margin:0;font-size:14px;font-weight:700;color:var(--heading);">Status Engagement &amp; Warm-Up (Scroll &amp; Auto-Like)</h2>
          <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Kuota like per jam, kuota harian, sumber scroll, dan jadwal eksekusi berikutnya tiap akun.</p>
        </div>
        <a href="{{ route('automations.index') }}" class="filter-clear-link" style="text-decoration:none;">Kelola Aturan Warm-Up &rarr;</a>
      </div>
      <div class="logs-warmup-grid" id="logs-warmup-grid">
        @foreach ($warmUpAccounts as $wu)
          <div class="logs-warmup-item {{ $wu['is_enabled'] ? 'is-active-rule' : '' }}">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
              <strong style="font-size:13px;color:var(--heading);">{{ $wu['handle'] }}</strong>
              @php
                $wuErr = trim((string) ($wu['last_error'] ?? ''));
                $wuBadgeCls = $wuErr !== '' ? ($wu['is_enabled'] ? 'warning' : 'danger') : ($wu['is_enabled'] ? 'connected' : 'offline');
              @endphp
              <span class="badge-status {{ $wuBadgeCls }}{{ $wuErr !== '' ? ' has-detail' : '' }}"@if($wuErr !== '') data-status-detail="{{ $wuErr }}" data-status-title="Alasan Error Warm-Up" role="button" tabindex="0"@endif>
                <span class="dot"></span>
                <span>{{ $wu['is_enabled'] ? 'Aktif' : ($wuErr !== '' ? 'Error / Nonaktif' : 'Nonaktif') }}</span>
                @if ($wuErr !== '')
                  <svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                @endif
              </span>
            </div>
            <div style="font-size:12px;color:var(--body);">
              Sumber: <strong>{{ $wu['source_label'] }}</strong> &middot; {{ $wu['active_hours'] }}
            </div>
            <div style="font-size:12px;color:var(--heading);font-family:var(--font-mono);">
              1 Jam: {{ $wu['likes_hour'] }}/{{ $wu['max_hour'] }} &middot; Hari Ini: {{ $wu['likes_day'] }}/{{ $wu['max_day'] }}
            </div>
            @if ($wu['next_run_wib'])
              <div style="font-size:11.5px;color:var(--muted-text);">Berikutnya: {{ $wu['next_run_wib'] }}</div>
            @endif
          </div>
        @endforeach
      </div>
    </section>
  @endif

  <!-- Underline Category Tabs -->
  <nav class="logs-tabs" aria-label="Kategori log">
    @foreach ($catTabs as $catKey => $catLabel)
      @php
        $tabUrl = $catKey === 'all'
            ? route('logs.index')
            : route('logs.index', ['category' => $catKey]);
      @endphp
      <a href="{{ $tabUrl }}" class="logs-tab js-log-cat-tab {{ $activeCat === $catKey && count($selectedCats) <= 1 ? 'is-active' : '' }}" data-cat="{{ $catKey }}">
        {{ $catLabel }}
      </a>
    @endforeach
  </nav>

  <!-- Standard Reusable TEBAR Filter Bar & Multiselect Modal -->
  @include('partials.filter-toolbar', [
    'searchId' => 'search-logs',
    'searchPlaceholder' => 'Cari akun, target, tautan post, pesan, error...',
    'modalTitle' => 'Filter Log Aktivitas',
  ])

  <!-- Standard TEBAR Table Card -->
  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="logs-table" @if(count($items) === 0) style="display:none;" @endif>
        <thead>
          <tr>
            <th>Waktu (WIB)</th>
            <th>Kategori &amp; Aksi</th>
            <th>Akun / Agen</th>
            <th>Target / Postingan</th>
            <th>Detail &amp; Konteks</th>
            <th>Status</th>
            <th class="col-actions"></th>
          </tr>
        </thead>
        <tbody id="logs-table-body">
          @foreach ($items as $item)
            @php
              $statusClass = match ($item['status_norm']) {
                  'success' => 'connected',
                  'failed' => 'danger',
                  default => 'warning',
              };
              $catClass = $item['category'] === 'scroll_like' ? 'badge-status info' : 'badge-type';
            @endphp
            <tr>
              <td style="white-space:nowrap;">
                <div class="connected-date">{{ $item['timestamp_wib'] }}</div>
              </td>
              <td>
                <span class="{{ $catClass }}">
                  @if ($item['category'] === 'scroll_like')<span class="dot"></span>@endif
                  <span>{{ $item['category_label'] }}</span>
                </span>
                <div style="font-size:12px;color:var(--muted-text);margin-top:4px;">{{ $item['action_label'] }}</div>
              </td>
              <td style="white-space:nowrap;font-weight:600;color:var(--heading);">{{ $item['account_handle'] }}</td>
              <td>
                <div style="font-weight:600;color:var(--heading);">{{ $item['target_label'] }}</div>
                @if (!empty($item['target_url']))
                  <a href="{{ $item['target_url'] }}" target="_blank" rel="noopener noreferrer" style="font-size:11.5px;color:var(--primary);text-decoration:underline;word-break:break-all;">
                    {{ \Illuminate\Support\Str::limit($item['target_url'], 38) }} &nearr;
                  </a>
                @endif
              </td>
              <td style="max-width:340px;">
                @if ($item['context_text'] !== '')
                  <div style="font-size:12px;color:var(--muted-text);margin-bottom:2px;">{{ \Illuminate\Support\Str::limit($item['context_text'], 90) }}</div>
                @endif
                @if ($item['detail_text'] !== '')
                  <div style="font-size:12.5px;color:var(--body);">{{ \Illuminate\Support\Str::limit($item['detail_text'], 110) }}</div>
                @elseif ($item['error_text'] !== '')
                  <span style="font-size:12px;color:var(--muted-text);">Lihat detail pada badge status</span>
                @endif
              </td>
              <td>
                @php
                  $errTxt = trim((string) ($item['error_text'] ?? ''));
                  $logCleanHandle = ltrim(trim((string) ($item['account_handle'] ?? '')), '@');
                  $logReloginUrl = ($item['category'] === 'ig_automation' && $item['status_norm'] === 'failed' && $logCleanHandle !== '')
                    ? route('akun.index', ['connect' => 'instagram', 'relogin' => $logCleanHandle])
                    : '';
                @endphp
                <span class="badge-status {{ $statusClass }}{{ $errTxt !== '' ? ' has-detail' : '' }}"@if($errTxt !== '') data-status-detail="{{ $errTxt }}" data-status-title="Alasan Gagal / Detail Error"@if($logReloginUrl !== '') data-relogin-url="{{ $logReloginUrl }}" data-relogin-ig-handle="{{ $logCleanHandle }}"@endif role="button" tabindex="0"@endif>
                  <span class="dot"></span>
                  <span>{{ $item['status_label'] }}</span>
                  @if ($errTxt !== '')
                    <svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                  @endif
                </span>
              </td>
              <td class="col-actions">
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
          @endforeach
        </tbody>
      </table>

      <div class="empty-state" id="logs-empty" @if(count($items) > 0) hidden @endif>
        <strong>Belum ada catatan log</strong>
        <span>Tidak ada aktivitas yang cocok dengan filter saat ini.</span>
      </div>
    </div>

    <div class="table-footer">
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        <span id="logs-footer-count">Menampilkan {{ $rangeText }} dari {{ $totalLogs }} entri log (Halaman {{ $currentPage }})</span>
      </div>

      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--muted-text);">
          <span>Per halaman</span>
          <select id="logs-per-page" class="field-control" style="width:76px;height:30px;padding:0 8px;font-size:12px;">
            @foreach ([25, 50, 100] as $pp)
              <option value="{{ $pp }}" {{ $activePerPage === $pp ? 'selected' : '' }}>{{ $pp }}</option>
            @endforeach
          </select>
        </label>

        <div class="posts-page-numbers" id="logs-page-numbers" role="navigation" aria-label="Halaman log" @if($lastPage <= 1) hidden @endif>
          @for ($p = 1; $p <= min($lastPage, 7); $p++)
            <button type="button" class="posts-page-btn {{ $p === $currentPage ? 'is-active' : '' }}" data-logs-page="{{ $p }}">{{ $p }}</button>
          @endfor
          @if ($lastPage > 7)
            <button type="button" class="posts-page-btn" data-logs-page="{{ $lastPage }}" title="Halaman terakhir">{{ $lastPage }}</button>
          @endif
        </div>
      </div>
    </div>
  </section>

  <!-- Detail Modal (Standard TEBAR .modal-backdrop / .modal-card) -->
  <div class="modal-backdrop" id="log-detail-modal" role="dialog" aria-modal="true" aria-labelledby="log-detail-title">
    <div class="modal-card" style="max-width:560px;">
      <div class="modal-head">
        <h3 id="log-detail-title">Detail Log Aktivitas</h3>
        <button type="button" class="btn-icon js-close-log-modal" style="width:30px;height:30px;" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" id="log-detail-body" style="gap:10px;font-size:13px;"></div>
      <div class="modal-foot">
        <button type="button" class="btn-secondary js-close-log-modal">Tutup</button>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const apiUrl = @json(route('api.logs.index'));
      const igConnections = @json($igOptions);

      const state = {
        category: @json($selectedCats),
        status: @json($selectedStatuses),
        account_id: @json(array_map('strval', $selectedAccIds)),
        date_range: @json($activeDate === 'all' ? [] : [$activeDate]),
        q: @json($activeQ),
        per_page: @json($activePerPage),
        page: @json($currentPage),
      };

      const categoryLabels = {
        scroll_like: 'Engagement & Warm-Up',
        recurring_post: 'Jadwal Berulang',
        ig_automation: 'Auto DM & Follower',
        dm_campaign: 'Campaign DM IG',
        agent_run: 'AI Agent',
      };
      const statusLabels = {
        success: 'Berhasil',
        failed: 'Gagal / Error',
        skipped: 'Dilewati / Handoff',
      };
      const dateLabels = {
        today: 'Hari Ini (WIB)',
        '7d': '7 Hari Terakhir',
        '30d': '30 Hari Terakhir',
      };

      const openFilterBtn = document.getElementById('btn-open-filter');
      const badgeEl = document.getElementById('filter-count-badge');
      const chipsEl = document.getElementById('active-filter-chips');
      const filterModal = document.getElementById('multiselect-filter-modal');
      const sectionsEl = document.getElementById('filter-modal-sections');
      const searchInput = document.getElementById('search-logs');
      const perPageSelect = document.getElementById('logs-per-page');
      const tableEl = document.getElementById('logs-table');
      const tbodyEl = document.getElementById('logs-table-body');
      const emptyEl = document.getElementById('logs-empty');
      const countPill = document.getElementById('logs-count-pill');
      const footerCount = document.getElementById('logs-footer-count');
      const pageNumbersEl = document.getElementById('logs-page-numbers');
      const detailModal = document.getElementById('log-detail-modal');
      const detailBody = document.getElementById('log-detail-body');
      const autoBtn = document.getElementById('logs-auto-toggle');

      if (searchInput && state.q) {
        searchInput.value = state.q;
      }

      let draft = {};
      let autoEnabled = false;
      let autoTimer = null;
      let searchDebounce = null;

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

      function buildQueryParams() {
        const params = new URLSearchParams();
        if (state.category.length) params.set('category', state.category.join(','));
        if (state.status.length) params.set('status', state.status.join(','));
        if (state.account_id.length) params.set('account_id', state.account_id.join(','));
        if (state.date_range.length) params.set('date_range', state.date_range[0]);
        if (state.q.trim() !== '') params.set('q', state.q.trim());
        if (Number(state.per_page) !== 50) params.set('per_page', String(state.per_page));
        if (Number(state.page) > 1) params.set('page', String(state.page));
        return params.toString();
      }

      function syncUrlAndTabs() {
        const qs = buildQueryParams();
        const nextUrl = window.location.pathname + (qs ? '?' + qs : '');
        window.history.replaceState({}, '', nextUrl);

        const activeTabKey = state.category.length === 1 ? state.category[0] : (state.category.length === 0 ? 'all' : '');
        document.querySelectorAll('.js-log-cat-tab').forEach((tab) => {
          tab.classList.toggle('is-active', tab.dataset.cat === activeTabKey);
        });
      }

      function renderFilterChips() {
        const chips = [];
        state.category.forEach((v) => chips.push({ grp: 'category', val: v, label: categoryLabels[v] || v }));
        state.status.forEach((v) => chips.push({ grp: 'status', val: v, label: statusLabels[v] || v }));
        state.account_id.forEach((v) => {
          const found = igConnections.find((c) => String(c.id) === String(v));
          chips.push({ grp: 'account_id', val: v, label: found ? found.handle : `Akun #${v}` });
        });
        state.date_range.forEach((v) => chips.push({ grp: 'date_range', val: v, label: dateLabels[v] || v }));

        const total = chips.length;
        if (openFilterBtn) openFilterBtn.classList.toggle('has-filters', total > 0);
        if (badgeEl) {
          badgeEl.textContent = String(total);
          badgeEl.hidden = total === 0;
        }
        if (chipsEl) {
          chipsEl.hidden = total === 0;
          chipsEl.innerHTML = chips.map((c) => `
            <button type="button" class="active-chip" data-chip-grp="${esc(c.grp)}" data-chip-val="${esc(c.val)}" title="Hapus filter">
              <span>${esc(c.label)}</span>
              <span>&times;</span>
            </button>
          `).join('');
        }
      }

      function renderFilterModalSections() {
        if (!sectionsEl) return;
        const groups = [
          {
            key: 'category',
            title: 'Kategori Aktivitas',
            multi: true,
            options: Object.entries(categoryLabels).map(([k, label]) => ({ key: k, label })),
          },
          {
            key: 'status',
            title: 'Status Eksekusi',
            multi: true,
            options: Object.entries(statusLabels).map(([k, label]) => ({ key: k, label })),
          },
          {
            key: 'date_range',
            title: 'Rentang Waktu',
            multi: false,
            options: Object.entries(dateLabels).map(([k, label]) => ({ key: k, label })),
          },
        ];

        if (igConnections.length > 0) {
          groups.push({
            key: 'account_id',
            title: 'Akun Instagram',
            multi: true,
            options: igConnections.map((c) => ({ key: String(c.id), label: c.handle })),
          });
        }

        sectionsEl.innerHTML = groups.map((g) => `
          <div class="filter-modal-section">
            <div class="filter-section-head">
              <span class="filter-section-title">${esc(g.title)}</span>
              ${(draft[g.key] || []).length > 0 ? `<button type="button" class="filter-clear-link js-clear-section" data-grp="${esc(g.key)}">Reset</button>` : ''}
            </div>
            <div class="filter-options-grid">
              ${g.options.map((o) => {
                const checked = (draft[g.key] || []).includes(o.key);
                return `
                  <label class="filter-check-pill ${checked ? 'checked' : ''}">
                    <input type="${g.multi ? 'checkbox' : 'radio'}" name="fgrp_${esc(g.key)}" data-fgrp="${esc(g.key)}" value="${esc(o.key)}" ${checked ? 'checked' : ''} />
                    <span>${esc(o.label)}</span>
                  </label>`;
              }).join('')}
            </div>
          </div>
        `).join('');

        sectionsEl.querySelectorAll('input').forEach((inp) => {
          inp.addEventListener('change', () => {
            const grp = inp.dataset.fgrp;
            if (inp.type === 'radio') {
              draft[grp] = inp.checked ? [inp.value] : [];
            } else {
              const cur = new Set(draft[grp] || []);
              if (inp.checked) cur.add(inp.value);
              else cur.delete(inp.value);
              draft[grp] = Array.from(cur);
            }
            renderFilterModalSections();
          });
        });

        sectionsEl.querySelectorAll('.js-clear-section').forEach((btn) => {
          btn.addEventListener('click', () => {
            draft[btn.dataset.grp] = [];
            renderFilterModalSections();
          });
        });
      }

      async function fetchLogs(showToast = false) {
        syncUrlAndTabs();
        renderFilterChips();
        const qs = buildQueryParams();
        try {
          const res = await fetch(apiUrl + (qs ? '?' + qs : ''), { headers: { Accept: 'application/json' } });
          if (!res.ok) return;
          const data = await res.json();
          if (!data || !data.ok) return;

          if (data.kpis) {
            const setText = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = String(v ?? 0); };
            setText('kpi-scroll-like', data.kpis.scroll_like_success);
            setText('kpi-scroll-like-fail', data.kpis.scroll_like_failed);
            setText('kpi-auto-dm', data.kpis.auto_dm_success);
            setText('kpi-campaign-agent', Number(data.kpis.campaign_dm_success || 0) + Number(data.kpis.agent_success || 0));
            const failEl = document.getElementById('kpi-total-failed');
            if (failEl) {
              failEl.textContent = String(data.kpis.total_failed ?? 0);
              failEl.style.color = Number(data.kpis.total_failed || 0) > 0 ? '#b91c1c' : '';
            }
          }

          const items = Array.isArray(data.items) ? data.items : [];
          const pg = data.pagination || { page: 1, per_page: 50, total: items.length, last_page: 1 };

          if (countPill) countPill.textContent = `${pg.total} entri`;
          if (footerCount) {
            const start = pg.total > 0 ? ((pg.page - 1) * pg.per_page) + 1 : 0;
            const end = Math.min(pg.total, pg.page * pg.per_page);
            const rangeStr = pg.total > 0 ? (start === end ? String(start) : `${start}\u2013${end}`) : '0';
            footerCount.textContent = `Menampilkan ${rangeStr} dari ${pg.total} entri log (Halaman ${pg.page})`;
          }

          if (pageNumbersEl) {
            if (pg.last_page <= 1) {
              pageNumbersEl.hidden = true;
              pageNumbersEl.innerHTML = '';
            } else {
              pageNumbersEl.hidden = false;
              let btns = '';
              for (let p = 1; p <= Math.min(pg.last_page, 7); p++) {
                btns += `<button type="button" class="posts-page-btn ${p === pg.page ? 'is-active' : ''}" data-logs-page="${p}">${p}</button>`;
              }
              if (pg.last_page > 7) {
                btns += `<button type="button" class="posts-page-btn" data-logs-page="${pg.last_page}">${pg.last_page}</button>`;
              }
              pageNumbersEl.innerHTML = btns;
            }
          }

          if (tableEl && tbodyEl && emptyEl) {
            if (items.length === 0) {
              tableEl.style.display = 'none';
              emptyEl.hidden = false;
              tbodyEl.innerHTML = '';
            } else {
              tableEl.style.display = '';
              emptyEl.hidden = true;
              tbodyEl.innerHTML = items.map((item) => {
                const statusClass = item.status_norm === 'success' ? 'connected' : (item.status_norm === 'failed' ? 'danger' : 'warning');
                const catHtml = item.category === 'scroll_like'
                  ? `<span class="badge-status info"><span class="dot"></span><span>${esc(item.category_label)}</span></span>`
                  : `<span class="badge-type">${esc(item.category_label)}</span>`;
                const linkHtml = item.target_url
                  ? `<a href="${esc(item.target_url)}" target="_blank" rel="noopener noreferrer" style="font-size:11.5px;color:var(--primary);text-decoration:underline;word-break:break-all;">${esc(truncate(item.target_url, 38))} &nearr;</a>`
                  : '';
                const jsonAttr = esc(JSON.stringify(item));
                const errDetail = String(item.error_text || '').trim();
                const cleanLogHandle = String(item.account_handle || '').replace(/^@+/, '').trim();
                const reloginAttr = (item.category === 'ig_automation' && item.status_norm === 'failed' && cleanLogHandle)
                  ? ` data-relogin-url="/akun?connect=instagram&relogin=${encodeURIComponent(cleanLogHandle)}" data-relogin-ig-handle="${esc(cleanLogHandle)}"`
                  : '';
                const infoSvg = errDetail ? '<svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>' : '';
                const detAttrs = errDetail ? ` data-status-detail="${esc(errDetail)}" data-status-title="Alasan Gagal / Detail Error"${reloginAttr} role="button" tabindex="0"` : '';
                return `
                  <tr>
                    <td style="white-space:nowrap;"><div class="connected-date">${esc(item.timestamp_wib)}</div></td>
                    <td>
                      ${catHtml}
                      <div style="font-size:12px;color:var(--muted-text);margin-top:4px;">${esc(item.action_label)}</div>
                    </td>
                    <td style="white-space:nowrap;font-weight:600;color:var(--heading);">${esc(item.account_handle)}</td>
                    <td>
                      <div style="font-weight:600;color:var(--heading);">${esc(item.target_label)}</div>
                      ${linkHtml}
                    </td>
                    <td style="max-width:340px;">
                      ${item.context_text ? `<div style="font-size:12px;color:var(--muted-text);margin-bottom:2px;">${esc(truncate(item.context_text, 90))}</div>` : ''}
                      ${item.detail_text ? `<div style="font-size:12.5px;color:var(--body);">${esc(truncate(item.detail_text, 110))}</div>` : (errDetail ? `<span style="font-size:12px;color:var(--muted-text);">Lihat detail pada badge status</span>` : '')}
                    </td>
                    <td>
                      <span class="badge-status ${statusClass}${errDetail ? ' has-detail' : ''}"${detAttrs}><span class="dot"></span><span>${esc(item.status_label)}</span>${infoSvg}</span>
                    </td>
                    <td class="col-actions">
                      <button type="button" class="btn-secondary js-log-detail" data-item="${jsonAttr}" style="height:28px;padding:0 10px;font-size:11.5px;">Detail</button>
                    </td>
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

      function openDetail(item) {
        if (!detailModal || !detailBody || !item) return;
        const statusClass = item.status_norm === 'success' ? 'connected' : (item.status_norm === 'failed' ? 'danger' : 'warning');
        const linkHtml = item.target_url
          ? `<div><a href="${esc(item.target_url)}" target="_blank" rel="noopener noreferrer" style="color:var(--primary);text-decoration:underline;word-break:break-all;">${esc(item.target_url)} &nearr;</a></div>`
          : '';
        detailBody.innerHTML = `
          <div><strong>Waktu:</strong> ${esc(item.timestamp_wib)}</div>
          <div><strong>Kategori:</strong> ${esc(item.category_label)} &mdash; ${esc(item.action_label)}</div>
          <div><strong>Akun / Agen:</strong> ${esc(item.account_handle)}</div>
          <div><strong>Target:</strong> ${esc(item.target_label)}</div>
          ${linkHtml}
          <div><strong>Status:</strong> <span class="badge-status ${statusClass}"><span class="dot"></span><span>${esc(item.status_label)}</span></span></div>
          ${item.context_text ? `<div><strong>Konteks / Pesan Masuk:</strong><div style="background:var(--surface-subtle);border:1px solid var(--border-subtle);padding:10px;border-radius:8px;margin-top:4px;white-space:pre-wrap;">${esc(item.context_text)}</div></div>` : ''}
          ${item.detail_text ? `<div><strong>Aksi / Balasan:</strong><div style="background:var(--surface-blue-tint);border:1px solid var(--border-blue-tint);padding:10px;border-radius:8px;margin-top:4px;white-space:pre-wrap;">${esc(item.detail_text)}</div></div>` : ''}
          ${item.error_text ? `<div><strong>Error / Catatan:</strong><div style="background:#fee2e2;color:#b91c1c;padding:10px;border-radius:8px;margin-top:4px;white-space:pre-wrap;">${esc(item.error_text)}</div></div>` : ''}
        `;
        detailModal.classList.add('open');
      }

      // Filter Modal Triggers
      openFilterBtn?.addEventListener('click', () => {
        draft = {
          category: state.category.slice(),
          status: state.status.slice(),
          account_id: state.account_id.slice(),
          date_range: state.date_range.slice(),
        };
        renderFilterModalSections();
        filterModal?.classList.add('open');
      });

      document.getElementById('btn-close-filter-modal')?.addEventListener('click', () => filterModal?.classList.remove('open'));
      document.getElementById('btn-cancel-filter')?.addEventListener('click', () => filterModal?.classList.remove('open'));
      document.getElementById('btn-reset-filters')?.addEventListener('click', () => {
        state.category = [];
        state.status = [];
        state.account_id = [];
        state.date_range = [];
        state.page = 1;
        filterModal?.classList.remove('open');
        fetchLogs(false);
      });
      document.getElementById('btn-apply-filter')?.addEventListener('click', () => {
        state.category = (draft.category || []).slice();
        state.status = (draft.status || []).slice();
        state.account_id = (draft.account_id || []).slice();
        state.date_range = (draft.date_range || []).slice();
        state.page = 1;
        filterModal?.classList.remove('open');
        fetchLogs(false);
      });

      chipsEl?.addEventListener('click', (e) => {
        const chip = e.target.closest('.active-chip');
        if (!chip) return;
        const grp = chip.dataset.chipGrp;
        const val = chip.dataset.chipVal;
        state[grp] = (state[grp] || []).filter((x) => String(x) !== String(val));
        state.page = 1;
        fetchLogs(false);
      });

      searchInput?.addEventListener('input', () => {
        clearTimeout(searchDebounce);
        searchDebounce = setTimeout(() => {
          state.q = searchInput.value.trim();
          state.page = 1;
          fetchLogs(false);
        }, 250);
      });

      perPageSelect?.addEventListener('change', () => {
        state.per_page = Number(perPageSelect.value || 50);
        state.page = 1;
        fetchLogs(false);
      });

      document.addEventListener('click', (e) => {
        const pageBtn = e.target.closest('[data-logs-page]');
        if (pageBtn) {
          state.page = Number(pageBtn.dataset.logsPage || 1);
          fetchLogs(false);
          return;
        }
        const detailBtn = e.target.closest('.js-log-detail');
        if (detailBtn) {
          try { openDetail(JSON.parse(detailBtn.dataset.item || '{}')); } catch {}
          return;
        }
        if (e.target.closest('.js-close-log-modal') || e.target === detailModal) {
          detailModal?.classList.remove('open');
        }
      });

      document.querySelectorAll('.js-logs-refresh').forEach((btn) => {
        btn.addEventListener('click', () => fetchLogs(true));
      });

      autoBtn?.addEventListener('click', () => {
        autoEnabled = !autoEnabled;
        autoBtn.classList.toggle('is-on', autoEnabled);
        autoBtn.setAttribute('aria-pressed', autoEnabled ? 'true' : 'false');
        if (autoTimer) clearInterval(autoTimer);
        if (autoEnabled) {
          autoTimer = setInterval(() => {
            if (!document.hidden) fetchLogs(false);
          }, 10000);
        }
      });

      renderFilterChips();
    })();
  </script>
@endsection
