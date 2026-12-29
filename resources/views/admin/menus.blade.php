@extends('layouts.admin')

@section('title', 'Menu Builder JSON — Panel Admin TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Administrator</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Menu Builder JSON</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Menu Builder JSON</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Drag &amp; Drop Menu Aplikasi Pendamping</p>
    </div>
    <button type="button" class="btn-primary js-menu-save-btn" style="height:32px;padding:0 12px;font-size:12px;">Simpan</button>
  </header>
@endsection

@section('content')
  @php
    $serializedMenus = $menus->map(fn ($m) => [
        'id' => (int) $m->id,
        'slug' => (string) $m->slug,
        'name' => (string) $m->name,
        'description' => (string) ($m->description ?? ''),
        'is_public' => (bool) $m->is_public,
        'items' => is_array($m->items) ? $m->items : [],
        'public_url' => route('api.public.menus.show', ['slug' => $m->slug]),
        'updated_wib' => $m->updated_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
    ])->values()->all();

    $initialMenu = $activeMenu
        ? collect($serializedMenus)->firstWhere('slug', $activeMenu->slug)
        : ($serializedMenus[0] ?? null);
  @endphp

  <style>
    .mb-page .field-control {
      width: 100%;
      min-width: 0;
      box-sizing: border-box;
      height: 36px;
      font-size: 13px;
    }
    .mb-page select.field-control {
      padding-right: 28px;
    }
    .mb-split-grid {
      display: grid;
      grid-template-columns: 320px minmax(0, 1fr);
      gap: 16px;
      align-items: start;
    }
    @media (max-width: 1024px) {
      .mb-split-grid {
        grid-template-columns: 1fr;
      }
    }
    .mb-col-stack {
      display: flex;
      flex-direction: column;
      gap: 14px;
      min-width: 0;
    }
    .mb-grid-2 {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
    }
    .mb-grid-3 {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 12px;
    }
    @media (max-width: 780px) {
      .mb-grid-3,
      .mb-grid-2 {
        grid-template-columns: 1fr;
      }
    }
    .mb-card-pad {
      padding: 16px 18px;
    }
    .mb-card-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding-bottom: 10px;
      margin-bottom: 12px;
      border-bottom: 1px solid var(--border-subtle);
    }
    .mb-card-head h2 {
      margin: 0;
      font-size: 14px;
      font-weight: 700;
      color: var(--heading);
    }
    .mb-field-label {
      display: block;
      font-size: 12px;
      font-weight: 600;
      color: var(--heading);
      margin-bottom: 5px;
    }
    .mb-endpoint-pill-row {
      display: flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
      margin-top: 8px;
    }
    .mb-tree-list {
      list-style: none;
      margin: 0;
      padding: 0;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .mb-tree-children {
      list-style: none;
      margin: 8px 0 0 26px;
      padding-left: 14px;
      border-left: 2px solid var(--border-blue-tint);
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .mb-item-wrap {
      position: relative;
    }
    .mb-item-card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 10px;
      box-shadow: var(--shadow-card);
      transition: border-color 140ms ease, box-shadow 140ms ease, background-color 140ms ease;
    }
    .mb-item-card:hover {
      border-color: #cbd5e1;
    }
    .mb-item-card.is-dragging {
      opacity: 0.45;
      border-style: dashed;
    }
    .mb-item-card.drop-before {
      box-shadow: 0 -3px 0 0 var(--primary);
      border-top-color: var(--primary);
    }
    .mb-item-card.drop-after {
      box-shadow: 0 3px 0 0 var(--primary);
      border-bottom-color: var(--primary);
    }
    .mb-item-card.drop-child {
      border-color: var(--primary);
      background: var(--surface-blue-tint);
    }
    .mb-item-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 10px 12px;
      background: var(--surface-subtle);
      border-radius: 10px;
      cursor: grab;
      user-select: none;
    }
    .mb-item-bar.is-expanded {
      background: #fff;
      border-bottom: 1px solid var(--border-subtle);
      border-bottom-left-radius: 0;
      border-bottom-right-radius: 0;
    }
    .mb-item-left {
      display: flex;
      align-items: center;
      gap: 9px;
      min-width: 0;
      flex: 1;
    }
    .mb-drag-grip {
      color: var(--subtle-text);
      display: inline-flex;
      flex-shrink: 0;
      cursor: grab;
    }
    .mb-item-title {
      font-size: 13px;
      font-weight: 700;
      color: var(--heading);
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .mb-item-url {
      font-family: var(--font-mono);
      font-size: 11px;
      color: var(--muted-text);
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .mb-item-controls {
      display: flex;
      align-items: center;
      gap: 4px;
      flex-shrink: 0;
    }
    .mb-icon-mini {
      height: 26px;
      min-width: 26px;
      padding: 0 7px;
      border-radius: 6px;
      border: 1px solid var(--border);
      background: #fff;
      color: var(--body);
      font-size: 11.5px;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: background-color 120ms ease, color 120ms ease;
    }
    .mb-icon-mini:hover {
      background: var(--surface-muted);
      color: var(--foreground);
    }
    .mb-item-editor {
      padding: 14px;
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px 12px;
      background: #fff;
      border-bottom-left-radius: 10px;
      border-bottom-right-radius: 10px;
    }
    @media (max-width: 640px) {
      .mb-item-editor {
        grid-template-columns: 1fr;
      }
    }
    .mb-json-shell {
      border-radius: 10px;
      overflow: hidden;
      border: 1px solid #1e293b;
      background: #0f172a;
    }
    .mb-json-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 8px 12px;
      background: #1e293b;
      color: #94a3b8;
      font-family: var(--font-mono);
      font-size: 11px;
    }
    .mb-json-pre {
      margin: 0;
      padding: 14px;
      color: #e2e8f0;
      font-family: var(--font-mono);
      font-size: 12px;
      line-height: 1.55;
      max-height: 300px;
      overflow: auto;
      white-space: pre;
    }
    .mb-switch-label {
      display: inline-flex;
      align-items: center;
      gap: 9px;
      font-size: 12.5px;
      font-weight: 600;
      color: var(--heading);
      cursor: pointer;
    }
  </style>

  <div class="mb-page">
    <!-- Standardized Admin Header -->
    <div class="section-header-bar">
      <div class="section-heading-group">
        <div class="section-icon-tile">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
        </div>
        <div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <h1 class="section-title" style="font-size:18px;">Menu Builder JSON</h1>
            <span class="role-pill is-admin">Admin</span>
            <span class="badge-status connected" id="mb-public-status-badge"><span class="dot"></span><span id="mb-public-status-pill">{{ ($initialMenu['is_public'] ?? true) ? 'Publik JSON API' : 'Privat' }}</span></span>
          </div>
          <p class="section-sub">Susun navigasi bertingkat ala WordPress untuk aplikasi pendamping (akses publik JSON + CORS).</p>
        </div>
      </div>

      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <select id="mb-menu-switcher" class="field-control" style="width:190px;height:32px;font-size:12.5px;" aria-label="Pilih Menu">
          @if (count($serializedMenus) === 0)
            <option value="">-- Menu Baru --</option>
          @else
            @foreach ($serializedMenus as $m)
              <option value="{{ $m['slug'] }}" {{ ($initialMenu['slug'] ?? '') === $m['slug'] ? 'selected' : '' }}>
                {{ $m['name'] }} ({{ $m['slug'] }})
              </option>
            @endforeach
          @endif
        </select>
        <button type="button" class="btn-secondary" id="mb-open-import-btn" style="height:32px;padding:0 11px;font-size:12.5px;">Impor JSON</button>
        <button type="button" class="btn-secondary" id="mb-new-menu-btn" style="height:32px;padding:0 11px;font-size:12.5px;">+ Menu Baru</button>
        <button type="button" class="btn-primary js-menu-save-btn" id="mb-save-btn" style="height:32px;padding:0 14px;font-size:12.5px;">Simpan Menu</button>
      </div>
    </div>

    <div class="mb-split-grid">
      <!-- Left Sidebar Column: Endpoint + Add Item Form -->
      <aside class="mb-col-stack">
        <!-- Endpoint & Status Card -->
        <section class="card settings-nav-card">
          <div class="bulk-hud-section-title">Endpoint JSON Publik</div>
          <div class="bulk-hud-metrics" style="margin-top:6px;">
            <div class="bulk-hud-chip is-highlight">
              <span class="bulk-hud-label">Total Item</span>
              <strong class="bulk-hud-value" id="mb-item-count-pill">0 item</strong>
            </div>
            <div class="bulk-hud-chip">
              <span class="bulk-hud-label">CORS &amp; Akses</span>
              <strong class="bulk-hud-value" id="mb-hud-access">{{ ($initialMenu['is_public'] ?? true) ? 'Terbuka' : 'Terkunci' }}</strong>
            </div>
          </div>

          <div class="bulk-hud-divider"></div>

          <label class="mb-field-label" for="mb-public-url">GET Endpoint Menu Ini</label>
          <input type="text" id="mb-public-url" class="field-control font-mono" style="height:34px;font-size:11.5px;background:var(--surface-subtle);" value="{{ $initialMenu['public_url'] ?? route('api.public.menus.show', ['slug' => 'main-menu']) }}" readonly />

          <div class="mb-endpoint-pill-row">
            <button type="button" class="btn-primary" id="mb-copy-url-btn" style="height:30px;padding:0 11px;font-size:12px;">Salin URL</button>
            <a href="{{ $initialMenu['public_url'] ?? route('api.public.menus.show', ['slug' => 'main-menu']) }}" target="_blank" rel="noopener noreferrer" id="mb-open-url-link" class="btn-secondary" style="height:30px;padding:0 11px;font-size:12px;text-decoration:none;">Buka JSON &nearr;</a>
            <a href="{{ ($initialMenu['public_url'] ?? route('api.public.menus.show', ['slug' => 'main-menu'])).'?raw=1' }}" target="_blank" rel="noopener noreferrer" id="mb-open-raw-link" class="btn-secondary" style="height:30px;padding:0 11px;font-size:12px;text-decoration:none;">Raw Array</a>
          </div>

          <div style="margin-top:10px;font-size:11.5px;color:var(--muted-text);line-height:1.45;">
            Semua menu publik: <a href="{{ route('api.public.menus.index') }}" target="_blank" rel="noopener noreferrer" class="font-mono" style="color:var(--primary);text-decoration:underline;">/api/public/menus</a>
          </div>
        </section>

        <!-- Add Item Form -->
        <section class="card mb-card-pad">
          <div class="mb-card-head">
            <h2>Tambah Item Menu</h2>
          </div>
          <form id="mb-add-item-form" style="display:flex;flex-direction:column;gap:10px;">
            <div>
              <label class="mb-field-label" for="mb-add-label">Label Teks *</label>
              <input type="text" id="mb-add-label" class="field-control" placeholder="Contoh: Beranda / Katalog" required />
            </div>
            <div>
              <label class="mb-field-label" for="mb-add-url">URL / Path</label>
              <input type="text" id="mb-add-url" class="field-control font-mono" placeholder="/katalog atau https://..." />
            </div>
            <div class="mb-grid-2">
              <div>
                <label class="mb-field-label" for="mb-add-icon">Icon (opsional)</label>
                <input type="text" id="mb-add-icon" class="field-control font-mono" placeholder="home / bag" />
              </div>
              <div>
                <label class="mb-field-label" for="mb-add-target">Target Tab</label>
                <select id="mb-add-target" class="field-control">
                  <option value="_self">Tab Sama</option>
                  <option value="_blank">Tab Baru</option>
                </select>
              </div>
            </div>
            <div class="mb-grid-2">
              <div>
                <label class="mb-field-label" for="mb-add-badge">Badge</label>
                <input type="text" id="mb-add-badge" class="field-control" placeholder="Baru / Promo" />
              </div>
              <div>
                <label class="mb-field-label" for="mb-add-classes">CSS Class</label>
                <input type="text" id="mb-add-classes" class="field-control font-mono" placeholder="nav-cta" />
              </div>
            </div>
            <button type="submit" class="btn-primary" style="height:36px;justify-content:center;margin-top:2px;">+ Tambahkan ke Struktur</button>
          </form>
        </section>
      </aside>

      <!-- Main Right Column: Metadata + Drag & Drop Tree + Clean JSON Preview -->
      <div class="mb-col-stack">
        <!-- Menu Metadata -->
        <section class="card mb-card-pad">
          <div class="mb-card-head">
            <h2>Identitas &amp; Pengaturan Menu</h2>
            <button type="button" class="btn-secondary" id="mb-delete-menu-btn" style="height:28px;padding:0 10px;font-size:12px;color:#b91c1c;" @if(!$initialMenu) hidden @endif>
              Hapus Menu
            </button>
          </div>
          <div class="mb-grid-3">
            <div>
              <label class="mb-field-label" for="mb-meta-name">Nama Menu *</label>
              <input type="text" id="mb-meta-name" class="field-control" value="{{ $initialMenu['name'] ?? 'Menu Utama' }}" placeholder="Menu Utama" />
            </div>
            <div>
              <label class="mb-field-label" for="mb-meta-slug">Slug Endpoint Publik *</label>
              <input type="text" id="mb-meta-slug" class="field-control font-mono" value="{{ $initialMenu['slug'] ?? 'main-menu' }}" placeholder="main-menu" />
            </div>
            <div>
              <label class="mb-field-label" for="mb-meta-desc">Catatan / Aplikasi Tujuan</label>
              <input type="text" id="mb-meta-desc" class="field-control" value="{{ $initialMenu['description'] ?? '' }}" placeholder="Portal / Landing Page" />
            </div>
          </div>
          <div style="margin-top:12px;padding-top:10px;border-top:1px solid var(--border-subtle);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
            <label class="mb-switch-label" for="mb-meta-public">
              <input type="checkbox" id="mb-meta-public" {{ ($initialMenu['is_public'] ?? true) ? 'checked' : '' }} />
              <span>Izinkan akses JSON publik tanpa login (<code class="font-mono" style="font-size:11.5px;">/api/public/menus/{slug}</code>)</span>
            </label>
            <span style="font-size:11.5px;color:var(--muted-text);" id="mb-updated-note">{{ $initialMenu['updated_wib'] ?? 'Belum disimpan' }}</span>
          </div>
        </section>

        <!-- Drag & Drop Menu Tree -->
        <section class="card mb-card-pad">
          <div class="mb-card-head">
            <div>
              <h2>Struktur Menu (Drag &amp; Drop)</h2>
              <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">
                Seret kartu ke <strong>atas</strong>, <strong>kanan/tengah (submenu)</strong>, atau <strong>bawah</strong> item lain, atau gunakan <strong>&larr; / &rarr;</strong> &amp; <strong>&uarr; / &darr;</strong>.
              </div>
            </div>
          </div>

          <ul class="mb-tree-list" id="mb-tree-root"></ul>

          <div class="empty-state" id="mb-empty-tree" style="padding:32px 20px;" hidden>
            <strong>Menu masih kosong</strong>
            <span>Tambahkan item menu dari panel kiri atau klik <strong>Impor JSON</strong> untuk mulai menyusun.</span>
          </div>
        </section>

        <!-- Clean Code JSON Preview -->
        <section class="card mb-card-pad">
          <div class="mb-card-head">
            <h2>Pratinjau Output JSON</h2>
            <button type="button" class="btn-secondary" id="mb-copy-json-btn" style="height:28px;padding:0 11px;font-size:12px;">Salin JSON</button>
          </div>
          <div class="mb-json-shell">
            <div class="mb-json-bar">
              <span>application/json &middot; UTF-8</span>
              <span id="mb-json-slug-label">/api/public/menus/{{ $initialMenu['slug'] ?? 'main-menu' }}</span>
            </div>
            <pre class="mb-json-pre" id="mb-json-preview">[]</pre>
          </div>
        </section>
      </div>
    </div>
  </div>

  <!-- Import JSON Modal (Standard TEBAR Modal) -->
  <div class="modal-backdrop" id="mb-import-modal" role="dialog" aria-modal="true" aria-labelledby="mb-import-modal-title">
    <div class="modal-card" style="max-width:540px;">
      <div class="modal-head">
        <h3 id="mb-import-modal-title">Impor Struktur JSON</h3>
        <button type="button" class="btn-icon js-close-import-modal" style="width:30px;height:30px;" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:10px;">
        <p style="margin:0;font-size:12.5px;color:var(--muted-text);line-height:1.45;">
          Tempel array JSON item menu (atau respons JSON objek yang memiliki kunci <code class="font-mono">items</code>) untuk dimuat ke editor drag &amp; drop.
        </p>
        <textarea id="mb-import-json" rows="8" class="field-control font-mono" style="width:100%;height:auto;padding:10px;font-size:12px;" placeholder='[
  { "label": "Beranda", "url": "/", "children": [] },
  { "label": "Produk", "url": "/produk", "badge": "Baru", "children": [] }
]'></textarea>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn-secondary js-close-import-modal">Batal</button>
        <button type="button" class="btn-primary" id="mb-import-btn">Muat ke Struktur</button>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const saveUrl = @json(route('api.admin.menus.save'));
      const deleteBaseUrl = @json(url('/api/admin/menus'));
      const publicBaseUrl = @json(url('/api/public/menus'));

      let allMenus = @json($serializedMenus);
      let activeOriginalSlug = @json($initialMenu['slug'] ?? '');
      let tree = structuredClone(@json($initialMenu['items'] ?? []));
      const expandedIds = new Set();

      const switcherEl = document.getElementById('mb-menu-switcher');
      const nameInput = document.getElementById('mb-meta-name');
      const slugInput = document.getElementById('mb-meta-slug');
      const descInput = document.getElementById('mb-meta-desc');
      const publicCheckbox = document.getElementById('mb-meta-public');
      const publicStatusBadge = document.getElementById('mb-public-status-badge');
      const publicStatusPill = document.getElementById('mb-public-status-pill');
      const hudAccessEl = document.getElementById('mb-hud-access');
      const updatedNoteEl = document.getElementById('mb-updated-note');
      const publicUrlInput = document.getElementById('mb-public-url');
      const jsonSlugLabel = document.getElementById('mb-json-slug-label');
      const openUrlLink = document.getElementById('mb-open-url-link');
      const openRawLink = document.getElementById('mb-open-raw-link');
      const deleteMenuBtn = document.getElementById('mb-delete-menu-btn');
      const treeRootEl = document.getElementById('mb-tree-root');
      const emptyTreeEl = document.getElementById('mb-empty-tree');
      const itemCountPill = document.getElementById('mb-item-count-pill');
      const jsonPreviewEl = document.getElementById('mb-json-preview');
      const importModal = document.getElementById('mb-import-modal');

      const swalTheme = {
        buttonsStyling: false,
        customClass: {
          popup: 'tebar-swal-popup',
          title: 'tebar-swal-title',
          htmlContainer: 'tebar-swal-html',
          actions: 'tebar-swal-actions',
          confirmButton: 'btn-primary',
          cancelButton: 'btn-secondary',
        },
      };

      function toast(icon, title) {
        if (window.Swal) {
          window.Swal.fire({
            toast: true,
            position: 'top-end',
            icon,
            title,
            showConfirmButton: false,
            timer: 2400,
            timerProgressBar: true,
          });
        }
      }

      function esc(val) {
        return String(val ?? '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#039;');
      }

      function slugify(val) {
        return String(val || '')
          .toLowerCase()
          .trim()
          .replace(/[^a-z0-9]+/g, '-')
          .replace(/^-+|-+$/g, '');
      }

      function makeId() {
        return 'item_' + Math.random().toString(36).slice(2, 9);
      }

      function countItems(list) {
        return list.reduce((sum, item) => sum + 1 + countItems(item.children || []), 0);
      }

      function cleanTreeForExport(list) {
        return list.map((item) => ({
          id: item.id || makeId(),
          label: String(item.label || '').trim(),
          url: String(item.url || '').trim(),
          icon: String(item.icon || '').trim(),
          target: item.target === '_blank' ? '_blank' : '_self',
          badge: String(item.badge || '').trim(),
          classes: String(item.classes || '').trim(),
          children: cleanTreeForExport(Array.isArray(item.children) ? item.children : []),
        }));
      }

      function findNodeLocation(id, list = tree, parent = null) {
        for (let i = 0; i < list.length; i++) {
          if (list[i].id === id) {
            return { list, index: i, node: list[i], parent };
          }
          const children = list[i].children || [];
          const found = findNodeLocation(id, children, list[i]);
          if (found) return found;
        }
        return null;
      }

      function containsNodeId(node, searchId) {
        if (!node) return false;
        if (node.id === searchId) return true;
        return (node.children || []).some((ch) => containsNodeId(ch, searchId));
      }

      function syncPublicUrlBox() {
        const slug = slugify(slugInput?.value || '') || 'main-menu';
        const url = `${publicBaseUrl}/${slug}`;
        const pub = publicCheckbox ? publicCheckbox.checked : true;
        if (publicUrlInput) publicUrlInput.value = url;
        if (openUrlLink) openUrlLink.href = url;
        if (openRawLink) openRawLink.href = `${url}?raw=1`;
        if (jsonSlugLabel) jsonSlugLabel.textContent = `/api/public/menus/${slug}`;
        if (publicStatusPill) publicStatusPill.textContent = pub ? 'Publik JSON API' : 'Privat';
        if (publicStatusBadge) {
          publicStatusBadge.classList.toggle('connected', pub);
          publicStatusBadge.classList.toggle('offline', !pub);
        }
        if (hudAccessEl) hudAccessEl.textContent = pub ? 'Terbuka' : 'Terkunci';
      }

      function updateJsonPreview() {
        const clean = cleanTreeForExport(tree);
        if (jsonPreviewEl) {
          jsonPreviewEl.textContent = JSON.stringify(clean, null, 2);
        }
        if (itemCountPill) {
          itemCountPill.textContent = `${countItems(clean)} item`;
        }
      }

      let dragSourceId = null;
      let currentDropZone = null;
      let currentDropTargetId = null;

      function clearDropHighlights() {
        treeRootEl?.querySelectorAll('.mb-item-card').forEach((card) => {
          card.classList.remove('drop-before', 'drop-after', 'drop-child', 'is-dragging');
        });
      }

      function renderTreeNodes(nodes, depth = 0) {
        return nodes.map((item, idx) => {
          if (!item.id) item.id = makeId();
          const isExpanded = expandedIds.has(item.id);
          const children = Array.isArray(item.children) ? item.children : [];
          return `
            <li class="mb-item-wrap" data-id="${esc(item.id)}">
              <div class="mb-item-card" data-card-id="${esc(item.id)}">
                <div class="mb-item-bar ${isExpanded ? 'is-expanded' : ''}" draggable="true" data-drag-id="${esc(item.id)}">
                  <div class="mb-item-left">
                    <span class="mb-drag-grip" title="Seret untuk mengubah urutan atau submenu">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="15" cy="18" r="1"/></svg>
                    </span>
                    <div style="min-width:0;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                      <span class="mb-item-title">${esc(item.label || '(Tanpa Label)')}</span>
                      ${item.badge ? `<span class="badge-type" style="font-size:10.5px;">${esc(item.badge)}</span>` : ''}
                      ${item.url ? `<span class="mb-item-url">${esc(item.url)}</span>` : ''}
                    </div>
                  </div>
                  <div class="mb-item-controls" draggable="false">
                    ${idx > 0 ? `<button type="button" class="mb-icon-mini js-mb-indent" data-id="${esc(item.id)}" title="Jadikan Submenu item di atas">&rarr;</button>` : ''}
                    ${depth > 0 ? `<button type="button" class="mb-icon-mini js-mb-outdent" data-id="${esc(item.id)}" title="Keluarkan dari Submenu">&larr;</button>` : ''}
                    <button type="button" class="mb-icon-mini js-mb-up" data-id="${esc(item.id)}" title="Geser ke Atas">&uarr;</button>
                    <button type="button" class="mb-icon-mini js-mb-down" data-id="${esc(item.id)}" title="Geser ke Bawah">&darr;</button>
                    <button type="button" class="mb-icon-mini js-mb-toggle" data-id="${esc(item.id)}">${isExpanded ? 'Tutup' : 'Edit'}</button>
                    <button type="button" class="mb-icon-mini js-mb-remove" data-id="${esc(item.id)}" style="color:#b91c1c;" title="Hapus item">&times;</button>
                  </div>
                </div>
                ${isExpanded ? `
                <div class="mb-item-editor">
                  <div>
                    <label class="mb-field-label">Label Teks</label>
                    <input type="text" class="field-control js-mb-edit" data-id="${esc(item.id)}" data-field="label" value="${esc(item.label || '')}" />
                  </div>
                  <div>
                    <label class="mb-field-label">URL / Path</label>
                    <input type="text" class="field-control font-mono js-mb-edit" data-id="${esc(item.id)}" data-field="url" value="${esc(item.url || '')}" />
                  </div>
                  <div>
                    <label class="mb-field-label">Icon</label>
                    <input type="text" class="field-control font-mono js-mb-edit" data-id="${esc(item.id)}" data-field="icon" value="${esc(item.icon || '')}" />
                  </div>
                  <div>
                    <label class="mb-field-label">Target Tab</label>
                    <select class="field-control js-mb-edit" data-id="${esc(item.id)}" data-field="target">
                      <option value="_self" ${item.target !== '_blank' ? 'selected' : ''}>Tab Sama (_self)</option>
                      <option value="_blank" ${item.target === '_blank' ? 'selected' : ''}>Tab Baru (_blank)</option>
                    </select>
                  </div>
                  <div>
                    <label class="mb-field-label">Badge</label>
                    <input type="text" class="field-control js-mb-edit" data-id="${esc(item.id)}" data-field="badge" value="${esc(item.badge || '')}" />
                  </div>
                  <div>
                    <label class="mb-field-label">CSS Class</label>
                    <input type="text" class="field-control font-mono js-mb-edit" data-id="${esc(item.id)}" data-field="classes" value="${esc(item.classes || '')}" />
                  </div>
                </div>` : ''}
              </div>
              ${children.length > 0 ? `<ul class="mb-tree-children">${renderTreeNodes(children, depth + 1)}</ul>` : ''}
            </li>`;
        }).join('');
      }

      function renderTree() {
        if (!treeRootEl || !emptyTreeEl) return;
        if (tree.length === 0) {
          treeRootEl.innerHTML = '';
          emptyTreeEl.hidden = false;
        } else {
          emptyTreeEl.hidden = true;
          treeRootEl.innerHTML = renderTreeNodes(tree, 0);
        }
        updateJsonPreview();
        syncPublicUrlBox();
      }

      function refreshSwitcherOptions(selectedSlug) {
        if (!switcherEl) return;
        if (allMenus.length === 0) {
          switcherEl.innerHTML = '<option value="">-- Menu Baru --</option>';
          return;
        }
        switcherEl.innerHTML = allMenus.map((m) => `
          <option value="${esc(m.slug)}" ${m.slug === selectedSlug ? 'selected' : ''}>
            ${esc(m.name)} (${esc(m.slug)})
          </option>
        `).join('');
      }

      function loadMenuIntoForm(menuObj) {
        activeOriginalSlug = menuObj?.slug || '';
        tree = structuredClone(Array.isArray(menuObj?.items) ? menuObj.items : []);
        if (nameInput) nameInput.value = menuObj?.name || 'Menu Baru';
        if (slugInput) slugInput.value = menuObj?.slug || 'menu-baru';
        if (descInput) descInput.value = menuObj?.description || '';
        if (publicCheckbox) publicCheckbox.checked = menuObj ? Boolean(menuObj.is_public) : true;
        if (updatedNoteEl) updatedNoteEl.textContent = menuObj?.updated_wib || 'Belum disimpan';
        if (deleteMenuBtn) deleteMenuBtn.hidden = !activeOriginalSlug;
        expandedIds.clear();
        renderTree();
      }

      // Drag & Drop Handlers (HTML5)
      treeRootEl?.addEventListener('dragstart', (e) => {
        const bar = e.target.closest('.mb-item-bar');
        if (!bar) return;
        dragSourceId = bar.dataset.dragId || null;
        if (!dragSourceId) return;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', dragSourceId);
        const card = bar.closest('.mb-item-card');
        setTimeout(() => card?.classList.add('is-dragging'), 0);
      });

      treeRootEl?.addEventListener('dragover', (e) => {
        if (!dragSourceId) return;
        const card = e.target.closest('.mb-item-card');
        if (!card) return;
        const targetId = card.dataset.cardId;
        if (!targetId || targetId === dragSourceId) return;

        const srcLoc = findNodeLocation(dragSourceId);
        if (srcLoc && containsNodeId(srcLoc.node, targetId)) return;

        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';

        const rect = card.getBoundingClientRect();
        const relY = (e.clientY - rect.top) / Math.max(1, rect.height);
        const relX = e.clientX - rect.left;

        let zone = 'after';
        if (relY < 0.28) zone = 'before';
        else if (relY > 0.72 && relX < 44) zone = 'after';
        else if (relX >= 44 || (relY >= 0.28 && relY <= 0.72)) zone = 'child';

        if (currentDropTargetId !== targetId || currentDropZone !== zone) {
          clearDropHighlights();
          currentDropTargetId = targetId;
          currentDropZone = zone;
          card.classList.add(zone === 'before' ? 'drop-before' : (zone === 'child' ? 'drop-child' : 'drop-after'));
        }
      });

      treeRootEl?.addEventListener('drop', (e) => {
        if (!dragSourceId || !currentDropTargetId || !currentDropZone) return;
        e.preventDefault();

        const srcLoc = findNodeLocation(dragSourceId);
        if (!srcLoc || containsNodeId(srcLoc.node, currentDropTargetId)) {
          clearDropHighlights();
          return;
        }

        const [moved] = srcLoc.list.splice(srcLoc.index, 1);
        const tgtLoc = findNodeLocation(currentDropTargetId);
        if (!tgtLoc) {
          tree.push(moved);
        } else if (currentDropZone === 'before') {
          tgtLoc.list.splice(tgtLoc.index, 0, moved);
        } else if (currentDropZone === 'after') {
          tgtLoc.list.splice(tgtLoc.index + 1, 0, moved);
        } else {
          tgtLoc.node.children = Array.isArray(tgtLoc.node.children) ? tgtLoc.node.children : [];
          tgtLoc.node.children.push(moved);
        }

        dragSourceId = null;
        currentDropTargetId = null;
        currentDropZone = null;
        clearDropHighlights();
        renderTree();
      });

      treeRootEl?.addEventListener('dragend', () => {
        dragSourceId = null;
        currentDropTargetId = null;
        currentDropZone = null;
        clearDropHighlights();
      });

      // Tree Button Actions & Inline Editing
      treeRootEl?.addEventListener('click', (e) => {
        const toggleBtn = e.target.closest('.js-mb-toggle');
        if (toggleBtn) {
          const id = toggleBtn.dataset.id;
          if (expandedIds.has(id)) expandedIds.delete(id);
          else expandedIds.add(id);
          renderTree();
          return;
        }

        const removeBtn = e.target.closest('.js-mb-remove');
        if (removeBtn) {
          const loc = findNodeLocation(removeBtn.dataset.id);
          if (loc) {
            loc.list.splice(loc.index, 1);
            expandedIds.delete(removeBtn.dataset.id);
            renderTree();
          }
          return;
        }

        const upBtn = e.target.closest('.js-mb-up');
        if (upBtn) {
          const loc = findNodeLocation(upBtn.dataset.id);
          if (loc && loc.index > 0) {
            const [item] = loc.list.splice(loc.index, 1);
            loc.list.splice(loc.index - 1, 0, item);
            renderTree();
          }
          return;
        }

        const downBtn = e.target.closest('.js-mb-down');
        if (downBtn) {
          const loc = findNodeLocation(downBtn.dataset.id);
          if (loc && loc.index < loc.list.length - 1) {
            const [item] = loc.list.splice(loc.index, 1);
            loc.list.splice(loc.index + 1, 0, item);
            renderTree();
          }
          return;
        }

        const indentBtn = e.target.closest('.js-mb-indent');
        if (indentBtn) {
          const loc = findNodeLocation(indentBtn.dataset.id);
          if (loc && loc.index > 0) {
            const prevSibling = loc.list[loc.index - 1];
            const [item] = loc.list.splice(loc.index, 1);
            prevSibling.children = Array.isArray(prevSibling.children) ? prevSibling.children : [];
            prevSibling.children.push(item);
            renderTree();
          }
          return;
        }

        const outdentBtn = e.target.closest('.js-mb-outdent');
        if (outdentBtn) {
          const loc = findNodeLocation(outdentBtn.dataset.id);
          if (loc && loc.parent) {
            const parentLoc = findNodeLocation(loc.parent.id);
            if (parentLoc) {
              const [item] = loc.list.splice(loc.index, 1);
              parentLoc.list.splice(parentLoc.index + 1, 0, item);
              renderTree();
            }
          }
        }
      });

      treeRootEl?.addEventListener('input', (e) => {
        const inp = e.target.closest('.js-mb-edit');
        if (!inp) return;
        const loc = findNodeLocation(inp.dataset.id);
        if (!loc) return;
        loc.node[inp.dataset.field] = inp.value;
        if (inp.dataset.field === 'label') {
          const titleEl = inp.closest('.mb-item-card')?.querySelector('.mb-item-title');
          if (titleEl) titleEl.textContent = inp.value || '(Tanpa Label)';
        } else if (inp.dataset.field === 'url') {
          const urlEl = inp.closest('.mb-item-card')?.querySelector('.mb-item-url');
          if (urlEl) urlEl.textContent = inp.value;
        }
        updateJsonPreview();
      });

      // Add New Item
      document.getElementById('mb-add-item-form')?.addEventListener('submit', (e) => {
        e.preventDefault();
        const label = document.getElementById('mb-add-label')?.value.trim() || '';
        if (!label) return;

        tree.push({
          id: makeId(),
          label,
          url: document.getElementById('mb-add-url')?.value.trim() || '',
          icon: document.getElementById('mb-add-icon')?.value.trim() || '',
          target: document.getElementById('mb-add-target')?.value === '_blank' ? '_blank' : '_self',
          badge: document.getElementById('mb-add-badge')?.value.trim() || '',
          classes: document.getElementById('mb-add-classes')?.value.trim() || '',
          children: [],
        });

        e.target.reset();
        renderTree();
      });

      // Import JSON Modal
      document.getElementById('mb-open-import-btn')?.addEventListener('click', () => {
        importModal?.classList.add('open');
      });
      document.querySelectorAll('.js-close-import-modal').forEach((btn) => {
        btn.addEventListener('click', () => importModal?.classList.remove('open'));
      });
      importModal?.addEventListener('click', (e) => {
        if (e.target === importModal) importModal.classList.remove('open');
      });

      document.getElementById('mb-import-btn')?.addEventListener('click', () => {
        const raw = document.getElementById('mb-import-json')?.value.trim() || '';
        if (!raw) return;
        try {
          const parsed = JSON.parse(raw);
          const list = Array.isArray(parsed) ? parsed : (Array.isArray(parsed?.items) ? parsed.items : null);
          if (!list) {
            toast('error', 'Format JSON harus berupa array item atau objek dengan kunci "items".');
            return;
          }
          tree = cleanTreeForExport(list);
          importModal?.classList.remove('open');
          renderTree();
          toast('success', 'Struktur menu dimuat dari JSON.');
        } catch {
          toast('error', 'JSON tidak valid. Periksa tanda kutip dan kurungnya.');
        }
      });

      // Slug & Metadata live sync
      let slugManuallyEdited = Boolean(slugInput?.value);
      nameInput?.addEventListener('input', () => {
        if (!slugManuallyEdited && slugInput) {
          slugInput.value = slugify(nameInput.value);
          syncPublicUrlBox();
        }
      });
      slugInput?.addEventListener('input', () => {
        slugManuallyEdited = true;
        syncPublicUrlBox();
      });
      publicCheckbox?.addEventListener('change', syncPublicUrlBox);

      // Switcher & New Menu
      switcherEl?.addEventListener('change', () => {
        const found = allMenus.find((m) => m.slug === switcherEl.value);
        if (found) {
          slugManuallyEdited = true;
          loadMenuIntoForm(found);
        }
      });

      document.getElementById('mb-new-menu-btn')?.addEventListener('click', () => {
        slugManuallyEdited = false;
        loadMenuIntoForm({
          slug: '',
          name: 'Menu Baru',
          description: '',
          is_public: true,
          items: [],
          updated_wib: 'Belum disimpan',
        });
      });

      // Copy Endpoint & Copy JSON
      document.getElementById('mb-copy-url-btn')?.addEventListener('click', async () => {
        if (!publicUrlInput?.value) return;
        await navigator.clipboard.writeText(publicUrlInput.value);
        toast('success', 'URL JSON publik berhasil disalin.');
      });
      document.getElementById('mb-copy-json-btn')?.addEventListener('click', async () => {
        await navigator.clipboard.writeText(JSON.stringify(cleanTreeForExport(tree), null, 2));
        toast('success', 'Susunan JSON disalin.');
      });

      // Save Menu
      document.querySelectorAll('.js-menu-save-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const name = (nameInput?.value || '').trim();
          const slug = slugify(slugInput?.value || '');
          if (!name || !slug) {
            toast('error', 'Nama menu dan slug wajib diisi.');
            return;
          }

          btn.disabled = true;
          try {
            const res = await fetch(saveUrl, {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
              },
              body: JSON.stringify({
                original_slug: activeOriginalSlug || null,
                slug,
                name,
                description: (descInput?.value || '').trim(),
                is_public: publicCheckbox ? publicCheckbox.checked : true,
                items: cleanTreeForExport(tree),
              }),
            });
            const data = await res.json();
            if (!res.ok || !data?.ok) {
              toast('error', data?.message || 'Gagal menyimpan menu.');
              return;
            }

            const saved = data.menu;
            const idx = allMenus.findIndex((m) => m.slug === activeOriginalSlug || m.slug === saved.slug);
            if (idx >= 0) allMenus[idx] = saved;
            else allMenus.push(saved);

            activeOriginalSlug = saved.slug;
            slugManuallyEdited = true;
            refreshSwitcherOptions(saved.slug);
            loadMenuIntoForm(saved);
            toast('success', data.message || 'Menu tersimpan.');
          } catch {
            toast('error', 'Terjadi kesalahan saat menyimpan menu.');
          } finally {
            btn.disabled = false;
          }
        });
      });

      // Delete Menu (SweetAlert2 confirm)
      deleteMenuBtn?.addEventListener('click', async () => {
        if (!activeOriginalSlug || !window.Swal) return;
        const confirmRes = await window.Swal.fire({
          ...swalTheme,
          title: 'Hapus Menu Ini?',
          text: `Menu "${nameInput?.value || activeOriginalSlug}" akan dihapus beserta endpoint JSON publiknya.`,
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Ya, Hapus',
          cancelButtonText: 'Batal',
        });
        if (!confirmRes.isConfirmed) return;

        const res = await fetch(`${deleteBaseUrl}/${encodeURIComponent(activeOriginalSlug)}`, {
          method: 'DELETE',
          headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        const data = await res.json();
        if (!res.ok || !data?.ok) {
          toast('error', data?.message || 'Gagal menghapus menu.');
          return;
        }

        allMenus = allMenus.filter((m) => m.slug !== activeOriginalSlug);
        refreshSwitcherOptions(allMenus[0]?.slug || '');
        if (allMenus[0]) loadMenuIntoForm(allMenus[0]);
        else document.getElementById('mb-new-menu-btn')?.click();
        toast('success', data.message || 'Menu dihapus.');
      });

      renderTree();
    })();
  </script>
@endsection
