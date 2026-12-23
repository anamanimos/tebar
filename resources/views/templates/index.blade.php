@extends('layouts.app')

@section('title', 'Template — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Template</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Template</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Template WA dengan variant rolling</p>
    </div>
    <button type="button" class="btn-primary" id="btn-open-create-mobile" style="height:32px;padding:0 12px;font-size:12.5px;">+ Template</button>
  </header>
@endsection

@section('content')
  <style>
    .tpl-variant-item {
      display: flex;
      align-items: flex-start;
      gap: 8px;
      margin-bottom: 8px;
    }
    .tpl-variant-item textarea {
      flex: 1;
      min-height: 70px;
      resize: vertical;
      font-family: var(--font-mono, monospace);
      font-size: 12.5px;
    }
    .tpl-variant-no {
      width: 26px;
      height: 26px;
      border-radius: 8px;
      background: #f1f5f9;
      color: #475569;
      font-size: 12px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      margin-top: 2px;
    }
    .tpl-variant-remove {
      width: 28px;
      height: 28px;
      border-radius: 8px;
      border: 1px solid #fecaca;
      background: #fff;
      color: #dc2626;
      cursor: pointer;
      flex-shrink: 0;
      margin-top: 2px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    .tpl-row-clickable:hover { background: var(--surface-subtle, #f8fafc); }
    .tpl-code {
      font-family: var(--font-mono, monospace);
      font-size: 11.5px;
      background: #f1f5f9;
      padding: 1px 6px;
      border-radius: 5px;
      color: #475569;
    }
  </style>

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">Template</h1>
        <p class="section-sub">Template pesan WhatsApp dengan banyak variant untuk rolling otomatis agar mengurangi risiko banned.</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <button type="button" id="btn-open-create" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;background:#16a34a;border-color:#16a34a;">
        <span>+ Template</span>
      </button>
    </div>
  </div>

  <section class="card" style="padding:14px 16px;margin-bottom:14px;border-left:4px solid #f59e0b;">
    <div style="font-size:12.5px;color:var(--muted-text);line-height:1.6;">
      <strong style="color:var(--heading);">Cara pakai:</strong>
      Buat 1 template dengan beberapa variant pesan yang mirip tapi tidak identik. Saat dipakai kirim, variant dipilih bergilir (round-robin) secara otomatis sehingga pesan yang terdeteksi tidak monoton.
      Gunakan variabel <span class="tpl-code">@{{nama}}</span>, <span class="tpl-code">@{{phone}}</span>, atau variabel bebas lain seperti <span class="tpl-code">@{{produk}}</span> — variabel akan diganti saat pengiriman.
    </div>
  </section>

  <section class="card" style="padding:0;overflow:hidden;">
    <div class="table-wrap">
      <table class="hidro-table">
        <thead>
          <tr>
            <th>Template</th>
            <th>Variant</th>
            <th>Variabel</th>
            <th>Roll terakhir</th>
            <th style="text-align:right;">Status</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($templates as $template)
            @php
              $variants = array_values(array_filter(is_array($template->variants) ? $template->variants : [], fn ($v) => is_string($v) && trim($v) !== ''));
              $vars = \App\Models\WaTemplate::extractVariables($variants);
              $lastVariant = isset($variants[$template->last_index]) ? $variants[$template->last_index] : null;
            @endphp
            <tr data-template-id="{{ $template->id }}" data-active="{{ $template->is_active ? '1' : '0' }}" data-name="{{ $template->name }}" data-variants='@json($variants)' class="tpl-row">
              <td>
                <div style="font-weight:700;color:var(--heading);font-size:13.5px;">{{ $template->name }}</div>
                <div style="font-size:12px;color:var(--muted-text);margin-top:2px;">Dibuat {{ $template->created_at?->diffForHumans() }}</div>
              </td>
              <td style="color:var(--muted-text);font-size:13px;">{{ count($variants) }} variant</td>
              <td>
                @if (count($vars) > 0)
                  @foreach (array_slice($vars, 0, 4) as $var)
                    <span class="tpl-code">{{ $var }}</span>
                  @endforeach
                  @if (count($vars) > 4)
                    <span style="font-size:11px;color:var(--muted-text);">+{{ count($vars) - 4 }}</span>
                  @endif
                @else
                  <span style="color:var(--muted-text);font-size:13px;">-</span>
                @endif
              </td>
              <td style="color:var(--muted-text);font-size:12px;max-width:220px;">
                @if ($lastVariant)
                  <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ \Illuminate\Support\Str::limit($lastVariant, 60) }}</div>
                  <div style="font-size:11px;margin-top:2px;">index {{ $template->last_index + 1 }}/{{ count($variants) }}</div>
                @else
                  -
                @endif
              </td>
              <td style="text-align:right;">
                <div style="display:inline-flex;align-items:center;gap:6px;">
                  <span class="badge-status {{ $template->is_active ? 'connected' : 'offline' }}">
                    <span class="dot"></span>
                    <span>{{ $template->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                  </span>
                  <button type="button" class="btn-icon js-roll-template" data-template-id="{{ $template->id }}" title="Tes rolling" style="width:28px;height:28px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                  </button>
                  <button type="button" class="btn-icon js-edit-template" data-template-id="{{ $template->id }}" title="Edit" style="width:28px;height:28px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                  </button>
                  <button type="button" class="btn-icon js-delete-template" data-template-id="{{ $template->id }}" title="Hapus" style="width:28px;height:28px;color:#dc2626;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                  </button>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="5" style="text-align:center;padding:38px 16px;color:var(--muted-text);">
                <div style="font-weight:700;color:var(--heading);margin-bottom:4px;">Belum ada template</div>
                <div style="font-size:13px;margin-bottom:14px;">Buat template pesan WA dengan beberapa variant untuk rolling otomatis.</div>
                <button type="button" class="btn-primary js-open-create" style="background:#16a34a;border-color:#16a34a;">+ Template</button>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <!-- Modal Template -->
  <div class="modal-backdrop" id="template-modal" role="dialog" aria-modal="true" aria-labelledby="template-modal-title">
    <div class="modal-card" style="max-width:620px;">
      <div class="modal-head">
        <h3 id="template-modal-title">Buat template</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-template-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="template-form">
        @csrf
        <div class="modal-body" style="gap:12px;">
          <input type="hidden" id="input-template-id" name="id" value="" />
          <div class="field-group">
            <label for="input-template-name">Nama template</label>
            <input type="text" id="input-template-name" name="name" class="field-control" placeholder="Contoh: Followup Order" required maxlength="190" />
          </div>
          <div class="field-group">
            <label>Variant pesan <span style="font-weight:400;color:var(--muted-text);font-size:12px;">(minimal 1, dibaca bergilir otomatis)</span></label>
            <div id="variant-list"></div>
            <button type="button" id="btn-add-variant" class="btn-secondary" style="height:30px;padding:0 12px;font-size:12.5px;margin-top:2px;">
              + Tambah variant
            </button>
          </div>
          <div class="field-group">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
              <input type="checkbox" id="input-template-active" name="is_active" value="1" checked style="accent-color:#16a34a;" />
              <span style="font-size:13px;font-weight:500;color:var(--heading);">Aktifkan template</span>
            </label>
          </div>
          <p style="margin:0;font-size:12px;color:var(--muted-text);line-height:1.5;">
            Tips: gunakan variabel <span class="tpl-code">@{{nama}}</span> untuk nama penerima, <span class="tpl-code">@{{phone}}</span> untuk nomor, atau variabel bebas seperti <span class="tpl-code">@{{produk}}</span>. Variabel ditulis dengan kurung kurawal ganda dan akan diganti saat pesan dikirim.
          </p>
        </div>
        <div class="modal-foot" style="justify-content:flex-end;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-cancel-template-modal">Batal</button>
          <button type="submit" class="btn-primary" id="btn-save-template" style="background:#16a34a;border-color:#16a34a;">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Tes Rolling -->
  <div class="modal-backdrop" id="roll-modal" role="dialog" aria-modal="true" aria-labelledby="roll-modal-title">
    <div class="modal-card" style="max-width:480px;">
      <div class="modal-head">
        <h3 id="roll-modal-title">Tes rolling</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-roll-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:12px;">
        <div class="field-group">
          <label for="input-roll-name">Nilai variabel (opsional)</label>
          <input type="text" id="input-roll-name" class="field-control" placeholder="nama=Budi, produk=Paket A" />
          <p style="margin:4px 0 0;font-size:11.5px;color:var(--muted-text);">Format: <span class="tpl-code">variabel=nilai</span> dipisah koma, misal <span class="tpl-code">nama=Budi, produk=Paket A</span></p>
        </div>
        <div class="field-group">
          <label>Hasil variant</label>
          <div id="roll-result" style="border:1px solid var(--border-subtle);border-radius:10px;padding:12px;font-size:12.5px;font-family:var(--font-mono,monospace);white-space:pre-wrap;color:var(--heading);background:var(--surface-subtle,#f8fafc);min-height:60px;">Klik "Roll" untuk mengambil variant berikutnya.</div>
        </div>
      </div>
      <div class="modal-foot" style="justify-content:flex-end;gap:8px;">
        <button type="button" class="btn-secondary" id="btn-close-roll-modal-2">Tutup</button>
        <button type="button" class="btn-primary" id="btn-roll-now" style="background:#16a34a;border-color:#16a34a;">Roll</button>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const swalOpts = {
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

      const templateModal = document.getElementById('template-modal');
      const rollModal = document.getElementById('roll-modal');
      const templateForm = document.getElementById('template-form');
      const variantList = document.getElementById('variant-list');

      const openTemplateModal = () => templateModal?.classList.add('open');
      const closeTemplateModal = () => templateModal?.classList.remove('open');
      const openRollModal = () => rollModal?.classList.add('open');
      const closeRollModal = () => rollModal?.classList.remove('open');

      const addVariantRow = (value = '') => {
        const wrap = document.createElement('div');
        wrap.className = 'tpl-variant-item';
        const idx = variantList.querySelectorAll('.tpl-variant-item').length + 1;
        wrap.innerHTML = `<span class="tpl-variant-no">${idx}</span>` +
          `<textarea class="field-control tpl-variant-input" placeholder="Tulis variant pesan... gunakan @{{nama}} untuk variabel">${value.replace(/</g, '&lt;')}</textarea>` +
          `<button type="button" class="tpl-variant-remove" title="Hapus variant"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>`;
        wrap.querySelector('.tpl-variant-remove').addEventListener('click', () => {
          if (variantList.querySelectorAll('.tpl-variant-item').length > 1) {
            wrap.remove();
            variantList.querySelectorAll('.tpl-variant-no').forEach((n, i) => { n.textContent = i + 1; });
          }
        });
        variantList.appendChild(wrap);
      };

      const resetTemplateForm = () => {
        templateForm?.reset();
        document.getElementById('input-template-id').value = '';
        document.getElementById('template-modal-title').textContent = 'Buat template';
        variantList.innerHTML = '';
        addVariantRow('');
      };

      document.getElementById('btn-open-create')?.addEventListener('click', () => { resetTemplateForm(); openTemplateModal(); });
      document.getElementById('btn-open-create-mobile')?.addEventListener('click', () => { resetTemplateForm(); openTemplateModal(); });
      document.querySelectorAll('.js-open-create').forEach((b) => b.addEventListener('click', () => { resetTemplateForm(); openTemplateModal(); }));
      document.getElementById('btn-close-template-modal')?.addEventListener('click', closeTemplateModal);
      document.getElementById('btn-cancel-template-modal')?.addEventListener('click', closeTemplateModal);
      templateModal?.addEventListener('click', (e) => { if (e.target === templateModal) closeTemplateModal(); });
      document.getElementById('btn-add-variant')?.addEventListener('click', () => addVariantRow(''));

      const rowTemplateData = (id) => {
        const row = document.querySelector(`tr[data-template-id="${id}"]`);
        if (! row) return null;
        let variants = [];
        try { variants = JSON.parse(row.dataset.variants || '[]'); } catch { variants = []; }
        return { name: row.dataset.name || '', variants: Array.isArray(variants) ? variants : [], active: row.dataset.active === '1' };
      };

      document.querySelectorAll('.js-edit-template').forEach((btn) => {
        btn.addEventListener('click', () => {
          const id = btn.dataset.templateId;
          const data = rowTemplateData(id);
          if (! data) return;
          document.getElementById('input-template-id').value = id;
          document.getElementById('input-template-name').value = data.name;
          document.getElementById('template-modal-title').textContent = 'Edit template';
          variantList.innerHTML = '';
          const variants = data.variants.length > 0 ? data.variants : [''];
          variants.forEach((v) => addVariantRow(String(v)));
          document.getElementById('input-template-active').checked = data.active;
          openTemplateModal();
        });
      });

      templateForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = document.getElementById('input-template-id').value;
        const variants = [...document.querySelectorAll('.tpl-variant-input')].map((t) => t.value.trim()).filter((v) => v !== '');
        if (variants.length === 0) {
          Swal.fire({ ...swalOpts, icon: 'warning', title: 'Variant kosong', text: 'Minimal 1 variant harus diisi.' });
          return;
        }
        const body = {
          name: document.getElementById('input-template-name').value,
          variants,
          is_active: document.getElementById('input-template-active').checked,
        };
        const url = id ? `/templates/${id}` : '/templates';
        const method = id ? 'PATCH' : 'POST';
        const res = await fetch(url, {
          method,
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify(body),
        });
        const json = await res.json().catch(() => ({}));
        if (res.ok && json.ok) {
          window.location.reload();
        } else {
          Swal.fire({ ...swalOpts, icon: 'error', title: 'Gagal', text: json.message || 'Periksa kembali isian form.' });
        }
      });

      document.querySelectorAll('.js-delete-template').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = btn.dataset.templateId;
          const r = await Swal.fire({ ...swalOpts, icon: 'warning', title: 'Hapus template?', text: 'Template ini akan dihapus permanen.', showCancelButton: true, confirmButtonText: 'Hapus', cancelButtonText: 'Batal' });
          if (! r.isConfirmed) return;
          const res = await fetch(`/templates/${id}`, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
          if (res.ok) {
            window.location.reload();
          } else {
            Swal.fire({ ...swalOpts, icon: 'error', title: 'Gagal', text: 'Template tidak dapat dihapus.' });
          }
        });
      });

      let rollTemplateId = null;

      document.querySelectorAll('.js-roll-template').forEach((btn) => {
        btn.addEventListener('click', () => {
          rollTemplateId = btn.dataset.templateId;
          document.getElementById('roll-result').textContent = 'Klik "Roll" untuk mengambil variant berikutnya.';
          openRollModal();
        });
      });

      document.getElementById('btn-close-roll-modal')?.addEventListener('click', closeRollModal);
      document.getElementById('btn-close-roll-modal-2')?.addEventListener('click', closeRollModal);
      rollModal?.addEventListener('click', (e) => { if (e.target === rollModal) closeRollModal(); });

      document.getElementById('btn-roll-now')?.addEventListener('click', async () => {
        if (! rollTemplateId) return;
        const raw = document.getElementById('input-roll-name').value.trim();
        const vars = {};
        raw.split(',').forEach((pair) => {
          const idx = pair.indexOf('=');
          if (idx > 0) {
            const k = pair.slice(0, idx).trim();
            const v = pair.slice(idx + 1).trim();
            if (k && v) vars[k] = v;
          }
        });
        const btn = document.getElementById('btn-roll-now');
        btn.disabled = true;
        try {
          const res = await fetch(`/templates/${rollTemplateId}/roll`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ vars }),
          });
          const json = await res.json().catch(() => ({}));
          if (res.ok && json.ok) {
            document.getElementById('roll-result').textContent = json.rendered;
          } else {
            Swal.fire({ ...swalOpts, icon: 'error', title: 'Gagal', text: json.message || 'Tidak dapat mengambil variant.' });
          }
        } catch {
          Swal.fire({ ...swalOpts, icon: 'error', title: 'Gagal', text: 'Terjadi kesalahan jaringan.' });
        } finally {
          btn.disabled = false;
        }
      });
    })();
  </script>
@endsection
