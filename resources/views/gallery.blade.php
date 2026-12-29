@extends('layouts.app')

@section('title', 'Media — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Media</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Media</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);"><span data-gallery-stat="total">{{ $stats['total'] }}</span> media tersimpan</p>
    </div>
    <button type="button" class="btn-primary js-gallery-trigger-upload">Unggah</button>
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
        'gemini_canvas' => 'Gemini Canvas',
        'claude_mcp' => 'Claude MCP',
    ];
    $loadedCount = $assets->count();
    $filteredTotal = (int) ($pagination['filtered_total'] ?? $loadedCount);
    $hasMore = (bool) ($pagination['has_more'] ?? false);
    $activeType = $filters['type'] ?? 'all';
    $storageData = $storage ?? [
        'used_bytes' => 0,
        'quota_bytes' => 5368709120,
        'used_formatted' => '0 KB',
        'quota_formatted' => '5 GB',
        'percent' => 0,
    ];
    $tabParams = array_filter([
        'q' => ($filters['q'] ?? '') !== '' ? $filters['q'] : null,
        'source' => ($filters['source'] ?? 'all') !== 'all' ? $filters['source'] : null,
        'usage' => ($filters['usage'] ?? 'all') !== 'all' ? $filters['usage'] : null,
    ]);
  @endphp

  <input type="file" id="gallery-direct-upload-input" multiple accept="image/*,video/*" hidden />

  <div class="section-header-bar">
    <div>
      <h1 class="section-title" style="font-size:22px;margin:0 0 2px;">Media</h1>
      <p class="section-sub" style="margin:0;">Foto dan video yang pernah kamu unggah, siap dipakai lagi.</p>
    </div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <a href="{{ route('posts.bulk') }}" class="btn-secondary" style="height:36px;padding:0 13px;">
        <span>+ Bulk Post</span>
      </a>
      <button type="button" class="btn-primary js-gallery-trigger-upload" id="btn-gallery-upload" style="height:36px;padding:0 14px;display:inline-flex;align-items:center;gap:6px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
        <span>Unggah</span>
      </button>
    </div>
  </div>

  <!-- Tabs & Toolbar Row (Matching Reference Layout) -->
  <div class="gallery-top-bar">
    <nav class="gallery-type-tabs" aria-label="Filter tipe media">
      <a href="{{ route('gallery.index', $tabParams) }}" class="gallery-type-tab {{ $activeType === 'all' ? 'is-active' : '' }}">
        <span>Semua</span>
        <span class="gallery-type-count" data-gallery-stat="total">{{ $stats['total'] }}</span>
      </a>
      <a href="{{ route('gallery.index', array_merge($tabParams, ['type' => 'image'])) }}" class="gallery-type-tab {{ $activeType === 'image' ? 'is-active' : '' }}">
        <span>Foto</span>
        <span class="gallery-type-count" data-gallery-stat="images">{{ $stats['images'] ?? 0 }}</span>
      </a>
      <a href="{{ route('gallery.index', array_merge($tabParams, ['type' => 'video'])) }}" class="gallery-type-tab {{ $activeType === 'video' ? 'is-active' : '' }}">
        <span>Video</span>
        <span class="gallery-type-count" data-gallery-stat="videos">{{ $stats['videos'] ?? 0 }}</span>
      </a>
    </nav>

    <form method="GET" action="{{ route('gallery.index') }}" class="gallery-toolbar-controls">
      @if ($activeType !== 'all')
        <input type="hidden" name="type" value="{{ $activeType }}" />
      @endif
      <input type="text" name="q" value="{{ $filters['q'] }}" class="field-control gallery-search-input" placeholder="Cari file, akun, kata kunci..." />
      <select name="source" class="field-control gallery-filter-select" aria-label="Sumber media">
        <option value="all" {{ $filters['source'] === 'all' ? 'selected' : '' }}>Semua Sumber</option>
        @foreach ($sourceLabels as $sKey => $sLabel)
          <option value="{{ $sKey }}" {{ $filters['source'] === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
        @endforeach
      </select>
      <select name="usage" class="field-control gallery-filter-select" aria-label="Status pemakaian">
        <option value="all" {{ $filters['usage'] === 'all' ? 'selected' : '' }}>Semua Pemakaian</option>
        <option value="used" {{ $filters['usage'] === 'used' ? 'selected' : '' }}>Sudah Digunakan</option>
        <option value="unused" {{ $filters['usage'] === 'unused' ? 'selected' : '' }}>Belum Digunakan</option>
      </select>
      <button type="submit" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">Filter</button>
      @if ($filters['q'] !== '' || $filters['source'] !== 'all' || $filters['usage'] !== 'all' || $activeType !== 'all')
        <a href="{{ route('gallery.index') }}" class="filter-clear-link" style="font-size:12.5px;">Reset</a>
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

      <button type="button" class="gallery-select-toggle" id="btn-gallery-toggle-select" aria-pressed="false">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><polyline points="3 6 4 7 6 5"/><polyline points="3 12 4 13 6 11"/><polyline points="3 18 4 19 6 17"/></svg>
        <span>Pilih</span>
      </button>
    </form>
  </div>

  <!-- Storage Summary Card (Matching Reference Layout) -->
  <div class="card gallery-storage-card">
    <div class="gallery-storage-head">
      <span class="gallery-storage-title">Penyimpanan</span>
      <span class="gallery-storage-meta">
        <span id="gallery-storage-used">{{ $storageData['used_formatted'] }}</span> dari <span>{{ $storageData['quota_formatted'] }}</span>
      </span>
    </div>
    <div class="gallery-storage-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $storageData['percent'] }}">
      <div class="gallery-storage-fill" id="gallery-storage-fill" style="width: {{ $storageData['used_bytes'] > 0 ? max(1, (float) $storageData['percent']) : 0 }}%;"></div>
    </div>
    <div class="gallery-storage-foot">
      <div class="gallery-storage-stats">
        <span>Total: <strong data-gallery-stat="total">{{ $stats['total'] }}</strong> media</span>
        <span>&middot; Sudah digunakan: <strong data-gallery-stat="used">{{ $stats['used'] }}</strong></span>
        <span>&middot; Belum digunakan: <strong data-gallery-stat="unused">{{ $stats['unused'] }}</strong></span>
        <span>&middot; Publikasi tercatat: <strong data-gallery-stat="publications">{{ $stats['publications'] }}</strong></span>
      </div>
      <span>
        Menampilkan <strong id="gallery-loaded-count">{{ $loadedCount }}</strong> dari <strong id="gallery-filtered-total">{{ $filteredTotal }}</strong> media
      </span>
    </div>
  </div>

  <!-- Direct Upload Status -->
  <div class="card gallery-upload-progress" id="gallery-upload-progress" hidden>
    <span id="gallery-upload-progress-text">Mengunggah media...</span>
  </div>

  <!-- Bulk Action Toolbar (visible when Pilih mode active or items selected) -->
  <div class="card gallery-bulk-bar" id="gallery-bulk-bar" hidden>
    <div class="gallery-bulk-left">
      <label class="gallery-select-all-label">
        <input type="checkbox" id="gallery-select-all" />
        <span>Pilih semua tampil</span>
      </label>
      <span class="badge-type" id="gallery-selected-count" style="font-size:11.5px;">0 dipilih</span>
      <button type="button" id="btn-gallery-clear-sel" class="filter-clear-link" style="font-size:12px;" hidden>Batal pilih</button>
    </div>
    <div class="gallery-bulk-right">
      <button type="button" id="btn-gallery-bulk-delete" class="btn-danger-outline" disabled>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
        <span>Hapus Terpilih</span>
      </button>
    </div>
  </div>

  <div class="card" id="gallery-empty-state" @if(!$assets->isEmpty()) hidden @endif style="padding:42px 20px;text-align:center;">
    <p style="margin:0 0 8px;font-size:14px;font-weight:600;color:var(--foreground);">Belum ada media tersimpan di galeri</p>
    <p style="margin:0 0 16px;font-size:12.5px;color:var(--muted-text);">Foto dan video yang kamu unggah langsung di sini, dari Buat Post, maupun dari Bulk Post akan tersimpan dan dapat diputar ulang kapan saja.</p>
    <div style="display:inline-flex;gap:8px;flex-wrap:wrap;justify-content:center;">
      <button type="button" class="btn-primary js-gallery-trigger-upload">Unggah Media</button>
      <a href="{{ route('posts.bulk') }}" class="btn-secondary">Buka Bulk Post Generator</a>
    </div>
  </div>

  <div class="gallery-grid" id="gallery-grid" @if($assets->isEmpty()) hidden @endif>
    @foreach ($assets as $asset)
      @php
        $usages = is_array($asset->usages) ? $asset->usages : [];
        $usageCount = count($usages);
        $displayFilename = $asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file);
        $fileBytes = (int) ($asset->file_size ?: 0);
        $sizeFormatted = \App\Http\Controllers\GalleryController::formatBytes($fileBytes);
        $isVideo = \App\Http\Controllers\GalleryController::isVideoAsset($asset);
        $sourceText = $sourceLabels[$asset->source_type] ?? ucfirst($asset->source_type);
        $previewUrl = route('gallery.preview', $asset);
        $deleteUrl = route('gallery.destroy', $asset);
        $itemPayload = [
            'id' => $asset->id,
            'display_name' => $displayFilename,
            'original_name' => $asset->original_name,
            'source_type' => $asset->source_type,
            'source_label' => $sourceText,
            'media_kind' => $isVideo ? 'video' : 'image',
            'is_video' => $isVideo,
            'size_formatted' => $sizeFormatted,
            'width' => $asset->width,
            'height' => $asset->height,
            'usage_count' => $usageCount,
            'usages' => $usages,
            'preview_url' => $previewUrl,
            'delete_url' => $deleteUrl,
            'created_at' => optional($asset->created_at)->format('d M H:i'),
        ];
      @endphp
      <article class="card gallery-card" data-asset-id="{{ $asset->id }}" data-asset-json="{{ json_encode($itemPayload) }}">
        <label class="gallery-card-select" title="Pilih media ini">
          <input type="checkbox" class="gallery-item-checkbox" value="{{ $asset->id }}" aria-label="Pilih {{ $displayFilename }}" />
        </label>

        <div class="gallery-thumb-wrap js-gallery-open-player" role="button" tabindex="0" aria-label="{{ $isVideo ? 'Putar video' : 'Lihat foto' }} {{ $displayFilename }}">
          @if ($isVideo)
            <video src="{{ $previewUrl }}#t=0.3" preload="metadata" muted playsinline></video>
            <span class="gallery-play-badge" aria-hidden="true">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><polygon points="6 4 20 12 6 20 6 4"/></svg>
            </span>
            <span class="gallery-video-pill">VIDEO &middot; {{ $sizeFormatted }}</span>
          @else
            <img src="{{ $previewUrl }}" alt="{{ $displayFilename }}" loading="lazy" />
            @if ($usageCount > 0)
              <span class="gallery-used-dot">Dipakai {{ $usageCount }}&times;</span>
            @endif
          @endif

          <div class="gallery-hover-bar">
            <div class="gallery-hover-meta">
              <div class="gallery-hover-name" title="{{ $displayFilename }}">{{ $displayFilename }}</div>
              <div class="gallery-hover-sub">
                {{ $sizeFormatted }} &middot; {{ $usageCount > 0 ? 'Dipakai ' . $usageCount . '×' : 'Belum Dipublish' }}
              </div>
            </div>
            <button
              type="button"
              class="gallery-hover-del js-gallery-single-delete"
              data-delete-url="{{ $deleteUrl }}"
              data-asset-id="{{ $asset->id }}"
              data-asset-name="{{ $displayFilename }}"
            >Hapus</button>
          </div>
        </div>

        <div class="gallery-card-body">
          <div style="min-width:0;">
            <div class="font-mono gallery-filename" title="{{ $displayFilename }}">{{ $displayFilename }}</div>
            <div class="gallery-meta-line">
              @if ($asset->original_name && $asset->original_name !== $displayFilename)
                <span title="Nama asli">Asli: {{ $asset->original_name }} &middot;</span>
              @endif
              <span>{{ $sizeFormatted }}</span>
              @if ($asset->width && $asset->height)
                <span>&middot; {{ $asset->width }}&times;{{ $asset->height }}px</span>
              @endif
            </div>
            <div class="gallery-list-badges">
              <span class="badge-type">{{ $isVideo ? 'Video' : 'Foto' }}</span>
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
            <div style="display:flex;align-items:center;gap:10px;">
              <button type="button" class="filter-clear-link js-gallery-open-player" style="font-size:11.5px;">
                {{ $isVideo ? 'Putar' : 'Preview' }}
              </button>
              <button
                type="button"
                class="filter-clear-link js-gallery-single-delete"
                data-delete-url="{{ $deleteUrl }}"
                data-asset-id="{{ $asset->id }}"
                data-asset-name="{{ $displayFilename }}"
                style="color:#b91c1c;font-size:11.5px;"
              >Hapus</button>
            </div>
          </div>
        </div>
      </article>
    @endforeach
  </div>

  <div class="gallery-scroll-sentinel" id="gallery-scroll-sentinel" @if($assets->isEmpty()) hidden @endif>
    <span id="gallery-scroll-status">
      @if ($hasMore)
        Scroll ke bawah untuk memuat media lainnya...
      @else
        Semua {{ $filteredTotal }} media sudah ditampilkan.
      @endif
    </span>
    <button type="button" id="btn-gallery-load-more" class="btn-secondary" style="height:30px;padding:0 12px;font-size:12px;" @if(!$hasMore) hidden @endif>
      Muat lebih banyak
    </button>
  </div>

  <!-- Media Player & Detail Modal -->
  <div class="modal-backdrop" id="gallery-player-modal" role="dialog" aria-modal="true" aria-labelledby="gallery-player-title">
    <div class="modal-card" style="max-width:780px;">
      <div class="modal-head">
        <div style="min-width:0;">
          <h3 id="gallery-player-title" style="margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">Preview Media</h3>
          <p id="gallery-player-subtitle" style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);"></p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-gallery-player" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:12px;">
        <div class="gallery-player-stage">
          <video id="gallery-player-video" controls playsinline preload="metadata" hidden></video>
          <img id="gallery-player-image" alt="Preview Media" hidden />
        </div>
        <div id="gallery-player-usage" class="gallery-usage-box"></div>
      </div>
      <div class="modal-foot" style="justify-content:space-between;">
        <a id="gallery-player-download" href="#" target="_blank" rel="noopener" class="btn-secondary" style="text-decoration:none;">Buka / Unduh File</a>
        <div style="display:flex;gap:8px;">
          <button type="button" class="btn-danger-outline" id="btn-gallery-player-delete">Hapus</button>
          <button type="button" class="btn-primary" id="btn-gallery-player-done">Tutup</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    @php
      $galleryJsConfig = [
          'apiUrl' => route('api.gallery.index'),
          'uploadUrl' => route('gallery.upload'),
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
      const toggleSelectBtn = document.getElementById('btn-gallery-toggle-select');
      const loadedCountEl = document.getElementById('gallery-loaded-count');
      const filteredTotalEl = document.getElementById('gallery-filtered-total');
      const sentinelEl = document.getElementById('gallery-scroll-sentinel');
      const scrollStatusEl = document.getElementById('gallery-scroll-status');
      const loadMoreBtn = document.getElementById('btn-gallery-load-more');
      const emptyStateEl = document.getElementById('gallery-empty-state');
      const viewButtons = Array.from(document.querySelectorAll('[data-gallery-view]'));
      const uploadInput = document.getElementById('gallery-direct-upload-input');
      const uploadProgressEl = document.getElementById('gallery-upload-progress');
      const uploadProgressTextEl = document.getElementById('gallery-upload-progress-text');

      const playerModal = document.getElementById('gallery-player-modal');
      const playerTitleEl = document.getElementById('gallery-player-title');
      const playerSubEl = document.getElementById('gallery-player-subtitle');
      const playerVideoEl = document.getElementById('gallery-player-video');
      const playerImgEl = document.getElementById('gallery-player-image');
      const playerUsageEl = document.getElementById('gallery-player-usage');
      const playerDownloadEl = document.getElementById('gallery-player-download');
      const playerDeleteBtn = document.getElementById('btn-gallery-player-delete');

      const selectedIds = new Set();
      let isSelectMode = false;
      let nextPage = cfg.nextPage;
      let hasMore = Boolean(cfg.hasMore);
      let filteredTotal = Number(cfg.filteredTotal || 0);
      let isLoadingMore = false;
      let lastCheckedIndex = null;
      let activeModalItem = null;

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

      // 2. Selection Mode & Bulk Delete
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
        const showBulkBar = (isSelectMode || count > 0) && checkboxes.length > 0;
        if (bulkBarEl) {
          bulkBarEl.hidden = !showBulkBar;
          bulkBarEl.classList.toggle('has-selection', count > 0);
        }
        if (gridEl) {
          gridEl.classList.toggle('is-selecting', isSelectMode || count > 0);
        }
        if (toggleSelectBtn) {
          toggleSelectBtn.classList.toggle('is-active', isSelectMode || count > 0);
          toggleSelectBtn.setAttribute('aria-pressed', (isSelectMode || count > 0) ? 'true' : 'false');
        }
        if (selectedCountEl) selectedCountEl.textContent = count + ' dipilih';
        if (clearSelBtn) clearSelBtn.hidden = count === 0;
        if (bulkDeleteBtn) {
          bulkDeleteBtn.disabled = count === 0;
          const labelSpan = bulkDeleteBtn.querySelector('span');
          if (labelSpan) labelSpan.textContent = count > 0 ? 'Hapus Terpilih (' + count + ')' : 'Hapus Terpilih';
        }

        if (selectAllEl) {
          selectAllEl.checked = checkboxes.length > 0 && checkedVisible === checkboxes.length;
          selectAllEl.indeterminate = checkedVisible > 0 && checkedVisible < checkboxes.length;
        }
      }

      toggleSelectBtn?.addEventListener('click', () => {
        if (selectedIds.size > 0) {
          selectedIds.clear();
          isSelectMode = false;
        } else {
          isSelectMode = !isSelectMode;
        }
        syncSelectionUi();
      });

      function updateCountsAndStats(stats, storage) {
        const cardsCount = gridEl ? gridEl.querySelectorAll('.gallery-card').length : 0;
        if (loadedCountEl) loadedCountEl.textContent = String(cardsCount);
        if (filteredTotalEl) filteredTotalEl.textContent = String(Math.max(cardsCount, filteredTotal));

        if (stats && typeof stats === 'object') {
          document.querySelectorAll('[data-gallery-stat="total"]').forEach((el) => (el.textContent = String(stats.total ?? 0)));
          document.querySelectorAll('[data-gallery-stat="used"]').forEach((el) => (el.textContent = String(stats.used ?? 0)));
          document.querySelectorAll('[data-gallery-stat="unused"]').forEach((el) => (el.textContent = String(stats.unused ?? 0)));
          document.querySelectorAll('[data-gallery-stat="publications"]').forEach((el) => (el.textContent = String(stats.publications ?? 0)));
          document.querySelectorAll('[data-gallery-stat="images"]').forEach((el) => (el.textContent = String(stats.images ?? 0)));
          document.querySelectorAll('[data-gallery-stat="videos"]').forEach((el) => (el.textContent = String(stats.videos ?? 0)));
        }

        if (storage && typeof storage === 'object') {
          const usedEl = document.getElementById('gallery-storage-used');
          const fillEl = document.getElementById('gallery-storage-fill');
          if (usedEl && storage.used_formatted) usedEl.textContent = storage.used_formatted;
          if (fillEl) {
            const pct = Number(storage.used_bytes || 0) > 0 ? Math.max(1, Number(storage.percent || 0)) : 0;
            fillEl.style.width = pct + '%';
          }
        }

        const isEmptyNow = cardsCount === 0 && !hasMore;
        if (gridEl) gridEl.hidden = isEmptyNow;
        if (emptyStateEl) emptyStateEl.hidden = !isEmptyNow;
        if (sentinelEl) sentinelEl.hidden = isEmptyNow;
        if (isEmptyNow && bulkBarEl) bulkBarEl.hidden = true;

        if (!isEmptyNow && scrollStatusEl) {
          scrollStatusEl.textContent = hasMore
            ? 'Scroll ke bawah untuk memuat media lainnya...'
            : 'Semua ' + Math.max(cardsCount, filteredTotal) + ' media sudah ditampilkan.';
        }
      }

      // 3. Usage Builder & Media Player Modal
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

      function openPlayerModal(item) {
        if (!playerModal || !item) return;
        activeModalItem = item;
        const isVideo = Boolean(item.is_video || item.media_kind === 'video');

        if (playerTitleEl) playerTitleEl.textContent = item.display_name || 'Preview Media';
        if (playerSubEl) {
          const metaParts = [isVideo ? 'Video' : 'Foto', item.source_label || '', item.size_formatted || ''];
          if (item.width && item.height) metaParts.push(item.width + '×' + item.height + 'px');
          if (item.created_at) metaParts.push(item.created_at);
          playerSubEl.textContent = metaParts.filter(Boolean).join(' · ');
        }

        if (isVideo) {
          if (playerImgEl) {
            playerImgEl.hidden = true;
            playerImgEl.removeAttribute('src');
          }
          if (playerVideoEl) {
            playerVideoEl.hidden = false;
            playerVideoEl.src = item.preview_url;
            playerVideoEl.load();
            playerVideoEl.play().catch(() => {});
          }
        } else {
          if (playerVideoEl) {
            playerVideoEl.pause();
            playerVideoEl.hidden = true;
            playerVideoEl.removeAttribute('src');
          }
          if (playerImgEl) {
            playerImgEl.hidden = false;
            playerImgEl.src = item.preview_url;
          }
        }

        if (playerUsageEl) {
          playerUsageEl.innerHTML = '<div class="gallery-usage-title">Digunakan di:</div>' + buildUsageHtml(item);
        }
        if (playerDownloadEl) {
          playerDownloadEl.href = item.preview_url || '#';
        }

        playerModal.classList.add('is-open');
      }

      function closePlayerModal() {
        if (!playerModal) return;
        playerModal.classList.remove('is-open');
        if (playerVideoEl) {
          playerVideoEl.pause();
          playerVideoEl.removeAttribute('src');
          playerVideoEl.load();
        }
        activeModalItem = null;
      }

      document.getElementById('btn-close-gallery-player')?.addEventListener('click', closePlayerModal);
      document.getElementById('btn-gallery-player-done')?.addEventListener('click', closePlayerModal);
      playerModal?.addEventListener('click', (e) => {
        if (e.target === playerModal) closePlayerModal();
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && playerModal?.classList.contains('is-open')) {
          closePlayerModal();
        }
      });

      function deleteSingleItem(id, url, name, btnEl) {
        if (!url || !id) return;
        swalConfirm(
          'Hapus media ini?',
          'Media <code>' + escHtml(name || 'ini') + '</code> akan dihapus permanen dari galeri lokal.',
          'Ya, Hapus'
        ).then(async (res) => {
          if (!res.isConfirmed) return;
          if (btnEl) btnEl.disabled = true;
          try {
            const resp = await fetch(url, {
              method: 'DELETE',
              headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
              },
            });
            const json = await resp.json();
            if (!resp.ok || !json.ok) throw new Error(json.message || 'Gagal menghapus media.');

            gridEl?.querySelector('.gallery-card[data-asset-id="' + id + '"]')?.remove();
            selectedIds.delete(id);
            filteredTotal = Math.max(0, filteredTotal - 1);
            if (activeModalItem && Number(activeModalItem.id) === Number(id)) {
              closePlayerModal();
            }
            syncSelectionUi();
            updateCountsAndStats(json.stats, json.storage);
            notifySuccess(json.message || 'Media dihapus.');
            maybeTopUpShortPage();
          } catch (err) {
            if (btnEl) btnEl.disabled = false;
            notifyError(err.message || 'Gagal menghapus media.');
          }
        });
      }

      playerDeleteBtn?.addEventListener('click', () => {
        if (!activeModalItem) return;
        deleteSingleItem(
          Number(activeModalItem.id),
          activeModalItem.delete_url,
          activeModalItem.display_name,
          playerDeleteBtn
        );
      });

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
          e.stopPropagation();
          deleteSingleItem(
            Number(singleDelBtn.getAttribute('data-asset-id')),
            singleDelBtn.getAttribute('data-delete-url'),
            singleDelBtn.getAttribute('data-asset-name') || 'media ini',
            singleDelBtn
          );
          return;
        }

        const openBtn = e.target.closest('.js-gallery-open-player');
        if (openBtn) {
          const card = openBtn.closest('.gallery-card');
          const rawJson = card?.getAttribute('data-asset-json');
          if (!rawJson) return;
          try {
            openPlayerModal(JSON.parse(rawJson));
          } catch (_) {}
        }
      });

      gridEl?.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const openBtn = e.target.closest('.js-gallery-open-player');
        if (!openBtn) return;
        e.preventDefault();
        const card = openBtn.closest('.gallery-card');
        const rawJson = card?.getAttribute('data-asset-json');
        if (!rawJson) return;
        try {
          openPlayerModal(JSON.parse(rawJson));
        } catch (_) {}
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
        isSelectMode = false;
        lastCheckedIndex = null;
        syncSelectionUi();
      });

      bulkDeleteBtn?.addEventListener('click', () => {
        const ids = Array.from(selectedIds);
        if (ids.length === 0) return;

        swalConfirm(
          'Hapus ' + ids.length + ' media terpilih?',
          'Tindakan ini akan menghapus <strong>' + ids.length + ' media</strong> beserta file lokalnya secara permanen.',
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
            if (!resp.ok || !json.ok) throw new Error(json.message || 'Gagal menghapus media terpilih.');

            const deleted = Array.isArray(json.deleted_ids) ? json.deleted_ids : ids;
            deleted.forEach((id) => {
              gridEl?.querySelector('.gallery-card[data-asset-id="' + Number(id) + '"]')?.remove();
              selectedIds.delete(Number(id));
            });
            filteredTotal = Math.max(0, filteredTotal - deleted.length);
            lastCheckedIndex = null;
            if (selectedIds.size === 0) isSelectMode = false;
            syncSelectionUi();
            updateCountsAndStats(json.stats, json.storage);
            notifySuccess(json.message || (deleted.length + ' media dihapus.'));
            maybeTopUpShortPage();
          } catch (err) {
            syncSelectionUi();
            notifyError(err.message || 'Gagal menghapus media terpilih.');
          }
        });
      });

      // 4. Create Card Element (for Infinity Scroll & Direct Upload)
      function createCardElement(item) {
        const article = document.createElement('article');
        article.className = 'card gallery-card' + (selectedIds.has(Number(item.id)) ? ' is-selected' : '');
        article.setAttribute('data-asset-id', String(item.id));
        article.setAttribute('data-asset-json', JSON.stringify(item));

        const displayFilename = item.display_name || item.stored_file || 'media';
        const usageCount = Number(item.usage_count || 0);
        const isVideo = Boolean(item.is_video || item.media_kind === 'video');
        const sizeLabel = item.size_formatted || (Number(item.size_kb || 1) + ' KB');

        const mediaHtml = isVideo
          ? '<video src="' + escHtml(item.preview_url) + '#t=0.3" preload="metadata" muted playsinline></video>' +
            '<span class="gallery-play-badge" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><polygon points="6 4 20 12 6 20 6 4"/></svg></span>' +
            '<span class="gallery-video-pill">VIDEO &middot; ' + escHtml(sizeLabel) + '</span>'
          : '<img src="' + escHtml(item.preview_url) + '" alt="' + escHtml(displayFilename) + '" loading="lazy" />' +
            (usageCount > 0 ? '<span class="gallery-used-dot">Dipakai ' + usageCount + '&times;</span>' : '');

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
          '<label class="gallery-card-select" title="Pilih media ini">' +
            '<input type="checkbox" class="gallery-item-checkbox" value="' + Number(item.id) + '" aria-label="Pilih ' + escHtml(displayFilename) + '" />' +
          '</label>' +
          '<div class="gallery-thumb-wrap js-gallery-open-player" role="button" tabindex="0" aria-label="' + (isVideo ? 'Putar video ' : 'Lihat foto ') + escHtml(displayFilename) + '">' +
            mediaHtml +
            '<div class="gallery-hover-bar">' +
              '<div class="gallery-hover-meta">' +
                '<div class="gallery-hover-name" title="' + escHtml(displayFilename) + '">' + escHtml(displayFilename) + '</div>' +
                '<div class="gallery-hover-sub">' + escHtml(sizeLabel) + ' &middot; ' + (usageCount > 0 ? ('Dipakai ' + usageCount + '&times;') : 'Belum Dipublish') + '</div>' +
              '</div>' +
              '<button type="button" class="gallery-hover-del js-gallery-single-delete" data-delete-url="' + escHtml(item.delete_url) + '" data-asset-id="' + Number(item.id) + '" data-asset-name="' + escHtml(displayFilename) + '">Hapus</button>' +
            '</div>' +
          '</div>' +
          '<div class="gallery-card-body">' +
            '<div style="min-width:0;">' +
              '<div class="font-mono gallery-filename" title="' + escHtml(displayFilename) + '">' + escHtml(displayFilename) + '</div>' +
              '<div class="gallery-meta-line">' + origMeta + '<span>' + escHtml(sizeLabel) + '</span>' + dimsMeta + '</div>' +
              '<div class="gallery-list-badges"><span class="badge-type">' + (isVideo ? 'Video' : 'Foto') + '</span><span class="badge-type">' + escHtml(item.source_label) + '</span>' + listUsageBadgeHtml + '</div>' +
            '</div>' +
            '<div class="gallery-usage-box">' +
              '<div class="gallery-usage-title">Digunakan di:</div>' +
              buildUsageHtml(item) +
            '</div>' +
            '<div class="gallery-card-footer">' +
              '<span style="font-size:11px;color:var(--muted-text);">' + escHtml(item.created_at || '') + '</span>' +
              '<div style="display:flex;align-items:center;gap:10px;">' +
                '<button type="button" class="filter-clear-link js-gallery-open-player" style="font-size:11.5px;">' + (isVideo ? 'Putar' : 'Preview') + '</button>' +
                '<button type="button" class="filter-clear-link js-gallery-single-delete" data-delete-url="' + escHtml(item.delete_url) + '" data-asset-id="' + Number(item.id) + '" data-asset-name="' + escHtml(displayFilename) + '" style="color:#b91c1c;font-size:11.5px;">Hapus</button>' +
              '</div>' +
            '</div>' +
          '</div>';

        return article;
      }

      // 5. Direct Upload Button (Foto & Video up to 100 MB)
      document.querySelectorAll('.js-gallery-trigger-upload').forEach((btn) => {
        btn.addEventListener('click', () => uploadInput?.click());
      });

      function uploadMediaFile(file) {
        return new Promise((resolve, reject) => {
          const fd = new FormData();
          fd.append('file', file);
          const xhr = new XMLHttpRequest();
          xhr.open('POST', cfg.uploadUrl, true);
          xhr.setRequestHeader('Accept', 'application/json');
          xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);

          xhr.upload.addEventListener('progress', (evt) => {
            if (evt.lengthComputable && uploadProgressTextEl) {
              const pct = Math.min(100, Math.round((evt.loaded / evt.total) * 100));
              uploadProgressTextEl.textContent = pct >= 100
                ? 'Menyimpan ' + file.name + ' ke galeri...'
                : 'Mengunggah ' + file.name + ' (' + pct + '%)...';
            }
          });

          xhr.addEventListener('load', () => {
            let json = null;
            try { json = xhr.responseText ? JSON.parse(xhr.responseText) : null; } catch (_) {}
            if (xhr.status >= 200 && xhr.status < 300 && json?.ok) {
              resolve(json);
            } else {
              reject(new Error(json?.error?.message || json?.message || ('Gagal mengunggah ' + file.name + ' (HTTP ' + xhr.status + ')')));
            }
          });
          xhr.addEventListener('error', () => reject(new Error('Koneksi terputus saat mengunggah ' + file.name)));
          xhr.send(fd);
        });
      }

      uploadInput?.addEventListener('change', async () => {
        const files = Array.from(uploadInput.files || []);
        if (files.length === 0) return;

        if (uploadProgressEl) uploadProgressEl.hidden = false;
        let uploadedCount = 0;

        try {
          for (const file of files) {
            if (file.size > 100 * 1024 * 1024) {
              notifyError('Ukuran ' + file.name + ' melebihi batas 100 MB.');
              continue;
            }
            if (uploadProgressTextEl) uploadProgressTextEl.textContent = 'Mengunggah ' + file.name + '...';
            try {
              const res = await uploadMediaFile(file);
              if (res.item && gridEl) {
                gridEl.prepend(createCardElement(res.item));
                filteredTotal += 1;
                uploadedCount += 1;
              }
              updateCountsAndStats(res.stats, res.storage);
            } catch (err) {
              notifyError(err.message || ('Gagal mengunggah ' + file.name));
            }
          }
          if (uploadedCount > 0) {
            notifySuccess(uploadedCount + ' media berhasil diunggah.');
          }
        } finally {
          if (uploadProgressEl) uploadProgressEl.hidden = true;
          uploadInput.value = '';
        }
      });

      // 6. Infinity Scroll
      async function loadMore() {
        if (!hasMore || isLoadingMore || !nextPage || !gridEl) return;
        isLoadingMore = true;
        if (scrollStatusEl) scrollStatusEl.textContent = 'Memuat media berikutnya...';
        if (loadMoreBtn) loadMoreBtn.disabled = true;

        try {
          const params = new URLSearchParams({
            page: String(nextPage),
            per_page: String(cfg.perPage || 24),
            require_file: '0',
            q: cfg.filters?.q || '',
            source: cfg.filters?.source || 'all',
            usage: cfg.filters?.usage || 'all',
            type: cfg.filters?.type || 'all',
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
          updateCountsAndStats(json.stats, json.storage);
        } catch (err) {
          if (scrollStatusEl) scrollStatusEl.textContent = 'Gagal memuat media berikutnya. Coba lagi.';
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
@endsection
