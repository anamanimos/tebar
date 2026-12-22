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
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Galeri</h1>
      <div style="display:flex;align-items:center;gap:6px;margin-top:4px;">
        <span class="badge-type">Media</span>
        <span class="badge-status connected">
          <span class="dot"></span>
          <span id="mobile-gallery-count">{{ $stats['total'] }} gambar</span>
        </span>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:6px;">
      <button type="button" class="btn-secondary" data-open-gallery-upload style="height:32px;padding:0 10px;font-size:12px;">Upload</button>
      <a href="{{ route('posts.bulk') }}" class="btn-primary" style="height:32px;padding:0 12px;font-size:12.5px;">+ Bulk Post</a>
    </div>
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
  @endphp

  <!-- Standardized Section Header matching /posts -->
  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Galeri Gambar &amp; Riwayat Pemakaian</h1>
          <span class="badge-type" id="gallery-count-pill">{{ $stats['total'] }} gambar</span>
          @if (!empty($activeWorkspaceId))
            <span class="badge-status connected" title="Gambar baru otomatis tersimpan ke galeri workspace ini">
              <span class="dot"></span>
              <span>{{ $galleryScope === 'all' ? 'Semua Workspace' : 'Workspace: '.$activeWorkspaceName }}</span>
            </span>
          @endif
        </div>
        <p class="section-sub" id="gallery-summary">
          Menampilkan {{ $assets->count() }} dari {{ $stats['total'] }} gambar &middot; {{ $stats['publications'] }} publikasi tercatat &middot; Retensi: <a href="{{ route('settings.index') }}" style="color:var(--primary);text-decoration:underline;">{{ $autoDeletePolicyLabel ?? 'Simpan permanen' }}</a>
          @if (!empty($activeWorkspaceId) && count($accessibleWorkspaces ?? []) > 1)
            &middot;
            @if ($galleryScope === 'all')
              <a href="{{ route('gallery.index', ['scope' => 'workspace']) }}" style="color:var(--primary);text-decoration:underline;">Filter Workspace Aktif ({{ $activeWorkspaceName }})</a>
            @else
              <a href="{{ route('gallery.index', ['scope' => 'all']) }}" style="color:var(--primary);text-decoration:underline;">Lihat Semua Workspace</a>
            @endif
          @endif
        </p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
      <span style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--success-text);">
        <span style="width:7px;height:7px;border-radius:9999px;background:var(--success-dot);"></span>
        <span id="gallery-ratio-text">{{ $stats['used'] }}/{{ $stats['total'] }} dipakai</span>
      </span>

      <div class="gallery-view-switch" role="group" aria-label="Mode tampilan galeri">
        <button type="button" class="gallery-view-btn is-active" data-gallery-view="grid" title="Tampilan Grid" aria-pressed="true">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
        </button>
        <button type="button" class="gallery-view-btn" data-gallery-view="list" title="Tampilan Daftar" aria-pressed="false">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/></svg>
        </button>
      </div>

      <button type="button" class="btn-primary" id="btn-open-gallery-upload" data-open-gallery-upload style="height:32px;padding:0 13px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
        <span>Upload Gambar</span>
      </button>

      <a href="{{ route('posts.bulk') }}" class="btn-secondary" style="height:32px;padding:0 13px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span>Buat Bulk Post</span>
      </a>
    </div>
  </div>

  <!-- Standard Filter Bar & Multiselect Modal matching /posts -->
  @include('partials.filter-toolbar', [
    'searchId' => 'search-gallery',
    'searchPlaceholder' => 'Cari nama file, akun, platform, atau kata kunci...',
    'modalTitle' => 'Filter Galeri Media',
  ])

  @if ($assets->isEmpty())
    <div class="card" style="padding:42px 20px;text-align:center;">
      <p style="margin:0 0 8px;font-size:14px;font-weight:600;color:var(--foreground);">Belum ada gambar tersimpan di galeri{{ !empty($activeWorkspaceId) ? ' workspace '.$activeWorkspaceName : '' }}</p>
      <p style="margin:0 0 16px;font-size:12.5px;color:var(--muted-text);">Gambar yang diupload langsung di sini maupun dari Bulk Post / Buat Post akan otomatis tersimpan ke galeri workspace terpilih.</p>
      <div style="display:inline-flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:center;">
        <button type="button" class="btn-primary" data-open-gallery-upload>Upload Gambar ke Galeri</button>
        <a href="{{ route('posts.bulk') }}" class="btn-secondary">Buka Bulk Post Generator</a>
      </div>
    </div>
  @else
    <div id="gallery-browser-root" data-view="grid">
      <!-- Google Drive Grid View -->
      <div id="gallery-grid-view" class="drive-grid">
        @foreach ($assets as $asset)
          @php
            $usages = is_array($asset->usages) ? $asset->usages : [];
            $usageCount = count($usages);
            $displayFilename = $asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file);
            $sizeKb = max(1, (int) round(($asset->file_size ?: 0) / 1024));
            $sourceText = $sourceLabels[$asset->source_type] ?? ucfirst($asset->source_type);
            $previewUrl = route('gallery.preview', $asset);
            $createdLabel = optional($asset->created_at)->format('d M H:i') ?? '-';
            $isTelegram = ! empty($asset->telegram_file_id);
            $platformsUsed = array_values(array_unique(array_filter(array_map(fn ($u) => (string) ($u['platform'] ?? ''), $usages))));
            $detailJson = [
                'id' => $asset->id,
                'name' => $displayFilename,
                'original_name' => $asset->original_name,
                'preview_url' => $previewUrl,
                'size_kb' => $sizeKb,
                'dimensions' => ($asset->width && $asset->height) ? "{$asset->width}×{$asset->height}px" : null,
                'source' => $sourceText,
                'source_type' => $asset->source_type,
                'usage_status' => $usageCount > 0 ? 'used' : 'unused',
                'storage' => $isTelegram ? 'telegram' : 'local',
                'platforms' => $platformsUsed,
                'publications_count' => $usageCount,
                'telegram' => $isTelegram,
                'created_at' => $createdLabel,
                'usages' => $usages,
            ];
          @endphp
          <article class="drive-file-card" data-gallery-item="{{ $asset->id }}" data-used="{{ $usageCount > 0 ? '1' : '0' }}" data-gallery-detail='@json($detailJson)'>
            <div class="drive-card-head">
              <span class="drive-file-type-icon" aria-hidden="true">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
              </span>
              <button type="button" class="drive-card-title" data-gallery-preview="{{ $asset->id }}" title="{{ $displayFilename }}">{{ $displayFilename }}</button>
              @if (!empty($asset->telegram_file_id))
                <span class="drive-tg-dot" title="Tersimpan di Telegram Storage">TG</span>
              @endif
              <button type="button" class="drive-icon-btn" data-gallery-preview="{{ $asset->id }}" title="Preview &amp; Riwayat">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
              </button>
              <button type="button" class="drive-icon-btn is-danger" data-gallery-delete="{{ route('gallery.destroy', $asset) }}" data-gallery-id="{{ $asset->id }}" data-gallery-name="{{ $displayFilename }}" title="Hapus gambar">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
              </button>
            </div>

            <button type="button" class="drive-card-thumb" data-gallery-preview="{{ $asset->id }}" aria-label="Preview {{ $displayFilename }}">
              <img src="{{ $previewUrl }}" alt="{{ $displayFilename }}" loading="lazy" />
            </button>

            <div class="drive-card-foot">
              <span class="drive-card-meta-text" title="{{ $sourceText }} &middot; {{ $createdLabel }}">
                {{ $sizeKb }} KB
                @if ($asset->delete_after_at)
                  &middot; <span style="color:#b45309;font-weight:600;" title="Akan dihapus otomatis {{ $asset->delete_after_at->format('d M Y H:i') }}">Hapus {{ $asset->delete_after_at->diffForHumans() }}</span>
                @endif
              </span>
              @if ($usageCount > 0)
                <span class="drive-usage-pill is-used">Dipakai {{ $usageCount }}&times;</span>
              @else
                <span class="drive-usage-pill is-unused">Belum Dipakai</span>
              @endif
            </div>
          </article>
        @endforeach
      </div>

      <!-- Google Drive List View -->
      <div id="gallery-list-view" class="card drive-list-card" hidden>
        <div class="drive-list-scroll">
          <table class="drive-list-table">
            <thead>
              <tr>
                <th>Nama File</th>
                <th>Sumber</th>
                <th>Riwayat Pemakaian</th>
                <th>Ukuran</th>
                <th>Tanggal</th>
                <th style="text-align:right;">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($assets as $asset)
                @php
                  $usages = is_array($asset->usages) ? $asset->usages : [];
                  $usageCount = count($usages);
                  $displayFilename = $asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file);
                  $sizeKb = max(1, (int) round(($asset->file_size ?: 0) / 1024));
                  $sourceText = $sourceLabels[$asset->source_type] ?? ucfirst($asset->source_type);
                  $previewUrl = route('gallery.preview', $asset);
                  $createdLabel = optional($asset->created_at)->format('d M H:i') ?? '-';
                @endphp
                <tr data-gallery-item="{{ $asset->id }}" data-used="{{ $usageCount > 0 ? '1' : '0' }}">
                  <td>
                    <div class="drive-list-name-cell">
                      <button type="button" class="drive-list-thumb" data-gallery-preview="{{ $asset->id }}" aria-label="Preview {{ $displayFilename }}">
                        <img src="{{ $previewUrl }}" alt="{{ $displayFilename }}" loading="lazy" />
                      </button>
                      <div class="drive-list-name-meta">
                        <div class="drive-list-title-row">
                          <button type="button" class="drive-list-filename font-mono" data-gallery-preview="{{ $asset->id }}" title="{{ $displayFilename }}">{{ $displayFilename }}</button>
                          @if (!empty($asset->telegram_file_id))
                            <span class="drive-tg-dot" title="Tersimpan di Telegram Storage">Telegram</span>
                          @endif
                        </div>
                        @if ($asset->original_name && $asset->original_name !== $displayFilename)
                          <span class="drive-list-sub">Asli: {{ $asset->original_name }}</span>
                        @endif
                      </div>
                    </div>
                  </td>
                  <td>
                    <span class="drive-list-source">{{ $sourceText }}</span>
                  </td>
                  <td>
                    @if ($usageCount === 0)
                      <span class="drive-usage-pill is-unused">Belum Dipublish</span>
                    @else
                      <div class="drive-list-usage-wrap">
                        <span class="drive-usage-pill is-used">Dipakai {{ $usageCount }}&times;</span>
                        <div class="drive-list-usage-items">
                          @foreach (array_slice($usages, 0, 2) as $u)
                            <span class="drive-list-usage-line">
                              <strong>{{ $u['platform_label'] ?? ucfirst((string) ($u['platform'] ?? 'Platform')) }}</strong> &middot; {{ $u['account_name'] ?? ($u['account_id'] ?? '-') }}
                              @if (!empty($u['keyword']))
                                ({{ $u['keyword'] }})
                              @endif
                              @if (!empty($u['scheduled_at']))
                                &middot; {{ str_replace('T', ' ', (string) $u['scheduled_at']) }} WIB
                              @endif
                            </span>
                          @endforeach
                          @if ($usageCount > 2)
                            <button type="button" class="drive-list-more-btn" data-gallery-preview="{{ $asset->id }}">+ {{ $usageCount - 2 }} pemakaian lainnya</button>
                          @endif
                        </div>
                      </div>
                    @endif
                  </td>
                  <td>
                    <span class="drive-list-size">{{ $sizeKb }} KB</span>
                    @if ($asset->width && $asset->height)
                      <span class="drive-list-sub">{{ $asset->width }}&times;{{ $asset->height }}px</span>
                    @endif
                  </td>
                  <td>
                    <span class="drive-list-date">{{ $createdLabel }}</span>
                  </td>
                  <td style="text-align:right;">
                    <div class="drive-list-actions">
                      <button type="button" class="drive-icon-btn" data-gallery-preview="{{ $asset->id }}" title="Preview &amp; Riwayat">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                      </button>
                      <button type="button" class="drive-icon-btn is-danger" data-gallery-delete="{{ route('gallery.destroy', $asset) }}" data-gallery-id="{{ $asset->id }}" data-gallery-name="{{ $displayFilename }}" title="Hapus gambar">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                      </button>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>

      <!-- Empty Filter State matching /posts -->
      <div class="card empty-state" id="gallery-filter-empty" hidden style="margin-top:0;">
        <h3>Tidak ada gambar yang cocok</h3>
        <p id="gallery-empty-desc">Coba ubah kata kunci pencarian atau reset filter galeri untuk melihat semua gambar.</p>
        <button type="button" class="btn-secondary" id="btn-clear-gallery-filter">Reset Filter</button>
      </div>
    </div>
  @endif

  <!-- Modal Upload Gambar ke Galeri Workspace Terpilih -->
  <div class="modal-backdrop" id="gallery-upload-modal" role="dialog" aria-modal="true" aria-labelledby="gallery-upload-modal-title">
    <div class="modal-card" style="max-width:500px;">
      <div class="modal-head">
        <div>
          <h3 id="gallery-upload-modal-title">Upload Gambar ke Galeri</h3>
          <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Gambar tersimpan otomatis ke galeri &amp; penyimpanan Telegram pemilik workspace terpilih</p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-gallery-upload" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="gallery-upload-form" method="POST" action="{{ route('gallery.upload') }}" enctype="multipart/form-data">
        @csrf
        <div class="modal-body" style="gap:12px;">
          @if (!empty($accessibleWorkspaces))
            <div class="field-group">
              <label for="gallery-upload-workspace">Workspace Tujuan</label>
              <select id="gallery-upload-workspace" name="workspace_id" class="field-control">
                @foreach ($accessibleWorkspaces as $wsOpt)
                  <option value="{{ $wsOpt['id'] }}" {{ ($activeWorkspaceId ?? '') === $wsOpt['id'] ? 'selected' : '' }}>
                    {{ $wsOpt['name'] }} ({{ !empty($wsOpt['is_owner']) ? 'Pemilik' : 'Karyawan' }})
                  </option>
                @endforeach
              </select>
            </div>
          @else
            <input type="hidden" name="workspace_id" value="{{ $activeWorkspaceId ?? '' }}" />
          @endif

          <div class="field-group">
            <label for="gallery-upload-files">Pilih File Gambar (bisa pilih banyak sekaligus, maks 15 MB/file)</label>
            <input type="file" id="gallery-upload-files" name="images[]" class="field-control" accept="image/jpeg,image/png,image/webp,image/gif" multiple required style="padding:7px 10px;" />
            <div id="gallery-upload-file-list" style="font-size:11.5px;color:var(--muted-text);margin-top:4px;">Belum ada file dipilih.</div>
          </div>
        </div>
        <div class="modal-foot">
          <button type="button" class="btn-secondary" id="btn-cancel-gallery-upload">Batal</button>
          <button type="submit" class="btn-primary" id="btn-submit-gallery-upload">Upload ke Galeri</button>
        </div>
      </form>
    </div>
  </div>
@endsection
