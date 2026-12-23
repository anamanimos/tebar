@extends('layouts.app')

@section('title', 'Kontak — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Kontak</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Kontak</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Manajemen kontak + import/export</p>
    </div>
    <button type="button" class="btn-primary" id="btn-open-create-mobile" style="height:32px;padding:0 12px;font-size:12.5px;">+ Kontak</button>
  </header>
@endsection

@section('content')
  <style>
    .contact-row-clickable:hover { background: var(--surface-subtle, #f8fafc); }
    .contact-tag {
      display:inline-block;
      padding:2px 8px;
      border-radius:999px;
      background:#f1f5f9;
      color:#475569;
      font-size:11px;
      font-weight:600;
      margin:1px 3px 1px 0;
    }
  </style>

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">Kontak</h1>
        <p class="section-sub">Kelola daftar kontak WhatsApp untuk broadcast dan interaksi.</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <a href="{{ route('contacts.export') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        <span>Export CSV</span>
      </a>
      <button type="button" id="btn-open-import" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
        <span>Import</span>
      </button>
      <button type="button" id="btn-open-create" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;background:#16a34a;border-color:#16a34a;">
        <span>+ Kontak</span>
      </button>
    </div>
  </div>

  <section class="card" style="padding:0;overflow:hidden;">
    <div class="table-wrap">
      <table class="hidro-table">
        <thead>
          <tr>
            <th style="width:34px;"><input type="checkbox" id="chk-all-contacts" style="accent-color:#16a34a;" /></th>
            <th>Nama</th>
            <th>Telepon</th>
            <th>Email</th>
            <th>Tags</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody id="contacts-tbody">
          @forelse ($contacts as $contact)
            <tr data-contact-id="{{ $contact->id }}" class="contact-row">
              <td><input type="checkbox" class="chk-contact" value="{{ $contact->id }}" style="accent-color:#16a34a;" /></td>
              <td>
                <div style="font-weight:700;color:var(--heading);font-size:13.5px;">{{ $contact->name }}</div>
                @if ($contact->notes)
                  <div style="font-size:12px;color:var(--muted-text);margin-top:2px;">{{ \Illuminate\Support\Str::limit($contact->notes, 80) }}</div>
                @endif
              </td>
              <td style="color:var(--muted-text);font-size:13px;">{{ $contact->phone ? '+'.$contact->phone : '-' }}</td>
              <td style="color:var(--muted-text);font-size:13px;">{{ $contact->email ?: '-' }}</td>
              <td>
                @if (is_array($contact->tags) && count($contact->tags) > 0)
                  @foreach ($contact->tags as $tag)
                    <span class="contact-tag">{{ $tag }}</span>
                  @endforeach
                @else
                  <span style="color:var(--muted-text);font-size:13px;">-</span>
                @endif
              </td>
              <td style="text-align:right;">
                <div style="display:inline-flex;align-items:center;gap:6px;">
                  <button type="button" class="btn-icon js-edit-contact" data-contact-id="{{ $contact->id }}" title="Edit" style="width:28px;height:28px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                  </button>
                  <button type="button" class="btn-icon js-delete-contact" data-contact-id="{{ $contact->id }}" title="Hapus" style="width:28px;height:28px;color:#dc2626;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                  </button>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6" style="text-align:center;padding:38px 16px;color:var(--muted-text);">
                <div style="font-weight:700;color:var(--heading);margin-bottom:4px;">Belum ada kontak</div>
                <div style="font-size:13px;margin-bottom:14px;">Tambahkan kontak manual atau import dari file .xlsx / .csv.</div>
                <button type="button" class="btn-primary js-open-create" style="background:#16a34a;border-color:#16a34a;">+ Kontak</button>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <div id="bulk-actions-bar" style="display:none;align-items:center;gap:10px;margin-top:12px;padding:10px 14px;border:1px solid var(--border-subtle);border-radius:10px;background:var(--bg-surface);">
    <span style="font-size:13px;color:var(--muted-text);"><strong id="bulk-count">0</strong> kontak dipilih</span>
    <button type="button" id="btn-bulk-delete" class="btn-secondary" style="height:30px;padding:0 12px;font-size:12.5px;color:#dc2626;border-color:#fecaca;">
      Hapus terpilih
    </button>
  </div>

  <!-- Modal Tambah/Edit Kontak -->
  <div class="modal-backdrop" id="contact-modal" role="dialog" aria-modal="true" aria-labelledby="contact-modal-title">
    <div class="modal-card" style="max-width:440px;">
      <div class="modal-head">
        <h3 id="contact-modal-title">Tambah kontak</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-contact-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="contact-form">
        @csrf
        <div class="modal-body" style="gap:12px;">
          <input type="hidden" id="input-contact-id" name="id" value="" />
          <div class="field-group">
            <label for="input-contact-name">Nama</label>
            <input type="text" id="input-contact-name" name="name" class="field-control" placeholder="Contoh: Budi Santoso" required maxlength="190" />
          </div>
          <div class="field-group">
            <label for="input-contact-phone">Telepon / WhatsApp</label>
            <input type="tel" id="input-contact-phone" name="phone" class="field-control" placeholder="08xxxx atau 62xxxx" maxlength="32" />
          </div>
          <div class="field-group">
            <label for="input-contact-email">Email (opsional)</label>
            <input type="email" id="input-contact-email" name="email" class="field-control" placeholder="nama@email.com" maxlength="190" />
          </div>
          <div class="field-group">
            <label for="input-contact-tags">Tags (pisahkan dengan koma)</label>
            <input type="text" id="input-contact-tags" name="tags" class="field-control" placeholder="customer, reseller" maxlength="500" />
          </div>
          <div class="field-group">
            <label for="input-contact-notes">Catatan (opsional)</label>
            <textarea id="input-contact-notes" name="notes" class="field-control" rows="2" maxlength="2000" placeholder="Catatan tambahan"></textarea>
          </div>
        </div>
        <div class="modal-foot" style="justify-content:flex-end;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-cancel-contact-modal">Batal</button>
          <button type="submit" class="btn-primary" id="btn-save-contact" style="background:#16a34a;border-color:#16a34a;">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Import -->
  <div class="modal-backdrop" id="import-modal" role="dialog" aria-modal="true" aria-labelledby="import-modal-title">
    <div class="modal-card" style="max-width:480px;">
      <div class="modal-head">
        <h3 id="import-modal-title">Import kontak</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-import-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="import-form">
        @csrf
        <div class="modal-body" style="gap:12px;">
          <p style="margin:0;font-size:12.5px;color:var(--muted-text);line-height:1.5;">
            Upload file <strong>.xlsx</strong> atau <strong>.csv</strong>. Baris pertama harus berupa header dengan kolom: <code>name</code>, <code>phone</code>, <code>email</code>, <code>tags</code>, <code>notes</code>.
            Kontak dengan nomor yang sudah ada akan diperbarui.
          </p>
          <div style="border:1px solid var(--border-subtle);border-radius:10px;padding:12px 14px;background:var(--surface-subtle,#f8fafc);">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px;">
              <span style="font-size:12.5px;font-weight:700;color:var(--heading);">Template import</span>
              <a href="{{ route('contacts.template') }}" class="btn-secondary" style="height:28px;padding:0 10px;font-size:12px;text-decoration:none;display:inline-flex;align-items:center;gap:5px;">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                <span>Download template</span>
              </a>
            </div>
            <div style="font-size:11.5px;color:var(--muted-text);line-height:1.6;">
              <div><strong style="color:var(--heading);">name</strong> (wajib) — nama kontak</div>
              <div><strong style="color:var(--heading);">phone</strong> — nomor WA, otomatis dinormalkan ke 62xx</div>
              <div><strong style="color:var(--heading);">email</strong> — email (opsional)</div>
              <div><strong style="color:var(--heading);">tags</strong> — pisahkan dengan titik koma, misal <code>customer;reguler</code></div>
              <div><strong style="color:var(--heading);">notes</strong> — catatan (opsional)</div>
            </div>
          </div>
          <div class="field-group">
            <label for="input-import-file">File</label>
            <input type="file" id="input-import-file" name="file" class="field-control" accept=".xlsx,.csv,.txt" required />
          </div>
          <div class="field-group">
            <label>Mode import</label>
            <div style="display:flex;gap:14px;font-size:13px;">
              <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                <input type="radio" name="mode" value="append" checked style="accent-color:#16a34a;" />
                Tambahkan (gabung)
              </label>
              <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                <input type="radio" name="mode" value="replace" style="accent-color:#dc2626;" />
                Ganti semua
              </label>
            </div>
          </div>
        </div>
        <div class="modal-foot" style="justify-content:flex-end;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-cancel-import-modal">Batal</button>
          <button type="submit" class="btn-primary" id="btn-run-import" style="background:#16a34a;border-color:#16a34a;">Import</button>
        </div>
      </form>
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

      const contactModal = document.getElementById('contact-modal');
      const importModal = document.getElementById('import-modal');
      const contactForm = document.getElementById('contact-form');

      const openContactModal = () => contactModal?.classList.add('open');
      const closeContactModal = () => contactModal?.classList.remove('open');
      const openImportModal = () => importModal?.classList.add('open');
      const closeImportModal = () => importModal?.classList.remove('open');

      const resetContactForm = () => {
        contactForm?.reset();
        document.getElementById('input-contact-id').value = '';
        document.getElementById('contact-modal-title').textContent = 'Tambah kontak';
      };

      document.getElementById('btn-open-create')?.addEventListener('click', () => { resetContactForm(); openContactModal(); });
      document.getElementById('btn-open-create-mobile')?.addEventListener('click', () => { resetContactForm(); openContactModal(); });
      document.querySelectorAll('.js-open-create').forEach((b) => b.addEventListener('click', () => { resetContactForm(); openContactModal(); }));
      document.getElementById('btn-close-contact-modal')?.addEventListener('click', closeContactModal);
      document.getElementById('btn-cancel-contact-modal')?.addEventListener('click', closeContactModal);
      contactModal?.addEventListener('click', (e) => { if (e.target === modal) closeContactModal(); });

      document.getElementById('btn-open-import')?.addEventListener('click', openImportModal);
      document.getElementById('btn-close-import-modal')?.addEventListener('click', closeImportModal);
      document.getElementById('btn-cancel-import-modal')?.addEventListener('click', closeImportModal);
      importModal?.addEventListener('click', (e) => { if (e.target === importModal) closeImportModal(); });

      const rowContactData = (id) => {
        const row = document.querySelector(`tr[data-contact-id="${id}"]`);
        if (! row) return null;
        const cells = row.querySelectorAll('td');
        const name = cells[1]?.querySelector('div')?.textContent?.trim() || '';
        const phone = cells[2]?.textContent?.trim() || '';
        const email = cells[3]?.textContent?.trim() || '';
        const tags = [...(cells[4]?.querySelectorAll('.contact-tag') || [])].map((t) => t.textContent.trim());
        return { name, phone: phone === '-' ? '' : phone.replace(/^\+/, ''), email: email === '-' ? '' : email, tags };
      };

      document.querySelectorAll('.js-edit-contact').forEach((btn) => {
        btn.addEventListener('click', () => {
          const id = btn.dataset.contactId;
          const data = rowContactData(id);
          if (! data) return;
          document.getElementById('input-contact-id').value = id;
          document.getElementById('input-contact-name').value = data.name;
          document.getElementById('input-contact-phone').value = data.phone;
          document.getElementById('input-contact-email').value = data.email;
          document.getElementById('input-contact-tags').value = data.tags.join(', ');
          document.getElementById('contact-modal-title').textContent = 'Edit kontak';
          openContactModal();
        });
      });

      contactForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = document.getElementById('input-contact-id').value;
        const fd = new FormData(contactForm);
        const body = {
          name: fd.get('name'),
          phone: fd.get('phone'),
          email: fd.get('email'),
          tags: fd.get('tags'),
          notes: fd.get('notes'),
        };
        const url = id ? `/contacts/${id}` : '/contacts';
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

      document.querySelectorAll('.js-delete-contact').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = btn.dataset.contactId;
          const r = await Swal.fire({ ...swalOpts, icon: 'warning', title: 'Hapus kontak?', text: 'Kontak ini akan dihapus permanen.', showCancelButton: true, confirmButtonText: 'Hapus', cancelButtonText: 'Batal' });
          if (! r.isConfirmed) return;
          const res = await fetch(`/contacts/${id}`, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
          if (res.ok) {
            window.location.reload();
          } else {
            Swal.fire({ ...swalOpts, icon: 'error', title: 'Gagal', text: 'Kontak tidak dapat dihapus.' });
          }
        });
      });

      const chkAll = document.getElementById('chk-all-contacts');
      const bulkBar = document.getElementById('bulk-actions-bar');
      const bulkCount = document.getElementById('bulk-count');
      const syncBulk = () => {
        const checked = document.querySelectorAll('.chk-contact:checked');
        bulkCount.textContent = checked.length;
        bulkBar.style.display = checked.length > 0 ? 'flex' : 'none';
      };
      chkAll?.addEventListener('change', () => {
        document.querySelectorAll('.chk-contact').forEach((c) => { c.checked = chkAll.checked; });
        syncBulk();
      });
      document.querySelectorAll('.chk-contact').forEach((c) => c.addEventListener('change', syncBulk));

      document.getElementById('btn-bulk-delete')?.addEventListener('click', async () => {
        const ids = [...document.querySelectorAll('.chk-contact:checked')].map((c) => c.value);
        if (ids.length === 0) return;
        const r = await Swal.fire({ ...swalOpts, icon: 'warning', title: `Hapus ${ids.length} kontak?`, text: 'Kontak terpilih akan dihapus permanen.', showCancelButton: true, confirmButtonText: 'Hapus', cancelButtonText: 'Batal' });
        if (! r.isConfirmed) return;
        const res = await fetch('/contacts/bulk', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ ids }),
        });
        if (res.ok) {
          window.location.reload();
        } else {
          Swal.fire({ ...swalOpts, icon: 'error', title: 'Gagal', text: 'Kontak terpilih tidak dapat dihapus.' });
        }
      });

      document.getElementById('import-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const form = e.currentTarget;
        const fd = new FormData(form);
        const btn = document.getElementById('btn-run-import');
        btn.disabled = true;
        btn.textContent = 'Mengimpor...';
        try {
          const res = await fetch('/contacts/import', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: fd });
          const json = await res.json().catch(() => ({}));
          if (res.ok && json.ok) {
            await Swal.fire({ ...swalOpts, icon: 'success', title: 'Import selesai', text: `${json.imported} kontak diimpor, ${json.skipped} baris dilewati.` });
            window.location.reload();
          } else {
            Swal.fire({ ...swalOpts, icon: 'error', title: 'Import gagal', text: json.message || 'File tidak dapat diproses.' });
          }
        } catch {
          Swal.fire({ ...swalOpts, icon: 'error', title: 'Import gagal', text: 'Terjadi kesalahan jaringan.' });
        } finally {
          btn.disabled = false;
          btn.textContent = 'Import';
        }
      });
    })();
  </script>
@endsection
