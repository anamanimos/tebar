@extends('layouts.app')

@section('title', 'Daftar Posts — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Posts</span>
@endsection

@section('mobile-header')
  @php
    $posts = $payload['posts'] ?? [];
    $publishedCount = count(array_filter($posts, fn ($p) => $p['status'] === 'published'));
  @endphp
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Posts</h1>
      <div style="display:flex;align-items:center;gap:6px;margin-top:4px;">
        <span class="badge-type">/v1/posts</span>
        <span class="badge-status connected">
          <span class="dot"></span>
          <span id="mobile-posts-published">{{ $publishedCount }} terbit</span>
        </span>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:8px;">
      <a href="{{ route('posts.bulk') }}" class="btn-secondary" style="height:32px;padding:0 11px;font-size:12px;">
        <span>Bulk Post</span>
      </a>
      <a href="{{ route('posts.create') }}" class="btn-primary">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span>Buat Post</span>
      </a>
    </div>
  </header>
@endsection

@section('content')
  @php
    $posts = $payload['posts'] ?? [];
    $total = count($posts);
    $publishedCount = count(array_filter($posts, fn ($p) => $p['status'] === 'published'));
    $currentPageNum = (int) ($payload['page'] ?? 1);
    $startRow = (int) ($payload['start_row'] ?? ($total > 0 ? 1 : 0));
    $endRow = (int) ($payload['end_row'] ?? $total);
    $totalLabel = (string) ($payload['total_label'] ?? $total);
    $rangeText = $total > 0 ? ($startRow === $endRow ? (string) $startRow : "{$startRow}\u{2013}{$endRow}") : '0';
  @endphp

  <!-- Section Header promoted to replace duplicate page title + action buttons -->
  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Daftar Post</h1>
          <span class="badge-type" id="posts-count-pill">{{ $totalLabel }} post</span>
        </div>
        <p class="section-sub" id="posts-summary">Menampilkan {{ $rangeText }} dari {{ $totalLabel }} post (Halaman {{ $currentPageNum }}) &middot; Sumber: {{ $payload['endpoint'] }}</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:10px;">
      <span style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--success-text);">
        <span style="width:7px;height:7px;border-radius:9999px;background:var(--success-dot);"></span>
        <span id="posts-ratio-text">{{ $publishedCount }}/{{ $total }} publish</span>
      </span>
      <a href="{{ route('posts.export') }}" class="btn-secondary" style="height:32px;padding:0 11px;font-size:12px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        <span>CSV</span>
      </a>
      <button type="button" class="btn-secondary" id="btn-open-bulk-schedule" style="height:32px;padding:0 11px;font-size:12px;" title="Atur ulang jadwal secara massal untuk semua post yang masih berstatus Terjadwal">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <span>Bulk Schedule</span>
      </button>
      <button type="button" class="btn-secondary" id="btn-posts-local-drafts" style="height:32px;padding:0 11px;font-size:12px;">
        <span>Draft Lokal (<span id="posts-local-drafts-count">{{ $localDraftsCount ?? 0 }}</span>)</span>
      </button>
      <a href="{{ route('posts.bulk') }}" class="btn-secondary" id="btn-open-bulk-post" style="height:32px;padding:0 12px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
        <span>Bulk Post</span>
      </a>
      <a href="{{ route('posts.create') }}" class="btn-primary" id="btn-open-create-post" style="height:32px;padding:0 13px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span>Buat Post</span>
      </a>
    </div>
  </div>

  @if ($payload['source'] === 'live_error' && $payload['error'])
    <div class="api-notice is-error" role="alert">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span>
          <strong>Gagal memuat dari <code>{{ $payload['endpoint'] }}</code></strong> —
          <code>{{ $payload['error']['code'] }}</code>: {{ $payload['error']['message'] }}
        </span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Perbarui API Key</button>
    </div>
  @elseif ($payload['source'] === 'unconfigured')
    <div class="api-notice">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <span>
          Belum ada <code>TEBAR_API_KEY</code>. Isi di file <code>.env</code> atau klik <strong>Set API Key</strong> untuk mengambil post dari <code>GET {{ $payload['endpoint'] }}</code>.
        </span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Set API Key</button>
    </div>
  @endif

  <!-- Standard Filter Bar & Multiselect Modal -->
  @include('partials.filter-toolbar', [
    'searchId' => 'search-posts',
    'searchPlaceholder' => 'Cari isi post atau akun...',
    'modalTitle' => 'Filter Daftar Post',
  ])

  <!-- Bulk Action Bar (appears when unpublished rows are checked) -->
  <div class="card gallery-bulk-bar has-selection" id="posts-bulk-bar" hidden>
    <div class="gallery-bulk-left">
      <span id="posts-bulk-selected-count" style="font-size:12.5px;font-weight:600;color:var(--foreground);">0 post dipilih</span>
      <button type="button" class="filter-clear-link" id="btn-posts-bulk-clear">Batal pilih</button>
    </div>
    <div class="gallery-bulk-right">
      <button type="button" class="btn-secondary" id="btn-posts-bulk-schedule-selected" style="height:32px;padding:0 12px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <span>Bulk Schedule Terpilih</span>
      </button>
      <button type="button" class="btn-danger-outline" id="btn-posts-bulk-cancel">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        <span>Batalkan Terpilih</span>
      </button>
    </div>
  </div>

  <!-- Posts Table Card -->
  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="posts-table" @if($total === 0) style="display:none;" @endif>
        <thead>
          <tr>
            <th style="width:38px;">
              <input
                type="checkbox"
                id="posts-select-all"
                aria-label="Pilih semua post belum terpublish"
                style="width:15px;height:15px;accent-color:var(--primary);cursor:pointer;vertical-align:middle;"
              />
            </th>
            <th class="sortable" data-post-sort="display_name">
              <span class="th-inner">
                <span>Akun</span>
                <span class="sort-indicator" data-post-sort-icon="display_name">&#8597;</span>
              </span>
            </th>
            <th class="sortable" data-post-sort="content">
              <span class="th-inner">
                <span>Post</span>
                <span class="sort-indicator" data-post-sort-icon="content">&#8597;</span>
              </span>
            </th>
            <th class="sortable" data-post-sort="status">
              <span class="th-inner">
                <span>Status</span>
                <span class="sort-indicator" data-post-sort-icon="status">&#8597;</span>
              </span>
            </th>
            <th class="sortable" data-post-sort="scheduled_ts">
              <span class="th-inner">
                <span>Jadwal Terbit</span>
                <span class="sort-indicator" data-post-sort-icon="scheduled_ts">&#8597;</span>
              </span>
            </th>
            <th class="col-actions" aria-label="Aksi"></th>
          </tr>
        </thead>
        <tbody id="posts-tbody">
          @foreach ($posts as $post)
            <tr>
              <td style="width:38px;">
                <input
                  type="checkbox"
                  class="post-row-check"
                  data-post-row-id="{{ $post['id'] }}"
                  aria-label="Pilih post untuk dibatalkan"
                  style="width:15px;height:15px;accent-color:var(--primary);vertical-align:middle;{{ ! empty($post['can_cancel']) ? 'cursor:pointer;' : 'opacity:0.35;cursor:not-allowed;' }}"
                  @disabled(empty($post['can_cancel']))
                  @if(empty($post['can_cancel'])) title="Hanya post Terjadwal atau Draft yang bisa dibatalkan" @endif
                />
              </td>
              <td>
                <div class="akun-cell">
                  <div class="akun-avatar-wrap">
                    <div class="akun-avatar">
                      <img src="{{ $post['avatar_url'] }}" alt="Avatar {{ $post['display_name'] }}" onerror="this.onerror=null;this.src='{{ $post['fallback_avatar'] }}';" />
                    </div>
                    <span class="avatar-platform-badge {{ $post['platform_css'] }}" data-platform-icon="{{ $post['platform'] }}" title="{{ $post['platform_label'] }}"></span>
                  </div>
                  <div class="akun-info">
                    <span class="akun-name">{{ $post['display_name'] }}</span>
                    <span class="akun-username">{{ $post['username'] }}</span>
                  </div>
                </div>
              </td>
              <td>
                <div class="post-cell">
                  @if ($post['thumb_url'])
                    <img class="post-thumb" src="{{ $post['thumb_url'] }}" alt="Media post" />
                  @endif
                  <div class="post-body-col">
                    <span class="post-excerpt">{{ $post['content'] !== '' ? $post['content'] : '(Tanpa teks)' }}</span>
                    <div class="post-meta-row">
                      <span class="post-type-chip">{{ $post['type_label'] }}</span>
                      @if (! empty($post['publish_via_label']))
                        <span class="post-type-chip" style="{{ ($post['publish_via'] ?? '') === 'gowa' ? 'background:#ecfdf5;color:#047857;border-color:#a7f3d0;' : 'background:#eef2ff;color:#4338ca;border-color:#c7d2fe;' }}">{{ $post['publish_via_label'] }}</span>
                      @endif
                      @if (! empty($post['schedule_interval_label']))
                        <span class="post-type-chip">{{ $post['schedule_interval_label'] }}</span>
                      @endif
                    </div>
                  </div>
                </div>
              </td>
              <td>
                <span class="badge-status {{ $post['badge_class'] }}">
                  <span class="dot"></span>
                  <span>{{ $post['status_label'] }}</span>
                </span>
              </td>
              <td>
                <div class="connected-date">{{ $post['scheduled_at_formatted'] }}</div>
                <div class="connected-ago">{{ $post['scheduled_at_relative'] }}</div>
              </td>
              <td class="col-actions">
                <button
                  type="button"
                  class="action-dropdown-trigger"
                  data-action-trigger="{{ $post['id'] }}"
                  aria-haspopup="menu"
                  aria-expanded="false"
                  aria-label="Menu aksi"
                >
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
                </button>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <div class="empty-state" id="posts-empty" @if($total > 0) hidden @endif>
        <strong>{{ $payload['source'] === 'unconfigured' ? 'Belum ada koneksi Tebar API' : ($payload['source'] === 'live_error' ? 'Gagal memuat data post' : 'Tidak ada post ditemukan') }}</strong>
        <span>
          @if ($payload['source'] === 'unconfigured')
            Klik tombol <strong>Hubungkan API Key</strong> atau isi <code>TEBAR_API_KEY</code> di <code>.env</code> untuk memuat daftar post dari <code>GET {{ $payload['endpoint'] }}</code>.
          @else
            Tidak ada post yang cocok dengan filter atau belum ada post tersimpan.
          @endif
        </span>
      </div>
    </div>

    <div class="table-footer">
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        <span id="posts-footer-count">Menampilkan {{ $rangeText }} dari {{ $totalLabel }} post (Halaman {{ $currentPageNum }})</span>
        <span class="font-mono" id="posts-updated-label" style="color:var(--subtle-text);">Diperbarui {{ $payload['fetched_at'] }}</span>
      </div>

      @php
        $currentPage = (int) ($payload['page'] ?? 1);
        $knownPages = max(1, (int) ($payload['known_pages'] ?? 1));
        $hasMorePages = ! empty($payload['has_more_pages']);
      @endphp
      <div id="posts-pagination-controls" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;" @if($total === 0 && $knownPages <= 1 && !$hasMorePages) hidden @endif>
        <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--muted-text);">
          <span>Per halaman</span>
          <select id="posts-per-page" class="field-control" style="width:88px;height:30px;padding:0 8px;font-size:12px;">
            @foreach ([25, 50, 100] as $optLimit)
              <option value="{{ $optLimit }}" {{ (string) ($payload['limit'] ?? 50) === (string) $optLimit ? 'selected' : '' }}>{{ $optLimit }}</option>
            @endforeach
            <option value="all" {{ (string) ($payload['limit'] ?? 50) === 'all' ? 'selected' : '' }}>Semua</option>
          </select>
        </label>

        <div class="posts-page-numbers" id="posts-page-numbers" role="navigation" aria-label="Halaman post">
          @for ($p = 1; $p <= min($knownPages, 5); $p++)
            <button type="button" class="posts-page-btn {{ $p === $currentPage ? 'is-active' : '' }}" data-posts-page="{{ $p }}">{{ $p }}</button>
          @endfor
          @if ($knownPages > 5 || $hasMorePages)
            <button type="button" class="posts-page-btn" data-posts-page="{{ min($knownPages, 5) + 1 }}" title="Halaman berikutnya">...</button>
          @endif
        </div>
      </div>
    </div>
  </section>

  <!-- Shared Floating Row Action Dropdown Menu -->
  <div class="action-dropdown-menu" id="row-action-menu" role="menu"></div>

  <!-- Modal Edit / Duplikat Post -->
  <div class="modal-backdrop" id="post-action-modal" role="dialog" aria-modal="true" aria-labelledby="post-modal-title">
    <div class="modal-card">
      <div class="modal-head">
        <h3 id="post-modal-title">Edit Post</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-post-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="post-action-form">
        <input type="hidden" id="post-modal-mode" value="edit" />
        <input type="hidden" id="post-modal-id" value="" />
        <div class="modal-body">
          <div class="field-group">
            <label for="post-modal-content">Isi Post / Caption</label>
            <textarea id="post-modal-content" class="field-control textarea-control" placeholder="Tulis konten post..."></textarea>
          </div>
          <div class="field-group">
            <label for="post-modal-schedule">Jadwal Terbit (WIB, kosongkan untuk draft/langsung)</label>
            <input type="datetime-local" id="post-modal-schedule" class="field-control" />
          </div>
        </div>
        <div class="modal-foot">
          <button type="button" class="btn-secondary" id="btn-cancel-post-modal">Batal</button>
          <button type="submit" class="btn-primary" id="post-modal-submit">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Bulk Schedule / Jadwal Ulang Massal -->
  <div class="modal-backdrop" id="posts-bulk-schedule-modal" role="dialog" aria-modal="true" aria-labelledby="posts-bulk-sched-title">
    <div class="modal-card" style="max-width:540px;">
      <div class="modal-head">
        <h3 id="posts-bulk-sched-title">Bulk Schedule (Jadwalkan Ulang Massal)</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-posts-bulk-sched" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="posts-bulk-schedule-form">
        <div class="modal-body" style="gap:12px;">
          <div class="field-group">
            <label for="bulk-sched-scope">Target Post</label>
            <select id="bulk-sched-scope" class="field-control">
              <option value="all_scheduled">Semua post yang masih Terjadwal (lintas halaman &amp; sesuai filter aktif)</option>
              <option value="selected">Hanya post yang sedang dicentang (<span id="bulk-sched-sel-count-opt">0</span> post)</option>
            </select>
            <div id="bulk-sched-scope-note" style="font-size:11.5px;color:var(--muted-text);margin-top:4px;"></div>
          </div>

          <div class="field-group">
            <label for="bulk-sched-start-at">Waktu Mulai Baru (WIB)</label>
            <input type="datetime-local" id="bulk-sched-start-at" class="field-control" required />
          </div>

          <div class="field-group">
            <label for="bulk-sched-interval-min">Jeda Interval Antar Post (Acak Min s/d Maks)</label>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
              <input type="number" id="bulk-sched-interval-min" class="field-control" min="1" max="10080" value="1" style="width:82px;flex:1;" />
              <span style="font-size:12px;color:var(--muted-text);font-weight:600;">s/d</span>
              <input type="number" id="bulk-sched-interval-max" class="field-control" min="1" max="10080" value="2" style="width:82px;flex:1;" />
              <select id="bulk-sched-interval-unit" class="field-control" style="flex:1.2;">
                <option value="hours" selected>Jam</option>
                <option value="minutes">Menit</option>
              </select>
            </div>
            <span style="font-size:11px;color:var(--muted-text);">Samakan angka Min dan Maks jika ingin jeda tetap.</span>
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div class="field-group">
              <label for="bulk-sched-dist-mode">Pola Jadwal</label>
              <select id="bulk-sched-dist-mode" class="field-control">
                <option value="per_account" selected>Per Akun Sejajar (tiap akun berinterval)</option>
                <option value="sequential">Berurutan Global (semua antrean 1 jalur)</option>
              </select>
            </div>
            <div class="field-group">
              <label for="bulk-sched-order-mode">Urutan Post</label>
              <select id="bulk-sched-order-mode" class="field-control">
                <option value="existing" selected>Urutan Jadwal Lama</option>
                <option value="random">Acak Urutan</option>
              </select>
            </div>
          </div>

          <div class="api-notice" style="margin:0;background:#f8fafc;border-color:#cbd5e1;color:#334155;">
            <div class="api-notice-left">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
              <span id="bulk-sched-preview-summary" style="font-size:12px;">Siap menjadwalkan ulang post terjadwal.</span>
            </div>
          </div>
        </div>
        <div class="modal-foot">
          <button type="button" class="btn-secondary" id="btn-cancel-posts-bulk-sched">Batal</button>
          <button type="submit" class="btn-primary" id="btn-submit-posts-bulk-sched">Terapkan Jadwal Baru</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Draft Lokal (Satuan & Bulk) -->
  <div class="modal-backdrop" id="posts-local-drafts-modal" role="dialog" aria-modal="true" aria-labelledby="posts-drafts-modal-title">
    <div class="modal-card" style="max-width:640px;">
      <div class="modal-head">
        <h3 id="posts-drafts-modal-title">Draft Lokal Tersimpan</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-posts-drafts" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" id="posts-local-drafts-list" style="max-height:420px;overflow-y:auto;gap:10px;">
        <div style="font-size:12.5px;color:var(--muted-text);">Memuat daftar draft lokal...</div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn-secondary" id="btn-cancel-posts-drafts">Tutup</button>
      </div>
    </div>
  </div>

  <script>
    window.__TEBAR_POSTS_API__ = @json(route('api.posts'));
    window.__TEBAR_POST_UPDATE_BASE__ = @json(url('/api/posts'));
    window.__TEBAR_POST_BULK_CANCEL_URL__ = @json(route('api.posts.bulk-cancel'));
    window.__TEBAR_POST_BULK_SCHEDULE_URL__ = @json(route('api.posts.bulk-schedule'));
    window.__TEBAR_POST_DUPLICATE_URL__ = @json(route('api.posts.duplicate'));
    window.__TEBAR_DRAFTS_API__ = @json(route('api.drafts.index'));
  </script>
@endsection
