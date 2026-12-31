<style>
  .dm-stats-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 14px;
  }
  @media (min-width: 960px) {
    .dm-stats-grid {
      grid-template-columns: repeat(5, minmax(0, 1fr));
    }
  }
  .dm-stat-card {
    padding: 14px 16px;
  }
  .dm-stat-card.is-accent {
    background: var(--surface-blue-tint);
    border-color: var(--border-blue-tint);
  }
  .dm-stat-label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: var(--muted-text);
    text-transform: uppercase;
    letter-spacing: 0.35px;
  }
  .dm-stat-val {
    display: block;
    font-size: 20px;
    font-weight: 700;
    color: var(--heading);
    margin-top: 3px;
    letter-spacing: -0.3px;
  }
  .dm-stat-sub {
    display: block;
    font-size: 11.5px;
    color: var(--muted-text);
    margin-top: 3px;
  }
  .dm-subnav {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px;
    border-radius: 10px;
    background: var(--surface-muted);
    border: 1px solid var(--border);
    margin-bottom: 14px;
    flex-wrap: wrap;
  }
  .dm-subnav-link {
    display: inline-flex;
    align-items: center;
    height: 32px;
    padding: 0 14px;
    border-radius: 7px;
    color: var(--muted-text);
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: background-color 140ms ease, color 140ms ease;
  }
  .dm-subnav-link:hover {
    color: var(--foreground);
  }
  .dm-subnav-link.is-active {
    background: var(--surface);
    color: var(--foreground);
    box-shadow: var(--shadow-card);
  }
  .dm-progress-track {
    height: 7px;
    border-radius: 9999px;
    background: var(--surface-muted);
    overflow: hidden;
  }
  .dm-progress-fill {
    height: 100%;
    border-radius: 9999px;
    background: var(--primary);
    transition: width 240ms ease;
  }
  .dm-progress-fill.is-done {
    background: var(--success-dot);
  }
  .dm-modal-static-card {
    max-width: 720px;
    width: 100%;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
  }
  .dm-modal-static-card .modal-head,
  .dm-modal-static-card .modal-foot {
    flex-shrink: 0;
  }
  .dm-modal-static-card .modal-body {
    flex: 1 1 auto;
    overflow-y: auto;
    min-height: 0;
  }
  .dm-modal-static-card .modal-body > * {
    flex-shrink: 0;
  }
  .dm-candidate-row {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 14px;
    border-bottom: 1px solid var(--border-subtle);
    cursor: pointer;
    transition: background-color 120ms ease;
  }
  .dm-candidate-row:last-child {
    border-bottom: none;
  }
  .dm-candidate-row:hover {
    background: var(--surface-subtle);
  }
  .dm-candidate-row.is-selected {
    background: var(--surface-blue-tint);
  }
  @keyframes dmStaticPulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.008); }
  }
  .dm-static-nudge {
    animation: dmStaticPulse 180ms ease;
  }
</style>

<div class="section-header-bar">
  <div class="section-heading-group">
    <div class="section-icon-tile">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
    </div>
    <div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <h1 class="section-title" style="font-size:18px;">{{ ($dmTab ?? '') === 'targets' ? 'Instagram Grouping — Grup Target' : 'Automation DM Instagram' }}</h1>
        <span class="badge-type">Aiograpi Only</span>
      </div>
      <p class="section-sub">{{ $subtitle ?? 'Riset target ke grup, jalankan campaign terukur, dan pantau hasil DM secara aman.' }}</p>
    </div>
  </div>

  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
    <a href="{{ route('automations.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">&larr; Automations</a>
    <button type="button" class="btn-secondary" id="btn-open-dm-extension-modal" style="height:32px;padding:0 12px;font-size:12px;">Ekstensi Chrome</button>
    <a href="{{ route('akun.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">Kelola Akun Aiograpi</a>
    @if (($dmTab ?? '') !== 'targets')
      <a href="{{ route('dm.export') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        <span>CSV</span>
      </a>
    @endif
    @if (!empty($primaryActionLabel))
      @if (!empty($primaryActionHref))
        <a href="{{ $primaryActionHref }}" class="btn-primary" style="height:32px;padding:0 13px;font-size:12.5px;text-decoration:none;display:inline-flex;align-items:center;">
          {{ $primaryActionLabel }}
        </a>
      @else
        <button type="button" class="btn-primary" id="{{ $primaryActionId ?? 'dm-primary-action' }}" style="height:32px;padding:0 13px;font-size:12.5px;" {{ !empty($primaryActionDisabled) ? 'disabled' : '' }}>
          {{ $primaryActionLabel }}
        </button>
      @endif
    @endif
  </div>
</div>

@if (isset($senders) && $senders->isEmpty())
  <div class="api-notice is-error" role="alert">
    <div class="api-notice-left">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <span><strong>Belum ada akun Instagram Aiograpi aktif.</strong> Automation DM hanya dapat memakai akun Instagram yang terkoneksi ke aplikasi Aiograpi (bukan akun Tebar API saja).</span>
    </div>
    <a href="{{ route('akun.index') }}" class="btn-primary" style="height:30px;padding:0 12px;font-size:12px;text-decoration:none;">Hubungkan di /akun</a>
  </div>
@endif

@if (($dmTab ?? '') !== 'targets')
  <nav class="dm-subnav" aria-label="Navigasi Automation DM">
    <a href="{{ route('dm.index') }}" class="dm-subnav-link {{ ($dmTab ?? '') === 'campaigns' ? 'is-active' : '' }}">Campaign DM</a>
    <a href="{{ route('dm.results') }}" class="dm-subnav-link {{ ($dmTab ?? '') === 'results' ? 'is-active' : '' }}">Statistik &amp; Data Hasil DM</a>
  </nav>
@endif

<script>
  window.TebarDmFilter = window.TebarDmFilter || function initTebarDmFilter(cfg) {
    const openBtn = document.getElementById('btn-open-filter');
    const badgeEl = document.getElementById('filter-count-badge');
    const chipsEl = document.getElementById('active-filter-chips');
    const modal = document.getElementById('multiselect-filter-modal');
    const sectionsEl = document.getElementById('filter-modal-sections');
    const closeBtn = document.getElementById('btn-close-filter-modal');
    const cancelBtn = document.getElementById('btn-cancel-filter');
    const resetBtn = document.getElementById('btn-reset-filters');
    const applyBtn = document.getElementById('btn-apply-filter');
    const searchEl = document.getElementById(cfg.searchId);

    const state = cfg.state || {};
    let draft = {};

    function esc(s) {
      return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function syncIndicators() {
      const activeChips = [];
      (cfg.groups || []).forEach((g) => {
        const selected = state[g.key] || [];
        selected.forEach((val) => {
          const opt = (g.options || []).find((o) => String(o.key) === String(val));
          activeChips.push({ key: g.key, value: val, label: `${g.title}: ${opt ? opt.label : val}` });
        });
      });

      if (badgeEl) {
        badgeEl.textContent = String(activeChips.length);
        badgeEl.hidden = activeChips.length === 0;
      }
      if (openBtn) openBtn.classList.toggle('has-filters', activeChips.length > 0);
      if (chipsEl) {
        if (activeChips.length === 0) {
          chipsEl.innerHTML = '';
          chipsEl.hidden = true;
        } else {
          chipsEl.hidden = false;
          chipsEl.innerHTML = activeChips.map((chip) => `
            <button type="button" class="active-chip" data-dm-chip-key="${esc(chip.key)}" data-dm-chip-val="${esc(chip.value)}">
              <span>${esc(chip.label)}</span>
              <span aria-hidden="true">&times;</span>
            </button>
          `).join('');
          chipsEl.querySelectorAll('[data-dm-chip-key]').forEach((btn) => {
            btn.addEventListener('click', () => {
              const k = btn.getAttribute('data-dm-chip-key');
              const v = btn.getAttribute('data-dm-chip-val');
              state[k] = (state[k] || []).filter((x) => String(x) !== String(v));
              syncIndicators();
              cfg.onChange(state);
            });
          });
        }
      }
    }

    function renderModal() {
      if (!sectionsEl) return;
      const groups = typeof cfg.getGroups === 'function' ? cfg.getGroups() : (cfg.groups || []);
      cfg.groups = groups;
      sectionsEl.innerHTML = groups.map((g) => {
        const sel = (draft[g.key] || []).map(String);
        const pills = (g.options || []).map((opt) => {
          const checked = sel.includes(String(opt.key));
          const cntHtml = typeof opt.count === 'number' ? `<span class="filter-check-count">${opt.count}</span>` : '';
          return `
            <label class="filter-check-pill ${checked ? 'checked' : ''}">
              <input type="checkbox" data-dm-fgroup="${esc(g.key)}" value="${esc(opt.key)}" ${checked ? 'checked' : ''} />
              <span>${esc(opt.label)}</span>
              ${cntHtml}
            </label>
          `;
        }).join('');
        return `
          <div class="filter-modal-section">
            <div class="filter-section-head">
              <span class="filter-section-title">${esc(g.title)}</span>
              <button type="button" class="filter-clear-link" data-dm-clear="${esc(g.key)}">Kosongkan</button>
            </div>
            <div class="filter-options-grid">${pills || '<span style="font-size:12px;color:var(--muted-text);">Tidak ada opsi</span>'}</div>
          </div>
        `;
      }).join('');

      sectionsEl.querySelectorAll('input[type="checkbox"][data-dm-fgroup]').forEach((cb) => {
        cb.addEventListener('change', () => {
          const k = cb.getAttribute('data-dm-fgroup');
          const set = new Set((draft[k] || []).map(String));
          if (cb.checked) set.add(String(cb.value));
          else set.delete(String(cb.value));
          draft[k] = Array.from(set);
          cb.closest('.filter-check-pill')?.classList.toggle('checked', cb.checked);
        });
      });

      sectionsEl.querySelectorAll('[data-dm-clear]').forEach((btn) => {
        btn.addEventListener('click', () => {
          draft[btn.getAttribute('data-dm-clear')] = [];
          renderModal();
        });
      });
    }

    if (openBtn && modal) {
      openBtn.addEventListener('click', () => {
        draft = {};
        (cfg.groups || []).forEach((g) => { draft[g.key] = (state[g.key] || []).slice(); });
        renderModal();
        modal.classList.add('open');
      });
      closeBtn?.addEventListener('click', () => modal.classList.remove('open'));
      cancelBtn?.addEventListener('click', () => modal.classList.remove('open'));
      modal.addEventListener('click', (e) => { if (e.target === modal) modal.classList.remove('open'); });
      resetBtn?.addEventListener('click', () => {
        (cfg.groups || []).forEach((g) => { draft[g.key] = []; state[g.key] = []; });
        modal.classList.remove('open');
        syncIndicators();
        cfg.onChange(state);
      });
      applyBtn?.addEventListener('click', () => {
        (cfg.groups || []).forEach((g) => { state[g.key] = (draft[g.key] || []).slice(); });
        modal.classList.remove('open');
        syncIndicators();
        cfg.onChange(state);
      });
    }

    if (searchEl) {
      searchEl.addEventListener('input', () => {
        state.search = searchEl.value.trim();
        cfg.onChange(state);
      });
    }

    syncIndicators();
    return { syncIndicators, state };
  };
</script>

@include('dm._extension-modal')
