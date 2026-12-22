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
          <span class="badge-type" id="posts-count-pill">{{ $total }} post</span>
        </div>
        <p class="section-sub" id="posts-summary">Menampilkan {{ $total }} dari {{ $total }} post &middot; Sumber: {{ $payload['endpoint'] }}</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
      <span style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--success-text);">
        <span style="width:7px;height:7px;border-radius:9999px;background:var(--success-dot);"></span>
        <span id="posts-ratio-text">{{ $publishedCount }}/{{ $total }} publish</span>
      </span>
      <button type="button" class="btn-secondary" id="btn-posts-bulk-schedule-top" style="height:32px;padding:0 11px;font-size:12px;" title="Ubah jadwal waktu banyak post sekaligus">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        <span>Bulk Edit Waktu</span>
      </button>
      <a href="{{ route('posts.export') }}" class="btn-secondary" style="height:32px;padding:0 11px;font-size:12px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        <span>CSV</span>
      </a>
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

  <!-- Contextual Bulk Selection Bar -->
  <div class="card" id="posts-bulk-bar" style="margin-bottom:12px;padding:10px 14px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;border-color:rgba(37,99,235,.32);background:rgba(37,99,235,.04);" hidden>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span class="badge-type" id="posts-bulk-selected-count" style="background:rgba(37,99,235,.12);color:#1d4ed8;">0 post dipilih</span>
      <span style="font-size:12.5px;color:var(--muted-text);" id="posts-bulk-selected-note">Hanya post terjadwal / draft yang bisa diubah waktunya.</span>
    </div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <button type="button" class="btn-secondary" id="btn-posts-select-all-editable" style="height:32px;padding:0 11px;font-size:12px;">Pilih Semua Terjadwal/Draft</button>
      <button type="button" class="btn-secondary" id="btn-posts-clear-selection" style="height:32px;padding:0 11px;font-size:12px;">Batal Pilih</button>
      <button type="button" class="btn-primary" id="btn-posts-bulk-schedule" style="height:32px;padding:0 13px;font-size:12.5px;">Bulk Edit Waktu</button>
    </div>
  </div>

  <!-- Posts Table Card -->
  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="posts-table" @if($total === 0) style="display:none;" @endif>
        <thead>
          <tr>
            <th style="width:40px;text-align:center;">
              <input type="checkbox" id="posts-select-all" aria-label="Pilih semua post yang bisa diubah jadwalnya" title="Pilih semua post yang dapat diedit pada daftar ini" />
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
              <td style="text-align:center;">
                <input
                  type="checkbox"
                  class="post-select-cb"
                  data-post-select="{{ $post['id'] }}"
                  @if (empty($post['can_edit'])) disabled title="Post sudah terbit tidak dapat diubah jadwalnya" @endif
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
                @if (! empty($post['can_edit']))
                  <div class="post-inline-sched-trigger" data-inline-sched-trigger="{{ $post['id'] }}" role="button" tabindex="0" title="Klik untuk ubah waktu jadwal langsung">
                    <div class="connected-date">{{ $post['scheduled_at_formatted'] }}</div>
                    <div class="connected-ago">{{ $post['scheduled_at_relative'] }}</div>
                  </div>
                @else
                  <div class="connected-date">{{ $post['scheduled_at_formatted'] }}</div>
                  <div class="connected-ago">{{ $post['scheduled_at_relative'] }}</div>
                @endif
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

    <div class="table-footer" style="flex-wrap:wrap;gap:10px;">
      <span id="posts-footer-count">{{ $total }} dari {{ $total }} post ditampilkan</span>

      <div id="posts-pagination-wrap" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;" @if($total === 0) hidden @endif>
        <select id="posts-per-page" class="field-control" aria-label="Jumlah post per halaman" style="height:30px;padding:0 8px;font-size:12px;width:auto;min-width:88px;">
          <option value="15">15 / hal</option>
          <option value="20" selected>20 / hal</option>
          <option value="50">50 / hal</option>
          <option value="100">100 / hal</option>
          <option value="9999">Semua</option>
        </select>
        <div id="posts-pagination-controls" style="display:flex;align-items:center;gap:4px;flex-wrap:wrap;"></div>
      </div>

      <span class="font-mono" id="posts-updated-label">Diperbarui {{ $payload['fetched_at'] }}</span>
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

  <!-- Modal Bulk Edit Waktu Jadwal Post -->
  <div class="modal-backdrop" id="posts-bulk-schedule-modal" role="dialog" aria-modal="true" aria-labelledby="posts-bulk-sched-title">
    <div class="modal-card" style="max-width:620px;">
      <div class="modal-head">
        <div>
          <h3 id="posts-bulk-sched-title">Bulk Edit Waktu Jadwal Post</h3>
          <p id="posts-bulk-sched-sub" style="margin:2px 0 0;font-size:12px;color:var(--muted-text);"></p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-bulk-sched" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="posts-bulk-schedule-form">
        <div class="modal-body" style="gap:14px;">
          <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(160px, 1fr));gap:8px;">
            <label style="display:flex;align-items:center;gap:8px;padding:9px 10px;border:1px solid var(--border);border-radius:10px;cursor:pointer;font-size:12.5px;font-weight:600;">
              <input type="radio" name="bulk_sched_mode" value="interval" checked />
              <span>Bertahap (Interval)</span>
            </label>
            <label style="display:flex;align-items:center;gap:8px;padding:9px 10px;border:1px solid var(--border);border-radius:10px;cursor:pointer;font-size:12.5px;font-weight:600;">
              <input type="radio" name="bulk_sched_mode" value="shift" />
              <span>Geser Waktu (+/-)</span>
            </label>
            <label style="display:flex;align-items:center;gap:8px;padding:9px 10px;border:1px solid var(--border);border-radius:10px;cursor:pointer;font-size:12.5px;font-weight:600;">
              <input type="radio" name="bulk_sched_mode" value="same" />
              <span>Set Waktu Sama</span>
            </label>
          </div>

          <div id="bulk-sched-pane-interval" style="display:flex;flex-direction:column;gap:10px;">
            <div style="display:grid;grid-template-columns:1.2fr 1fr;gap:10px;flex-wrap:wrap;">
              <div class="field-group">
                <label for="bulk-sched-start-at">Waktu Mulai Pertama (WIB)</label>
                <input type="datetime-local" id="bulk-sched-start-at" class="field-control" />
              </div>
              <div class="field-group">
                <label for="bulk-sched-order">Urutan Penjadwalan</label>
                <select id="bulk-sched-order" class="field-control">
                  <option value="table">Sesuai Urutan Tabel</option>
                  <option value="oldest">Jadwal Terlama → Terbaru</option>
                </select>
              </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;align-items:end;">
              <div class="field-group">
                <label for="bulk-sched-interval-val" id="bulk-sched-min-label">Jarak Interval</label>
                <input type="number" id="bulk-sched-interval-val" class="field-control" min="1" max="10080" value="30" />
              </div>
              <div class="field-group" id="bulk-sched-max-wrap" hidden>
                <label for="bulk-sched-interval-max">Maksimal Interval</label>
                <input type="number" id="bulk-sched-interval-max" class="field-control" min="1" max="10080" value="60" />
              </div>
              <div class="field-group">
                <label for="bulk-sched-interval-unit">Satuan</label>
                <select id="bulk-sched-interval-unit" class="field-control">
                  <option value="minutes">Menit</option>
                  <option value="hours">Jam</option>
                </select>
              </div>
            </div>
            <label style="display:inline-flex;align-items:center;gap:8px;font-size:12.5px;cursor:pointer;">
              <input type="checkbox" id="bulk-sched-random" />
              <span>Acak jarak interval di antara nilai minimal dan maksimal</span>
            </label>
          </div>

          <div id="bulk-sched-pane-shift" style="display:flex;flex-direction:column;gap:10px;" hidden>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
              <div class="field-group">
                <label for="bulk-sched-shift-dir">Arah Pergeseran</label>
                <select id="bulk-sched-shift-dir" class="field-control">
                  <option value="1">Majukan (+ Lebih Lama)</option>
                  <option value="-1">Mundurkan (- Lebih Cepat)</option>
                </select>
              </div>
              <div class="field-group">
                <label for="bulk-sched-shift-val">Nilai Geser</label>
                <input type="number" id="bulk-sched-shift-val" class="field-control" min="1" max="10080" value="60" />
              </div>
              <div class="field-group">
                <label for="bulk-sched-shift-unit">Satuan</label>
                <select id="bulk-sched-shift-unit" class="field-control">
                  <option value="minutes">Menit</option>
                  <option value="hours">Jam</option>
                  <option value="days">Hari</option>
                </select>
              </div>
            </div>
            <p style="margin:0;font-size:12px;color:var(--muted-text);">Menggeser waktu jadwal saat ini masing-masing post (post yang belum punya jadwal menggunakan waktu sekarang + geser).</p>
          </div>

          <div id="bulk-sched-pane-same" style="display:flex;flex-direction:column;gap:10px;" hidden>
            <div class="field-group">
              <label for="bulk-sched-same-at">Set Seluruh Post Terpilih ke Waktu (WIB)</label>
              <input type="datetime-local" id="bulk-sched-same-at" class="field-control" />
            </div>
          </div>

          <div style="border-top:1px solid var(--border);padding-top:10px;">
            <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;color:var(--muted-text);margin-bottom:6px;">
              Pratinjau Perubahan Jadwal (<span id="bulk-sched-preview-count">0</span>)
            </div>
            <div id="bulk-sched-preview-list" style="max-height:175px;overflow-y:auto;display:flex;flex-direction:column;gap:6px;font-size:12px;"></div>
          </div>
        </div>
        <div class="modal-foot">
          <button type="button" class="btn-secondary" id="btn-cancel-bulk-sched">Batal</button>
          <button type="submit" class="btn-primary" id="btn-submit-bulk-sched">Simpan Jadwal Baru</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    window.__TEBAR_POSTS_API__ = @json(route('api.posts'));
    window.__TEBAR_POST_UPDATE_BASE__ = @json(url('/api/posts'));
    window.__TEBAR_POST_BULK_SCHEDULE_URL__ = @json(route('api.posts.bulk-schedule'));
    window.__TEBAR_POST_DUPLICATE_URL__ = @json(route('api.posts.duplicate'));
    window.__TEBAR_DRAFTS_API__ = @json(route('api.drafts.index'));
  </script>
@endsection
