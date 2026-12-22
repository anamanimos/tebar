@extends('layouts.app')

@section('title', match ($settingsSection) {
  'ai' => 'Pengaturan Provider AI — TEBAR',
  'storage' => 'Pengaturan Storage & Retensi — TEBAR',
  default => 'Pengaturan API Tebar — TEBAR',
})

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('settings.index') }}">Pengaturan</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">
    {{ $settingsSection === 'ai' ? 'Provider AI' : ($settingsSection === 'storage' ? 'Storage & Retensi' : 'API Tebar') }}
  </span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Pengaturan</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">
        {{ $settingsSection === 'ai' ? 'Provider AI' : ($settingsSection === 'storage' ? 'Storage & Retensi' : 'API Tebar') }}
      </p>
    </div>
    <a href="{{ route('posts.bulk') }}" class="btn-secondary">Bulk Post</a>
  </header>
@endsection

@section('content')
  <style>
    .settings-split-grid {
      display: grid;
      grid-template-columns: 260px 1fr;
      gap: 16px;
      align-items: start;
    }
    .settings-nav-card {
      padding: 10px;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    .settings-subnav-link {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 10px 12px;
      border-radius: 10px;
      text-decoration: none;
      font-size: 13.5px;
      font-weight: 600;
      color: var(--muted-text);
      transition: background .15s, color .15s;
    }
    .settings-subnav-link:hover {
      background: var(--surface-subtle, #f8fafc);
      color: var(--heading);
    }
    .settings-subnav-link.active {
      background: #eff6ff;
      color: #1d4ed8;
    }
    .settings-content-col {
      display: flex;
      flex-direction: column;
      gap: 14px;
    }
    .ai-test-result-box {
      display: none;
      padding: 12px 14px;
      border-radius: 10px;
      border: 1px solid var(--border-subtle, #e2e8f0);
      background: var(--surface-subtle, #f8fafc);
      font-size: 13px;
      line-height: 1.5;
    }
    .ai-test-result-box.is-ok {
      display: block;
      border-color: #bbf7d0;
      background: #f0fdf4;
      color: #14532d;
    }
    .ai-test-result-box.is-error {
      display: block;
      border-color: #fecaca;
      background: #fef2f2;
      color: #991b1b;
    }
    @media (max-width: 900px) {
      .settings-split-grid {
        grid-template-columns: 1fr;
      }
      .settings-nav-card {
        flex-direction: row;
        overflow-x: auto;
      }
    }
  </style>

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">
          @if ($settingsSection === 'ai')
            Pengaturan Provider AI
          @elseif ($settingsSection === 'storage')
            Pengaturan Storage &amp; Retensi Media
          @else
            Pengaturan API Tebar
          @endif
        </h1>
        <p class="section-sub">Setiap kategori pengaturan terpisah dan tersimpan permanen di database.</p>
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

  @if (session('toast'))
    <div class="alert-banner is-success" style="margin-bottom:14px;">{{ session('toast') }}</div>
  @endif

  <div class="settings-split-grid">
    <aside>
      <nav class="card settings-nav-card" aria-label="Menu Pengaturan">
        <a href="{{ route('settings.tebar') }}" class="settings-subnav-link {{ $settingsSection === 'tebar' ? 'active' : '' }}">
          <span>API Tebar</span>
          @if ($settingsSection === 'tebar') <span>&rarr;</span> @endif
        </a>
        <a href="{{ route('settings.ai') }}" class="settings-subnav-link {{ $settingsSection === 'ai' ? 'active' : '' }}">
          <span>Provider AI</span>
          @if ($settingsSection === 'ai') <span>&rarr;</span> @endif
        </a>
        <a href="{{ route('settings.storage') }}" class="settings-subnav-link {{ $settingsSection === 'storage' ? 'active' : '' }}">
          <span>Storage &amp; Retensi</span>
          @if ($settingsSection === 'storage') <span>&rarr;</span> @endif
        </a>
      </nav>
    </aside>

    <div class="settings-content-col">
      @if ($settingsSection === 'tebar')
        <form method="POST" action="{{ route('settings.update') }}" style="display:flex;flex-direction:column;gap:14px;">
          @csrf
          <input type="hidden" name="section" value="tebar" />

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

          <section class="card bulk-section" style="display:flex;align-items:center;justify-content:flex-end;gap:10px;">
            <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan API Tebar</button>
          </section>
        </form>
      @elseif ($settingsSection === 'ai')
        <form method="POST" action="{{ route('settings.update') }}" id="settings-ai-form" style="display:flex;flex-direction:column;gap:14px;">
          @csrf
          <input type="hidden" name="section" value="ai" />
          <input type="hidden" name="ai_provider" id="settings-ai-provider-input" value="{{ old('ai_provider', $aiSettings['provider']) }}" />

          <section class="card bulk-section" style="display:flex;flex-direction:column;gap:12px;">
            <div class="bulk-step-head" style="margin-bottom:2px;">
              <div>
                <h2 class="section-title" style="font-size:15px;">Konfigurasi Provider AI (Agent &amp; Bulk Generator)</h2>
                <p class="section-sub">Pilih standar endpoint OpenAI-compatible atau Cloudflare Workers AI</p>
              </div>
              <span class="badge-status {{ ($aiSettings['has_openai_key'] || $aiSettings['has_cloudflare_token']) ? 'connected' : '' }}">
                <span class="dot"></span>
                <span>{{ ($aiSettings['has_openai_key'] || $aiSettings['has_cloudflare_token']) ? 'Tersimpan' : 'Belum diisi' }}</span>
              </span>
            </div>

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
                </div>
              </div>
            </div>

            <div style="border-top:1px solid var(--border-subtle,#e2e8f0);padding-top:12px;margin-top:4px;">
              <div style="font-size:13.5px;font-weight:700;color:var(--heading);margin-bottom:4px;">Tes Koneksi API AI</div>
              <p style="margin:0 0 10px;font-size:12px;color:var(--muted-text);">Uji langsung respon teks menggunakan konfigurasi di form ini (atau kredensial yang sudah tersimpan).</p>
              <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <input type="text" id="ai-test-prompt" class="field-control" value="Halo AI, konfirmasi koneksi TEBAR aktif." placeholder="Prompt uji coba..." style="flex:1;min-width:220px;" />
                <button type="button" id="btn-test-ai-api" class="btn-secondary" style="height:38px;padding:0 14px;">Tes API AI</button>
              </div>
              <div id="ai-test-result" class="ai-test-result-box" style="margin-top:10px;"></div>
            </div>
          </section>

          <section class="card bulk-section" style="display:flex;align-items:center;justify-content:flex-end;gap:10px;">
            <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan Provider AI</button>
          </section>
        </form>
      @elseif ($settingsSection === 'storage')
        <form method="POST" action="{{ route('settings.update') }}" style="display:flex;flex-direction:column;gap:14px;">
          @csrf
          <input type="hidden" name="section" value="storage" />

          <section class="card bulk-section" style="display:flex;flex-direction:column;gap:12px;">
            <div>
              <h2 class="section-title" style="font-size:15px;">Penyimpanan &amp; Retensi Media</h2>
              <p class="section-sub">Atur driver penyimpanan media (Lokal / Telegram) serta jadwal penghapusan otomatis file setelah terupload.</p>
            </div>

            <div class="field-group">
              <label for="storage-driver">Driver Penyimpanan Media</label>
              <select id="storage-driver" name="storage_driver" class="field-control">
                <option value="local" {{ $storageSettings['driver'] === 'local' ? 'selected' : '' }}>Lokal Disk</option>
                <option value="telegram" {{ $storageSettings['driver'] === 'telegram' ? 'selected' : '' }}>Telegram Storage Bot</option>
                <option value="telegram_hybrid" {{ $storageSettings['driver'] === 'telegram_hybrid' ? 'selected' : '' }}>Hybrid (Lokal + Telegram)</option>
              </select>
            </div>

            <div class="bulk-two-col">
              <div class="field-group">
                <label for="tg-bot-token">Telegram Bot Token {{ $storageSettings['has_bot_token'] ? '('.$storageSettings['masked_bot_token'].')' : '' }}</label>
                <input type="password" id="tg-bot-token" name="telegram_bot_token" class="field-control font-mono" placeholder="{{ $storageSettings['has_bot_token'] ? 'Kosongkan jika tidak mengubah' : '123456:ABC...' }}" />
                @if ($storageSettings['has_bot_token'])
                  <label class="option-check-row" style="margin-top:4px;font-size:11.5px;color:#b91c1c;">
                    <input type="checkbox" name="clear_telegram_bot_token" value="1" />
                    <span>Hapus Bot Token tersimpan</span>
                  </label>
                @endif
              </div>
              <div class="field-group">
                <label for="tg-chat-id">Telegram Chat ID / Channel ID</label>
                <input type="text" id="tg-chat-id" name="telegram_chat_id" class="field-control font-mono" value="{{ old('telegram_chat_id', $storageSettings['chat_id']) }}" placeholder="-100xxxxxxxxxx" />
              </div>
            </div>

            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <button type="button" id="btn-test-tg" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">Tes Koneksi Telegram</button>
              <span id="tg-test-result" style="font-size:12.5px;"></span>
            </div>

            <div style="border-top:1px solid var(--border-subtle,#e2e8f0);padding-top:12px;">
              <div class="field-group">
                <label for="auto-delete-policy">Kebijakan Auto-Delete Media Default</label>
                <select id="auto-delete-policy" name="auto_delete_policy" class="field-control">
                  @foreach ($storageSettings['retention_options'] as $val => $label)
                    <option value="{{ $val }}" {{ $storageSettings['retention_policy'] === $val ? 'selected' : '' }}>{{ $label }}</option>
                  @endforeach
                </select>
              </div>
            </div>
          </section>

          <section class="card bulk-section" style="display:flex;align-items:center;justify-content:flex-end;gap:10px;">
            <button type="submit" class="btn-primary" style="height:38px;padding:0 18px;">Simpan Storage &amp; Retensi</button>
          </section>
        </form>
      @endif
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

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

      const testAiBtn = document.getElementById('btn-test-ai-api');
      const testAiBox = document.getElementById('ai-test-result');
      testAiBtn?.addEventListener('click', async () => {
        testAiBtn.disabled = true;
        testAiBtn.textContent = 'Menguji...';
        testAiBox.className = 'ai-test-result-box';
        testAiBox.style.display = 'none';

        try {
          const res = await fetch('{{ route('settings.ai.test-text') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              ai_provider: document.getElementById('settings-ai-provider-input')?.value || 'openai',
              openai_base_url: document.getElementById('openai-base-url')?.value.trim() || '',
              openai_api_key: document.getElementById('openai-api-key')?.value.trim() || '',
              openai_text_model: document.getElementById('openai-text-model')?.value.trim() || '',
              cloudflare_account_id: document.getElementById('cloudflare-account-id')?.value.trim() || '',
              cloudflare_api_token: document.getElementById('cloudflare-api-token')?.value.trim() || '',
              cloudflare_text_model: document.getElementById('cloudflare-text-model')?.value.trim() || '',
              prompt: document.getElementById('ai-test-prompt')?.value.trim() || '',
            }),
          });
          const data = await res.json().catch(() => ({}));
          if (res.ok && data.ok) {
            testAiBox.className = 'ai-test-result-box is-ok';
            testAiBox.style.display = 'block';
            testAiBox.innerHTML = `
              <div style="font-weight:700;margin-bottom:4px;">Berhasil (${data.provider} · <code>${data.model}</code> · ${data.elapsed_ms} ms)</div>
              <div>${String(data.reply || '').replace(/</g, '&lt;')}</div>
            `;
          } else {
            testAiBox.className = 'ai-test-result-box is-error';
            testAiBox.style.display = 'block';
            testAiBox.textContent = data.message || 'Gagal menguji API AI.';
          }
        } catch {
          testAiBox.className = 'ai-test-result-box is-error';
          testAiBox.style.display = 'block';
          testAiBox.textContent = 'Gagal menghubungi server TEBAR.';
        } finally {
          testAiBtn.disabled = false;
          testAiBtn.textContent = 'Tes API AI';
        }
      });

      const tgBtn = document.getElementById('btn-test-tg');
      const tgResult = document.getElementById('tg-test-result');
      tgBtn?.addEventListener('click', async () => {
        tgBtn.disabled = true;
        tgResult.textContent = 'Menguji Telegram...';
        tgResult.style.color = '#64748b';
        try {
          const res = await fetch('{{ route('settings.telegram.test') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
              telegram_bot_token: document.getElementById('tg-bot-token')?.value.trim() || '',
              telegram_chat_id: document.getElementById('tg-chat-id')?.value.trim() || '',
            }),
          });
          const data = await res.json().catch(() => ({}));
          tgResult.textContent = data.message || (res.ok ? 'Terhubung' : 'Gagal');
          tgResult.style.color = res.ok && data.ok ? '#15803d' : '#b91c1c';
        } finally {
          tgBtn.disabled = false;
        }
      });
    })();
  </script>
@endsection
