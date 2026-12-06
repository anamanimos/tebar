<!-- Reusable Modal: Pilih Gambar dari Galeri (Satuan / Bulk + Filter Sudah/Belum Digunakan) -->
<div class="modal-backdrop" id="gallery-picker-modal" role="dialog" aria-modal="true" aria-labelledby="gallery-picker-title">
  <div class="modal-card gallery-picker-modal-card">
    <div class="modal-head">
      <div>
        <h3 id="gallery-picker-title">Pilih Gambar dari Galeri</h3>
        <div id="gallery-picker-subtitle" style="font-size:12px;color:var(--muted-text);margin-top:2px;">Pilih gambar tersimpan untuk diterapkan ke postingan</div>
      </div>
      <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-gallery-picker" aria-label="Tutup">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>

    <div class="gallery-picker-controls">
      <div class="gallery-picker-filter-row">
        <div class="gallery-picker-usage-tabs" id="gallery-picker-usage-tabs" role="tablist" aria-label="Filter status pemakaian gambar">
          <button type="button" class="gallery-picker-tab is-active" data-gp-usage="all">
            Semua (<span id="gp-count-all">0</span>)
          </button>
          <button type="button" class="gallery-picker-tab" data-gp-usage="unused">
            Belum Digunakan (<span id="gp-count-unused">0</span>)
          </button>
          <button type="button" class="gallery-picker-tab" data-gp-usage="used">
            Sudah Digunakan (<span id="gp-count-used">0</span>)
          </button>
        </div>

        <div class="gallery-picker-inputs">
          <input type="text" id="gallery-picker-search" class="field-control" style="height:34px;font-size:12px;min-width:190px;flex:1;" placeholder="Cari nama file, akun, kata kunci..." />
          <select id="gallery-picker-source" class="field-control" style="height:34px;font-size:12px;width:155px;">
            <option value="all">Semua Sumber</option>
            <option value="manual_bulk">Upload Bulk</option>
            <option value="manual_single">Upload Satuan</option>
            <option value="ai_generated">AI Generated</option>
            <option value="composer_upload">Upload Post</option>
            <option value="reference">Gambar Acuan</option>
          </select>
        </div>
      </div>

      <div id="gallery-picker-bulk-actions" class="gallery-picker-bulk-bar" hidden>
        <span id="gallery-picker-hint" style="font-size:11.5px;color:var(--muted-text);">Klik kartu untuk memilih banyak gambar.</span>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <button type="button" class="filter-clear-link" id="btn-gp-select-visible">Pilih Semua Tampil</button>
          <button type="button" class="filter-clear-link" id="btn-gp-clear-selection">Reset Pilihan</button>
        </div>
      </div>
    </div>

    <div class="modal-body gallery-picker-body" id="gallery-picker-grid-wrap">
      <div id="gallery-picker-grid" class="gallery-picker-grid">
        <div style="grid-column:1/-1;text-align:center;padding:34px 16px;font-size:12.5px;color:var(--muted-text);">Memuat gambar dari galeri...</div>
      </div>
    </div>

    <div class="modal-foot" style="justify-content:space-between;flex-wrap:wrap;gap:10px;">
      <div id="gallery-picker-selection-status" style="font-size:12px;color:var(--muted-text);">Belum ada gambar dipilih</div>
      <div style="display:flex;gap:8px;align-items:center;">
        <button type="button" class="btn-secondary" id="btn-cancel-gallery-picker">Batal</button>
        <button type="button" class="btn-primary" id="btn-confirm-gallery-picker" disabled>Terapkan Gambar</button>
      </div>
    </div>
  </div>
</div>
