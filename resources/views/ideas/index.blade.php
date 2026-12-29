@extends('layouts.app')

@section('title', 'Ide Konten — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Ide</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.4px;color:var(--foreground);">Ide</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Catat ide konten &amp; jadikan post</p>
    </div>
    <button type="button" class="btn-primary js-open-new-idea" style="height:32px;padding:0 12px;font-size:12px;">+ Catat ide</button>
  </header>
@endsection

@section('content')
  <style>
    .ideas-board-scroll {
      display: flex;
      align-items: flex-start;
      gap: 14px;
      overflow-x: auto;
      padding-bottom: 18px;
      min-height: 360px;
    }
    .idea-col {
      flex: 0 0 280px;
      width: 280px;
      background: var(--surface, #ffffff);
      border: 1px solid var(--border-subtle, #eef2f6);
      border-radius: 14px;
      padding: 12px;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
      display: flex;
      flex-direction: column;
      gap: 10px;
      transition: border-color 140ms ease, background-color 140ms ease;
    }
    .idea-col.is-drag-over {
      border-color: #16a34a;
      background: #f8fffb;
    }
    .idea-col-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      padding: 2px 4px;
    }
    .idea-col-title-wrap {
      display: flex;
      align-items: center;
      gap: 8px;
      min-width: 0;
    }
    .idea-col-title {
      font-size: 13.5px;
      font-weight: 700;
      color: var(--heading, #0f172a);
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .idea-col-count {
      font-size: 12px;
      font-weight: 600;
      color: var(--muted-text, #64748b);
    }
    .idea-col-actions {
      display: flex;
      align-items: center;
      gap: 2px;
      position: relative;
      flex-shrink: 0;
    }
    .idea-icon-btn {
      width: 26px;
      height: 26px;
      border: none;
      background: transparent;
      border-radius: 7px;
      color: var(--muted-text, #64748b);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
    }
    .idea-icon-btn:hover {
      background: var(--surface-subtle, #f1f5f9);
      color: var(--heading, #0f172a);
    }
    .idea-cards-list {
      display: flex;
      flex-direction: column;
      gap: 8px;
      min-height: 44px;
    }
    .idea-empty-slot {
      border: 1px dashed var(--border, #e2e8f0);
      border-radius: 10px;
      padding: 18px 12px;
      text-align: center;
      font-size: 12px;
      color: var(--muted-text, #94a3b8);
      background: #fafbfc;
    }
    .idea-card {
      position: relative;
      background: #ffffff;
      border: 1px solid var(--border, #e2e8f0);
      border-radius: 10px;
      padding: 11px 34px 11px 12px;
      cursor: pointer;
      transition: border-color 140ms ease, box-shadow 140ms ease;
    }
    .idea-card:hover {
      border-color: #cbd5e1;
      box-shadow: 0 3px 10px rgba(15, 23, 42, 0.05);
    }
    .idea-card.is-dragging {
      opacity: 0.55;
    }
    .idea-card-text {
      font-size: 13px;
      line-height: 1.45;
      color: var(--heading, #0f172a);
      white-space: pre-line;
      word-break: break-word;
      display: -webkit-box;
      -webkit-line-clamp: 4;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }
    .idea-card-thumbs {
      display: flex;
      align-items: center;
      gap: 5px;
      margin-top: 8px;
      flex-wrap: wrap;
    }
    .idea-card-thumb {
      width: 34px;
      height: 34px;
      border-radius: 7px;
      object-fit: cover;
      border: 1px solid var(--border-subtle, #e2e8f0);
      background: #f1f5f9;
    }
    .idea-card-more {
      position: absolute;
      top: 7px;
      right: 6px;
      width: 24px;
      height: 24px;
      border: none;
      border-radius: 7px;
      background: transparent;
      color: var(--muted-text, #64748b);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
    }
    .idea-card:hover .idea-card-more,
    .idea-card-more[aria-expanded="true"] {
      background: var(--surface-subtle, #f1f5f9);
      color: var(--heading, #0f172a);
    }
    .idea-add-col-btn {
      flex: 0 0 auto;
      height: 38px;
      padding: 0 14px;
      border-radius: 10px;
      border: 1px dashed var(--border, #cbd5e1);
      background: #ffffff;
      color: var(--muted-text, #64748b);
      font-size: 13px;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
    }
    .idea-add-col-btn:hover {
      border-color: #94a3b8;
      color: var(--heading, #0f172a);
      background: var(--surface-subtle, #f8fafc);
    }

    /* Card & Column Floating Popover Menu matching Reference Screenshot 2 */
    .idea-floating-menu {
      position: fixed;
      z-index: 120;
      min-width: 175px;
      background: #ffffff;
      border: 1px solid var(--border, #e2e8f0);
      border-radius: 12px;
      box-shadow: 0 14px 36px rgba(15, 23, 42, 0.14);
      padding: 6px;
      display: none;
    }
    .idea-floating-menu.is-open {
      display: block;
    }
    .idea-menu-item {
      width: 100%;
      border: none;
      background: transparent;
      border-radius: 8px;
      padding: 8px 10px;
      font-size: 13px;
      font-weight: 500;
      color: var(--heading, #0f172a);
      display: flex;
      align-items: center;
      gap: 8px;
      text-align: left;
      cursor: pointer;
    }
    .idea-menu-item:hover:not(:disabled) {
      background: var(--surface-subtle, #f1f5f9);
    }
    .idea-menu-item:disabled {
      opacity: 0.4;
      cursor: not-allowed;
    }
    .idea-menu-item.is-danger {
      color: #dc2626;
    }
    .idea-menu-divider {
      height: 1px;
      background: var(--border-subtle, #f1f5f9);
      margin: 4px 2px;
    }
    .idea-menu-label {
      font-size: 11px;
      font-weight: 600;
      color: var(--muted-text, #94a3b8);
      padding: 4px 10px 2px;
    }

    /* Modal Media Attachment Tile matching Reference Screenshots 3 & 4 */
    .idea-media-row {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }
    .idea-media-tile {
      position: relative;
      width: 68px;
      height: 68px;
      border-radius: 10px;
      border: 1px solid var(--border, #e2e8f0);
      overflow: hidden;
      background: #f8fafc;
      flex-shrink: 0;
    }
    .idea-media-tile img,
    .idea-media-tile video {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .idea-media-rm {
      position: absolute;
      top: 4px;
      right: 4px;
      width: 20px;
      height: 20px;
      border-radius: 999px;
      border: none;
      background: rgba(15, 23, 42, 0.78);
      color: #ffffff;
      font-size: 12px;
      line-height: 1;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
    }
    .idea-media-add-tile {
      width: 68px;
      height: 68px;
      border-radius: 10px;
      border: 1px dashed var(--border, #cbd5e1);
      background: #ffffff;
      color: var(--muted-text, #64748b);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 4px;
      font-size: 11.5px;
      font-weight: 600;
      cursor: pointer;
      position: relative;
    }
    .idea-media-add-tile:hover {
      border-color: #16a34a;
      color: #15803d;
      background: #f8fffb;
    }
    .idea-textarea {
      width: 100%;
      min-height: 132px;
      padding: 12px 14px;
      border: 1.5px solid #00795E;
      border-radius: 10px;
      font-family: inherit;
      font-size: 13.5px;
      line-height: 1.55;
      color: var(--heading, #0f172a);
      resize: vertical;
      outline: none;
      box-sizing: border-box;
    }
    .idea-textarea:focus {
      box-shadow: 0 0 0 3px rgba(0, 121, 94, 0.12);
    }
  </style>

  <!-- Page Header matching Screenshot 1 -->
  <div class="section-header-bar" style="margin-bottom:16px;">
    <div>
      <h1 class="section-title" style="font-size:21px;margin:0;">Ide</h1>
      <p class="section-sub" style="margin:3px 0 0;">Catat ide konten, atur per kolom, lalu jadikan post saat siap.</p>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <button type="button" class="btn-secondary" id="btn-open-canvas-api-modal" style="height:36px;padding:0 13px;font-size:12.5px;display:inline-flex;align-items:center;gap:6px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z"/></svg>
        <span>Integrasi Gemini Canvas</span>
      </button>
      <button type="button" class="btn-primary js-open-new-idea" id="btn-new-idea-top" style="background:#00795E;border-color:#00795E;height:36px;padding:0 15px;font-size:13px;">
        <span>+ Catat ide</span>
      </button>
    </div>
  </div>

  <!-- Kanban Board -->
  <div class="ideas-board-scroll" id="ideas-board"></div>

  <!-- Floating Card / Column Context Menu -->
  <div class="idea-floating-menu" id="idea-floating-menu" role="menu"></div>

  <!-- Modal Static: Ide Baru / Edit Ide (Matching Screenshots 3 & 4) -->
  <div class="modal-backdrop" id="idea-editor-modal" role="dialog" aria-modal="true" aria-labelledby="idea-modal-title" data-backdrop="static">
    <div class="modal-card" style="max-width:520px;width:100%;">
      <div class="modal-head" style="padding:16px 20px;">
        <h3 id="idea-modal-title" style="margin:0;font-size:16px;font-weight:700;">Ide baru</h3>
        <button type="button" class="btn-icon" style="width:28px;height:28px;" id="btn-close-idea-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <form id="idea-editor-form">
        <div class="modal-body" style="padding:16px 20px;gap:12px;">
          <input type="hidden" id="idea-edit-id" value="" />
          <input type="hidden" id="idea-edit-column-id" value="" />
          <input type="file" id="idea-media-file-input" accept="image/*,video/*" multiple hidden />

          <div>
            <textarea
              id="idea-content-input"
              class="idea-textarea"
              maxlength="5000"
              placeholder="Tulis idemu: topik, poin-poin, atau draf caption"
              required
            ></textarea>
          </div>

          <div class="idea-media-row" id="idea-media-row"></div>
          <div id="idea-media-upload-status" style="font-size:11.5px;color:var(--muted-text);display:none;"></div>

          <div id="idea-helper-row" style="font-size:12px;color:var(--muted-text);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
            <span id="idea-helper-hint">Kalau sudah siap diposting, pindahkan ke kolom Siap.</span>
            <select id="idea-modal-col-select" class="field-control" style="width:auto;height:28px;font-size:11.5px;padding:0 8px;"></select>
          </div>

          <div id="idea-modal-error" style="display:none;padding:8px 10px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:12px;"></div>
        </div>

        <div class="modal-foot" style="padding:12px 20px;justify-content:space-between;border-top:1px solid var(--border-subtle);">
          <div>
            <button type="button" id="btn-delete-idea" style="display:none;border:none;background:transparent;color:#dc2626;font-size:13px;font-weight:600;cursor:pointer;padding:6px 4px;">Hapus</button>
          </div>
          <div style="display:flex;align-items:center;gap:8px;">
            <button type="submit" class="btn-secondary" id="btn-save-idea">Simpan</button>
            <button type="button" class="btn-primary" id="btn-convert-idea-post" style="display:none;background:#00795E;border-color:#00795E;gap:6px;">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
              <span>Jadikan post</span>
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- Media Source Choice Popover -->
  <div class="idea-floating-menu" id="idea-media-source-menu" role="menu">
    <button type="button" class="idea-menu-item" id="btn-idea-media-upload">Upload Foto / Video</button>
    <button type="button" class="idea-menu-item" id="btn-idea-media-gallery">Pilih dari Galeri</button>
  </div>

  <!-- Modal Static: Integrasi Gemini Canvas & Token API -->
  <div class="modal-backdrop" id="idea-canvas-modal" role="dialog" aria-modal="true" aria-labelledby="idea-canvas-modal-title" data-backdrop="static">
    <div class="modal-card" style="max-width:680px;width:100%;">
      <div class="modal-head">
        <div>
          <h3 id="idea-canvas-modal-title" style="margin:0;">Integrasi Gemini Canvas &rarr; Ide TEBAR</h3>
          <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Simpan gambar &amp; caption hasil Gemini Canvas langsung ke papan Kanban Ide.</p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-canvas-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <div class="modal-body" style="gap:14px;max-height:74vh;overflow-y:auto;">
        <!-- 1. Endpoints -->
        <div style="padding:12px 14px;border-radius:10px;background:var(--surface-blue-tint,#eff6ff);border:1px solid var(--border-blue-tint,#bfdbfe);display:flex;flex-direction:column;gap:8px;">
          <div style="font-size:12.5px;font-weight:700;color:var(--heading);">1. Endpoint API (Bebas CSRF &amp; CORS Aktif)</div>
          <div style="display:flex;gap:6px;align-items:center;">
            <span class="badge-type" style="width:52px;justify-content:center;">POST</span>
            <input type="text" id="canvas-api-store-url" class="field-control font-mono" readonly value="{{ route('api.ext.ideas.store') }}" style="flex:1;height:34px;font-size:11.5px;background:#fff;" />
            <button type="button" class="btn-secondary js-copy-field" data-copy-target="canvas-api-store-url" style="height:34px;padding:0 11px;font-size:12px;">Salin</button>
          </div>
          <div style="display:flex;gap:6px;align-items:center;">
            <span class="badge-type" style="width:52px;justify-content:center;">GET</span>
            <input type="text" id="canvas-api-ctx-url" class="field-control font-mono" readonly value="{{ route('api.ext.ideas.context') }}" style="flex:1;height:34px;font-size:11.5px;background:#fff;" />
            <button type="button" class="btn-secondary js-copy-field" data-copy-target="canvas-api-ctx-url" style="height:34px;padding:0 11px;font-size:12px;">Salin</button>
          </div>
        </div>

        <!-- 2. Bearer Token Generator -->
        <div style="padding:12px 14px;border-radius:10px;background:var(--surface-subtle,#f8fafc);border:1px solid var(--border,#e2e8f0);display:flex;flex-direction:column;gap:10px;">
          <div>
            <div style="font-size:12.5px;font-weight:700;color:var(--heading);">2. Token Integrasi (Header <code>Authorization: Bearer &lt;TOKEN&gt;</code>)</div>
            <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">Buat token baru untuk ditempel di halaman Gemini Canvas Anda (bisa dicabut kapan saja).</div>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <input type="text" id="idea-canvas-token-name" class="field-control" placeholder="cth: Gemini Canvas Poster" style="flex:1;min-width:200px;height:36px;" />
            <button type="button" class="btn-primary" id="btn-create-canvas-token" style="height:36px;padding:0 14px;font-size:12.5px;background:#00795E;border-color:#00795E;">+ Buat Token Baru</button>
          </div>
          <div id="idea-canvas-tokens-list" style="display:flex;flex-direction:column;gap:6px;max-height:145px;overflow-y:auto;">
            <div style="font-size:12px;color:var(--muted-text);">Memuat daftar token...</div>
          </div>
        </div>

        <!-- 3. Prompt & Code Snippets -->
        <div style="border:1px solid var(--border,#e2e8f0);border-radius:10px;overflow:hidden;">
          <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 12px;background:#f8fafc;border-bottom:1px solid var(--border,#e2e8f0);gap:8px;flex-wrap:wrap;">
            <div style="display:flex;gap:6px;">
              <button type="button" class="ig-auth-tab is-active" data-canvas-doc-tab="prompt">Prompt untuk Gemini</button>
              <button type="button" class="ig-auth-tab" data-canvas-doc-tab="code">Kode Fetch JS</button>
              <button type="button" class="ig-auth-tab" data-canvas-doc-tab="payload">Spesifikasi Payload</button>
            </div>
            <button type="button" class="btn-secondary" id="btn-copy-canvas-doc" style="height:28px;padding:0 10px;font-size:11.5px;">Salin Isi Tab</button>
          </div>
          <div style="padding:10px 12px;background:#fff;">
            <textarea id="canvas-doc-textarea" readonly class="field-control font-mono" style="width:100%;height:175px;padding:9px 11px;font-size:11.5px;line-height:1.5;resize:vertical;"></textarea>
          </div>
        </div>
      </div>

      <div class="modal-foot" style="justify-content:space-between;">
        <span style="font-size:11.5px;color:var(--muted-text);">Dokumentasi lengkap juga tersimpan di file <code>GEMINI_CANVAS_API.md</code>.</span>
        <button type="button" class="btn-secondary" id="btn-cancel-canvas-modal">Tutup</button>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const colsStoreUrl = @json(route('api.ideas.columns.store'));
      const colsBaseUrl = @json(url('/api/ideas/columns'));
      const ideasStoreUrl = @json(route('api.ideas.store'));
      const ideasBaseUrl = @json(url('/api/ideas'));
      const uploadUrl = @json(route('api.media.upload'));
      const swalClass = {
        popup: 'tebar-swal-popup',
        title: 'tebar-swal-title',
        htmlContainer: 'tebar-swal-html',
        actions: 'tebar-swal-actions',
        confirmButton: 'btn-primary',
        cancelButton: 'btn-secondary',
      };

      let board = @json($board);
      const boardEl = document.getElementById('ideas-board');
      const floatMenu = document.getElementById('idea-floating-menu');
      const mediaSourceMenu = document.getElementById('idea-media-source-menu');

      const editorModal = document.getElementById('idea-editor-modal');
      const editorModalCard = editorModal?.querySelector('.modal-card');
      const editorForm = document.getElementById('idea-editor-form');
      const titleEl = document.getElementById('idea-modal-title');
      const idInput = document.getElementById('idea-edit-id');
      const colInput = document.getElementById('idea-edit-column-id');
      const colSelectEl = document.getElementById('idea-modal-col-select');
      const contentInput = document.getElementById('idea-content-input');
      const mediaRowEl = document.getElementById('idea-media-row');
      const mediaUploadStatus = document.getElementById('idea-media-upload-status');
      const fileInput = document.getElementById('idea-media-file-input');
      const helperHint = document.getElementById('idea-helper-hint');
      const errorBox = document.getElementById('idea-modal-error');
      const deleteBtn = document.getElementById('btn-delete-idea');
      const saveBtn = document.getElementById('btn-save-idea');
      const convertBtn = document.getElementById('btn-convert-idea-post');

      let modalMedia = []; // [{ media_asset_id, name, kind, preview_url }]
      let dragState = null;

      function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      function closeMenus() {
        floatMenu?.classList.remove('is-open');
        mediaSourceMenu?.classList.remove('is-open');
      }

      function showError(msg) {
        if (!errorBox) return;
        errorBox.style.display = msg ? 'block' : 'none';
        errorBox.textContent = msg || '';
      }

      function findIdeaById(id) {
        for (const col of board) {
          const found = (col.ideas || []).find((i) => Number(i.id) === Number(id));
          if (found) return { col, idea: found };
        }
        return null;
      }

      function renderBoard() {
        if (!boardEl) return;

        const colsHtml = board.map((col) => {
          const ideas = col.ideas || [];
          const cardsHtml = ideas.length === 0
            ? '<div class="idea-empty-slot">Belum ada ide</div>'
            : ideas.map((idea) => {
                const thumbs = (idea.media || []).slice(0, 4).map((m) =>
                  `<img class="idea-card-thumb" src="${esc(m.preview_url)}" alt="" loading="lazy" />`
                ).join('');
                return `
                  <div class="idea-card" draggable="true" data-idea-id="${idea.id}" data-col-id="${col.id}">
                    <button type="button" class="idea-card-more js-card-menu" data-idea-id="${idea.id}" data-col-id="${col.id}" title="Menu kartu" aria-label="Menu kartu">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                    </button>
                    <div class="idea-card-text">${esc(idea.content)}</div>
                    ${thumbs ? `<div class="idea-card-thumbs">${thumbs}</div>` : ''}
                  </div>
                `;
              }).join('');

          return `
            <div class="idea-col" data-col-id="${col.id}">
              <div class="idea-col-head">
                <div class="idea-col-title-wrap">
                  <span class="idea-col-title">${esc(col.name)}</span>
                  <span class="idea-col-count">${ideas.length}</span>
                </div>
                <div class="idea-col-actions">
                  <button type="button" class="idea-icon-btn js-col-add" data-col-id="${col.id}" title="Catat ide ke kolom ini" aria-label="Tambah ide">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                  </button>
                  <button type="button" class="idea-icon-btn js-col-menu" data-col-id="${col.id}" title="Opsi kolom" aria-label="Opsi kolom">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                  </button>
                </div>
              </div>
              <div class="idea-cards-list">${cardsHtml}</div>
            </div>
          `;
        }).join('');

        boardEl.innerHTML = colsHtml + `
          <button type="button" class="idea-add-col-btn" id="btn-add-idea-column">
            <span>+ Kolom</span>
          </button>
        `;

        bindBoardEvents();
      }

      function bindBoardEvents() {
        document.getElementById('btn-add-idea-column')?.addEventListener('click', addColumnPrompt);

        boardEl.querySelectorAll('.js-col-add').forEach((btn) => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            openIdeaModal(null, Number(btn.dataset.colId));
          });
        });

        boardEl.querySelectorAll('.js-col-menu').forEach((btn) => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            openColumnMenu(btn, Number(btn.dataset.colId));
          });
        });

        boardEl.querySelectorAll('.js-card-menu').forEach((btn) => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            openCardMenu(btn, Number(btn.dataset.ideaId), Number(btn.dataset.colId));
          });
        });

        boardEl.querySelectorAll('.idea-card').forEach((card) => {
          card.addEventListener('click', () => {
            openIdeaModal(Number(card.dataset.ideaId), Number(card.dataset.colId));
          });
          card.addEventListener('dragstart', (e) => {
            dragState = { ideaId: Number(card.dataset.ideaId), fromColId: Number(card.dataset.colId) };
            card.classList.add('is-dragging');
            if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
          });
          card.addEventListener('dragend', () => {
            card.classList.remove('is-dragging');
            boardEl.querySelectorAll('.idea-col').forEach((c) => c.classList.remove('is-drag-over'));
          });
        });

        boardEl.querySelectorAll('.idea-col').forEach((colEl) => {
          colEl.addEventListener('dragover', (e) => {
            if (!dragState) return;
            e.preventDefault();
            colEl.classList.add('is-drag-over');
          });
          colEl.addEventListener('dragleave', () => colEl.classList.remove('is-drag-over'));
          colEl.addEventListener('drop', async (e) => {
            e.preventDefault();
            colEl.classList.remove('is-drag-over');
            if (!dragState) return;
            const targetColId = Number(colEl.dataset.colId);
            const { ideaId, fromColId } = dragState;
            dragState = null;
            if (targetColId === fromColId) return;
            await moveIdeaToColumn(ideaId, targetColId);
          });
        });
      }

      function positionMenu(menu, anchorEl) {
        const rect = anchorEl.getBoundingClientRect();
        menu.classList.add('is-open');
        const mw = menu.offsetWidth || 180;
        const mh = menu.offsetHeight || 160;
        const left = Math.min(window.innerWidth - mw - 12, Math.max(10, rect.right - mw));
        const top = rect.bottom + mh > window.innerHeight - 10
          ? Math.max(10, rect.top - mh - 6)
          : rect.bottom + 6;
        menu.style.left = `${left}px`;
        menu.style.top = `${top}px`;
      }

      function openCardMenu(anchor, ideaId, colId) {
        closeMenus();
        const col = board.find((c) => Number(c.id) === Number(colId));
        if (!col || !floatMenu) return;
        const ideas = col.ideas || [];
        const idx = ideas.findIndex((i) => Number(i.id) === Number(ideaId));
        const canUp = idx > 0;
        const canDown = idx >= 0 && idx < ideas.length - 1;
        const otherCols = board.filter((c) => Number(c.id) !== Number(colId));

        floatMenu.innerHTML = `
          <button type="button" class="idea-menu-item" data-act="up" ${canUp ? '' : 'disabled'}>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"/></svg>
            <span>Naik</span>
          </button>
          <button type="button" class="idea-menu-item" data-act="down" ${canDown ? '' : 'disabled'}>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
            <span>Turun</span>
          </button>
          ${otherCols.length > 0 ? `
            <div class="idea-menu-divider"></div>
            <div class="idea-menu-label">Pindah ke</div>
            ${otherCols.map((oc) => `
              <button type="button" class="idea-menu-item" data-act="move" data-target-col="${oc.id}">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
                <span>${esc(oc.name)}</span>
              </button>
            `).join('')}
          ` : ''}
          <div class="idea-menu-divider"></div>
          <a href="${ideasBaseUrl.replace('/api/ideas', '/posts/create')}?idea=${ideaId}" class="idea-menu-item" style="text-decoration:none;color:#00795E;font-weight:600;">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
            <span>Jadikan post</span>
          </a>
          <button type="button" class="idea-menu-item is-danger" data-act="delete">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
            <span>Hapus</span>
          </button>
        `;

        positionMenu(floatMenu, anchor);

        floatMenu.querySelector('[data-act="up"]')?.addEventListener('click', async () => {
          closeMenus();
          await moveIdeaDirection(ideaId, colId, 'up');
        });
        floatMenu.querySelector('[data-act="down"]')?.addEventListener('click', async () => {
          closeMenus();
          await moveIdeaDirection(ideaId, colId, 'down');
        });
        floatMenu.querySelectorAll('[data-act="move"]').forEach((mBtn) => {
          mBtn.addEventListener('click', async () => {
            closeMenus();
            await moveIdeaToColumn(ideaId, Number(mBtn.dataset.targetCol));
          });
        });
        floatMenu.querySelector('[data-act="delete"]')?.addEventListener('click', async () => {
          closeMenus();
          await deleteIdeaById(ideaId);
        });
      }

      function openColumnMenu(anchor, colId) {
        closeMenus();
        const col = board.find((c) => Number(c.id) === Number(colId));
        if (!col || !floatMenu) return;

        floatMenu.innerHTML = `
          <button type="button" class="idea-menu-item" data-col-act="rename">Ubah Nama Kolom</button>
          ${board.length > 1 ? `
            <div class="idea-menu-divider"></div>
            <button type="button" class="idea-menu-item is-danger" data-col-act="delete">Hapus Kolom</button>
          ` : ''}
        `;
        positionMenu(floatMenu, anchor);

        floatMenu.querySelector('[data-col-act="rename"]')?.addEventListener('click', async () => {
          closeMenus();
          const res = await Swal.fire({
            title: 'Ubah Nama Kolom',
            input: 'text',
            inputValue: col.name,
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: swalClass,
            inputValidator: (v) => (!v || !v.trim()) ? 'Nama kolom tidak boleh kosong.' : null,
          });
          if (!res.isConfirmed || !res.value) return;
          const r = await fetch(`${colsBaseUrl}/${colId}`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ name: res.value.trim() }),
          });
          const d = await r.json().catch(() => ({}));
          if (r.ok && d.ok) {
            col.name = d.column.name;
            renderBoard();
          }
        });

        floatMenu.querySelector('[data-col-act="delete"]')?.addEventListener('click', async () => {
          closeMenus();
          const c = await Swal.fire({
            icon: 'warning',
            title: `Hapus kolom "${col.name}"?`,
            text: 'Ide di dalam kolom ini akan dipindahkan ke kolom pertama.',
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (!c.isConfirmed) return;
          const r = await fetch(`${colsBaseUrl}/${colId}`, {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          });
          if (r.ok) window.location.reload();
        });
      }

      async function addColumnPrompt() {
        const res = await Swal.fire({
          title: 'Tambah Kolom Baru',
          input: 'text',
          inputPlaceholder: 'cth: Review, Terjadwal, Reels...',
          showCancelButton: true,
          confirmButtonText: 'Tambah Kolom',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
          inputValidator: (v) => (!v || !v.trim()) ? 'Nama kolom wajib diisi.' : null,
        });
        if (!res.isConfirmed || !res.value) return;
        const r = await fetch(colsStoreUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ name: res.value.trim() }),
        });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok && d.column) {
          board.push(d.column);
          renderBoard();
        }
      }

      async function moveIdeaDirection(ideaId, colId, dir) {
        const col = board.find((c) => Number(c.id) === Number(colId));
        if (!col) return;
        const idx = col.ideas.findIndex((i) => Number(i.id) === Number(ideaId));
        const swap = dir === 'up' ? idx - 1 : idx + 1;
        if (idx < 0 || swap < 0 || swap >= col.ideas.length) return;
        const [item] = col.ideas.splice(idx, 1);
        col.ideas.splice(swap, 0, item);
        renderBoard();

        await fetch(`${ideasBaseUrl}/${ideaId}/move`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ direction: dir }),
        });
      }

      async function moveIdeaToColumn(ideaId, targetColId) {
        const found = findIdeaById(ideaId);
        const destCol = board.find((c) => Number(c.id) === Number(targetColId));
        if (!found || !destCol) return;

        found.col.ideas = found.col.ideas.filter((i) => Number(i.id) !== Number(ideaId));
        found.idea.column_id = targetColId;
        destCol.ideas.push(found.idea);
        renderBoard();

        await fetch(`${ideasBaseUrl}/${ideaId}/move`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ target_column_id: targetColId }),
        });
      }

      async function deleteIdeaById(ideaId) {
        const c = await Swal.fire({
          icon: 'warning',
          title: 'Hapus Ide Ini?',
          text: 'Catatan ide akan dihapus permanen.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Hapus',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!c.isConfirmed) return;

        const r = await fetch(`${ideasBaseUrl}/${ideaId}`, {
          method: 'DELETE',
          headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        if (r.ok) {
          board.forEach((col) => {
            col.ideas = (col.ideas || []).filter((i) => Number(i.id) !== Number(ideaId));
          });
          renderBoard();
        }
      }

      function renderModalMedia() {
        if (!mediaRowEl) return;
        const tiles = modalMedia.map((m, idx) => `
          <div class="idea-media-tile">
            <img src="${esc(m.preview_url)}" alt="${esc(m.name)}" />
            <button type="button" class="idea-media-rm js-rm-idea-media" data-midx="${idx}" aria-label="Hapus media">&times;</button>
          </div>
        `).join('');

        mediaRowEl.innerHTML = tiles + `
          <button type="button" class="idea-media-add-tile" id="btn-idea-open-media-menu">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            <span>Media</span>
          </button>
        `;

        mediaRowEl.querySelectorAll('.js-rm-idea-media').forEach((btn) => {
          btn.addEventListener('click', () => {
            modalMedia.splice(Number(btn.dataset.midx), 1);
            renderModalMedia();
          });
        });

        document.getElementById('btn-idea-open-media-menu')?.addEventListener('click', (e) => {
          e.stopPropagation();
          if (!mediaSourceMenu) return;
          if (mediaSourceMenu.classList.contains('is-open')) {
            mediaSourceMenu.classList.remove('is-open');
          } else {
            positionMenu(mediaSourceMenu, e.currentTarget);
          }
        });
      }

      function openIdeaModal(ideaId = null, defaultColId = null) {
        closeMenus();
        showError('');

        if (colSelectEl) {
          colSelectEl.innerHTML = board.map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
        }

        if (ideaId) {
          const found = findIdeaById(ideaId);
          if (!found) return;
          if (titleEl) titleEl.textContent = 'Ide';
          if (idInput) idInput.value = String(found.idea.id);
          if (colInput) colInput.value = String(found.col.id);
          if (colSelectEl) colSelectEl.value = String(found.col.id);
          if (contentInput) contentInput.value = found.idea.content || '';
          modalMedia = Array.isArray(found.idea.media) ? found.idea.media.map((m) => ({ ...m })) : [];
          if (deleteBtn) deleteBtn.style.display = 'inline-block';
          if (convertBtn) convertBtn.style.display = 'inline-flex';
          if (helperHint) helperHint.textContent = found.col.is_ready_column ? 'Siap dijadikan post.' : 'Kalau sudah siap diposting, pindahkan ke kolom Siap.';
        } else {
          const targetColId = defaultColId || board[0]?.id || '';
          if (titleEl) titleEl.textContent = 'Ide baru';
          if (idInput) idInput.value = '';
          if (colInput) colInput.value = String(targetColId);
          if (colSelectEl) colSelectEl.value = String(targetColId);
          if (contentInput) contentInput.value = '';
          modalMedia = [];
          if (deleteBtn) deleteBtn.style.display = 'none';
          if (convertBtn) convertBtn.style.display = 'none';
          if (helperHint) helperHint.textContent = 'Kalau sudah siap diposting, pindahkan ke kolom Siap.';
        }

        renderModalMedia();
        editorModal?.classList.add('open');
        setTimeout(() => contentInput?.focus(), 40);
      }

      function closeIdeaModal() {
        closeMenus();
        editorModal?.classList.remove('open');
      }

      async function persistCurrentIdea() {
        const id = idInput?.value ? Number(idInput.value) : null;
        const content = (contentInput?.value || '').trim();
        const columnId = colSelectEl?.value ? Number(colSelectEl.value) : Number(colInput?.value || board[0]?.id || 0);
        if (!content) {
          throw new Error('Tuliskan isi ide konten terlebih dahulu.');
        }

        const payload = {
          column_id: columnId,
          content,
          media_asset_ids: modalMedia.map((m) => Number(m.media_asset_id)).filter((n) => n > 0),
        };

        const url = id ? `${ideasBaseUrl}/${id}` : ideasStoreUrl;
        const method = id ? 'PATCH' : 'POST';

        const r = await fetch(url, {
          method,
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify(payload),
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || !d.ok || !d.idea) {
          throw new Error(d.message || 'Gagal menyimpan ide.');
        }

        if (id) {
          board.forEach((col) => {
            col.ideas = (col.ideas || []).filter((i) => Number(i.id) !== Number(id));
          });
        }
        const destCol = board.find((c) => Number(c.id) === Number(d.idea.column_id)) || board[0];
        if (destCol) destCol.ideas.push(d.idea);

        renderBoard();
        return d.idea;
      }

      editorForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        showError('');
        if (saveBtn) {
          saveBtn.disabled = true;
          saveBtn.textContent = 'Menyimpan...';
        }
        try {
          await persistCurrentIdea();
          closeIdeaModal();
        } catch (err) {
          showError(err.message || 'Gagal menyimpan ide.');
        } finally {
          if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.textContent = 'Simpan';
          }
        }
      });

      convertBtn?.addEventListener('click', async () => {
        showError('');
        convertBtn.disabled = true;
        try {
          const saved = await persistCurrentIdea();
          window.location.href = saved.create_post_url || `${ideasBaseUrl.replace('/api/ideas', '/posts/create')}?idea=${saved.id}`;
        } catch (err) {
          showError(err.message || 'Gagal memproses ide.');
          convertBtn.disabled = false;
        }
      });

      deleteBtn?.addEventListener('click', async () => {
        const id = Number(idInput?.value || 0);
        if (!id) return;
        closeIdeaModal();
        await deleteIdeaById(id);
      });

      document.getElementById('btn-idea-media-upload')?.addEventListener('click', () => {
        closeMenus();
        fileInput?.click();
      });

      document.getElementById('btn-idea-media-gallery')?.addEventListener('click', () => {
        closeMenus();
        if (!window.TebarGalleryPicker) {
          fileInput?.click();
          return;
        }
        window.TebarGalleryPicker.open({
          mode: 'multiple',
          defaultUsage: 'all',
          inUseIds: modalMedia.map((m) => Number(m.media_asset_id)),
          title: 'Pilih Media untuk Ide',
          subtitle: 'Pilih foto atau video dari galeri untuk dilampirkan ke ide ini',
          onConfirm: (assets) => {
            assets.forEach((a) => {
              if (!modalMedia.some((m) => Number(m.media_asset_id) === Number(a.id))) {
                modalMedia.push({
                  media_asset_id: Number(a.id),
                  name: a.display_name,
                  kind: a.is_video ? 'video' : 'image',
                  preview_url: a.preview_url,
                });
              }
            });
            renderModalMedia();
          },
        });
      });

      fileInput?.addEventListener('change', async () => {
        const files = Array.from(fileInput.files || []);
        if (!files.length) return;
        if (mediaUploadStatus) {
          mediaUploadStatus.style.display = 'block';
          mediaUploadStatus.textContent = `Mengunggah ${files.length} media...`;
        }
        showError('');
        for (const f of files) {
          try {
            const fd = new FormData();
            fd.append('file', f);
            fd.append('skip_tebar', '1');
            const r = await fetch(uploadUrl, {
              method: 'POST',
              headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
              body: fd,
            });
            const d = await r.json().catch(() => ({}));
            if (!r.ok || !d.ok || !d.media_asset_id) {
              throw new Error(d?.error?.message || d.message || `Gagal mengunggah ${f.name}`);
            }
            modalMedia.push({
              media_asset_id: Number(d.media_asset_id),
              name: d.name || f.name,
              kind: d.media_kind || 'image',
              preview_url: d.preview_url,
            });
            renderModalMedia();
          } catch (err) {
            showError(err.message || 'Gagal mengunggah media.');
          }
        }
        fileInput.value = '';
        if (mediaUploadStatus) mediaUploadStatus.style.display = 'none';
      });

      document.querySelectorAll('.js-open-new-idea').forEach((b) => {
        b.addEventListener('click', () => openIdeaModal(null, board[0]?.id));
      });
      document.getElementById('btn-close-idea-modal')?.addEventListener('click', closeIdeaModal);
      editorModal?.addEventListener('click', (e) => {
        if (e.target === editorModal && editorModalCard) {
          editorModalCard.classList.remove('dm-static-nudge');
          void editorModalCard.offsetWidth;
          editorModalCard.classList.add('dm-static-nudge');
        }
      });
      document.addEventListener('click', (e) => {
        if (floatMenu?.classList.contains('is-open') && !floatMenu.contains(e.target)) {
          floatMenu.classList.remove('is-open');
        }
        if (mediaSourceMenu?.classList.contains('is-open') && !mediaSourceMenu.contains(e.target)) {
          mediaSourceMenu.classList.remove('is-open');
        }
      });

      renderBoard();

      // Gemini Canvas Integration Modal
      const canvasModal = document.getElementById('idea-canvas-modal');
      const canvasModalCard = canvasModal?.querySelector('.modal-card');
      const tokensIndexUrl = @json(route('api.dm.ext.tokens.index'));
      const tokensStoreUrl = @json(route('api.dm.ext.tokens.store'));
      const tokensDeleteBase = @json(url('/api/dm-automation/extension/tokens'));
      const canvasStoreEndpoint = @json(route('api.ext.ideas.store'));
      const canvasContextEndpoint = @json(route('api.ext.ideas.context'));
      const canvasTokensList = document.getElementById('idea-canvas-tokens-list');
      const canvasTokenInput = document.getElementById('idea-canvas-token-name');
      const createCanvasTokenBtn = document.getElementById('btn-create-canvas-token');
      const docTextarea = document.getElementById('canvas-doc-textarea');

      const DOC_TABS = {
        prompt: `Tambahkan fitur simpan ke TEBAR di halaman Gemini Canvas ini:\n1. Tambahkan input Token API TEBAR (simpan di localStorage) dan tombol "Muat Workspace & Kolom" yang memanggil:\n   GET ${canvasContextEndpoint}\n   Header: Authorization: Bearer <TOKEN>\n2. Tambahkan tombol "Simpan ke Ide TEBAR" di bawah hasil gambar dan caption yang mengirim:\n   POST ${canvasStoreEndpoint}\n   Header: Authorization: Bearer <TOKEN>, Content-Type: application/json\n   Body JSON: { "content": caption, "workspace_id": selectedWorkspaceId, "column_id": selectedColumnId, "images_base64": [canvasDataUrl] }\n3. Tampilkan notifikasi sukses beserta link response.idea.create_post_url.`,
        code: `async function saveToTebarIdeas({ token, caption, imagesBase64 = [], workspaceId = '', columnName = 'Ide' }) {\n  const res = await fetch('${canvasStoreEndpoint}', {\n    method: 'POST',\n    headers: {\n      'Content-Type': 'application/json',\n      'Accept': 'application/json',\n      'Authorization': \`Bearer \${token}\`,\n    },\n    body: JSON.stringify({\n      content: caption,\n      workspace_id: workspaceId || undefined,\n      column_name: columnName,\n      images_base64: imagesBase64,\n    }),\n  });\n  const data = await res.json();\n  if (!res.ok || !data.ok) throw new Error(data.message || 'Gagal menyimpan ide');\n  return data;\n}`,
        payload: `Endpoint: POST ${canvasStoreEndpoint}\nHeader Wajib: Authorization: Bearer <TOKEN> (atau X-Extension-Token)\n\nField Body (JSON atau multipart/form-data):\n- content / caption : string (wajib jika tanpa gambar)\n- workspace_id      : string opsional (default workspace pertama/default user)\n- column_id         : int opsional (ID kolom dari GET /api/ext/ideas/context)\n- column_name       : string opsional ("Ide", "Dikerjakan", "Siap")\n- images_base64     : array Data URI base64 (data:image/png;base64,...) maks 10 gambar\n- images[]          : file upload multipart/form-data maks 10 file\n- image_urls        : array URL gambar publik https://...\n\nResponse 201:\n{ "ok": true, "idea": { "id": 1, "column_name": "Ide", "media_asset_ids": [10], "ideas_url": "...", "create_post_url": "..." } }`,
      };

      function switchCanvasDocTab(tab) {
        document.querySelectorAll('[data-canvas-doc-tab]').forEach((b) => {
          b.classList.toggle('is-active', b.dataset.canvasDocTab === tab);
        });
        if (docTextarea) docTextarea.value = DOC_TABS[tab] || DOC_TABS.prompt;
      }

      async function loadCanvasTokens() {
        if (!canvasTokensList) return;
        try {
          const r = await fetch(tokensIndexUrl, { headers: { Accept: 'application/json' } });
          const d = await r.json().catch(() => ({}));
          const tokens = Array.isArray(d.tokens) ? d.tokens : [];
          if (!tokens.length) {
            canvasTokensList.innerHTML = '<div style="font-size:12px;color:var(--muted-text);">Belum ada token integrasi. Buat 1 token di atas.</div>';
            return;
          }
          canvasTokensList.innerHTML = tokens.map((t) => `
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:7px 10px;border-radius:8px;background:#fff;border:1px solid var(--border-subtle,#e2e8f0);">
              <div style="min-width:0;">
                <div style="font-size:12px;font-weight:700;color:var(--heading);">${esc(t.name)} <code style="font-size:11px;font-weight:500;">${esc(t.token_prefix)}</code></div>
                <div style="font-size:11px;color:var(--muted-text);">Dibuat: ${esc(t.created_wib)} &middot; Terakhir dipakai: ${esc(t.last_used_wib)}</div>
              </div>
              <button type="button" class="btn-secondary js-revoke-canvas-token" data-id="${esc(t.id)}" data-name="${esc(t.name)}" style="height:28px;padding:0 9px;font-size:11px;color:#b91c1c;">Cabut</button>
            </div>
          `).join('');
        } catch {
          canvasTokensList.innerHTML = '<div style="font-size:12px;color:#b91c1c;">Gagal memuat daftar token.</div>';
        }
      }

      document.getElementById('btn-open-canvas-api-modal')?.addEventListener('click', () => {
        switchCanvasDocTab('prompt');
        canvasModal?.classList.add('open');
        loadCanvasTokens();
      });
      document.getElementById('btn-close-canvas-modal')?.addEventListener('click', () => canvasModal?.classList.remove('open'));
      document.getElementById('btn-cancel-canvas-modal')?.addEventListener('click', () => canvasModal?.classList.remove('open'));
      canvasModal?.addEventListener('click', (e) => {
        if (e.target === canvasModal && canvasModalCard) {
          canvasModalCard.classList.remove('dm-static-nudge');
          void canvasModalCard.offsetWidth;
          canvasModalCard.classList.add('dm-static-nudge');
        }
      });

      document.querySelectorAll('[data-canvas-doc-tab]').forEach((b) => {
        b.addEventListener('click', () => switchCanvasDocTab(b.dataset.canvasDocTab || 'prompt'));
      });

      document.querySelectorAll('.js-copy-field').forEach((b) => {
        b.addEventListener('click', async () => {
          const val = document.getElementById(b.dataset.copyTarget)?.value || '';
          if (!val) return;
          await navigator.clipboard?.writeText(val);
          window.TebarApp?.showToast?.('URL endpoint disalin');
        });
      });

      document.getElementById('btn-copy-canvas-doc')?.addEventListener('click', async () => {
        const val = docTextarea?.value || '';
        if (!val) return;
        await navigator.clipboard?.writeText(val);
        window.TebarApp?.showToast?.('Teks disalin ke clipboard');
      });

      createCanvasTokenBtn?.addEventListener('click', async () => {
        const name = (canvasTokenInput?.value || '').trim() || 'Gemini Canvas';
        createCanvasTokenBtn.disabled = true;
        createCanvasTokenBtn.textContent = 'Membuat...';
        try {
          const r = await fetch(tokensStoreUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ name }),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok || !d.token) throw new Error(d.message || 'Gagal membuat token.');
          if (canvasTokenInput) canvasTokenInput.value = '';
          await loadCanvasTokens();
          const box = await Swal.fire({
            icon: 'success',
            title: 'Token Integrasi Siap',
            html: `<div style="text-align:left;font-size:12.5px;color:#475569;margin-bottom:8px;">Salin token ini dan tempelkan ke halaman Gemini Canvas Anda (hanya tampil satu kali):</div><input type="text" readonly value="${esc(d.token)}" onclick="this.select()" style="width:100%;height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px;font-family:'JetBrains Mono',monospace;font-size:12px;background:#f8fafc;" />`,
            confirmButtonText: 'Salin Token & Tutup',
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (box.isConfirmed) navigator.clipboard?.writeText(d.token);
        } catch (err) {
          Swal.fire({ icon: 'error', title: 'Gagal', text: err.message, buttonsStyling: false, customClass: swalClass });
        } finally {
          createCanvasTokenBtn.disabled = false;
          createCanvasTokenBtn.textContent = '+ Buat Token Baru';
        }
      });

      canvasTokensList?.addEventListener('click', async (e) => {
        const btn = e.target.closest('.js-revoke-canvas-token');
        if (!btn) return;
        const c = await Swal.fire({
          icon: 'warning',
          title: 'Cabut Token Integrasi?',
          text: `Token "${btn.dataset.name}" tidak lagi bisa menyimpan ide dari Gemini Canvas.`,
          showCancelButton: true,
          confirmButtonText: 'Ya, Cabut',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!c.isConfirmed) return;
        const r = await fetch(`${tokensDeleteBase}/${btn.dataset.id}`, {
          method: 'DELETE',
          headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        if (r.ok) await loadCanvasTokens();
      });
    })();
  </script>
@endsection
