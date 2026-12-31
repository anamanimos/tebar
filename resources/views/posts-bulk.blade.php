@extends('layouts.app')

@section('title', 'Bulk Post AI & Jadwal — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('posts.index') }}/">Posts</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Bulk Post</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Bulk Post AI</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Excel + Generate AI + Jadwal Merata</p>
    </div>
    <a href="{{ route('posts.index') }}/" class="btn-secondary">Kembali</a>
  </header>
@endsection

@section('content')
  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">Bulk Post Generator &amp; Jadwal</h1>
        <p class="section-sub">Bagi konten merata ke akun terpilih, generate variasi gambar (Opsi A/B) + caption Excel + rename file, lalu jadwalkan bertahap</p>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span class="badge-type" id="bulk-active-draft-badge" hidden>Draft #<span id="bulk-active-draft-id"></span></span>
      <button type="button" class="btn-secondary" id="btn-bulk-drafts">
        <span>Draft Tersimpan (<span id="bulk-drafts-count">{{ $bulkDraftsCount ?? 0 }}</span>)</span>
      </button>
      <button type="button" class="btn-secondary" id="btn-bulk-save-draft">
        <span>Simpan Draft</span>
      </button>
      <a href="{{ route('posts.index') }}/" class="btn-secondary">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
        <span>Kembali ke Posts</span>
      </a>
    </div>
  </div>

  @if ($payload['source'] === 'live_error' && $payload['error'])
    <div class="api-notice is-error" role="alert" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <span><strong>Gagal memuat akun dari <code>{{ $payload['endpoint'] }}</code></strong> — {{ $payload['error']['message'] }}</span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Perbarui API Key</button>
    </div>
  @elseif ($payload['source'] === 'unconfigured')
    <div class="api-notice" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <span>Belum ada <code>TEBAR_API_KEY</code>. Set API Key untuk memuat akun tertaut &amp; menjadwalkan post ke Tebar.</span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Set API Key</button>
    </div>
  @endif

  <div class="bulk-wizard-grid" id="bulk-post-app">
    <!-- Left 3-Column Navigation & Persistent Key-Info Panel -->
    <aside class="bulk-wizard-nav-col">
      <div class="bulk-wizard-hud card" id="bulk-wizard-hud">
        <div class="bulk-hud-section-title">Alur Langkah</div>
        <div class="bulk-stepper-row" role="tablist" aria-label="Langkah Bulk Post">
          <button type="button" class="bulk-step-tab is-active" data-bulk-step-btn="1" role="tab" aria-selected="true">
            <span class="bulk-step-num">1</span>
            <span class="bulk-step-text">
              <strong>Platform &amp; Akun</strong>
              <small id="hud-step-sub-1">Belum dipilih</small>
            </span>
          </button>
          <button type="button" class="bulk-step-tab" data-bulk-step-btn="2" role="tab" aria-selected="false">
            <span class="bulk-step-num">2</span>
            <span class="bulk-step-text">
              <strong>Generator Konten</strong>
              <small id="hud-step-sub-2">Data &amp; spintax</small>
            </span>
          </button>
          <button type="button" class="bulk-step-tab" data-bulk-step-btn="3" role="tab" aria-selected="false">
            <span class="bulk-step-num">3</span>
            <span class="bulk-step-text">
              <strong>Gambar &amp; Nama File</strong>
              <small id="hud-step-sub-3">Opsi A / B</small>
            </span>
          </button>
          <button type="button" class="bulk-step-tab" data-bulk-step-btn="4" role="tab" aria-selected="false">
            <span class="bulk-step-num">4</span>
            <span class="bulk-step-text">
              <strong>Jadwal Bertahap</strong>
              <small id="hud-step-sub-4">Interval waktu</small>
            </span>
          </button>
          <button type="button" class="bulk-step-tab" data-bulk-step-btn="5" role="tab" aria-selected="false">
            <span class="bulk-step-num">5</span>
            <span class="bulk-step-text">
              <strong>Preview &amp; Eksekusi</strong>
              <small id="hud-step-sub-5">Tabel &amp; kirim</small>
            </span>
          </button>
        </div>

        <div class="bulk-hud-divider"></div>
        <div class="bulk-hud-section-title">Informasi Kunci</div>
        <div class="bulk-hud-metrics" id="bulk-sticky-summary" aria-live="polite">
          <div class="bulk-hud-chip is-highlight">
            <span class="bulk-hud-label">Jumlah Konten</span>
            <strong class="bulk-hud-value" id="hud-total-contents">0 konten</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">Target Platform &amp; Akun</span>
            <strong class="bulk-hud-value" id="hud-targets">0 akun dipilih</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">Data &amp; Variasi Spintax</span>
            <strong class="bulk-hud-value" id="hud-data-spintax">0 baris &middot; 1 variasi</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">Gambar &amp; Metode</span>
            <strong class="bulk-hud-value" id="hud-image-status">Belum dipilih &middot; Opsi A</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">Rentang Jadwal</span>
            <strong class="bulk-hud-value" id="hud-schedule-window">Per 1 Jam</strong>
          </div>
          <div class="bulk-hud-chip" style="background:#f5f3ff;border-color:#ddd6fe;">
            <span class="bulk-hud-label" style="color:#5b21b6;">Generate Gambar (Opsional)</span>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-top:2px;">
              <strong class="bulk-hud-value" style="color:#4c1d95;margin-top:0;"><span id="bulk-hud-gemini-count">0</span> gambar</strong>
              <a href="https://share.gemini.google/tRpSL2MK0UQl" target="_blank" rel="noopener noreferrer" style="font-size:11px;font-weight:700;color:#6d28d9;text-decoration:underline;white-space:nowrap;">Gemini Canvas &nearr;</a>
            </div>
            <span style="display:block;font-size:10.5px;color:#5b21b6;margin-top:3px;line-height:1.35;">Download <code>.ZIP</code> di link ini lalu upload via <strong>Upload Gambar Bulk</strong>.</span>
          </div>
        </div>
      </div>
    </aside>

    <!-- Right 9-Column Content & Wizard Controls -->
    <div class="bulk-wizard-content-col" id="bulk-wizard-main">
    <!-- 1. Platform, Akun & Distribusi Merata -->
    <section class="card bulk-section bulk-step-panel" data-bulk-step-panel="1">
      <div class="bulk-step-head">
        <div>
          <h2 class="section-title" style="font-size:15px;">1. Pilih Platform, Akun Tujuan &amp; Pembagian Merata</h2>
          <p class="section-sub">Pilih platform yang dituju lalu centang akun pada platform tersebut. Setiap akun ditandai koneksinya (<strong>Tebar API</strong>, <strong>Aiograpi</strong>, atau <strong>GOWA</strong>) dan konten dibagi merata (<em>round-robin</em>) ke akun terpilih.</p>
        </div>
        <div style="display:flex;gap:10px;align-items:center;">
          <button type="button" class="filter-clear-link" id="btn-bulk-select-all">Pilih Semua</button>
          <button type="button" class="filter-clear-link" id="btn-bulk-clear-all">Reset</button>
        </div>
      </div>

      <div class="field-group" style="margin-bottom:12px;">
        <label>Platform Tujuan</label>
        <div class="bulk-platform-pills" id="bulk-platform-pills"></div>
      </div>

      <div class="field-group" style="margin-bottom:12px;">
        <label>Akun pada Platform Terpilih</label>
        <div class="target-accounts-grid" id="bulk-accounts-grid" style="max-height:220px;"></div>
      </div>

      <div class="bulk-distribution-bar">
        <div class="field-group" style="flex:1;min-width:240px;">
          <label for="bulk-dist-mode">Skema Pembagian ke Akun</label>
          <select id="bulk-dist-mode" class="field-control">
            <option value="round_robin_per_platform" selected>Bagi merata (Round-Robin) ke akun terpilih tiap platform</option>
            <option value="round_robin_global">Bagi merata (Round-Robin) 1 konten ke 1 akun bergantian lintas semua akun</option>
          </select>
        </div>
        <div class="field-group" style="flex:1;min-width:240px;">
          <label for="bulk-platform-image-mode">Variasi Gambar Antar Platform</label>
          <select id="bulk-platform-image-mode" class="field-control">
            <option value="same" selected>Beda platform gambar sama (1 gambar &amp; caption ke semua platform)</option>
            <option value="different">Beda platform beda gambar (1 gambar unik per platform)</option>
          </select>
        </div>
        <div class="bulk-dist-summary" id="bulk-dist-summary">Pilih platform &amp; akun tujuan di atas.</div>
      </div>
    </section>

    <!-- 2. Generator Caption, Judul+Artikel & Hashtag (Spintax, Dinamis & Multi-Kolom) -->
    <section class="card bulk-section bulk-step-panel" data-bulk-step-panel="2" hidden>
      <div class="bulk-step-head">
        <div>
          <h2 class="section-title" style="font-size:15px;">2. Generator Caption, Judul + Artikel &amp; Hashtag (Spintax &amp; Dinamis)</h2>
          <p class="section-sub">Isi kata kunci manual, paste, atau <strong>import satuan per kolom</strong> (jumlah data tiap kolom boleh berbeda). Default 5 kolom rapat ala Excel, dan format template bisa disesuaikan per platform.</p>
        </div>
        <span class="badge-type" id="bulk-excel-badge">5 Kolom Default · Siap Diisi</span>
      </div>

      <!-- 2A. Dense Excel-like 5-Column Keyword & Variable Grid -->
      <div class="bulk-subcard" style="position:relative;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
            <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:11.5px;" id="btn-bulk-add-col">+ Tambah Kolom</button>
            <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:11.5px;" id="btn-bulk-add-row">+ Tambah Baris</button>
            <label class="btn-secondary" style="height:30px;padding:0 10px;font-size:11.5px;cursor:pointer;" title="Import seluruh file tabel ke semua kolom sekaligus">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
              <span>Import Semua Kolom (.xlsx/.csv)</span>
              <input type="file" id="bulk-excel-input" accept=".xlsx,.csv,.txt" hidden />
            </label>
            <label class="option-check-row" style="font-size:11.5px;">
              <input type="checkbox" id="bulk-excel-has-header" checked />
              <span>Baris 1 import = header</span>
            </label>
          </div>

          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <div style="display:flex;align-items:center;gap:5px;">
              <label for="bulk-data-combine-mode" style="font-size:11.5px;font-weight:600;color:var(--body);">Mode Kolom:</label>
              <select id="bulk-data-combine-mode" class="field-control" style="height:30px;font-size:11.5px;">
                <option value="cartesian" selected>Kombinasi Antar Kolom (Kol A &times; Kol B &times; ...)</option>
                <option value="rows">Sesuai Baris Tabel (Kosong jika habis)</option>
                <option value="rows_cycle">Sesuai Baris (Rotasi kolom yang lebih pendek)</option>
              </select>
            </div>
          </div>
        </div>

        <input type="file" id="bulk-col-file-input" accept=".txt,.csv,.xlsx" hidden />

        <!-- Per-Column Import / Paste Popover -->
        <div class="bulk-col-import-popover" id="bulk-col-import-popover" hidden>
          <div class="composer-option-popover-head">
            <span id="bulk-col-import-title">Import ke Kolom A</span>
            <button type="button" class="filter-clear-link" id="btn-close-col-import">Tutup</button>
          </div>
          <div style="display:flex;flex-direction:column;gap:8px;">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
              <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:11.5px;" id="btn-col-upload-file">
                Upload File (.txt / .csv / .xlsx)
              </button>
              <span style="font-size:11px;color:var(--muted-text);">atau paste daftar baris di bawah:</span>
            </div>
            <textarea id="bulk-col-paste-text" class="field-control" style="height:96px;padding:7px 9px;font-size:12px;resize:vertical;" placeholder="Satu kata kunci / nilai per baris..."></textarea>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
              <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <label class="option-check-row" style="font-size:11.5px;">
                  <input type="checkbox" id="bulk-col-import-skip-header" />
                  <span>Lewati baris 1 (header file)</span>
                </label>
                <label class="option-check-row" style="font-size:11.5px;">
                  <input type="checkbox" id="bulk-col-import-append" />
                  <span>Tambahkan di bawah</span>
                </label>
              </div>
              <button type="button" class="btn-primary" style="height:30px;padding:0 12px;font-size:11.5px;" id="btn-col-apply-paste">Terapkan ke Kolom Ini</button>
            </div>
          </div>
        </div>

        <div class="bulk-excel-sheet-wrap">
          <table class="bulk-excel-grid" id="bulk-dynamic-table"></table>
        </div>

        <div class="bulk-token-hint" id="bulk-token-hint" style="margin-top:8px;"></div>
      </div>

      <!-- 2B & 2C. Minimalist Unified Spintax Template & Estimator Card -->
      <div class="bulk-template-editor-box" style="margin-top:12px;">
        <div class="composer-tabs-bar" style="padding:0 14px;background:#fafafa;">
          <div class="composer-tabs-scroll" id="bulk-template-tabs" role="tablist"></div>

          <div style="display:flex;align-items:center;gap:14px;flex-shrink:0;">
            <label class="composer-custom-toggle" id="bulk-template-custom-wrap" hidden>
              <span id="bulk-template-custom-label">Khusus platform ini</span>
              <span class="switch-control">
                <input type="checkbox" id="bulk-template-custom-switch" />
                <span class="switch-slider"></span>
              </span>
            </label>

            <label class="composer-custom-toggle" title="Rapikan & kembangkan variasi dengan AI menyesuaikan platform">
              <span>AI Polish</span>
              <span class="switch-control">
                <input type="checkbox" id="bulk-use-ai-text" checked />
                <span class="switch-slider"></span>
              </span>
            </label>
          </div>
        </div>

        <div class="bulk-platform-limit-bar">
          <span id="bulk-platform-limit-text" class="bulk-limit-info">Aturan Platform: IG maks 2.200 kar / 30 hashtag &middot; Threads maks 500 kar &middot; X maks 280 kar</span>
          <button type="button" class="filter-clear-link" id="btn-bulk-spin-sample" style="font-size:11.5px;white-space:nowrap;">&#8635; Tes Contoh</button>
        </div>

        <div class="bulk-tpl-fields-body">
          <!-- 3-Column Dynamic Form Repeater: Judul | Deskripsi | Hashtag -->
          <div class="bulk-variants-3col">
            <!-- Col 1: Judul -->
            <div class="bulk-variant-col">
              <div class="bulk-variant-col-head">
                <div>
                  <strong>Judul</strong>
                  <span class="bulk-field-meta" id="bulk-limit-badge-title">Maks 100 kar (YT/Pin)</span>
                </div>
                <button type="button" class="bulk-add-var-btn" id="btn-add-var-title">+ Variasi</button>
              </div>
              <div class="bulk-variant-list" id="bulk-forms-title"></div>
            </div>

            <!-- Col 2: Deskripsi -->
            <div class="bulk-variant-col">
              <div class="bulk-variant-col-head">
                <div>
                  <strong>Deskripsi</strong>
                  <span class="bulk-field-meta" id="bulk-limit-badge-desc">Sesuai batas teks platform</span>
                </div>
                <button type="button" class="bulk-add-var-btn" id="btn-add-var-desc">+ Variasi</button>
              </div>
              <div class="bulk-variant-list" id="bulk-forms-desc"></div>
            </div>

            <!-- Col 3: Hashtag -->
            <div class="bulk-variant-col">
              <div class="bulk-variant-col-head">
                <div>
                  <strong>Hashtag</strong>
                  <span class="bulk-field-meta" id="bulk-limit-badge-hash">Maks hashtag platform</span>
                </div>
                <button type="button" class="bulk-add-var-btn" id="btn-add-var-hash">+ Variasi</button>
              </div>
              <div class="bulk-variant-list" id="bulk-forms-hash"></div>
            </div>
          </div>

          <div class="bulk-spin-sample-box" id="bulk-spin-sample-box" hidden></div>
        </div>

        <!-- Integrated Full-Width Estimator Strip -->
        <div class="bulk-estimator-box" id="bulk-estimator-box">
          <div class="bulk-est-stat">
            <span class="bulk-est-label">Data Variasi Kolom</span>
            <strong class="bulk-est-val" id="est-data-count">0 baris</strong>
          </div>
          <div class="bulk-est-stat">
            <span class="bulk-est-label">Kemungkinan Spintax Unik</span>
            <strong class="bulk-est-val" id="est-spintax-count">1 variasi</strong>
          </div>
          <div class="bulk-est-stat highlight">
            <span class="bulk-est-label">Estimasi Total Konten Terjadwal</span>
            <strong class="bulk-est-val" id="est-total-contents">0 konten</strong>
          </div>
          <div class="bulk-est-note" id="est-breakdown-note">Pilih platform/akun di Langkah 1 untuk menghitung total konten.</div>
        </div>
      </div>
    </section>

    <!-- 3. Gambar Acuan & Pilihan Mode Opsi A / Opsi B -->
    <section class="card bulk-section bulk-step-panel" data-bulk-step-panel="3" hidden>
      <div class="bulk-step-head">
        <div>
          <h2 class="section-title" style="font-size:15px;">3. Gambar Acuan &amp; Mode Generate Gambar (Opsi A / Opsi B)</h2>
          <p class="section-sub">Tarik &amp; lepas 1 gambar acuan di panel kiri, lalu pilih cara menjaga elemen wajib (No. WA, harga, logo) di panel kanan.</p>
        </div>
      </div>

      <div class="bulk-img-split">
        <!-- Left Big Drag-and-Drop Zone + Large Preview -->
        <div class="bulk-dropzone-panel">
          <input type="file" id="bulk-ref-input" accept="image/*" hidden />
          <div class="bulk-dropzone" id="bulk-ref-dropzone" tabindex="0" role="button" aria-label="Tarik dan lepas atau klik untuk pilih gambar acuan">
            <div class="bulk-dropzone-empty" id="bulk-ref-empty">
              <div class="bulk-dropzone-icon">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
              </div>
              <strong>Tarik &amp; lepas gambar acuan di sini</strong>
              <span>atau klik area ini untuk memilih file (JPG, PNG, WebP)</span>
            </div>

            <div class="bulk-dropzone-preview" id="bulk-ref-preview-wrap" hidden>
              <img id="bulk-ref-preview" src="" alt="Preview besar gambar acuan" />
              <div class="bulk-dropzone-bar">
                <span id="bulk-ref-status" class="font-mono" style="font-size:11.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">gambar.png</span>
                <div style="display:flex;gap:6px;flex-shrink:0;">
                  <button type="button" class="btn-secondary" style="height:26px;padding:0 9px;font-size:11px;" id="btn-bulk-ref-change">Ganti</button>
                  <button type="button" class="btn-secondary" style="height:26px;padding:0 9px;font-size:11px;color:#b91c1c;" id="btn-bulk-ref-clear">Hapus</button>
                </div>
              </div>
            </div>
          </div>

          <label class="option-check-row" style="margin-top:8px;">
            <input type="checkbox" id="bulk-use-ai-image" checked />
            <span>Generate variasi gambar dengan AI (matikan jika hanya memakai gambar ini / overlay saja)</span>
          </label>
        </div>

        <!-- Right Column: Opsi A / Opsi B + Rules & Prompts -->
        <div style="display:flex;flex-direction:column;gap:12px;">
          <div style="display:flex;flex-direction:column;gap:8px;">
            <label style="font-size:12.5px;font-weight:700;color:var(--foreground);">Pilih Metode Penjagaan Elemen Tetap (WA &amp; Info):</label>
            <div class="bulk-mode-cards">
              <label class="bulk-mode-card active" data-mode-card="option_a">
                <input type="radio" name="bulk_image_mode" value="option_a" checked />
                <div>
                  <strong>Opsi A — AI Murni + Instruksi Pelestarian</strong>
                  <span>AI memvariasikan gambar acuan secara langsung dengan prompt pelestarian No. WA &amp; info penting.</span>
                </div>
              </label>
              <label class="bulk-mode-card" data-mode-card="option_b">
                <input type="radio" name="bulk_image_mode" value="option_b" />
                <div>
                  <strong>Opsi B — Hybrid (Background AI + Overlay Presisi)</strong>
                  <span>AI membuat variasi latar/visual, lalu teks No. WA &amp;/atau PNG overlay ditempel oleh sistem agar 100% tanpa typo.</span>
                </div>
              </label>
            </div>
          </div>

          <div class="field-group">
            <label for="bulk-fixed-rules">Aturan Elemen Tetap (Tidak Boleh Diubah)</label>
            <textarea id="bulk-fixed-rules" class="field-control textarea-control" style="min-height:60px;" placeholder="Contoh: Nomor WA 0812-3456-7890, nama brand Kipa Ilakes, dan logo pojok kiri tidak boleh diubah sama sekali."></textarea>
          </div>
          <div class="field-group">
            <label for="bulk-image-prompt">Instruksi Variasi Visual AI</label>
            <textarea id="bulk-image-prompt" class="field-control textarea-control" style="min-height:60px;" placeholder="Contoh: Buat suasana pencahayaan studio segar sesuai topik {kata_kunci}, tampilan profesional untuk feed Instagram."></textarea>
          </div>
          <div class="field-group">
            <div class="bulk-field-head">
              <label for="bulk-filename-prompt">Format Nama File</label>
              <span class="badge-type" id="bulk-filename-scope-badge" style="font-size:10.5px;">Template: Default</span>
            </div>
            <input type="text" id="bulk-filename-prompt" class="field-control font-mono" style="height:36px;font-size:12px;" value="promo-{kata_kunci}-{kota}-{index}" placeholder="Format / prompt nama file: promo-{kata_kunci}-{kota}-{index}" />
            <span style="font-size:11px;color:var(--muted-text);">Otomatis disanitasi menjadi slug aman ke parameter <code>?name=</code> Tebar.</span>
          </div>
        </div>
      </div>

      <div class="api-notice" style="margin-top:12px;">
        <div class="api-notice-left">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
          <span><strong>Info:</strong> Gambar akan digenerate sejumlah artikel/konten yang dibuat dan memerlukan waktu pemrosesan AI per item.</span>
        </div>
        <span class="badge-type" id="bulk-image-count-hint">Menyesuaikan total konten</span>
      </div>

      <div class="api-notice" style="margin-top:10px;background:#f8fafc;border-color:#cbd5e1;" id="bulk-gemini-canvas-notice">
        <div class="api-notice-left">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 4.7L18.6 9.6l-4.7 1.9L12 16.2l-1.9-4.7L5.4 9.6l4.7-1.9L12 3z"/><path d="M5 17l.9 2.1L8 20l-2.1.9L5 23l-.9-2.1L2 20l2.1-.9L5 17z"/></svg>
          <span><strong>Generate Gambar Gratis via Gemini Canvas:</strong> Anda juga bisa membuat variasi gambar promosi (<strong id="bulk-gemini-needed-count">0</strong> gambar sesuai jumlah konten) di <a href="https://share.gemini.google/tRpSL2MK0UQl" target="_blank" rel="noopener noreferrer" style="font-weight:600;text-decoration:underline;">https://share.gemini.google/tRpSL2MK0UQl</a>, lalu klik <strong>Download Semua (.ZIP)</strong> (bisa upload 1 atau beberapa file <code>.ZIP</code> sekaligus atau bertahap) di Langkah 5 untuk langsung diterapkan merata ke item yang masih kosong.</span>
        </div>
        <a href="https://share.gemini.google/tRpSL2MK0UQl" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="height:30px;font-size:12px;white-space:nowrap;">Buka Gemini Canvas &nearr;</a>
      </div>

      <div id="bulk-option-b-fields" hidden class="bulk-option-b-box">
        <div style="font-size:12.5px;font-weight:700;color:var(--foreground);margin-bottom:8px;">Pengaturan Overlay Presisi (Khusus Opsi B)</div>
        <div class="bulk-two-col">
          <div class="field-group">
            <label for="bulk-banner-text">Teks Info Tetap / No. WA di Banner (opsional)</label>
            <input type="text" id="bulk-banner-text" class="field-control" placeholder="Contoh: Info &amp; Order WA: 0812-3456-7890 · {kata_kunci}" />
          </div>
          <div class="field-group">
            <label for="bulk-banner-pos">Posisi Banner Teks</label>
            <select id="bulk-banner-pos" class="field-control">
              <option value="bottom" selected>Bawah Gambar</option>
              <option value="top">Atas Gambar</option>
            </select>
          </div>
        </div>
        <div class="field-group" style="margin-top:10px;">
          <label>Upload PNG Overlay Transparan (opsional — logo/frame/nomor WA presisi)</label>
          <div style="display:flex;align-items:center;gap:10px;">
            <label class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;cursor:pointer;">
              <span>Pilih Overlay PNG</span>
              <input type="file" id="bulk-overlay-input" accept="image/png,image/*" hidden />
            </label>
            <span id="bulk-overlay-status" style="font-size:12px;color:var(--muted-text);">Opsional</span>
          </div>
        </div>
      </div>
    </section>

    <!-- 4. Penjadwalan Bertahap -->
    <section class="card bulk-section bulk-step-panel" data-bulk-step-panel="4" hidden>
      <div class="bulk-step-head">
        <div>
          <h2 class="section-title" style="font-size:15px;">4. Penjadwalan Bertahap (Interval Jam/Menit)</h2>
          <p class="section-sub">Atur jam mulai dan jeda waktu antar postingan (mis. 1 jam 1 konten)</p>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <span class="badge-status {{ ($aiUiConfig['has_openai_key'] || $aiUiConfig['has_cloudflare_token']) ? 'connected' : '' }}">
            <span class="dot"></span>
            <span>AI: {{ $aiUiConfig['provider'] === 'cloudflare' ? 'Cloudflare' : 'OpenAI Standard' }}</span>
          </span>
          <a href="{{ route('settings.index') }}" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;">Pengaturan API &amp; AI &rarr;</a>
        </div>
      </div>

      <div class="bulk-two-col">
        <div class="field-group">
          <label for="bulk-start-at">Waktu Mulai Terbit (WIB)</label>
          <input type="datetime-local" id="bulk-start-at" class="field-control" />
        </div>

        <div class="field-group">
          <label for="bulk-interval-val">Interval Antar Konten (Antara)</label>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <input type="number" id="bulk-interval-val" class="field-control" style="width:82px;flex:1;min-width:68px;" min="1" max="10080" value="1" aria-label="Interval minimum" />
            <span style="font-size:12px;color:var(--muted-text);font-weight:600;">s/d</span>
            <input type="number" id="bulk-interval-max" class="field-control" style="width:82px;flex:1;min-width:68px;" min="1" max="10080" value="1" aria-label="Interval maksimum" />
            <select id="bulk-interval-unit" class="field-control" style="flex:1.2;min-width:110px;">
              <option value="hours" selected>Jam</option>
              <option value="minutes">Menit</option>
            </select>
          </div>
          <span style="font-size:11px;color:var(--muted-text);">Isi berbeda (mis. <code>20</code> s/d <code>45</code> menit) agar jeda tiap posting acak alami; samakan jika ingin tetap.</span>
        </div>
      </div>

      <div style="display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-top:10px;">
        <div class="field-group" style="flex:1;min-width:240px;">
          <label for="bulk-schedule-scope">Pola Penjadwalan Interval</label>
          <select id="bulk-schedule-scope" class="field-control">
            <option value="per_platform" selected>Per Platform (tiap platform 1 konten tiap interval sejajar)</option>
            <option value="sequential">Berurutan Global (setiap target berjarak 1 interval)</option>
          </select>
        </div>
        <button type="button" class="btn-secondary" id="btn-bulk-recalc-schedule" style="height:38px;white-space:nowrap;" title="Hitung ulang jam terbit semua item yang belum terjadwal berdasarkan aturan di atas">
          Terapkan Ulang ke Antrean
        </button>
      </div>
    </section>

    <!-- 5. Generate & Collapsible Preview Table -->
    <section class="card bulk-step-panel" data-bulk-step-panel="5" style="overflow:hidden;" hidden>
      <div class="bulk-step-head" style="padding:16px 20px;margin-bottom:0;border-bottom:1px solid var(--border-subtle);align-items:center;">
        <div class="section-heading-group">
          <div class="section-icon-tile">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
          </div>
          <div>
            <h2 class="section-title" style="font-size:15px;">5. Preview Batch &amp; Eksekusi Jadwal</h2>
            <p class="section-sub" id="bulk-preview-sub">Isi gambar lewat <strong>Upload Gambar</strong> / <strong>Pilih dari Galeri</strong> per baris, atau klik <strong>Upload Gambar Bulk (.ZIP / Foto)</strong> untuk disebar merata</p>
          </div>
        </div>

        <input type="file" id="bulk-manual-single-input" accept="image/*" hidden />
        <input type="file" id="bulk-manual-bulk-input" accept="image/*,.zip,application/zip" multiple hidden />

        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <button type="button" class="btn-secondary" id="btn-bulk-prepare" title="Muat atau perbarui daftar antrean dari Langkah 1-4">
            <span>Muat Daftar</span>
          </button>
          <button type="button" class="btn-secondary" id="btn-bulk-upload-images" title="Upload banyak gambar atau 1/beberapa file .ZIP hasil Gemini Canvas untuk mengisi item kosong secara otomatis">
            <span>Upload Gambar Bulk (.ZIP / Foto)</span>
          </button>
          <button type="button" class="btn-secondary" id="btn-bulk-pick-gallery" title="Pilih gambar dari Galeri lokal untuk mengisi item yang belum memiliki gambar">
            <span>Pilih dari Galeri</span>
          </button>
          <button type="button" class="btn-secondary" id="btn-bulk-google-canvas" title="Simpan draft &amp; buat link untuk generate gambar bertahap lewat aplikasi Google Canvas">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 4.7L18.6 9.6l-4.7 1.9L12 16.2l-1.9-4.7L5.4 9.6l4.7-1.9L12 3z"/></svg>
            <span>Tambahkan Gambar lewat Google Canvas</span>
          </button>
          <button type="button" class="btn-secondary" id="btn-bulk-save-draft-step5" title="Simpan seluruh antrean &amp; konfigurasi bulk sebagai draft lokal di aplikasi">
            <span>Simpan Draft</span>
          </button>
          <button type="button" class="btn-primary" id="btn-bulk-publish-all" disabled title="Jadwalkan atau kirim semua item siap sesuai koneksi masing-masing akun (Tebar API / Aiograpi / GOWA)">
            <span>Jadwalkan Semua</span>
          </button>
        </div>
      </div>

      <div id="bulk-progress-wrap" hidden class="bulk-progress-bar-wrap">
        <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:5px;">
          <span id="bulk-progress-label" style="font-weight:600;color:var(--foreground);">Memproses...</span>
          <span id="bulk-progress-count" class="font-mono" style="color:var(--muted-text);">0/0</span>
        </div>
        <div class="bulk-progress-track">
          <div class="bulk-progress-fill" id="bulk-progress-fill" style="width:0%;"></div>
        </div>
      </div>

      <div class="form-error-box" id="bulk-error-box" hidden style="margin:12px 18px 0;"></div>

      <div id="bulk-step5-status-bar" class="bulk-status-filter-bar" hidden>
        <div class="bulk-status-pills" id="bulk-status-filter-tabs" role="tablist" aria-label="Filter status antrean bulk">
          <button type="button" class="bulk-status-pill is-active" data-bulk-filter="all">
            Semua (<span id="bulk-cnt-all">0</span>)
          </button>
          <button type="button" class="bulk-status-pill" data-bulk-filter="ready">
            Siap Jadwal (<span id="bulk-cnt-ready">0</span>)
          </button>
          <button type="button" class="bulk-status-pill is-error" data-bulk-filter="error">
            Error / Sebagian (<span id="bulk-cnt-error">0</span>)
          </button>
          <button type="button" class="bulk-status-pill" data-bulk-filter="pending">
            Menunggu Gambar (<span id="bulk-cnt-pending">0</span>)
          </button>
          <button type="button" class="bulk-status-pill is-done" data-bulk-filter="published">
            Terjadwal &check; (<span id="bulk-cnt-published">0</span>)
          </button>
        </div>

        <div class="bulk-recovery-actions">
          <span id="bulk-autosave-indicator" class="font-mono" style="font-size:11px;color:var(--muted-text);" hidden></span>
          <button type="button" class="btn-danger-outline" id="btn-bulk-retry-errors" hidden style="height:30px;font-size:12px;">
            <span>Jadwalkan Ulang Error (<span id="bulk-retry-errors-count">0</span>)</span>
          </button>
        </div>
      </div>

      <div class="table-wrap">
        <table class="hidro-table bulk-preview-table">
          <thead>
            <tr>
              <th style="width:48px;">#</th>
              <th>Akun &amp; Platform</th>
              <th>Jadwal (WIB)</th>
              <th>Media &amp; Nama File</th>
              <th>Ringkasan Caption</th>
              <th>Status</th>
              <th style="width:92px;text-align:right;">Aksi</th>
            </tr>
          </thead>
          <tbody id="bulk-preview-tbody">
            <tr>
              <td colspan="7" style="text-align:center;padding:34px 16px;color:var(--muted-text);font-size:13px;">
                Siapkan akun dan data kata kunci, lalu klik <strong>Muat Daftar</strong>, kemudian isi gambar lewat <strong>Upload Gambar Bulk</strong> atau <strong>Pilih dari Galeri</strong>.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div id="bulk-step5-gemini-notice" style="padding:12px 20px;border-top:1px solid var(--border-subtle);background:#f8fafc;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;font-size:12px;color:#334155;">
        <div style="display:flex;align-items:center;gap:8px;min-width:0;flex:1;">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#6d28d9" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><path d="M12 3l1.9 4.7L18.6 9.6l-4.7 1.9L12 16.2l-1.9-4.7L5.4 9.6l4.7-1.9L12 3z"/><path d="M5 17l.9 2.1L8 20l-2.1.9L5 23l-.9-2.1L2 20l2.1-.9L5 17z"/></svg>
          <span><strong>Info Gemini Canvas:</strong> Generate gambar (<strong id="bulk-step5-gemini-count">0</strong> gambar) dapat dilakukan di <a href="https://share.gemini.google/tRpSL2MK0UQl" target="_blank" rel="noopener noreferrer" style="font-weight:600;color:var(--primary);text-decoration:underline;">https://share.gemini.google/tRpSL2MK0UQl</a>, lalu <strong>Download Semua (.ZIP)</strong> dan upload lewat <strong>Upload Gambar Bulk (.ZIP / Foto)</strong> agar langsung diterapkan merata.</span>
        </div>
        <a href="https://share.gemini.google/tRpSL2MK0UQl" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="height:30px;font-size:12px;white-space:nowrap;">Buka Gemini Canvas &nearr;</a>
      </div>
    </section>

    <!-- Bottom Step Navigation Bar -->
    <div class="bulk-wizard-footer card" id="bulk-wizard-footer">
      <div class="bulk-wizard-footer-info">
        <span class="badge-type" id="bulk-wizard-step-badge">Langkah 1 / 5</span>
        <span id="bulk-wizard-step-hint" style="font-size:12.5px;color:var(--muted-text);">Pilih platform &amp; akun tujuan agar total konten dihitung otomatis.</span>
      </div>
      <div style="display:flex;align-items:center;gap:8px;">
        <button type="button" class="btn-secondary" id="btn-bulk-prev-step" hidden>&larr; Sebelumnya</button>
        <button type="button" class="btn-primary" id="btn-bulk-next-step">Lanjut ke Langkah 2 &rarr;</button>
      </div>
    </div>
    </div>
  </div>

  <!-- Modal Daftar Draft Lokal (Bulk) -->
  <div class="modal-backdrop" id="bulk-drafts-modal" role="dialog" aria-modal="true" aria-labelledby="bulk-drafts-modal-title">
    <div class="modal-card" style="max-width:640px;">
      <div class="modal-head">
        <h3 id="bulk-drafts-modal-title">Draft Bulk Post (Lokal)</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-bulk-drafts" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" id="bulk-drafts-list" style="max-height:420px;overflow-y:auto;gap:10px;">
        <div style="font-size:12.5px;color:var(--muted-text);">Memuat daftar draft bulk...</div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn-secondary" id="btn-cancel-bulk-drafts">Tutup</button>
      </div>
    </div>
  </div>

  <!-- Modal Konfirmasi Jadwal Terlewat -->
  <div class="modal-backdrop" id="bulk-past-schedule-modal" role="dialog" aria-modal="true" aria-labelledby="bulk-past-sched-title">
    <div class="modal-card" style="max-width:520px;">
      <div class="modal-head">
        <h3 id="bulk-past-sched-title">Jadwal Sudah Terlewat</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-past-sched" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:10px;">
        <div class="api-notice" style="background:#fffbeb;border-color:#fde68a;color:#92400e;">
          <div class="api-notice-left">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <span id="bulk-past-sched-message">Sebagian jadwal sudah melewati waktu sekarang.</span>
          </div>
        </div>
        <p id="bulk-past-sched-preview" style="margin:0;font-size:12.5px;color:var(--body);line-height:1.5;"></p>
      </div>
      <div class="modal-foot" style="justify-content:space-between;flex-wrap:wrap;gap:8px;">
        <button type="button" class="btn-secondary" id="btn-past-sched-cancel">Batal</button>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <button type="button" class="btn-secondary" id="btn-past-sched-adjust-only">Sesuaikan Jadwal Saja</button>
          <button type="button" class="btn-primary" id="btn-past-sched-start-now">Mulai dari Sekarang &amp; Jadwalkan</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Floating Row Action Dropdown Menu (Step 5) -->
  <div id="bulk-row-action-menu" class="bulk-action-menu" role="menu" hidden></div>

  <!-- Modal Link Google Canvas (Simpan Draft + Link Sinkronisasi Bertahap) -->
  <div class="modal-backdrop" id="bulk-google-canvas-modal" role="dialog" aria-modal="true" aria-labelledby="bulk-canvas-modal-title">
    <div class="modal-card" style="max-width:650px;width:100%;">
      <div class="modal-head">
        <div>
          <h3 id="bulk-canvas-modal-title" style="margin:0;">Tambahkan Gambar lewat Google Canvas</h3>
          <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Draft tersimpan otomatis. Berikan link ini ke aplikasi Google Canvas untuk generate gambar bertahap &amp; auto-save ke Galeri.</p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-bulk-canvas-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <div class="modal-body" style="gap:14px;max-height:74vh;overflow-y:auto;">
        <div id="bulk-canvas-summary-bar" style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;padding:10px 12px;border-radius:10px;background:#f8fafc;border:1px solid var(--border);">
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <span class="badge-type" id="bulk-canvas-draft-pill">Draft #-</span>
            <span style="font-size:12.5px;color:var(--heading);font-weight:600;" id="bulk-canvas-counts-text">0 post belum memiliki gambar</span>
          </div>
          <a href="{{ route('gallery.index') }}" target="_blank" rel="noopener noreferrer" style="font-size:12px;font-weight:600;color:var(--primary);text-decoration:underline;">Buka Galeri &nearr;</a>
        </div>

        <div style="padding:12px 14px;border-radius:10px;background:var(--surface-blue-tint,#eff6ff);border:1px solid var(--border-blue-tint,#bfdbfe);display:flex;flex-direction:column;gap:8px;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
            <span style="font-size:12.5px;font-weight:700;color:var(--heading);">Link Draft untuk Google Canvas (GET &amp; POST · Bebas CORS)</span>
            <button type="button" class="filter-clear-link" id="btn-bulk-canvas-regen" style="font-size:11.5px;">Buat Link Baru</button>
          </div>
          <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
            <input type="text" id="bulk-canvas-share-url" class="field-control font-mono" readonly value="" style="flex:1;min-width:220px;height:36px;font-size:12px;background:#fff;" onclick="this.select()" />
            <button type="button" class="btn-primary" id="btn-bulk-canvas-copy-url" style="height:36px;padding:0 13px;font-size:12px;">Salin Link</button>
            <a href="https://share.gemini.google/tRpSL2MK0UQl" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="height:36px;padding:0 12px;font-size:12px;white-space:nowrap;">Buka Google Canvas &nearr;</a>
          </div>
          <div style="font-size:11.5px;color:#1e3a8a;line-height:1.45;">
            Tempelkan 1 link di atas ke aplikasi Google Canvas Anda. Aplikasi akan membaca daftar post yang <strong>belum memiliki gambar</strong> (<code>GET</code>), lalu mengirim hasil generate secara bertahap ke link yang sama (<code>POST</code>) hingga otomatis masuk ke <strong>Galeri</strong> &amp; tabel Step 5 ini.
          </div>
        </div>

        <div style="border:1px solid var(--border);border-radius:10px;overflow:hidden;">
          <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 12px;background:#f8fafc;border-bottom:1px solid var(--border);gap:8px;flex-wrap:wrap;">
            <span style="font-size:12px;font-weight:700;color:var(--heading);">Prompt Integrasi untuk Aplikasi Google Canvas</span>
            <button type="button" class="btn-secondary" id="btn-bulk-canvas-copy-prompt" style="height:28px;padding:0 10px;font-size:11.5px;">Salin Prompt</button>
          </div>
          <div style="padding:10px 12px;background:#fff;">
            <textarea id="bulk-canvas-prompt-text" readonly class="field-control font-mono" style="width:100%;height:155px;padding:9px 11px;font-size:11.5px;line-height:1.5;resize:vertical;"></textarea>
          </div>
        </div>
      </div>

      <div class="modal-foot" style="justify-content:space-between;flex-wrap:wrap;gap:8px;">
        <span id="bulk-canvas-sync-status" class="font-mono" style="font-size:11.5px;color:var(--muted-text);">Auto-cek pembaruan gambar aktif...</span>
        <div style="display:flex;align-items:center;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-close-bulk-canvas-footer">Tutup</button>
          <button type="button" class="btn-primary" id="btn-bulk-canvas-sync">Sinkronkan Gambar ke Tabel</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    window.__TEBAR_BULK_AI_CONFIG_URL__ = @json(route('api.bulk.ai-config'));
    window.__TEBAR_BULK_PARSE_EXCEL_URL__ = @json(route('api.bulk.parse-excel'));
    window.__TEBAR_BULK_UPLOAD_ASSETS_URL__ = @json(route('api.bulk.upload-assets'));
    window.__TEBAR_BULK_UPLOAD_MANUAL_URL__ = @json(route('api.bulk.upload-manual-images'));
    window.__TEBAR_BULK_USE_GALLERY_URL__ = @json(route('api.bulk.use-gallery-images'));
    window.__TEBAR_BULK_CANVAS_LINK_URL__ = @json(route('api.bulk.canvas-link'));
    window.__TEBAR_BULK_GENERATE_ITEM_URL__ = @json(route('api.bulk.generate-item'));
    window.__TEBAR_BULK_PUBLISH_ITEM_URL__ = @json(route('api.bulk.publish-item'));
    window.__TEBAR_POSTS_INDEX_URL__ = @json(route('posts.index'));
    window.__TEBAR_BULK_INITIAL_AI__ = @json($aiUiConfig);
    window.__TEBAR_DRAFTS_API__ = @json(route('api.drafts.index'));
    window.__TEBAR_INITIAL_DRAFT__ = @json($initialDraft ?? null);
  </script>
@endsection
