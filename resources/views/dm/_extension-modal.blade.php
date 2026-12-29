<!-- Modal: Ekstensi Chrome Collector & Token API -->
<div class="modal-backdrop" id="dm-extension-modal" role="dialog" aria-modal="true" aria-labelledby="dm-ext-modal-title" data-backdrop="static">
  <div class="modal-card" style="max-width:620px;width:100%;">
    <div class="modal-head">
      <div>
        <h3 id="dm-ext-modal-title">Ekstensi Chrome &mdash; IG Target Collector</h3>
        <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Tambahkan akun Instagram (satuan dari profil IG atau bulk scan/paste) langsung ke Grup Target tanpa membebani sesi Aiograpi.</p>
      </div>
      <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-ext-modal" aria-label="Tutup">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>

    <div class="modal-body" style="gap:14px;">
      <!-- Safety Warning: Research Account Separation -->
      <div style="padding:10px 12px;border-radius:10px;background:#fffbeb;border:1px solid #fcd34d;color:#92400e;font-size:11.5px;line-height:1.5;">
        <strong>Tips Keamanan Sesi:</strong> Saat mengumpulkan target dengan Ekstensi Chrome di browser, gunakan <strong>akun Instagram riset/sekunder</strong> — <strong>jangan</strong> pakai akun produksi yang sedang aktif di Aiograpi agar tidak terjadi bentrok fingerprint Web Desktop vs Android (<code>id_ID / GMT+07:00</code>).
      </div>

      <!-- Step 1: Download & Install -->
      <div style="padding:12px 14px;border-radius:10px;background:var(--surface-blue-tint);border:1px solid var(--border-blue-tint);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
        <div style="flex:1;min-width:240px;">
          <div style="font-size:13px;font-weight:700;color:var(--heading);margin-bottom:3px;">1. Pasang Ekstensi Chrome (Manifest V3)</div>
          <div style="font-size:11.5px;color:var(--body);line-height:1.5;">
            Unduh lalu ekstrak ZIP &rarr; buka <code>chrome://extensions</code> &rarr; aktifkan <strong>Developer mode</strong> &rarr; klik <strong>Load unpacked</strong> dan pilih foldernya.
          </div>
        </div>
        <a href="{{ route('dm.extension.download') }}" class="btn-primary" style="height:34px;padding:0 13px;font-size:12px;text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
          <span>Unduh Ekstensi (.zip)</span>
        </a>
      </div>

      <!-- Step 2: Server URL -->
      <div class="field-group">
        <label for="ext-server-url-box">2. URL Server TEBAR (Tempel di Pengaturan Ekstensi)</label>
        <div style="display:flex;gap:6px;">
          <input type="text" id="ext-server-url-box" class="field-control font-mono" readonly value="{{ url('/') }}" style="flex:1;height:36px;font-size:12px;background:var(--surface-subtle);" />
          <button type="button" class="btn-secondary" id="btn-copy-ext-server" style="height:36px;padding:0 12px;font-size:12px;">Salin URL</button>
        </div>
      </div>

      <!-- Step 3: Token Generator -->
      <div style="padding:12px 14px;border-radius:10px;background:var(--surface-subtle);border:1px solid var(--border);display:flex;flex-direction:column;gap:10px;">
        <div>
          <div style="font-size:13px;font-weight:700;color:var(--heading);">3. Token Ekstensi Chrome</div>
          <div style="font-size:11.5px;color:var(--muted-text);">Buat token per Chrome Profile agar bisa tetap login &amp; mengirim target walau memakai banyak profil Chrome.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <input type="text" id="ext-new-token-name" class="field-control" placeholder="cth: Chrome Profil Seragam Malang" style="flex:1;min-width:210px;height:36px;" />
          <button type="button" class="btn-primary" id="btn-create-ext-token" style="height:36px;padding:0 14px;font-size:12.5px;white-space:nowrap;">+ Buat Token Baru</button>
        </div>

        <div id="ext-tokens-list" style="display:flex;flex-direction:column;gap:6px;max-height:175px;overflow-y:auto;">
          <div style="font-size:12px;color:var(--muted-text);">Memuat daftar token...</div>
        </div>
      </div>
    </div>

    <div class="modal-foot" style="justify-content:space-between;">
      <span style="font-size:11.5px;color:var(--muted-text);">Target dari ekstensi otomatis melewati proses ID lookup aman saat DM dijalankan.</span>
      <button type="button" class="btn-secondary" id="btn-cancel-ext-modal">Tutup</button>
    </div>
  </div>
</div>

<script>
  (() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const tokensIndexUrl = @json(route('api.dm.ext.tokens.index'));
    const tokensStoreUrl = @json(route('api.dm.ext.tokens.store'));
    const tokensDeleteBase = @json(url('/api/dm-automation/extension/tokens'));
    const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

    const modal = document.getElementById('dm-extension-modal');
    const modalCard = modal?.querySelector('.modal-card');
    const listEl = document.getElementById('ext-tokens-list');
    const nameInput = document.getElementById('ext-new-token-name');
    const createBtn = document.getElementById('btn-create-ext-token');

    function esc(s) {
      return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    async function loadTokens() {
      if (!listEl) return;
      try {
        const r = await fetch(tokensIndexUrl, { headers: { Accept: 'application/json' } });
        const d = await r.json().catch(() => ({}));
        const tokens = Array.isArray(d.tokens) ? d.tokens : [];
        if (tokens.length === 0) {
          listEl.innerHTML = '<div style="font-size:12px;color:var(--muted-text);padding:6px 2px;">Belum ada token ekstensi. Buat 1 token di atas untuk mulai menghubungkan ekstensi Chrome.</div>';
          return;
        }
        listEl.innerHTML = tokens.map((t) => `
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 10px;border-radius:8px;background:var(--surface);border:1px solid var(--border-subtle);">
            <div style="min-width:0;">
              <div style="font-size:12.5px;font-weight:700;color:var(--heading);">${esc(t.name)} <code style="font-weight:500;font-size:11px;margin-left:4px;">${esc(t.token_prefix)}</code></div>
              <div style="font-size:11px;color:var(--muted-text);">Dibuat: ${esc(t.created_wib)} &middot; Terakhir dipakai: ${esc(t.last_used_wib)}</div>
            </div>
            <button type="button" class="btn-secondary js-revoke-ext-token" data-id="${esc(t.id)}" data-name="${esc(t.name)}" style="height:28px;padding:0 9px;font-size:11px;color:#b91c1c;flex-shrink:0;">Cabut</button>
          </div>
        `).join('');
      } catch (err) {
        listEl.innerHTML = `<div style="font-size:12px;color:#b91c1c;">Gagal memuat daftar token.</div>`;
      }
    }

    function openExtModal() {
      modal?.classList.add('open');
      loadTokens();
    }
    function closeExtModal() { modal?.classList.remove('open'); }

    document.getElementById('btn-open-dm-extension-modal')?.addEventListener('click', openExtModal);
    document.getElementById('btn-close-ext-modal')?.addEventListener('click', closeExtModal);
    document.getElementById('btn-cancel-ext-modal')?.addEventListener('click', closeExtModal);
    modal?.addEventListener('click', (e) => {
      if (e.target === modal && modalCard) {
        modalCard.classList.remove('dm-static-nudge');
        void modalCard.offsetWidth;
        modalCard.classList.add('dm-static-nudge');
      }
    });

    document.getElementById('btn-copy-ext-server')?.addEventListener('click', async () => {
      const val = document.getElementById('ext-server-url-box')?.value || '';
      if (!val) return;
      try {
        await navigator.clipboard.writeText(val);
        Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'URL Server disalin', showConfirmButton: false, timer: 1600, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' } });
      } catch (_) {}
    });

    createBtn?.addEventListener('click', async () => {
      const name = (nameInput?.value || '').trim() || 'Chrome Extension';
      createBtn.disabled = true;
      createBtn.textContent = 'Membuat...';
      try {
        const r = await fetch(tokensStoreUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ name }),
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || !d.ok || !d.token) throw new Error(d.message || 'Gagal membuat token.');
        if (nameInput) nameInput.value = '';
        await loadTokens();

        const box = await Swal.fire({
          icon: 'success',
          title: 'Token Ekstensi Siap Digunakan',
          html: `
            <div style="text-align:left;font-size:12.5px;color:#475569;margin-bottom:10px;line-height:1.5;">
              Salin token ini sekarang dan tempel di tab <strong>Koneksi</strong> pada Ekstensi Chrome TEBAR (hanya ditampilkan satu kali):
            </div>
            <input type="text" readonly value="${esc(d.token)}" onclick="this.select()" style="width:100%;height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px;font-family:'JetBrains Mono',monospace;font-size:12px;background:#f8fafc;" />
          `,
          confirmButtonText: 'Salin Token & Tutup',
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (box.isConfirmed) {
          navigator.clipboard?.writeText(d.token);
        }
      } catch (err) {
        Swal.fire({ icon: 'error', title: 'Gagal Membuat Token', text: err.message, buttonsStyling: false, customClass: swalClass });
      } finally {
        createBtn.disabled = false;
        createBtn.textContent = '+ Buat Token Baru';
      }
    });

    listEl?.addEventListener('click', async (e) => {
      const btn = e.target.closest('.js-revoke-ext-token');
      if (!btn) return;
      const c = await Swal.fire({
        icon: 'warning',
        title: 'Cabut Token Ekstensi?',
        text: `Token "${btn.dataset.name}" tidak akan bisa dipakai lagi di ekstensi Chrome.`,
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
      if (r.ok) {
        loadTokens();
      }
    });
  })();
</script>
