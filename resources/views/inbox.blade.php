@extends('layouts.app')

@section('title', 'TEBAR — Inbox')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Inbox</span>
@endsection

@section('content')
<style>
  .inbox-shell {
    display: grid;
    grid-template-columns: 360px 1fr;
    height: calc(100vh - 118px);
    min-height: 540px;
    background: var(--bg-surface);
    border: 1px solid var(--border-subtle);
    border-radius: 14px;
    overflow: hidden;
  }
  .inbox-list-pane {
    display: flex;
    flex-direction: column;
    border-right: 1px solid var(--border-subtle);
    background: var(--bg-surface);
    min-height: 0;
  }
  .inbox-list-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 16px 12px;
    gap: 8px;
  }
  .inbox-header-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    position: relative;
  }
  .inbox-account-btn {
    height: 30px;
    padding: 0 10px;
    border-radius: 8px;
    border: 1px solid var(--border-subtle);
    background: var(--bg-surface);
    color: var(--text-primary);
    font-size: 12.5px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
    max-width: 155px;
  }
  .inbox-account-btn:hover {
    background: var(--bg-subtle);
  }
  .inbox-account-btn-label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .inbox-account-menu {
    position: absolute;
    top: 36px;
    right: 0;
    width: 245px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    box-shadow: 0 12px 30px rgba(15, 23, 42, 0.14);
    padding: 6px;
    z-index: 100;
    display: none;
  }
  .inbox-account-menu.is-open {
    display: block;
  }
  .inbox-account-option {
    width: 100%;
    border: none;
    background: transparent;
    padding: 8px 10px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    text-align: left;
    color: var(--text-primary);
    font-size: 13px;
  }
  .inbox-account-option:hover {
    background: var(--bg-subtle);
  }
  .inbox-account-option-name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .inbox-account-check {
    width: 18px;
    height: 18px;
    border-radius: 5px;
    background: #16a34a;
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .inbox-list-title {
    font-size: 16px;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0;
  }
  .inbox-icon-btn {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-secondary);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background .15s, color .15s;
  }
  .inbox-icon-btn:hover {
    background: var(--bg-subtle);
    color: var(--text-primary);
  }
  .inbox-search-wrap {
    padding: 0 14px 10px;
    position: relative;
  }
  .inbox-search-input {
    width: 100%;
    height: 36px;
    padding: 0 12px 0 34px;
    border-radius: 9px;
    border: 1px solid var(--border-subtle);
    background: var(--bg-subtle);
    color: var(--text-primary);
    font-size: 13px;
    outline: none;
  }
  .inbox-search-input:focus {
    border-color: var(--brand-primary, #2563eb);
    background: var(--bg-surface);
  }
  .inbox-search-icon {
    position: absolute;
    left: 25px;
    top: 10px;
    color: var(--text-muted);
    pointer-events: none;
  }
  .inbox-tabs {
    display: flex;
    gap: 2px;
    padding: 0 12px 10px;
    border-bottom: 1px solid var(--border-subtle);
    overflow-x: auto;
  }
  .inbox-tab {
    border: none;
    background: transparent;
    color: var(--text-secondary);
    font-size: 12.5px;
    font-weight: 500;
    padding: 6px 9px;
    border-radius: 7px;
    cursor: pointer;
    white-space: nowrap;
    transition: background .15s, color .15s;
  }
  .inbox-tab:hover {
    background: var(--bg-subtle);
    color: var(--text-primary);
  }
  .inbox-tab.is-active {
    background: var(--bg-subtle);
    color: var(--text-primary);
    font-weight: 600;
  }
  .inbox-conv-list {
    flex: 1;
    overflow-y: auto;
    min-height: 0;
  }
  .inbox-conv-item {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 11px 14px;
    cursor: pointer;
    border-bottom: 1px solid var(--border-subtle);
    transition: background .12s;
  }
  .inbox-conv-item:hover {
    background: var(--bg-subtle);
  }
  .inbox-conv-item.is-active {
    background: rgba(37, 99, 235, 0.08);
  }
  .inbox-avatar-wrap {
    position: relative;
    width: 40px;
    height: 40px;
    flex-shrink: 0;
  }
  .inbox-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #e2e8f0;
    color: #334155;
    font-size: 14px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    text-transform: uppercase;
  }
  .inbox-platform-badge {
    position: absolute;
    right: -2px;
    bottom: -2px;
    width: 17px;
    height: 17px;
    border-radius: 50%;
    background: #fff;
    padding: 1.5px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.18);
    object-fit: cover;
  }
  .inbox-conv-meta {
    flex: 1;
    min-width: 0;
  }
  .inbox-conv-top {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 2px;
  }
  .inbox-conv-name {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text-primary);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .inbox-conv-time {
    font-size: 11px;
    color: var(--text-muted);
    flex-shrink: 0;
  }
  .inbox-conv-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
  }
  .inbox-conv-preview {
    font-size: 12.5px;
    color: var(--text-secondary);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .inbox-unread-pill {
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    border-radius: 999px;
    background: #16a34a;
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .inbox-thread-pane {
    display: flex;
    flex-direction: column;
    background: var(--bg-surface);
    min-height: 0;
  }
  .inbox-thread-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 18px;
    border-bottom: 1px solid var(--border-subtle);
    gap: 12px;
  }
  .inbox-thread-contact {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
  }
  .inbox-thread-name {
    font-size: 14px;
    font-weight: 700;
    color: var(--text-primary);
  }
  .inbox-thread-sub {
    font-size: 12px;
    color: var(--text-muted);
  }
  .inbox-resolve-btn {
    height: 32px;
    padding: 0 12px;
    border-radius: 8px;
    border: 1px solid var(--border-subtle);
    background: var(--bg-surface);
    color: var(--text-primary);
    font-size: 12.5px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
  }
  .inbox-resolve-btn:hover {
    background: var(--bg-subtle);
  }
  .inbox-resolve-btn.is-resolved {
    border-color: #16a34a;
    color: #15803d;
    background: rgba(22, 163, 74, 0.08);
  }
  .inbox-messages {
    flex: 1;
    overflow-y: auto;
    padding: 18px 20px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    min-height: 0;
    background: var(--bg-subtle);
  }
  .inbox-msg-row {
    display: flex;
    flex-direction: column;
    max-width: 72%;
  }
  .inbox-msg-row.is-incoming {
    align-self: flex-start;
    align-items: flex-start;
  }
  .inbox-msg-row.is-outgoing {
    align-self: flex-end;
    align-items: flex-end;
  }
  .inbox-msg-bubble {
    padding: 9px 13px;
    border-radius: 12px;
    font-size: 13.5px;
    line-height: 1.45;
    white-space: pre-wrap;
    word-break: break-word;
  }
  .inbox-msg-row.is-incoming .inbox-msg-bubble {
    background: var(--bg-surface);
    color: var(--text-primary);
    border: 1px solid var(--border-subtle);
    border-bottom-left-radius: 4px;
  }
  .inbox-msg-row.is-outgoing .inbox-msg-bubble {
    background: #e7f6ec;
    color: #14532d;
    border: 1px solid #ccebd7;
    border-bottom-right-radius: 4px;
  }
  .inbox-msg-time {
    font-size: 11px;
    color: var(--text-muted);
    margin-top: 3px;
  }
  .inbox-composer {
    padding: 12px 16px;
    border-top: 1px solid var(--border-subtle);
    background: var(--bg-surface);
    display: flex;
    align-items: flex-end;
    gap: 10px;
  }
  .inbox-composer-input {
    flex: 1;
    min-height: 40px;
    max-height: 120px;
    padding: 9px 12px;
    border-radius: 10px;
    border: 1px solid var(--border-subtle);
    background: var(--bg-subtle);
    color: var(--text-primary);
    font-size: 13.5px;
    resize: none;
    outline: none;
    font-family: inherit;
  }
  .inbox-composer-input:focus {
    border-color: var(--brand-primary, #2563eb);
    background: var(--bg-surface);
  }
  .inbox-send-btn {
    height: 40px;
    padding: 0 16px;
    border-radius: 10px;
    border: none;
    background: #16a34a;
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    flex-shrink: 0;
  }
  .inbox-send-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
  }
  .inbox-empty {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 28px;
    color: var(--text-muted);
    font-size: 13.5px;
  }
  @media (max-width: 900px) {
    .inbox-shell {
      grid-template-columns: 1fr;
      height: auto;
    }
    .inbox-list-pane {
      max-height: 360px;
      border-right: none;
      border-bottom: 1px solid var(--border-subtle);
    }
    .inbox-thread-pane {
      min-height: 460px;
    }
  }
</style>
<div class="inbox-shell">
  <aside class="inbox-list-pane">
    <div class="inbox-list-header">
      <h1 class="inbox-list-title">Inbox</h1>
      <div class="inbox-header-actions">
        <div style="position:relative;">
          <button type="button" id="inbox-account-btn" class="inbox-account-btn">
            <span id="inbox-account-btn-label" class="inbox-account-btn-label">Semua akun</span>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
          </button>
          <div id="inbox-account-menu" class="inbox-account-menu"></div>
        </div>
        <button type="button" id="inbox-refresh-btn" class="inbox-icon-btn" title="Muat ulang percakapan" aria-label="Muat ulang percakapan">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <polyline points="23 4 23 10 17 10"></polyline>
            <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path>
          </svg>
        </button>
      </div>
    </div>

    <div class="inbox-search-wrap">
      <svg class="inbox-search-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <circle cx="11" cy="11" r="8"></circle>
        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
      </svg>
      <input type="text" id="inbox-search" class="inbox-search-input" placeholder="Cari nama atau nomor...">
    </div>

    <div class="inbox-tabs" role="tablist">
      <button type="button" class="inbox-tab is-active" data-status="open">Belum selesai</button>
      <button type="button" class="inbox-tab" data-status="needs_human">Butuh kamu</button>
      <button type="button" class="inbox-tab" data-status="resolved">Selesai</button>
      <button type="button" class="inbox-tab" data-status="group">Grup</button>
      <button type="button" class="inbox-tab" data-status="all">Semua</button>
    </div>

    <div id="inbox-conv-list" class="inbox-conv-list">
      <div class="inbox-empty">Memuat percakapan...</div>
    </div>
  </aside>

  <section class="inbox-thread-pane">
    <div id="inbox-thread-empty" class="inbox-empty">
      <div style="font-weight:600;color:var(--text-primary);margin-bottom:4px;">Pilih percakapan</div>
      <div>Pesan WhatsApp yang masuk ke perangkat workspace ini akan muncul di sini.</div>
    </div>

    <div id="inbox-thread-active" style="display:none;flex-direction:column;height:100%;min-height:0;">
      <div class="inbox-thread-header">
        <div class="inbox-thread-contact">
          <div class="inbox-avatar-wrap">
            <div id="inbox-active-avatar" class="inbox-avatar">W</div>
            <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WhatsApp" class="inbox-platform-badge">
          </div>
          <div style="min-width:0;">
            <div id="inbox-active-name" class="inbox-thread-name">-</div>
            <div id="inbox-active-sub" class="inbox-thread-sub">-</div>
          </div>
        </div>
        <button type="button" id="inbox-resolve-btn" class="inbox-resolve-btn">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
            <polyline points="20 6 9 17 4 12"></polyline>
          </svg>
          <span id="inbox-resolve-label">Tandai selesai</span>
        </button>
      </div>

      <div id="inbox-messages" class="inbox-messages"></div>

      <form id="inbox-reply-form" class="inbox-composer">
        <textarea id="inbox-reply-input" class="inbox-composer-input" rows="1" placeholder="Tulis balasan WhatsApp..."></textarea>
        <button type="submit" id="inbox-send-btn" class="inbox-send-btn">Kirim</button>
      </form>
    </div>
  </section>
</div>

<script>
(() => {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const listEl = document.getElementById('inbox-conv-list');
  const searchEl = document.getElementById('inbox-search');
  const accountBtn = document.getElementById('inbox-account-btn');
  const accountBtnLabel = document.getElementById('inbox-account-btn-label');
  const accountMenu = document.getElementById('inbox-account-menu');
  const refreshBtn = document.getElementById('inbox-refresh-btn');
  const tabBtns = Array.from(document.querySelectorAll('.inbox-tab'));
  const threadEmpty = document.getElementById('inbox-thread-empty');
  const threadActive = document.getElementById('inbox-thread-active');
  const activeAvatar = document.getElementById('inbox-active-avatar');
  const activeName = document.getElementById('inbox-active-name');
  const activeSub = document.getElementById('inbox-active-sub');
  const resolveBtn = document.getElementById('inbox-resolve-btn');
  const resolveLabel = document.getElementById('inbox-resolve-label');
  const messagesEl = document.getElementById('inbox-messages');
  const replyForm = document.getElementById('inbox-reply-form');
  const replyInput = document.getElementById('inbox-reply-input');
  const sendBtn = document.getElementById('inbox-send-btn');

  let currentStatus = 'open';
  let selectedConnectionId = '';
  let activeConversation = null;
  let searchTimer = null;

  const escapeHtml = (str) => String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  const initialOf = (name) => {
    const clean = String(name || 'W').trim();
    return clean ? clean.charAt(0).toUpperCase() : 'W';
  };

  async function loadConversations(refresh = false) {
    const q = encodeURIComponent(searchEl.value.trim());
    const connId = selectedConnectionId ? encodeURIComponent(selectedConnectionId) : '';
    const refreshParam = refresh ? '&refresh=1' : '';
    const connParam = connId ? `&connection_id=${connId}` : '';
    const url = `{{ route('api.inbox.conversations') }}?status=${encodeURIComponent(currentStatus)}&q=${q}${connParam}${refreshParam}`;
    try {
      const res = await fetch(url, { headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (!res.ok || !data.ok) {
        listEl.innerHTML = `<div class="inbox-empty">Gagal memuat percakapan.</div>`;
        return;
      }
      if (Array.isArray(data.connections)) {
        renderAccountMenu(data.connections);
      }
      renderConversationList(data.conversations || []);
    } catch {
      listEl.innerHTML = `<div class="inbox-empty">Gagal terhubung ke server.</div>`;
    }
  }

  function renderConversationList(items) {
    if (!items.length) {
      listEl.innerHTML = `<div class="inbox-empty">Belum ada percakapan di tab ini.</div>`;
      return;
    }
    listEl.innerHTML = items.map((c) => {
      const isActive = activeConversation && Number(activeConversation.id) === Number(c.id);
      const unread = Number(c.unread_count || 0) > 0
        ? `<span class="inbox-unread-pill">${c.unread_count}</span>`
        : '';
      const isGroup = String(c.contact_jid || '').endsWith('@g.us');
      const groupBadge = isGroup
        ? `<span style="font-size:10px;font-weight:600;padding:1px 6px;border-radius:999px;background:#e2e8f0;color:#475569;flex-shrink:0;">Grup</span>`
        : '';
      const avatarHtml = c.contact_avatar
        ? `<img src="${escapeHtml(c.contact_avatar)}" alt="${escapeHtml(c.contact_name)}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;" onerror="this.parentElement.textContent='${escapeHtml(initialOf(c.contact_name))}'">`
        : escapeHtml(initialOf(c.contact_name));
      return `
        <div class="inbox-conv-item ${isActive ? 'is-active' : ''}" data-id="${c.id}">
          <div class="inbox-avatar-wrap">
            <div class="inbox-avatar">${avatarHtml}</div>
            <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WhatsApp" class="inbox-platform-badge">
          </div>
          <div class="inbox-conv-meta">
            <div class="inbox-conv-top">
              <span style="display:flex;align-items:center;gap:6px;min-width:0;flex:1;">
                <span class="inbox-conv-name">${escapeHtml(c.contact_name)}</span>
                ${groupBadge}
              </span>
              <span class="inbox-conv-time">${escapeHtml(c.last_message_human || '')}</span>
            </div>
            <div class="inbox-conv-bottom">
              <span class="inbox-conv-preview">${escapeHtml(c.last_message_preview || 'Belum ada pesan')}</span>
              ${unread}
            </div>
          </div>
        </div>
      `;
    }).join('');

    listEl.querySelectorAll('.inbox-conv-item').forEach((el) => {
      el.addEventListener('click', () => openConversation(el.dataset.id));
    });
  }

  async function openConversation(id) {
    try {
      const res = await fetch(`{{ url('/api/inbox/conversations') }}/${id}`, {
        headers: { Accept: 'application/json' },
      });
      const data = await res.json();
      if (!res.ok || !data.ok) return;

      activeConversation = data.conversation;
      threadEmpty.style.display = 'none';
      threadActive.style.display = 'flex';
      if (activeConversation.contact_avatar) {
        activeAvatar.innerHTML = `<img src="${escapeHtml(activeConversation.contact_avatar)}" alt="${escapeHtml(activeConversation.contact_name)}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;" onerror="this.parentElement.textContent='${escapeHtml(initialOf(activeConversation.contact_name))}'">`;
      } else {
        activeAvatar.textContent = initialOf(activeConversation.contact_name);
      }
      activeName.textContent = activeConversation.contact_name;
      activeSub.textContent = `ke ${activeConversation.device_label}${activeConversation.device_phone ? ' (' + activeConversation.device_phone + ')' : ''}`;
      syncResolveButton();
      renderMessages(data.messages || []);
      loadConversations();
    } catch {}
  }

  function syncResolveButton() {
    if (!activeConversation) return;
    const resolved = activeConversation.status === 'resolved';
    resolveBtn.classList.toggle('is-resolved', resolved);
    resolveLabel.textContent = resolved ? 'Selesai (Buka lagi)' : 'Tandai selesai';
  }

  function renderMessages(messages) {
    if (!messages.length) {
      messagesEl.innerHTML = `<div class="inbox-empty">Belum ada pesan dalam percakapan ini.</div>`;
      return;
    }
    messagesEl.innerHTML = messages.map((m) => `
      <div class="inbox-msg-row ${m.direction === 'outgoing' ? 'is-outgoing' : 'is-incoming'}">
        <div class="inbox-msg-bubble">${escapeHtml(m.body)}</div>
        <div class="inbox-msg-time">${escapeHtml(m.time_label || '')}</div>
      </div>
    `).join('');
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  tabBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      tabBtns.forEach((b) => b.classList.remove('is-active'));
      btn.classList.add('is-active');
      currentStatus = btn.dataset.status || 'open';
      loadConversations();
    });
  });

  function renderAccountMenu(connections) {
    const checkSvg = `<span class="inbox-account-check"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg></span>`;
    const gridSvg = `<span style="width:28px;height:28px;border-radius:50%;background:var(--bg-subtle);display:inline-flex;align-items:center;justify-content:center;color:var(--text-secondary);flex-shrink:0;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg></span>`;

    const activeConn = connections.find((c) => String(c.id) === String(selectedConnectionId));
    accountBtnLabel.textContent = activeConn ? activeConn.label : 'Semua akun';

    let html = `
      <button type="button" class="inbox-account-option" data-conn-id="">
        ${gridSvg}
        <span class="inbox-account-option-name" style="font-weight:600;">Semua akun</span>
        ${selectedConnectionId === '' ? checkSvg : ''}
      </button>
    `;

    if (connections.length > 0) {
      html += `<div style="height:1px;background:var(--border-subtle);margin:4px 0;"></div>`;
      html += connections.map((c) => `
        <button type="button" class="inbox-account-option" data-conn-id="${c.id}">
          <div class="inbox-avatar-wrap" style="width:28px;height:28px;">
            <div class="inbox-avatar" style="width:28px;height:28px;font-size:11px;">${escapeHtml(initialOf(c.label))}</div>
            <img src="{{ asset('assets/images/whatsapp-logo.avif') }}" alt="WhatsApp" class="inbox-platform-badge" style="width:13px;height:13px;">
          </div>
          <span class="inbox-account-option-name">${escapeHtml(c.label)}</span>
          ${String(selectedConnectionId) === String(c.id) ? checkSvg : ''}
        </button>
      `).join('');
    }

    accountMenu.innerHTML = html;
    accountMenu.querySelectorAll('.inbox-account-option').forEach((opt) => {
      opt.addEventListener('click', () => {
        selectedConnectionId = opt.dataset.connId || '';
        accountMenu.classList.remove('is-open');
        loadConversations();
      });
    });
  }

  accountBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    accountMenu.classList.toggle('is-open');
  });

  document.addEventListener('click', (e) => {
    if (!accountMenu.contains(e.target) && !accountBtn.contains(e.target)) {
      accountMenu.classList.remove('is-open');
    }
  });

  searchEl.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(loadConversations, 250);
  });

  refreshBtn.addEventListener('click', () => {
    loadConversations(true);
    if (activeConversation) openConversation(activeConversation.id);
  });

  resolveBtn.addEventListener('click', async () => {
    if (!activeConversation) return;
    const nextStatus = activeConversation.status === 'resolved' ? 'open' : 'resolved';
    const res = await fetch(`{{ url('/api/inbox/conversations') }}/${activeConversation.id}/status`, {
      method: 'PATCH',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrf,
      },
      body: JSON.stringify({ status: nextStatus }),
    });
    const data = await res.json();
    if (res.ok && data.ok) {
      activeConversation = data.conversation;
      syncResolveButton();
      loadConversations();
    }
  });

  replyForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!activeConversation) return;
    const text = replyInput.value.trim();
    if (!text) return;

    sendBtn.disabled = true;
    try {
      const res = await fetch(`{{ url('/api/inbox/conversations') }}/${activeConversation.id}/reply`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrf,
        },
        body: JSON.stringify({ message: text }),
      });
      const data = await res.json();
      if (!res.ok || !data.ok) {
        alert(data.message || 'Gagal mengirim pesan WhatsApp.');
        return;
      }
      replyInput.value = '';
      openConversation(activeConversation.id);
    } finally {
      sendBtn.disabled = false;
    }
  });

  loadConversations();
})();
</script>
@endsection
