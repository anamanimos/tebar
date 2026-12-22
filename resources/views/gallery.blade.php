@extends('layouts.app')

@section('title', 'Galeri Media & Pemakaian — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Galeri</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Galeri Media</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);"><span data-gallery-stat="total">{{ $stats['total'] }}</span> gambar tersimpan</p>
    </div>
    <a href="{{ route('posts.bulk') }}" class="btn-primary">Bulk Post</a>
  </header>
@endsection

@section('content')
  @php
    $sourceLabels = [
        'ai_generated' => 'AI Generated',
        'manual_bulk' => 'Upload Bulk',
        'manual_single' => 'Upload Satuan',
        'reference' => 'Gambar Acuan',
        'composer_upload' => 'Upload Post',
    ];
    $loadedCount = $assets->count();
    $filteredTotal = (int) ($pagination['filtered_total'] ?? $loadedCount);
    $hasMore = (bool) ($pagination['has_more'] ?? false);
  @endphp

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">Galeri Gambar &amp; Riwayat Pemakaian</h1>
        <p class="section-sub">Semua gambar terupload beserta info nama file dan akun/platform tempat gambar tersebut digunakan</p>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <a href="{{ route('posts.bulk') }}" class="btn-primary">
        <span>+ Buat Bulk Post</span>
      </a>
    </div>
  </div>

  <!-- Summary Stats -->
  <div class="gallery-stats-grid" style="margin-bottom:14px;">
    <div class="card gallery-stat-card">
      <span class="gallery-stat-label">Total Gambar</span>
      <strong class="gallery-stat-value" data-gallery-stat="total">{{ $stats['total'] }}</strong>
    </div>
    <div class="card gallery-stat-card is-emerald">
      <span class="gallery-stat-label">Sudah Digunakan</span>
      <strong class="gallery-stat-value" data-gallery-stat="used">{{ $stats['used'] }}</strong>
    </div>
    <div class="card gallery-stat-card">
      <span class="gallery-stat-label">Belum Digunakan</span>
      <strong class="gallery-stat-value" data-gallery-stat="unused">{{ $stats['unused'] }}</strong>
    </div>
    <div class="card gallery-stat-card">
      <span class="gallery-stat-label">Total Publikasi Tercatat</span>
      <strong class="gallery-stat-value" data-gallery-stat="publications">{{ $stats['publications'] }}</strong>
    </div>
  </div>

  <!-- Filter Bar + View Switcher -->
  <form method="GET" action="{{ route('gallery.index') }}" class="card gallery-filter-bar" style="margin-bottom:12px;">
    <input type="text" name="q" value="{{ $filters['q'] }}" class="field-control" style="flex:1;min-width:220px;height:36px;" placeholder="Cari nama file, akun, platform, atau kata kunci..." />
    <select name="source" class="field-control" style="width:175px;height:36px;">
      <option value="all" {{ $filters['source'] === 'all' ? 'selected' : '' }}>Semua Sumber</option>
      @foreach ($sourceLabels as $sKey => $sLabel)
        <option value="{{ $sKey }}" {{ $filters['source'] === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
      @endforeach
    </select>
    <select name="usage" class="field-control" style="width:175px;height:36px;">
      <option value="all" {{ $filters['usage'] === 'all' ? 'selected' : '' }}>Semua Pemakaian</option>
      <option value="used" {{ $filters['usage'] === 'used' ? 'selected' : '' }}>Sudah Digunakan</option>
      <option value="unused" {{ $filters['usage'] === 'unused' ? 'selected' : '' }}>Belum Digunakan</option>
    </select>
    <button type="submit" class="btn-secondary" style="height:36px;padding:0 14px;">Filter</button>
    @if ($filters['q'] !== '' || $filters['source'] !== 'all' || $filters['usage'] !== 'all')
      <a href="{{ route('gallery.index') }}" class="filter-clear-link">Reset</a>
    @endif

    <div class="gallery-view-switch" role="group" aria-label="Mode tampilan galeri">
      <button type="button" class="gallery-view-btn is-active" data-gallery-view="grid" title="Tampilan Grid">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
        <span>Grid</span>
      </button>
      <button type="button" class="gallery-view-btn" data-gallery-view="list" title="Tampilan List">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
        <span>List</span>
      </button>
    </div>
  </form>

  @if ($assets->isEmpty())
    <div class="card" style="padding:42px 20px;text-align:center;">
      <p style="margin:0 0 8px;font-size:14px;font-weight:600;color:var(--foreground);">Belum ada gambar tersimpan di galeri</p>
      <p style="margin:0 0 16px;font-size:12.5px;color:var(--muted-text);">Gambar yang diupload atau digenerate dari halaman Bulk Post maupun Buat Post akan tampil otomatis di sini lengkap dengan riwayat pemakaiannya.</p>
      <a href="{{ route('posts.bulk') }}" class="btn-primary">Buka Bulk Post Generator</a>
    </div>
  @else
    <!-- Bulk Action Toolbar -->
    <div class="card gallery-bulk-bar" id="gallery-bulk-bar">
      <div class="gallery-bulk-left">
        <label class="gallery-select-all-label">
          <input type="checkbox" id="gallery-select-all" />
          <span>Pilih semua tampil</span>
        </label>
        <span class="badge-type" id="gallery-selected-count" style="font-size:11.5px;">0 dipilih</span>
        <button type="button" id="btn-gallery-clear-sel" class="filter-clear-link" style="font-size:12px;" hidden>Batal pilih</button>
      </div>
      <div class="gallery-bulk-right">
        <span style="font-size:12px;color:var(--muted-text);">
          Menampilkan <strong id="gallery-loaded-count">{{ $loadedCount }}</strong> dari <strong id="gallery-filtered-total">{{ $filteredTotal }}</strong> gambar
        </span>
        <button type="button" id="btn-gallery-bulk-delete" class="btn-danger-outline" disabled>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
          <span>Hapus Terpilih</span>
        </button>
      </div>
    </div>

    <div class="gallery-grid" id="gallery-grid">
      @foreach ($assets as $asset)
        @php
          $usages = is_array($asset->usages) ? $asset->usages : [];
          $usageCount = count($usages);
          $displayFilename = $asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file);
          $sizeKb = max(1, (int) round(($asset->file_size ?: 0) / 1024));
          $sourceText = $sourceLabels[$asset->source_type] ?? ucfirst($asset->source_type);
        @endphp
        <article class="card gallery-card" data-asset-id="{{ $asset->id }}">
          <label class="gallery-card-select" title="Pilih gambar ini">
            <input type="checkbox" class="gallery-item-checkbox" value="{{ $asset->id }}" aria-label="Pilih {{ $displayFilename }}" />
          </label>

          <div class="gallery-thumb-wrap">
            <img src="{{ route('gallery.preview', $asset) }}" alt="{{ $displayFilename }}" loading="lazy" />
            <div class="gallery-thumb-badges">
              <span class="badge-type" style="background:rgba(255,255,255,0.94);">{{ $sourceText }}</span>
              @if ($usageCount > 0)
                <span class="badge-status connected" style="background:rgba(236,253,245,0.96);padding:2px 8px;font-size:11px;">
                  <span class="dot"></span>
                  <span>Dipakai {{ $usageCount }}&times;</span>
                </span>
              @else
                <span class="badge-type" style="background:rgba(248,250,252,0.95);color:var(--muted-text);">Belum Dipublish</span>
              @endif
            </div>
          </div>

          <div class="gallery-card-body">
            <div style="min-width:0;">
              <div class="font-mono gallery-filename" title="{{ $displayFilename }}">{{ $displayFilename }}</div>
              <div class="gallery-meta-line">
                @if ($asset->original_name && $asset->original_name !== $displayFilename)
                  <span title="Nama asli">Asli: {{ $asset->original_name }} &middot;</span>
                @endif
                <span>{{ $sizeKb }} KB</span>
                @if ($asset->width && $asset->height)
                  <span>&middot; {{ $asset->width }}&times;{{ $asset->height }}px</span>
                @endif
              </div>
              <div class="gallery-list-badges">
                <span class="badge-type">{{ $sourceText }}</span>
                @if ($usageCount > 0)
                  <span class="badge-status connected" style="padding:2px 8px;font-size:11px;">
                    <span class="dot"></span>
                    <span>Dipakai {{ $usageCount }}&times;</span>
                  </span>
                @else
                  <span class="badge-type" style="color:var(--muted-text);">Belum Dipublish</span>
                @endif
              </div>
            </div>

            <div class="gallery-usage-box">
              <div class="gallery-usage-title">Digunakan di:</div>
              @if ($usageCount === 0)
                <p class="gallery-usage-empty">Belum ada publikasi tercatat ({{ $asset->source_type === 'reference' ? 'dipakai sebagai gambar acuan' : 'menunggu jadwal/publikasi' }}).</p>
              @else
                <ul class="gallery-usage-list">
                  @foreach (array_slice($usages, 0, 3) as $u)
                    <li class="gallery-usage-item">
                      <span class="gallery-usage-target">
                        <strong>{{ $u['platform_label'] ?? ucfirst((string) ($u['platform'] ?? 'Platform')) }}</strong>
                        &middot; {{ $u['account_name'] ?? ($u['account_id'] ?? '-') }}
                      </span>
                      <span class="gallery-usage-sub">
                        @if (!empty($u['keyword']))
                          <span>{{ $u['keyword'] }}</span>
                        @endif
                        @if (!empty($u['scheduled_at']))
                          <span>&middot; {{ str_replace('T', ' ', (string) $u['scheduled_at']) }} WIB</span>
                        @endif
                        @if (!empty($u['tebar_post_id']))
                          <span>&middot; #{{ \Illuminate\Support\Str::limit((string) $u['tebar_post_id'], 10, '') }}</span>
                        @endif
                      </span>
                    </li>
                  @endforeach
                </ul>
                @if ($usageCount > 3)
                  <details style="margin-top:6px;">
                    <summary style="font-size:11px;font-weight:600;color:var(--primary);cursor:pointer;">+ {{ $usageCount - 3 }} pemakaian lainnya</summary>
                    <ul class="gallery-usage-list" style="margin-top:6px;">
                      @foreach (array_slice($usages, 3) as $u)
                        <li class="gallery-usage-item">
                          <span class="gallery-usage-target">
                            <strong>{{ $u['platform_label'] ?? ucfirst((string) ($u['platform'] ?? 'Platform')) }}</strong>
                            &middot; {{ $u['account_name'] ?? ($u['account_id'] ?? '-') }}
                          </span>
                          <span class="gallery-usage-sub">
                            @if (!empty($u['keyword']))
                              <span>{{ $u['keyword'] }}</span>
                            @endif
                            @if (!empty($u['scheduled_at']))
                              <span>&middot; {{ str_replace('T', ' ', (string) $u['scheduled_at']) }} WIB</span>
                            @endif
                          </span>
                        </li>
                      @endforeach
                    </ul>
                  </details>
                @endif
              @endif
            </div>

            <div class="gallery-card-footer">
              <span style="font-size:11px;color:var(--muted-text);">{{ optional($asset->created_at)->format('d M H:i') }}</span>
              <button
                type="button"
                class="filter-clear-link js-gallery-single-delete"
                data-delete-url="{{ route('gallery.destroy', $asset) }}"
                data-asset-id="{{ $asset->id }}"
                data-asset-name="{{ $displayFilename }}"
                style="color:#b91c1c;font-size:11.5px;"
              >Hapus</button>
            </div>
          </div>
        </article>
      @endforeach
    </div>

    <div class="card" id="gallery-after-delete-empty" hidden style="padding:42px 20px;text-align:center;">
      <p style="margin:0 0 8px;font-size:14px;font-weight:600;color:var(--foreground);">Belum ada gambar tersimpan di galeri</p>
      <p style="margin:0 0 16px;font-size:12.5px;color:var(--muted-text);">Semua gambar pada filter ini sudah dihapus.</p>
      <a href="{{ route('posts.bulk') }}" class="btn-primary">Buka Bulk Post Generator</a>
    </div>

    <div class="gallery-scroll-sentinel" id="gallery-scroll-sentinel">
      <span id="gallery-scroll-status">
        @if ($hasMore)
          Scroll ke bawah untuk memuat gambar lainnya...
        @else
          Semua {{ $filteredTotal }} gambar sudah ditampilkan.
        @endif
      </span>
      <button type="button" id="btn-gallery-load-more" class="btn-secondary" style="height:30px;padding:0 12px;font-size:12px;" @if(!$hasMore) hidden @endif>
        Muat lebih banyak
      </button>
    </div>

    <script>
      @php
        $galleryJsConfig = [
            'apiUrl' => route('api.gallery.index'),
            'bulkDeleteUrl' => route('gallery.bulk-destroy'),
            'filters' => $filters,
            'nextPage' => $pagination['next_page'] ?? null,
            'perPage' => $pagination['per_page'] ?? 24,
            'hasMore' => $hasMore,
            'filteredTotal' => $filteredTotal,
        ];
      @endphp
      (() => {
        const cfg = @json($galleryJsConfig);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const gridEl = document.getElementById('gallery-grid');
        const bulkBarEl = document.getElementById('gallery-bulk-bar');
        const selectAllEl = document.getElementById('gallery-select-all');
        const selectedCountEl = document.getElementById('gallery-selected-count');
        const clearSelBtn = document.getElementById('btn-gallery-clear-sel');
        const bulkDeleteBtn = document.getElementById('btn-gallery-bulk-delete');
        const loadedCountEl = document.getElementById('gallery-loaded-count');
        const filteredTotalEl = document.getElementById('gallery-filtered-total');
        const sentinelEl = document.getElementById('gallery-scroll-sentinel');
        const scrollStatusEl = document.getElementById('gallery-scroll-status');
        const loadMoreBtn = document.getElementById('btn-gallery-load-more');
        const emptyAfterDeleteEl = document.getElementById('gallery-after-delete-empty');
        const viewButtons = Array.from(document.querySelectorAll('[data-gallery-view]'));

        const selectedIds = new Set();
        let nextPage = cfg.nextPage;
        let hasMore = Boolean(cfg.hasMore);
        let filteredTotal = Number(cfg.filteredTotal || 0);
        let isLoadingMore = false;
        let lastCheckedIndex = null;

        function escHtml(str) {
          return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
        }

        function swalConfirm(title, htmlText, confirmText) {
          if (typeof Swal !== 'undefined') {
            return Swal.fire({
              icon: 'warning',
              title: title,
              html: htmlText,
              showCancelButton: true,
              confirmButtonText: confirmText,
              cancelButtonText: 'Batal',
              reverseButtons: true,
              buttonsStyling: false,
              customClass: {
                popup: 'tebar-swal-popup',
                title: 'tebar-swal-title',
                htmlContainer: 'tebar-swal-html',
                actions: 'tebar-swal-actions',
                confirmButton: 'btn-primary',
                cancelButton: 'btn-secondary',
              },
            });
          }
          return Promise.resolve({ isConfirmed: false });
        }

        function notifySuccess(message) {
          if (typeof Swal !== 'undefined') {
            Swal.fire({
              toast: true,
              position: 'top-end',
              icon: 'success',
              title: message,
              showConfirmButton: false,
              timer: 2600,
              customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' },
            });
          }
        }

        function notifyError(message) {
          if (typeof Swal !== 'undefined') {
            Swal.fire({
              icon: 'error',
              title: 'Terjadi Kesalahan',
              text: message,
              buttonsStyling: false,
              customClass: {
                popup: 'tebar-swal-popup',
                title: 'tebar-swal-title',
                htmlContainer: 'tebar-swal-html',
                actions: 'tebar-swal-actions',
                confirmButton: 'btn-primary',
              },
            });
          }
        }

        // 1. Grid / List View Switcher
        function applyViewMode(mode) {
          const isList = mode === 'list';
          if (gridEl) {
            gridEl.classList.toggle('is-list', isList);
          }
          viewButtons.forEach((btn) => {
            btn.classList.toggle('is-active', btn.getAttribute('data-gallery-view') === (isList ? 'list' : 'grid'));
          });
          try {
            localStorage.setItem('tebar_gallery_view_mode', isList ? 'list' : 'grid');
          } catch (_) {}
        }

        let initialView = 'grid';
        try {
          const stored = localStorage.getItem('tebar_gallery_view_mode');
          if (stored === 'list' || stored === 'grid') initialView = stored;
        } catch (_) {}
        applyViewMode(initialView);

        viewButtons.forEach((btn) => {
          btn.addEventListener('click', () => {
            applyViewMode(btn.getAttribute('data-gallery-view') || 'grid');
          });
        });

        // 2. Selection & Bulk Delete
        function syncSelectionUi() {
          const checkboxes = Array.from(gridEl ? gridEl.querySelectorAll('.gallery-item-checkbox') : []);
          let checkedVisible = 0;

          checkboxes.forEach((cb) => {
            const id = Number(cb.value);
            const checked = selectedIds.has(id);
            cb.checked = checked;
            if (checked) checkedVisible++;
            cb.closest('.gallery-card')?.classList.toggle('is-selected', checked);
          });

          const count = selectedIds.size;
          if (selectedCountEl) selectedCountEl.textContent = count + ' dipilih';
          if (clearSelBtn) clearSelBtn.hidden = count === 0;
          if (bulkDeleteBtn) {
            bulkDeleteBtn.disabled = count === 0;
            const labelSpan = bulkDeleteBtn.querySelector('span');
            if (labelSpan) labelSpan.textContent = count > 0 ? 'Hapus Terpilih (' + count + ')' : 'Hapus Terpilih';
          }
          if (bulkBarEl) bulkBarEl.classList.toggle('has-selection', count > 0);

          if (selectAllEl) {
            selectAllEl.checked = checkboxes.length > 0 && checkedVisible === checkboxes.length;
            selectAllEl.indeterminate = checkedVisible > 0 && checkedVisible < checkboxes.length;
          }
        }

        function updateCountsAndStats(stats) {
          const cardsCount = gridEl ? gridEl.querySelectorAll('.gallery-card').length : 0;
          if (loadedCountEl) loadedCountEl.textContent = String(cardsCount);
          if (filteredTotalEl) filteredTotalEl.textContent = String(Math.max(cardsCount, filteredTotal));

          if (stats && typeof stats === 'object') {
            document.querySelectorAll('[data-gallery-stat="total"]').forEach((el) => (el.textContent = String(stats.total ?? 0)));
            document.querySelectorAll('[data-gallery-stat="used"]').forEach((el) => (el.textContent = String(stats.used ?? 0)));
            document.querySelectorAll('[data-gallery-stat="unused"]').forEach((el) => (el.textContent = String(stats.unused ?? 0)));
            document.querySelectorAll('[data-gallery-stat="publications"]').forEach((el) => (el.textContent = String(stats.publications ?? 0)));
          }

          if (cardsCount === 0 && !hasMore) {
            if (gridEl) gridEl.hidden = true;
            if (bulkBarEl) bulkBarEl.hidden = true;
            if (sentinelEl) sentinelEl.hidden = true;
            if (emptyAfterDeleteEl) emptyAfterDeleteEl.hidden = false;
          } else if (scrollStatusEl) {
            scrollStatusEl.textContent = hasMore
              ? 'Scroll ke bawah untuk memuat gambar lainnya...'
              : 'Semua ' + Math.max(cardsCount, filteredTotal) + ' gambar sudah ditampilkan.';
          }
        }

        gridEl?.addEventListener('click', (e) => {
          const cb = e.target.closest('.gallery-item-checkbox');
          if (cb) {
            const checkboxes = Array.from(gridEl.querySelectorAll('.gallery-item-checkbox'));
            const currentIdx = checkboxes.indexOf(cb);
            if (e.shiftKey && lastCheckedIndex !== null && currentIdx !== -1) {
              const start = Math.min(lastCheckedIndex, currentIdx);
              const end = Math.max(lastCheckedIndex, currentIdx);
              for (let i = start; i <= end; i++) {
                const targetId = Number(checkboxes[i].value);
                if (cb.checked) selectedIds.add(targetId);
                else selectedIds.delete(targetId);
              }
            } else {
              const id = Number(cb.value);
              if (cb.checked) selectedIds.add(id);
              else selectedIds.delete(id);
            }
            lastCheckedIndex = currentIdx;
            syncSelectionUi();
            return;
          }

          const singleDelBtn = e.target.closest('.js-gallery-single-delete');
          if (singleDelBtn) {
            const id = Number(singleDelBtn.getAttribute('data-asset-id'));
            const url = singleDelBtn.getAttribute('data-delete-url');
            const name = singleDelBtn.getAttribute('data-asset-name') || 'gambar ini';
            if (!url || !id) return;

            swalConfirm(
              'Hapus gambar ini?',
              'Gambar <code>' + escHtml(name) + '</code> akan dihapus permanen dari galeri lokal.',
              'Ya, Hapus'
            ).then(async (res) => {
              if (!res.isConfirmed) return;
              singleDelBtn.disabled = true;
              try {
                const resp = await fetch(url, {
                  method: 'DELETE',
                  headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                  },
                });
                const json = await resp.json();
                if (!resp.ok || !json.ok) throw new Error(json.message || 'Gagal menghapus gambar.');

                gridEl.querySelector('.gallery-card[data-asset-id="' + id + '"]')?.remove();
                selectedIds.delete(id);
                filteredTotal = Math.max(0, filteredTotal - 1);
                syncSelectionUi();
                updateCountsAndStats(json.stats);
                notifySuccess(json.message || 'Gambar dihapus.');
                maybeTopUpShortPage();
              } catch (err) {
                singleDelBtn.disabled = false;
                notifyError(err.message || 'Gagal menghapus gambar.');
              }
            });
          }
        });

        selectAllEl?.addEventListener('change', () => {
          const checkboxes = Array.from(gridEl ? gridEl.querySelectorAll('.gallery-item-checkbox') : []);
          checkboxes.forEach((cb) => {
            const id = Number(cb.value);
            if (selectAllEl.checked) selectedIds.add(id);
            else selectedIds.delete(id);
          });
          syncSelectionUi();
        });

        clearSelBtn?.addEventListener('click', () => {
          selectedIds.clear();
          lastCheckedIndex = null;
          syncSelectionUi();
        });

        bulkDeleteBtn?.addEventListener('click', () => {
          const ids = Array.from(selectedIds);
          if (ids.length === 0) return;

          swalConfirm(
            'Hapus ' + ids.length + ' gambar terpilih?',
            'Tindakan ini akan menghapus <strong>' + ids.length + ' gambar</strong> beserta file lokalnya secara permanen.',
            'Ya, Hapus Semua (' + ids.length + ')'
          ).then(async (res) => {
            if (!res.isConfirmed) return;
            bulkDeleteBtn.disabled = true;
            try {
              const resp = await fetch(cfg.bulkDeleteUrl, {
                method: 'DELETE',
                headers: {
                  'Content-Type': 'application/json',
                  'Accept': 'application/json',
                  'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ ids }),
              });
              const json = await resp.json();
              if (!resp.ok || !json.ok) throw new Error(json.message || 'Gagal menghapus gambar terpilih.');

              const deleted = Array.isArray(json.deleted_ids) ? json.deleted_ids : ids;
              deleted.forEach((id) => {
                gridEl?.querySelector('.gallery-card[data-asset-id="' + Number(id) + '"]')?.remove();
                selectedIds.delete(Number(id));
              });
              filteredTotal = Math.max(0, filteredTotal - deleted.length);
              lastCheckedIndex = null;
              syncSelectionUi();
              updateCountsAndStats(json.stats);
              notifySuccess(json.message || (deleted.length + ' gambar dihapus.'));
              maybeTopUpShortPage();
            } catch (err) {
              syncSelectionUi();
              notifyError(err.message || 'Gagal menghapus gambar terpilih.');
            }
          });
        });

        // 3. Infinity Scroll
        function buildUsageHtml(item) {
          const usages = Array.isArray(item.usages) ? item.usages : [];
          if (usages.length === 0) {
            const note = item.source_type === 'reference'
              ? 'dipakai sebagai gambar acuan'
              : 'menunggu jadwal/publikasi';
            return '<p class="gallery-usage-empty">Belum ada publikasi tercatat (' + note + ').</p>';
          }

          const renderItem = (u) => {
            const plat = u.platform_label || (u.platform ? (u.platform.charAt(0).toUpperCase() + u.platform.slice(1)) : 'Platform');
            const acc = u.account_name || u.account_id || '-';
            const subParts = [];
            if (u.keyword) subParts.push('<span>' + escHtml(u.keyword) + '</span>');
            if (u.scheduled_at) subParts.push('<span>&middot; ' + escHtml(String(u.scheduled_at).replace('T', ' ')) + ' WIB</span>');
            if (u.tebar_post_id) subParts.push('<span>&middot; #' + escHtml(String(u.tebar_post_id).slice(0, 10)) + '</span>');

            return '<li class="gallery-usage-item">' +
              '<span class="gallery-usage-target"><strong>' + escHtml(plat) + '</strong> &middot; ' + escHtml(acc) + '</span>' +
              '<span class="gallery-usage-sub">' + subParts.join(' ') + '</span>' +
              '</li>';
          };

          let html = '<ul class="gallery-usage-list">' + usages.slice(0, 3).map(renderItem).join('') + '</ul>';
          if (usages.length > 3) {
            html += '<details style="margin-top:6px;">' +
              '<summary style="font-size:11px;font-weight:600;color:var(--primary);cursor:pointer;">+ ' + (usages.length - 3) + ' pemakaian lainnya</summary>' +
              '<ul class="gallery-usage-list" style="margin-top:6px;">' + usages.slice(3).map(renderItem).join('') + '</ul>' +
              '</details>';
          }
          return html;
        }

        function createCardElement(item) {
          const article = document.createElement('article');
          article.className = 'card gallery-card' + (selectedIds.has(Number(item.id)) ? ' is-selected' : '');
          article.setAttribute('data-asset-id', String(item.id));

          const displayFilename = item.display_name || item.stored_file || 'image';
          const usageCount = Number(item.usage_count || 0);
          const usageBadgeHtml = usageCount > 0
            ? '<span class="badge-status connected" style="background:rgba(236,253,245,0.96);padding:2px 8px;font-size:11px;"><span class="dot"></span><span>Dipakai ' + usageCount + '&times;</span></span>'
            : '<span class="badge-type" style="background:rgba(248,250,252,0.95);color:var(--muted-text);">Belum Dipublish</span>';

          const listUsageBadgeHtml = usageCount > 0
            ? '<span class="badge-status connected" style="padding:2px 8px;font-size:11px;"><span class="dot"></span><span>Dipakai ' + usageCount + '&times;</span></span>'
            : '<span class="badge-type" style="color:var(--muted-text);">Belum Dipublish</span>';

          const origMeta = (item.original_name && item.original_name !== displayFilename)
            ? '<span title="Nama asli">Asli: ' + escHtml(item.original_name) + ' &middot;</span> '
            : '';
          const dimsMeta = (item.width && item.height)
            ? ' <span>&middot; ' + Number(item.width) + '&times;' + Number(item.height) + 'px</span>'
            : '';

          article.innerHTML =
            '<label class="gallery-card-select" title="Pilih gambar ini">' +
              '<input type="checkbox" class="gallery-item-checkbox" value="' + Number(item.id) + '" aria-label="Pilih ' + escHtml(displayFilename) + '" />' +
            '</label>' +
            '<div class="gallery-thumb-wrap">' +
              '<img src="' + escHtml(item.preview_url) + '" alt="' + escHtml(displayFilename) + '" loading="lazy" />' +
              '<div class="gallery-thumb-badges">' +
                '<span class="badge-type" style="background:rgba(255,255,255,0.94);">' + escHtml(item.source_label) + '</span>' +
                usageBadgeHtml +
              '</div>' +
            '</div>' +
            '<div class="gallery-card-body">' +
              '<div style="min-width:0;">' +
                '<div class="font-mono gallery-filename" title="' + escHtml(displayFilename) + '">' + escHtml(displayFilename) + '</div>' +
                '<div class="gallery-meta-line">' + origMeta + '<span>' + Number(item.size_kb || 1) + ' KB</span>' + dimsMeta + '</div>' +
                '<div class="gallery-list-badges"><span class="badge-type">' + escHtml(item.source_label) + '</span>' + listUsageBadgeHtml + '</div>' +
              '</div>' +
              '<div class="gallery-usage-box">' +
                '<div class="gallery-usage-title">Digunakan di:</div>' +
                buildUsageHtml(item) +
              '</div>' +
              '<div class="gallery-card-footer">' +
                '<span style="font-size:11px;color:var(--muted-text);">' + escHtml(item.created_at || '') + '</span>' +
                '<button type="button" class="filter-clear-link js-gallery-single-delete" data-delete-url="' + escHtml(item.delete_url) + '" data-asset-id="' + Number(item.id) + '" data-asset-name="' + escHtml(displayFilename) + '" style="color:#b91c1c;font-size:11.5px;">Hapus</button>' +
              '</div>' +
            '</div>';

          return article;
        }

        async function loadMore() {
          if (!hasMore || isLoadingMore || !nextPage || !gridEl) return;
          isLoadingMore = true;
          if (scrollStatusEl) scrollStatusEl.textContent = 'Memuat gambar berikutnya...';
          if (loadMoreBtn) loadMoreBtn.disabled = true;

          try {
            const params = new URLSearchParams({
              page: String(nextPage),
              per_page: String(cfg.perPage || 24),
              require_file: '0',
              q: cfg.filters?.q || '',
              source: cfg.filters?.source || 'all',
              usage: cfg.filters?.usage || 'all',
            });

            const resp = await fetch(cfg.apiUrl + '?' + params.toString(), {
              headers: { 'Accept': 'application/json' },
            });
            const json = await resp.json();
            if (!resp.ok || !json.ok) throw new Error(json.message || 'Gagal memuat halaman galeri.');

            const items = Array.isArray(json.items) ? json.items : [];
            const frag = document.createDocumentFragment();
            items.forEach((item) => {
              if (!gridEl.querySelector('.gallery-card[data-asset-id="' + Number(item.id) + '"]')) {
                frag.appendChild(createCardElement(item));
              }
            });
            gridEl.appendChild(frag);

            const pag = json.pagination || {};
            hasMore = Boolean(pag.has_more);
            nextPage = pag.next_page || null;
            if (typeof pag.filtered_total === 'number') {
              filteredTotal = pag.filtered_total;
            }
            if (loadMoreBtn) {
              loadMoreBtn.hidden = !hasMore;
              loadMoreBtn.disabled = false;
            }
            syncSelectionUi();
            updateCountsAndStats(json.stats);
          } catch (err) {
            if (scrollStatusEl) scrollStatusEl.textContent = 'Gagal memuat gambar berikutnya. Coba lagi.';
            if (loadMoreBtn) {
              loadMoreBtn.hidden = false;
              loadMoreBtn.disabled = false;
            }
          } finally {
            isLoadingMore = false;
          }
        }

        function maybeTopUpShortPage() {
          if (!hasMore || !gridEl) return;
          const remaining = gridEl.querySelectorAll('.gallery-card').length;
          if (remaining < 12) {
            loadMore();
          }
        }

        loadMoreBtn?.addEventListener('click', loadMore);

        if ('IntersectionObserver' in window && sentinelEl) {
          const observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
              loadMore();
            }
          }, { rootMargin: '320px 0px' });
          observer.observe(sentinelEl);
        }
      })();
    </script>
  @endif
@endsection
