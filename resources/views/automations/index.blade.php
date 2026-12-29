@extends('layouts.app')

@section('title', 'Automation — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Automation</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;color:var(--foreground);">Automation</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Aturan otomatis per platform</p>
    </div>
    <button type="button" class="btn-secondary js-sync-webhooks" style="height:32px;padding:0 11px;font-size:12px;">Sync Status</button>
  </header>
@endsection

@section('content')
  <style>
    .auto-platform-tabs {
      display: flex;
      align-items: center;
      gap: 6px;
      border-bottom: 1px solid var(--border);
      margin-bottom: 16px;
      overflow-x: auto;
      padding-bottom: 1px;
    }
    .auto-platform-tab {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 9px 14px;
      font-size: 13px;
      font-weight: 600;
      color: var(--muted-text);
      background: transparent;
      border: none;
      border-bottom: 2px solid transparent;
      cursor: pointer;
      white-space: nowrap;
      transition: all 140ms ease;
    }
    .auto-platform-tab:hover {
      color: var(--heading);
    }
    .auto-platform-tab.is-active {
      color: var(--primary);
      border-bottom-color: var(--primary);
    }
    .auto-switch {
      position: relative;
      display: inline-block;
      width: 40px;
      height: 22px;
      flex-shrink: 0;
    }
    .auto-switch input { opacity: 0; width: 0; height: 0; }
    .auto-switch-slider {
      position: absolute;
      cursor: pointer;
      inset: 0;
      background: #cbd5e1;
      border-radius: 999px;
      transition: .2s;
    }
    .auto-switch-slider:before {
      content: "";
      position: absolute;
      height: 16px;
      width: 16px;
      left: 3px;
      bottom: 3px;
      background: #fff;
      border-radius: 50%;
      transition: .2s;
      box-shadow: 0 1px 2px rgba(0, 0, 0, .2);
    }
    .auto-switch input:checked + .auto-switch-slider {
      background: #16a34a;
    }
    .auto-switch input:checked + .auto-switch-slider:before {
      transform: translateX(18px);
    }
    .auto-grid-2 {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
      gap: 14px;
      margin-bottom: 16px;
    }
    .auto-card-head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      padding-bottom: 12px;
      border-bottom: 1px solid var(--border-subtle);
    }
    .auto-card-foot {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding-top: 10px;
      border-top: 1px solid var(--border-subtle);
      flex-wrap: wrap;
    }
    .auto-panel[hidden] {
      display: none !important;
    }
  </style>

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Automation</h1>
          <span class="badge-type">Opt-In per Platform</span>
        </div>
        <p class="section-sub">Kelola aturan balasan dan interaksi otomatis berdasarkan masing-masing platform di workspace aktif.</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <a href="{{ route('akun.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">Kelola Akun</a>
      <button type="button" class="btn-secondary js-sync-webhooks" style="height:32px;padding:0 12px;font-size:12px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>
        <span>Sync Status Server</span>
      </button>
    </div>
  </div>

  <!-- Platform Switcher Tabs -->
  <nav class="auto-platform-tabs" role="tablist" aria-label="Platform Automation">
    <button type="button" class="auto-platform-tab {{ $activePlatform === 'instagram' ? 'is-active' : '' }}" data-auto-platform="instagram">
      <span>Instagram (Aiograpi)</span>
      <span class="badge-type" style="font-size:11px;padding:1px 7px;">{{ $igConnections->count() }} akun</span>
    </button>
    <button type="button" class="auto-platform-tab {{ $activePlatform === 'whatsapp' ? 'is-active' : '' }}" data-auto-platform="whatsapp">
      <span>WhatsApp (GOWA)</span>
      <span class="badge-type" style="font-size:11px;padding:1px 7px;">{{ $waConnections->count() }} akun</span>
    </button>
  </nav>

  <!-- PLATFORM 1: INSTAGRAM (AIOGRAPI) -->
  <div id="auto-panel-instagram" class="auto-panel" @if($activePlatform !== 'instagram') hidden @endif>
    <div class="api-notice" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <span style="font-size:12px;">
          <strong>Opt-In Webhook Aiograpi:</strong> Webhook DM Realtime &amp; Pemantau Follower Baru <strong>mati secara default</strong>. Hanya aktif ketika Anda menyalakan toggle di bawah. Callback TEBAR: <code class="font-mono">{{ $webhookUrl }}</code>
        </span>
      </div>
      @if (!($remoteStatus['ok'] ?? false))
        <span class="badge-status offline" title="{{ $remoteStatus['message'] ?? '' }}">Aiograpi Offline / Cek Pengaturan</span>
      @else
        <span class="badge-status connected"><span class="dot"></span><span>Status Tersinkron</span></span>
      @endif
    </div>

    @if ($igConnections->isEmpty())
      <section class="card" style="padding:28px 20px;text-align:center;">
        <strong style="font-size:14px;color:var(--heading);display:block;margin-bottom:4px;">Belum ada akun Instagram Aiograpi di workspace ini</strong>
        <p style="margin:0 0 14px;font-size:12.5px;color:var(--muted-text);">Hubungkan akun Instagram lewat Session ID atau Session JSON terlebih dahulu untuk menyalakan Auto DM Follower Baru dan Auto Respon DM.</p>
        <a href="{{ route('akun.index') }}" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;text-decoration:none;">Hubungkan Akun Instagram</a>
      </section>
    @else
      @foreach ($igConnections as $conn)
        @php
          $handle = '@'.($conn->username ?: $conn->session_name);
          $remoteSess = $remoteStatus['by_session'][$conn->session_name] ?? ['realtime' => [], 'followers' => []];

          $flRule = $rulesMap[$conn->id.':new_follower'] ?? null;
          $flRemoteOn = ! empty($remoteSess['followers']['enabled']);
          $flEffectiveOn = $flRule ? (bool) $flRule->is_enabled : $flRemoteOn;
          $flVariants = is_array($flRule?->message_variants) ? implode("\n", $flRule->message_variants) : "Halo Kak @{{nama}}, terima kasih sudah follow {$handle}! Ada yang bisa kami bantu?";

          $rtRule = $rulesMap[$conn->id.':auto_reply_dm'] ?? null;
          $rtRemoteOn = ! empty($remoteSess['realtime']['enabled']);
          $rtEffectiveOn = $rtRule ? (bool) $rtRule->is_enabled : $rtRemoteOn;
          $rtVariants = is_array($rtRule?->message_variants) ? implode("\n", $rtRule->message_variants) : "Halo Kak @{{nama}}, terima kasih sudah menghubungi {$handle}. Admin kami akan segera membalas atau balas cepat ketik pertanyaan Kakak ya!";
          $rtKeywords = is_array($rtRule?->keyword_filters) ? implode(', ', $rtRule->keyword_filters) : '';
        @endphp

        <div class="card" style="padding:16px 18px;margin-bottom:16px;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
            <div style="display:flex;align-items:center;gap:10px;">
              <div class="ws-row-initial" style="width:38px;height:38px;font-size:14px;">{{ strtoupper(substr(ltrim($handle, '@'), 0, 1)) }}</div>
              <div>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <strong style="font-size:15px;color:var(--heading);">{{ $handle }}</strong>
                  @if ($conn->status === 'active')
                    <span class="badge-status connected"><span class="dot"></span><span>Sesi Aktif</span></span>
                  @else
                    <span class="badge-status offline"><span class="dot"></span><span>Perlu Cek Sesi</span></span>
                  @endif
                  <span class="badge-type font-mono">{{ $conn->session_name }}</span>
                </div>
                <div style="font-size:12px;color:var(--muted-text);">{{ $conn->display_name }} &middot; {{ !empty($conn->proxy) ? 'Proxy Terpasang' : 'Tanpa Proxy (Disarankan pasang proxy di /akun)' }}</div>
              </div>
            </div>
            <a href="{{ route('dm.index') }}" class="btn-secondary" style="height:30px;padding:0 11px;font-size:12px;text-decoration:none;">Campaign Broadcast DM</a>
          </div>

          <div class="auto-grid-2" style="margin-bottom:0;">
            <!-- Feature 1: Auto DM Follower Baru -->
            <form class="card js-ig-auto-form" data-conn-id="{{ $conn->id }}" data-type="new_follower" style="padding:14px 16px;display:flex;flex-direction:column;gap:11px;background:var(--surface-subtle);">
              <div class="auto-card-head">
                <div>
                  <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                    <strong style="font-size:14px;color:var(--heading);">Auto DM Follower Baru</strong>
                    <span class="badge-type font-mono">follower.new</span>
                  </div>
                  <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">Otomatis mengirim DM sambutan ketika ada akun baru yang mem-follow {{ $handle }}.</div>
                </div>
                <label class="auto-switch" title="Aktifkan / Matikan pemantau follower baru">
                  <input type="checkbox" class="js-auto-toggle" name="is_enabled" {{ $flEffectiveOn ? 'checked' : '' }} />
                  <span class="auto-switch-slider"></span>
                </label>
              </div>

              <div style="display:grid;grid-template-columns:repeat(3, minmax(0, 1fr));gap:8px;">
                <div class="field-group">
                  <label>Interval Cek (menit)</label>
                  <input type="number" name="interval_minutes" class="field-control" value="{{ (int) ($flRule?->interval_minutes ?? 60) }}" min="5" max="1440" style="height:34px;" />
                </div>
                <div class="field-group">
                  <label>Cek Terakhir (akun)</label>
                  <input type="number" name="fetch_amount" class="field-control" value="{{ (int) ($flRule?->fetch_amount ?? 50) }}" min="10" max="200" style="height:34px;" />
                </div>
                <div class="field-group">
                  <label>Template (opsional)</label>
                  <select name="wa_template_id" class="field-control" style="height:34px;">
                    <option value="">Teks Kustom</option>
                    @foreach ($templates as $tpl)
                      <option value="{{ $tpl->id }}" {{ (int) ($flRule?->wa_template_id ?? 0) === (int) $tpl->id ? 'selected' : '' }}>{{ $tpl->name }}</option>
                    @endforeach
                  </select>
                </div>
              </div>

              <div class="field-group">
                <label>Pesan Sambutan Follower Baru (1 baris = 1 varian rolling)</label>
                <textarea name="message_variants_text" class="field-control" style="min-height:76px;padding:8px 10px;resize:vertical;">{{ $flVariants }}</textarea>
                <span style="font-size:11px;color:var(--muted-text);">Variabel: <code>@{{nama}}</code>, <code>@{{username}}</code>, <code>@{{akun}}</code>.</span>
              </div>

              <div style="display:flex;flex-direction:column;gap:5px;font-size:12px;color:var(--body);">
                <label style="display:inline-flex;align-items:center;gap:7px;cursor:pointer;">
                  <input type="checkbox" name="seed_existing" {{ ($flRule ? $flRule->seed_existing : true) ? 'checked' : '' }} style="width:15px;height:15px;accent-color:var(--primary);" />
                  <span><code>seed_existing</code>: Catat follower lama saat start awal (hanya DM follower yang benar-benar baru)</span>
                </label>
                <label style="display:inline-flex;align-items:center;gap:7px;cursor:pointer;">
                  <input type="checkbox" name="skip_already_dmed" {{ ($flRule ? $flRule->skip_already_dmed : true) ? 'checked' : '' }} style="width:15px;height:15px;accent-color:var(--primary);" />
                  <span>Lewati akun yang sudah pernah di-DM sebelumnya di workspace ini</span>
                </label>
              </div>

              @if ($flRule?->last_error)
                <div style="padding:7px 10px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:11.5px;">{{ $flRule->last_error }}</div>
              @endif

              <div class="auto-card-foot">
                <span style="font-size:11.5px;color:var(--muted-text);" class="js-rule-status-label">
                  Server Aiograpi: <strong>{{ $flRemoteOn ? 'Aktif' : 'Nonaktif' }}</strong>
                  @if ($flRule?->last_triggered_at)
                    &middot; Terakhir: {{ $flRule->last_triggered_at->setTimezone('Asia/Jakarta')->format('d M H:i') }} WIB
                  @endif
                </span>
                <button type="submit" class="btn-primary" style="height:32px;padding:0 13px;font-size:12px;">Simpan Aturan</button>
              </div>
            </form>

            <!-- Feature 2: Auto Respon DM Masuk (Realtime MQTT) -->
            <form class="card js-ig-auto-form" data-conn-id="{{ $conn->id }}" data-type="auto_reply_dm" style="padding:14px 16px;display:flex;flex-direction:column;gap:11px;background:var(--surface-subtle);">
              <div class="auto-card-head">
                <div>
                  <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                    <strong style="font-size:14px;color:var(--heading);">Auto Respon DM Masuk</strong>
                    <span class="badge-type font-mono">dm.message &middot; MQTT</span>
                  </div>
                  <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">Membalas DM masuk secara real-time memakai Agent AI (+ Knowledge) atau Template Teks.</div>
                </div>
                <label class="auto-switch" title="Aktifkan / Matikan listener DM realtime">
                  <input type="checkbox" class="js-auto-toggle" name="is_enabled" {{ $rtEffectiveOn ? 'checked' : '' }} />
                  <span class="auto-switch-slider"></span>
                </label>
              </div>

              <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                <div class="field-group">
                  <label>Mode Balasan</label>
                  <select name="reply_mode" class="field-control js-rt-reply-mode" style="height:34px;">
                    <option value="template" {{ ($rtRule?->reply_mode ?? 'template') === 'template' ? 'selected' : '' }}>Teks / Template Rolling</option>
                    <option value="agent" {{ ($rtRule?->reply_mode ?? '') === 'agent' ? 'selected' : '' }}>Agent AI (CS Otomatis)</option>
                  </select>
                </div>
                <div class="field-group">
                  <label>Cooldown per Pengirim (menit)</label>
                  <input type="number" name="cooldown_minutes" class="field-control" value="{{ (int) ($rtRule?->cooldown_minutes ?? 30) }}" min="0" max="1440" style="height:34px;" />
                </div>
              </div>

              <div class="field-group js-rt-agent-wrap" style="{{ ($rtRule?->reply_mode ?? 'template') === 'agent' ? '' : 'display:none;' }}">
                <label>Pilih Agent AI Pembalas</label>
                <select name="agent_id" class="field-control" style="height:34px;">
                  <option value="">-- Pilih Agent --</option>
                  @foreach ($agents as $ag)
                    <option value="{{ $ag->id }}" {{ (int) ($rtRule?->agent_id ?? 0) === (int) $ag->id ? 'selected' : '' }}>
                      {{ $ag->name }} ({{ $ag->is_active ? 'Aktif' : 'Nonaktif' }})
                    </option>
                  @endforeach
                </select>
              </div>

              <div class="js-rt-template-wrap" style="{{ ($rtRule?->reply_mode ?? 'template') === 'agent' ? 'display:none;' : 'display:flex;flex-direction:column;gap:8px;' }}">
                <div class="field-group">
                  <label>Template Tersimpan (opsional)</label>
                  <select name="wa_template_id" class="field-control" style="height:34px;">
                    <option value="">Teks Kustom</option>
                    @foreach ($templates as $tpl)
                      <option value="{{ $tpl->id }}" {{ (int) ($rtRule?->wa_template_id ?? 0) === (int) $tpl->id ? 'selected' : '' }}>{{ $tpl->name }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="field-group">
                  <label>Teks Auto Respon (1 baris = 1 varian rolling)</label>
                  <textarea name="message_variants_text" class="field-control" style="min-height:66px;padding:8px 10px;resize:vertical;">{{ $rtVariants }}</textarea>
                </div>
              </div>

              <div class="field-group">
                <label>Filter Kata Kunci Pemicu (opsional, pisahkan koma &mdash; kosong = balas semua DM)</label>
                <input type="text" name="keyword_filters_text" class="field-control" value="{{ $rtKeywords }}" placeholder="cth: harga, katalog, pesan, order" style="height:34px;" />
              </div>

              <label style="display:inline-flex;align-items:center;gap:7px;font-size:12px;color:var(--body);cursor:pointer;">
                <input type="checkbox" name="ignore_self" {{ ($rtRule ? $rtRule->ignore_self : true) ? 'checked' : '' }} style="width:15px;height:15px;accent-color:var(--primary);" />
                <span><code>ignore_self</code>: Abaikan DM keluar dari akun sendiri agar tidak terjadi loop</span>
              </label>

              @if ($rtRule?->last_error)
                <div style="padding:7px 10px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:11.5px;">{{ $rtRule->last_error }}</div>
              @endif

              <div class="auto-card-foot">
                <span style="font-size:11.5px;color:var(--muted-text);" class="js-rule-status-label">
                  Server Aiograpi: <strong>{{ $rtRemoteOn ? 'Aktif' : 'Nonaktif' }}</strong>
                  @if ($rtRule?->last_triggered_at)
                    &middot; Terakhir: {{ $rtRule->last_triggered_at->setTimezone('Asia/Jakarta')->format('d M H:i') }} WIB
                  @endif
                </span>
                <button type="submit" class="btn-primary" style="height:32px;padding:0 13px;font-size:12px;">Simpan Aturan</button>
              </div>
            </form>
          </div>
        </div>
      @endforeach
    @endif

    <!-- Log Eksekusi Automation Instagram -->
    <div style="margin-top:6px;">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px;flex-wrap:wrap;">
        <h3 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Riwayat Eksekusi Automation Instagram</h3>
        <span style="font-size:12px;color:var(--muted-text);">Menampilkan hingga 60 aktivitas webhook terbaru</span>
      </div>

      @include('partials.filter-toolbar', [
        'searchId' => 'search-ig-auto-logs',
        'searchPlaceholder' => 'Cari @username, isi DM masuk, atau balasan...',
        'modalTitle' => 'Filter Log Automation Instagram',
      ])

      <section class="card">
        <div class="table-wrap">
          <table class="hidro-table" id="ig-auto-logs-table" @if($logs->isEmpty()) style="display:none;" @endif>
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Event &amp; Akun</th>
                <th>Target / Pengirim</th>
                <th>Pesan Masuk &rarr; Balasan</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="ig-auto-logs-tbody">
              @foreach ($logs as $log)
                @php
                  $evLabel = $log->event_type === 'follower.new' ? 'Follower Baru' : 'DM Masuk';
                  $accLabel = $log->connection ? '@'.($log->connection->username ?: $log->connection->session_name) : '-';
                  $actorLabel = $log->actor_username ? '@'.ltrim($log->actor_username, '@') : ($log->actor_ig_user_id ?: '-');
                @endphp
                <tr
                  data-search="{{ strtolower($accLabel.' '.$actorLabel.' '.($log->incoming_text ?? '').' '.($log->reply_text ?? '')) }}"
                  data-event="{{ $log->event_type }}"
                  data-status="{{ $log->status }}"
                >
                  <td style="font-size:11.5px;color:var(--muted-text);white-space:nowrap;">{{ $log->executed_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</td>
                  <td>
                    <span class="badge-type">{{ $evLabel }}</span>
                    <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">{{ $accLabel }}</div>
                  </td>
                  <td>
                    <strong style="font-size:12.5px;color:var(--heading);">{{ $actorLabel }}</strong>
                  </td>
                  <td style="max-width:340px;font-size:12px;">
                    @if ($log->incoming_text)
                      <div style="color:var(--muted-text);">In: {{ $log->incoming_text }}</div>
                    @endif
                    @if ($log->reply_text)
                      <div style="color:var(--heading);margin-top:2px;">Out: {{ $log->reply_text }}</div>
                    @endif
                    @if ($log->error_message)
                      <div style="color:#b91c1c;font-size:11px;margin-top:2px;">{{ $log->error_message }}</div>
                    @endif
                  </td>
                  <td>
                    @if ($log->status === 'sent')
                      <span class="badge-status connected"><span class="dot"></span><span>Terkirim</span></span>
                    @elseif ($log->status === 'failed')
                      <span class="badge-status offline"><span class="dot"></span><span>Gagal</span></span>
                    @else
                      <span class="badge-type">{{ ucfirst($log->status) }}</span>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>

          <div class="empty-state" id="ig-auto-logs-empty" @if($logs->isNotEmpty()) hidden @endif>
            <strong>Belum ada riwayat webhook Automation Instagram</strong>
            <span>Aktifkan <strong>Auto DM Follower Baru</strong> atau <strong>Auto Respon DM Masuk</strong> di atas untuk mulai memproses event otomatis.</span>
          </div>
        </div>
        <div class="table-footer">
          <span id="ig-auto-logs-footer-count">{{ $logs->count() }} log ditampilkan</span>
          <span class="font-mono">Webhook: /webhooks/aiograpi</span>
        </div>
      </section>
    </div>
  </div>

  <!-- PLATFORM 2: WHATSAPP (GOWA) -->
  <div id="auto-panel-whatsapp" class="auto-panel" @if($activePlatform !== 'whatsapp') hidden @endif>
    <section class="card" style="padding:18px 20px;">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
        <div>
          <h3 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Auto Respon WhatsApp (Agent AI &amp; GOWA)</h3>
          <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Menampilkan perangkat WhatsApp di workspace ini beserta Agent AI yang otomatis membalas pesan masuk.</p>
        </div>
        <a href="{{ route('agents.index') }}" class="btn-primary" style="height:32px;padding:0 13px;font-size:12px;text-decoration:none;">Kelola Agent AI</a>
      </div>

      @if ($waConnections->isEmpty())
        <div class="empty-state" style="padding:26px 14px;">
          <strong>Belum ada akun WhatsApp GOWA terhubung</strong>
          <span>Hubungkan perangkat WhatsApp di halaman Akun lalu pasang Agent AI untuk auto-reply pesan masuk.</span>
        </div>
      @else
        <div class="table-wrap">
          <table class="hidro-table">
            <thead>
              <tr>
                <th>Perangkat WhatsApp</th>
                <th>Status Koneksi</th>
                <th>Agent Auto-Respon Terpasang</th>
                <th style="text-align:right;">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($waConnections as $wa)
                @php
                  $matchedAgents = $agents->filter(fn ($a) => in_array((int) $wa->id, array_map('intval', $a->wa_connection_ids ?? []), true));
                @endphp
                <tr>
                  <td>
                    <strong style="color:var(--heading);">{{ $wa->display_name ?: $wa->device_id }}</strong>
                    <div class="font-mono" style="font-size:11.5px;color:var(--muted-text);">{{ $wa->phone ?: $wa->device_id }}</div>
                  </td>
                  <td>
                    @if ($wa->status === 'connected')
                      <span class="badge-status connected"><span class="dot"></span><span>Terhubung</span></span>
                    @else
                      <span class="badge-status offline"><span class="dot"></span><span>{{ ucfirst($wa->status ?: 'Offline') }}</span></span>
                    @endif
                  </td>
                  <td>
                    @if ($matchedAgents->isEmpty())
                      <span style="font-size:12px;color:var(--muted-text);">Belum ada Agent terpasang</span>
                    @else
                      <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        @foreach ($matchedAgents as $ma)
                          <a href="{{ route('agents.show', $ma) }}" class="badge-type" style="text-decoration:none;{{ $ma->is_active ? 'background:#ecfdf5;color:#065f46;border-color:#a7f3d0;' : '' }}">
                            {{ $ma->name }} &middot; {{ $ma->is_active ? 'Aktif' : 'Nonaktif' }}
                          </a>
                        @endforeach
                      </div>
                    @endif
                  </td>
                  <td style="text-align:right;">
                    <a href="{{ route('agents.index') }}" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;text-decoration:none;">Atur di Agent</a>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </section>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const saveUrl = @json(route('api.automations.ig.save'));
      const statusUrl = @json(route('api.automations.status'));
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      // 1. Platform Tab Switching
      document.querySelectorAll('[data-auto-platform]').forEach((tab) => {
        tab.addEventListener('click', () => {
          const p = tab.dataset.autoPlatform;
          document.querySelectorAll('[data-auto-platform]').forEach((b) => b.classList.toggle('is-active', b.dataset.autoPlatform === p));
          document.querySelectorAll('.auto-panel').forEach((panel) => {
            panel.hidden = panel.id !== `auto-panel-${p}`;
          });
        });
      });

      // 2. Reply Mode switcher inside Auto Respon DM cards
      document.querySelectorAll('.js-rt-reply-mode').forEach((sel) => {
        sel.addEventListener('change', () => {
          const form = sel.closest('form');
          if (!form) return;
          const isAgent = sel.value === 'agent';
          const agWrap = form.querySelector('.js-rt-agent-wrap');
          const tplWrap = form.querySelector('.js-rt-template-wrap');
          if (agWrap) agWrap.style.display = isAgent ? '' : 'none';
          if (tplWrap) tplWrap.style.display = isAgent ? 'none' : 'flex';
        });
      });

      // 3. Save & Opt-in Toggle for Instagram Rules
      async function submitIgForm(form) {
        const submitBtn = form.querySelector('button[type="submit"]');
        const toggle = form.querySelector('.js-auto-toggle');
        const fd = new FormData(form);
        const type = form.dataset.type;
        const connId = Number(form.dataset.connId);

        const rawVariants = String(fd.get('message_variants_text') || '')
          .split(/\r?\n/)
          .map((s) => s.trim())
          .filter(Boolean);

        const rawKeywords = String(fd.get('keyword_filters_text') || '')
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean);

        const payload = {
          instagram_connection_id: connId,
          type,
          is_enabled: Boolean(toggle?.checked),
          reply_mode: String(fd.get('reply_mode') || 'template'),
          agent_id: fd.get('agent_id') ? Number(fd.get('agent_id')) : null,
          wa_template_id: fd.get('wa_template_id') ? Number(fd.get('wa_template_id')) : null,
          message_variants: rawVariants,
          keyword_filters: rawKeywords,
          interval_minutes: Number(fd.get('interval_minutes') || 60),
          fetch_amount: Number(fd.get('fetch_amount') || 50),
          seed_existing: Boolean(form.querySelector('[name="seed_existing"]')?.checked ?? true),
          ignore_self: Boolean(form.querySelector('[name="ignore_self"]')?.checked ?? true),
          skip_already_dmed: Boolean(form.querySelector('[name="skip_already_dmed"]')?.checked ?? true),
          cooldown_minutes: Number(fd.get('cooldown_minutes') ?? 30),
        };

        if (submitBtn) submitBtn.disabled = true;
        if (toggle) toggle.disabled = true;

        try {
          const r = await fetch(saveUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) {
            throw new Error(d.message || 'Gagal menyimpan aturan automation.');
          }

          Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: d.message || 'Aturan disimpan',
            showConfirmButton: false,
            timer: 2600,
            customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' },
          });
          setTimeout(() => window.location.reload(), 650);
        } catch (err) {
          if (toggle) toggle.checked = !payload.is_enabled;
          await Swal.fire({
            icon: 'error',
            title: 'Gagal Menyimpan Automation',
            text: err.message,
            buttonsStyling: false,
            customClass: swalClass,
          });
        } finally {
          if (submitBtn) submitBtn.disabled = false;
          if (toggle) toggle.disabled = false;
        }
      }

      document.querySelectorAll('.js-ig-auto-form').forEach((form) => {
        form.addEventListener('submit', (e) => {
          e.preventDefault();
          submitIgForm(form);
        });
        form.querySelector('.js-auto-toggle')?.addEventListener('change', () => {
          submitIgForm(form);
        });
      });

      document.querySelectorAll('.js-sync-webhooks').forEach((btn) => {
        btn.addEventListener('click', async () => {
          btn.disabled = true;
          try {
            await fetch(statusUrl, { headers: { Accept: 'application/json' } });
            window.location.reload();
          } finally {
            btn.disabled = false;
          }
        });
      });

      // 4. Filter & Search on Execution Logs (standardized Filter left + Search right)
      const logRows = Array.from(document.querySelectorAll('#ig-auto-logs-tbody tr'));
      const logTable = document.getElementById('ig-auto-logs-table');
      const logEmpty = document.getElementById('ig-auto-logs-empty');
      const logFooter = document.getElementById('ig-auto-logs-footer-count');
      const filterState = { search: '', event: [], status: [] };

      function applyLogFilter() {
        const q = (filterState.search || '').toLowerCase();
        const ev = filterState.event || [];
        const st = filterState.status || [];
        let visible = 0;

        logRows.forEach((tr) => {
          const okQ = !q || (tr.dataset.search || '').includes(q);
          const okEv = ev.length === 0 || ev.includes(tr.dataset.event);
          const okSt = st.length === 0 || st.includes(tr.dataset.status);
          const show = okQ && okEv && okSt;
          tr.style.display = show ? '' : 'none';
          if (show) visible++;
        });

        if (logTable) logTable.style.display = visible === 0 ? 'none' : '';
        if (logEmpty) logEmpty.hidden = visible > 0;
        if (logFooter) logFooter.textContent = `${visible} dari ${logRows.length} log ditampilkan`;
      }

      const openBtn = document.getElementById('btn-open-filter');
      const badgeEl = document.getElementById('filter-count-badge');
      const chipsEl = document.getElementById('active-filter-chips');
      const filterModal = document.getElementById('multiselect-filter-modal');
      const sectionsEl = document.getElementById('filter-modal-sections');
      const searchEl = document.getElementById('search-ig-auto-logs');
      let draft = { event: [], status: [] };

      function renderFilterSections() {
        if (!sectionsEl) return;
        const groups = [
          {
            key: 'event',
            title: 'Jenis Event',
            options: [
              { key: 'follower.new', label: 'Follower Baru', count: logRows.filter((r) => r.dataset.event === 'follower.new').length },
              { key: 'dm.message', label: 'DM Masuk', count: logRows.filter((r) => r.dataset.event === 'dm.message').length },
            ],
          },
          {
            key: 'status',
            title: 'Status',
            options: [
              { key: 'sent', label: 'Terkirim', count: logRows.filter((r) => r.dataset.status === 'sent').length },
              { key: 'skipped', label: 'Dilewati', count: logRows.filter((r) => r.dataset.status === 'skipped').length },
              { key: 'failed', label: 'Gagal', count: logRows.filter((r) => r.dataset.status === 'failed').length },
            ],
          },
        ];

        sectionsEl.innerHTML = groups.map((g) => `
          <div class="filter-section">
            <div class="filter-section-head"><span>${g.title}</span></div>
            <div class="filter-options-grid">
              ${g.options.map((o) => `
                <label class="filter-option-card ${(draft[g.key] || []).includes(o.key) ? 'is-checked' : ''}">
                  <input type="checkbox" data-fgrp="${g.key}" value="${o.key}" ${(draft[g.key] || []).includes(o.key) ? 'checked' : ''} />
                  <span style="flex:1;font-size:12.5px;font-weight:500;">${o.label}</span>
                  <span class="badge-type" style="font-size:11px;">${o.count}</span>
                </label>
              `).join('')}
            </div>
          </div>
        `).join('');

        sectionsEl.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
          cb.addEventListener('change', () => {
            const k = cb.dataset.fgrp;
            const cur = new Set(draft[k] || []);
            if (cb.checked) cur.add(cb.value);
            else cur.delete(cb.value);
            draft[k] = Array.from(cur);
            renderFilterSections();
          });
        });
      }

      if (openBtn && filterModal) {
        openBtn.addEventListener('click', () => {
          draft = { event: filterState.event.slice(), status: filterState.status.slice() };
          renderFilterSections();
          filterModal.classList.add('open');
        });
        document.getElementById('btn-close-filter-modal')?.addEventListener('click', () => filterModal.classList.remove('open'));
        document.getElementById('btn-cancel-filter')?.addEventListener('click', () => filterModal.classList.remove('open'));
        document.getElementById('btn-reset-filters')?.addEventListener('click', () => {
          filterState.event = [];
          filterState.status = [];
          filterModal.classList.remove('open');
          if (badgeEl) badgeEl.hidden = true;
          if (chipsEl) chipsEl.hidden = true;
          applyLogFilter();
        });
        document.getElementById('btn-apply-filter')?.addEventListener('click', () => {
          filterState.event = draft.event.slice();
          filterState.status = draft.status.slice();
          const total = filterState.event.length + filterState.status.length;
          if (badgeEl) {
            badgeEl.textContent = String(total);
            badgeEl.hidden = total === 0;
          }
          filterModal.classList.remove('open');
          applyLogFilter();
        });
      }

      searchEl?.addEventListener('input', () => {
        filterState.search = searchEl.value.trim();
        applyLogFilter();
      });
    })();
  </script>
@endsection
