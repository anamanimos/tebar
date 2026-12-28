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
  .dm-stat-card { padding: 12px 15px; }
  .dm-stat-card.is-emerald { background: #ecfdf5; border-color: #a7f3d0; }
  .dm-stat-label { display: block; font-size: 11px; font-weight: 600; color: var(--muted-text); text-transform: uppercase; letter-spacing: 0.3px; }
  .dm-stat-val { display: block; font-size: 20px; font-weight: 700; color: var(--foreground); margin-top: 2px; }
  .dm-stat-sub { display: block; font-size: 11px; color: var(--muted-text); margin-top: 2px; }
  .dm-subnav {
    display: inline-flex;
    gap: 4px;
    padding: 4px;
    border-radius: 10px;
    background: #f1f5f9;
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
  }
  .dm-subnav-link:hover { color: var(--foreground); }
  .dm-subnav-link.is-active {
    background: #ffffff;
    color: var(--foreground);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
  }
</style>

<div class="section-header-bar">
  <div class="section-heading-group">
    <div class="section-icon-tile">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
    </div>
    <div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <h1 class="section-title" style="font-size:18px;">Automation DM Instagram</h1>
        <span class="badge-type">Aiograpi Only</span>
      </div>
      <p class="section-sub">{{ $subtitle ?? 'Riset target ke grup, jalankan campaign terukur, dan pantau hasil DM secara aman.' }}</p>
    </div>
  </div>

  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
    <a href="{{ route('akun.index') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">Kelola Akun Aiograpi</a>
    <a href="{{ route('dm.export') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">Export Hasil CSV</a>
  </div>
</div>

@if (isset($senders) && $senders->isEmpty())
  <div class="api-notice is-error" style="margin-bottom:14px;">
    <div class="api-notice-left">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <span><strong>Belum ada akun Instagram Aiograpi aktif.</strong> Automation DM hanya dapat memakai akun Instagram yang terkoneksi ke aplikasi Aiograpi (bukan akun Tebar API saja).</span>
    </div>
    <a href="{{ route('akun.index') }}" class="btn-primary" style="height:30px;padding:0 12px;font-size:12px;text-decoration:none;">Hubungkan di /akun</a>
  </div>
@endif

<nav class="dm-subnav" aria-label="Navigasi Automation DM">
  <a href="{{ route('dm.index') }}" class="dm-subnav-link {{ ($dmTab ?? '') === 'campaigns' ? 'is-active' : '' }}">Campaign DM</a>
  <a href="{{ route('dm.targets.index') }}" class="dm-subnav-link {{ ($dmTab ?? '') === 'targets' ? 'is-active' : '' }}">Grup Target &amp; Riset Keyword</a>
  <a href="{{ route('dm.results') }}" class="dm-subnav-link {{ ($dmTab ?? '') === 'results' ? 'is-active' : '' }}">Statistik &amp; Data Hasil DM</a>
</nav>
