@extends('layouts.app')

@section('title', 'Knowledge Agent — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('agents.index') }}">Agent</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Knowledge</span>
@endsection

@section('content')
  <style>
    .kb-type-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 10px;
      margin-bottom: 14px;
    }
    .kb-type-btn {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 6px;
      padding: 12px 8px;
      border-radius: 10px;
      border: 1px solid var(--border, #cbd5e1);
      background: #fff;
      cursor: pointer;
      color: var(--heading);
      font-size: 12.5px;
      font-weight: 600;
      font-family: inherit;
    }
    .kb-type-btn.is-active {
      border-color: #16a34a;
      background: #f0fdf4;
      color: #15803d;
    }
  </style>

  <div style="margin-bottom:10px;">
    <a href="{{ route('agents.index') }}" style="font-size:13px;color:var(--muted-text);text-decoration:none;">&lsaquo; Agent</a>
  </div>

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div>
        <h1 class="section-title" style="font-size:20px;">Knowledge</h1>
        <p class="section-sub">FAQ, katalog, dan halaman web yang dicari agent sebelum menjawab pelanggan.</p>
      </div>
    </div>
    <button type="button" id="btn-open-kb-modal" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;background:#16a34a;border-color:#16a34a;">
      Tambah Knowledge
    </button>
  </div>

  @if ($items->isEmpty())
    <section class="card" style="padding:48px 20px;text-align:center;">
      <div style="font-size:15px;font-weight:700;color:var(--heading);margin-bottom:6px;">Belum ada Knowledge</div>
      <div style="font-size:13px;color:var(--muted-text);max-width:420px;margin:0 auto 16px;line-height:1.5;">
        Tambahkan FAQ, link halaman tokomu, atau file PDF/TXT/DOCX. Agent menjawab dari sini, bukan menebak.
      </div>
      <button type="button" class="btn-primary js-open-kb" style="background:#16a34a;border-color:#16a34a;">Tambah Knowledge</button>
      <div style="font-size:12px;color:var(--muted-text);margin-top:14px;">{{ $items->count() }} Knowledge &middot; {{ number_format($totalChars) }} karakter</div>
    </section>
  @else
    <section class="card" style="padding:0;overflow:hidden;">
      <div class="table-wrap">
        <table class="hidro-table">
          <thead>
            <tr>
              <th>Judul</th>
              <th>Tipe</th>
              <th>Isi / Sumber</th>
              <th>Karakter</th>
              <th style="text-align:right;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($items as $item)
              <tr>
                <td style="font-weight:600;color:var(--heading);">{{ $item->title }}</td>
                <td><span class="badge-type">{{ strtoupper($item->type) }}</span></td>
                <td style="max-width:340px;color:var(--muted-text);font-size:12.5px;">
                  {{ $item->source_url ?: ($item->original_filename ?: \Illuminate\Support\Str::limit($item->content, 110)) }}
                </td>
                <td style="font-size:12.5px;color:var(--muted-text);">{{ number_format($item->char_count) }}</td>
                <td style="text-align:right;">
                  <button type="button" class="btn-secondary js-delete-kb" data-kb-id="{{ $item->id }}" data-kb-title="{{ $item->title }}" style="height:28px;padding:0 10px;font-size:12px;color:#dc2626;">Hapus</button>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endif

  <!-- Modal Tambah Knowledge -->
  <div class="modal-backdrop" id="kb-modal" role="dialog" aria-modal="true">
    <div class="modal-card" style="max-width:480px;">
      <div class="modal-head">
        <div>
          <h3 style="margin:0;">Tambah Knowledge</h3>
          <div style="font-size:12px;color:var(--muted-text);margin-top:2px;">Agent mencari di sini sebelum menjawab pelanggan.</div>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-kb-modal">&times;</button>
      </div>
      <form id="kb-form" class="modal-body" style="gap:12px;">
        <div class="kb-type-grid">
          <button type="button" class="kb-type-btn is-active" data-kb-type="text">Teks</button>
          <button type="button" class="kb-type-btn" data-kb-type="link">Link</button>
          <button type="button" class="kb-type-btn" data-kb-type="file">File</button>
        </div>

        <div id="kb-fields-text">
          <div class="field-group" style="margin-bottom:10px;">
            <label for="kb-content">Isi</label>
            <textarea id="kb-content" rows="5" class="field-control" style="height:auto;padding:10px;" placeholder="Contoh: Pengiriman setiap hari Senin sampai Sabtu. COD tersedia untuk Jabodetabek."></textarea>
          </div>
          <div class="field-group">
            <label for="kb-title-text">Judul</label>
            <input type="text" id="kb-title-text" class="field-control" placeholder="Contoh: FAQ pengiriman" />
          </div>
        </div>

        <div id="kb-fields-link" style="display:none;">
          <div class="field-group" style="margin-bottom:10px;">
            <label for="kb-url">Link halaman</label>
            <input type="url" id="kb-url" class="field-control" placeholder="https://tokomu.com/faq" />
            <div style="font-size:11.5px;color:var(--muted-text);margin-top:4px;">Halaman publik https. Isi utamanya dibaca.</div>
          </div>
          <div class="field-group">
            <label for="kb-title-link">Judul (opsional)</label>
            <input type="text" id="kb-title-link" class="field-control" placeholder="Contoh: FAQ pengiriman" />
          </div>
        </div>

        <div id="kb-fields-file" style="display:none;">
          <div class="field-group" style="margin-bottom:10px;">
            <label for="kb-file">Pilih file</label>
            <input type="file" id="kb-file" accept=".pdf,.docx,.txt,.md,.csv" style="width:100%;font-size:13px;" />
            <div style="font-size:11.5px;color:var(--muted-text);margin-top:4px;">PDF, DOCX, TXT, Markdown, atau CSV. Maks. 20 MB.</div>
          </div>
          <div class="field-group">
            <label for="kb-title-file">Judul (opsional)</label>
            <input type="text" id="kb-title-file" class="field-control" placeholder="Contoh: FAQ pengiriman" />
          </div>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px;">
          <button type="button" class="btn-secondary" id="btn-cancel-kb">Batal</button>
          <button type="submit" id="btn-submit-kb" class="btn-primary" style="background:#16a34a;border-color:#16a34a;">Tambah</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    (() => {
      const modal = document.getElementById('kb-modal');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const swalClass = {
        popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html',
        actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary',
      };
      let activeType = 'text';

      const openKb = () => modal?.classList.add('open');
      const closeKb = () => modal?.classList.remove('open');
      document.getElementById('btn-open-kb-modal')?.addEventListener('click', openKb);
      document.querySelectorAll('.js-open-kb').forEach((b) => b.addEventListener('click', openKb));
      document.getElementById('btn-close-kb-modal')?.addEventListener('click', closeKb);
      document.getElementById('btn-cancel-kb')?.addEventListener('click', closeKb);

      document.querySelectorAll('.kb-type-btn').forEach((b) => {
        b.addEventListener('click', () => {
          document.querySelectorAll('.kb-type-btn').forEach((x) => x.classList.remove('is-active'));
          b.classList.add('is-active');
          activeType = b.dataset.kbType;
          document.getElementById('kb-fields-text').style.display = activeType === 'text' ? 'block' : 'none';
          document.getElementById('kb-fields-link').style.display = activeType === 'link' ? 'block' : 'none';
          document.getElementById('kb-fields-file').style.display = activeType === 'file' ? 'block' : 'none';
        });
      });

      document.getElementById('kb-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('btn-submit-kb');
        btn.disabled = true;
        btn.textContent = 'Menyimpan...';

        const fd = new FormData();
        fd.append('type', activeType);
        if (activeType === 'text') {
          fd.append('content', document.getElementById('kb-content').value.trim());
          fd.append('title', document.getElementById('kb-title-text').value.trim());
        } else if (activeType === 'link') {
          fd.append('url', document.getElementById('kb-url').value.trim());
          fd.append('title', document.getElementById('kb-title-link').value.trim());
        } else {
          const f = document.getElementById('kb-file').files[0];
          if (f) fd.append('file', f);
          fd.append('title', document.getElementById('kb-title-file').value.trim());
        }

        try {
          const r = await fetch('{{ route('agents.knowledge.store') }}', {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: fd,
          });
          const d = await r.json().catch(() => ({}));
          if (r.ok && d.ok) {
            window.location.reload();
          } else {
            Swal.fire({ icon: 'error', title: 'Gagal', text: d.message || 'Gagal menambahkan Knowledge.', buttonsStyling: false, customClass: swalClass });
          }
        } finally {
          btn.disabled = false;
          btn.textContent = 'Tambah';
        }
      });

      document.querySelectorAll('.js-delete-kb').forEach((b) => {
        b.addEventListener('click', async () => {
          const c = await Swal.fire({
            icon: 'warning',
            title: 'Hapus Knowledge?',
            text: `Yakin ingin menghapus "${b.dataset.kbTitle}"?`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (!c.isConfirmed) return;
          const r = await fetch(`{{ url('/agents/knowledge') }}/${b.dataset.kbId}`, {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          });
          if (r.ok) window.location.reload();
        });
      });
    })();
  </script>
@endsection
