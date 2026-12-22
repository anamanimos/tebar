@extends('layouts.app')

@section('title', 'Pengaturan API & AI — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">Pengaturan</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Pengaturan</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">API Tebar, AI &amp; Telegram</p>
    </div>
    <a href="{{ route('posts.bulk') }}" class="btn-secondary">Bulk Post</a>
  </header>
@endsection

@section('content')
  @php
    $tgConfigured = ($storageSettings['has_bot_token'] ?? false) && !empty($storageSettings['chat_id']);
    $aiConfigured = (bool) ($aiSettings['has_active_key'] ?? ($aiSettings['has_openai_key'] ?? false) || ($aiSettings['has_cloudflare_token'] ?? false));
    $selectedProvider = old('ai_provider', $aiSettings['provider'] ?? 'openai');
    $selectedPreset = $providerPresets[$selectedProvider] ?? $providerPresets['openai'];
    $unsyncedCount = (int) ($storageSettings['local_unsynced_count'] ?? 0);
  @endphp

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">Pengaturan API Tebar &amp; Provider AI</h1>
        <p class="section-sub">Pengaturan pribadi akun <strong style="color:var(--heading);">{{ auth()->user()?->name }}</strong> tersimpan permanen di database</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <span class="badge-status {{ $tebarSettings['has_api_key'] ? 'connected' : '' }}">
        <span class="dot"></span>
        <span>{{ $tebarSettings['has_api_key'] ? 'Tebar API Siap' : 'Tebar API Kosong' }}</span>
      </span>
      <span class="badge-type" id="header-ai-provider-pill">AI: {{ $aiSettings['provider_label'] ?? 'OpenAI Standard' }}</span>
      <span class="badge-type">Storage: Telegram Hybrid</span>
    </div>
  </div>

  @if ($errors->any())
    <div class="api-notice is-error" role="alert" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <span>{{ $errors->first() }}</span>
      </div>
    </div>
  @endif

  <form method="POST" action="{{ route('settings.update') }}" id="settings-main-form" class="settings-split-grid">
    @csrf

    <!-- Left 4-Column Navigation Menu -->
    <aside class="settings-nav-col">
      <div class="card settings-nav-card">
        <div class="bulk-hud-section-title">Menu Pengaturan</div>
        <div class="settings-nav-list" role="tablist" aria-label="Kategori Pengaturan">
          <button type="button" class="settings-nav-item is-active" data-settings-tab="tebar" role="tab" aria-selected="true">
            <span class="settings-nav-icon">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
            </span>
            <span class="settings-nav-meta">
              <strong>API Tebar</strong>
              <small>{{ $tebarSettings['has_api_key'] ? 'API Key Terhubung' : 'Belum diisi' }}</small>
            </span>
            <span class="settings-nav-dot {{ $tebarSettings['has_api_key'] ? 'is-ok' : '' }}" title="{{ $tebarSettings['has_api_key'] ? 'Terkonfigurasi' : 'Kosong' }}"></span>
          </button>

          <button type="button" class="settings-nav-item" data-settings-tab="ai" role="tab" aria-selected="false">
            <span class="settings-nav-icon">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z"/></svg>
            </span>
            <span class="settings-nav-meta">
              <strong>AI Provider</strong>
              <small id="nav-ai-provider-label">{{ $aiSettings['provider_label'] ?? 'OpenAI Standard' }}</small>
            </span>
            <span class="settings-nav-dot {{ $aiConfigured ? 'is-ok' : '' }}" title="{{ $aiConfigured ? 'Tersimpan' : 'Kosong' }}"></span>
          </button>

          <button type="button" class="settings-nav-item" data-settings-tab="telegram" role="tab" aria-selected="false">
            <span class="settings-nav-icon">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
            </span>
            <span class="settings-nav-meta">
              <strong>Telegram</strong>
              <small>{{ $tgConfigured ? 'Hybrid Aktif' : 'Butuh Token & Channel' }}</small>
            </span>
            <span class="settings-nav-dot {{ $tgConfigured ? 'is-ok' : '' }}" title="{{ $tgConfigured ? 'Aktif' : 'Belum diisi' }}"></span>
          </button>
        </div>

        <div class="bulk-hud-divider"></div>
        <div class="bulk-hud-section-title">Ringkasan Aktif</div>
        <div class="bulk-hud-metrics">
          <div class="bulk-hud-chip {{ $tebarSettings['has_api_key'] ? 'is-highlight' : '' }}">
            <span class="bulk-hud-label">API Tebar</span>
            <strong class="bulk-hud-value">{{ $tebarSettings['has_api_key'] ? 'Siap Terhubung' : 'Belum Diisi' }}</strong>
          </div>
          <div class="bulk-hud-chip">
            <span class="bulk-hud-label">Penyimpanan Hybrid</span>
            <strong class="bulk-hud-value" id="hud-tg-counts">{{ $storageSettings['telegram_count'] ?? 0 }} Telegram &middot; {{ $unsyncedCount }} Lokal</strong>
          </div>
        </div>
      </div>
    </aside>

    <!-- Right 8-Column Content Panels -->
    <div class="settings-content-col">
      <!-- Panel 1: API Tebar (API Key only) -->
      <section class="card bulk-section" data-settings-panel="tebar" style="display:flex;flex-direction:column;gap:12px;">
        <div class="bulk-step-head" style="margin-bottom:2px;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Konfigurasi API Tebar</h2>
            <p class="section-sub">Masukkan API Key Tebar Anda untuk memuat akun, membuat workspace, dan menjadwalkan post</p>
          </div>
          <span class="badge-status {{ $tebarSettings['has_api_key'] ? 'connected' : '' }}">
            <span class="dot"></span>
            <span>{{ $tebarSettings['has_api_key'] ? 'Terhubung' : 'Belum diisi' }}</span>
          </span>
        </div>

        <div class="field-group">
          <label for="tebar-api-key">Tebar API Key {{ $tebarSettings['has_api_key'] ? '('.$tebarSettings['masked_key'].')' : '' }}</label>
          <input type="password" id="tebar-api-key" name="tebar_api_key" class="field-control font-mono" placeholder="{{ $tebarSettings['has_api_key'] ? 'Kosongkan jika tidak ingin mengubah key' : 'tb_live_...' }}" />
          <span style="font-size:11.5px;color:var(--muted-text);">Dapatkan API Key dari dashboard akun Tebar Anda (scope read/write).</span>
          @if ($tebarSettings['has_api_key'])
            <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
              <input type="checkbox" name="clear_tebar_key" value="1" />
              <span>Hapus Tebar API Key tersimpan</span>
            </label>
          @endif
        </div>
      </section>

      <!-- Panel 2: Provider AI (Dropdown + Dynamic Custom Providers + Live Model Load + Test) -->
      <section class="card bulk-section" data-settings-panel="ai" hidden style="display:flex;flex-direction:column;gap:12px;">
        <div class="bulk-step-head" style="margin-bottom:2px;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Konfigurasi Provider AI (Bulk Generator)</h2>
            <p class="section-sub">Pilih preset provider, tambahkan <strong>Custom Provider</strong> dinamis (seperti 9Router / Ollama / LiteLLM), lalu muat daftar model otomatis</p>
          </div>
          <span class="badge-status {{ $aiConfigured ? 'connected' : '' }}">
            <span class="dot"></span>
            <span id="ai-badge-status-label">{{ $aiConfigured ? 'Tersimpan' : 'Belum diisi' }}</span>
          </span>
        </div>

        @php
          $builtInCatalog = array_filter($providerCatalog, fn ($m) => empty($m['is_custom']));
          $customCatalog = array_filter($providerCatalog, fn ($m) => ! empty($m['is_custom']));
        @endphp

        <div class="field-group">
          <label for="settings-ai-provider-select">Provider AI Aktif</label>
          <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <select id="settings-ai-provider-select" name="ai_provider" class="field-control" style="flex:1;min-width:220px;">
              <optgroup label="Preset Provider AI">
                @foreach ($builtInCatalog as $pKey => $meta)
                  <option value="{{ $pKey }}" {{ $selectedProvider === $pKey ? 'selected' : '' }}>{{ $meta['label'] }} ({{ $meta['badge'] }})</option>
                @endforeach
              </optgroup>
              <optgroup label="Custom Provider Saya" id="ai-custom-providers-optgroup" {{ empty($customCatalog) ? 'hidden' : '' }}>
                @foreach ($customCatalog as $pKey => $meta)
                  <option value="{{ $pKey }}" {{ $selectedProvider === $pKey ? 'selected' : '' }}>{{ $meta['label'] }} (Custom)</option>
                @endforeach
              </optgroup>
            </select>

            <button type="button" class="btn-secondary" id="btn-add-custom-provider" style="height:38px;padding:0 12px;font-size:12.5px;white-space:nowrap;">+ Custom Provider</button>
            <button type="button" class="btn-secondary" id="btn-delete-custom-provider" style="height:38px;padding:0 12px;font-size:12.5px;color:#b91c1c;border-color:#fecaca;white-space:nowrap;" {{ empty($selectedPreset['is_custom']) ? 'hidden' : '' }}>Hapus Custom</button>
            <button type="button" class="btn-primary" id="btn-load-ai-models" style="height:38px;padding:0 13px;font-size:12.5px;white-space:nowrap;">Load Model</button>
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
            <span style="font-size:11.5px;color:var(--muted-text);" id="ai-compat-desc">{{ $selectedPreset['description'] ?? 'Konfigurasi endpoint provider AI.' }}</span>
            <span style="font-size:11.5px;color:var(--primary);font-weight:600;" id="ai-models-status"></span>
          </div>
        </div>

        <!-- Unified OpenAI-Compatible & Custom Provider Fields -->
        <div id="settings-ai-compat" {{ $selectedProvider === 'cloudflare' ? 'hidden' : '' }} style="display:flex;flex-direction:column;gap:10px;padding-top:2px;">
          <div class="bulk-two-col">
            <div class="field-group">
              <label for="ai-base-url">Base URL Endpoint</label>
              <input type="url" id="ai-base-url" name="ai_base_url" class="field-control font-mono" value="{{ old('ai_base_url', $selectedPreset['base_url']) }}" placeholder="https://api.openai.com/v1" />
            </div>

            <div class="field-group">
              <label for="ai-api-key" id="ai-api-key-label">
                API Key
                <span id="ai-api-key-mask">{{ !empty($selectedPreset['has_key']) ? '('.$selectedPreset['masked_key'].')' : (!empty($selectedPreset['requires_api_key']) ? '' : '(Opsional)') }}</span>
              </label>
              <input type="password" id="ai-api-key" name="ai_api_key" class="field-control font-mono" placeholder="{{ !empty($selectedPreset['has_key']) ? 'Kosongkan jika tidak ingin mengubah' : 'Masukkan API Key...' }}" />
              <label class="option-check-row" id="ai-clear-key-wrap" style="margin-top:4px;font-size:11.5px;color:#b91c1c;" {{ empty($selectedPreset['has_key']) ? 'hidden' : '' }}>
                <input type="checkbox" name="clear_ai_key" id="ai-clear-key-cb" value="1" />
                <span>Hapus API Key provider ini</span>
              </label>
            </div>
          </div>

          <div class="bulk-two-col">
            <div class="field-group">
              <label for="ai-text-model-select">Model Teks / Caption</label>
              <select id="ai-text-model-select" name="ai_text_model" class="field-control font-mono">
                @php
                  $curAiText = (string) old('ai_text_model', $selectedPreset['text_model'] ?? '');
                  $aiTextSug = (array) ($selectedPreset['text_suggestions'] ?? []);
                @endphp
                <option value="">-- Pilih Model Teks (atau Load Model) --</option>
                @if ($curAiText !== '' && !in_array($curAiText, $aiTextSug, true))
                  <option value="{{ $curAiText }}" selected>{{ $curAiText }}</option>
                @endif
                @if (!empty($aiTextSug))
                  <optgroup label="Saran Preset">
                    @foreach ($aiTextSug as $sug)
                      <option value="{{ $sug }}" {{ $curAiText === $sug ? 'selected' : '' }}>{{ $sug }}</option>
                    @endforeach
                  </optgroup>
                @endif
                <option value="__manual__">+ Ketik ID Model Manual...</option>
              </select>
            </div>

            <div class="field-group">
              <label for="ai-image-model-select">Model Gambar <span style="font-weight:400;color:var(--muted-text);">(opsional jika didukung)</span></label>
              <select id="ai-image-model-select" name="ai_image_model" class="field-control font-mono">
                @php
                  $curAiImage = (string) old('ai_image_model', $selectedPreset['image_model'] ?? '');
                  $aiImageSug = (array) ($selectedPreset['image_suggestions'] ?? []);
                @endphp
                <option value="">-- Tidak dipakai / Pilih Model Gambar --</option>
                @if ($curAiImage !== '' && !in_array($curAiImage, $aiImageSug, true))
                  <option value="{{ $curAiImage }}" selected>{{ $curAiImage }}</option>
                @endif
                @if (!empty($aiImageSug))
                  <optgroup label="Saran Preset">
                    @foreach ($aiImageSug as $sug)
                      <option value="{{ $sug }}" {{ $curAiImage === $sug ? 'selected' : '' }}>{{ $sug }}</option>
                    @endforeach
                  </optgroup>
                @endif
                <option value="__manual__">+ Ketik ID Model Manual...</option>
              </select>
            </div>
          </div>

          <div class="field-group">
            <label for="ai-image-endpoint">Mode Endpoint Gambar</label>
            <select id="ai-image-endpoint" name="ai_image_endpoint" class="field-control">
              <option value="auto" {{ ($selectedPreset['image_endpoint'] ?? 'auto') === 'auto' ? 'selected' : '' }}>Auto (Gunakan /images/edits jika ada gambar acuan, fallback ke /images/generations)</option>
              <option value="edits" {{ ($selectedPreset['image_endpoint'] ?? 'auto') === 'edits' ? 'selected' : '' }}>Selalu /images/edits (OpenAI gpt-image-1 / Edit Referensi)</option>
              <option value="generations" {{ ($selectedPreset['image_endpoint'] ?? 'auto') === 'generations' ? 'selected' : '' }}>Selalu /images/generations (FLUX, DALL-E 3, OpenRouter, Together, xAI, Custom)</option>
            </select>
          </div>
        </div>

        <!-- Cloudflare Workers AI Fields -->
        <div id="settings-ai-cloudflare" {{ $selectedProvider !== 'cloudflare' ? 'hidden' : '' }} style="display:flex;flex-direction:column;gap:10px;padding-top:2px;">
          <div class="bulk-two-col">
            <div class="field-group">
              <label for="cloudflare-account-id">Cloudflare Account ID</label>
              <input type="text" id="cloudflare-account-id" name="cloudflare_account_id" class="field-control font-mono" value="{{ old('cloudflare_account_id', $aiSettings['cloudflare_account_id']) }}" placeholder="32-char Account ID" />
            </div>
            <div class="field-group">
              <label for="cloudflare-api-token">Cloudflare API Token {{ $aiSettings['has_cloudflare_token'] ? '('.$aiSettings['masked_cloudflare_token'].')' : '' }}</label>
              <input type="password" id="cloudflare-api-token" name="cloudflare_api_token" class="field-control font-mono" placeholder="{{ $aiSettings['has_cloudflare_token'] ? 'Kosongkan jika tidak ingin mengubah' : 'Workers AI Bearer Token' }}" />
              @if ($aiSettings['has_cloudflare_token'])
                <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
                  <input type="checkbox" name="clear_cloudflare_token" value="1" />
                  <span>Hapus Cloudflare Token tersimpan</span>
                </label>
              @endif
            </div>
          </div>
          <div class="bulk-two-col">
            <div class="field-group">
              <label for="cf-text-model-select">Model Teks (<code>@cf/...</code>)</label>
              <select id="cf-text-model-select" name="cloudflare_text_model" class="field-control font-mono">
                @php
                  $curCfText = (string) old('cloudflare_text_model', $aiSettings['cloudflare_text_model'] ?? '');
                  $cfTextSug = (array) ($providerCatalog['cloudflare']['text_suggestions'] ?? []);
                @endphp
                <option value="">-- Pilih Model Teks Cloudflare --</option>
                @if ($curCfText !== '' && !in_array($curCfText, $cfTextSug, true))
                  <option value="{{ $curCfText }}" selected>{{ $curCfText }}</option>
                @endif
                <optgroup label="Saran Preset Cloudflare">
                  @foreach ($cfTextSug as $sug)
                    <option value="{{ $sug }}" {{ $curCfText === $sug ? 'selected' : '' }}>{{ $sug }}</option>
                  @endforeach
                </optgroup>
                <option value="__manual__">+ Ketik ID Model Manual...</option>
              </select>
            </div>
            <div class="field-group">
              <label for="cf-image-model-select">Model Gambar (<code>@cf/...</code>)</label>
              <select id="cf-image-model-select" name="cloudflare_image_model" class="field-control font-mono">
                @php
                  $curCfImage = (string) old('cloudflare_image_model', $aiSettings['cloudflare_image_model'] ?? '');
                  $cfImageSug = (array) ($providerCatalog['cloudflare']['image_suggestions'] ?? []);
                @endphp
                <option value="">-- Pilih Model Gambar Cloudflare --</option>
                @if ($curCfImage !== '' && !in_array($curCfImage, $cfImageSug, true))
                  <option value="{{ $curCfImage }}" selected>{{ $curCfImage }}</option>
                @endif
                <optgroup label="Saran Preset Cloudflare">
                  @foreach ($cfImageSug as $sug)
                    <option value="{{ $sug }}" {{ $curCfImage === $sug ? 'selected' : '' }}>{{ $sug }}</option>
                  @endforeach
                </optgroup>
                <option value="__manual__">+ Ketik ID Model Manual...</option>
              </select>
              <span style="font-size:11px;color:var(--muted-text);">Untuk edit gambar acuan gunakan seri <code>flux-2-*</code> atau <code>img2img</code>.</span>
            </div>
          </div>
        </div>

        <!-- AI Connection & Image Generation Test Panel -->
        <div class="ai-test-panel">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
            <div>
              <strong style="font-size:13px;color:var(--heading);">Tes Provider AI (Teks &amp; Gambar)</strong>
              <div style="font-size:11.5px;color:var(--muted-text);">Uji koneksi model teks maupun hasil generate gambar langsung dari konfigurasi di atas (bahkan sebelum disimpan).</div>
            </div>
          </div>

          <div class="field-group">
            <label for="ai-test-image-prompt">Prompt Tes Gambar (opsional)</label>
            <input type="text" id="ai-test-image-prompt" class="field-control" placeholder="Modern minimalist coffee cup product photography on warm oak table, soft studio light" />
          </div>

          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn-secondary" id="btn-test-ai-text" style="height:34px;padding:0 13px;font-size:12.5px;">Tes Generate Teks</button>
            <button type="button" class="btn-secondary" id="btn-test-ai-image" style="height:34px;padding:0 13px;font-size:12.5px;">Tes Generate Gambar</button>
          </div>

          <div id="ai-test-result-box" class="ai-test-result" hidden></div>
        </div>
      </section>

      <!-- Panel 3: Penyimpanan Media (Telegram Hybrid Only) -->
      <section class="card bulk-section" data-settings-panel="telegram" hidden style="display:flex;flex-direction:column;gap:12px;">
        <input type="hidden" name="storage_driver" value="telegram_hybrid" />

        <div class="bulk-step-head" style="margin-bottom:2px;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Penyimpanan Media (Telegram Hybrid)</h2>
            <p class="section-sub">Seluruh gambar otomatis disimpan ke Private Channel Telegram (tanpa kompresi via <code>sendDocument</code>) dengan cache lokal untuk preview cepat</p>
          </div>
          <span class="badge-status {{ $tgConfigured ? 'connected' : '' }}">
            <span class="dot"></span>
            <span>{{ $tgConfigured ? 'Hybrid Aktif' : 'Butuh Bot & Channel' }}</span>
          </span>
        </div>

        <div class="bulk-two-col">
          <div class="field-group">
            <label for="telegram-chat-id">Private Channel / Chat ID</label>
            <input type="text" id="telegram-chat-id" name="telegram_chat_id" class="field-control font-mono" value="{{ old('telegram_chat_id', $storageSettings['chat_id'] ?? '') }}" placeholder="-1001234567890" />
            <span style="font-size:11px;color:var(--muted-text);">Buat Private Channel, tambahkan bot sebagai <strong>Admin</strong>, lalu isi ID channel (biasanya diawali <code>-100...</code>).</span>
          </div>

          <div class="field-group">
            <label for="telegram-bot-token">Telegram Bot Token (@BotFather) {{ ($storageSettings['has_bot_token'] ?? false) ? '('.$storageSettings['masked_bot_token'].')' : '' }}</label>
            <input type="password" id="telegram-bot-token" name="telegram_bot_token" class="field-control font-mono" placeholder="{{ ($storageSettings['has_bot_token'] ?? false) ? 'Kosongkan jika tidak ingin mengubah token' : '123456789:AAH...' }}" />
            @if ($storageSettings['has_bot_token'] ?? false)
              <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
                <input type="checkbox" name="clear_telegram_token" value="1" />
                <span>Hapus Bot Token tersimpan</span>
              </label>
            @endif
          </div>
        </div>

        <div class="field-group">
          <label for="storage-auto-delete-policy">Hapus Otomatis Gambar Setelah Terupload ke Tebar</label>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <select id="storage-auto-delete-policy" name="storage_auto_delete_policy" class="field-control" style="max-width:340px;">
              @foreach (($storageSettings['auto_delete_options'] ?? []) as $policyKey => $policyLabel)
                <option value="{{ $policyKey }}" @selected(old('storage_auto_delete_policy', $storageSettings['auto_delete_policy'] ?? 'never') === $policyKey)>{{ $policyLabel }}</option>
              @endforeach
            </select>
            <button type="button" class="btn-secondary" id="btn-prune-expired-media" style="height:36px;padding:0 13px;font-size:12.5px;">
              Bersihkan Jatuh Tempo ({{ $storageSettings['expired_delete_count'] ?? 0 }})
            </button>
          </div>
          <span id="media-retention-status" style="font-size:11.5px;color:var(--muted-text);">
            Berlaku otomatis saat gambar berhasil diupload/dijadwalkan ke Tebar (dapat juga diubah langsung per batch/post). Saat ini {{ $storageSettings['scheduled_delete_count'] ?? 0 }} gambar terjadwal hapus otomatis.
          </span>
        </div>

        <div class="field-group">
          <label>Status &amp; Utilitas Telegram Hybrid</label>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn-secondary" id="btn-test-tg-storage" style="height:36px;padding:0 13px;font-size:12.5px;">Tes Koneksi Bot &amp; Channel</button>

            @if ($unsyncedCount > 0)
              <button type="button" class="btn-secondary" id="btn-sync-tg-storage" style="height:36px;padding:0 13px;font-size:12.5px;">
                Migrasi {{ $unsyncedCount }} Aset Lokal ke Telegram
              </button>
            @endif

            <span id="tg-all-synced-pill" class="badge-status connected" {{ $unsyncedCount > 0 ? 'hidden' : '' }}>
              <span class="dot"></span>
              <span>Semua aset sudah tersinkron ke Telegram</span>
            </span>
          </div>
          <span id="tg-storage-test-result" style="font-size:11.5px;color:var(--muted-text);">
            Mode: <strong>Hybrid (Telegram + Cache Lokal)</strong> &middot; {{ $storageSettings['telegram_count'] ?? 0 }} aset di Telegram &middot; {{ $unsyncedCount }} belum dimigrasi.
          </span>
        </div>
      </section>

      <div class="card bulk-wizard-footer">
        <span style="font-size:12.5px;color:var(--muted-text);">Seluruh tab disimpan ke pengaturan pribadi Anda.</span>
        <div style="display:flex;align-items:center;gap:10px;">
          <a href="{{ route('posts.bulk') }}" class="btn-secondary">Kembali ke Bulk Post</a>
          <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan Pengaturan</button>
        </div>
      </div>
    </div>
  </form>

  <!-- Modal Tambah Custom Provider AI Dinamis -->
  <div class="modal-backdrop" id="custom-provider-modal" role="dialog" aria-modal="true" aria-labelledby="custom-provider-modal-title">
    <div class="modal-card" style="max-width:500px;">
      <div class="modal-head">
        <h3 id="custom-provider-modal-title">Tambah Custom AI Provider</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-custom-provider" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form id="custom-provider-create-form">
        <div class="modal-body" style="gap:11px;">
          <div class="field-group">
            <label for="cp-name">Nama Provider</label>
            <input type="text" id="cp-name" class="field-control" placeholder="Contoh: 9Router Lokal, Ollama Studio, Proxy Gemini" required maxlength="80" />
          </div>
          <div class="field-group">
            <label for="cp-base-url">Base URL (OpenAI-Compatible)</label>
            <input type="url" id="cp-base-url" class="field-control font-mono" placeholder="http://localhost:20128/v1" required />
          </div>
          <div class="field-group">
            <label for="cp-api-key">API Key (opsional)</label>
            <input type="password" id="cp-api-key" class="field-control font-mono" placeholder="Kosongkan jika localhost / tanpa key" />
          </div>
          <div class="bulk-two-col">
            <div class="field-group">
              <label for="cp-text-model">Model Teks Awal (opsional)</label>
              <input type="text" id="cp-text-model" class="field-control font-mono" placeholder="Kosongkan untuk auto-load" />
            </div>
            <div class="field-group">
              <label for="cp-image-model">Model Gambar Awal (opsional)</label>
              <input type="text" id="cp-image-model" class="field-control font-mono" placeholder="flux / dall-e-3 / gpt-image-1" />
            </div>
          </div>
          <div class="field-group">
            <label for="cp-image-endpoint">Mode Endpoint Gambar</label>
            <select id="cp-image-endpoint" class="field-control">
              <option value="auto">Auto (/images/edits → fallback /images/generations)</option>
              <option value="edits">Selalu /images/edits</option>
              <option value="generations">Selalu /images/generations</option>
            </select>
          </div>
        </div>
        <div class="modal-foot">
          <button type="button" class="btn-secondary" id="btn-cancel-custom-provider">Batal</button>
          <button type="submit" class="btn-primary">Simpan &amp; Load Model</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    window.__TEBAR_AI_PRESETS__ = @json($providerPresets);
    window.__TEBAR_AI_CATALOG__ = @json($providerCatalog);

    (function () {
      const tabs = document.querySelectorAll('[data-settings-tab]');
      const panels = document.querySelectorAll('[data-settings-panel]');
      const storageKey = 'tebar_settings_active_tab';

      function activateSettingsTab(name, persist = true) {
        const allowed = Array.from(tabs).map((b) => b.getAttribute('data-settings-tab'));
        const valid = allowed.includes(name) ? name : (allowed[0] || 'tebar');
        tabs.forEach((btn) => {
          const isActive = btn.getAttribute('data-settings-tab') === valid;
          btn.classList.toggle('is-active', isActive);
          btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        panels.forEach((panel) => {
          panel.hidden = panel.getAttribute('data-settings-panel') !== valid;
        });
        if (persist) {
          try { sessionStorage.setItem(storageKey, valid); } catch {}
        }
        if (valid === 'ai') {
          window.dispatchEvent(new CustomEvent('tebar:ai-tab-activated'));
        }
      }

      tabs.forEach((btn) => {
        btn.addEventListener('click', () => activateSettingsTab(btn.getAttribute('data-settings-tab')));
      });

      const hashTab = window.location.hash.replace('#', '');
      let savedTab = '';
      try { savedTab = sessionStorage.getItem(storageKey) || ''; } catch {}
      activateSettingsTab(hashTab || savedTab || 'tebar', false);
    })();

    (function () {
      let presets = window.__TEBAR_AI_PRESETS__ || {};
      let catalog = window.__TEBAR_AI_CATALOG__ || {};
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

      const providerSelect = document.getElementById('settings-ai-provider-select');
      const customOptgroup = document.getElementById('ai-custom-providers-optgroup');
      const addCustomBtn = document.getElementById('btn-add-custom-provider');
      const deleteCustomBtn = document.getElementById('btn-delete-custom-provider');
      const loadModelsBtn = document.getElementById('btn-load-ai-models');
      const modelsStatusEl = document.getElementById('ai-models-status');

      const compatWrap = document.getElementById('settings-ai-compat');
      const cfWrap = document.getElementById('settings-ai-cloudflare');
      const compatDesc = document.getElementById('ai-compat-desc');
      const baseUrlInput = document.getElementById('ai-base-url');
      const apiKeyInput = document.getElementById('ai-api-key');
      const apiKeyMask = document.getElementById('ai-api-key-mask');
      const clearWrap = document.getElementById('ai-clear-key-wrap');
      const clearCb = document.getElementById('ai-clear-key-cb');

      const textModelSelect = document.getElementById('ai-text-model-select');
      const imageModelSelect = document.getElementById('ai-image-model-select');
      const imageEndpointInput = document.getElementById('ai-image-endpoint');

      const cfTextSelect = document.getElementById('cf-text-model-select');
      const cfImageSelect = document.getElementById('cf-image-model-select');

      const navAiLabel = document.getElementById('nav-ai-provider-label');
      const headerAiPill = document.getElementById('header-ai-provider-pill');

      const form = document.getElementById('settings-main-form');
      const testTgBtn = document.getElementById('btn-test-tg-storage');
      const syncTgBtn = document.getElementById('btn-sync-tg-storage');
      const pruneMediaBtn = document.getElementById('btn-prune-expired-media');
      const allSyncedPill = document.getElementById('tg-all-synced-pill');
      const tgResultEl = document.getElementById('tg-storage-test-result');
      const retentionStatusEl = document.getElementById('media-retention-status');
      const hudTgCounts = document.getElementById('hud-tg-counts');
      const testAiTextBtn = document.getElementById('btn-test-ai-text');
      const testAiImageBtn = document.getElementById('btn-test-ai-image');
      const aiTestResultBox = document.getElementById('ai-test-result-box');

      function appSwal() {
        return window.TebarApp || {};
      }

      function esc(str) {
        return String(str ?? '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;');
      }

      function selectValue(selectEl) {
        if (!selectEl || selectEl.value === '__manual__') return '';
        return (selectEl.value || '').trim();
      }

      function syncModelDropdown(selectEl, preferredVal, loadedList, presetList) {
        if (!selectEl) return;
        const currentVal = (preferredVal !== undefined && preferredVal !== null ? String(preferredVal) : selectValue(selectEl)).trim();
        const loaded = Array.isArray(loadedList) ? loadedList : [];
        const suggested = Array.isArray(presetList) ? presetList : [];

        const known = new Set([...loaded, ...suggested]);
        let html = `<option value="">-- Pilih Model (${loaded.length > 0 ? loaded.length + ' model live' : suggested.length + ' saran'}) --</option>`;

        if (currentVal && !known.has(currentVal)) {
          html += `<option value="${esc(currentVal)}">${esc(currentVal)} (tersimpan)</option>`;
        }
        if (loaded.length > 0) {
          html += `<optgroup label="Model Live dari Provider (${loaded.length})">${loaded.map((m) => `<option value="${esc(m)}">${esc(m)}</option>`).join('')}</optgroup>`;
        }
        if (suggested.length > 0) {
          const rest = suggested.filter((s) => !loaded.includes(s));
          if (rest.length > 0) {
            html += `<optgroup label="Saran Preset">${rest.map((m) => `<option value="${esc(m)}">${esc(m)}</option>`).join('')}</optgroup>`;
          }
        }
        html += `<option value="__manual__">+ Ketik ID Model Manual...</option>`;
        selectEl.innerHTML = html;

        if (currentVal && Array.from(selectEl.options).some((o) => o.value === currentVal)) {
          selectEl.value = currentVal;
          selectEl.dataset.prevValue = currentVal;
        } else if (!currentVal && loaded.length > 0) {
          selectEl.value = loaded[0];
          selectEl.dataset.prevValue = loaded[0];
        } else {
          selectEl.dataset.prevValue = selectEl.value || '';
        }
      }

      function wireModelSelect(selectEl) {
        if (!selectEl) return;
        selectEl.dataset.prevValue = selectEl.value || '';
        selectEl.addEventListener('change', async () => {
          if (selectEl.value !== '__manual__') {
            selectEl.dataset.prevValue = selectEl.value;
            return;
          }
          const prev = selectEl.dataset.prevValue || '';
          const Swal = window.Swal;
          let typed = '';
          if (Swal) {
            const res = await Swal.fire({
              title: 'Input ID Model Manual',
              input: 'text',
              inputValue: prev,
              inputPlaceholder: 'contoh: gpt-4o-mini / @cf/meta/...',
              showCancelButton: true,
              confirmButtonText: 'Pakai Model',
              cancelButtonText: 'Batal',
            });
            typed = res.isConfirmed ? String(res.value || '').trim() : '';
          }
          if (!typed) {
            selectEl.value = prev;
            return;
          }
          if (!Array.from(selectEl.options).some((o) => o.value === typed)) {
            const opt = document.createElement('option');
            opt.value = typed;
            opt.textContent = typed;
            const manualOpt = selectEl.querySelector('option[value="__manual__"]');
            selectEl.insertBefore(opt, manualOpt || null);
          }
          selectEl.value = typed;
          selectEl.dataset.prevValue = typed;
        });
      }
      wireModelSelect(textModelSelect);
      wireModelSelect(imageModelSelect);
      wireModelSelect(cfTextSelect);
      wireModelSelect(cfImageSelect);

      function collectAiPayload() {
        return {
          ai_provider: providerSelect?.value || 'openai',
          ai_base_url: baseUrlInput?.value || '',
          ai_api_key: apiKeyInput?.value || '',
          ai_text_model: selectValue(textModelSelect),
          ai_image_model: selectValue(imageModelSelect),
          ai_image_endpoint: imageEndpointInput?.value || 'auto',
          cloudflare_account_id: document.getElementById('cloudflare-account-id')?.value || '',
          cloudflare_api_token: document.getElementById('cloudflare-api-token')?.value || '',
          cloudflare_text_model: selectValue(cfTextSelect),
          cloudflare_image_model: selectValue(cfImageSelect),
          test_image_prompt: document.getElementById('ai-test-image-prompt')?.value || ''
        };
      }

      function applyProviderSelection(provider, { autoLoad = true } = {}) {
        const meta = catalog[provider] || {};
        const p = presets[provider] || {};

        if (navAiLabel && meta.label) navAiLabel.textContent = meta.label;
        if (headerAiPill && meta.label) headerAiPill.textContent = 'AI: ' + meta.label;
        if (deleteCustomBtn) deleteCustomBtn.hidden = !Boolean(meta.is_custom || p.is_custom);
        if (modelsStatusEl) modelsStatusEl.textContent = '';

        if (provider === 'cloudflare') {
          if (compatWrap) compatWrap.hidden = true;
          if (cfWrap) cfWrap.hidden = false;
          if (compatDesc) compatDesc.textContent = meta.description || '';
          syncModelDropdown(cfTextSelect, undefined, [], meta.text_suggestions || []);
          syncModelDropdown(cfImageSelect, undefined, [], meta.image_suggestions || []);
          const hasCfCreds = Boolean(document.getElementById('cloudflare-account-id')?.value.trim()) &&
            (Boolean(document.getElementById('cloudflare-api-token')?.value.trim()) || Boolean(@json($aiSettings['has_cloudflare_token'])));
          if (autoLoad && hasCfCreds) loadModelsFromProvider({ silent: true });
          return;
        }

        if (compatWrap) compatWrap.hidden = false;
        if (cfWrap) cfWrap.hidden = true;

        if (compatDesc) compatDesc.textContent = p.description || meta.description || '';
        if (baseUrlInput) baseUrlInput.value = p.base_url || meta.default_base_url || '';
        if (imageEndpointInput) imageEndpointInput.value = p.image_endpoint || meta.image_endpoint || 'auto';
        if (apiKeyInput) {
          apiKeyInput.value = '';
          apiKeyInput.placeholder = p.has_key ? 'Kosongkan jika tidak ingin mengubah' : (p.requires_api_key ? 'Masukkan API Key...' : 'Opsional (kosongkan jika tanpa auth)');
        }
        if (apiKeyMask) {
          apiKeyMask.textContent = p.has_key ? `(${p.masked_key})` : (p.requires_api_key ? '' : '(Opsional)');
        }
        if (clearWrap) clearWrap.hidden = !p.has_key;
        if (clearCb) clearCb.checked = false;

        const nextTextModel = p.text_model ?? meta.default_text_model ?? '';
        const nextImageModel = p.image_model ?? meta.default_image_model ?? '';
        syncModelDropdown(textModelSelect, nextTextModel, [], p.text_suggestions || meta.text_suggestions || []);
        syncModelDropdown(imageModelSelect, nextImageModel, [], p.image_suggestions || meta.image_suggestions || []);

        const canAutoLoad = Boolean(p.base_url || meta.default_base_url) && (Boolean(p.has_key) || !Boolean(p.requires_api_key ?? meta.requires_api_key ?? true));
        if (autoLoad && canAutoLoad) {
          loadModelsFromProvider({ silent: true });
        }
      }

      async function loadModelsFromProvider({ silent = false } = {}) {
        const provider = providerSelect?.value || 'openai';
        const isCf = provider === 'cloudflare';
        if (loadModelsBtn) loadModelsBtn.disabled = true;
        if (modelsStatusEl) {
          modelsStatusEl.style.color = 'var(--muted-text)';
          modelsStatusEl.textContent = 'Memuat daftar model dari provider...';
        }
        if (!silent) {
          appSwal().swalLoading?.('Memuat Daftar Model...', 'Menghubungi endpoint model provider...');
        }

        try {
          const res = await fetch(@json(route('settings.ai.models')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(collectAiPayload())
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            const msg = data?.message || `HTTP ${res.status}`;
            if (modelsStatusEl) {
              modelsStatusEl.style.color = '#b45309';
              modelsStatusEl.textContent = silent ? `Belum dapat memuat otomatis (${msg})` : msg;
            }
            if (!silent) {
              await appSwal().swalAlert?.('error', 'Gagal Memuat Model', msg);
            }
            return;
          }

          const all = Array.isArray(data.all_models) ? data.all_models : [];
          const textLoaded = Array.isArray(data.text_models) && data.text_models.length > 0 ? data.text_models : all;
          const imageLoaded = Array.isArray(data.image_models) && data.image_models.length > 0 ? data.image_models : all;
          const meta = catalog[provider] || {};

          if (isCf) {
            syncModelDropdown(cfTextSelect, undefined, textLoaded, meta.text_suggestions || []);
            syncModelDropdown(cfImageSelect, undefined, imageLoaded, meta.image_suggestions || []);
          } else {
            syncModelDropdown(textModelSelect, undefined, textLoaded, meta.text_suggestions || []);
            syncModelDropdown(imageModelSelect, undefined, imageLoaded, meta.image_suggestions || []);
          }

          if (modelsStatusEl) {
            modelsStatusEl.style.color = '#047857';
            modelsStatusEl.textContent = data.message || `${data.count} model dimuat.`;
          }
          if (!silent) {
            await appSwal().swalAlert?.('success', 'Model Berhasil Dimuat', `${data.message} Pilih model pada dropdown Teks / Gambar.`);
          }
        } catch (err) {
          if (modelsStatusEl) {
            modelsStatusEl.style.color = '#b91c1c';
            modelsStatusEl.textContent = err.message;
          }
          if (!silent) {
            await appSwal().swalAlert?.('error', 'Gagal Memuat Model', err.message);
          }
        } finally {
          if (loadModelsBtn) loadModelsBtn.disabled = false;
        }
      }

      providerSelect?.addEventListener('change', () => {
        applyProviderSelection(providerSelect.value, { autoLoad: true });
      });

      loadModelsBtn?.addEventListener('click', () => loadModelsFromProvider({ silent: false }));

      // Auto-load models when user switches to AI tab and current provider is already configured
      let didInitialAutoLoad = false;
      window.addEventListener('tebar:ai-tab-activated', () => {
        if (!didInitialAutoLoad) {
          didInitialAutoLoad = true;
          applyProviderSelection(providerSelect?.value || 'openai', { autoLoad: true });
        }
      });
      if (!document.querySelector('[data-settings-panel="ai"]')?.hidden) {
        didInitialAutoLoad = true;
        applyProviderSelection(providerSelect?.value || 'openai', { autoLoad: true });
      }

      // Dynamic Custom Providers CRUD (+ Tambah Custom Provider & Hapus Custom)
      const cpModal = document.getElementById('custom-provider-modal');
      const cpForm = document.getElementById('custom-provider-create-form');
      const closeCpModal = () => cpModal?.classList.remove('open');

      addCustomBtn?.addEventListener('click', () => {
        cpForm?.reset();
        cpModal?.classList.add('open');
        document.getElementById('cp-name')?.focus();
      });
      document.getElementById('btn-close-custom-provider')?.addEventListener('click', closeCpModal);
      document.getElementById('btn-cancel-custom-provider')?.addEventListener('click', closeCpModal);
      cpModal?.addEventListener('click', (e) => {
        if (e.target === cpModal) closeCpModal();
      });

      function rebuildCustomOptgroup(newCatalog, selectedKey) {
        if (!customOptgroup) return;
        const customEntries = Object.values(newCatalog || {}).filter((m) => m && m.is_custom);
        customOptgroup.hidden = customEntries.length === 0;
        customOptgroup.innerHTML = customEntries
          .map((m) => `<option value="${esc(m.key)}">${esc(m.label)} (Custom)</option>`)
          .join('');
        if (providerSelect && selectedKey) {
          providerSelect.value = selectedKey;
        }
      }

      cpForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payloadBody = {
          name: document.getElementById('cp-name')?.value.trim() || '',
          base_url: document.getElementById('cp-base-url')?.value.trim() || '',
          api_key: document.getElementById('cp-api-key')?.value || '',
          text_model: document.getElementById('cp-text-model')?.value.trim() || '',
          image_model: document.getElementById('cp-image-model')?.value.trim() || '',
          image_endpoint: document.getElementById('cp-image-endpoint')?.value || 'auto'
        };

        appSwal().swalLoading?.('Menambah Custom Provider...', 'Menyimpan konfigurasi endpoint baru...');
        try {
          const res = await fetch(@json(route('settings.ai.custom.store')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payloadBody)
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
            await appSwal().swalAlert?.('error', 'Gagal Menambah Custom Provider', firstErr || data?.message || `HTTP ${res.status}`);
            return;
          }

          if (data.catalog) catalog = data.catalog;
          if (data.presets) presets = data.presets;
          rebuildCustomOptgroup(catalog, data.provider_id);
          closeCpModal();
          if (typeof Swal !== 'undefined') Swal.close();
          applyProviderSelection(data.provider_id, { autoLoad: true });
          appSwal().showToast?.(data.message || 'Custom provider ditambahkan.', 'success');
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Gagal Menambah Custom Provider', err.message);
        }
      });

      deleteCustomBtn?.addEventListener('click', async () => {
        const provider = providerSelect?.value || '';
        const meta = catalog[provider];
        if (!provider || !meta?.is_custom) return;

        const confirmed = await appSwal().swalConfirm?.({
          title: 'Hapus Custom Provider?',
          text: `Hapus "${meta.label}" dari daftar provider Anda?`,
          icon: 'warning',
          confirmButtonText: 'Ya, Hapus',
          danger: true
        });
        if (!confirmed) return;

        appSwal().swalLoading?.('Menghapus Custom Provider...', `Menghapus ${meta.label}...`);
        try {
          const res = await fetch(@json(url('/settings/ai-custom-provider')) + '/' + encodeURIComponent(provider), {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            await appSwal().swalAlert?.('error', 'Gagal Menghapus', data?.message || `HTTP ${res.status}`);
            return;
          }

          if (data.catalog) catalog = data.catalog;
          if (data.presets) presets = data.presets;
          const next = data.active_provider || 'openai';
          rebuildCustomOptgroup(catalog, next);
          if (typeof Swal !== 'undefined') Swal.close();
          applyProviderSelection(next, { autoLoad: false });
          appSwal().showToast?.(data.message || 'Custom provider dihapus.', 'success');
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Gagal Menghapus', err.message);
        }
      });

      form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        appSwal().swalLoading?.('Menyimpan Pengaturan', 'Menyimpan konfigurasi pribadi Anda...');
        try {
          const res = await fetch(form.getAttribute('action'), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: new FormData(form)
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
            const msg = firstErr || data?.message || `HTTP ${res.status}`;
            await appSwal().swalAlert?.('error', 'Gagal Menyimpan Pengaturan', msg);
            return;
          }
          await appSwal().swalAlert?.('success', 'Pengaturan Tersimpan', data.message || 'Semua pengaturan berhasil disimpan.');
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Gagal Menyimpan Pengaturan', err.message || 'Terjadi kesalahan jaringan.');
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });

      testAiTextBtn?.addEventListener('click', async () => {
        testAiTextBtn.disabled = true;
        appSwal().swalLoading?.('Menguji AI Teks...', 'Mengirim prompt uji ke provider AI aktif...');
        try {
          const res = await fetch(@json(route('settings.ai.test-text')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(collectAiPayload())
          });
          const data = await res.json().catch(() => ({}));
          const ok = res.ok && data.ok;
          if (aiTestResultBox) {
            aiTestResultBox.hidden = false;
            aiTestResultBox.innerHTML = ok
              ? `<div style="font-weight:700;color:#047857;">${esc(data.message)}</div><div style="color:var(--body);white-space:pre-wrap;">${esc(data.preview_text || '')}</div>`
              : `<div style="font-weight:700;color:#b91c1c;">Tes Teks Gagal</div><div style="color:#b91c1c;">${esc(data.message || 'HTTP ' + res.status)}</div>`;
          }
          await appSwal().swalAlert?.(ok ? 'success' : 'error', ok ? 'Tes AI Teks Berhasil' : 'Tes AI Teks Gagal', ok ? (data.preview_text || data.message) : (data.message || 'Gagal menguji model teks.'));
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Tes AI Teks Gagal', err.message);
        } finally {
          testAiTextBtn.disabled = false;
        }
      });

      testAiImageBtn?.addEventListener('click', async () => {
        testAiImageBtn.disabled = true;
        appSwal().swalLoading?.('Menguji Generate Gambar...', 'Menghasilkan gambar uji dari provider AI (dapat memakan 10-30 detik)...');
        try {
          const res = await fetch(@json(route('settings.ai.test-image')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(collectAiPayload())
          });
          const data = await res.json().catch(() => ({}));
          const ok = res.ok && data.ok && data.image_data_url;
          if (!ok) {
            const msg = data?.message || `HTTP ${res.status}`;
            if (aiTestResultBox) {
              aiTestResultBox.hidden = false;
              aiTestResultBox.innerHTML = `<div style="font-weight:700;color:#b91c1c;">Tes Generate Gambar Gagal</div><div style="color:#b91c1c;">${esc(msg)}</div>`;
            }
            await appSwal().swalAlert?.('error', 'Tes Gambar Gagal', msg);
            return;
          }

          if (aiTestResultBox) {
            aiTestResultBox.hidden = false;
            aiTestResultBox.innerHTML = `
              <div style="font-weight:700;color:#047857;">${esc(data.message)}</div>
              <img src="${data.image_data_url}" alt="Hasil Tes Generate Gambar AI" class="ai-test-image-preview" />
            `;
          }

          if (typeof Swal !== 'undefined') {
            await Swal.fire({
              icon: 'success',
              title: 'Tes Generate Gambar Berhasil',
              html: `
                <div style="display:flex;flex-direction:column;align-items:center;gap:10px;margin-top:6px;">
                  <div style="font-size:12.5px;color:var(--muted-text);">${esc(data.message)}</div>
                  <img src="${data.image_data_url}" alt="Preview AI Image" style="max-width:100%;max-height:320px;border-radius:10px;border:1px solid var(--border);" />
                </div>
              `,
              width: 500,
              confirmButtonText: 'OK',
              buttonsStyling: false,
              customClass: {
                popup: 'tebar-swal-popup',
                title: 'tebar-swal-title',
                htmlContainer: 'tebar-swal-html',
                actions: 'tebar-swal-actions',
                confirmButton: 'tebar-swal-confirm'
              }
            });
          }
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Tes Gambar Gagal', err.message);
        } finally {
          testAiImageBtn.disabled = false;
        }
      });

      testTgBtn?.addEventListener('click', async () => {
        testTgBtn.disabled = true;
        if (tgResultEl) {
          tgResultEl.style.color = 'var(--muted-text)';
          tgResultEl.textContent = 'Menguji koneksi ke Telegram Bot API...';
        }
        appSwal().swalLoading?.('Menguji Koneksi Telegram', 'Menghubungi Bot API dan memverifikasi akses channel...');
        try {
          const res = await fetch(@json(route('settings.telegram.test')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              bot_token: document.getElementById('telegram-bot-token')?.value || '',
              chat_id: document.getElementById('telegram-chat-id')?.value || ''
            })
          });
          const data = await res.json().catch(() => ({}));
          const ok = res.ok && data.ok;
          const msg = data.message || (ok ? 'Koneksi Telegram berhasil.' : 'Gagal menguji koneksi.');
          if (tgResultEl) {
            tgResultEl.style.color = ok ? '#047857' : '#b91c1c';
            tgResultEl.textContent = msg;
          }
          await appSwal().swalAlert?.(ok ? 'success' : 'error', ok ? 'Koneksi Telegram Siap' : 'Koneksi Telegram Gagal', msg);
        } catch (err) {
          if (tgResultEl) {
            tgResultEl.style.color = '#b91c1c';
            tgResultEl.textContent = 'Error: ' + err.message;
          }
          await appSwal().swalAlert?.('error', 'Koneksi Telegram Gagal', err.message);
        } finally {
          testTgBtn.disabled = false;
        }
      });

      syncTgBtn?.addEventListener('click', async () => {
        const confirmed = appSwal().swalConfirm
          ? await appSwal().swalConfirm({
              title: 'Migrasi Aset Lokal ke Telegram?',
              text: 'Seluruh file gambar lokal yang belum memiliki ID Telegram akan diunggah ke Private Channel Telegram.',
              icon: 'question',
              confirmButtonText: 'Ya, Mulai Migrasi'
            })
          : true;
        if (!confirmed) return;

        syncTgBtn.disabled = true;
        if (tgResultEl) {
          tgResultEl.style.color = 'var(--muted-text)';
          tgResultEl.textContent = 'Mengunggah aset lokal ke Telegram Channel...';
        }
        appSwal().swalLoading?.('Migrasi Aset ke Telegram', 'Sedang mengunggah file lokal ke Telegram Bot API...');
        try {
          const res = await fetch(@json(route('settings.telegram.sync')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }
          });
          const data = await res.json().catch(() => ({}));
          const ok = res.ok && data.ok;
          const msg = data.message || (ok ? 'Migrasi selesai.' : 'Migrasi gagal.');
          if (tgResultEl) {
            tgResultEl.style.color = ok ? '#047857' : '#b91c1c';
            tgResultEl.textContent = msg;
          }
          if (ok && Number(data.remaining_unsynced ?? 0) === 0) {
            syncTgBtn.remove();
            if (allSyncedPill) allSyncedPill.hidden = false;
            if (hudTgCounts) hudTgCounts.textContent = 'Semua tersinkron di Telegram';
          }
          await appSwal().swalAlert?.(ok ? 'success' : 'error', ok ? 'Migrasi Selesai' : 'Migrasi Gagal', msg);
        } catch (err) {
          if (tgResultEl) {
            tgResultEl.style.color = '#b91c1c';
            tgResultEl.textContent = 'Error: ' + err.message;
          }
          await appSwal().swalAlert?.('error', 'Migrasi Gagal', err.message);
        } finally {
          if (syncTgBtn && document.body.contains(syncTgBtn)) {
            syncTgBtn.disabled = false;
          }
        }
      });

      pruneMediaBtn?.addEventListener('click', async () => {
        pruneMediaBtn.disabled = true;
        appSwal().swalLoading?.('Membersihkan Gambar', 'Menghapus gambar yang sudah melewati jadwal retensi...');
        try {
          const res = await fetch(@json(route('settings.media.prune')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }
          });
          const data = await res.json().catch(() => ({}));
          const ok = res.ok && data.ok;
          const msg = data.message || (ok ? 'Pembersihan selesai.' : 'Gagal membersihkan gambar.');
          if (ok) {
            pruneMediaBtn.textContent = 'Bersihkan Jatuh Tempo (0)';
            if (retentionStatusEl) retentionStatusEl.textContent = msg;
          }
          await appSwal().swalAlert?.(ok ? 'success' : 'error', ok ? 'Pembersihan Selesai' : 'Gagal', msg);
        } catch (err) {
          await appSwal().swalAlert?.('error', 'Gagal', err.message);
        } finally {
          pruneMediaBtn.disabled = false;
        }
      });
    })();
  </script>
@endsection
