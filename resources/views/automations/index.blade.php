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
    <button type="button" class="btn-primary js-open-ig-modal" style="height:32px;padding:0 12px;font-size:12px;" {{ $igConnections->isEmpty() ? 'disabled' : '' }}>+ Atur IG</button>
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
    .auto-feature-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 12px;
      margin-bottom: 14px;
    }
    .auto-feature-card {
      padding: 15px 17px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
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
    .auto-panel[hidden] {
      display: none !important;
    }
    .auto-modal-static-card {
      max-width: 660px;
      width: 100%;
      max-height: calc(100vh - 36px);
      display: flex;
      flex-direction: column;
    }
    .auto-modal-static-card .modal-body {
      flex: 1 1 auto;
      overflow-y: auto;
      min-height: 0;
    }
    .auto-modal-static-card .modal-body > * {
      flex-shrink: 0;
    }
    .auto-picker-list {
      max-height: 170px;
      overflow-y: auto;
      border: 1px solid var(--border);
      border-radius: 9px;
      background: var(--surface);
    }
    .auto-picker-row {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 8px 11px;
      border-bottom: 1px solid var(--border-subtle);
      cursor: pointer;
      transition: background-color 120ms ease;
    }
    .auto-picker-row:last-child {
      border-bottom: none;
    }
    .auto-picker-row:hover {
      background: var(--surface-subtle);
    }
    .auto-picker-row.is-selected {
      background: var(--surface-blue-tint);
    }
    .auto-seg-tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 4px;
      padding: 3px;
      border-radius: 9px;
      background: var(--surface-subtle);
      border: 1px solid var(--border);
    }
    .auto-seg-btn {
      height: 33px;
      border: none;
      border-radius: 7px;
      background: transparent;
      font-size: 12.5px;
      font-weight: 600;
      color: var(--muted-text);
      cursor: pointer;
      transition: all 140ms ease;
    }
    .auto-seg-btn.is-active {
      background: var(--surface);
      color: var(--heading);
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
    }
  </style>

  @php
    $igAccountsState = $igConnections->map(function ($conn) use ($rulesMap, $remoteStatus, $agents, $templates) {
        $handle = '@'.($conn->username ?: $conn->session_name);
        $remoteSess = $remoteStatus['by_session'][$conn->session_name] ?? ['realtime' => [], 'followers' => []];

        $flRule = $rulesMap[$conn->id.':new_follower'] ?? null;
        $flRemoteOn = ! empty($remoteSess['followers']['enabled']);
        $flOn = $flRule ? (bool) $flRule->is_enabled : $flRemoteOn;
        $flVariants = is_array($flRule?->message_variants)
            ? implode("\n", $flRule->message_variants)
            : "Halo Kak @{{nama}}, terima kasih sudah follow {$handle}! Ada yang bisa kami bantu?";

        $rtRule = $rulesMap[$conn->id.':auto_reply_dm'] ?? null;
        $rtRemoteOn = ! empty($remoteSess['realtime']['enabled']);
        $rtOn = $rtRule ? (bool) $rtRule->is_enabled : $rtRemoteOn;
        $rtVariants = is_array($rtRule?->message_variants)
            ? implode("\n", $rtRule->message_variants)
            : "Halo Kak @{{nama}}, terima kasih sudah menghubungi {$handle}. Ada yang bisa kami bantu?";
        $rtKeywords = is_array($rtRule?->keyword_filters) ? implode(', ', $rtRule->keyword_filters) : '';

        $rtAgentName = $rtRule?->agent_id ? $agents->firstWhere('id', $rtRule->agent_id)?->name : null;
        $rtTplName = $rtRule?->wa_template_id ? $templates->firstWhere('id', $rtRule->wa_template_id)?->name : null;

        return [
            'id' => (int) $conn->id,
            'session_name' => (string) $conn->session_name,
            'handle' => $handle,
            'display_name' => (string) ($conn->display_name ?: $handle),
            'status' => (string) $conn->status,
            'has_proxy' => trim((string) ($conn->proxy ?? '')) !== '',
            'new_follower' => [
                'is_enabled' => $flOn,
                'remote_enabled' => $flRemoteOn,
                'interval_minutes' => (int) ($flRule?->interval_minutes ?? 60),
                'fetch_amount' => (int) ($flRule?->fetch_amount ?? 50),
                'wa_template_id' => $flRule?->wa_template_id ? (string) $flRule->wa_template_id : '',
                'message_variants_text' => $flVariants,
                'seed_existing' => $flRule ? (bool) $flRule->seed_existing : true,
                'skip_already_dmed' => $flRule ? (bool) $flRule->skip_already_dmed : true,
                'last_triggered_wib' => $flRule?->last_triggered_at?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
                'last_error' => $flRule?->last_error,
            ],
            'auto_reply_dm' => [
                'is_enabled' => $rtOn,
                'remote_enabled' => $rtRemoteOn,
                'reply_mode' => (string) ($rtRule?->reply_mode ?? 'template'),
                'agent_id' => $rtRule?->agent_id ? (string) $rtRule->agent_id : '',
                'agent_name' => $rtAgentName,
                'wa_template_id' => $rtRule?->wa_template_id ? (string) $rtRule->wa_template_id : '',
                'template_name' => $rtTplName,
                'message_variants_text' => $rtVariants,
                'keyword_filters_text' => $rtKeywords,
                'ignore_self' => $rtRule ? (bool) $rtRule->ignore_self : true,
                'cooldown_minutes' => (int) ($rtRule?->cooldown_minutes ?? 30),
                'last_triggered_wib' => $rtRule?->last_triggered_at?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
                'last_error' => $rtRule?->last_error,
            ],
        ];
    })->values()->all();

    $activeFollowerCount = count(array_filter($igAccountsState, fn ($a) => $a['new_follower']['is_enabled']));
    $activeReplyCount = count(array_filter($igAccountsState, fn ($a) => $a['auto_reply_dm']['is_enabled']));
  @endphp

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <h1 class="section-title" style="font-size:18px;">Automation</h1>
          <span class="badge-type">Per Platform</span>
        </div>
        <p class="section-sub">Ringkasan aturan interaksi otomatis per platform. Klik detail akun untuk mengatur atau memilih akun di modal.</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <button type="button" class="btn-secondary js-sync-webhooks" style="height:32px;padding:0 12px;font-size:12px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>
        <span>Sync Status</span>
      </button>
      <button type="button" class="btn-primary js-open-ig-modal" id="btn-open-ig-auto-modal" style="height:32px;padding:0 13px;font-size:12.5px;" {{ empty($igAccountsState) ? 'disabled' : '' }}>
        + Atur Automation IG
      </button>
    </div>
  </div>

  <!-- Platform Switcher Tabs -->
  <nav class="auto-platform-tabs" role="tablist" aria-label="Platform Automation">
    <button type="button" class="auto-platform-tab {{ $activePlatform === 'instagram' ? 'is-active' : '' }}" data-auto-platform="instagram">
      <span>Instagram (Aiograpi)</span>
      <span class="badge-type" style="font-size:11px;padding:1px 7px;">{{ count($igAccountsState) }} akun</span>
    </button>
    <button type="button" class="auto-platform-tab {{ $activePlatform === 'whatsapp' ? 'is-active' : '' }}" data-auto-platform="whatsapp">
      <span>WhatsApp (GOWA)</span>
      <span class="badge-type" style="font-size:11px;padding:1px 7px;">{{ $waConnections->count() }} akun</span>
    </button>
  </nav>

  <!-- PLATFORM 1: INSTAGRAM (AIOGRAPI) -->
  <div id="auto-panel-instagram" class="auto-panel" @if($activePlatform !== 'instagram') hidden @endif>
    <!-- 2 Ringkasan Fitur Instagram -->
    <div class="auto-feature-grid">
      <div class="card auto-feature-card">
        <div style="min-width:0;">
          <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;">
            <strong style="font-size:14.5px;color:var(--heading);">Auto DM Follower Baru</strong>
            <span class="badge-type" style="{{ $activeFollowerCount > 0 ? 'background:#ecfdf5;color:#065f46;border-color:#a7f3d0;' : '' }}">{{ $activeFollowerCount }} aktif</span>
          </div>
          <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Kirim DM sambutan otomatis setiap ada follower baru (opt-in webhook).</p>
        </div>
        <button type="button" class="btn-secondary js-open-ig-modal" data-type="new_follower" style="height:32px;padding:0 12px;font-size:12px;white-space:nowrap;" {{ empty($igAccountsState) ? 'disabled' : '' }}>Atur / Pilih Akun</button>
      </div>

      <div class="card auto-feature-card">
        <div style="min-width:0;">
          <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;">
            <strong style="font-size:14.5px;color:var(--heading);">Auto Respon DM Masuk</strong>
            <span class="badge-type" style="{{ $activeReplyCount > 0 ? 'background:#ecfdf5;color:#065f46;border-color:#a7f3d0;' : '' }}">{{ $activeReplyCount }} aktif</span>
          </div>
          <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Balas DM masuk secara real-time (MQTT) via Template atau Agent AI.</p>
        </div>
        <button type="button" class="btn-secondary js-open-ig-modal" data-type="auto_reply_dm" style="height:32px;padding:0 12px;font-size:12px;white-space:nowrap;" {{ empty($igAccountsState) ? 'disabled' : '' }}>Atur / Pilih Akun</button>
      </div>
    </div>

    <!-- Tabel Ringkas Status Per Akun IG -->
    <section class="card" style="margin-bottom:18px;">
      @if (empty($igAccountsState))
        <div class="empty-state" style="padding:32px 16px;">
          <strong>Belum ada akun Instagram Aiograpi di workspace ini</strong>
          <span>Hubungkan akun Instagram terlebih dahulu di halaman Akun untuk mengatur Auto DM Follower Baru &amp; Auto Respon DM.</span>
          <a href="{{ route('akun.index') }}" class="btn-primary" style="margin-top:10px;height:34px;padding:0 14px;font-size:12.5px;text-decoration:none;display:inline-flex;align-items:center;">Hubungkan Akun</a>
        </div>
      @else
        <div class="table-wrap">
          <table class="hidro-table">
            <thead>
              <tr>
                <th>Akun Instagram</th>
                <th>Auto DM Follower Baru</th>
                <th>Auto Respon DM Masuk</th>
                <th style="text-align:right;">Detail</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($igAccountsState as $acc)
                @php
                  $fl = $acc['new_follower'];
                  $rt = $acc['auto_reply_dm'];
                @endphp
                <tr>
                  <td>
                    <div style="display:flex;align-items:center;gap:9px;">
                      <div class="ws-row-initial" style="width:34px;height:34px;font-size:12.5px;flex-shrink:0;">{{ strtoupper(substr(ltrim($acc['handle'], '@'), 0, 1)) }}</div>
                      <div>
                        <div style="font-weight:700;color:var(--heading);font-size:13px;">{{ $acc['handle'] }}</div>
                        <div style="font-size:11.5px;color:var(--muted-text);">
                          {{ $acc['status'] === 'active' ? 'Sesi Aktif' : 'Perlu Cek Sesi' }}
                          &middot; {{ $acc['has_proxy'] ? 'Proxy OK' : 'Tanpa Proxy' }}
                        </div>
                      </div>
                    </div>
                  </td>
                  <td>
                    @if ($fl['is_enabled'])
                      <span class="badge-status connected"><span class="dot"></span><span>Aktif &middot; tiap {{ $fl['interval_minutes'] }} mnt</span></span>
                    @else
                      <span class="badge-type">Nonaktif</span>
                    @endif
                    @if (!empty($fl['last_error']))
                      <div style="font-size:11px;color:#b91c1c;margin-top:2px;">Ada catatan error (klik Detail)</div>
                    @endif
                  </td>
                  <td>
                    @if ($rt['is_enabled'])
                      <span class="badge-status connected">
                        <span class="dot"></span>
                        <span>Aktif &middot; {{ $rt['reply_mode'] === 'agent' ? ('Agent: '.($rt['agent_name'] ?: 'AI')) : 'Template/Teks' }}</span>
                      </span>
                    @else
                      <span class="badge-type">Nonaktif</span>
                    @endif
                    @if (!empty($rt['last_error']))
                      <div style="font-size:11px;color:#b91c1c;margin-top:2px;">Ada catatan error (klik Detail)</div>
                    @endif
                  </td>
                  <td style="text-align:right;white-space:nowrap;">
                    <div style="display:inline-flex;gap:6px;">
                      <button type="button" class="btn-secondary js-open-ig-modal" data-conn-id="{{ $acc['id'] }}" data-type="new_follower" style="height:28px;padding:0 9px;font-size:11.5px;">Follower</button>
                      <button type="button" class="btn-primary js-open-ig-modal" data-conn-id="{{ $acc['id'] }}" data-type="auto_reply_dm" style="height:28px;padding:0 10px;font-size:11.5px;">Detail / Atur</button>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="table-footer">
          <span>{{ count($igAccountsState) }} akun Aiograpi tersedia</span>
          <span>Status Server: <strong>{{ ($remoteStatus['ok'] ?? false) ? 'Tersinkron' : 'Offline / Periksa Aiograpi' }}</strong></span>
        </div>
      @endif
    </section>

    <!-- Log Eksekusi Ringkas -->
    <div>
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px;flex-wrap:wrap;">
        <h3 style="margin:0;font-size:14.5px;font-weight:700;color:var(--heading);">Riwayat Eksekusi Instagram</h3>
        <span style="font-size:12px;color:var(--muted-text);">Menampilkan hingga 60 aktivitas terbaru</span>
      </div>

      @include('partials.filter-toolbar', [
        'searchId' => 'search-ig-auto-logs',
        'searchPlaceholder' => 'Cari @username, pesan masuk, atau balasan...',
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
                  <td><strong style="font-size:12.5px;color:var(--heading);">{{ $actorLabel }}</strong></td>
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
            <span>Klik <strong>+ Atur Automation IG</strong> di atas untuk memilih akun dan menyalakan automasi.</span>
          </div>
        </div>
        <div class="table-footer">
          <span id="ig-auto-logs-footer-count">{{ $logs->count() }} log ditampilkan</span>
          <span class="font-mono">Webhook: {{ $webhookUrl }}</span>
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

  <!-- MODAL STATIC: DETAIL & PENGATURAN AUTOMATION INSTAGRAM + ACCOUNT PICKER -->
  <div class="modal-backdrop" id="ig-automation-modal" role="dialog" aria-modal="true" aria-labelledby="ig-auto-modal-title" data-backdrop="static">
    <div class="modal-card auto-modal-static-card">
      <div class="modal-head">
        <div>
          <h3 id="ig-auto-modal-title">Pengaturan Automation Instagram</h3>
          <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">Pilih akun Instagram Aiograpi di bawah untuk melihat detail atau menerapkan aturan.</p>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-ig-auto-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <div class="modal-body" style="gap:14px;">
        <!-- 1. Account Picker di dalam Modal -->
        <div style="display:flex;flex-direction:column;gap:8px;padding:11px 13px;border-radius:10px;background:var(--surface-subtle);border:1px solid var(--border);">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
            <span style="font-size:12.5px;font-weight:700;color:var(--heading);">Pilih Akun Instagram (<span id="ig-picker-selected-count">0</span> dipilih)</span>
            <div style="display:flex;align-items:center;gap:8px;">
              <label class="search-box" style="width:175px;height:30px;">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="search" id="ig-picker-search" placeholder="Cari @username..." autocomplete="off" style="font-size:11.5px;" />
              </label>
              <button type="button" class="filter-clear-link" id="btn-ig-picker-all">Semua</button>
              <button type="button" class="filter-clear-link" id="btn-ig-picker-none" style="color:#b91c1c;">Reset</button>
            </div>
          </div>

          <div class="auto-picker-list" id="ig-auto-account-picker"></div>
        </div>

        <!-- 2. Segmented Automation Type -->
        <div class="auto-seg-tabs" role="tablist">
          <button type="button" class="auto-seg-btn is-active" data-modal-type="new_follower">Auto DM Follower Baru</button>
          <button type="button" class="auto-seg-btn" data-modal-type="auto_reply_dm">Auto Respon DM Masuk</button>
        </div>

        <!-- 3. Detail Konfigurasi Aturan (hanya tampil di dalam modal) -->
        <div id="ig-auto-detail-box" style="display:flex;flex-direction:column;gap:12px;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border-radius:9px;border:1px solid var(--border);background:var(--surface);">
            <div>
              <strong style="font-size:13px;color:var(--heading);" id="modal-rule-switch-title">Aktifkan Automation</strong>
              <div style="font-size:11.5px;color:var(--muted-text);" id="modal-rule-server-hint">Status webhook di server Aiograpi: Nonaktif</div>
            </div>
            <label class="auto-switch">
              <input type="checkbox" id="modal-rule-enabled" />
              <span class="auto-switch-slider"></span>
            </label>
          </div>

          <div id="modal-rule-last-error" style="display:none;padding:8px 11px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:11.5px;"></div>

          <!-- Fields Khusus: Auto DM Follower Baru -->
          <div id="modal-fields-new-follower" style="display:flex;flex-direction:column;gap:11px;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(150px, 1fr));gap:9px;">
              <div class="field-group">
                <label for="modal-fl-interval">Interval Cek (menit)</label>
                <input type="number" id="modal-fl-interval" class="field-control" value="60" min="5" max="1440" />
              </div>
              <div class="field-group">
                <label for="modal-fl-amount">Jumlah Cek Terakhir</label>
                <input type="number" id="modal-fl-amount" class="field-control" value="50" min="10" max="200" />
              </div>
              <div class="field-group">
                <label for="modal-fl-template">Template (Opsional)</label>
                <select id="modal-fl-template" class="field-control">
                  <option value="">Teks Kustom</option>
                  @foreach ($templates as $tpl)
                    <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                  @endforeach
                </select>
              </div>
            </div>

            <div class="field-group">
              <label for="modal-fl-variants">Pesan Sambutan Follower Baru (1 baris = 1 varian rolling)</label>
              <textarea id="modal-fl-variants" class="field-control" style="min-height:86px;padding:9px 11px;resize:vertical;"></textarea>
              <span style="font-size:11px;color:var(--muted-text);">Variabel: <code>@{{nama}}</code>, <code>@{{username}}</code>, <code>@{{akun}}</code>.</span>
            </div>

            <div style="display:flex;flex-direction:column;gap:6px;font-size:12px;color:var(--body);">
              <label style="display:inline-flex;align-items:center;gap:7px;cursor:pointer;">
                <input type="checkbox" id="modal-fl-seed" checked style="width:15px;height:15px;accent-color:var(--primary);" />
                <span><code>seed_existing</code>: Catat follower lama saat mulai (hanya DM follower baru setelah aktif)</span>
              </label>
              <label style="display:inline-flex;align-items:center;gap:7px;cursor:pointer;">
                <input type="checkbox" id="modal-fl-skip-dmed" checked style="width:15px;height:15px;accent-color:var(--primary);" />
                <span>Lewati akun yang sudah pernah di-DM sebelumnya</span>
              </label>
            </div>
          </div>

          <!-- Fields Khusus: Auto Respon DM Masuk -->
          <div id="modal-fields-auto-reply" style="display:none;flex-direction:column;gap:11px;">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:9px;">
              <div class="field-group">
                <label for="modal-rt-mode">Mode Balasan</label>
                <select id="modal-rt-mode" class="field-control">
                  <option value="template">Teks / Template Rolling</option>
                  <option value="agent">Agent AI (CS Otomatis)</option>
                </select>
              </div>
              <div class="field-group">
                <label for="modal-rt-cooldown">Cooldown per Pengirim (menit)</label>
                <input type="number" id="modal-rt-cooldown" class="field-control" value="30" min="0" max="1440" />
              </div>
            </div>

            <div class="field-group" id="modal-rt-agent-wrap" style="display:none;">
              <label for="modal-rt-agent">Pilih Agent AI Pembalas</label>
              <select id="modal-rt-agent" class="field-control">
                <option value="">-- Pilih Agent AI --</option>
                @foreach ($agents as $ag)
                  <option value="{{ $ag->id }}">{{ $ag->name }} ({{ $ag->is_active ? 'Aktif' : 'Nonaktif' }})</option>
                @endforeach
              </select>
            </div>

            <div id="modal-rt-template-wrap" style="display:flex;flex-direction:column;gap:9px;">
              <div class="field-group">
                <label for="modal-rt-template">Template Tersimpan (Opsional)</label>
                <select id="modal-rt-template" class="field-control">
                  <option value="">Teks Kustom</option>
                  @foreach ($templates as $tpl)
                    <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                  @endforeach
                </select>
              </div>
              <div class="field-group">
                <label for="modal-rt-variants">Teks Auto Respon (1 baris = 1 varian rolling)</label>
                <textarea id="modal-rt-variants" class="field-control" style="min-height:80px;padding:9px 11px;resize:vertical;"></textarea>
              </div>
            </div>

            <div class="field-group">
              <label for="modal-rt-keywords">Filter Kata Kunci Pemicu (pisahkan koma &mdash; kosong = balas semua DM)</label>
              <input type="text" id="modal-rt-keywords" class="field-control" placeholder="cth: harga, katalog, pesan, order" />
            </div>

            <label style="display:inline-flex;align-items:center;gap:7px;font-size:12px;color:var(--body);cursor:pointer;">
              <input type="checkbox" id="modal-rt-ignore-self" checked style="width:15px;height:15px;accent-color:var(--primary);" />
              <span><code>ignore_self</code>: Abaikan pesan keluar dari akun sendiri agar tidak terjadi loop</span>
            </label>
          </div>
        </div>
      </div>

      <div class="modal-foot" style="justify-content:space-between;gap:10px;flex-wrap:wrap;">
        <span style="font-size:11.5px;color:var(--muted-text);" id="ig-modal-foot-note">Pengaturan akan disinkronkan ke webhook server Aiograpi.</span>
        <div style="display:flex;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-cancel-ig-auto-modal">Tutup</button>
          <button type="button" class="btn-primary" id="btn-save-ig-auto-modal">Simpan Pengaturan</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const saveUrl = @json(route('api.automations.ig.save'));
      const statusUrl = @json(route('api.automations.status'));
      const igAccounts = @json($igAccountsState);
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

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

      // 2. Modal & Account Picker Controller
      const modal = document.getElementById('ig-automation-modal');
      const modalCard = modal?.querySelector('.modal-card');
      const pickerEl = document.getElementById('ig-auto-account-picker');
      const pickerSearchEl = document.getElementById('ig-picker-search');
      const pickerCountEl = document.getElementById('ig-picker-selected-count');
      const saveBtn = document.getElementById('btn-save-ig-auto-modal');

      const rtModeEl = document.getElementById('modal-rt-mode');
      const rtAgentWrap = document.getElementById('modal-rt-agent-wrap');
      const rtTemplateWrap = document.getElementById('modal-rt-template-wrap');

      let currentModalType = 'new_follower';
      const selectedAccountIds = new Set();
      let focusedAccountId = igAccounts[0]?.id ?? null;

      function syncRtModeVisibility() {
        const isAgent = (rtModeEl?.value || 'template') === 'agent';
        if (rtAgentWrap) rtAgentWrap.style.display = isAgent ? '' : 'none';
        if (rtTemplateWrap) rtTemplateWrap.style.display = isAgent ? 'none' : 'flex';
      }
      rtModeEl?.addEventListener('change', syncRtModeVisibility);

      function loadAccountDetailIntoForm(accId) {
        const acc = igAccounts.find((a) => Number(a.id) === Number(accId)) || igAccounts[0];
        if (!acc) return;
        focusedAccountId = acc.id;

        const isFollow = currentModalType === 'new_follower';
        const cfg = isFollow ? acc.new_follower : acc.auto_reply_dm;

        document.getElementById('modal-fields-new-follower').style.display = isFollow ? 'flex' : 'none';
        document.getElementById('modal-fields-auto-reply').style.display = isFollow ? 'none' : 'flex';

        document.getElementById('modal-rule-switch-title').textContent = isFollow
          ? `Aktifkan Auto DM Follower Baru (${acc.handle})`
          : `Aktifkan Auto Respon DM Masuk (${acc.handle})`;

        document.getElementById('modal-rule-server-hint').innerHTML = `Status Aiograpi: <strong>${cfg.remote_enabled ? 'Aktif' : 'Nonaktif'}</strong>`
          + (cfg.last_triggered_wib && cfg.last_triggered_wib !== ' WIB' ? ` &middot; Terakhir: ${esc(cfg.last_triggered_wib)}` : '');

        document.getElementById('modal-rule-enabled').checked = Boolean(cfg.is_enabled);

        const errBox = document.getElementById('modal-rule-last-error');
        if (errBox) {
          errBox.style.display = cfg.last_error ? 'block' : 'none';
          errBox.textContent = cfg.last_error || '';
        }

        if (isFollow) {
          document.getElementById('modal-fl-interval').value = cfg.interval_minutes ?? 60;
          document.getElementById('modal-fl-amount').value = cfg.fetch_amount ?? 50;
          document.getElementById('modal-fl-template').value = cfg.wa_template_id || '';
          document.getElementById('modal-fl-variants').value = cfg.message_variants_text || '';
          document.getElementById('modal-fl-seed').checked = Boolean(cfg.seed_existing);
          document.getElementById('modal-fl-skip-dmed').checked = Boolean(cfg.skip_already_dmed);
        } else {
          document.getElementById('modal-rt-mode').value = cfg.reply_mode || 'template';
          document.getElementById('modal-rt-cooldown').value = cfg.cooldown_minutes ?? 30;
          document.getElementById('modal-rt-agent').value = cfg.agent_id || '';
          document.getElementById('modal-rt-template').value = cfg.wa_template_id || '';
          document.getElementById('modal-rt-variants').value = cfg.message_variants_text || '';
          document.getElementById('modal-rt-keywords').value = cfg.keyword_filters_text || '';
          document.getElementById('modal-rt-ignore-self').checked = Boolean(cfg.ignore_self);
          syncRtModeVisibility();
        }
      }

      function renderAccountPicker() {
        if (!pickerEl) return;
        const q = (pickerSearchEl?.value || '').trim().toLowerCase();
        const visible = igAccounts.filter((a) => !q || `${a.handle} ${a.display_name} ${a.session_name}`.toLowerCase().includes(q));

        if (pickerCountEl) pickerCountEl.textContent = String(selectedAccountIds.size);
        if (saveBtn) saveBtn.disabled = selectedAccountIds.size === 0;

        if (visible.length === 0) {
          pickerEl.innerHTML = '<div style="padding:16px;text-align:center;font-size:12px;color:var(--muted-text);">Akun Instagram tidak ditemukan.</div>';
          return;
        }

        pickerEl.innerHTML = visible.map((acc) => {
          const checked = selectedAccountIds.has(acc.id);
          const ruleCfg = currentModalType === 'new_follower' ? acc.new_follower : acc.auto_reply_dm;
          const initial = esc((acc.handle.replace(/^@/, '') || 'I').charAt(0).toUpperCase());

          return `
            <label class="auto-picker-row ${checked ? 'is-selected' : ''}" data-picker-acc="${acc.id}">
              <input type="checkbox" class="js-picker-cb" value="${acc.id}" ${checked ? 'checked' : ''} style="width:15px;height:15px;accent-color:var(--primary);flex-shrink:0;" />
              <div class="ws-row-initial" style="width:30px;height:30px;font-size:11.5px;flex-shrink:0;">${initial}</div>
              <div style="flex:1;min-width:0;">
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                  <strong style="font-size:12.5px;color:var(--heading);">${esc(acc.handle)}</strong>
                  <span class="badge-type" style="font-size:10.5px;${acc.status === 'active' ? 'color:#065f46;background:#ecfdf5;border-color:#a7f3d0;' : 'color:#b91c1c;background:#fef2f2;border-color:#fecaca;'}">${acc.status === 'active' ? 'Aktif' : 'Perlu Cek'}</span>
                </div>
                <div style="font-size:11px;color:var(--muted-text);">${esc(acc.display_name)} &middot; ${acc.has_proxy ? 'Proxy OK' : 'Tanpa Proxy'}</div>
              </div>
              <span class="badge-type" style="font-size:10.5px;${ruleCfg.is_enabled ? 'color:#065f46;background:#ecfdf5;border-color:#a7f3d0;' : ''}">${ruleCfg.is_enabled ? 'Rule Aktif' : 'Nonaktif'}</span>
            </label>
          `;
        }).join('');

        pickerEl.querySelectorAll('.js-picker-cb').forEach((cb) => {
          cb.addEventListener('change', () => {
            const id = Number(cb.value);
            if (cb.checked) {
              selectedAccountIds.add(id);
              loadAccountDetailIntoForm(id);
            } else {
              selectedAccountIds.delete(id);
            }
            renderAccountPicker();
          });
        });

        const foot = document.getElementById('ig-modal-foot-note');
        if (foot) {
          foot.textContent = selectedAccountIds.size > 1
            ? `Pengaturan akan diterapkan ke ${selectedAccountIds.size} akun Instagram dipilih.`
            : 'Pengaturan akan disinkronkan ke webhook server Aiograpi.';
        }
      }

      function setModalType(type) {
        currentModalType = type === 'auto_reply_dm' ? 'auto_reply_dm' : 'new_follower';
        document.querySelectorAll('[data-modal-type]').forEach((b) => {
          b.classList.toggle('is-active', b.dataset.modalType === currentModalType);
        });
        loadAccountDetailIntoForm(focusedAccountId || Array.from(selectedAccountIds)[0] || igAccounts[0]?.id);
        renderAccountPicker();
      }

      function openIgModal(connId, type) {
        if (igAccounts.length === 0) return;
        selectedAccountIds.clear();
        const targetId = connId ? Number(connId) : Number(igAccounts[0].id);
        selectedAccountIds.add(targetId);
        focusedAccountId = targetId;
        setModalType(type || 'new_follower');
        modal?.classList.add('open');
      }

      function closeIgModal() {
        modal?.classList.remove('open');
      }

      document.querySelectorAll('.js-open-ig-modal').forEach((btn) => {
        btn.addEventListener('click', () => {
          openIgModal(btn.dataset.connId || null, btn.dataset.type || 'new_follower');
        });
      });

      document.querySelectorAll('[data-modal-type]').forEach((btn) => {
        btn.addEventListener('click', () => setModalType(btn.dataset.modalType));
      });

      document.getElementById('btn-close-ig-auto-modal')?.addEventListener('click', closeIgModal);
      document.getElementById('btn-cancel-ig-auto-modal')?.addEventListener('click', closeIgModal);
      modal?.addEventListener('click', (e) => {
        if (e.target === modal && modalCard) {
          modalCard.classList.remove('dm-static-nudge');
          void modalCard.offsetWidth;
          modalCard.classList.add('dm-static-nudge');
        }
      });

      pickerSearchEl?.addEventListener('input', renderAccountPicker);
      document.getElementById('btn-ig-picker-all')?.addEventListener('click', () => {
        igAccounts.forEach((a) => selectedAccountIds.add(a.id));
        renderAccountPicker();
      });
      document.getElementById('btn-ig-picker-none')?.addEventListener('click', () => {
        selectedAccountIds.clear();
        renderAccountPicker();
      });

      saveBtn?.addEventListener('click', async () => {
        const targetIds = Array.from(selectedAccountIds);
        if (targetIds.length === 0) {
          return Swal.fire({ icon: 'warning', title: 'Pilih Akun', text: 'Centang minimal 1 akun Instagram di Account Picker.', buttonsStyling: false, customClass: swalClass });
        }

        const isFollow = currentModalType === 'new_follower';
        const isEnabled = Boolean(document.getElementById('modal-rule-enabled')?.checked);

        const rawVariants = (document.getElementById(isFollow ? 'modal-fl-variants' : 'modal-rt-variants')?.value || '')
          .split(/\r?\n/)
          .map((s) => s.trim())
          .filter(Boolean);

        const rawKeywords = (document.getElementById('modal-rt-keywords')?.value || '')
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean);

        const basePayload = {
          type: currentModalType,
          is_enabled: isEnabled,
          reply_mode: isFollow ? 'template' : (document.getElementById('modal-rt-mode')?.value || 'template'),
          agent_id: !isFollow && document.getElementById('modal-rt-agent')?.value ? Number(document.getElementById('modal-rt-agent').value) : null,
          wa_template_id: isFollow
            ? (document.getElementById('modal-fl-template')?.value ? Number(document.getElementById('modal-fl-template').value) : null)
            : (document.getElementById('modal-rt-template')?.value ? Number(document.getElementById('modal-rt-template').value) : null),
          message_variants: rawVariants,
          keyword_filters: rawKeywords,
          interval_minutes: Number(document.getElementById('modal-fl-interval')?.value || 60),
          fetch_amount: Number(document.getElementById('modal-fl-amount')?.value || 50),
          seed_existing: Boolean(document.getElementById('modal-fl-seed')?.checked),
          skip_already_dmed: Boolean(document.getElementById('modal-fl-skip-dmed')?.checked),
          ignore_self: Boolean(document.getElementById('modal-rt-ignore-self')?.checked),
          cooldown_minutes: Number(document.getElementById('modal-rt-cooldown')?.value ?? 30),
        };

        saveBtn.disabled = true;
        saveBtn.textContent = 'Menyimpan...';

        const okMsgs = [];
        const errMsgs = [];

        for (const cid of targetIds) {
          try {
            const r = await fetch(saveUrl, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
              body: JSON.stringify({ ...basePayload, instagram_connection_id: cid }),
            });
            const d = await r.json().catch(() => ({}));
            if (!r.ok || !d.ok) throw new Error(d.message || 'Gagal menyimpan aturan.');
            okMsgs.push(d.message);
          } catch (err) {
            const acc = igAccounts.find((a) => Number(a.id) === Number(cid));
            errMsgs.push(`${acc?.handle || cid}: ${err.message}`);
          }
        }

        saveBtn.disabled = false;
        saveBtn.textContent = 'Simpan Pengaturan';

        if (errMsgs.length > 0) {
          await Swal.fire({
            icon: okMsgs.length > 0 ? 'warning' : 'error',
            title: okMsgs.length > 0 ? 'Sebagian Berhasil' : 'Gagal Menyimpan Automation',
            html: `<div style="text-align:left;font-size:12.5px;line-height:1.5;">${errMsgs.map((m) => esc(m)).join('<br/>')}</div>`,
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (okMsgs.length > 0) window.location.reload();
          return;
        }

        closeIgModal();
        await Swal.fire({
          toast: true,
          position: 'top-end',
          icon: 'success',
          title: okMsgs.length > 1 ? `${okMsgs.length} akun diperbarui` : (okMsgs[0] || 'Pengaturan disimpan'),
          showConfirmButton: false,
          timer: 2200,
          customClass: { popup: 'tebar-swal-popup', title: 'tebar-swal-title' },
        });
        window.location.reload();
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

      // 3. Log Filter & Search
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

      const openFilterBtn = document.getElementById('btn-open-filter');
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

      if (openFilterBtn && filterModal) {
        openFilterBtn.addEventListener('click', () => {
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
