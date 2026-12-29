@extends('layouts.app')

@section('title', 'Buat Post Baru — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('posts.index') }}/">Posts</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Buat Post</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Buat Post</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Aturan &amp; opsi per platform</p>
    </div>
    <a href="{{ route('posts.index') }}/" class="btn-secondary">Kembali</a>
  </header>
@endsection

@section('content')
  @if ($payload['source'] === 'live_error' && $payload['error'])
    <div class="api-notice is-error" role="alert" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span>
          <strong>Gagal memuat akun dari <code>{{ $payload['endpoint'] }}</code></strong> —
          <code>{{ $payload['error']['code'] }}</code>: {{ $payload['error']['message'] }}
        </span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Perbarui API Key</button>
    </div>
  @elseif ($payload['source'] === 'unconfigured')
    <div class="api-notice" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <span>
          Belum ada <code>TEBAR_API_KEY</code>. Isi di <code>.env</code> atau klik <strong>Set API Key</strong> untuk memuat akun tujuan dari workspace aktif.
        </span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Set API Key</button>
    </div>
  @endif

  <form id="post-composer-form" class="composer-shell-card">
    <!-- Top Header Bar -->
    <div class="composer-shell-header">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <h1 class="composer-shell-title">Buat post</h1>
        <span class="badge-type" id="composer-active-draft-badge" hidden>Draft #<span id="composer-active-draft-id"></span></span>
      </div>
      <div style="display:flex;align-items:center;gap:8px;">
        <button type="button" class="btn-secondary" id="btn-composer-recurring" style="height:30px;padding:0 11px;font-size:12px;">
          <span>Jadwal Server (<span id="composer-recurring-count">{{ $recurringSchedulesCount ?? 0 }}</span>)</span>
        </button>
        <button type="button" class="btn-secondary" id="btn-composer-drafts" style="height:30px;padding:0 11px;font-size:12px;">
          <span>Draft Tersimpan (<span id="composer-drafts-count">{{ $singleDraftsCount ?? 0 }}</span>)</span>
        </button>
        <a href="{{ route('posts.index') }}/" class="composer-close-btn" title="Kembali ke Daftar Post" aria-label="Kembali ke Daftar Post">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </a>
      </div>
    </div>

    <!-- Split Two-Column Body -->
    <div class="composer-split-body">
      <!-- Left Editor Column -->
      <div class="composer-editor-pane">
        <!-- Circular Account Avatar Strip + Quick Picker -->
        <div class="composer-avatar-row">
          <div class="composer-avatar-strip" id="composer-targets-strip"></div>
          <div class="composer-picker-anchor">
            <button type="button" class="composer-add-account-btn" id="btn-composer-add-account" title="Pilih / atur akun tujuan" aria-expanded="false">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            </button>
            <div class="composer-account-popover" id="composer-account-popover" hidden>
              <div class="composer-popover-head">
                <span>Pilih Akun Tujuan (maks 10)</span>
                <div style="display:flex;gap:8px;">
                  <button type="button" class="filter-clear-link" id="btn-composer-select-all">Semua</button>
                  <button type="button" class="filter-clear-link" id="btn-composer-clear-all">Reset</button>
                </div>
              </div>
              <div class="composer-account-popover-list" id="composer-account-popover-list"></div>
              <div class="composer-popover-foot">
                <a href="{{ route('akun.index') }}/" class="composer-manage-accounts-link">+ Kelola akun tertaut</a>
              </div>
            </div>
          </div>
          <span class="composer-avatar-hint" id="composer-avatar-hint"></span>
        </div>

        <!-- Unified Editor Box with Per-Platform Tabs & Bottom Option Pills -->
        <div class="composer-editor-box" id="composer-editor-box">
          <!-- Tabs Bar + Konten Sendiri Switch -->
          <div class="composer-tabs-bar">
            <div class="composer-tabs-scroll" id="composer-tabs-list" role="tablist"></div>
            <label class="composer-custom-toggle" id="composer-custom-toggle-wrap" hidden>
              <span>Konten sendiri</span>
              <span class="switch-control">
                <input type="checkbox" id="composer-custom-switch" />
                <span class="switch-slider"></span>
              </span>
            </label>
          </div>

          <!-- Caption / Content Textarea -->
          <div class="composer-textarea-wrap">
            <textarea
              id="composer-content"
              class="composer-textarea"
              maxlength="5000"
              placeholder="Tulis konten atau caption untuk semua akun..."
            ></textarea>
          </div>

          <!-- Media Thumbnail Strip -->
          <div class="composer-media-strip" id="composer-media-chips" hidden></div>

          <!-- Optional Public Media URL Drawer -->
          <div class="composer-url-drawer" id="composer-url-drawer" hidden>
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
              <label for="composer-media-urls" style="font-size:11.5px;font-weight:600;color:var(--body);">URL Media Publik (1 URL per baris)</label>
              <button type="button" class="filter-clear-link" id="btn-close-url-drawer">Tutup</button>
            </div>
            <textarea id="composer-media-urls" class="field-control" style="height:58px;padding:7px 10px;resize:vertical;font-family:var(--font-mono);font-size:11.5px;width:100%;" placeholder="https://example.com/gambar.jpg"></textarea>
          </div>

          <!-- Floating Popover for Platform Option Pill -->
          <div class="composer-option-popover" id="composer-option-popover" hidden></div>

          <!-- Bottom Editor Toolbar -->
          <div class="composer-box-toolbar">
            <div class="composer-toolbar-left">
              <label class="composer-tool-icon" title="Upload Foto / Video" style="cursor:pointer;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                <input type="file" id="composer-file-input" multiple accept="image/*,video/*" hidden />
              </label>

              <button type="button" class="composer-tool-icon" id="btn-composer-pick-gallery" title="Pilih Gambar dari Galeri">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 16l4.586-4.586a2 2 0 0 1 2.828 0L16 16"/><path d="M14 14l1.586-1.586a2 2 0 0 1 2.828 0L20 14"/><rect x="3" y="4" width="18" height="14" rx="2"/><path d="M7 21h10"/></svg>
              </button>

              <button type="button" class="composer-tool-icon" id="btn-toggle-url-drawer" title="Tempel URL Media Publik">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
              </button>

              <span class="composer-toolbar-sep" aria-hidden="true"></span>

              <div class="composer-toolbar-pills" id="composer-toolbar-pills"></div>
            </div>

            <div class="composer-toolbar-right">
              <span id="composer-upload-status" style="font-size:11.5px;color:var(--muted-text);"></span>
              <div class="composer-char-badge" id="composer-char-badge" title="Jumlah karakter">
                <svg width="18" height="18" viewBox="0 0 20 20" class="composer-char-svg">
                  <circle cx="10" cy="10" r="7.5" fill="none" stroke="#E2E8F0" stroke-width="2" />
                  <circle cx="10" cy="10" r="7.5" fill="none" stroke="#00795E" stroke-width="2" stroke-dasharray="47.12" stroke-dashoffset="47.12" stroke-linecap="round" transform="rotate(-90 10 10)" id="composer-char-ring" />
                </svg>
                <span class="composer-char-text" id="composer-char-count">0/5000</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Platform Rules & Legal Notice Footer (Left Bottom) -->
        <div class="composer-left-notices">
          <div id="composer-tiktok-legal" class="composer-legal-note" hidden>
            Dengan memposting, kamu menyetujui <u>Music Usage Confirmation</u> TikTok.
          </div>
          <div id="composer-validation-list" class="composer-validation-inline"></div>
        </div>
      </div>

      <!-- Right Live Preview Column -->
      <aside class="composer-preview-pane" aria-label="Pratinjau Post">
        <div class="composer-preview-heading">Pratinjau</div>
        <div class="composer-preview-stack" id="composer-preview-stack">
          <div class="composer-preview-empty">
            Pilih minimal 1 akun tujuan di sebelah kiri untuk melihat pratinjau langsung per platform.
          </div>
        </div>
      </aside>
    </div>

    <!-- Bottom Global Footer Bar -->
    <div class="composer-shell-footer">
      <div class="composer-footer-left">
        <div class="form-error-box" id="composer-error" hidden></div>
        <span class="composer-footer-summary" id="composer-footer-summary"></span>
      </div>

      <div class="composer-footer-actions">
        <div class="composer-schedule-anchor">
          <button type="button" class="btn-secondary composer-schedule-btn" id="btn-schedule-popover" aria-expanded="false">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <span id="composer-schedule-label">Sekarang</span>
          </button>

          <div class="composer-schedule-popover" id="composer-schedule-popover" hidden>
            <div style="font-size:12.5px;font-weight:700;color:var(--foreground);margin-bottom:8px;">Waktu Terbit</div>
            <div class="segmented-track" role="tablist" style="margin-bottom:10px;">
              <button type="button" class="segmented-btn active" data-composer-mode="now">Sekarang</button>
              <button type="button" class="segmented-btn" data-composer-mode="schedule">Jadwalkan</button>
              <button type="button" class="segmented-btn" data-composer-mode="recurring">Berulang</button>
            </div>
            <div id="composer-schedule-wrap" hidden>
              <label for="composer-schedule" style="display:block;font-size:11.5px;font-weight:600;color:var(--body);margin-bottom:5px;">Tanggal &amp; Jam (WIB)</label>
              <input type="datetime-local" id="composer-schedule" class="field-control" style="width:100%;height:34px;font-size:12px;" />
            </div>

            <div id="composer-recurring-wrap" hidden style="display:flex;flex-direction:column;gap:9px;">
              <div style="font-size:11px;color:var(--primary);background:var(--surface-blue-tint);border:1px solid var(--border-blue-tint);border-radius:8px;padding:6px 9px;line-height:1.4;">
                Cocok untuk <strong>Status WA</strong> &amp; <strong>Story IG</strong> agar terbit ulang otomatis sampai batas selesai.
              </div>
              <div>
                <label for="composer-recurring-start" style="display:block;font-size:11.5px;font-weight:600;color:var(--body);margin-bottom:4px;">Mulai (WIB)</label>
                <input type="datetime-local" id="composer-recurring-start" class="field-control" style="width:100%;height:33px;font-size:12px;" />
              </div>
              <div>
                <label style="display:block;font-size:11.5px;font-weight:600;color:var(--body);margin-bottom:4px;">Ulangi Setiap</label>
                <div style="display:flex;gap:6px;">
                  <input type="number" id="composer-recurring-interval-value" class="field-control" min="1" max="365" value="24" style="width:82px;height:33px;font-size:12px;" />
                  <select id="composer-recurring-interval-unit" class="field-control" style="flex:1;height:33px;font-size:12px;">
                    <option value="hours" selected>Jam</option>
                    <option value="days">Hari</option>
                    <option value="weeks">Minggu</option>
                  </select>
                </div>
                <div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:5px;">
                  <button type="button" class="filter-clear-link js-rec-preset" data-val="12" data-unit="hours" style="background:var(--surface-muted);padding:2px 7px;border-radius:999px;font-size:11px;">12 Jam</button>
                  <button type="button" class="filter-clear-link js-rec-preset" data-val="24" data-unit="hours" style="background:var(--surface-muted);padding:2px 7px;border-radius:999px;font-size:11px;">24 Jam</button>
                  <button type="button" class="filter-clear-link js-rec-preset" data-val="3" data-unit="days" style="background:var(--surface-muted);padding:2px 7px;border-radius:999px;font-size:11px;">3 Hari</button>
                  <button type="button" class="filter-clear-link js-rec-preset" data-val="7" data-unit="days" style="background:var(--surface-muted);padding:2px 7px;border-radius:999px;font-size:11px;">7 Hari</button>
                </div>
              </div>
              <div>
                <label for="composer-recurring-limit-type" style="display:block;font-size:11.5px;font-weight:600;color:var(--body);margin-bottom:4px;">Batas Pengulangan</label>
                <select id="composer-recurring-limit-type" class="field-control" style="width:100%;height:33px;font-size:12px;">
                  <option value="max_runs" selected>Batas Jumlah Kali</option>
                  <option value="end_at">Batas Tanggal Berakhir</option>
                  <option value="both">Tanggal &amp; Maksimal Kali</option>
                </select>
              </div>
              <div id="composer-recurring-max-wrap">
                <label for="composer-recurring-max" style="display:block;font-size:11.5px;font-weight:600;color:var(--body);margin-bottom:4px;">Maksimal Terbit (Kali)</label>
                <input type="number" id="composer-recurring-max" class="field-control" min="1" max="365" value="7" style="width:100%;height:33px;font-size:12px;" />
              </div>
              <div id="composer-recurring-end-wrap" hidden>
                <label for="composer-recurring-end" style="display:block;font-size:11.5px;font-weight:600;color:var(--body);margin-bottom:4px;">Batas Akhir (WIB)</label>
                <input type="datetime-local" id="composer-recurring-end" class="field-control" style="width:100%;height:33px;font-size:12px;" />
              </div>
              <div id="composer-recurring-summary" style="font-size:11px;color:var(--muted-text);line-height:1.4;"></div>
            </div>
          </div>
        </div>

        <button type="button" class="btn-secondary" id="btn-composer-save-draft" style="height:36px;padding:0 14px;">
          <span>Simpan Draft</span>
        </button>

        <button type="submit" class="btn-primary composer-submit-btn" id="btn-submit-composer">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
          <span id="composer-submit-label">Posting</span>
        </button>
      </div>
    </div>
  </form>

  <!-- Modal Daftar Draft Lokal (Satuan) -->
  <div class="modal-backdrop" id="composer-drafts-modal" role="dialog" aria-modal="true" aria-labelledby="composer-drafts-modal-title">
    <div class="modal-card" style="max-width:620px;">
      <div class="modal-head">
        <h3 id="composer-drafts-modal-title">Draft Post Satuan (Lokal)</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-composer-drafts" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" id="composer-drafts-list" style="max-height:400px;overflow-y:auto;gap:10px;">
        <div style="font-size:12.5px;color:var(--muted-text);">Memuat daftar draft...</div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn-secondary" id="btn-cancel-composer-drafts">Tutup</button>
      </div>
    </div>
  </div>

  <!-- Modal Daftar Jadwal Server (Terjadwal 1x & Berulang) -->
  <div class="modal-backdrop" id="composer-recurring-modal" role="dialog" aria-modal="true" aria-labelledby="composer-recurring-modal-title">
    <div class="modal-card" style="max-width:680px;">
      <div class="modal-head">
        <h3 id="composer-recurring-modal-title">Jadwal Terbit &amp; Berulang (Aiograpi IG / Status WA)</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-composer-recurring" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" id="composer-recurring-list" style="max-height:440px;overflow-y:auto;gap:10px;">
        <div style="font-size:12.5px;color:var(--muted-text);">Memuat daftar jadwal berulang...</div>
      </div>
      <div class="modal-foot" style="justify-content:space-between;">
        <a href="{{ route('logs.index', ['category' => 'recurring_post']) }}" class="filter-clear-link" style="text-decoration:none;">Lihat Log Eksekusi &rarr;</a>
        <button type="button" class="btn-secondary" id="btn-cancel-composer-recurring">Tutup</button>
      </div>
    </div>
  </div>

  <script>
    window.__TEBAR_POST_CREATE_URL__ = @json(route('api.posts.store'));
    window.__TEBAR_RECURRING_API__ = @json(route('api.posts.recurring.index'));
    window.__TEBAR_LOGS_RECURRING_URL__ = @json(route('logs.index', ['category' => 'recurring_post']));
    window.__TEBAR_MEDIA_UPLOAD_URL__ = @json(route('api.media.upload'));
    window.__TEBAR_MEDIA_FROM_GALLERY_URL__ = @json(route('api.media.upload-from-gallery'));
    window.__TEBAR_PINTEREST_BOARDS_BASE__ = @json(url('/api/accounts'));
    window.__TEBAR_POSTS_INDEX_URL__ = @json(route('posts.index'));
    window.__TEBAR_DRAFTS_API__ = @json(route('api.drafts.index'));
    window.__TEBAR_INITIAL_DRAFT__ = @json($initialDraft ?? null);
  </script>
@endsection
