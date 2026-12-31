@extends('layouts.app')

@section('title', $agent->name.' — Agent TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('agents.index') }}">Agent</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">{{ $agent->name }}</span>
@endsection

@section('content')
  <style>
    .agent-detail-tabs {
      display: flex;
      gap: 20px;
      border-bottom: 1px solid var(--border-subtle, #e2e8f0);
      margin-bottom: 18px;
    }
    .agent-detail-tab {
      border: none;
      background: transparent;
      padding: 10px 2px;
      font-size: 13.5px;
      font-weight: 600;
      color: var(--muted-text);
      cursor: pointer;
      border-bottom: 2px solid transparent;
      margin-bottom: -1px;
      font-family: inherit;
    }
    .agent-detail-tab.is-active {
      color: var(--heading);
      border-bottom-color: var(--heading);
    }
    .agent-detail-grid {
      display: grid;
      grid-template-columns: 1fr 330px;
      gap: 22px;
      align-items: start;
    }
    .agent-test-card {
      position: sticky;
      top: 16px;
      border: 1px solid var(--border-subtle, #e2e8f0);
      border-radius: 14px;
      background: var(--surface-subtle, #f8fafc);
      display: flex;
      flex-direction: column;
      height: 400px;
      overflow: hidden;
    }
    .agent-test-messages {
      flex: 1;
      padding: 14px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 10px;
      font-size: 13px;
    }
    .agent-test-composer {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 10px 12px;
      background: #fff;
      border-top: 1px solid var(--border-subtle, #e2e8f0);
    }
    .agent-toggle-switch {
      position: relative;
      display: inline-block;
      width: 38px;
      height: 22px;
      flex-shrink: 0;
    }
    .agent-toggle-switch input { opacity: 0; width: 0; height: 0; }
    .agent-toggle-slider {
      position: absolute; cursor: pointer; inset: 0; background: #cbd5e1; transition: .2s; border-radius: 999px;
    }
    .agent-toggle-slider:before {
      position: absolute; content: ""; height: 16px; width: 16px; left: 3px; bottom: 3px; background: #fff; transition: .2s; border-radius: 50%;
    }
    .agent-toggle-switch input:checked + .agent-toggle-slider { background: #16a34a; }
    .agent-toggle-switch input:checked + .agent-toggle-slider:before { transform: translateX(16px); }
    .agent-kw-chip {
      display: inline-flex; align-items: center; gap: 6px; padding: 4px 9px; border-radius: 7px;
      background: var(--surface-subtle, #f1f5f9); border: 1px solid var(--border-subtle, #e2e8f0);
      font-size: 12.5px; color: var(--heading);
    }
    .agent-kw-chip button {
      border: none; background: transparent; cursor: pointer; color: var(--muted-text); padding: 0; font-size: 13px; line-height: 1;
    }
    @media (max-width: 980px) {
      .agent-detail-grid { grid-template-columns: 1fr; }
      .agent-test-card { position: static; height: 340px; }
    }
  </style>

  <div style="margin-bottom:10px;">
    <a href="{{ route('agents.index') }}" style="font-size:13px;color:var(--muted-text);text-decoration:none;">&lsaquo; Agent</a>
  </div>

  <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
    <div>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:22px;font-weight:800;color:var(--heading);">{{ $agent->name }}</h1>
        <span class="badge-status {{ $agent->is_active ? 'connected' : 'offline' }}" id="detail-status-badge">
          <span class="dot"></span>
          <span id="detail-status-text">{{ $agent->is_active ? 'Aktif' : 'Nonaktif' }}</span>
        </span>
      </div>
      <p id="detail-status-sub" style="margin:4px 0 0;font-size:13px;color:var(--muted-text);">
        {{ $agent->is_active ? 'Aktif: agent membalas pesan WhatsApp pada akun terpilih secara otomatis.' : 'Mati: agent tidak membalas apa pun. Uji coba tetap bisa.' }}
      </p>
    </div>

    <div style="display:flex;align-items:center;gap:10px;position:relative;">
      <label class="agent-toggle-switch" title="Aktifkan/Nonaktifkan Agent">
        <input type="checkbox" id="detail-active-toggle" {{ $agent->is_active ? 'checked' : '' }} />
        <span class="agent-toggle-slider"></span>
      </label>
      <button type="button" id="btn-agent-more" class="btn-icon" style="width:32px;height:32px;">•••</button>
      <div id="agent-more-menu" style="display:none;position:absolute;top:38px;right:0;width:150px;background:#fff;border:1px solid var(--border-subtle,#e2e8f0);border-radius:10px;box-shadow:0 10px 28px rgba(15,23,42,0.12);padding:5px;z-index:50;">
        <button type="button" id="btn-delete-agent" style="width:100%;display:flex;align-items:center;gap:8px;padding:8px 10px;border:none;background:transparent;color:#dc2626;font-size:13px;font-weight:600;border-radius:7px;cursor:pointer;text-align:left;">
          <span>Hapus</span>
        </button>
      </div>
    </div>
  </div>

  <div class="agent-detail-tabs" role="tablist">
    <button type="button" class="agent-detail-tab is-active" data-agent-tab="settings">Pengaturan</button>
    <button type="button" class="agent-detail-tab" data-agent-tab="advanced">Model &amp; batas</button>
    <button type="button" class="agent-detail-tab" data-agent-tab="history">Riwayat run ({{ $runs->count() }})</button>
  </div>

  <!-- Tab Pengaturan & Model & Batas (dengan panel Uji coba di kanan) -->
  <div id="agent-main-split" class="agent-detail-grid">
    <div>
      <!-- Panel Tab 1: Pengaturan -->
      <div id="tab-pane-settings" style="display:flex;flex-direction:column;gap:20px;">
        <section class="card bulk-section">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px;">
            <label for="agent-instructions" style="font-size:14px;font-weight:700;color:var(--heading);">Instruksi</label>
            <div style="display:flex;align-items:center;gap:10px;">
              <span id="agent-inst-count" style="font-size:12px;color:var(--muted-text);">{{ mb_strlen((string) $agent->instructions) }}/8.000</span>
              <button type="button" id="btn-ai-gen-inst" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;">Buat dengan AI</button>
            </div>
          </div>
          <textarea id="agent-instructions" rows="6" maxlength="8000" style="width:100%;padding:10px 12px;border:1px solid var(--border,#cbd5e1);border-radius:10px;font-family:inherit;font-size:13.5px;box-sizing:border-box;" placeholder='Contoh: Kamu CS Toko Kaos. Jawab ramah dan singkat, pakai "kak". Jangan menjanjikan diskon. Kalau ditanya stok, cek Knowledge dulu.'>{{ $agent->instructions }}</textarea>
          <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;">
            <span id="agent-save-hint" style="font-size:12px;color:var(--muted-text);"></span>
            <button type="button" id="btn-save-settings" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;background:#16a34a;border-color:#16a34a;">Simpan Pengaturan</button>
          </div>
        </section>

        <section class="card bulk-section">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
            <div>
              <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--heading);">Knowledge</h3>
              <p style="margin:2px 0 0;font-size:12.5px;color:var(--muted-text);">Sumber yang dicari agent sebelum menjawab: FAQ, katalog, web.</p>
            </div>
            <button type="button" id="btn-open-attach-kb" class="btn-primary" style="height:32px;padding:0 12px;font-size:12px;background:#16a34a;border-color:#16a34a;">+ Tambah Knowledge</button>
          </div>
          @if ($attachedKnowledge->isEmpty())
            <div style="padding:14px;border:1px solid var(--border-subtle,#e2e8f0);border-radius:10px;font-size:13px;color:var(--muted-text);">
              Belum ada Knowledge terpasang. Tanpa Knowledge, agent hanya menjawab dari instruksinya.
            </div>
          @else
            <div style="display:flex;flex-direction:column;gap:8px;">
              @foreach ($attachedKnowledge as $kb)
                <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid var(--border-subtle,#e2e8f0);border-radius:10px;">
                  <div style="min-width:0;">
                    <div style="font-size:13px;font-weight:600;color:var(--heading);">{{ $kb->title }}</div>
                    <div style="font-size:11.5px;color:var(--muted-text);">{{ strtoupper($kb->type) }} &middot; {{ number_format($kb->char_count) }} kar</div>
                  </div>
                  <button type="button" class="btn-secondary js-detach-kb" data-kb-id="{{ $kb->id }}" style="height:28px;padding:0 10px;font-size:11.5px;color:#dc2626;">Lepas</button>
                </div>
              @endforeach
            </div>
          @endif
        </section>

        <section class="card bulk-section">
          <div style="margin-bottom:10px;">
            <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--heading);">Membalas di</h3>
            <p style="margin:2px 0 0;font-size:12.5px;color:var(--muted-text);">Pilih akun WhatsApp yang otomatis dijawab oleh agent ini saat pesan personal masuk ke Inbox.</p>
          </div>
          @if ($waConnections->isEmpty())
            <div style="padding:14px;border:1px solid var(--border-subtle,#e2e8f0);border-radius:10px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
              <span style="font-size:13px;color:var(--muted-text);">Belum ada perangkat WhatsApp terhubung di workspace ini.</span>
              <a href="{{ route('akun.index') }}" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">Hubungkan WhatsApp</a>
            </div>
          @else
            @php $selectedWaIds = array_map('intval', is_array($agent->wa_connection_ids) ? $agent->wa_connection_ids : []); @endphp
            <div style="display:flex;flex-direction:column;gap:8px;">
              @foreach ($waConnections as $conn)
                <label style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid var(--border-subtle,#e2e8f0);border-radius:10px;cursor:pointer;">
                  <div style="display:flex;align-items:center;gap:10px;">
                    <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WA" style="width:24px;height:24px;border-radius:50%;object-fit:cover;" />
                    <div>
                      <div style="font-size:13px;font-weight:600;color:var(--heading);">{{ $conn->display_name ?: 'WhatsApp' }}</div>
                      <div style="font-size:11.5px;color:var(--muted-text);">{{ $conn->phone ? '+'.$conn->phone : $conn->device_id }}</div>
                    </div>
                  </div>
                  <input type="checkbox" class="js-wa-assign" value="{{ $conn->id }}" {{ in_array((int) $conn->id, $selectedWaIds, true) ? 'checked' : '' }} />
                </label>
              @endforeach
            </div>
          @endif
        </section>
      </div>

      <!-- Panel Tab 2: Model & batas -->
      <div id="tab-pane-advanced" style="display:none;flex-direction:column;gap:20px;">
        <section class="card bulk-section" style="display:flex;flex-direction:column;gap:16px;">
          <div>
            <h3 style="margin:0 0 8px;font-size:14px;font-weight:700;color:var(--heading);">Model</h3>
            <label style="display:block;font-size:12.5px;color:var(--muted-text);margin-bottom:6px;">Model AI (kosongkan untuk memakai default dari Pengaturan: <code>{{ $defaultModel }}</code>)</label>
            <input type="text" id="agent-model-input" value="{{ $agent->model }}" placeholder="{{ $defaultModel }}" class="field-control" style="width:100%;height:38px;padding:0 12px;border:1px solid var(--border,#cbd5e1);border-radius:8px;box-sizing:border-box;" />
          </div>

          <div style="border-top:1px solid var(--border-subtle,#e2e8f0);padding-top:14px;">
            <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--heading);">Serahkan ke kamu</h3>
            <p style="margin:2px 0 10px;font-size:12.5px;color:var(--muted-text);">Agent berhenti dan menandai percakapan "Butuh kamu" di Inbox saat:</p>

            <div style="margin-bottom:12px;">
              <div style="font-size:12.5px;font-weight:600;color:var(--heading);margin-bottom:6px;">Pelanggan menulis kata ini</div>
              <div id="agent-keywords-box" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;padding:8px;border:1px solid var(--border,#cbd5e1);border-radius:10px;background:#fff;">
                <input type="text" id="agent-keyword-input" placeholder="Tambah kata, Enter" style="border:none;outline:none;font-size:12.5px;min-width:130px;flex:1;padding:4px;" />
              </div>
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:8px 0;">
              <div>
                <div style="font-size:13px;font-weight:600;color:var(--heading);">Pelanggan terdengar kesal atau marah</div>
              </div>
              <label class="agent-toggle-switch">
                <input type="checkbox" id="agent-handoff-angry" {{ $agent->handoff_on_angry ? 'checked' : '' }} />
                <span class="agent-toggle-slider"></span>
              </label>
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:8px 0;">
              <div>
                <div style="font-size:13px;font-weight:600;color:var(--heading);">Jawabannya tidak ada di Knowledge</div>
                <div style="font-size:12px;color:var(--muted-text);">Lebih baik diserahkan daripada menebak.</div>
              </div>
              <label class="agent-toggle-switch">
                <input type="checkbox" id="agent-handoff-missing" {{ $agent->handoff_on_missing_knowledge ? 'checked' : '' }} />
                <span class="agent-toggle-slider"></span>
              </label>
            </div>
          </div>

          <div style="border-top:1px solid var(--border-subtle,#e2e8f0);padding-top:14px;">
            <h3 style="margin:0 0 8px;font-size:14px;font-weight:700;color:var(--heading);">Pemberitahuan AI</h3>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
              <div>
                <div style="font-size:13px;font-weight:600;color:var(--heading);">Beri tahu pelanggan bahwa ini AI</div>
                <div style="font-size:12px;color:var(--muted-text);">Pesan agent diawali "🤖 Dibalas otomatis oleh AI."</div>
              </div>
              <label class="agent-toggle-switch">
                <input type="checkbox" id="agent-ai-notice" {{ $agent->ai_notice_enabled ? 'checked' : '' }} />
                <span class="agent-toggle-slider"></span>
              </label>
            </div>
          </div>

          <div style="border-top:1px solid var(--border-subtle,#e2e8f0);padding-top:14px;">
            <h3 style="margin:0 0 8px;font-size:14px;font-weight:700;color:var(--heading);">Batas pemakaian</h3>
            <label style="display:block;font-size:12.5px;font-weight:600;color:var(--heading);margin-bottom:6px;">Langkah per run</label>
            <input type="number" id="agent-max-steps" min="1" max="10" value="{{ $agent->max_steps ?? 5 }}" style="width:90px;height:36px;padding:0 10px;border:1px solid var(--border,#cbd5e1);border-radius:8px;" />
            <div style="font-size:12px;color:var(--muted-text);margin-top:4px;">Batas langkah agent per percakapan (1 sampai 10).</div>
          </div>

          <div style="display:flex;justify-content:flex-end;">
            <button type="button" id="btn-save-advanced" class="btn-primary" style="height:36px;padding:0 16px;background:#16a34a;border-color:#16a34a;">Simpan Pengaturan</button>
          </div>
        </section>
      </div>
    </div>

    <!-- Panel Uji Coba (kanan) -->
    <aside class="agent-test-card">
      <div style="padding:12px 14px;border-bottom:1px solid var(--border-subtle,#e2e8f0);background:#fff;display:flex;align-items:center;justify-content:space-between;gap:8px;">
        <span style="font-size:13.5px;font-weight:700;color:var(--heading);">Uji coba</span>
        <button type="button" id="btn-reset-test-chat" class="btn-secondary" style="height:26px;padding:0 9px;font-size:11.5px;">Reset chat</button>
      </div>
      <div id="agent-test-messages" class="agent-test-messages">
        <div style="color:var(--muted-text);text-align:center;margin:auto 10px;line-height:1.5;">
          Tulis pertanyaan seperti pelanggan, misalnya "Bisa COD ke Bandung?". Uji coba memakai AI yang terkonfigurasi di Pengaturan.
        </div>
      </div>
      <form id="agent-test-form" class="agent-test-composer">
        <input type="text" id="agent-test-input" placeholder="Tulis pesan..." style="flex:1;border:none;outline:none;font-size:13px;font-family:inherit;" />
        <button type="submit" id="agent-test-send" style="width:32px;height:32px;border-radius:8px;border:none;background:#16a34a;color:#fff;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
        </button>
      </form>
    </aside>
  </div>

  <!-- Tab 3: Riwayat run -->
  <div id="tab-pane-history" style="display:none;">
    <section class="card" style="padding:0;overflow:hidden;">
      @if ($runs->isEmpty())
        <div style="padding:38px 16px;text-align:center;color:var(--muted-text);font-size:13.5px;">
          Belum ada run. Coba agent ini di panel Uji coba.
        </div>
      @else
        <div class="table-wrap">
          <table class="hidro-table">
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Sumber</th>
                <th>Pesan Pelanggan</th>
                <th>Balasan / Hasil</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($runs as $run)
                @php
                  $runBadgeCls = $run->status === 'replied' ? 'connected' : ($run->status === 'handed_off' ? 'warning' : 'danger');
                  $runStatusLabel = $run->status === 'replied' ? 'Dibalas' : ($run->status === 'handed_off' ? 'Butuh kamu' : 'Error');
                  $runDetail = $run->status !== 'replied' ? trim((string) ($run->handoff_reason ?: $run->agent_reply)) : '';
                @endphp
                <tr>
                  <td style="white-space:nowrap;font-size:12px;color:var(--muted-text);">{{ $run->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</td>
                  <td style="font-size:12.5px;">{{ $run->source === 'whatsapp' ? 'WhatsApp' : 'Uji coba' }}</td>
                  <td style="max-width:260px;font-size:12.5px;">{{ $run->user_message }}</td>
                  <td style="max-width:340px;font-size:12.5px;color:var(--muted-text);">{{ $run->status === 'replied' ? $run->agent_reply : 'Lihat detail pada badge status' }}</td>
                  <td>
                    <span class="badge-status {{ $runBadgeCls }}{{ $runDetail !== '' ? ' has-detail' : '' }}"@if($runDetail !== '') data-status-detail="{{ $runDetail }}" data-status-title="{{ $run->status === 'handed_off' ? 'Alasan Handoff' : 'Detail Error Agen' }}" role="button" tabindex="0"@endif>
                      <span class="dot"></span>
                      <span>{{ $runStatusLabel }}</span>
                      @if ($runDetail !== '')
                        <svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                      @endif
                    </span>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </section>
  </div>

  <!-- Modal Pilih Knowledge -->
  <div class="modal-backdrop" id="attach-kb-modal" role="dialog" aria-modal="true">
    <div class="modal-card" style="max-width:480px;">
      <div class="modal-head">
        <h3>Pilih Knowledge untuk {{ $agent->name }}</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-attach-kb">&times;</button>
      </div>
      <div class="modal-body" style="gap:10px;">
        @php $attachedIds = array_map('intval', is_array($agent->knowledge_item_ids) ? $agent->knowledge_item_ids : []); @endphp
        @forelse ($allKnowledge as $kb)
          <label style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;cursor:pointer;">
            <div style="min-width:0;">
              <div style="font-size:13px;font-weight:600;color:var(--heading);">{{ $kb->title }}</div>
              <div style="font-size:11.5px;color:var(--muted-text);">{{ strtoupper($kb->type) }} &middot; {{ number_format($kb->char_count) }} kar</div>
            </div>
            <input type="checkbox" class="js-kb-checkbox" value="{{ $kb->id }}" {{ in_array((int) $kb->id, $attachedIds, true) ? 'checked' : '' }} />
          </label>
        @empty
          <div style="font-size:13px;color:var(--muted-text);">Belum ada Knowledge di workspace ini. <a href="{{ route('agents.knowledge') }}">Buat Knowledge baru &rarr;</a></div>
        @endforelse
        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;">
          <a href="{{ route('agents.knowledge') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12px;">Kelola Knowledge</a>
          <button type="button" id="btn-save-attach-kb" class="btn-primary" style="height:34px;padding:0 14px;background:#16a34a;border-color:#16a34a;">Simpan</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const updateUrl = @json(route('agents.update', $agent));
      const deleteUrl = @json(route('agents.destroy', $agent));
      const testUrl = @json(route('agents.test', $agent));
      const genUrl = @json(route('agents.generate-instructions'));

      let keywords = @json(array_values(is_array($agent->handoff_keywords) ? $agent->handoff_keywords : \App\Models\Agent::DEFAULT_HANDOFF_KEYWORDS));

      const swalClass = {
        popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html',
        actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary',
      };

      // Tabs
      const tabBtns = document.querySelectorAll('.agent-detail-tab');
      const mainSplit = document.getElementById('agent-main-split');
      const paneSettings = document.getElementById('tab-pane-settings');
      const paneAdvanced = document.getElementById('tab-pane-advanced');
      const paneHistory = document.getElementById('tab-pane-history');

      tabBtns.forEach((b) => {
        b.addEventListener('click', () => {
          tabBtns.forEach((x) => x.classList.remove('is-active'));
          b.classList.add('is-active');
          const t = b.dataset.agentTab;
          if (t === 'history') {
            mainSplit.style.display = 'none';
            paneHistory.style.display = 'block';
          } else {
            mainSplit.style.display = 'grid';
            paneHistory.style.display = 'none';
            paneSettings.style.display = t === 'settings' ? 'flex' : 'none';
            paneAdvanced.style.display = t === 'advanced' ? 'flex' : 'none';
          }
        });
      });

      // Active toggle
      const activeToggle = document.getElementById('detail-active-toggle');
      activeToggle?.addEventListener('change', async () => {
        const val = activeToggle.checked;
        const r = await fetch(updateUrl, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ is_active: val }),
        });
        if (r.ok) {
          document.getElementById('detail-status-badge').className = `badge-status ${val ? 'connected' : 'offline'}`;
          document.getElementById('detail-status-text').textContent = val ? 'Aktif' : 'Nonaktif';
          document.getElementById('detail-status-sub').textContent = val
            ? 'Aktif: agent membalas pesan WhatsApp pada akun terpilih secara otomatis.'
            : 'Mati: agent tidak membalas apa pun. Uji coba tetap bisa.';
        } else {
          activeToggle.checked = !val;
        }
      });

      // More menu & Delete with SweetAlert2
      const moreBtn = document.getElementById('btn-agent-more');
      const moreMenu = document.getElementById('agent-more-menu');
      moreBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        moreMenu.style.display = moreMenu.style.display === 'block' ? 'none' : 'block';
      });
      document.addEventListener('click', () => { if (moreMenu) moreMenu.style.display = 'none'; });

      document.getElementById('btn-delete-agent')?.addEventListener('click', async () => {
        const c = await Swal.fire({
          icon: 'warning',
          title: 'Hapus Agent?',
          text: 'Agent dan riwayat run-nya akan dihapus permanen.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Hapus',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!c.isConfirmed) return;
        const r = await fetch(deleteUrl, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
        const d = await r.json().catch(() => ({}));
        if (r.ok) window.location.href = d.redirect || '{{ route('agents.index') }}';
      });

      // Instructions char count & AI generator
      const instEl = document.getElementById('agent-instructions');
      const instCount = document.getElementById('agent-inst-count');
      instEl?.addEventListener('input', () => {
        if (instCount) instCount.textContent = `${instEl.value.length}/8.000`;
      });

      document.getElementById('btn-ai-gen-inst')?.addEventListener('click', async () => {
        const res = await Swal.fire({
          title: 'Buat Instruksi dengan AI',
          input: 'textarea',
          inputLabel: 'Jelaskan bisnis & gaya bahasa agent Anda',
          inputPlaceholder: 'Contoh: Toko seragam dan konveksi di Malang, ramah, panggil Kak, cek stok dulu.',
          showCancelButton: true,
          confirmButtonText: 'Generate',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!res.isConfirmed || !res.value) return;
        const r = await fetch(genUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ prompt: res.value }),
        });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.instructions) {
          instEl.value = d.instructions;
          instCount.textContent = `${instEl.value.length}/8.000`;
        } else {
          Swal.fire({ icon: 'error', title: 'Gagal', text: d.message || 'Gagal membuat instruksi AI.', buttonsStyling: false, customClass: swalClass });
        }
      });

      // Keywords tags
      const kwBox = document.getElementById('agent-keywords-box');
      const kwInput = document.getElementById('agent-keyword-input');
      function renderKeywords() {
        kwBox.querySelectorAll('.agent-kw-chip').forEach((el) => el.remove());
        keywords.forEach((kw, idx) => {
          const span = document.createElement('span');
          span.className = 'agent-kw-chip';
          span.innerHTML = `<span>${kw}</span><button type="button" aria-label="Hapus">&times;</button>`;
          span.querySelector('button').addEventListener('click', () => {
            keywords.splice(idx, 1);
            renderKeywords();
          });
          kwBox.insertBefore(span, kwInput);
        });
      }
      renderKeywords();
      kwInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          const val = kwInput.value.trim();
          if (val && !keywords.includes(val)) {
            keywords.push(val);
            renderKeywords();
          }
          kwInput.value = '';
        }
      });

      // Save settings & WA assignments
      async function saveAgentPayload() {
        const waIds = Array.from(document.querySelectorAll('.js-wa-assign:checked')).map((c) => Number(c.value));
        const r = await fetch(updateUrl, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({
            instructions: instEl?.value || '',
            wa_connection_ids: waIds,
            model: document.getElementById('agent-model-input')?.value.trim() || null,
            handoff_keywords: keywords,
            handoff_on_angry: !!document.getElementById('agent-handoff-angry')?.checked,
            handoff_on_missing_knowledge: !!document.getElementById('agent-handoff-missing')?.checked,
            ai_notice_enabled: !!document.getElementById('agent-ai-notice')?.checked,
            max_steps: Number(document.getElementById('agent-max-steps')?.value || 5),
          }),
        });
        if (r.ok) {
          Swal.fire({ icon: 'success', title: 'Tersimpan', text: 'Pengaturan agent berhasil disimpan.', timer: 1400, showConfirmButton: false, buttonsStyling: false, customClass: swalClass });
        }
      }

      document.getElementById('btn-save-settings')?.addEventListener('click', saveAgentPayload);
      document.getElementById('btn-save-advanced')?.addEventListener('click', saveAgentPayload);
      document.querySelectorAll('.js-wa-assign').forEach((c) => c.addEventListener('change', saveAgentPayload));

      // Knowledge modal
      const kbModal = document.getElementById('attach-kb-modal');
      document.getElementById('btn-open-attach-kb')?.addEventListener('click', () => kbModal?.classList.add('open'));
      document.getElementById('btn-close-attach-kb')?.addEventListener('click', () => kbModal?.classList.remove('open'));
      document.getElementById('btn-save-attach-kb')?.addEventListener('click', async () => {
        const ids = Array.from(document.querySelectorAll('.js-kb-checkbox:checked')).map((c) => Number(c.value));
        const r = await fetch(updateUrl, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ knowledge_item_ids: ids }),
        });
        if (r.ok) window.location.reload();
      });
      document.querySelectorAll('.js-detach-kb').forEach((b) => {
        b.addEventListener('click', async () => {
          const removeId = Number(b.dataset.kbId);
          const ids = Array.from(document.querySelectorAll('.js-kb-checkbox:checked')).map((c) => Number(c.value)).filter((id) => id !== removeId);
          const r = await fetch(updateUrl, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ knowledge_item_ids: ids }),
          });
          if (r.ok) window.location.reload();
        });
      });

      // Uji coba chat (multi-turn context + anti-repetition history)
      const testForm = document.getElementById('agent-test-form');
      const testInput = document.getElementById('agent-test-input');
      const testMsgs = document.getElementById('agent-test-messages');
      const resetChatBtn = document.getElementById('btn-reset-test-chat');
      const emptyPlaceholder = testMsgs ? testMsgs.innerHTML : '';
      let hasChatted = false;
      let testHistory = [];

      resetChatBtn?.addEventListener('click', () => {
        testHistory = [];
        hasChatted = false;
        if (testMsgs) testMsgs.innerHTML = emptyPlaceholder;
      });

      testForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const msg = testInput.value.trim();
        if (!msg) return;
        if (!hasChatted) {
          testMsgs.innerHTML = '';
          hasChatted = true;
        }
        testMsgs.insertAdjacentHTML('beforeend', `<div style="align-self:flex-end;background:#e7f6ec;color:#14532d;padding:8px 11px;border-radius:10px;max-width:85%;white-space:pre-wrap;">${msg.replace(/</g,'&lt;')}</div>`);
        testInput.value = '';
        testMsgs.scrollTop = testMsgs.scrollHeight;

        const r = await fetch(testUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({
            message: msg,
            history: testHistory.slice(-20),
          }),
        });
        const d = await r.json().catch(() => ({}));
        if (d.status === 'handed_off') {
          testMsgs.insertAdjacentHTML('beforeend', `<div style="align-self:flex-start;background:#fef3c7;color:#92400e;padding:8px 11px;border-radius:10px;max-width:90%;font-size:12.5px;">Diserahkan ke admin (${d.handoff_reason || 'handoff'})</div>`);
          testHistory.push({ role: 'user', content: msg });
        } else if (r.ok && d.reply) {
          testMsgs.insertAdjacentHTML('beforeend', `<div style="align-self:flex-start;background:#fff;border:1px solid #e2e8f0;color:#0f172a;padding:8px 11px;border-radius:10px;max-width:90%;white-space:pre-wrap;">${d.reply.replace(/</g,'&lt;')}</div>`);
          testHistory.push({ role: 'user', content: msg });
          testHistory.push({ role: 'assistant', content: d.reply });
        } else {
          testMsgs.insertAdjacentHTML('beforeend', `<div style="align-self:flex-start;background:#fef2f2;color:#b91c1c;padding:8px 11px;border-radius:10px;max-width:90%;font-size:12.5px;">${d.message || 'Gagal memproses uji coba.'}</div>`);
        }
        testMsgs.scrollTop = testMsgs.scrollHeight;
      });
    })();
  </script>
@endsection
