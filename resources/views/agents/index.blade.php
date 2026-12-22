@extends('layouts.app')

@section('title', 'Agent — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Agent</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;letter-spacing:-0.5px;color:var(--foreground);">Agent</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Balasan AI + Knowledge</p>
    </div>
    <button type="button" class="btn-primary" id="btn-open-create-agent-mobile" style="height:32px;padding:0 12px;font-size:12.5px;">+ Buat agent</button>
  </header>
@endsection

@section('content')
  <style>
    .agent-toggle-switch {
      position: relative;
      display: inline-block;
      width: 38px;
      height: 22px;
      flex-shrink: 0;
    }
    .agent-toggle-switch input { opacity: 0; width: 0; height: 0; }
    .agent-toggle-slider {
      position: absolute;
      cursor: pointer;
      inset: 0;
      background-color: #cbd5e1;
      transition: .2s;
      border-radius: 999px;
    }
    .agent-toggle-slider:before {
      position: absolute;
      content: "";
      height: 16px;
      width: 16px;
      left: 3px;
      bottom: 3px;
      background-color: white;
      transition: .2s;
      border-radius: 50%;
      box-shadow: 0 1px 2px rgba(0,0,0,0.2);
    }
    .agent-toggle-switch input:checked + .agent-toggle-slider {
      background-color: #16a34a;
    }
    .agent-toggle-switch input:checked + .agent-toggle-slider:before {
      transform: translateX(16px);
    }
    .agent-row-clickable:hover {
      background: var(--surface-subtle, #f8fafc);
    }
  </style>

  <div class="section-header-bar">
    <div class="section-heading-group">
      <div class="section-icon-tile">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4"/><line x1="8" y1="16" x2="8" y2="16"/><line x1="16" y1="16" x2="16" y2="16"/></svg>
      </div>
      <div>
        <h1 class="section-title" style="font-size:18px;">Agent</h1>
        <p class="section-sub">Agent AI menyiapkan atau mengirim balasan pesan WhatsApp memakai Knowledge-mu.</p>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <a href="{{ route('settings.index') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
        <span>API key</span>
      </a>
      <a href="{{ route('agents.knowledge') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
        <span>Knowledge</span>
      </a>
      <button type="button" id="btn-open-create-agent" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;background:#16a34a;border-color:#16a34a;">
        <span>+ Buat agent</span>
      </button>
    </div>
  </div>

  @if (session('status'))
    <div class="alert-banner is-success" style="margin-bottom:14px;">{{ session('status') }}</div>
  @endif

  <section class="card" style="padding:0;overflow:hidden;">
    <div class="table-wrap">
      <table class="hidro-table">
        <thead>
          <tr>
            <th>Agent</th>
            <th>WhatsApp</th>
            <th>Knowledge</th>
            <th>Hari ini</th>
            <th style="text-align:right;">Status</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($agents as $agent)
            @php
              $waIds = array_map('intval', is_array($agent->wa_connection_ids) ? $agent->wa_connection_ids : []);
              $connectedWa = collect($waIds)->map(fn ($id) => $waMap->get($id))->filter()->values();
              $kbCount = count(is_array($agent->knowledge_item_ids) ? $agent->knowledge_item_ids : []);
            @endphp
            <tr class="agent-row-clickable" data-agent-href="{{ route('agents.show', $agent) }}" style="cursor:pointer;">
              <td>
                <div style="font-weight:700;color:var(--heading);font-size:13.5px;">{{ $agent->name }}</div>
                <div style="font-size:12px;color:var(--muted-text);margin-top:2px;">
                  {{ $connectedWa->count() > 0 ? 'Membalas di '.$connectedWa->count().' akun WA' : 'Belum membalas di akun mana pun' }}
                </div>
              </td>
              <td style="color:var(--muted-text);font-size:13px;">
                @if ($connectedWa->count() > 0)
                  {{ $connectedWa->pluck('display_name')->implode(', ') }}
                @else
                  Belum dipakai
                @endif
              </td>
              <td style="color:var(--muted-text);font-size:13px;">
                {{ $kbCount }} sumber
              </td>
              <td style="color:var(--muted-text);font-size:13px;">
                {{ $agent->today_runs_count ?? 0 }} run
              </td>
              <td style="text-align:right;" onclick="event.stopPropagation();">
                <div style="display:inline-flex;align-items:center;gap:10px;">
                  <span class="badge-status {{ $agent->is_active ? 'connected' : 'offline' }}" id="agent-badge-{{ $agent->id }}">
                    <span class="dot"></span>
                    <span>{{ $agent->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                  </span>
                  <label class="agent-toggle-switch" title="Aktifkan/Nonaktifkan Agent">
                    <input type="checkbox" class="js-agent-toggle" data-agent-id="{{ $agent->id }}" {{ $agent->is_active ? 'checked' : '' }} />
                    <span class="agent-toggle-slider"></span>
                  </label>
                  <a href="{{ route('agents.show', $agent) }}" style="color:var(--muted-text);text-decoration:none;font-size:16px;padding:0 4px;">&rsaquo;</a>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="5" style="text-align:center;padding:38px 16px;color:var(--muted-text);">
                <div style="font-weight:700;color:var(--heading);margin-bottom:4px;">Belum ada Agent AI</div>
                <div style="font-size:13px;margin-bottom:14px;">Buat Agent AI untuk menjawab otomatis pesan WhatsApp berdasarkan instruksi dan Knowledge bisnis Anda.</div>
                <button type="button" class="btn-primary js-open-create-agent" style="background:#16a34a;border-color:#16a34a;">+ Buat agent</button>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <!-- Modal Buat Agent -->
  <div class="modal-backdrop" id="create-agent-modal" role="dialog" aria-modal="true" aria-labelledby="create-agent-title">
    <div class="modal-card" style="max-width:440px;">
      <div class="modal-head">
        <h3 id="create-agent-title">Buat agent baru</h3>
        <button type="button" class="btn-icon" style="width:30px;height:30px;" id="btn-close-create-agent" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <form method="POST" action="{{ route('agents.store') }}">
        @csrf
        <div class="modal-body" style="gap:12px;">
          <div class="field-group">
            <label for="input-agent-name">Nama Agent</label>
            <input type="text" id="input-agent-name" name="name" class="field-control" placeholder="Contoh: CS Toko atau Marketer" required maxlength="120" />
          </div>
          <div style="display:flex;justify-content:flex-end;gap:8px;">
            <button type="button" class="btn-secondary" id="btn-cancel-create-agent">Batal</button>
            <button type="submit" class="btn-primary" style="background:#16a34a;border-color:#16a34a;">Buat agent</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <script>
    (() => {
      const modal = document.getElementById('create-agent-modal');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const openCreate = () => modal?.classList.add('open');
      const closeCreate = () => modal?.classList.remove('open');

      document.getElementById('btn-open-create-agent')?.addEventListener('click', openCreate);
      document.getElementById('btn-open-create-agent-mobile')?.addEventListener('click', openCreate);
      document.querySelectorAll('.js-open-create-agent').forEach((b) => b.addEventListener('click', openCreate));
      document.getElementById('btn-close-create-agent')?.addEventListener('click', closeCreate);
      document.getElementById('btn-cancel-create-agent')?.addEventListener('click', closeCreate);
      modal?.addEventListener('click', (e) => { if (e.target === modal) closeCreate(); });

      document.querySelectorAll('tr[data-agent-href]').forEach((row) => {
        row.addEventListener('click', () => {
          window.location.href = row.dataset.agentHref;
        });
      });

      document.querySelectorAll('.js-agent-toggle').forEach((chk) => {
        chk.addEventListener('change', async () => {
          const id = chk.dataset.agentId;
          const active = chk.checked;
          const res = await fetch(`{{ url('/agents') }}/${id}`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ is_active: active }),
          });
          if (res.ok) {
            const badge = document.getElementById(`agent-badge-${id}`);
            if (badge) {
              badge.className = `badge-status ${active ? 'connected' : 'offline'}`;
              badge.innerHTML = `<span class="dot"></span><span>${active ? 'Aktif' : 'Nonaktif'}</span>`;
            }
          } else {
            chk.checked = !active;
          }
        });
      });
    })();
  </script>
@endsection
