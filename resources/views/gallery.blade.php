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
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">{{ $stats['total'] }} gambar tersimpan</p>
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
      <strong class="gallery-stat-value">{{ $stats['total'] }}</strong>
    </div>
    <div class="card gallery-stat-card is-emerald">
      <span class="gallery-stat-label">Sudah Digunakan</span>
      <strong class="gallery-stat-value">{{ $stats['used'] }}</strong>
    </div>
    <div class="card gallery-stat-card">
      <span class="gallery-stat-label">Belum Digunakan</span>
      <strong class="gallery-stat-value">{{ $stats['unused'] }}</strong>
    </div>
    <div class="card gallery-stat-card">
      <span class="gallery-stat-label">Total Publikasi Tercatat</span>
      <strong class="gallery-stat-value">{{ $stats['publications'] }}</strong>
    </div>
  </div>

  <!-- Filter Bar -->
  <form method="GET" action="{{ route('gallery.index') }}" class="card gallery-filter-bar" style="margin-bottom:16px;">
    <input type="text" name="q" value="{{ $filters['q'] }}" class="field-control" style="flex:1;min-width:220px;height:36px;" placeholder="Cari nama file, akun, platform, atau kata kunci..." />
    <select name="source" class="field-control" style="width:185px;height:36px;">
      <option value="all" {{ $filters['source'] === 'all' ? 'selected' : '' }}>Semua Sumber</option>
      @foreach ($sourceLabels as $sKey => $sLabel)
        <option value="{{ $sKey }}" {{ $filters['source'] === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
      @endforeach
    </select>
    <select name="usage" class="field-control" style="width:185px;height:36px;">
      <option value="all" {{ $filters['usage'] === 'all' ? 'selected' : '' }}>Semua Pemakaian</option>
      <option value="used" {{ $filters['usage'] === 'used' ? 'selected' : '' }}>Sudah Digunakan</option>
      <option value="unused" {{ $filters['usage'] === 'unused' ? 'selected' : '' }}>Belum Digunakan</option>
    </select>
    <button type="submit" class="btn-secondary" style="height:36px;padding:0 14px;">Filter</button>
    @if ($filters['q'] !== '' || $filters['source'] !== 'all' || $filters['usage'] !== 'all')
      <a href="{{ route('gallery.index') }}" class="filter-clear-link">Reset</a>
    @endif
  </form>

  @if ($assets->isEmpty())
    <div class="card" style="padding:42px 20px;text-align:center;">
      <p style="margin:0 0 8px;font-size:14px;font-weight:600;color:var(--foreground);">Belum ada gambar tersimpan di galeri</p>
      <p style="margin:0 0 16px;font-size:12.5px;color:var(--muted-text);">Gambar yang diupload atau digenerate dari halaman Bulk Post maupun Buat Post akan tampil otomatis di sini lengkap dengan riwayat pemakaiannya.</p>
      <a href="{{ route('posts.bulk') }}" class="btn-primary">Buka Bulk Post Generator</a>
    </div>
  @else
    <div class="gallery-grid">
      @foreach ($assets as $asset)
        @php
          $usages = is_array($asset->usages) ? $asset->usages : [];
          $usageCount = count($usages);
          $displayFilename = $asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file);
          $sizeKb = max(1, (int) round(($asset->file_size ?: 0) / 1024));
          $sourceText = $sourceLabels[$asset->source_type] ?? ucfirst($asset->source_type);
        @endphp
        <article class="card gallery-card">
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
            <div>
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
              <form method="POST" action="{{ route('gallery.destroy', $asset) }}" onsubmit="return confirm('Hapus gambar ini dari galeri lokal?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="filter-clear-link" style="color:#b91c1c;font-size:11.5px;">Hapus</button>
              </form>
            </div>
          </div>
        </article>
      @endforeach
    </div>
  @endif
@endsection
