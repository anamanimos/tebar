@extends('layouts.app')

@section('title', 'Buat Campaign DM Instagram — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('dm.index') }}">DM Instagram</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Buat Campaign</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:19px;font-weight:700;letter-spacing:-0.4px;color:var(--foreground);">Buat Campaign DM</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Pilih Grup Target &amp; Template</p>
    </div>
    <a href="{{ route('dm.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">Kembali</a>
  </header>
@endsection

@section('content')
  <style>
    .dm-create-layout {
      display: grid;
      grid-template-columns: 1fr;
      gap: 16px;
      align-items: start;
    }
    @media (min-width: 1024px) {
      .dm-create-layout {
        grid-template-columns: minmax(0, 1.55fr) minmax(290px, 1fr);
      }
      .dm-create-sidebar {
        position: sticky;
        top: 16px;
      }
    }
    .dm-var-pill {
      display: inline-flex;
      align-items: center;
      height: 24px;
      padding: 0 8px;
      border-radius: 6px;
      border: 1px solid var(--border);
      background: var(--surface-subtle);
      font-family: var(--font-mono);
      font-size: 11px;
      font-weight: 600;
      color: var(--primary);
      cursor: pointer;
    }
    .dm-var-pill:hover {
      background: var(--surface-blue-tint);
      border-color: var(--border-blue-tint);
    }
    .dm-summary-row {
      display: flex;
      justify-content: space-between;
      gap: 10px;
      padding: 8px 0;
      border-bottom: 1px solid var(--border-subtle);
      font-size: 12.5px;
    }
    .dm-summary-row:last-child {
      border-bottom: none;
    }
  </style>

  @include('dm._nav', ['subtitle' => 'Siapkan campaign DM baru dari Grup Target tersimpan, pilih akun pengirim Aiograpi, template pesan, serta batas aman.'])

  <div class="card" style="padding:14px 18px;margin-bottom:14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
    <div>
      <a href="{{ route('dm.index') }}" style="font-size:12px;font-weight:600;color:var(--primary);text-decoration:none;">&larr; Kembali ke Daftar Campaign DM</a>
      <h2 style="margin:4px 0 2px;font-size:18px;font-weight:800;color:var(--heading);">Buat Campaign DM Instagram</h2>
      <p style="margin:0;font-size:12px;color:var(--muted-text);">Target diambil otomatis dari akun yang sudah dicentang di dalam Grup Target pilihan Anda.</p>
    </div>
    <a href="{{ route('dm.targets.index') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">Kelola Grup Target</a>
  </div>

  @if (count($targetGroups) === 0)
    <div class="api-notice" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <span><strong>Belum ada Grup Target tersimpan.</strong> Lakukan riset target via keyword terlebih dahulu di halaman Grup Target sebelum membuat campaign.</span>
      </div>
      <a href="{{ route('dm.targets.index') }}" class="btn-primary" style="height:30px;padding:0 12px;font-size:12px;text-decoration:none;">Buka Grup Target</a>
    </div>
  @endif

  <div class="dm-create-layout">
    <!-- Kolom Kiri: Form Konfigurasi Campaign -->
    <div style="display:flex;flex-direction:column;gap:14px;">
      <!-- Card 1: Identitas, Grup Target & Pengirim -->
      <section class="card" style="padding:18px 20px;display:flex;flex-direction:column;gap:14px;">
        <div style="border-bottom:1px solid var(--border-subtle);padding-bottom:10px;">
          <h3 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">1. Identitas, Grup Target &amp; Pengirim</h3>
          <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Tentukan nama campaign, grup prospek, dan akun Instagram Aiograpi yang mengirim DM.</p>
        </div>

        <div class="field-group">
          <label for="dm-camp-name">Nama Campaign</label>
          <input type="text" id="dm-camp-name" class="field-control" placeholder="cth: Promo Konveksi Batch 1" />
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(230px, 1fr));gap:12px;">
          <div class="field-group">
            <div style="display:flex;align-items:center;justify-content:space-between;">
              <label for="dm-camp-group">Grup Target</label>
              <a href="{{ route('dm.targets.index') }}" style="font-size:11.5px;color:var(--primary);text-decoration:none;font-weight:600;">Riset Baru &rarr;</a>
            </div>
            <select id="dm-camp-group" class="field-control">
              <option value="">-- Pilih Grup Target --</option>
              @foreach ($targetGroups as $g)
                <option
                  value="{{ $g['id'] }}"
                  data-selected-count="{{ $g['selected_count'] }}"
                  data-keyword="{{ $g['keyword'] ?: '-' }}"
                  data-group-name="{{ $g['name'] }}"
                  {{ (int) ($preselectGroupId ?? 0) === (int) $g['id'] ? 'selected' : '' }}
                >
                  {{ $g['name'] }} ({{ $g['selected_count'] }} siap DM &middot; Keyword: {{ $g['keyword'] ?: '-' }})
                </option>
              @endforeach
            </select>
          </div>

          <div class="field-group">
            <label for="dm-camp-sender">Akun Pengirim (Aiograpi Only)</label>
            <select id="dm-camp-sender" class="field-control">
              @forelse ($senders as $s)
                <option value="{{ $s->id }}" data-sender-label="{{ '@'.($s->username ?: $s->session_name) }}" data-has-proxy="{{ !empty($s->proxy) ? '1' : '0' }}">
                  {{ '@'.($s->username ?: $s->session_name) }} &middot; {{ $s->display_name }} ({{ !empty($s->proxy) ? 'Proxy OK' : 'Tanpa Proxy!' }})
                </option>
              @empty
                <option value="">Belum ada akun Aiograpi aktif</option>
              @endforelse
            </select>
          </div>
        </div>

        <div id="dm-sender-proxy-warning" class="api-notice" style="display:none;background:var(--warning-bg);border-color:#fde68a;color:var(--warning-text);padding:10px 12px;">
          <div class="api-notice-left" style="align-items:flex-start;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;margin-top:2px;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <span style="font-size:12px;line-height:1.5;"><strong>Peringatan Keamanan IP:</strong> Akun pengirim terpilih belum memakai proxy residential/mobile khusus. Mengirim DM dari IP server datacenter jauh lebih rentan terkena <code>AccountSuspended / challenge_required</code>. Pasang proxy per akun di <a href="{{ route('akun.index') }}" style="color:inherit;text-decoration:underline;font-weight:700;">halaman Akun</a> &rarr; menu titik tiga &rarr; <em>Atur Proxy</em>.</span>
          </div>
        </div>
      </section>

      <!-- Card 2: Template & Varian Pesan DM -->
      <section class="card" style="padding:18px 20px;display:flex;flex-direction:column;gap:14px;">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;border-bottom:1px solid var(--border-subtle);padding-bottom:10px;flex-wrap:wrap;">
          <div>
            <h3 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">2. Template &amp; Varian Pesan DM</h3>
            <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Varian pesan diputar bergiliran (round-robin) agar pesan DM tidak monoton.</p>
          </div>
          <a href="{{ route('templates.index') }}" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;">Kelola Template</a>
        </div>

        <div class="field-group">
          <label for="dm-camp-template">Pilih Template Tersimpan</label>
          <select id="dm-camp-template" class="field-control">
            <option value="">Tulis Varian Pesan Kustom di Bawah</option>
            @foreach ($templates as $tpl)
              @php
                $tplVars = array_values(array_filter(is_array($tpl->variants) ? $tpl->variants : [], fn ($v) => is_string($v) && trim($v) !== ''));
              @endphp
              <option value="{{ $tpl->id }}" data-variants='@json($tplVars)'>
                {{ $tpl->name }} ({{ count($tplVars) }} varian)
              </option>
            @endforeach
          </select>
        </div>

        <div id="dm-camp-template-preview-box" style="display:none;padding:12px;border-radius:10px;background:var(--surface-subtle);border:1px solid var(--border);">
          <div style="font-size:12px;font-weight:700;color:var(--heading);margin-bottom:6px;">Varian dalam Template Terpilih:</div>
          <div id="dm-camp-template-variants-preview" style="display:flex;flex-direction:column;gap:6px;font-size:12px;color:var(--body);"></div>
        </div>

        <div id="dm-camp-custom-wrap" style="display:flex;flex-direction:column;gap:8px;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
            <span style="font-size:12.5px;font-weight:600;color:var(--heading);">Varian Teks DM Kustom</span>
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
              <button type="button" class="dm-var-pill" data-insert-var="@{{nama}}">+ nama</button>
              <button type="button" class="dm-var-pill" data-insert-var="@{{username}}">+ username</button>
              <button type="button" class="dm-var-pill" data-insert-var="@{{keyword}}">+ keyword</button>
              <button type="button" class="btn-secondary" id="btn-open-ai-dm-modal" style="height:26px;padding:0 9px;font-size:11.5px;color:var(--primary);border-color:var(--border-blue-tint);background:var(--surface-blue-tint);margin-left:2px;">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 4.5L18.5 9l-4.6 1.5L12 15l-1.9-4.5L5.5 9l4.6-1.5L12 3z"/><path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15z"/></svg>
                <span>Buat dengan AI</span>
              </button>
              <button type="button" class="filter-clear-link" id="btn-camp-add-variant" style="margin-left:4px;">+ Tambah Varian</button>
            </div>
          </div>
          <div id="dm-camp-variants-list" style="display:flex;flex-direction:column;gap:8px;">
            <div class="dm-variant-row" style="display:flex;gap:8px;align-items:flex-start;">
              <textarea class="field-control dm-camp-variant" style="flex:1;min-height:76px;padding:10px 12px;" placeholder="Halo Kak @{{nama}}, kami dari Seragam Malang..."></textarea>
              <button type="button" class="btn-icon js-remove-variant" title="Hapus varian" style="width:30px;height:30px;color:#dc2626;flex-shrink:0;margin-top:2px;">&times;</button>
            </div>
            <div class="dm-variant-row" style="display:flex;gap:8px;align-items:flex-start;">
              <textarea class="field-control dm-camp-variant" style="flex:1;min-height:76px;padding:10px 12px;" placeholder="Permisi @{{username}}, cek katalog terbaru kami ya..."></textarea>
              <button type="button" class="btn-icon js-remove-variant" title="Hapus varian" style="width:30px;height:30px;color:#dc2626;flex-shrink:0;margin-top:2px;">&times;</button>
            </div>
          </div>
        </div>
      </section>

      <!-- Card 3: Keamanan Akun & Jadwal Aktif -->
      <section class="card" style="padding:18px 20px;display:flex;flex-direction:column;gap:14px;">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;border-bottom:1px solid var(--border-subtle);padding-bottom:10px;flex-wrap:wrap;">
          <div>
            <h3 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">3. Batas Keamanan &amp; Jam Aktif</h3>
            <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Atur kecepatan kirim per jam/hari dan jeda acak antar-DM untuk mencegah pembatasan atau <code>challenge_required</code>.</p>
          </div>
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
            <button type="button" class="btn-secondary js-dm-preset" data-hourly="3" data-daily="12" data-min="180" data-max="360" style="height:28px;padding:0 10px;font-size:11.5px;">Mode Sangat Aman (Warm-Up)</button>
            <button type="button" class="btn-secondary js-dm-preset" data-hourly="5" data-daily="20" data-min="120" data-max="240" style="height:28px;padding:0 10px;font-size:11.5px;">Mode Normal</button>
          </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(175px, 1fr));gap:12px;">
          <div class="field-group">
            <label for="dm-camp-hourly">Batas DM / Jam</label>
            <input type="number" id="dm-camp-hourly" class="field-control" value="5" min="1" max="40" />
          </div>
          <div class="field-group">
            <label for="dm-camp-daily">Batas DM / Hari</label>
            <input type="number" id="dm-camp-daily" class="field-control" value="20" min="1" max="150" />
          </div>
          <div class="field-group">
            <label for="dm-camp-delay-min">Jeda Acak Min (detik)</label>
            <input type="number" id="dm-camp-delay-min" class="field-control" value="120" min="15" max="3600" />
          </div>
          <div class="field-group">
            <label for="dm-camp-delay-max">Jeda Acak Max (detik)</label>
            <input type="number" id="dm-camp-delay-max" class="field-control" value="240" min="15" max="3600" />
          </div>
          <div class="field-group">
            <label for="dm-camp-start-time">Jam Aktif Mulai (WIB)</label>
            <input type="time" id="dm-camp-start-time" class="field-control" value="08:00" />
          </div>
          <div class="field-group">
            <label for="dm-camp-end-time">Jam Aktif Selesai (WIB)</label>
            <input type="time" id="dm-camp-end-time" class="field-control" value="21:00" />
          </div>
        </div>

        <div style="display:flex;flex-direction:column;gap:10px;">
          <label style="display:inline-flex;align-items:center;gap:8px;font-size:12.5px;color:var(--body);cursor:pointer;">
            <input type="checkbox" id="dm-camp-skip-dmed" checked style="width:16px;height:16px;accent-color:var(--primary);" />
            <span>Otomatis lewati target yang sudah pernah di-DM oleh akun pengirim ini (beda akun / beda sesi / beda workspace tetap boleh)</span>
          </label>

          <div style="padding:11px 13px;border-radius:10px;border:1px solid var(--border);background:var(--surface-subtle);display:flex;flex-direction:column;gap:8px;">
            <label style="display:inline-flex;align-items:center;gap:8px;font-size:12.5px;font-weight:600;color:var(--heading);cursor:pointer;">
              <input type="checkbox" id="dm-camp-follow-before" style="width:16px;height:16px;accent-color:var(--primary);" />
              <span>Follow akun target terlebih dahulu sebelum mengirim DM (Opsional)</span>
            </label>
            <div id="dm-camp-follow-delay-wrap" style="display:none;align-items:center;gap:10px;flex-wrap:wrap;padding-left:24px;">
              <label for="dm-camp-follow-delay" style="font-size:12px;color:var(--body);">Jeda antara Follow &amp; DM:</label>
              <input type="number" id="dm-camp-follow-delay" class="field-control" value="5" min="0" max="30" style="width:82px;height:32px;font-size:12.5px;" />
              <span style="font-size:11.5px;color:var(--muted-text);">detik (disarankan 3&ndash;10 detik agar natural; masuk batas aksi aman Instagram).</span>
            </div>
          </div>

          <div style="padding:11px 13px;border-radius:10px;border:1px solid var(--border);background:var(--surface-subtle);display:flex;flex-direction:column;gap:8px;">
            <label style="display:inline-flex;align-items:center;gap:8px;font-size:12.5px;font-weight:600;color:var(--heading);cursor:pointer;">
              <input type="checkbox" id="dm-camp-like-before" style="width:16px;height:16px;accent-color:var(--primary);" />
              <span>Like beberapa postingan terakhir target secara acak sebelum DM (Opsional)</span>
            </label>
            <div id="dm-camp-like-options-wrap" style="display:none;flex-direction:column;gap:8px;padding-left:24px;">
              <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <label for="dm-camp-like-min" style="font-size:12px;color:var(--body);">Jumlah like acak:</label>
                <input type="number" id="dm-camp-like-min" class="field-control" value="1" min="1" max="10" style="width:68px;height:32px;font-size:12.5px;" />
                <span style="font-size:12px;color:var(--muted-text);">s/d</span>
                <input type="number" id="dm-camp-like-max" class="field-control" value="3" min="1" max="10" style="width:68px;height:32px;font-size:12.5px;" />
                <span style="font-size:12px;color:var(--body);">postingan, dipilih acak dari</span>
                <input type="number" id="dm-camp-like-pool" class="field-control" value="6" min="2" max="15" style="width:68px;height:32px;font-size:12.5px;" />
                <span style="font-size:12px;color:var(--body);">postingan terakhir.</span>
              </div>
              <span style="font-size:11.5px;color:var(--muted-text);">Sistem memilih secara acak jumlah maupun postingannya dari feed terbaru target (jeda 2&ndash;5 dtk antar like). Akun privat dilewati otomatis agar tidak error.</span>
            </div>
          </div>
        </div>
      </section>
    </div>

    <!-- Kolom Kanan: Ringkasan & Eksekusi -->
    <aside class="dm-create-sidebar card" style="padding:18px 20px;display:flex;flex-direction:column;gap:14px;">
      <div>
        <h3 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Ringkasan Campaign</h3>
        <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Cek konfigurasi sebelum disimpan atau dijalankan.</p>
      </div>

      <div>
        <div class="dm-summary-row">
          <span style="color:var(--muted-text);">Grup Target</span>
          <strong id="sum-group-name" style="color:var(--heading);text-align:right;">Belum dipilih</strong>
        </div>
        <div class="dm-summary-row">
          <span style="color:var(--muted-text);">Jumlah Akun Siap DM</span>
          <strong id="sum-target-count" style="color:var(--primary);">0 akun</strong>
        </div>
        <div class="dm-summary-row">
          <span style="color:var(--muted-text);">Pengirim (Aiograpi)</span>
          <strong id="sum-sender" class="font-mono" style="color:var(--heading);">-</strong>
        </div>
        <div class="dm-summary-row">
          <span style="color:var(--muted-text);">Batas Kirim</span>
          <strong id="sum-rate" style="color:var(--heading);">5/jam &middot; 20/hari</strong>
        </div>
        <div class="dm-summary-row">
          <span style="color:var(--muted-text);">Jeda Acak &amp; Jam WIB</span>
          <strong id="sum-delay" style="color:var(--heading);">120&ndash;240 dtk &middot; 08:00&ndash;21:00</strong>
        </div>
        <div class="dm-summary-row">
          <span style="color:var(--muted-text);">Follow Sebelum DM</span>
          <strong id="sum-follow-mode" style="color:var(--heading);">Tidak (Langsung DM)</strong>
        </div>
        <div class="dm-summary-row">
          <span style="color:var(--muted-text);">Like Post Sebelum DM</span>
          <strong id="sum-like-mode" style="color:var(--heading);">Tidak</strong>
        </div>
      </div>

      <div style="padding:12px;border-radius:10px;background:var(--surface-blue-tint);border:1px solid var(--border-blue-tint);">
        <div style="font-size:11.5px;font-weight:700;color:var(--primary);margin-bottom:4px;">Contoh Preview Pesan Pertama</div>
        <div id="sum-message-preview" style="font-size:12px;color:var(--heading);line-height:1.5;white-space:pre-line;">Tulis pesan atau pilih template untuk melihat preview...</div>
      </div>

      <div style="display:flex;flex-direction:column;gap:8px;padding-top:4px;">
        <button type="button" class="btn-primary" id="btn-dm-camp-start" style="height:40px;font-size:13.5px;justify-content:center;" {{ ($senders->isEmpty() || count($targetGroups) === 0) ? 'disabled' : '' }}>
          Mulai Campaign Sekarang
        </button>
        <button type="button" class="btn-secondary" id="btn-dm-camp-draft" style="height:38px;font-size:13px;justify-content:center;" {{ ($senders->isEmpty() || count($targetGroups) === 0) ? 'disabled' : '' }}>
          Simpan sebagai Draft
        </button>
      </div>
    </aside>
  </div>

  <!-- Modal Static: Buat Varian Teks DM dengan AI -->
  <div class="modal-backdrop" id="dm-ai-variants-modal" role="dialog" aria-modal="true" aria-labelledby="ai-dm-modal-title" data-backdrop="static">
    <div class="modal-card" style="max-width:520px;width:100%;">
      <div class="modal-head">
        <div>
          <h3 id="ai-dm-modal-title">Buat Varian Teks DM dengan AI</h3>
          <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Tuliskan konsep template DM yang diinginkan beserta jumlah variannya.</p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-ai-dm-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body" style="gap:12px;">
        <div class="field-group">
          <label for="ai-dm-prompt">Jelaskan Tujuan / Isi Pesan DM yang Diinginkan</label>
          <textarea id="ai-dm-prompt" class="field-control" style="min-height:115px;padding:10px 12px;resize:vertical;" placeholder="Contoh: Saya ingin menanyakan bagaimana cara mengajukan penawaran terkait seragam, bisakah minta kontak bagian yang mengurusi."></textarea>
          <span style="font-size:11.5px;color:var(--muted-text);">Cukup ceritakan maksudnya dengan bahasa biasa — AI akan langsung membuatkan beberapa variasi pesan DM siap kirim (bisa menyisipkan <code>@{{nama}}</code>, <code>@{{username}}</code>, atau <code>@{{keyword}}</code>).</span>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1.4fr;gap:10px;">
          <div class="field-group">
            <label for="ai-dm-count">Jumlah Varian</label>
            <input type="number" id="ai-dm-count" class="field-control" value="5" min="1" max="15" />
          </div>
          <div class="field-group">
            <label for="ai-dm-mode">Mode Pengisian</label>
            <select id="ai-dm-mode" class="field-control">
              <option value="replace">Ganti varian kustom saat ini</option>
              <option value="append">Tambahkan ke varian yang ada</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-foot" style="justify-content:space-between;">
        <button type="button" class="btn-secondary" id="btn-cancel-ai-dm-modal">Batal</button>
        <button type="button" class="btn-primary" id="btn-submit-ai-dm">Generate Varian AI</button>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const storeUrl = @json(route('api.dm.campaigns.store'));
      const aiVariantsUrl = @json(route('api.dm.ai_variants'));
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      const groupSel = document.getElementById('dm-camp-group');
      const senderSel = document.getElementById('dm-camp-sender');
      const tplSel = document.getElementById('dm-camp-template');
      const customWrap = document.getElementById('dm-camp-custom-wrap');
      const tplPreviewBox = document.getElementById('dm-camp-template-preview-box');
      const tplVariantsEl = document.getElementById('dm-camp-template-variants-preview');
      let lastFocusedVariant = document.querySelector('.dm-camp-variant');

      function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      function renderSample(text, keyword) {
        return String(text || '')
          .replace(/\{\{\s*nama\s*\}\}/gi, 'Budi Santoso')
          .replace(/\{\{\s*username\s*\}\}/gi, 'konveksi_malang')
          .replace(/\{\{\s*keyword\s*\}\}/gi, keyword || 'seragam');
      }

      function refreshSummary() {
        const gOpt = groupSel?.selectedOptions?.[0];
        const hasGroup = Boolean(groupSel?.value);
        const grpName = hasGroup ? (gOpt?.dataset?.groupName || gOpt?.textContent || '-') : 'Belum dipilih';
        const grpCnt = hasGroup ? Number(gOpt?.dataset?.selectedCount || 0) : 0;
        const grpKw = hasGroup ? (gOpt?.dataset?.keyword || 'seragam') : 'seragam';

        document.getElementById('sum-group-name').textContent = grpName;
        document.getElementById('sum-target-count').textContent = `${grpCnt} akun`;

        const sOpt = senderSel?.selectedOptions?.[0];
        document.getElementById('sum-sender').textContent = sOpt?.dataset?.senderLabel || '-';
        const proxyWarn = document.getElementById('dm-sender-proxy-warning');
        if (proxyWarn) {
          const hasSenderVal = Boolean(senderSel?.value);
          proxyWarn.style.display = hasSenderVal && sOpt?.dataset?.hasProxy === '0' ? 'flex' : 'none';
        }

        const hourly = document.getElementById('dm-camp-hourly')?.value || '5';
        const daily = document.getElementById('dm-camp-daily')?.value || '20';
        const dmin = document.getElementById('dm-camp-delay-min')?.value || '120';
        const dmax = document.getElementById('dm-camp-delay-max')?.value || '240';
        const st = document.getElementById('dm-camp-start-time')?.value || '08:00';
        const en = document.getElementById('dm-camp-end-time')?.value || '21:00';
        document.getElementById('sum-rate').textContent = `${hourly}/jam · ${daily}/hari`;
        document.getElementById('sum-delay').textContent = `${dmin}–${dmax} dtk · ${st}–${en}`;

        const followOn = Boolean(document.getElementById('dm-camp-follow-before')?.checked);
        const followDelayVal = Number(document.getElementById('dm-camp-follow-delay')?.value ?? 5);
        const followEl = document.getElementById('sum-follow-mode');
        if (followEl) {
          followEl.textContent = followOn ? `Ya (Follow → jeda ${followDelayVal} dtk → DM)` : 'Tidak (Langsung DM)';
          followEl.style.color = followOn ? 'var(--primary)' : 'var(--heading)';
        }

        const likeOn = Boolean(document.getElementById('dm-camp-like-before')?.checked);
        const likeMin = Number(document.getElementById('dm-camp-like-min')?.value || 1);
        const likeMax = Math.max(likeMin, Number(document.getElementById('dm-camp-like-max')?.value || 3));
        const likePool = Number(document.getElementById('dm-camp-like-pool')?.value || 6);
        const likeEl = document.getElementById('sum-like-mode');
        if (likeEl) {
          likeEl.textContent = likeOn ? `Ya (Acak ${likeMin}–${likeMax} dari ${likePool} post terakhir)` : 'Tidak';
          likeEl.style.color = likeOn ? 'var(--primary)' : 'var(--heading)';
        }

        let firstText = '';
        if (tplSel?.value) {
          const tplOpt = tplSel.selectedOptions?.[0];
          const vars = JSON.parse(tplOpt?.dataset?.variants || '[]');
          firstText = vars[0] || '';
        } else {
          const list = Array.from(document.querySelectorAll('.dm-camp-variant')).map((e) => e.value.trim()).filter(Boolean);
          firstText = list[0] || '';
        }
        document.getElementById('sum-message-preview').textContent = firstText
          ? renderSample(firstText, grpKw)
          : 'Tulis pesan atau pilih template untuk melihat preview...';
      }

      tplSel?.addEventListener('change', () => {
        const hasTpl = Boolean(tplSel.value);
        if (customWrap) customWrap.style.display = hasTpl ? 'none' : 'flex';
        if (tplPreviewBox && tplVariantsEl) {
          if (hasTpl) {
            const vars = JSON.parse(tplSel.selectedOptions?.[0]?.dataset?.variants || '[]');
            tplPreviewBox.style.display = 'block';
            tplVariantsEl.innerHTML = vars.map((v, i) => `<div style="padding:7px 10px;border-radius:7px;background:var(--surface);border:1px solid var(--border-subtle);"><strong>Varian ${i + 1}:</strong> ${esc(v)}</div>`).join('');
          } else {
            tplPreviewBox.style.display = 'none';
            tplVariantsEl.innerHTML = '';
          }
        }
        refreshSummary();
      });

      document.getElementById('dm-camp-variants-list')?.addEventListener('focusin', (e) => {
        if (e.target.classList.contains('dm-camp-variant')) {
          lastFocusedVariant = e.target;
        }
      });
      document.getElementById('dm-camp-variants-list')?.addEventListener('input', refreshSummary);

      document.querySelectorAll('[data-insert-var]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const ta = lastFocusedVariant || document.querySelector('.dm-camp-variant');
          if (!ta) return;
          const token = btn.getAttribute('data-insert-var') || '';
          const pos = ta.selectionStart ?? ta.value.length;
          ta.value = ta.value.slice(0, pos) + token + ta.value.slice(pos);
          ta.focus();
          refreshSummary();
        });
      });

      function appendVariantRow(value, focusIt) {
        const list = document.getElementById('dm-camp-variants-list');
        if (!list) return null;
        const row = document.createElement('div');
        row.className = 'dm-variant-row';
        row.style.cssText = 'display:flex;gap:8px;align-items:flex-start;';
        const ta = document.createElement('textarea');
        ta.className = 'field-control dm-camp-variant';
        ta.style.cssText = 'flex:1;min-height:76px;padding:10px 12px;';
        ta.placeholder = 'Tulis varian teks pesan DM lainnya...';
        ta.value = value || '';
        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'btn-icon js-remove-variant';
        del.title = 'Hapus varian';
        del.style.cssText = 'width:30px;height:30px;color:#dc2626;flex-shrink:0;margin-top:2px;';
        del.innerHTML = '&times;';
        row.appendChild(ta);
        row.appendChild(del);
        list.appendChild(row);
        if (focusIt) ta.focus();
        return ta;
      }

      document.getElementById('dm-camp-variants-list')?.addEventListener('click', (e) => {
        const rm = e.target.closest('.js-remove-variant');
        if (!rm) return;
        const allRows = document.querySelectorAll('#dm-camp-variants-list .dm-variant-row');
        if (allRows.length <= 1) {
          const onlyTa = allRows[0]?.querySelector('textarea');
          if (onlyTa) onlyTa.value = '';
        } else {
          rm.closest('.dm-variant-row')?.remove();
        }
        refreshSummary();
      });

      document.getElementById('btn-camp-add-variant')?.addEventListener('click', () => {
        appendVariantRow('', true);
      });

      // Modal AI Varian Teks DM
      const aiModal = document.getElementById('dm-ai-variants-modal');
      const aiModalCard = aiModal?.querySelector('.modal-card');
      function openAiModal() {
        aiModal?.classList.add('open');
        setTimeout(() => document.getElementById('ai-dm-prompt')?.focus(), 50);
      }
      function closeAiModal() { aiModal?.classList.remove('open'); }
      document.getElementById('btn-open-ai-dm-modal')?.addEventListener('click', openAiModal);
      document.getElementById('btn-close-ai-dm-modal')?.addEventListener('click', closeAiModal);
      document.getElementById('btn-cancel-ai-dm-modal')?.addEventListener('click', closeAiModal);
      aiModal?.addEventListener('click', (e) => {
        if (e.target === aiModal && aiModalCard) {
          aiModalCard.classList.remove('dm-static-nudge');
          void aiModalCard.offsetWidth;
          aiModalCard.classList.add('dm-static-nudge');
        }
      });

      document.getElementById('btn-submit-ai-dm')?.addEventListener('click', async () => {
        const prompt = document.getElementById('ai-dm-prompt')?.value.trim() || '';
        const count = Number(document.getElementById('ai-dm-count')?.value || 5);
        const mode = document.getElementById('ai-dm-mode')?.value || 'replace';
        const keyword = groupSel?.selectedOptions?.[0]?.dataset?.keyword || '';

        if (prompt.length < 5) {
          return Swal.fire({ icon: 'warning', title: 'Prompt Terlalu Singkat', text: 'Tuliskan deskripsi template DM minimal 5 karakter.', buttonsStyling: false, customClass: swalClass });
        }
        if (count < 1 || count > 15) {
          return Swal.fire({ icon: 'warning', title: 'Jumlah Tidak Valid', text: 'Masukkan jumlah varian antara 1 sampai 15.', buttonsStyling: false, customClass: swalClass });
        }

        const btn = document.getElementById('btn-submit-ai-dm');
        if (btn) { btn.disabled = true; btn.textContent = 'Membuat dengan AI...'; }

        try {
          const r = await fetch(aiVariantsUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ prompt, count, keyword }),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok || !Array.isArray(d.variants) || d.variants.length === 0) {
            throw new Error(d.message || 'Gagal menghasilkan varian teks DM dari AI.');
          }

          const list = document.getElementById('dm-camp-variants-list');
          if (list && mode === 'replace') {
            list.innerHTML = '';
          }
          d.variants.forEach((txt) => appendVariantRow(txt, false));
          lastFocusedVariant = document.querySelector('.dm-camp-variant');
          refreshSummary();
          closeAiModal();
          Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: `${d.variants.length} varian DM berhasil dibuat AI`, showConfirmButton: false, timer: 2500, customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' } });
        } catch (err) {
          Swal.fire({ icon: 'error', title: 'Gagal Membuat Varian AI', text: err.message, buttonsStyling: false, customClass: swalClass });
        } finally {
          if (btn) { btn.disabled = false; btn.textContent = 'Generate Varian AI'; }
        }
      });

      document.getElementById('dm-camp-follow-before')?.addEventListener('change', (e) => {
        const wrap = document.getElementById('dm-camp-follow-delay-wrap');
        if (wrap) wrap.style.display = e.target.checked ? 'flex' : 'none';
        refreshSummary();
      });
      document.getElementById('dm-camp-follow-delay')?.addEventListener('input', refreshSummary);

      document.getElementById('dm-camp-like-before')?.addEventListener('change', (e) => {
        const wrap = document.getElementById('dm-camp-like-options-wrap');
        if (wrap) wrap.style.display = e.target.checked ? 'flex' : 'none';
        refreshSummary();
      });
      ['dm-camp-like-min', 'dm-camp-like-max', 'dm-camp-like-pool'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', refreshSummary);
      });

      ['dm-camp-group', 'dm-camp-sender', 'dm-camp-hourly', 'dm-camp-daily', 'dm-camp-delay-min', 'dm-camp-delay-max', 'dm-camp-start-time', 'dm-camp-end-time'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', refreshSummary);
        document.getElementById(id)?.addEventListener('input', refreshSummary);
      });

      document.querySelectorAll('.js-dm-preset').forEach((btn) => {
        btn.addEventListener('click', () => {
          const hourlyEl = document.getElementById('dm-camp-hourly');
          const dailyEl = document.getElementById('dm-camp-daily');
          const minEl = document.getElementById('dm-camp-delay-min');
          const maxEl = document.getElementById('dm-camp-delay-max');
          if (hourlyEl) hourlyEl.value = btn.dataset.hourly || '5';
          if (dailyEl) dailyEl.value = btn.dataset.daily || '20';
          if (minEl) minEl.value = btn.dataset.min || '120';
          if (maxEl) maxEl.value = btn.dataset.max || '240';
          refreshSummary();
        });
      });

      async function submitCampaign(startNow) {
        const name = document.getElementById('dm-camp-name')?.value.trim() || '';
        const groupId = Number(groupSel?.value || 0);
        const senderId = Number(senderSel?.value || 0);
        const tplId = tplSel?.value ? Number(tplSel.value) : null;
        const variants = Array.from(document.querySelectorAll('.dm-camp-variant')).map((e) => e.value.trim()).filter(Boolean);

        if (!name || !groupId || !senderId) {
          return Swal.fire({ icon: 'warning', title: 'Lengkapi Form', text: 'Nama campaign, Grup Target, dan Akun Aiograpi pengirim wajib diisi.', buttonsStyling: false, customClass: swalClass });
        }
        if (!tplId && variants.length === 0) {
          return Swal.fire({ icon: 'warning', title: 'Isi Pesan DM', text: 'Pilih template atau tulis minimal 1 varian pesan DM.', buttonsStyling: false, customClass: swalClass });
        }

        const startBtn = document.getElementById('btn-dm-camp-start');
        const draftBtn = document.getElementById('btn-dm-camp-draft');
        if (startBtn) startBtn.disabled = true;
        if (draftBtn) draftBtn.disabled = true;

        const payload = {
          name,
          target_group_id: groupId,
          sender_connection_id: senderId,
          wa_template_id: tplId,
          message_variants: tplId ? [] : variants,
          hourly_limit: Number(document.getElementById('dm-camp-hourly')?.value || 5),
          daily_limit: Number(document.getElementById('dm-camp-daily')?.value || 20),
          delay_min_seconds: Number(document.getElementById('dm-camp-delay-min')?.value || 120),
          delay_max_seconds: Number(document.getElementById('dm-camp-delay-max')?.value || 240),
          active_hours_start: document.getElementById('dm-camp-start-time')?.value || '08:00',
          active_hours_end: document.getElementById('dm-camp-end-time')?.value || '21:00',
          skip_already_dmed: Boolean(document.getElementById('dm-camp-skip-dmed')?.checked),
          follow_before_dm: Boolean(document.getElementById('dm-camp-follow-before')?.checked),
          follow_delay_seconds: Number(document.getElementById('dm-camp-follow-delay')?.value ?? 5),
          like_before_dm: Boolean(document.getElementById('dm-camp-like-before')?.checked),
          like_posts_min: Number(document.getElementById('dm-camp-like-min')?.value || 1),
          like_posts_max: Number(document.getElementById('dm-camp-like-max')?.value || 3),
          like_recent_pool: Number(document.getElementById('dm-camp-like-pool')?.value || 6),
          start_now: startNow,
        };

        try {
          const r = await fetch(storeUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) throw new Error(d.message || 'Gagal menyimpan campaign.');
          window.location.href = d.detail_url || @json(route('dm.index'));
        } catch (err) {
          Swal.fire({ icon: 'error', title: 'Gagal', text: err.message, buttonsStyling: false, customClass: swalClass });
          if (startBtn) startBtn.disabled = false;
          if (draftBtn) draftBtn.disabled = false;
        }
      }

      document.getElementById('btn-dm-camp-draft')?.addEventListener('click', () => submitCampaign(false));
      document.getElementById('btn-dm-camp-start')?.addEventListener('click', () => submitCampaign(true));

      refreshSummary();
    })();
  </script>
@endsection
