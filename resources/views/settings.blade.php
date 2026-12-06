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
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">API Tebar &amp; Provider AI</p>
    </div>
    <a href="{{ route('posts.bulk') }}" class="btn-secondary">Bulk Post</a>
  </header>
@endsection

@section('content')
  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">Pengaturan API Tebar &amp; Provider AI</h1>
        <p class="section-sub">Seluruh konfigurasi tersimpan permanen di tabel database <code style="font-family:var(--font-mono);">settings</code> (key-value)</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;">
      <span class="badge-status {{ $tebarSettings['has_api_key'] ? 'connected' : '' }}">
        <span class="dot"></span>
        <span>{{ $tebarSettings['has_api_key'] ? 'Tebar API Siap' : 'Tebar API Kosong' }}</span>
      </span>
      <span class="badge-type">AI: {{ $aiSettings['provider'] === 'cloudflare' ? 'Cloudflare Workers AI' : 'OpenAI Standard' }}</span>
    </div>
  </div>

  @if ($errors->any())
    <div class="api-notice is-error" role="alert" style="margin-bottom:14px;">
      <div class="api-notice-left">
        <span>{{ $errors->first() }}</span>
      </div>
    </div>
  @endif

  <form method="POST" action="{{ route('settings.update') }}" class="bulk-layout">
    @csrf

    <div class="bulk-two-col">
      <!-- Card 1: API Tebar -->
      <section class="card bulk-section" style="display:flex;flex-direction:column;gap:12px;">
        <div class="bulk-step-head" style="margin-bottom:2px;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Konfigurasi API Tebar</h2>
            <p class="section-sub">Kredensial utama untuk memuat akun, workspace, dan menerbitkan post</p>
          </div>
          <span class="badge-status {{ $tebarSettings['has_api_key'] ? 'connected' : '' }}">
            <span class="dot"></span>
            <span>{{ $tebarSettings['has_api_key'] ? 'Terhubung' : 'Belum diisi' }}</span>
          </span>
        </div>

        <div class="field-group">
          <label for="tebar-base-url">Tebar Base URL</label>
          <input type="url" id="tebar-base-url" name="tebar_base_url" class="field-control font-mono" value="{{ old('tebar_base_url', $tebarSettings['base_url']) }}" placeholder="https://api.tebar.app/v1" />
        </div>

        <div class="field-group">
          <label for="tebar-api-key">Tebar API Key {{ $tebarSettings['has_api_key'] ? '('.$tebarSettings['masked_key'].')' : '' }}</label>
          <input type="password" id="tebar-api-key" name="tebar_api_key" class="field-control" placeholder="{{ $tebarSettings['has_api_key'] ? 'Kosongkan jika tidak ingin mengubah key' : 'tb_live_...' }}" />
          @if ($tebarSettings['has_api_key'])
            <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
              <input type="checkbox" name="clear_tebar_key" value="1" />
              <span>Hapus Tebar API Key tersimpan</span>
            </label>
          @endif
        </div>

        <div class="field-group">
          <label for="tebar-profile-id">Default Profile / Workspace ID (opsional)</label>
          <input type="text" id="tebar-profile-id" name="tebar_profile_id" class="field-control font-mono" value="{{ old('tebar_profile_id', $tebarSettings['profile_id']) }}" placeholder="Kosongkan untuk semua profile" />
        </div>
      </section>

      <!-- Card 2: Provider AI -->
      <section class="card bulk-section" style="display:flex;flex-direction:column;gap:12px;">
        <div class="bulk-step-head" style="margin-bottom:2px;">
          <div>
            <h2 class="section-title" style="font-size:15px;">Konfigurasi Provider AI (Bulk Generator)</h2>
            <p class="section-sub">Pilih standar endpoint OpenAI-compatible atau Cloudflare Workers AI</p>
          </div>
          <span class="badge-status {{ ($aiSettings['has_openai_key'] || $aiSettings['has_cloudflare_token']) ? 'connected' : '' }}">
            <span class="dot"></span>
            <span>{{ ($aiSettings['has_openai_key'] || $aiSettings['has_cloudflare_token']) ? 'Tersimpan' : 'Belum diisi' }}</span>
          </span>
        </div>

        <input type="hidden" name="ai_provider" id="settings-ai-provider-input" value="{{ old('ai_provider', $aiSettings['provider']) }}" />

        <div class="segmented-track" role="tablist">
          <button type="button" class="segmented-btn {{ old('ai_provider', $aiSettings['provider']) === 'openai' ? 'active' : '' }}" data-settings-ai-tab="openai">OpenAI Standard</button>
          <button type="button" class="segmented-btn {{ old('ai_provider', $aiSettings['provider']) === 'cloudflare' ? 'active' : '' }}" data-settings-ai-tab="cloudflare">Cloudflare Workers AI</button>
        </div>

        <div id="settings-ai-openai" {{ old('ai_provider', $aiSettings['provider']) === 'cloudflare' ? 'hidden' : '' }} style="display:flex;flex-direction:column;gap:10px;">
          <div class="field-group">
            <label for="openai-base-url">Base URL (OpenAI Standard)</label>
            <input type="url" id="openai-base-url" name="openai_base_url" class="field-control font-mono" value="{{ old('openai_base_url', $aiSettings['openai_base_url']) }}" placeholder="https://api.openai.com/v1" />
          </div>
          <div class="field-group">
            <label for="openai-api-key">API Key {{ $aiSettings['has_openai_key'] ? '('.$aiSettings['masked_openai_key'].')' : '' }}</label>
            <input type="password" id="openai-api-key" name="openai_api_key" class="field-control" placeholder="{{ $aiSettings['has_openai_key'] ? 'Kosongkan jika tidak ingin mengubah' : 'sk-...' }}" />
            @if ($aiSettings['has_openai_key'])
              <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
                <input type="checkbox" name="clear_openai_key" value="1" />
                <span>Hapus OpenAI API Key tersimpan</span>
              </label>
            @endif
          </div>
          <div class="bulk-two-col">
            <div class="field-group">
              <label for="openai-text-model">Model Teks / Caption</label>
              <input type="text" id="openai-text-model" name="openai_text_model" class="field-control font-mono" value="{{ old('openai_text_model', $aiSettings['openai_text_model']) }}" placeholder="gpt-4o-mini" />
            </div>
            <div class="field-group">
              <label for="openai-image-model">Model Gambar (<code>images/edits</code>)</label>
              <input type="text" id="openai-image-model" name="openai_image_model" class="field-control font-mono" value="{{ old('openai_image_model', $aiSettings['openai_image_model']) }}" placeholder="gpt-image-1" />
            </div>
          </div>
        </div>

        <div id="settings-ai-cloudflare" {{ old('ai_provider', $aiSettings['provider']) !== 'cloudflare' ? 'hidden' : '' }} style="display:flex;flex-direction:column;gap:10px;">
          <div class="field-group">
            <label for="cloudflare-account-id">Cloudflare Account ID</label>
            <input type="text" id="cloudflare-account-id" name="cloudflare_account_id" class="field-control font-mono" value="{{ old('cloudflare_account_id', $aiSettings['cloudflare_account_id']) }}" placeholder="32-char Account ID" />
          </div>
          <div class="field-group">
            <label for="cloudflare-api-token">Cloudflare API Token {{ $aiSettings['has_cloudflare_token'] ? '('.$aiSettings['masked_cloudflare_token'].')' : '' }}</label>
            <input type="password" id="cloudflare-api-token" name="cloudflare_api_token" class="field-control" placeholder="{{ $aiSettings['has_cloudflare_token'] ? 'Kosongkan jika tidak ingin mengubah' : 'Workers AI Bearer Token' }}" />
            @if ($aiSettings['has_cloudflare_token'])
              <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
                <input type="checkbox" name="clear_cloudflare_token" value="1" />
                <span>Hapus Cloudflare Token tersimpan</span>
              </label>
            @endif
          </div>
          <div class="bulk-two-col">
            <div class="field-group">
              <label for="cloudflare-text-model">Model Teks (<code>@cf/...</code>)</label>
              <input type="text" id="cloudflare-text-model" name="cloudflare_text_model" class="field-control font-mono" value="{{ old('cloudflare_text_model', $aiSettings['cloudflare_text_model']) }}" />
            </div>
            <div class="field-group">
              <label for="cloudflare-image-model">Model Gambar (<code>@cf/...</code>)</label>
              <input type="text" id="cloudflare-image-model" name="cloudflare_image_model" list="cf-image-models-list" class="field-control font-mono" value="{{ old('cloudflare_image_model', $aiSettings['cloudflare_image_model']) }}" />
              <datalist id="cf-image-models-list">
                <option value="@cf/black-forest-labs/flux-2-klein-9b">FLUX.2 Klein 9B (Edit / Referensi Gambar - Direkomendasikan)</option>
                <option value="@cf/black-forest-labs/flux-2-klein-4b">FLUX.2 Klein 4B (Cepat - Edit / Referensi Gambar)</option>
                <option value="@cf/black-forest-labs/flux-2-dev">FLUX.2 Dev (Kualitas Tinggi - Multi Referensi)</option>
                <option value="@cf/runwayml/stable-diffusion-v1-5-img2img">SD v1.5 Img2Img</option>
              </datalist>
              <span style="font-size:11px;color:var(--muted-text);">Untuk edit gambar acuan gunakan seri <code>flux-2-*</code> atau <code>img2img</code> (<code>flux-1-schnell</code> hanya Text-to-Image).</span>
            </div>
          </div>
        </div>
      </section>
    </div>

    <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;">
      <a href="{{ route('posts.bulk') }}" class="btn-secondary">Kembali ke Bulk Post</a>
      <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan Pengaturan</button>
    </div>
  </form>

  <script>
    document.querySelectorAll('[data-settings-ai-tab]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const provider = btn.getAttribute('data-settings-ai-tab');
        document.getElementById('settings-ai-provider-input').value = provider;
        document.querySelectorAll('[data-settings-ai-tab]').forEach((b) => {
          b.classList.toggle('active', b.getAttribute('data-settings-ai-tab') === provider);
        });
        document.getElementById('settings-ai-openai').hidden = provider !== 'openai';
        document.getElementById('settings-ai-cloudflare').hidden = provider !== 'cloudflare';
      });
    });
  </script>
@endsection
