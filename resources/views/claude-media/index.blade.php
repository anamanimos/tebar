@extends('layouts.admin')

@section('title', 'Claude MCP Media — Administrator TEBAR')

@section('breadcrumb')
  <a href="{{ route('admin.sso') }}">Administrator</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Claude MCP</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.4px;color:var(--foreground);">Claude MCP</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Terima gambar dari chat Claude &amp; ChatGPT</p>
    </div>
    <button type="button" class="btn-secondary js-mcp-refresh" style="height:32px;padding:0 12px;font-size:12px;">Muat Ulang</button>
  </header>
@endsection

@section('content')
  @php
    $isAdmin = auth()->user()?->isAdmin() ?? false;
    $initialItems = collect($assets ?? [])->map(function ($a) {
        $bytes = (int) ($a->file_size ?? 0);
        $sizeLabel = $bytes >= 1048576
            ? number_format($bytes / 1048576, 1).' MB'
            : max(1, (int) round($bytes / 1024)).' KB';
        return [
            'id' => (int) $a->id,
            'name' => (string) ($a->renamed_name ?: ($a->original_name ?: $a->stored_file)),
            'mime_type' => (string) ($a->mime_type ?: 'image/png'),
            'width' => $a->width,
            'height' => $a->height,
            'size_label' => $sizeLabel,
            'preview_url' => route('gallery.preview', $a),
            'create_post_url' => route('posts.create', ['media_asset_id' => $a->id]),
            'created_wib' => $a->created_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
        ];
    })->values()->all();
  @endphp

  <style>
    .mcp-page-stack {
      display: flex;
      flex-direction: column;
      gap: 18px;
    }
    .mcp-connector-card {
      background: var(--surface, #ffffff);
      border: 1px solid var(--border-subtle, #eef2f6);
      border-radius: 16px;
      padding: 18px 20px;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
      display: grid;
      grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
      gap: 20px;
    }
    @media (max-width: 900px) {
      .mcp-connector-card {
        grid-template-columns: 1fr;
      }
    }
    .mcp-url-row {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-top: 10px;
      flex-wrap: wrap;
    }
    .mcp-url-input {
      flex: 1 1 260px;
      min-width: 0;
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
      font-size: 12.5px;
      background: #f8fafc;
    }
    .mcp-steps {
      margin: 0;
      padding-left: 18px;
      font-size: 12.5px;
      line-height: 1.65;
      color: var(--muted-text, #64748b);
    }
    .mcp-steps code {
      background: #f1f5f9;
      color: #0f172a;
      padding: 1px 6px;
      border-radius: 5px;
      font-size: 11.5px;
    }
    .mcp-badge-ok {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 600;
      background: #ecfdf5;
      color: #15803d;
      border: 1px solid #bbf7d0;
    }
    .mcp-badge-source {
      display: inline-flex;
      align-items: center;
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 600;
      background: #f1f5f9;
      color: #475569;
    }
    .mcp-toolbar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
    }
    .mcp-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
      gap: 16px;
    }
    .mcp-card {
      background: var(--surface, #ffffff);
      border: 1px solid var(--border-subtle, #eef2f6);
      border-radius: 14px;
      overflow: hidden;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
      display: flex;
      flex-direction: column;
      transition: transform 140ms ease, box-shadow 140ms ease;
    }
    .mcp-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 20px rgba(15, 23, 42, 0.07);
    }
    .mcp-thumb-btn {
      position: relative;
      display: block;
      width: 100%;
      aspect-ratio: 4 / 3;
      padding: 0;
      border: 0;
      background: #f8fafc;
      cursor: zoom-in;
      overflow: hidden;
    }
    .mcp-thumb-btn img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .mcp-card-body {
      padding: 12px 14px;
      display: flex;
      flex-direction: column;
      gap: 8px;
      flex: 1;
    }
    .mcp-card-name {
      font-size: 13px;
      font-weight: 600;
      color: var(--foreground, #0f172a);
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .mcp-card-meta {
      font-size: 11.5px;
      color: var(--muted-text, #64748b);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .mcp-card-actions {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 6px;
      margin-top: auto;
      padding-top: 6px;
    }
    .mcp-card-actions a,
    .mcp-card-actions button {
      height: 32px;
      font-size: 12px;
      padding: 0 8px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 4px;
      text-decoration: none;
      border-radius: 8px;
    }
    .mcp-empty {
      background: var(--surface, #ffffff);
      border: 1px dashed #cbd5e1;
      border-radius: 16px;
      padding: 44px 20px;
      text-align: center;
      color: var(--muted-text, #64748b);
    }
    .mcp-auto-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      height: 36px;
      padding: 0 12px;
      border-radius: 10px;
      border: 1px solid var(--border-subtle, #e2e8f0);
      background: #ffffff;
      font-size: 12.5px;
      font-weight: 500;
      color: var(--foreground, #0f172a);
      cursor: pointer;
    }
    .mcp-auto-pill.is-on {
      border-color: #86efac;
      background: #f0fdf4;
      color: #15803d;
    }
    .mcp-auto-dot {
      width: 8px;
      height: 8px;
      border-radius: 999px;
      background: #94a3b8;
    }
    .mcp-auto-pill.is-on .mcp-auto-dot {
      background: #16a34a;
    }
    .mcp-modal-backdrop {
      position: fixed;
      inset: 0;
      z-index: 60;
      background: rgba(15, 23, 42, 0.65);
      display: none;
      align-items: center;
      justify-content: center;
      padding: 18px;
    }
    .mcp-modal-backdrop.is-open {
      display: flex;
    }
    .mcp-modal-panel {
      background: #ffffff;
      border-radius: 16px;
      width: 100%;
      max-width: 480px;
      padding: 20px;
      box-shadow: 0 24px 48px rgba(15, 23, 42, 0.2);
    }
    .mcp-lightbox-panel {
      max-width: 880px;
      width: auto;
      padding: 12px;
      background: #0f172a;
      color: #f8fafc;
    }
    .mcp-lightbox-panel img {
      max-width: 86vw;
      max-height: 76vh;
      border-radius: 10px;
      display: block;
    }
  </style>

  <div class="mcp-page-stack">
    <div class="section-header-bar">
      <div>
        <h1 class="section-title" style="font-size:22px;margin:0 0 2px;">Terima Gambar Claude (MCP)</h1>
        <p class="section-sub" style="margin:0;">Terima gambar langsung dari sesi chat Claude atau ChatGPT lewat Custom Connector <code>simpan_foto</code>.</p>
      </div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <button type="button" class="mcp-auto-pill is-on" id="mcp-auto-toggle" aria-pressed="true">
          <span class="mcp-auto-dot"></span>
          <span>Auto-Refresh 5 dtk</span>
        </button>
        <button type="button" class="btn-secondary js-mcp-refresh" style="height:36px;padding:0 14px;">
          Muat Ulang
        </button>
      </div>
    </div>

    <!-- Connector URL & Guide -->
    <section class="mcp-connector-card" aria-label="Pengaturan Connector MCP">
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
          <span class="mcp-badge-ok">● MCP Endpoint Aktif</span>
          <span class="mcp-badge-source" id="mcp-key-source-badge">
            {{ $isEnvKey ? 'Dikunci via .env (MCP_KEY)' : 'Auto-Generated Key' }}
          </span>
        </div>
        <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--foreground);">URL Custom Connector</h2>
        <p style="margin:4px 0 0;font-size:12.5px;color:var(--muted-text);">
          Simpan URL ini sebagai Custom Connector di Claude atau ChatGPT. URL mengandung key rahasia, jangan bagikan ke publik.
        </p>

        <div class="mcp-url-row">
          <input
            type="password"
            id="mcp-connector-url"
            class="field-control mcp-url-input"
            value="{{ $connectorUrl }}"
            readonly
            aria-label="URL Connector MCP"
          />
          <button type="button" class="btn-secondary" id="mcp-toggle-url-btn" style="height:36px;padding:0 12px;font-size:12.5px;">
            Tampilkan
          </button>
          <button type="button" class="btn-primary" id="mcp-copy-url-btn" style="height:36px;padding:0 14px;font-size:12.5px;">
            Salin URL
          </button>
          @if ($isAdmin && !$isEnvKey)
            <button type="button" class="btn-secondary" id="mcp-reset-key-btn" style="height:36px;padding:0 12px;font-size:12.5px;color:#b91c1c;">
              Reset Key
            </button>
          @endif
        </div>
      </div>

      <div style="border-left:1px solid var(--border-subtle, #eef2f6);padding-left:18px;">
        <h3 style="margin:0 0 8px;font-size:13.5px;font-weight:700;color:var(--foreground);">Cara Pakai di Claude / ChatGPT</h3>
        <ol class="mcp-steps">
          <li>Buka <strong>Claude.ai &rarr; Settings &rarr; Connectors &rarr; Add custom connector</strong> (atau <strong>ChatGPT Developer Mode &rarr; Apps &amp; Connectors</strong>).</li>
          <li>Tempel <strong>URL Custom Connector</strong> di sebelah kiri dan kosongkan autentikasi (key sudah tertanam di URL).</li>
          <li>Di sesi chat, gunakan tool <code>simpan_foto</code> (ChatGPT / link HTTPS / data URI), <code>simpan_foto_base64</code> (langsung via MCP tanpa <code>curl</code>), atau <code>buat_link_upload</code> (via <code>curl</code> jika domain diizinkan).</li>
          <li>Gambar akan langsung tampil di bawah dan tersimpan juga di <a href="{{ route('gallery.index', ['source' => 'claude_mcp']) }}" style="color:#15803d;font-weight:600;">Galeri (Claude MCP)</a>.</li>
        </ol>
      </div>
    </section>

    <!-- Received Photos Toolbar -->
    <div class="mcp-toolbar">
      <div style="display:flex;align-items:center;gap:10px;">
        <h2 style="margin:0;font-size:16px;font-weight:700;color:var(--foreground);">
          Gambar Masuk (<span id="mcp-count">{{ count($initialItems) }}</span>)
        </h2>
      </div>
      <div style="display:flex;align-items:center;gap:8px;">
        <input type="search" id="mcp-search-input" class="field-control" placeholder="Cari nama file / tanggal..." style="width:240px;height:36px;" />
      </div>
    </div>

    <!-- Photos Grid -->
    <div id="mcp-grid-container">
      @if (count($initialItems) === 0)
        <div class="mcp-empty" id="mcp-empty-state">
          <div style="font-size:15px;font-weight:600;color:var(--foreground);margin-bottom:4px;">Belum ada gambar dari Claude MCP</div>
          <div style="font-size:13px;">Hubungkan URL Connector di atas lalu panggil tool <code>simpan_foto</code> dari chat Claude untuk mengirim gambar ke halaman ini.</div>
        </div>
      @else
        <div class="mcp-grid" id="mcp-photo-grid">
          @foreach ($initialItems as $item)
            <article class="mcp-card" data-id="{{ $item['id'] }}" data-search="{{ strtolower($item['name'].' '.$item['created_wib']) }}">
              <button type="button" class="mcp-thumb-btn js-mcp-lightbox" data-url="{{ $item['preview_url'] }}" data-name="{{ $item['name'] }}">
                <img src="{{ $item['preview_url'] }}" alt="{{ $item['name'] }}" loading="lazy" />
              </button>
              <div class="mcp-card-body">
                <div class="mcp-card-name" title="{{ $item['name'] }}">{{ $item['name'] }}</div>
                <div class="mcp-card-meta">
                  <span>{{ ($item['width'] && $item['height']) ? $item['width'].'×'.$item['height'] : strtoupper(str_replace('image/', '', $item['mime_type'])) }} &bull; {{ $item['size_label'] }}</span>
                  <span>{{ $item['created_wib'] }}</span>
                </div>
                <div class="mcp-card-actions">
                  <a href="{{ $item['create_post_url'] }}" class="btn-primary">Jadikan Post</a>
                  <button type="button" class="btn-secondary js-mcp-save-idea" data-id="{{ $item['id'] }}" data-name="{{ $item['name'] }}" data-url="{{ $item['preview_url'] }}">Simpan Ide</button>
                  <a href="{{ $item['preview_url'] }}" download="{{ $item['name'] }}" class="btn-secondary">Unduh</a>
                  <button type="button" class="btn-secondary js-mcp-delete" data-id="{{ $item['id'] }}" data-name="{{ $item['name'] }}" style="color:#b91c1c;">Hapus</button>
                </div>
              </div>
            </article>
          @endforeach
        </div>
      @endif
    </div>
  </div>

  <!-- Save to Idea Modal -->
  <div class="mcp-modal-backdrop" id="mcp-idea-modal" role="dialog" aria-modal="true" aria-labelledby="mcp-idea-modal-title">
    <div class="mcp-modal-panel">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
        <h3 id="mcp-idea-modal-title" style="margin:0;font-size:16px;font-weight:700;">Simpan Gambar ke Ide Konten</h3>
        <button type="button" class="btn-secondary js-mcp-close-idea" style="height:30px;padding:0 10px;">Tutup</button>
      </div>
      <form id="mcp-idea-form">
        <input type="hidden" id="mcp-idea-media-id" value="" />
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;background:#f8fafc;padding:10px;border-radius:10px;">
          <img id="mcp-idea-thumb" src="" alt="" style="width:56px;height:56px;object-fit:cover;border-radius:8px;background:#e2e8f0;" />
          <div style="min-width:0;">
            <div style="font-size:12px;color:var(--muted-text);">Lampiran Media</div>
            <div id="mcp-idea-filename" style="font-size:13px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:340px;"></div>
          </div>
        </div>
        <div style="margin-bottom:12px;">
          <label for="mcp-idea-column" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:4px;">Kolom Kanban Ide</label>
          <select id="mcp-idea-column" class="field-control" style="width:100%;">
            @foreach ($ideaColumns as $col)
              <option value="{{ $col->id }}">{{ $col->name }}</option>
            @endforeach
          </select>
        </div>
        <div style="margin-bottom:14px;">
          <label for="mcp-idea-content" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:4px;">Catatan / Draf Caption</label>
          <textarea id="mcp-idea-content" rows="4" class="field-control" style="width:100%;" placeholder="Tulis ide konten atau draf caption untuk gambar ini..." required></textarea>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px;">
          <button type="button" class="btn-secondary js-mcp-close-idea">Batal</button>
          <button type="submit" class="btn-primary" id="mcp-idea-submit">Simpan ke Ide</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Lightbox Modal -->
  <div class="mcp-modal-backdrop" id="mcp-lightbox-modal" role="dialog" aria-modal="true">
    <div class="mcp-modal-panel mcp-lightbox-panel">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:8px;padding:0 4px;">
        <span id="mcp-lightbox-title" style="font-size:13px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
        <button type="button" class="btn-secondary js-mcp-close-lightbox" style="height:28px;padding:0 10px;font-size:12px;">Tutup</button>
      </div>
      <img id="mcp-lightbox-img" src="" alt="" />
    </div>
  </div>

  <script>
    (() => {
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const listUrl = @json(route('api.claude.media.list'));
      const regenerateUrl = @json(route('api.claude.media.regenerate'));
      const storeIdeaUrl = @json(route('api.ideas.store'));
      const deleteBaseUrl = @json(url('/gallery'));

      let currentItems = @json($initialItems);
      let autoRefreshEnabled = true;
      let autoTimer = null;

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

      function showToast(icon, title) {
        if (window.Swal) {
          window.Swal.fire({
            toast: true,
            position: 'top-end',
            icon,
            title,
            showConfirmButton: false,
            timer: 2600,
            timerProgressBar: true,
          });
        }
      }

      function escapeHtml(value) {
        return String(value ?? '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#039;');
      }

      function renderGrid() {
        const container = document.getElementById('mcp-grid-container');
        const countEl = document.getElementById('mcp-count');
        const q = (document.getElementById('mcp-search-input')?.value || '').trim().toLowerCase();

        const filtered = q === ''
          ? currentItems
          : currentItems.filter((item) => ((item.name || '') + ' ' + (item.created_wib || '')).toLowerCase().includes(q));

        if (countEl) countEl.textContent = String(currentItems.length);
        if (!container) return;

        if (currentItems.length === 0) {
          container.innerHTML = `
            <div class="mcp-empty" id="mcp-empty-state">
              <div style="font-size:15px;font-weight:600;color:var(--foreground);margin-bottom:4px;">Belum ada gambar dari Claude MCP</div>
              <div style="font-size:13px;">Hubungkan URL Connector di atas lalu panggil tool <code>simpan_foto</code> dari chat Claude untuk mengirim gambar ke halaman ini.</div>
            </div>`;
          return;
        }

        if (filtered.length === 0) {
          container.innerHTML = `
            <div class="mcp-empty">
              <div style="font-size:14px;font-weight:600;color:var(--foreground);">Tidak ada gambar yang cocok dengan pencarian</div>
            </div>`;
          return;
        }

        const cardsHtml = filtered.map((item) => {
          const dimLabel = (item.width && item.height)
            ? `${item.width}×${item.height}`
            : String(item.mime_type || 'image/png').replace('image/', '').toUpperCase();
          return `
            <article class="mcp-card" data-id="${Number(item.id)}">
              <button type="button" class="mcp-thumb-btn js-mcp-lightbox" data-url="${escapeHtml(item.preview_url)}" data-name="${escapeHtml(item.name)}">
                <img src="${escapeHtml(item.preview_url)}" alt="${escapeHtml(item.name)}" loading="lazy" />
              </button>
              <div class="mcp-card-body">
                <div class="mcp-card-name" title="${escapeHtml(item.name)}">${escapeHtml(item.name)}</div>
                <div class="mcp-card-meta">
                  <span>${escapeHtml(dimLabel)} &bull; ${escapeHtml(item.size_label)}</span>
                  <span>${escapeHtml(item.created_wib)}</span>
                </div>
                <div class="mcp-card-actions">
                  <a href="${escapeHtml(item.create_post_url)}" class="btn-primary">Jadikan Post</a>
                  <button type="button" class="btn-secondary js-mcp-save-idea" data-id="${Number(item.id)}" data-name="${escapeHtml(item.name)}" data-url="${escapeHtml(item.preview_url)}">Simpan Ide</button>
                  <a href="${escapeHtml(item.preview_url)}" download="${escapeHtml(item.name)}" class="btn-secondary">Unduh</a>
                  <button type="button" class="btn-secondary js-mcp-delete" data-id="${Number(item.id)}" data-name="${escapeHtml(item.name)}" style="color:#b91c1c;">Hapus</button>
                </div>
              </div>
            </article>`;
        }).join('');

        container.innerHTML = `<div class="mcp-grid" id="mcp-photo-grid">${cardsHtml}</div>`;
      }

      async function fetchLatest(showFeedback = false) {
        try {
          const res = await fetch(listUrl, { headers: { Accept: 'application/json' } });
          if (!res.ok) return;
          const data = await res.json();
          if (data && data.ok && Array.isArray(data.assets)) {
            const oldIds = currentItems.map((i) => i.id).join(',');
            const newIds = data.assets.map((i) => i.id).join(',');
            if (oldIds !== newIds) {
              currentItems = data.assets;
              renderGrid();
            }
            if (showFeedback) showToast('success', 'Daftar gambar diperbarui.');
          }
        } catch (err) {
          if (showFeedback) showToast('error', 'Gagal memuat ulang daftar gambar.');
        }
      }

      // Show/Hide & Copy Connector URL
      const urlInput = document.getElementById('mcp-connector-url');
      const toggleUrlBtn = document.getElementById('mcp-toggle-url-btn');
      const copyUrlBtn = document.getElementById('mcp-copy-url-btn');
      const resetKeyBtn = document.getElementById('mcp-reset-key-btn');

      toggleUrlBtn?.addEventListener('click', () => {
        if (!urlInput) return;
        const isPassword = urlInput.type === 'password';
        urlInput.type = isPassword ? 'text' : 'password';
        toggleUrlBtn.textContent = isPassword ? 'Sembunyikan' : 'Tampilkan';
      });

      copyUrlBtn?.addEventListener('click', async () => {
        if (!urlInput?.value) return;
        try {
          await navigator.clipboard.writeText(urlInput.value);
          showToast('success', 'URL Connector berhasil disalin.');
        } catch {
          urlInput.type = 'text';
          urlInput.select();
          document.execCommand('copy');
          showToast('success', 'URL Connector disalin.');
        }
      });

      resetKeyBtn?.addEventListener('click', async () => {
        if (!window.Swal) return;
        const result = await window.Swal.fire({
          ...swalTheme,
          title: 'Reset MCP Connector Key?',
          text: 'URL Connector lama tidak akan bisa dipakai lagi dan Anda harus memperbarui URL di pengaturan Claude.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Ya, Reset Key',
          cancelButtonText: 'Batal',
        });
        if (!result.isConfirmed) return;

        try {
          const res = await fetch(regenerateUrl, {
            method: 'POST',
            headers: {
              Accept: 'application/json',
              'X-CSRF-TOKEN': csrfToken,
            },
          });
          const data = await res.json();
          if (!res.ok || !data.ok) {
            showToast('error', data?.message || 'Gagal mereset key.');
            return;
          }
          if (urlInput && data.connector_url) {
            urlInput.value = data.connector_url;
          }
          showToast('success', data.message || 'MCP Key baru berhasil dibuat.');
        } catch {
          showToast('error', 'Terjadi kesalahan saat mereset key.');
        }
      });

      // Refresh & Auto-Refresh
      document.querySelectorAll('.js-mcp-refresh').forEach((btn) => {
        btn.addEventListener('click', () => fetchLatest(true));
      });

      const autoBtn = document.getElementById('mcp-auto-toggle');
      function resetTimer() {
        if (autoTimer) clearInterval(autoTimer);
        if (autoRefreshEnabled) {
          autoTimer = setInterval(() => {
            if (!document.hidden) fetchLatest(false);
          }, 5000);
        }
      }
      autoBtn?.addEventListener('click', () => {
        autoRefreshEnabled = !autoRefreshEnabled;
        autoBtn.classList.toggle('is-on', autoRefreshEnabled);
        autoBtn.setAttribute('aria-pressed', autoRefreshEnabled ? 'true' : 'false');
        resetTimer();
      });
      resetTimer();

      document.getElementById('mcp-search-input')?.addEventListener('input', () => renderGrid());

      // Lightbox & Card Actions via delegation
      const lightboxModal = document.getElementById('mcp-lightbox-modal');
      const lightboxImg = document.getElementById('mcp-lightbox-img');
      const lightboxTitle = document.getElementById('mcp-lightbox-title');

      const ideaModal = document.getElementById('mcp-idea-modal');
      const ideaMediaIdInput = document.getElementById('mcp-idea-media-id');
      const ideaThumbImg = document.getElementById('mcp-idea-thumb');
      const ideaFilenameEl = document.getElementById('mcp-idea-filename');
      const ideaContentInput = document.getElementById('mcp-idea-content');

      document.getElementById('mcp-grid-container')?.addEventListener('click', async (event) => {
        const lightboxBtn = event.target.closest('.js-mcp-lightbox');
        if (lightboxBtn && lightboxModal && lightboxImg && lightboxTitle) {
          lightboxImg.src = lightboxBtn.dataset.url || '';
          lightboxImg.alt = lightboxBtn.dataset.name || '';
          lightboxTitle.textContent = lightboxBtn.dataset.name || '';
          lightboxModal.classList.add('is-open');
          return;
        }

        const ideaBtn = event.target.closest('.js-mcp-save-idea');
        if (ideaBtn && ideaModal && ideaMediaIdInput && ideaThumbImg && ideaFilenameEl) {
          ideaMediaIdInput.value = ideaBtn.dataset.id || '';
          ideaThumbImg.src = ideaBtn.dataset.url || '';
          ideaFilenameEl.textContent = ideaBtn.dataset.name || '';
          if (ideaContentInput) {
            ideaContentInput.value = (ideaBtn.dataset.name || '').replace(/\.[^.]+$/, '');
          }
          ideaModal.classList.add('is-open');
          return;
        }

        const deleteBtn = event.target.closest('.js-mcp-delete');
        if (deleteBtn) {
          const mediaId = Number(deleteBtn.dataset.id || 0);
          const mediaName = deleteBtn.dataset.name || 'gambar ini';
          if (!mediaId || !window.Swal) return;

          const confirmRes = await window.Swal.fire({
            ...swalTheme,
            title: 'Hapus gambar?',
            text: `Gambar "${mediaName}" akan dihapus dari Claude MCP & Galeri TEBAR.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
          });
          if (!confirmRes.isConfirmed) return;

          try {
            const res = await fetch(`${deleteBaseUrl}/${mediaId}`, {
              method: 'DELETE',
              headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
              },
            });
            const data = await res.json();
            if (!res.ok || !data?.ok) {
              showToast('error', data?.message || 'Gagal menghapus gambar.');
              return;
            }
            currentItems = currentItems.filter((item) => Number(item.id) !== mediaId);
            renderGrid();
            showToast('success', 'Gambar berhasil dihapus.');
          } catch {
            showToast('error', 'Terjadi kesalahan saat menghapus gambar.');
          }
        }
      });

      document.querySelectorAll('.js-mcp-close-lightbox').forEach((btn) => {
        btn.addEventListener('click', () => lightboxModal?.classList.remove('is-open'));
      });
      lightboxModal?.addEventListener('click', (e) => {
        if (e.target === lightboxModal) lightboxModal.classList.remove('is-open');
      });

      document.querySelectorAll('.js-mcp-close-idea').forEach((btn) => {
        btn.addEventListener('click', () => ideaModal?.classList.remove('is-open'));
      });
      ideaModal?.addEventListener('click', (e) => {
        if (e.target === ideaModal) ideaModal.classList.remove('is-open');
      });

      document.getElementById('mcp-idea-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const mediaId = Number(ideaMediaIdInput?.value || 0);
        const colId = Number(document.getElementById('mcp-idea-column')?.value || 0);
        const content = (ideaContentInput?.value || '').trim();
        if (!mediaId || !content) return;

        const submitBtn = document.getElementById('mcp-idea-submit');
        if (submitBtn) submitBtn.disabled = true;

        try {
          const res = await fetch(storeIdeaUrl, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              Accept: 'application/json',
              'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
              column_id: colId > 0 ? colId : null,
              content,
              media_asset_ids: [mediaId],
            }),
          });
          const data = await res.json();
          if (!res.ok || !data?.ok) {
            showToast('error', data?.message || 'Gagal menyimpan ide.');
            return;
          }
          ideaModal?.classList.remove('is-open');
          showToast('success', 'Gambar disimpan ke halaman Ide.');
        } catch {
          showToast('error', 'Terjadi kesalahan saat menyimpan ide.');
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    })();
  </script>
@endsection
