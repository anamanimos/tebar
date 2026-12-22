@extends('layouts.app')

@section('title', 'Akun Terhubung — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Akun Terhubung</span>
@endsection

@section('mobile-header')
  @php
    $accounts = $payload['accounts'] ?? [];
    $activeCount = count(array_filter($accounts, fn ($a) => $a['status'] === 'active'));
  @endphp
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Akun</h1>
      <div style="display:flex;align-items:center;gap:6px;margin-top:4px;">
        <span class="badge-type">/v1/accounts</span>
        <span class="badge-status connected">
          <span class="dot"></span>
          <span id="mobile-connected-text">{{ $activeCount }} terhubung</span>
        </span>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:8px;">
      <button type="button" class="btn-icon" id="btn-sync-mobile" title="Muat ulang">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>
      </button>
      <button type="button" class="btn-primary" data-open-api-modal>
        <span>API Key</span>
      </button>
    </div>
  </header>
@endsection

@section('content')
  @php
    $accounts = $payload['accounts'] ?? [];
    $total = count($accounts);
    $activeCount = count(array_filter($accounts, fn ($a) => $a['status'] === 'active'));
  @endphp

  <!-- Section Header promoted to replace duplicate page title + action buttons -->
  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Daftar Akun Terhubung</h1>
          <span class="badge-type" id="table-count-pill">{{ $total }} akun</span>
        </div>
        <p class="section-sub" id="table-summary">Menampilkan {{ $total }} dari {{ $total }} akun &middot; Sumber: {{ $payload['endpoint'] }}</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:10px;">
      <span style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--success-text);">
        <span style="width:7px;height:7px;border-radius:9999px;background:var(--success-dot);"></span>
        <span id="section-ratio-text">{{ $activeCount }}/{{ $total }} terhubung</span>
      </span>
      <button type="button" class="btn-primary" id="btn-open-connect-modal" style="height:32px;padding:0 13px;font-size:12.5px;">
        <span>+ Hubungkan akun</span>
      </button>
      <a href="{{ route('akun.export') }}" class="btn-secondary" style="height:32px;padding:0 11px;font-size:12px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        <span>CSV</span>
      </a>
    </div>
  </div>

  <!-- API Status Notice (shown when in unconfigured mode or when live API returns an error) -->
  @if ($payload['source'] === 'live_error' && $payload['error'])
    <div class="api-notice is-error" role="alert">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span>
          <strong>Gagal memuat dari <code>{{ $payload['endpoint'] }}</code></strong> —
          <code>{{ $payload['error']['code'] }}</code>: {{ $payload['error']['message'] }}
        </span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Perbarui API Key</button>
    </div>
  @elseif ($payload['source'] === 'unconfigured')
    <div class="api-notice">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <span>
          Belum ada <code>TEBAR_API_KEY</code>. Isi di file <code>.env</code> atau klik <strong>Set API Key</strong> untuk mengambil akun langsung dari <code>GET {{ $payload['endpoint'] }}</code>.
        </span>
      </div>
      <button type="button" class="btn-secondary" style="height:30px;font-size:12px;" data-open-api-modal>Set API Key</button>
    </div>
  @endif

  <!-- Standard Filter Bar & Multiselect Modal -->
  @include('partials.filter-toolbar', [
    'searchId' => 'search-akun',
    'searchPlaceholder' => 'Cari nama atau @username...',
    'modalTitle' => 'Filter Daftar Akun',
  ])

  <!-- Account Table Card -->
  <section class="card">
    <div class="table-wrap">
      <table class="hidro-table" id="accounts-table" @if($total === 0) style="display:none;" @endif>
        <thead>
          <tr>
            <th class="sortable" data-sort="display_name">
              <span class="th-inner">
                <span>Akun</span>
                <span class="sort-indicator" data-sort-icon="display_name">&#8597;</span>
              </span>
            </th>
            <th class="sortable" data-sort="platform">
              <span class="th-inner">
                <span>Platform</span>
                <span class="sort-indicator" data-sort-icon="platform">&#8597;</span>
              </span>
            </th>
            <th class="sortable" data-sort="connected_ts">
              <span class="th-inner">
                <span>Terhubung Sejak</span>
                <span class="sort-indicator" data-sort-icon="connected_ts">&#8597;</span>
              </span>
            </th>
            <th class="sortable" data-sort="status">
              <span class="th-inner">
                <span>Status</span>
                <span class="sort-indicator" data-sort-icon="status">&#8597;</span>
              </span>
            </th>
            <th class="col-actions" aria-label="Aksi"></th>
          </tr>
        </thead>
        <tbody id="accounts-tbody">
          @foreach ($accounts as $acc)
            <tr>
              <td>
                <div class="akun-cell">
                  <div class="akun-avatar">
                    <img src="{{ $acc['avatar_url'] }}" alt="Avatar {{ $acc['display_name'] }}" onerror="this.onerror=null;this.src='{{ $acc['fallback_avatar'] }}';" />
                  </div>
                  <div class="akun-info">
                    <span class="akun-name">{{ $acc['display_name'] }}</span>
                    <span class="akun-username">{{ $acc['username'] }}</span>
                  </div>
                </div>
              </td>
              <td>
                <span class="platform-badge">
                  <span>{{ $acc['platform_label'] }}</span>
                </span>
              </td>
              <td>
                <div class="connected-date">{{ $acc['connected_at_formatted'] }}</div>
                <div class="connected-ago">{{ $acc['connected_at_relative'] }}</div>
              </td>
              <td>
                <span class="badge-status {{ $acc['badge_class'] }}">
                  <span class="dot"></span>
                  <span>{{ $acc['status_label'] }}</span>
                </span>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <div class="empty-state" id="accounts-empty" @if($total > 0) hidden @endif>
        <strong>{{ $payload['source'] === 'unconfigured' ? 'Belum ada koneksi Tebar API' : ($payload['source'] === 'live_error' ? 'Gagal memuat data akun' : 'Tidak ada akun ditemukan') }}</strong>
        <span>
          @if ($payload['source'] === 'unconfigured')
            Klik tombol <strong>Hubungkan API Key</strong> atau isi <code>TEBAR_API_KEY</code> di <code>.env</code> untuk memuat daftar akun dari <code>GET {{ $payload['endpoint'] }}</code>.
          @else
            Tidak ada akun yang cocok dengan filter atau belum ada akun sosial terhubung.
          @endif
        </span>
      </div>
    </div>

    <div class="table-footer">
      <span id="table-footer-count">{{ $total }} dari {{ $total }} akun ditampilkan</span>
      <span class="font-mono" id="last-updated-label">Diperbarui {{ $payload['fetched_at'] }}</span>
    </div>
  </section>

  <!-- Modal Hubungkan Akun Baru (Khusus WhatsApp + Hubungkan lewat Link) -->
  <div class="modal-backdrop" id="connect-account-modal" role="dialog" aria-modal="true" aria-labelledby="connect-account-title">
    <div class="modal-card" style="max-width:540px;">
      <div class="modal-head">
        <h3 id="connect-account-title">Hubungkan akun baru</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-connect-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <!-- Step 1: Pilih Platform / Opsi Link -->
      @php
        $hasActiveWaForNewsletter = collect($payload['accounts'] ?? [])->contains(function ($a) {
            return ($a['platform'] ?? '') === 'whatsapp'
                && ($a['provider'] ?? '') === 'gowa_whatsapp'
                && ($a['status'] ?? '') === 'active';
        });
      @endphp
      <div class="modal-body" id="connect-step-1" style="gap:14px;">
        <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(150px, 1fr));gap:10px;">
          <button type="button" id="btn-choose-wa-direct" style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:18px 14px;border:1px solid var(--border);border-radius:12px;background:var(--surface, #fff);cursor:pointer;text-align:center;transition:border-color .15s, box-shadow .15s;">
            <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WhatsApp" style="width:38px;height:38px;border-radius:9999px;object-fit:cover;box-shadow:0 2px 6px rgba(0,0,0,0.08);" />
            <div>
              <strong style="display:block;font-size:13.5px;color:var(--heading);">WhatsApp</strong>
              <span style="font-size:11.5px;color:var(--muted-text);">Scan QR / Pairing</span>
            </div>
          </button>
          <button type="button" id="btn-choose-wa-newsletter" {{ $hasActiveWaForNewsletter ? '' : 'disabled' }} title="{{ $hasActiveWaForNewsletter ? 'Pilih WA Newsletter' : 'Hubungkan akun WhatsApp terlebih dahulu' }}" style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:18px 14px;border:1px solid var(--border);border-radius:12px;background:var(--surface, #fff);cursor:{{ $hasActiveWaForNewsletter ? 'pointer' : 'not-allowed' }};opacity:{{ $hasActiveWaForNewsletter ? '1' : '0.45' }};text-align:center;transition:border-color .15s, box-shadow .15s;">
            <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WA Newsletter" style="width:38px;height:38px;border-radius:9999px;object-fit:cover;box-shadow:0 2px 6px rgba(0,0,0,0.08);" />
            <div>
              <strong style="display:block;font-size:13.5px;color:var(--heading);">WA Newsletter</strong>
              <span style="font-size:11.5px;color:var(--muted-text);">{{ $hasActiveWaForNewsletter ? 'Channel Admin' : 'Butuh WA Terhubung' }}</span>
            </div>
          </button>
        </div>

        <button type="button" id="btn-open-remote-link-step" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 15px;border:1px solid var(--border);border-radius:12px;background:var(--surface-subtle, #f8fafc);cursor:pointer;text-align:left;width:100%;">
          <div style="display:flex;align-items:flex-start;gap:10px;">
            <span style="color:var(--muted-text);margin-top:2px;">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
            </span>
            <div>
              <div style="font-size:13px;font-weight:600;color:var(--heading);">Akunnya login di HP atau komputer lain?</div>
              <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">Kirim link ke perangkat itu, atau ke klienmu. Akun terhubung tanpa perlu login ke Tebar di sana.</div>
            </div>
          </div>
          <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
        </button>
      </div>

      <!-- Step 2a: Hubungkan WhatsApp Langsung (QR / Pairing / Ambil dari GOWA untuk Admin) -->
      <div class="modal-body" id="connect-step-wa-qr" style="gap:14px;" hidden>
        <div id="wa-qr-init-box">
          <div style="display:flex;align-items:center;gap:12px;padding:12px 14px;border:1px solid var(--border);border-radius:12px;background:var(--surface-subtle, #f8fafc);margin-bottom:14px;">
            <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WhatsApp" style="width:40px;height:40px;border-radius:9999px;object-fit:cover;flex-shrink:0;" />
            <div style="min-width:0;">
              <div style="font-size:14px;font-weight:700;color:var(--heading);">Hubungkan Akun WhatsApp</div>
              <div style="font-size:12px;color:var(--muted-text);margin-top:2px;">
                Nama akun otomatis mengikuti workspace <strong style="color:var(--heading);">{{ $workspaceContext['active_name'] ?? 'Workspace Utama' }}</strong>.
              </div>
            </div>
          </div>

          <div style="display:grid;grid-template-columns:{{ auth()->user()?->isAdmin() ? '1fr 1fr' : '1fr' }};gap:10px;margin-bottom:14px;">
            <button type="button" id="btn-wa-generate-qr" style="display:flex;flex-direction:column;align-items:flex-start;gap:4px;padding:14px;border:1.5px solid var(--primary);border-radius:12px;background:rgba(29,78,216,0.04);cursor:pointer;text-align:left;">
              <strong style="font-size:13px;color:var(--primary);">Tambah Baru (Scan QR)</strong>
              <span style="font-size:11.5px;color:var(--muted-text);line-height:1.4;">Buat sesi baru lalu scan QR atau pairing nomor HP.</span>
            </button>
            @if (auth()->user()?->isAdmin())
              <button type="button" id="btn-wa-pick-existing" style="display:flex;flex-direction:column;align-items:flex-start;gap:4px;padding:14px;border:1px solid var(--border);border-radius:12px;background:var(--surface, #fff);cursor:pointer;text-align:left;">
                <strong style="font-size:13px;color:var(--heading);">Ambil dari Akun GOWA</strong>
                <span style="font-size:11.5px;color:var(--muted-text);line-height:1.4;">Pilih device yang sudah aktif di server GOWA.</span>
              </button>
            @endif
          </div>

          <div style="display:flex;justify-content:flex-start;">
            <button type="button" class="btn-secondary" data-connect-back>Kembali</button>
          </div>
        </div>

        @if (auth()->user()?->isAdmin())
        <div id="wa-existing-box" hidden>
          <div style="margin-bottom:8px;">
            <strong style="font-size:13.5px;color:var(--heading);">Pilih Device dari Server GOWA</strong>
            <div style="font-size:12px;color:var(--muted-text);margin-top:2px;">Device akan ditautkan ke workspace <strong style="color:var(--heading);">{{ $workspaceContext['active_name'] ?? 'Workspace Utama' }}</strong>.</div>
          </div>
          <div id="wa-existing-list" style="max-height:310px;overflow-y:auto;display:flex;flex-direction:column;"></div>
          <div style="display:flex;justify-content:flex-start;margin-top:14px;padding-top:12px;border-top:1px solid var(--border-subtle);">
            <button type="button" class="btn-secondary" id="btn-wa-back-to-init">Kembali</button>
          </div>
        </div>
        @endif

        <div id="wa-qr-display-box" hidden style="text-align:center;">
          <div style="padding:14px;border:1px dashed var(--border);border-radius:12px;background:var(--surface-subtle, #f8fafc);">
            <img id="wa-qr-image" src="" alt="QR Code WhatsApp" style="max-width:220px;width:100%;height:auto;border-radius:8px;background:#fff;padding:6px;border:1px solid var(--border);" />
            <div id="wa-qr-status-text" style="margin-top:8px;font-size:12px;color:var(--muted-text);">Scan QR dari WhatsApp &rarr; Perangkat Tertaut...</div>
          </div>
          <div style="margin-top:10px;display:flex;gap:6px;align-items:center;">
            <input type="text" id="wa-pair-phone-input" class="field-control" style="height:34px;font-size:12px;" placeholder="Atau pairing nomor HP (0812...)" />
            <button type="button" class="btn-secondary" id="btn-wa-request-pair" style="height:34px;padding:0 12px;font-size:12px;white-space:nowrap;">Minta Kode</button>
          </div>
          <div id="wa-pair-code-box" style="margin-top:8px;font-size:13.5px;font-weight:700;color:#047857;" hidden></div>
          <div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px;">
            <button type="button" class="btn-secondary" data-connect-back>Kembali</button>
            <button type="button" class="btn-secondary" id="btn-wa-refresh-qr">Muat Ulang QR</button>
          </div>
        </div>
        <div class="form-error-box" id="wa-connect-error" hidden></div>
      </div>

      <!-- Step 2b: Hubungkan Lewat Link (Komputer / HP Lain) -->
      <div class="modal-body" id="connect-step-link" style="gap:14px;" hidden>
        <div>
          <h4 style="margin:0 0 6px;font-size:14.5px;color:var(--heading);">Hubungkan lewat link</h4>
          <p style="margin:0 0 8px;font-size:12.5px;color:var(--muted-text);line-height:1.5;">
            Untuk akun yang login di HP atau komputer lain, atau milik klienmu. Buka link di perangkat itu, pilih platform, lalu beri izin. Tidak perlu login ke Tebar di sana.
          </p>
          <p style="margin:0;font-size:12.5px;color:var(--body);">
            Akunnya masuk ke workspace <strong id="connect-link-ws-name">{{ $workspaceContext['active_name'] ?? 'Workspace Utama' }}</strong>.
          </p>
        </div>

        <div class="field-group">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
            <label style="margin:0;">Platform</label>
          </div>
          <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(108px, 1fr));gap:8px;">
            <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;padding:12px 10px;border:1.5px solid #15803d;border-radius:12px;background:#f0fdf4;color:#15803d;">
              <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WhatsApp" style="width:28px;height:28px;border-radius:9999px;object-fit:cover;" />
              <span style="font-size:12px;font-weight:600;">WhatsApp</span>
            </div>
          </div>
        </div>

        <div id="connect-link-result-box" hidden style="padding:10px 12px;border:1px solid var(--border);border-radius:10px;background:var(--surface-subtle, #f8fafc);">
          <div style="font-size:11.5px;color:var(--muted-text);margin-bottom:6px;">Salin &amp; kirim link ini ke perangkat tujuan (berlaku 24 jam):</div>
          <div style="display:flex;gap:6px;">
            <input type="text" id="connect-link-url-input" class="field-control font-mono" style="height:34px;font-size:12px;" readonly />
            <button type="button" class="btn-secondary" id="btn-copy-connect-link" style="height:34px;padding:0 12px;font-size:12px;">Salin</button>
          </div>
        </div>

        <div class="form-error-box" id="connect-link-error" hidden></div>

        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:4px;">
          <button type="button" class="btn-secondary" data-connect-back>Kembali</button>
          <button type="button" class="btn-primary" id="btn-create-connect-link">Buat link</button>
        </div>
      </div>
    </div>
  </div>

  <div class="action-dropdown-menu" id="akun-row-action-menu" role="menu"></div>

  <!-- Modal Pindahkan Akun ke Workspace Lain -->
  <div class="modal-backdrop" id="move-account-modal" role="dialog" aria-modal="true" aria-labelledby="move-account-title">
    <div class="modal-card" style="max-width:460px;">
      <div class="modal-head">
        <h3 id="move-account-title">Pindahkan Akun</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-move-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="move-account-form">
        <div class="modal-body" style="gap:14px;">
          <p style="margin:0;font-size:12.5px;color:var(--muted-text);line-height:1.45;">
            Cek dulu apa yang ikut pindah dan apa yang tetap di workspace ini.
          </p>
          <div class="field-group">
            <label for="move-account-ws-select">Ke workspace</label>
            <select id="move-account-ws-select" class="field-control" required></select>
          </div>
          <div style="padding:13px 14px;border:1px solid var(--border);border-radius:12px;background:var(--surface-subtle, #f8fafc);display:flex;flex-direction:column;gap:10px;">
            <div>
              <div style="font-size:11.5px;color:var(--muted-text);margin-bottom:2px;">Ikut pindah</div>
              <div style="font-size:13px;font-weight:500;color:var(--heading);">Sesi &amp; koneksi WhatsApp &middot; nomor telepon terhubung</div>
            </div>
            <div>
              <div style="font-size:11.5px;color:var(--muted-text);margin-bottom:2px;">Tetap di workspace ini</div>
              <div style="font-size:13px;font-weight:500;color:var(--heading);">Draft, galeri media &amp; riwayat jadwal workspace asal</div>
            </div>
          </div>
          <div class="form-error-box" id="move-account-error" hidden></div>
        </div>
        <div class="modal-foot">
          <button type="submit" class="btn-primary" id="btn-submit-move-account">Pindahkan</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    window.__TEBAR_WA_CONNECT_URL__ = @json(route('api.whatsapp.connect'));
    window.__TEBAR_WA_GOWA_DEVICES_URL__ = @json(route('api.whatsapp.gowa-devices'));
    window.__TEBAR_WA_ATTACH_URL__ = @json(route('api.whatsapp.attach-existing'));
    window.__TEBAR_WA_BASE__ = @json(url('/api/whatsapp'));
    window.__TEBAR_WA_DELETE_BASE__ = @json(url('/whatsapp/connections'));
    window.__TEBAR_CONNECT_INVITE_URL__ = @json(route('api.connect-invites.store'));
    window.__TEBAR_MOVE_ACCOUNT_BASE__ = @json(url('/workspace/move-account'));
    window.__TEBAR_WORKSPACES_LIST__ = @json($workspacesList ?? ($workspaceContext['workspaces'] ?? []));
    window.__TEBAR_ACTIVE_WORKSPACE_ID__ = @json($payload['profile_id'] ?? ($workspaceContext['active_id'] ?? ''));
    window.__TEBAR_WA_NEWSLETTERS_AVAILABLE_URL__ = @json(route('api.whatsapp.newsletters.available'));
    window.__TEBAR_WA_NEWSLETTERS_STORE_URL__ = @json(route('api.whatsapp.newsletters.store'));
  </script>

  <script>
    (() => {
      const btnNl = document.getElementById('btn-choose-wa-newsletter');
      const step1 = document.getElementById('connect-step-1');
      if (!btnNl || !step1) return;

      const modalBodyWrap = step1.parentElement;
      const nlStep = document.createElement('div');
      nlStep.id = 'connect-step-newsletter';
      nlStep.className = 'modal-body';
      nlStep.style.display = 'none';
      nlStep.style.gap = '12px';
      nlStep.innerHTML = `
        <div style="font-size:13px;color:var(--muted-text);">Pilih WA Newsletter yang Anda kelola (Admin/Owner) untuk dihubungkan ke workspace ini:</div>
        <div id="wa-newsletter-list" style="display:flex;flex-direction:column;gap:8px;max-height:280px;overflow-y:auto;"></div>
        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px;">
          <button type="button" class="btn btn-secondary" id="btn-nl-back">Kembali</button>
          <button type="button" class="btn btn-primary" id="btn-nl-done">Selesai</button>
        </div>
      `;
      modalBodyWrap.appendChild(nlStep);

      const nlList = nlStep.querySelector('#wa-newsletter-list');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

      async function loadNewsletters() {
        nlList.innerHTML = '<div style="font-size:13px;color:var(--muted-text);padding:12px 0;">Memuat daftar newsletter dari GOWA...</div>';
        try {
          const res = await fetch(window.__TEBAR_WA_NEWSLETTERS_AVAILABLE_URL__, { headers: { Accept: 'application/json' } });
          const data = await res.json();
          const items = data.newsletters || [];
          if (!items.length) {
            nlList.innerHTML = '<div style="font-size:13px;color:var(--muted-text);padding:12px 0;">Tidak ditemukan newsletter dengan role Admin/Owner pada perangkat WA yang aktif.</div>';
            return;
          }
          nlList.innerHTML = items.map((item, idx) => `
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
              <div style="display:flex;align-items:center;gap:10px;min-width:0;">
                ${item.avatar_url
                  ? `<img src="${item.avatar_url}" alt="" style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0;">`
                  : `<div style="width:34px;height:34px;border-radius:50%;background:#e2e8f0;color:#334155;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">${(item.name || 'N').charAt(0).toUpperCase()}</div>`
                }
                <div style="min-width:0;">
                  <div style="font-size:13px;font-weight:600;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${item.name}</div>
                  <div style="font-size:11.5px;color:var(--muted-text);">${item.device_label} · ${item.role}</div>
                </div>
              </div>
              <button type="button" class="btn ${item.already_added ? 'btn-secondary' : 'btn-primary'} btn-sm" data-nl-idx="${idx}" ${item.already_added ? 'disabled' : ''}>
                ${item.already_added ? 'Sudah terhubung' : 'Hubungkan'}
              </button>
            </div>
          `).join('');

          nlList.querySelectorAll('[data-nl-idx]').forEach((b) => {
            b.addEventListener('click', async () => {
              const item = items[Number(b.dataset.nlIdx)];
              if (!item) return;
              b.disabled = true;
              b.textContent = 'Menghubungkan...';
              const saveRes = await fetch(window.__TEBAR_WA_NEWSLETTERS_STORE_URL__, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({
                  connection_id: item.connection_id,
                  newsletter_jid: item.newsletter_jid,
                  name: item.name,
                  avatar_url: item.avatar_url || null,
                }),
              });
              if (saveRes.ok) {
                b.className = 'btn btn-secondary btn-sm';
                b.textContent = 'Sudah terhubung';
              } else {
                const err = await saveRes.json().catch(() => ({}));
                alert(err.message || 'Gagal menghubungkan newsletter.');
                b.disabled = false;
                b.textContent = 'Hubungkan';
              }
            });
          });
        } catch {
          nlList.innerHTML = '<div style="font-size:13px;color:#dc2626;padding:12px 0;">Gagal memuat daftar newsletter.</div>';
        }
      }

      btnNl.addEventListener('click', () => {
        if (btnNl.disabled) return;
        step1.style.display = 'none';
        nlStep.style.display = 'flex';
        loadNewsletters();
      });

      nlStep.querySelector('#btn-nl-back').addEventListener('click', () => {
        nlStep.style.display = 'none';
        step1.style.display = 'flex';
      });

      nlStep.querySelector('#btn-nl-done').addEventListener('click', () => {
        window.location.reload();
      });
    })();
  </script>
@endsection
