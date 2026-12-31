<!-- Standard Reusable Filter Bar (Filter left, Search right) + Multiselect Filter Modal -->
<section class="standard-filter-bar" aria-label="Filter data">
  <div class="filter-controls-left">
    <button type="button" class="filter-trigger-btn" id="btn-open-filter">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
      <span>Filter</span>
      <span class="filter-count-badge" id="filter-count-badge" hidden>0</span>
    </button>

    <div class="active-filter-chips" id="active-filter-chips" hidden></div>
  </div>

  <div class="filter-controls-right">
    <label class="search-box">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="search" id="{{ $searchId }}" placeholder="{{ $searchPlaceholder }}" autocomplete="off" />
    </label>
  </div>
</section>

<!-- Multiselect Filter Modal -->
<div class="modal-backdrop" id="multiselect-filter-modal" role="dialog" aria-modal="true" aria-labelledby="filter-modal-title">
  <div class="modal-card" style="max-width:560px;">
    <div class="modal-head">
      <h3 id="filter-modal-title">{{ $modalTitle ?? 'Filter Data' }}</h3>
      <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-filter-modal" aria-label="Tutup">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
    <div class="modal-body" id="filter-modal-sections" style="max-height:68vh;overflow-y:auto;"></div>
    <div class="modal-foot" style="justify-content:space-between;">
      <button type="button" class="btn-secondary" id="btn-reset-filters">Reset Filter</button>
      <div style="display:flex;gap:8px;">
        <button type="button" class="btn-secondary" id="btn-cancel-filter">Batal</button>
        <button type="button" class="btn-primary" id="btn-apply-filter">Terapkan Filter</button>
      </div>
    </div>
  </div>
</div>
