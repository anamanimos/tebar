/* ==========================================================================
   TEBAR Laravel Frontend — Standard Multiselect Filter, /akun & /posts
   ========================================================================== */

(function () {
  "use strict";

  const PLATFORM_ICONS = {
    instagram: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>',
    tiktok: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/></svg>',
    x: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 4l16 16M20 4L4 20"/></svg>',
    facebook: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>',
    youtube: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="6 4 20 12 6 20 6 4" fill="currentColor" stroke="none"/></svg>',
    threads: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/></svg>',
    linkedin: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-4 0v7h-4v-7a6 6 0 0 1 6-6z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/></svg>',
    linkedin_page: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-4 0v7h-4v-7a6 6 0 0 1 6-6z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/></svg>',
    telegram: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>',
    discord: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="5" width="18" height="14" rx="4"/><circle cx="9" cy="12" r="1.5" fill="currentColor" stroke="none"/><circle cx="15" cy="12" r="1.5" fill="currentColor" stroke="none"/></svg>',
    pinterest: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><path d="M9 17l2-7a2 2 0 1 1 4 0c0 2-1.5 3-3 3"/></svg>'
  };

  const ALL_PLATFORMS = [
    { key: "instagram", label: "Instagram" },
    { key: "threads", label: "Threads" },
    { key: "tiktok", label: "TikTok" },
    { key: "facebook", label: "Facebook" },
    { key: "x", label: "X / Twitter" },
    { key: "youtube", label: "YouTube" },
    { key: "linkedin", label: "LinkedIn" },
    { key: "linkedin_page", label: "LinkedIn Page" },
    { key: "telegram", label: "Telegram" },
    { key: "discord", label: "Discord" },
    { key: "pinterest", label: "Pinterest" }
  ];

  const AKUN_STATUSES = [
    { key: "active", label: "Terhubung" },
    { key: "expired", label: "Perlu Reauth" },
    { key: "suspended", label: "Nonaktif (Paket)" },
    { key: "revoked", label: "Terputus" }
  ];

  const POST_STATUSES = [
    { key: "published", label: "Publish" },
    { key: "scheduled", label: "Terjadwal" },
    { key: "publishing", label: "Diproses" },
    { key: "draft", label: "Draft" },
    { key: "partial", label: "Sebagian Terbit" },
    { key: "failed", label: "Gagal" },
    { key: "canceled", label: "Dibatalkan" }
  ];

  let payload = window.__TEBAR_DATA__ || { accounts: [], posts: [], source: "unconfigured", error: null };
  let accounts = Array.isArray(payload.accounts) ? payload.accounts : [];
  let posts = Array.isArray(payload.posts) ? payload.posts : [];

  const initialStatus = window.__TEBAR_INITIAL_STATUS__ && window.__TEBAR_INITIAL_STATUS__ !== "all"
    ? [window.__TEBAR_INITIAL_STATUS__]
    : [];

  const akunState = {
    search: "",
    platforms: [],
    statuses: initialStatus.slice(),
    sortKey: "connected_ts",
    sortDir: "desc"
  };

  const postsState = {
    search: "",
    platforms: [],
    statuses: initialStatus.slice(),
    sortKey: "scheduled_ts",
    sortDir: "desc",
    page: 1,
    perPage: 20
  };

  function escapeHtml(str) {
    return String(str ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute("content") : "";
  }

  function platformIcon(key) {
    if (key === "whatsapp") {
      return '<img src="/assets/images/whatsapp-logo.avif" alt="WhatsApp" style="width:16px;height:16px;border-radius:9999px;object-fit:cover;display:block;" />';
    }
    return PLATFORM_ICONS[key] || '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="8"/></svg>';
  }

  function renderTopbarMode() {
    const liveText = document.getElementById("topbar-live-text");
    if (liveText && payload.fetched_at) {
      liveText.textContent = payload.source === "live"
        ? `Live API · ${payload.fetched_at}`
        : payload.source === "live_error"
          ? `API Error · ${payload.fetched_at}`
          : "API Belum Terhubung";
    }
  }

  /* ========================================================================
     Standard Multiselect Filter Controller (Reusable Across All Pages)
     ======================================================================== */
  function createMultiselectFilter(config) {
    const openBtn = document.getElementById("btn-open-filter");
    const badgeEl = document.getElementById("filter-count-badge");
    const chipsEl = document.getElementById("active-filter-chips");
    const modal = document.getElementById("multiselect-filter-modal");
    const sectionsEl = document.getElementById("filter-modal-sections");
    const closeBtn = document.getElementById("btn-close-filter-modal");
    const cancelBtn = document.getElementById("btn-cancel-filter");
    const resetBtn = document.getElementById("btn-reset-filters");
    const applyBtn = document.getElementById("btn-apply-filter");

    if (!openBtn || !modal || !sectionsEl) return { syncIndicators: () => {} };

    let draft = {};

    function syncIndicators() {
      const activeChips = [];
      config.groups.forEach((g) => {
        const selected = config.state[g.stateKey] || [];
        selected.forEach((val) => {
          const opt = g.options.find((o) => o.key === val);
          activeChips.push({
            stateKey: g.stateKey,
            value: val,
            label: `${g.title}: ${opt ? opt.label : val}`
          });
        });
      });

      const count = activeChips.length;
      if (badgeEl) {
        badgeEl.textContent = String(count);
        badgeEl.hidden = count === 0;
      }
      openBtn.classList.toggle("has-filters", count > 0);

      if (chipsEl) {
        if (count === 0) {
          chipsEl.innerHTML = "";
          chipsEl.hidden = true;
        } else {
          chipsEl.hidden = false;
          chipsEl.innerHTML = activeChips
            .map((chip) => `
              <button type="button" class="active-chip" data-remove-chip="${escapeHtml(chip.stateKey)}" data-remove-val="${escapeHtml(chip.value)}">
                <span>${escapeHtml(chip.label)}</span>
                <span aria-hidden="true">&times;</span>
              </button>
            `)
            .join("");

          chipsEl.querySelectorAll("[data-remove-chip]").forEach((btn) => {
            btn.addEventListener("click", () => {
              const sk = btn.getAttribute("data-remove-chip");
              const rv = btn.getAttribute("data-remove-val");
              config.state[sk] = (config.state[sk] || []).filter((v) => v !== rv);
              syncIndicators();
              config.onChange();
            });
          });
        }
      }
    }

    function renderModalSections() {
      const items = config.getItems();
      sectionsEl.innerHTML = config.groups
        .map((g) => {
          const selected = draft[g.stateKey] || [];
          const optionsHtml = g.options
            .map((opt) => {
              const cnt = items.filter((item) => Array.isArray(item[g.itemField]) ? item[g.itemField].includes(opt.key) : item[g.itemField] === opt.key).length;
              const isChecked = selected.includes(opt.key);
              return `
                <label class="filter-check-pill ${isChecked ? "checked" : ""}">
                  <input type="checkbox" data-filter-group="${escapeHtml(g.stateKey)}" value="${escapeHtml(opt.key)}" ${isChecked ? "checked" : ""} />
                  <span>${escapeHtml(opt.label)}</span>
                  <span class="filter-check-count">${cnt}</span>
                </label>
              `;
            })
            .join("");

          return `
            <div class="filter-modal-section">
              <div class="filter-section-head">
                <span class="filter-section-title">${escapeHtml(g.title)}</span>
                <button type="button" class="filter-clear-link" data-clear-group="${escapeHtml(g.stateKey)}">Kosongkan</button>
              </div>
              <div class="filter-options-grid">${optionsHtml}</div>
            </div>
          `;
        })
        .join("");

      sectionsEl.querySelectorAll('input[type="checkbox"][data-filter-group]').forEach((cb) => {
        cb.addEventListener("change", () => {
          const gk = cb.getAttribute("data-filter-group");
          const val = cb.value;
          const set = new Set(draft[gk] || []);
          if (cb.checked) set.add(val);
          else set.delete(val);
          draft[gk] = Array.from(set);
          cb.closest(".filter-check-pill")?.classList.toggle("checked", cb.checked);
        });
      });

      sectionsEl.querySelectorAll("[data-clear-group]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const gk = btn.getAttribute("data-clear-group");
          draft[gk] = [];
          renderModalSections();
        });
      });
    }

    function openModal() {
      draft = {};
      config.groups.forEach((g) => {
        draft[g.stateKey] = (config.state[g.stateKey] || []).slice();
      });
      renderModalSections();
      modal.classList.add("open");
    }

    function closeModal() {
      modal.classList.remove("open");
    }

    openBtn.addEventListener("click", openModal);
    if (closeBtn) closeBtn.addEventListener("click", closeModal);
    if (cancelBtn) cancelBtn.addEventListener("click", closeModal);
    modal.addEventListener("click", (e) => {
      if (e.target === modal) closeModal();
    });

    if (resetBtn) {
      resetBtn.addEventListener("click", () => {
        config.groups.forEach((g) => {
          draft[g.stateKey] = [];
          config.state[g.stateKey] = [];
        });
        closeModal();
        syncIndicators();
        config.onChange();
      });
    }

    if (applyBtn) {
      applyBtn.addEventListener("click", () => {
        config.groups.forEach((g) => {
          config.state[g.stateKey] = (draft[g.stateKey] || []).slice();
        });
        closeModal();
        syncIndicators();
        config.onChange();
      });
    }

    syncIndicators();
    return { syncIndicators };
  }

  /* ========================================================================
     /akun Page
     ======================================================================== */
  function renderAccountRow(acc) {
    const issueNote = acc.expired_reason
      ? `<div class="connected-ago" style="color:#b45309;max-width:260px;white-space:normal;">${escapeHtml(acc.expired_reason)}</div>`
      : acc.permission_issues_count > 0
        ? `<div class="connected-ago" style="color:#b45309;">${acc.permission_issues_count} izin perlu diperiksa</div>`
        : "";

    const followersText = typeof acc.followers_count === "number"
      ? ` · ${acc.followers_count.toLocaleString("id-ID")} pengikut`
      : "";
    const isWa = acc.provider === "gowa_whatsapp" && acc.wa_connection_id;
    const isWaNl = acc.provider === "gowa_whatsapp_newsletter" && acc.wa_newsletter_id;
    const actionCell = (isWa || isWaNl)
      ? `<button
            type="button"
            class="action-dropdown-trigger"
            data-akun-action-trigger="${escapeHtml(acc.id)}"
            aria-haspopup="menu"
            aria-expanded="false"
            aria-label="Menu aksi ${escapeHtml(acc.display_name)}"
          >
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
          </button>`
      : "";

    return `
      <tr>
        <td>
          <div class="akun-cell">
            <div class="akun-avatar">
              <img
                src="${escapeHtml(acc.avatar_url)}"
                alt="Avatar ${escapeHtml(acc.display_name)}"
                onerror="this.onerror=null;this.src='${escapeHtml(acc.fallback_avatar)}';"
              />
            </div>
            <div class="akun-info">
              <span class="akun-name">${escapeHtml(acc.display_name)}</span>
              <span class="akun-username">${escapeHtml(acc.username)}${escapeHtml(followersText)}</span>
            </div>
          </div>
        </td>
        <td>
          <span class="platform-badge">
            <span class="platform-icon ${escapeHtml(acc.platform_css)}">${platformIcon(acc.platform)}</span>
            <span>${escapeHtml(acc.platform_label)}</span>
          </span>
        </td>
        <td>
          <div class="connected-date">${escapeHtml(acc.connected_at_formatted)}</div>
          <div class="connected-ago">${escapeHtml(acc.connected_at_relative)}</div>
        </td>
        <td>
          <span class="badge-status ${escapeHtml(acc.badge_class)}">
            <span class="dot"></span>
            <span>${escapeHtml(acc.status_label)}</span>
          </span>
          ${issueNote}
        </td>
        <td class="col-actions">${actionCell}</td>
      </tr>
    `;
  }

  function getFilteredSortedAccounts() {
    const q = akunState.search.trim().toLowerCase();
    const filtered = accounts.filter((acc) => {
      if (akunState.platforms.length > 0 && !akunState.platforms.includes(acc.platform)) return false;
      if (akunState.statuses.length > 0 && !akunState.statuses.includes(acc.status)) return false;
      if (q) {
        const hay = `${acc.display_name} ${acc.username} ${acc.platform_label} ${acc.platform}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    filtered.sort((a, b) => {
      let cmp = 0;
      if (akunState.sortKey === "connected_ts") cmp = (a.connected_ts || 0) - (b.connected_ts || 0);
      else if (akunState.sortKey === "status") cmp = (a.status_order || 9) - (b.status_order || 9);
      else if (akunState.sortKey === "platform") cmp = String(a.platform_label || "").localeCompare(String(b.platform_label || ""), "id");
      else cmp = String(a.display_name || "").localeCompare(String(b.display_name || ""), "id");
      return akunState.sortDir === "asc" ? cmp : -cmp;
    });

    return filtered;
  }

  function updateAkunCounts() {
    const activeCount = accounts.filter((a) => a.status === "active").length;
    const total = accounts.length;

    document.querySelectorAll("[data-total-accounts]").forEach((el) => { el.textContent = total; });
    const headerConn = document.getElementById("header-connected-text");
    if (headerConn) headerConn.textContent = `${activeCount} Koneksi terhubung`;
    const mobileConn = document.getElementById("mobile-connected-text");
    if (mobileConn) mobileConn.textContent = `${activeCount} terhubung`;
    const ratioText = document.getElementById("section-ratio-text");
    if (ratioText) ratioText.textContent = `${activeCount}/${total} terhubung`;
    const pillCount = document.getElementById("table-count-pill");
    if (pillCount) pillCount.textContent = `${total} akun`;
    renderTopbarMode();
  }

  function renderAccountsTable() {
    const tbody = document.getElementById("accounts-tbody");
    const emptyEl = document.getElementById("accounts-empty");
    const tableEl = document.getElementById("accounts-table");
    if (!tbody) return;

    const list = getFilteredSortedAccounts();
    if (list.length === 0) {
      tbody.innerHTML = "";
      if (emptyEl) emptyEl.hidden = false;
      if (tableEl) tableEl.style.display = "none";
    } else {
      if (emptyEl) emptyEl.hidden = true;
      if (tableEl) tableEl.style.display = "";
      tbody.innerHTML = list.map(renderAccountRow).join("");
    }

    const summary = document.getElementById("table-summary");
    if (summary) summary.textContent = `Menampilkan ${list.length} dari ${accounts.length} akun · Sumber: ${payload.endpoint || "https://api.tebar.app/v1/accounts"}`;
    const footerCount = document.getElementById("table-footer-count");
    if (footerCount) footerCount.textContent = `${list.length} dari ${accounts.length} akun ditampilkan`;

    document.querySelectorAll("[data-sort-icon]").forEach((icon) => {
      const k = icon.getAttribute("data-sort-icon");
      icon.textContent = k === akunState.sortKey ? (akunState.sortDir === "asc" ? "↑" : "↓") : "↕";
    });
  }

  function initAkunPage() {
    const tbody = document.getElementById("accounts-tbody");
    if (!tbody) return;

    const filterCtrl = createMultiselectFilter({
      state: akunState,
      getItems: () => accounts,
      groups: [
        { title: "Platform", stateKey: "platforms", itemField: "platform", options: ALL_PLATFORMS },
        { title: "Status Koneksi", stateKey: "statuses", itemField: "status", options: AKUN_STATUSES }
      ],
      onChange: renderAccountsTable
    });

    const searchInput = document.getElementById("search-akun");
    if (searchInput) {
      searchInput.addEventListener("input", () => {
        akunState.search = searchInput.value;
        renderAccountsTable();
      });
    }

    document.querySelectorAll("th.sortable[data-sort]").forEach((th) => {
      th.addEventListener("click", () => {
        const key = th.getAttribute("data-sort");
        if (akunState.sortKey === key) akunState.sortDir = akunState.sortDir === "asc" ? "desc" : "asc";
        else {
          akunState.sortKey = key;
          akunState.sortDir = key === "connected_ts" ? "desc" : "asc";
        }
        renderAccountsTable();
      });
    });

    document.querySelectorAll("[data-quick-status]").forEach((el) => {
      el.addEventListener("click", (e) => {
        e.preventDefault();
        const st = el.getAttribute("data-quick-status");
        akunState.statuses = st && st !== "all" ? [st] : [];
        filterCtrl.syncIndicators();
        renderAccountsTable();
      });
    });

    const reload = async () => {
      const apiUrl = window.__TEBAR_API_PROXY__ || "/api/accounts";
      showToast("Memuat ulang data dari endpoint /v1/accounts...");
      try {
        const res = await fetch(`${apiUrl}?refresh=1`, { headers: { Accept: "application/json" } });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        payload = await res.json();
        accounts = Array.isArray(payload.accounts) ? payload.accounts : [];
        updateAkunCounts();
        renderAccountsTable();
        const updatedEl = document.getElementById("last-updated-label");
        if (updatedEl && payload.fetched_at) updatedEl.textContent = `Diperbarui ${payload.fetched_at}`;
        if (payload.error) showToast(`Gagal memuat API (${payload.error.code}): ${payload.error.message}`);
        else if (payload.source === "unconfigured") showToast("TEBAR_API_KEY belum diisi. Silakan klik Set API Key.");
        else showToast(`Berhasil memuat ${accounts.length} akun dari Tebar API`);
      } catch (err) {
        showToast(`Gagal menghubungi server Laravel: ${err.message}`);
      }
    };

    const syncDesktop = document.getElementById("btn-sync-all");
    if (syncDesktop) syncDesktop.addEventListener("click", reload);
    const syncMobile = document.getElementById("btn-sync-mobile");
    if (syncMobile) syncMobile.addEventListener("click", reload);

    // Connect Account Modal (WhatsApp Direct QR/Pairing + Remote Link)
    const connectModal = document.getElementById("connect-account-modal");
    const step1 = document.getElementById("connect-step-1");
    const stepWaQr = document.getElementById("connect-step-wa-qr");
    const stepLink = document.getElementById("connect-step-link");
    const openConnectBtn = document.getElementById("btn-open-connect-modal");
    const closeConnectBtn = document.getElementById("btn-close-connect-modal");
    let activeWaConnId = null;
    let waPollTimer = null;

    const stopWaPoll = () => {
      if (waPollTimer) {
        clearInterval(waPollTimer);
        waPollTimer = null;
      }
    };

    const showConnectStep = (target) => {
      if (step1) step1.hidden = target !== "step1";
      if (stepWaQr) stepWaQr.hidden = target !== "wa-qr";
      if (stepLink) stepLink.hidden = target !== "link";
    };

    const closeConnectModal = () => {
      stopWaPoll();
      connectModal?.classList.remove("open");
    };

    openConnectBtn?.addEventListener("click", () => {
      stopWaPoll();
      activeWaConnId = null;
      const initBox = document.getElementById("wa-qr-init-box");
      const dispBox = document.getElementById("wa-qr-display-box");
      const existingBox = document.getElementById("wa-existing-box");
      const errBox = document.getElementById("wa-connect-error");
      const linkResBox = document.getElementById("connect-link-result-box");
      const linkErrBox = document.getElementById("connect-link-error");
      if (initBox) initBox.hidden = false;
      if (dispBox) dispBox.hidden = true;
      if (existingBox) existingBox.hidden = true;
      if (errBox) errBox.hidden = true;
      if (linkResBox) linkResBox.hidden = true;
      if (linkErrBox) linkErrBox.hidden = true;
      showConnectStep("step1");
      connectModal?.classList.add("open");
    });

    closeConnectBtn?.addEventListener("click", closeConnectModal);
    connectModal?.addEventListener("click", (e) => {
      if (e.target === connectModal) closeConnectModal();
    });
    connectModal?.querySelectorAll("[data-connect-back]").forEach((btn) => {
      btn.addEventListener("click", () => {
        stopWaPoll();
        showConnectStep("step1");
      });
    });

    document.getElementById("btn-choose-wa-direct")?.addEventListener("click", () => showConnectStep("wa-qr"));
    document.getElementById("btn-open-remote-link-step")?.addEventListener("click", () => showConnectStep("link"));

    const pollWaStatus = async () => {
      if (!activeWaConnId) return;
      try {
        const base = window.__TEBAR_WA_BASE__ || "/api/whatsapp";
        const res = await fetch(`${base}/${encodeURIComponent(activeWaConnId)}/status`, {
          headers: { Accept: "application/json" }
        });
        const data = await res.json().catch(() => ({}));
        if (data.connected) {
          stopWaPoll();
          closeConnectModal();
          await reload();
          await swalAlert("success", "WhatsApp Terhubung", `Akun WhatsApp ${data.phone ? "+" + data.phone : ""} berhasil terhubung.`);
        }
      } catch {}
    };

    const genQrBtn = document.getElementById("btn-wa-generate-qr");
    genQrBtn?.addEventListener("click", async () => {
      const errBox = document.getElementById("wa-connect-error");
      if (errBox) errBox.hidden = true;
      genQrBtn.disabled = true;
      try {
        const res = await fetch(window.__TEBAR_WA_CONNECT_URL__ || "/api/whatsapp/connect", {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({})
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          if (errBox) {
            errBox.textContent = data.message || `HTTP ${res.status}`;
            errBox.hidden = false;
          }
          return;
        }
        activeWaConnId = data.connection_id;
        const initBox = document.getElementById("wa-qr-init-box");
        const dispBox = document.getElementById("wa-qr-display-box");
        const qrImg = document.getElementById("wa-qr-image");
        if (initBox) initBox.hidden = true;
        if (dispBox) dispBox.hidden = false;
        if (qrImg && data.qr_link) qrImg.src = data.qr_link;
        stopWaPoll();
        waPollTimer = setInterval(pollWaStatus, 3000);
      } catch (err) {
        if (errBox) {
          errBox.textContent = err.message;
          errBox.hidden = false;
        }
      } finally {
        genQrBtn.disabled = false;
      }
    });

    document.getElementById("btn-wa-refresh-qr")?.addEventListener("click", async () => {
      if (!activeWaConnId) return;
      const base = window.__TEBAR_WA_BASE__ || "/api/whatsapp";
      const res = await fetch(`${base}/${encodeURIComponent(activeWaConnId)}/qr`, {
        method: "POST",
        headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
      });
      const data = await res.json().catch(() => ({}));
      const qrImg = document.getElementById("wa-qr-image");
      if (res.ok && data.ok && qrImg && data.qr_link) {
        qrImg.src = data.qr_link;
      }
    });

    document.getElementById("btn-wa-request-pair")?.addEventListener("click", async () => {
      if (!activeWaConnId) return;
      const phone = document.getElementById("wa-pair-phone-input")?.value.trim() || "";
      const errBox = document.getElementById("wa-connect-error");
      const pairBox = document.getElementById("wa-pair-code-box");
      if (!phone) return;
      if (errBox) errBox.hidden = true;
      const base = window.__TEBAR_WA_BASE__ || "/api/whatsapp";
      const res = await fetch(`${base}/${encodeURIComponent(activeWaConnId)}/pair`, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
        body: JSON.stringify({ phone })
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        if (errBox) {
          errBox.textContent = data.message || "Gagal meminta kode pairing.";
          errBox.hidden = false;
        }
        return;
      }
      if (pairBox) {
        pairBox.textContent = `Kode Pairing: ${data.pair_code}`;
        pairBox.hidden = false;
      }
    });

    const pickExistingBtn = document.getElementById("btn-wa-pick-existing");
    const existingBox = document.getElementById("wa-existing-box");
    const existingList = document.getElementById("wa-existing-list");
    document.getElementById("btn-wa-back-to-init")?.addEventListener("click", () => {
      const initBox = document.getElementById("wa-qr-init-box");
      if (existingBox) existingBox.hidden = true;
      if (initBox) initBox.hidden = false;
    });

    pickExistingBtn?.addEventListener("click", async () => {
      const initBox = document.getElementById("wa-qr-init-box");
      const errBox = document.getElementById("wa-connect-error");
      if (errBox) errBox.hidden = true;
      if (initBox) initBox.hidden = true;
      if (existingBox) existingBox.hidden = false;
      if (existingList) existingList.innerHTML = `<div style="padding:16px;text-align:center;font-size:12.5px;color:var(--muted-text);">Memuat device dari server GOWA...</div>`;
      try {
        const res = await fetch(window.__TEBAR_WA_GOWA_DEVICES_URL__ || "/api/whatsapp/gowa-devices", {
          headers: { Accept: "application/json" }
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          if (existingList) existingList.innerHTML = "";
          if (errBox) {
            errBox.textContent = data.message || "Gagal memuat daftar device GOWA.";
            errBox.hidden = false;
          }
          return;
        }
        const devs = Array.isArray(data.devices) ? data.devices : [];
        if (devs.length === 0) {
          if (existingList) existingList.innerHTML = `<div style="padding:16px;text-align:center;font-size:12.5px;color:var(--muted-text);">Belum ada device terdaftar di server GOWA.</div>`;
          return;
        }
        if (existingList) {
          existingList.innerHTML = devs.map((d) => {
            const name = d.display_name || d.device_id;
            const initial = escapeHtml(String(name).trim().charAt(0).toUpperCase() || "W");
            const statusText = d.is_logged_in
              ? `<span style="color:#15803d;font-weight:600;">Logged in</span>`
              : `<span style="color:#b45309;font-weight:600;">Disconnected</span>`;
            const wsInfo = d.already_linked
              ? `<span style="display:inline-block;margin-left:6px;padding:1px 7px;border-radius:999px;font-size:10.5px;font-weight:600;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;">Terhubung ke ${escapeHtml(d.linked_workspace_name || d.linked_workspace_id || "Workspace lain")}</span>`
              : "";
            return `
              <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 4px;border-bottom:1px solid var(--border-subtle, #eef2f6);">
                <div style="display:flex;align-items:center;gap:12px;min-width:0;">
                  <div style="position:relative;width:40px;height:40px;flex-shrink:0;">
                    <div style="width:40px;height:40px;border-radius:9999px;background:linear-gradient(135deg,#0f172a,#1e293b);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;">${initial}</div>
                    <img src="/assets/images/whatsapp-logo.avif" alt="WA" style="position:absolute;right:-2px;bottom:-2px;width:18px;height:18px;border-radius:9999px;object-fit:cover;border:2px solid #fff;background:#fff;" />
                  </div>
                  <div style="min-width:0;line-height:1.35;">
                    <div style="font-size:13.5px;font-weight:600;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(name)}</div>
                    <div style="font-size:12px;color:var(--muted-text);">${escapeHtml(d.phone || d.device_id)}</div>
                    <div style="font-size:11.5px;margin-top:2px;">${statusText}${wsInfo}</div>
                  </div>
                </div>
                <button type="button" class="btn-primary" style="height:30px;padding:0 12px;font-size:12px;flex-shrink:0;" data-attach-gowa-id="${escapeHtml(d.device_id)}">Hubungkan</button>
              </div>
            `;
          }).join("");
        }
      } catch (err) {
        if (errBox) {
          errBox.textContent = err.message;
          errBox.hidden = false;
        }
      }
    });

    existingList?.addEventListener("click", async (e) => {
      const btn = e.target.closest("[data-attach-gowa-id]");
      if (!btn) return;
      const devId = btn.getAttribute("data-attach-gowa-id");
      btn.disabled = true;
      try {
        const res = await fetch(window.__TEBAR_WA_ATTACH_URL__ || "/api/whatsapp/attach-existing", {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({ device_id: devId })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          await swalAlert("error", "Gagal Menghubungkan", data.message || "Gagal menautkan device.");
          btn.disabled = false;
          return;
        }
        closeConnectModal();
        await reload();
        await swalAlert("success", "Akun Terhubung", data.message || "Akun WhatsApp berhasil dihubungkan.");
      } catch (err) {
        await swalAlert("error", "Gagal", err.message);
        btn.disabled = false;
      }
    });

    const createLinkBtn = document.getElementById("btn-create-connect-link");
    createLinkBtn?.addEventListener("click", async () => {
      const linkErrBox = document.getElementById("connect-link-error");
      if (linkErrBox) linkErrBox.hidden = true;
      createLinkBtn.disabled = true;
      try {
        const res = await fetch(window.__TEBAR_CONNECT_INVITE_URL__ || "/api/connect-invites", {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({ platform: "whatsapp" })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          if (linkErrBox) {
            linkErrBox.textContent = data.message || "Gagal membuat link.";
            linkErrBox.hidden = false;
          }
          return;
        }
        const resBox = document.getElementById("connect-link-result-box");
        const urlInput = document.getElementById("connect-link-url-input");
        if (resBox) resBox.hidden = false;
        if (urlInput) urlInput.value = data.url || "";
      } catch (err) {
        if (linkErrBox) {
          linkErrBox.textContent = err.message;
          linkErrBox.hidden = false;
        }
      } finally {
        createLinkBtn.disabled = false;
      }
    });

    const copyLinkBtn = document.getElementById("btn-copy-connect-link");
    copyLinkBtn?.addEventListener("click", async () => {
      const urlInput = document.getElementById("connect-link-url-input");
      if (!urlInput) return;
      try {
        await navigator.clipboard.writeText(urlInput.value);
        copyLinkBtn.textContent = "Tersalin ✓";
        setTimeout(() => { copyLinkBtn.textContent = "Salin"; }, 1800);
      } catch {
        urlInput.select();
        document.execCommand("copy");
      }
    });

    const akunMenu = document.getElementById("akun-row-action-menu");
    let activeAkunTrigger = null;

    const closeAkunMenu = () => {
      if (akunMenu) {
        akunMenu.classList.remove("open");
        akunMenu.innerHTML = "";
      }
      if (activeAkunTrigger) {
        activeAkunTrigger.setAttribute("aria-expanded", "false");
        activeAkunTrigger = null;
      }
    };

    const moveModal = document.getElementById("move-account-modal");
    const moveForm = document.getElementById("move-account-form");
    const moveTitleEl = document.getElementById("move-account-title");
    const moveSelectEl = document.getElementById("move-account-ws-select");
    const moveErrEl = document.getElementById("move-account-error");
    const moveSubmitBtn = document.getElementById("btn-submit-move-account");
    let activeMoveAccount = null;

    const closeMoveModal = () => {
      moveModal?.classList.remove("open");
      activeMoveAccount = null;
    };

    document.getElementById("btn-close-move-modal")?.addEventListener("click", closeMoveModal);
    moveModal?.addEventListener("click", (e) => {
      if (e.target === moveModal) closeMoveModal();
    });

    const moveAccountToWorkspace = async (acc) => {
      const wsList = Array.isArray(window.__TEBAR_WORKSPACES_LIST__) ? window.__TEBAR_WORKSPACES_LIST__ : [];
      const currentWs = String(acc.profile_id || window.__TEBAR_ACTIVE_WORKSPACE_ID__ || "");
      const choices = wsList.filter((w) => String(w.id) !== currentWs);
      if (choices.length === 0) {
        await swalAlert("info", "Tidak Ada Workspace Tujuan", "Buat workspace lain terlebih dahulu di menu Kelola Workspace.");
        return;
      }

      if (!moveModal || !moveSelectEl) return;
      activeMoveAccount = acc;
      if (moveTitleEl) moveTitleEl.textContent = `Pindahkan ${acc.username || acc.display_name}`;
      if (moveErrEl) {
        moveErrEl.hidden = true;
        moveErrEl.textContent = "";
      }
      moveSelectEl.innerHTML = choices
        .map((w) => `<option value="${escapeHtml(String(w.id))}">${escapeHtml(String(w.name || w.id))}</option>`)
        .join("");
      moveModal.classList.add("open");
    };

    moveForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (!activeMoveAccount || !moveSelectEl?.value) return;
      if (moveErrEl) moveErrEl.hidden = true;
      if (moveSubmitBtn) moveSubmitBtn.disabled = true;
      try {
        const base = window.__TEBAR_MOVE_ACCOUNT_BASE__ || "/workspace/move-account";
        const res = await fetch(`${base}/${encodeURIComponent(activeMoveAccount.id)}`, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({ profile_id: moveSelectEl.value })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const msg = data.message || `HTTP ${res.status}`;
          if (moveErrEl) {
            moveErrEl.textContent = msg;
            moveErrEl.hidden = false;
          }
          return;
        }
        closeMoveModal();
        await reload();
        await swalAlert("success", "Berhasil Dipindahkan", data.message || "Akun berhasil dipindahkan.");
      } catch (err) {
        if (moveErrEl) {
          moveErrEl.textContent = err.message;
          moveErrEl.hidden = false;
        }
      } finally {
        if (moveSubmitBtn) moveSubmitBtn.disabled = false;
      }
    });

    const disconnectWaAccount = async (acc) => {
      const connId = acc.wa_connection_id;
      if (!connId) return;
      const confirmed = await swalConfirm({
        title: `Putuskan ${acc.display_name}?`,
        text: "Sesi WhatsApp akan di-logout dari server GOWA dan dihapus dari workspace ini.",
        icon: "warning",
        confirmButtonText: "Ya, Putuskan",
        danger: true
      });
      if (!confirmed) return;

      swalLoading("Memutuskan WhatsApp...", "Menghapus sesi dari server GOWA...");
      try {
        const base = window.__TEBAR_WA_DELETE_BASE__ || "/whatsapp/connections";
        const res = await fetch(`${base}/${encodeURIComponent(connId)}`, {
          method: "DELETE",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
        });
        const data = await res.json().catch(() => ({}));
        await reload();
        await swalAlert(res.ok && data.ok ? "success" : "error", res.ok && data.ok ? "Diputuskan" : "Gagal", data.message || "Selesai.");
      } catch (err) {
        await swalAlert("error", "Gagal", err.message);
      }
    };

    tbody.addEventListener("click", (e) => {
      const trigger = e.target.closest("[data-akun-action-trigger]");
      if (!trigger || !akunMenu) return;
      e.stopPropagation();

      if (activeAkunTrigger === trigger && akunMenu.classList.contains("open")) {
        closeAkunMenu();
        return;
      }

      closeAkunMenu();
      const accId = trigger.getAttribute("data-akun-action-trigger");
      const acc = accounts.find((a) => String(a.id) === String(accId));
      if (!acc) return;

      activeAkunTrigger = trigger;
      trigger.setAttribute("aria-expanded", "true");

      const isWa = acc.provider === "gowa_whatsapp" && acc.wa_connection_id;
      const isWaNl = acc.provider === "gowa_whatsapp_newsletter" && acc.wa_newsletter_id;
      if (isWaNl) {
        akunMenu.innerHTML = `<button type="button" class="action-dropdown-item" role="menuitem" data-akun-disconnect-nl="${acc.wa_newsletter_id}" style="color:#b91c1c;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/></svg><span>Putuskan</span></button>`;
        const rect = trigger.getBoundingClientRect();
        akunMenu.classList.add("open");
        const menuWidth = akunMenu.offsetWidth || 168;
        const left = Math.min(window.innerWidth - menuWidth - 10, Math.max(10, rect.right - menuWidth));
        const top = Math.min(window.innerHeight - (akunMenu.offsetHeight || 54) - 10, rect.bottom + 6);
        akunMenu.style.left = `${left}px`;
        akunMenu.style.top = `${top}px`;
        akunMenu.querySelector("[data-akun-disconnect-nl]")?.addEventListener("click", async () => {
          closeAkunMenu();
          if (!confirm(`Putuskan WA Newsletter "${acc.display_name}"?`)) return;
          const res = await fetch(`/api/whatsapp/newsletters/${acc.wa_newsletter_id}`, {
            method: "DELETE",
            headers: { "Accept": "application/json", "X-CSRF-TOKEN": csrf },
          });
          if (res.ok) window.location.reload();
        });
        return;
      }
      akunMenu.innerHTML = `
        <button type="button" class="action-dropdown-item" role="menuitem" data-akun-menu="move">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
          <span>Pindahkan</span>
        </button>
        ${isWa ? `
        <button type="button" class="action-dropdown-item" role="menuitem" data-akun-menu="disconnect" style="color:#b91c1c;">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/></svg>
          <span>Putuskan</span>
        </button>` : ""}
      `;

      const rect = trigger.getBoundingClientRect();
      akunMenu.classList.add("open");
      const menuWidth = akunMenu.offsetWidth || 168;
      const left = Math.min(window.innerWidth - menuWidth - 10, Math.max(10, rect.right - menuWidth));
      const top = Math.min(window.innerHeight - (akunMenu.offsetHeight || 90) - 10, rect.bottom + 6);
      akunMenu.style.left = `${left}px`;
      akunMenu.style.top = `${top}px`;

      akunMenu.querySelector('[data-akun-menu="move"]')?.addEventListener("click", () => {
        closeAkunMenu();
        moveAccountToWorkspace(acc);
      });
      akunMenu.querySelector('[data-akun-menu="disconnect"]')?.addEventListener("click", () => {
        closeAkunMenu();
        disconnectWaAccount(acc);
      });
    });

    document.addEventListener("click", (e) => {
      if (akunMenu && akunMenu.classList.contains("open") && !akunMenu.contains(e.target)) {
        closeAkunMenu();
      }
    });
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") closeAkunMenu();
    });

    updateAkunCounts();
    renderAccountsTable();
  }

  /* ========================================================================
     /posts Page (Platform column + Action Dropdown Menu + Multiselect Filter)
     ======================================================================== */
  let activeTriggerBtn = null;

  function closeActionDropdown() {
    const menu = document.getElementById("row-action-menu");
    if (menu) {
      menu.classList.remove("open");
      menu.innerHTML = "";
    }
    if (activeTriggerBtn) {
      activeTriggerBtn.setAttribute("aria-expanded", "false");
      activeTriggerBtn = null;
    }
  }

  function openActionDropdown(triggerBtn, postId) {
    const menu = document.getElementById("row-action-menu");
    const post = posts.find((p) => p.id === postId);
    if (!menu || !post) return;

    if (activeTriggerBtn === triggerBtn && menu.classList.contains("open")) {
      closeActionDropdown();
      return;
    }

    closeActionDropdown();
    activeTriggerBtn = triggerBtn;
    triggerBtn.setAttribute("aria-expanded", "true");

    const editItem = post.can_edit
      ? `<button type="button" class="action-dropdown-item" role="menuitem" data-menu-edit="${escapeHtml(post.id)}">
           <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
           <span>Edit</span>
         </button>`
      : "";

    const duplicateItem = `<button type="button" class="action-dropdown-item" role="menuitem" data-menu-duplicate="${escapeHtml(post.id)}">
         <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
         <span>Duplikat</span>
       </button>`;

    let linkItem = "";
    if (post.is_published) {
      linkItem = post.permalink
        ? `<a href="${escapeHtml(post.permalink)}" target="_blank" rel="noopener noreferrer" class="action-dropdown-item primary" role="menuitem">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
             <span>Link</span>
           </a>`
        : `<span class="action-dropdown-item primary disabled" role="menuitem" title="Permalink belum tersedia dari platform">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
             <span>Link</span>
           </span>`;
    }

    menu.innerHTML = editItem + duplicateItem + linkItem;
    menu.classList.add("open");

    const rect = triggerBtn.getBoundingClientRect();
    const menuRect = menu.getBoundingClientRect();
    let top = rect.bottom + 6;
    if (top + menuRect.height > window.innerHeight - 16) {
      top = Math.max(12, rect.top - menuRect.height - 6);
    }
    const left = Math.max(12, Math.min(window.innerWidth - menuRect.width - 12, rect.right - menuRect.width));
    menu.style.top = `${top}px`;
    menu.style.left = `${left}px`;

    menu.querySelector("[data-menu-edit]")?.addEventListener("click", () => {
      const id = menu.querySelector("[data-menu-edit]").getAttribute("data-menu-edit");
      closeActionDropdown();
      openPostActionModal("edit", id);
    });
    menu.querySelector("[data-menu-duplicate]")?.addEventListener("click", () => {
      const id = menu.querySelector("[data-menu-duplicate]").getAttribute("data-menu-duplicate");
      closeActionDropdown();
      openPostActionModal("duplicate", id);
    });
  }

  const selectedPostIds = new Set();

  function parseWibInputMs(val) {
    if (!val || typeof val !== "string") return null;
    const m = val.trim().match(/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})$/);
    if (!m) return null;
    const ts = Date.parse(`${m[1]}T${m[2]}:00+07:00`);
    return Number.isFinite(ts) ? ts : null;
  }

  function formatWibInputFromMs(ms) {
    if (!Number.isFinite(ms)) return "";
    return new Date(ms + 7 * 3600 * 1000).toISOString().slice(0, 16);
  }

  function formatWibReadableFromMs(ms) {
    if (!Number.isFinite(ms)) return "-";
    const d = new Date(ms + 7 * 3600 * 1000);
    const months = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
    const dd = String(d.getUTCDate()).padStart(2, "0");
    const mon = months[d.getUTCMonth()] || "";
    const yyyy = d.getUTCFullYear();
    const hh = String(d.getUTCHours()).padStart(2, "0");
    const mm = String(d.getUTCMinutes()).padStart(2, "0");
    return `${dd} ${mon} ${yyyy} · ${hh}:${mm} WIB`;
  }

  function getUniqueSelectedEditablePosts() {
    const seen = new Set();
    const list = [];
    getFilteredSortedPosts().forEach((p) => {
      if (!p.can_edit || !selectedPostIds.has(p.id)) return;
      const pid = p.post_id || p.id;
      if (seen.has(pid)) return;
      seen.add(pid);
      list.push(p);
    });
    // Include any selected editable posts currently outside filter as fallback
    posts.forEach((p) => {
      if (!p.can_edit || !selectedPostIds.has(p.id)) return;
      const pid = p.post_id || p.id;
      if (seen.has(pid)) return;
      seen.add(pid);
      list.push(p);
    });
    return list;
  }

  function updatePostsBulkBar() {
    const bar = document.getElementById("posts-bulk-bar");
    const countBadge = document.getElementById("posts-bulk-selected-count");
    const bulkBtn = document.getElementById("btn-posts-bulk-schedule");
    const editableIds = new Set(posts.filter((p) => p.can_edit).map((p) => p.id));
    Array.from(selectedPostIds).forEach((id) => {
      if (!editableIds.has(id)) selectedPostIds.delete(id);
    });

    const uniquePosts = getUniqueSelectedEditablePosts();
    const rowCount = selectedPostIds.size;
    if (bar) bar.hidden = rowCount === 0;
    if (countBadge) {
      countBadge.textContent = uniquePosts.length !== rowCount
        ? `${rowCount} baris (${uniquePosts.length} post unik) dipilih`
        : `${rowCount} post dipilih`;
    }
    if (bulkBtn) {
      bulkBtn.disabled = uniquePosts.length === 0;
      bulkBtn.textContent = `Bulk Edit Waktu (${uniquePosts.length})`;
    }
  }

  function getCurrentPagePosts() {
    const list = getFilteredSortedPosts();
    const perPage = Math.max(1, Number(postsState.perPage) || 20);
    const totalPages = Math.max(1, Math.ceil(list.length / perPage));
    if (postsState.page > totalPages) postsState.page = totalPages;
    if (postsState.page < 1) postsState.page = 1;
    const startIdx = (postsState.page - 1) * perPage;
    return {
      allFiltered: list,
      pageItems: list.slice(startIdx, startIdx + perPage),
      startIdx,
      totalPages,
      perPage
    };
  }

  function syncSelectAllPostsCheckbox() {
    const selectAllEl = document.getElementById("posts-select-all");
    if (!selectAllEl) return;
    const editableVisible = getCurrentPagePosts().pageItems.filter((p) => p.can_edit);
    if (editableVisible.length === 0) {
      selectAllEl.checked = false;
      selectAllEl.indeterminate = false;
      selectAllEl.disabled = true;
      return;
    }
    selectAllEl.disabled = false;
    const checkedCount = editableVisible.filter((p) => selectedPostIds.has(p.id)).length;
    selectAllEl.checked = checkedCount === editableVisible.length;
    selectAllEl.indeterminate = checkedCount > 0 && checkedCount < editableVisible.length;
  }

  function renderPostRow(post) {
    const thumbHtml = post.thumb_url
      ? `<img class="post-thumb" src="${escapeHtml(post.thumb_url)}" alt="Media post" />`
      : "";
    const errorNote = post.error_message
      ? `<div class="connected-ago" style="color:#b91c1c;max-width:200px;white-space:normal;">${escapeHtml(post.error_message)}</div>`
      : "";
    const isChecked = post.can_edit && selectedPostIds.has(post.id);

    return `
      <tr>
        <td style="text-align:center;">
          <input
            type="checkbox"
            class="post-select-cb"
            data-post-select="${escapeHtml(post.id)}"
            ${isChecked ? "checked" : ""}
            ${post.can_edit ? "" : 'disabled title="Post sudah terbit tidak dapat diubah jadwalnya"'}
          />
        </td>
        <td>
          <div class="akun-cell">
            <div class="akun-avatar-wrap">
              <div class="akun-avatar">
                <img
                  src="${escapeHtml(post.avatar_url)}"
                  alt="Avatar ${escapeHtml(post.display_name)}"
                  onerror="this.onerror=null;this.src='${escapeHtml(post.fallback_avatar)}';"
                />
              </div>
              <span class="avatar-platform-badge ${escapeHtml(post.platform_css)}" title="${escapeHtml(post.platform_label)}">
                ${platformIcon(post.platform)}
              </span>
            </div>
            <div class="akun-info">
              <span class="akun-name">${escapeHtml(post.display_name)}</span>
              <span class="akun-username">${escapeHtml(post.username)}</span>
            </div>
          </div>
        </td>
        <td>
          <div class="post-cell">
            ${thumbHtml}
            <div class="post-body-col">
              <span class="post-excerpt">${escapeHtml(post.content || "(Tanpa teks)")}</span>
              <div class="post-meta-row">
                <span class="post-type-chip">${escapeHtml(post.type_label)}</span>
              </div>
            </div>
          </div>
        </td>
        <td>
          <span class="badge-status ${escapeHtml(post.badge_class)}">
            <span class="dot"></span>
            <span>${escapeHtml(post.status_label)}</span>
          </span>
          ${errorNote}
        </td>
        <td>
          ${post.can_edit
            ? `<div class="post-inline-sched-trigger" data-inline-sched-trigger="${escapeHtml(post.id)}" role="button" tabindex="0" title="Klik untuk ubah waktu jadwal langsung">
                 <div class="connected-date" style="display:flex;align-items:center;gap:5px;">
                   <span>${escapeHtml(post.scheduled_at_formatted)}</span>
                   <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="opacity:.45;flex-shrink:0;"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                 </div>
                 <div class="connected-ago">${escapeHtml(post.scheduled_at_relative)}</div>
               </div>`
            : `<div class="connected-date">${escapeHtml(post.scheduled_at_formatted)}</div>
               <div class="connected-ago">${escapeHtml(post.scheduled_at_relative)}</div>`
          }
        </td>
        <td class="col-actions">
          <button
            type="button"
            class="action-dropdown-trigger"
            data-action-trigger="${escapeHtml(post.id)}"
            aria-haspopup="menu"
            aria-expanded="false"
            aria-label="Menu aksi"
          >
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
          </button>
        </td>
      </tr>
    `;
  }

  function getFilteredSortedPosts() {
    const q = postsState.search.trim().toLowerCase();
    const filtered = posts.filter((post) => {
      if (postsState.platforms.length > 0 && !postsState.platforms.includes(post.platform)) return false;
      if (postsState.statuses.length > 0 && !postsState.statuses.includes(post.status)) return false;
      if (q) {
        const hay = `${post.display_name} ${post.username} ${post.platform_label} ${post.content}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    filtered.sort((a, b) => {
      let cmp = 0;
      if (postsState.sortKey === "scheduled_ts") cmp = (a.scheduled_ts || 0) - (b.scheduled_ts || 0);
      else if (postsState.sortKey === "status") cmp = (a.status_order || 9) - (b.status_order || 9);
      else if (postsState.sortKey === "platform") cmp = String(a.platform_label || "").localeCompare(String(b.platform_label || ""), "id");
      else if (postsState.sortKey === "content") cmp = String(a.content || "").localeCompare(String(b.content || ""), "id");
      else cmp = String(a.display_name || "").localeCompare(String(b.display_name || ""), "id");
      return postsState.sortDir === "asc" ? cmp : -cmp;
    });

    return filtered;
  }

  function updatePostsCounts() {
    const pubCount = posts.filter((p) => p.status === "published").length;
    const total = posts.length;

    const badge = document.getElementById("posts-published-badge");
    if (badge) badge.textContent = `${pubCount} Sudah Publish`;
    const mobBadge = document.getElementById("mobile-posts-published");
    if (mobBadge) mobBadge.textContent = `${pubCount} terbit`;
    const ratio = document.getElementById("posts-ratio-text");
    if (ratio) ratio.textContent = `${pubCount}/${total} publish`;
    const pillCount = document.getElementById("posts-count-pill");
    if (pillCount) pillCount.textContent = `${total} post`;
    renderTopbarMode();
  }

  function openPostActionModal(mode, postId) {
    const post = posts.find((p) => p.id === postId);
    const modal = document.getElementById("post-action-modal");
    if (!post || !modal) return;

    document.getElementById("post-modal-mode").value = mode;
    document.getElementById("post-modal-id").value = post.id;
    document.getElementById("post-modal-content").value = post.content || "";
    document.getElementById("post-modal-schedule").value = mode === "edit" ? (post.scheduled_at_input || "") : "";
    document.getElementById("post-modal-title").textContent = mode === "edit" ? "Edit Post" : "Duplikat Post";
    document.getElementById("post-modal-submit").textContent = mode === "edit" ? "Simpan Perubahan" : "Buat Duplikat";

    modal.classList.add("open");
    document.getElementById("post-modal-content").focus();
  }

  function renderPostsTable() {
    closeActionDropdown();
    const tbody = document.getElementById("posts-tbody");
    const emptyEl = document.getElementById("posts-empty");
    const tableEl = document.getElementById("posts-table");
    if (!tbody) return;

    const { allFiltered: list, pageItems, startIdx, totalPages } = getCurrentPagePosts();
    if (list.length === 0) {
      tbody.innerHTML = "";
      if (emptyEl) emptyEl.hidden = false;
      if (tableEl) tableEl.style.display = "none";
    } else {
      if (emptyEl) emptyEl.hidden = true;
      if (tableEl) tableEl.style.display = "";
      tbody.innerHTML = pageItems.map(renderPostRow).join("");
    }

    const summary = document.getElementById("posts-summary");
    if (summary) summary.textContent = `Menampilkan ${list.length} dari ${posts.length} post · Sumber: ${payload.endpoint || "https://api.tebar.app/v1/posts"}`;
    const footerCount = document.getElementById("posts-footer-count");
    if (footerCount) {
      if (list.length === 0) {
        footerCount.textContent = `0 dari ${posts.length} post ditampilkan`;
      } else {
        const fromNum = startIdx + 1;
        const toNum = startIdx + pageItems.length;
        footerCount.textContent = `Menampilkan ${fromNum}–${toNum} dari ${list.length} post` + (list.length !== posts.length ? ` (total ${posts.length})` : "");
      }
    }

    renderPostsPagination(list.length, totalPages);

    document.querySelectorAll("[data-post-sort-icon]").forEach((icon) => {
      const k = icon.getAttribute("data-post-sort-icon");
      icon.textContent = k === postsState.sortKey ? (postsState.sortDir === "asc" ? "↑" : "↓") : "↕";
    });

    tbody.querySelectorAll("[data-action-trigger]").forEach((btn) => {
      btn.addEventListener("click", (e) => {
        e.stopPropagation();
        openActionDropdown(btn, btn.getAttribute("data-action-trigger"));
      });
    });

    let lastCheckedPostIndex = null;
    const rowCheckboxes = Array.from(tbody.querySelectorAll(".post-select-cb"));
    rowCheckboxes.forEach((cb, idx) => {
      cb.addEventListener("click", (e) => {
        const pid = cb.getAttribute("data-post-select");
        if (!pid) return;
        if (e.shiftKey && lastCheckedPostIndex !== null) {
          const [start, end] = lastCheckedPostIndex < idx ? [lastCheckedPostIndex, idx] : [idx, lastCheckedPostIndex];
          const targetChecked = cb.checked;
          for (let i = start; i <= end; i++) {
            const rcb = rowCheckboxes[i];
            if (rcb && !rcb.disabled) {
              const rpid = rcb.getAttribute("data-post-select");
              rcb.checked = targetChecked;
              if (rpid) {
                if (targetChecked) selectedPostIds.add(rpid);
                else selectedPostIds.delete(rpid);
              }
            }
          }
        } else {
          if (cb.checked) selectedPostIds.add(pid);
          else selectedPostIds.delete(pid);
        }
        lastCheckedPostIndex = idx;
        updatePostsBulkBar();
        syncSelectAllPostsCheckbox();
      });
    });

    updatePostsBulkBar();
    syncSelectAllPostsCheckbox();

    // Inline schedule edit when clicking schedule cell on editable posts
    const openInlineSchedEditor = (triggerEl) => {
      const rowPostId = triggerEl.getAttribute("data-inline-sched-trigger");
      const post = posts.find((p) => p.id === rowPostId);
      const cell = triggerEl.closest("td");
      if (!post || !post.can_edit || !cell) return;

      const defaultVal = post.scheduled_at_input || formatWibInputFromMs(Date.now() + 3600 * 1000);
      cell.innerHTML = `
        <form class="post-inline-sched-form">
          <input type="datetime-local" class="field-control" value="${escapeHtml(defaultVal)}" style="height:30px;font-size:12px;padding:0 7px;width:auto;min-width:165px;" required />
          <button type="submit" class="btn-primary" style="height:30px;padding:0 9px;font-size:11.5px;">Simpan</button>
          <button type="button" class="btn-secondary" data-inline-sched-cancel style="height:30px;padding:0 8px;font-size:11.5px;">Batal</button>
        </form>
      `;

      const inlineForm = cell.querySelector(".post-inline-sched-form");
      const dtInput = inlineForm?.querySelector('input[type="datetime-local"]');
      const saveBtn = inlineForm?.querySelector('button[type="submit"]');
      const cancelBtn = inlineForm?.querySelector("[data-inline-sched-cancel]");

      dtInput?.focus();

      const restoreCell = () => {
        renderPostsTable();
      };

      cancelBtn?.addEventListener("click", (ev) => {
        ev.stopPropagation();
        restoreCell();
      });

      dtInput?.addEventListener("keydown", (ev) => {
        if (ev.key === "Escape") {
          ev.preventDefault();
          restoreCell();
        }
      });

      inlineForm?.addEventListener("submit", async (ev) => {
        ev.preventDefault();
        ev.stopPropagation();
        const newScheduledAt = dtInput?.value || "";
        if (!newScheduledAt) return;

        if (dtInput) dtInput.disabled = true;
        if (saveBtn) {
          saveBtn.disabled = true;
          saveBtn.textContent = "Menyimpan...";
        }
        if (cancelBtn) cancelBtn.disabled = true;

        try {
          const targetPostId = post.post_id || post.id;
          const res = await fetch(`${window.__TEBAR_POST_UPDATE_BASE__}/${encodeURIComponent(targetPostId)}`, {
            method: "PATCH",
            headers: {
              "Content-Type": "application/json",
              Accept: "application/json",
              "X-CSRF-TOKEN": csrfToken()
            },
            body: JSON.stringify({ scheduled_at: newScheduledAt })
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            throw new Error(data?.error?.message || data?.message || `HTTP ${res.status}`);
          }
          if (data.payload) {
            payload = data.payload;
            posts = Array.isArray(payload.posts) ? payload.posts : [];
            updatePostsCounts();
          }
          renderPostsTable();
          showToast("Jadwal post diperbarui.", "success");
        } catch (err) {
          if (dtInput) dtInput.disabled = false;
          if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.textContent = "Simpan";
          }
          if (cancelBtn) cancelBtn.disabled = false;
          await swalAlert("error", "Gagal Mengubah Jadwal", err.message || "Terjadi kesalahan.");
        }
      });
    };

    tbody.querySelectorAll("[data-inline-sched-trigger]").forEach((triggerEl) => {
      triggerEl.addEventListener("click", (e) => {
        e.stopPropagation();
        openInlineSchedEditor(triggerEl);
      });
      triggerEl.addEventListener("keydown", (e) => {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          openInlineSchedEditor(triggerEl);
        }
      });
    });
  }

  function renderPostsPagination(totalFiltered, totalPages) {
    const wrap = document.getElementById("posts-pagination-wrap");
    const controls = document.getElementById("posts-pagination-controls");
    if (!wrap || !controls) return;

    if (totalFiltered === 0) {
      wrap.hidden = true;
      controls.innerHTML = "";
      return;
    }

    wrap.hidden = false;
    const cur = postsState.page;
    const tokens = [];

    if (totalPages <= 7) {
      for (let p = 1; p <= totalPages; p++) tokens.push(p);
    } else {
      tokens.push(1);
      if (cur > 3) tokens.push("...");
      const winStart = Math.max(2, cur - 1);
      const winEnd = Math.min(totalPages - 1, cur + 1);
      for (let p = winStart; p <= winEnd; p++) tokens.push(p);
      if (cur < totalPages - 2) tokens.push("...");
      tokens.push(totalPages);
    }

    const prevBtn = `<button type="button" class="btn-secondary" data-posts-page="${cur - 1}" ${cur <= 1 ? "disabled" : ""} style="height:30px;padding:0 10px;font-size:12px;">&lsaquo; Prev</button>`;
    const pageBtns = tokens.map((t) => {
      if (t === "...") {
        return `<span style="padding:0 4px;font-size:12px;color:var(--muted-text);">&hellip;</span>`;
      }
      const cls = t === cur ? "btn-primary" : "btn-secondary";
      return `<button type="button" class="${cls}" data-posts-page="${t}" style="height:30px;min-width:30px;padding:0 8px;font-size:12px;">${t}</button>`;
    }).join("");
    const nextBtn = `<button type="button" class="btn-secondary" data-posts-page="${cur + 1}" ${cur >= totalPages ? "disabled" : ""} style="height:30px;padding:0 10px;font-size:12px;">Next &rsaquo;</button>`;

    controls.innerHTML = prevBtn + pageBtns + nextBtn;
    controls.querySelectorAll("[data-posts-page]").forEach((btn) => {
      btn.addEventListener("click", () => {
        const nextPage = Number(btn.getAttribute("data-posts-page"));
        if (!Number.isFinite(nextPage) || nextPage < 1 || nextPage > totalPages || nextPage === postsState.page) return;
        postsState.page = nextPage;
        renderPostsTable();
        document.getElementById("posts-table")?.scrollIntoView({ behavior: "smooth", block: "nearest" });
      });
    });
  }

  function initPostsPage() {
    const tbody = document.getElementById("posts-tbody");
    if (!tbody) return;

    createMultiselectFilter({
      state: postsState,
      getItems: () => posts,
      groups: [
        { title: "Platform", stateKey: "platforms", itemField: "platform", options: ALL_PLATFORMS },
        { title: "Status Post", stateKey: "statuses", itemField: "status", options: POST_STATUSES }
      ],
      onChange: () => {
        postsState.page = 1;
        renderPostsTable();
      }
    });

    const perPageSelect = document.getElementById("posts-per-page");
    if (perPageSelect) {
      perPageSelect.value = String(postsState.perPage);
      perPageSelect.addEventListener("change", () => {
        postsState.perPage = Math.max(1, Number(perPageSelect.value) || 20);
        postsState.page = 1;
        renderPostsTable();
      });
    }

    const searchInput = document.getElementById("search-posts");
    if (searchInput) {
      searchInput.addEventListener("input", () => {
        postsState.search = searchInput.value;
        postsState.page = 1;
        renderPostsTable();
      });
    }

    document.querySelectorAll("th.sortable[data-post-sort]").forEach((th) => {
      th.addEventListener("click", () => {
        const key = th.getAttribute("data-post-sort");
        if (postsState.sortKey === key) postsState.sortDir = postsState.sortDir === "asc" ? "desc" : "asc";
        else {
          postsState.sortKey = key;
          postsState.sortDir = key === "scheduled_ts" ? "desc" : "asc";
        }
        postsState.page = 1;
        renderPostsTable();
      });
    });

    document.addEventListener("click", (e) => {
      const menu = document.getElementById("row-action-menu");
      if (menu && menu.classList.contains("open") && !menu.contains(e.target)) {
        closeActionDropdown();
      }
    });
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") closeActionDropdown();
    });
    window.addEventListener("resize", closeActionDropdown);
    document.querySelector(".app-main")?.addEventListener("scroll", closeActionDropdown, { passive: true });

    const reload = async () => {
      const apiUrl = window.__TEBAR_POSTS_API__ || "/api/posts";
      showToast("Memuat ulang daftar post dari /v1/posts...");
      try {
        const res = await fetch(`${apiUrl}?refresh=1`, { headers: { Accept: "application/json" } });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        payload = await res.json();
        posts = Array.isArray(payload.posts) ? payload.posts : [];
        updatePostsCounts();
        renderPostsTable();
        const updatedEl = document.getElementById("posts-updated-label");
        if (updatedEl && payload.fetched_at) updatedEl.textContent = `Diperbarui ${payload.fetched_at}`;
        if (payload.error) showToast(`Gagal memuat API (${payload.error.code}): ${payload.error.message}`);
        else if (payload.source === "unconfigured") showToast("TEBAR_API_KEY belum diisi. Silakan klik Set API Key.");
        else showToast(`Berhasil memuat ${posts.length} post dari Tebar API`);
      } catch (err) {
        showToast(`Gagal menghubungi server Laravel: ${err.message}`);
      }
    };

    const syncDesktop = document.getElementById("btn-sync-posts");
    if (syncDesktop) syncDesktop.addEventListener("click", reload);
    const syncMobile = document.getElementById("btn-sync-posts-mobile");
    if (syncMobile) syncMobile.addEventListener("click", reload);

    // Edit / Duplicate modal handlers
    const modal = document.getElementById("post-action-modal");
    const closeBtn = document.getElementById("btn-close-post-modal");
    const cancelBtn = document.getElementById("btn-cancel-post-modal");
    const form = document.getElementById("post-action-form");
    const closeModal = () => modal && modal.classList.remove("open");

    if (closeBtn) closeBtn.addEventListener("click", closeModal);
    if (cancelBtn) cancelBtn.addEventListener("click", closeModal);
    if (modal) {
      modal.addEventListener("click", (e) => {
        if (e.target === modal) closeModal();
      });
    }

    if (form) {
      form.addEventListener("submit", async (e) => {
        e.preventDefault();
        const mode = document.getElementById("post-modal-mode").value;
        const postId = document.getElementById("post-modal-id").value;
        const content = document.getElementById("post-modal-content").value.trim();
        const scheduledAt = document.getElementById("post-modal-schedule").value;
        const sourcePost = posts.find((p) => p.id === postId);

        if (!sourcePost) return;

        swalLoading(
          mode === "edit" ? "Memperbarui Post..." : "Menduplikasi Post...",
          "Menghubungi Tebar API..."
        );

        try {
          let url = "";
          let method = "POST";
          let body = {};

          if (mode === "edit") {
            const targetPostId = sourcePost.post_id || postId;
            url = `${window.__TEBAR_POST_UPDATE_BASE__}/${encodeURIComponent(targetPostId)}`;
            method = "PATCH";
            body = { content, scheduled_at: scheduledAt || null };
          } else {
            url = window.__TEBAR_POST_DUPLICATE_URL__;
            method = "POST";
            body = {
              content,
              account_ids: sourcePost.account_ids || [],
              media_urls: sourcePost.media_urls || [],
              scheduled_at: scheduledAt || null
            };
          }

          const res = await fetch(url, {
            method,
            headers: {
              "Content-Type": "application/json",
              Accept: "application/json",
              "X-CSRF-TOKEN": csrfToken()
            },
            body: JSON.stringify(body)
          });

          const data = await res.json();
          if (!res.ok || !data.ok) {
            const msg = data?.error?.message || data?.message || `HTTP ${res.status}`;
            await swalAlert("error", "Gagal Memproses Post", msg);
            return;
          }

          closeModal();
          if (data.payload) {
            payload = data.payload;
            posts = Array.isArray(payload.posts) ? payload.posts : [];
            updatePostsCounts();
            renderPostsTable();
          }
          await swalAlert(
            "success",
            mode === "edit" ? "Post Diperbarui" : "Post Diduplikasi",
            mode === "edit" ? "Post berhasil diperbarui di Tebar." : "Post berhasil diduplikasi."
          );
        } catch (err) {
          await swalAlert("error", "Gagal Mengirim Request", err.message);
        }
      });
    }

    updatePostsCounts();
    renderPostsTable();

    // Bulk Edit Waktu Modal & Selection Handlers (/posts)
    const selectAllPostsEl = document.getElementById("posts-select-all");
    const selectAllEditableBtn = document.getElementById("btn-posts-select-all-editable");
    const clearSelectionBtn = document.getElementById("btn-posts-clear-selection");
    const bulkSchedTopBtn = document.getElementById("btn-posts-bulk-schedule-top");
    const bulkSchedBarBtn = document.getElementById("btn-posts-bulk-schedule");
    const bulkSchedModal = document.getElementById("posts-bulk-schedule-modal");
    const bulkSchedForm = document.getElementById("posts-bulk-schedule-form");
    const bulkSchedSub = document.getElementById("posts-bulk-sched-sub");
    const bulkSchedCloseBtn = document.getElementById("btn-close-bulk-sched");
    const bulkSchedCancelBtn = document.getElementById("btn-cancel-bulk-sched");
    const bulkSchedStartInput = document.getElementById("bulk-sched-start-at");
    const bulkSchedOrderSelect = document.getElementById("bulk-sched-order");
    const bulkSchedIntervalInput = document.getElementById("bulk-sched-interval-val");
    const bulkSchedMaxWrap = document.getElementById("bulk-sched-max-wrap");
    const bulkSchedMaxInput = document.getElementById("bulk-sched-interval-max");
    const bulkSchedMinLabel = document.getElementById("bulk-sched-min-label");
    const bulkSchedUnitSelect = document.getElementById("bulk-sched-interval-unit");
    const bulkSchedRandomChk = document.getElementById("bulk-sched-random");
    const bulkSchedShiftDir = document.getElementById("bulk-sched-shift-dir");
    const bulkSchedShiftVal = document.getElementById("bulk-sched-shift-val");
    const bulkSchedShiftUnit = document.getElementById("bulk-sched-shift-unit");
    const bulkSchedSameInput = document.getElementById("bulk-sched-same-at");
    const bulkSchedPreviewCount = document.getElementById("bulk-sched-preview-count");
    const bulkSchedPreviewList = document.getElementById("bulk-sched-preview-list");

    const closeBulkSchedModal = () => bulkSchedModal?.classList.remove("open");

    selectAllPostsEl?.addEventListener("change", () => {
      const editableVisible = getCurrentPagePosts().pageItems.filter((p) => p.can_edit);
      editableVisible.forEach((p) => {
        if (selectAllPostsEl.checked) selectedPostIds.add(p.id);
        else selectedPostIds.delete(p.id);
      });
      renderPostsTable();
    });

    selectAllEditableBtn?.addEventListener("click", () => {
      getFilteredSortedPosts().filter((p) => p.can_edit).forEach((p) => selectedPostIds.add(p.id));
      renderPostsTable();
    });

    clearSelectionBtn?.addEventListener("click", () => {
      selectedPostIds.clear();
      renderPostsTable();
    });

    function computeBulkSchedulePlan() {
      const mode = document.querySelector('input[name="bulk_sched_mode"]:checked')?.value || "interval";
      let items = getUniqueSelectedEditablePosts();
      if (mode === "interval" && bulkSchedOrderSelect?.value === "oldest") {
        items = [...items].sort((a, b) => (a.scheduled_ts || 0) - (b.scheduled_ts || 0));
      }

      const plan = [];
      if (items.length === 0) return plan;

      if (mode === "same") {
        const targetMs = parseWibInputMs(bulkSchedSameInput?.value || "") ?? (Date.now() + 3600 * 1000);
        const targetInput = formatWibInputFromMs(targetMs);
        const targetReadable = formatWibReadableFromMs(targetMs);
        items.forEach((p) => {
          plan.push({
            post: p,
            post_id: p.post_id || p.id,
            scheduled_at: targetInput,
            readable: targetReadable
          });
        });
        return plan;
      }

      if (mode === "shift") {
        const dir = Number(bulkSchedShiftDir?.value || 1) >= 0 ? 1 : -1;
        const val = Math.max(1, Number(bulkSchedShiftVal?.value || 60));
        const unit = bulkSchedShiftUnit?.value || "minutes";
        const deltaMs = dir * val * (unit === "days" ? 86400000 : (unit === "hours" ? 3600000 : 60000));
        const fallbackBase = Date.now() + 3600 * 1000;
        items.forEach((p) => {
          const curMs = parseWibInputMs(p.scheduled_at_input || "") ?? fallbackBase;
          const nextMs = Math.max(Date.now() + 60000, curMs + deltaMs);
          plan.push({
            post: p,
            post_id: p.post_id || p.id,
            scheduled_at: formatWibInputFromMs(nextMs),
            readable: formatWibReadableFromMs(nextMs)
          });
        });
        return plan;
      }

      // Interval mode
      const startMs = parseWibInputMs(bulkSchedStartInput?.value || "") ?? (Date.now() + 3600 * 1000);
      const minVal = Math.max(1, Number(bulkSchedIntervalInput?.value || 30));
      const useRandom = Boolean(bulkSchedRandomChk?.checked);
      const maxVal = useRandom ? Math.max(minVal, Number(bulkSchedMaxInput?.value || minVal)) : minVal;
      const mult = (bulkSchedUnitSelect?.value || "minutes") === "hours" ? 3600000 : 60000;

      let cursorMs = startMs;
      items.forEach((p, idx) => {
        if (idx > 0) {
          const stepUnits = useRandom
            ? (minVal + Math.floor(Math.random() * (maxVal - minVal + 1)))
            : minVal;
          cursorMs += stepUnits * mult;
        }
        plan.push({
          post: p,
          post_id: p.post_id || p.id,
          scheduled_at: formatWibInputFromMs(cursorMs),
          readable: formatWibReadableFromMs(cursorMs)
        });
      });

      return plan;
    }

    function syncBulkSchedModeUi() {
      const mode = document.querySelector('input[name="bulk_sched_mode"]:checked')?.value || "interval";
      const pInt = document.getElementById("bulk-sched-pane-interval");
      const pShift = document.getElementById("bulk-sched-pane-shift");
      const pSame = document.getElementById("bulk-sched-pane-same");
      if (pInt) pInt.hidden = mode !== "interval";
      if (pShift) pShift.hidden = mode !== "shift";
      if (pSame) pSame.hidden = mode !== "same";

      const isRandom = Boolean(bulkSchedRandomChk?.checked);
      if (bulkSchedMaxWrap) bulkSchedMaxWrap.hidden = !isRandom;
      if (bulkSchedMinLabel) bulkSchedMinLabel.textContent = isRandom ? "Minimal Interval" : "Jarak Interval";

      const plan = computeBulkSchedulePlan();
      if (bulkSchedPreviewCount) bulkSchedPreviewCount.textContent = String(plan.length);
      if (bulkSchedPreviewList) {
        if (plan.length === 0) {
          bulkSchedPreviewList.innerHTML = `<div style="color:var(--muted-text);">Belum ada post yang dipilih.</div>`;
        } else {
          const shown = plan.slice(0, 8);
          const extra = Math.max(0, plan.length - 8);
          bulkSchedPreviewList.innerHTML = shown.map((entry, idx) => `
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px 8px;border:1px solid var(--border);border-radius:8px;background:var(--surface);">
              <div style="min-width:0;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                <strong>#${idx + 1}</strong> ${escapeHtml(entry.post.display_name)} — ${escapeHtml((entry.post.content || "(Tanpa teks)").slice(0, 38))}
              </div>
              <div style="flex-shrink:0;text-align:right;">
                <span style="color:var(--muted-text);text-decoration:line-through;margin-right:4px;">${escapeHtml(entry.post.scheduled_at_formatted || "-")}</span>
                <span style="font-weight:600;color:#2563eb;">${escapeHtml(entry.readable)}</span>
              </div>
            </div>
          `).join("") + (extra > 0 ? `<div style="text-align:center;color:var(--muted-text);padding:4px;">+ ${extra} post lainnya...</div>` : "");
        }
      }
    }

    function openBulkScheduleModal() {
      if (!bulkSchedModal) return;
      if (selectedPostIds.size === 0) {
        const editable = getFilteredSortedPosts().filter((p) => p.can_edit);
        if (editable.length === 0) {
          swalAlert("warning", "Tidak Ada Post yang Bisa Diedit", "Semua post yang tampil sudah terbit atau tidak ada post terjadwal/draft.");
          return;
        }
        editable.forEach((p) => selectedPostIds.add(p.id));
        renderPostsTable();
      }

      const uniqueCount = getUniqueSelectedEditablePosts().length;
      if (bulkSchedSub) {
        bulkSchedSub.textContent = `${uniqueCount} post terjadwal/draft terpilih siap diperbarui jadwal waktunya.`;
      }
      const nextHourMs = Math.ceil((Date.now() + 30 * 60000) / 1800000) * 1800000;
      const defaultWib = formatWibInputFromMs(nextHourMs);
      if (bulkSchedStartInput && !bulkSchedStartInput.value) bulkSchedStartInput.value = defaultWib;
      if (bulkSchedSameInput && !bulkSchedSameInput.value) bulkSchedSameInput.value = defaultWib;

      syncBulkSchedModeUi();
      bulkSchedModal.classList.add("open");
    }

    bulkSchedTopBtn?.addEventListener("click", openBulkScheduleModal);
    bulkSchedBarBtn?.addEventListener("click", openBulkScheduleModal);
    bulkSchedCloseBtn?.addEventListener("click", closeBulkSchedModal);
    bulkSchedCancelBtn?.addEventListener("click", closeBulkSchedModal);
    bulkSchedModal?.addEventListener("click", (e) => {
      if (e.target === bulkSchedModal) closeBulkSchedModal();
    });

    document.querySelectorAll('input[name="bulk_sched_mode"]').forEach((r) => r.addEventListener("change", syncBulkSchedModeUi));
    [
      bulkSchedStartInput,
      bulkSchedOrderSelect,
      bulkSchedIntervalInput,
      bulkSchedMaxInput,
      bulkSchedUnitSelect,
      bulkSchedRandomChk,
      bulkSchedShiftDir,
      bulkSchedShiftVal,
      bulkSchedShiftUnit,
      bulkSchedSameInput
    ].forEach((el) => {
      el?.addEventListener("input", syncBulkSchedModeUi);
      el?.addEventListener("change", syncBulkSchedModeUi);
    });

    bulkSchedForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const plan = computeBulkSchedulePlan();
      if (plan.length === 0 || !window.__TEBAR_POST_BULK_SCHEDULE_URL__) return;

      closeBulkSchedModal();

      const abortController = typeof AbortController === "function" ? new AbortController() : null;
      let isCancelled = false;
      let updatedTotal = 0;
      let failedTotal = 0;
      let firstError = "";

      if (window.Swal) {
        Swal.fire({
          title: "Menyimpan Bulk Edit Waktu",
          html: `
            <div style="text-align:left;font-size:13px;">
              <div style="display:flex;justify-content:space-between;margin-bottom:6px;">
                <span id="swal-sched-stage" style="font-weight:600;">Mengirim pembaruan jadwal ke Tebar API...</span>
                <span id="swal-sched-pct" style="font-weight:700;color:#2563eb;">0%</span>
              </div>
              <div style="height:10px;border-radius:999px;background:rgba(148,163,184,.25);overflow:hidden;margin-bottom:8px;">
                <div id="swal-sched-bar" style="width:0%;height:100%;background:linear-gradient(90deg,#2563eb,#0ea5e9);transition:width .2s ease;"></div>
              </div>
              <div id="swal-sched-detail" style="font-size:12px;color:#64748b;">0 dari ${plan.length} post diperbarui...</div>
            </div>
          `,
          width: 440,
          allowOutsideClick: false,
          allowEscapeKey: false,
          showConfirmButton: false,
          showCancelButton: true,
          cancelButtonText: "Batalkan",
          buttonsStyling: false,
          customClass: {
            popup: "tebar-swal-popup",
            title: "tebar-swal-title",
            htmlContainer: "tebar-swal-html",
            actions: "tebar-swal-actions",
            cancelButton: "tebar-swal-cancel"
          }
        }).then((res) => {
          if (res?.dismiss === Swal.DismissReason.cancel) {
            isCancelled = true;
            abortController?.abort();
          }
        });
      }

      const chunks = [];
      for (let i = 0; i < plan.length; i += 10) {
        chunks.push(plan.slice(i, i + 10));
      }

      try {
        for (let c = 0; c < chunks.length; c++) {
          if (isCancelled || abortController?.signal?.aborted) break;
          const batch = chunks[c];
          const res = await fetch(window.__TEBAR_POST_BULK_SCHEDULE_URL__, {
            method: "POST",
            headers: {
              "Content-Type": "application/json",
              Accept: "application/json",
              "X-CSRF-TOKEN": csrfToken()
            },
            signal: abortController?.signal,
            body: JSON.stringify({
              items: batch.map((x) => ({
                post_id: x.post_id,
                scheduled_at: x.scheduled_at
              }))
            })
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok && (data.updated_count || 0) === 0) {
            failedTotal += batch.length;
            if (!firstError) firstError = data?.error?.message || data?.message || `HTTP ${res.status}`;
          } else {
            updatedTotal += Number(data.updated_count || 0);
            failedTotal += Number(data.failed_count || 0);
            if (!firstError && Array.isArray(data.errors) && data.errors[0]?.message) {
              firstError = data.errors[0].message;
            }
          }

          const processed = Math.min(plan.length, (c + 1) * 10);
          const pct = Math.round((processed / plan.length) * 100);
          const container = window.Swal ? Swal.getHtmlContainer() : null;
          if (container) {
            const pctEl = container.querySelector("#swal-sched-pct");
            const barEl = container.querySelector("#swal-sched-bar");
            const detailEl = container.querySelector("#swal-sched-detail");
            if (pctEl) pctEl.textContent = `${pct}%`;
            if (barEl) barEl.style.width = `${pct}%`;
            if (detailEl) detailEl.textContent = `${updatedTotal} berhasil dari ${processed}/${plan.length} post diproses...`;
          }
        }

        if (window.Swal && Swal.isVisible()) Swal.close();

        if (updatedTotal > 0) {
          selectedPostIds.clear();
          await reload();
        }

        if (isCancelled) {
          await swalAlert("info", "Bulk Edit Waktu Dibatalkan", `${updatedTotal} jadwal post sudah sempat diperbarui.`);
        } else if (failedTotal > 0 && updatedTotal === 0) {
          await swalAlert("error", "Bulk Edit Waktu Gagal", firstError || "Semua pembaruan jadwal gagal.");
        } else if (failedTotal > 0) {
          await swalAlert("warning", "Sebagian Jadwal Diperbarui", `${updatedTotal} post berhasil diubah waktunya, ${failedTotal} gagal (${firstError}).`);
        } else {
          await swalAlert("success", "Bulk Edit Waktu Selesai", `${updatedTotal} post berhasil diperbarui jadwal waktunya.`);
        }
      } catch (err) {
        if (window.Swal && Swal.isVisible()) Swal.close();
        if (isCancelled || err?.name === "AbortError") {
          if (updatedTotal > 0) await reload();
          await swalAlert("info", "Bulk Edit Waktu Dibatalkan", `${updatedTotal} jadwal post sudah sempat diperbarui.`);
        } else {
          await swalAlert("error", "Bulk Edit Waktu Gagal", err.message || "Gagal menghubungi server.");
        }
      }
    });

    initLocalDraftsModal({
      openBtnId: "btn-posts-local-drafts",
      modalId: "posts-local-drafts-modal",
      listId: "posts-local-drafts-list",
      closeBtnId: "btn-close-posts-drafts",
      cancelBtnId: "btn-cancel-posts-drafts",
      countElId: "posts-local-drafts-count",
      kind: ""
    });
  }

  function initLocalDraftsModal(cfg) {
    const openBtn = document.getElementById(cfg.openBtnId);
    const modal = document.getElementById(cfg.modalId);
    const listEl = document.getElementById(cfg.listId);
    const closeBtn = document.getElementById(cfg.closeBtnId);
    const cancelBtn = document.getElementById(cfg.cancelBtnId);
    const countEl = document.getElementById(cfg.countElId);
    if (!openBtn || !modal || !listEl) return { refreshCount: async () => {} };

    const draftsBase = window.__TEBAR_DRAFTS_API__ || "/api/drafts";
    const closeModal = () => modal.classList.remove("open");

    async function fetchList() {
      const url = cfg.kind ? `${draftsBase}?kind=${encodeURIComponent(cfg.kind)}` : draftsBase;
      const res = await fetch(url, { headers: { Accept: "application/json" } });
      const data = await res.json();
      return Array.isArray(data?.drafts) ? data.drafts : [];
    }

    async function refreshCount() {
      try {
        const items = await fetchList();
        if (countEl) countEl.textContent = String(items.length);
        return items;
      } catch {
        return [];
      }
    }

    async function renderList() {
      listEl.innerHTML = `<div style="font-size:12.5px;color:var(--muted-text);">Memuat daftar draft...</div>`;
      try {
        const items = await fetchList();
        if (countEl) countEl.textContent = String(items.length);
        if (items.length === 0) {
          listEl.innerHTML = `<div style="padding:20px;border:1px dashed var(--border);border-radius:10px;text-align:center;font-size:12.5px;color:var(--muted-text);">Belum ada draft lokal tersimpan di aplikasi.</div>`;
          return;
        }
        listEl.innerHTML = items.map((d) => {
          const badge = d.kind === "bulk" ? `Bulk · ${d.items_count} konten` : "Post Satuan";
          return `
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;background:#fff;">
              <div style="min-width:0;flex:1;">
                <div style="display:flex;align-items:center;gap:6px;margin-bottom:3px;">
                  <span class="badge-type" style="font-size:10.5px;padding:1px 7px;">${escapeHtml(badge)}</span>
                  <span style="font-size:11px;color:var(--muted-text);">${escapeHtml(d.updated_at_formatted || "")}</span>
                </div>
                <div style="font-size:13px;font-weight:600;color:var(--foreground);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(d.title)}</div>
              </div>
              <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                <button type="button" class="btn-primary" style="height:30px;padding:0 11px;font-size:12px;" data-load-draft="${d.id}" data-resume-url="${escapeHtml(d.resume_url || "")}">${cfg.onSelectDraft ? "Muat" : "Lanjutkan"}</button>
                <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;color:#b91c1c;" data-delete-draft="${d.id}">Hapus</button>
              </div>
            </div>`;
        }).join("");

        listEl.querySelectorAll("[data-load-draft]").forEach((btn) => {
          btn.addEventListener("click", async () => {
            const id = btn.getAttribute("data-load-draft");
            const resumeUrl = btn.getAttribute("data-resume-url");
            if (!cfg.onSelectDraft) {
              if (resumeUrl) window.location.href = resumeUrl;
              return;
            }
            btn.disabled = true;
            try {
              const res = await fetch(`${draftsBase}/${encodeURIComponent(id)}`, { headers: { Accept: "application/json" } });
              const data = await res.json();
              if (!res.ok || !data.ok || !data.draft) throw new Error(data?.message || "Gagal memuat draft.");
              cfg.onSelectDraft(data.draft);
              closeModal();
            } catch (err) {
              showToast(`Gagal memuat draft: ${err.message}`);
            } finally {
              btn.disabled = false;
            }
          });
        });

        listEl.querySelectorAll("[data-delete-draft]").forEach((btn) => {
          btn.addEventListener("click", async () => {
            const id = btn.getAttribute("data-delete-draft");
            const confirmed = await swalConfirm({
              title: "Hapus Draft Lokal?",
              text: "Draft yang dihapus tidak dapat dikembalikan.",
              icon: "warning",
              confirmButtonText: "Ya, Hapus",
              danger: true
            });
            if (!confirmed) return;

            btn.disabled = true;
            swalLoading("Menghapus Draft...", "Menghapus draft dari database...");
            try {
              const res = await fetch(`${draftsBase}/${encodeURIComponent(id)}`, {
                method: "DELETE",
                headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
              });
              if (!res.ok) throw new Error(`HTTP ${res.status}`);
              if (typeof Swal !== "undefined") Swal.close();
              showToast("Draft lokal dihapus.", "success");
              await renderList();
            } catch (err) {
              await swalAlert("error", "Gagal Menghapus Draft", err.message);
              btn.disabled = false;
            }
          });
        });
      } catch (err) {
        listEl.innerHTML = `<div style="font-size:12.5px;color:#b91c1c;">Gagal memuat daftar draft: ${escapeHtml(err.message)}</div>`;
      }
    }

    openBtn.addEventListener("click", () => {
      modal.classList.add("open");
      renderList();
    });
    if (closeBtn) closeBtn.addEventListener("click", closeModal);
    if (cancelBtn) cancelBtn.addEventListener("click", closeModal);
    modal.addEventListener("click", (e) => {
      if (e.target === modal) closeModal();
    });

    return { refreshCount };
  }

  /* ========================================================================
     Dedicated /posts/create Page — Per-Platform Rules & Targets Options
     ======================================================================== */
  const PLATFORM_RULES = {
    threads: {
      hint: "Maks 500 kar · Maks 20 media",
      maxChars: 500,
      maxMedia: 20
    },
    instagram: {
      hint: "Wajib 1–10 media · Maks 2.200 kar",
      maxChars: 2200,
      maxMedia: 10,
      requiresMedia: true
    },
    facebook: {
      hint: "Teks, link, foto, atau video",
      maxChars: 63206,
      maxMedia: 20
    },
    tiktok: {
      hint: "Wajib 1 video atau 1–35 foto",
      maxChars: 2200,
      maxMedia: 35,
      requiresMedia: true,
      noMixedMedia: true
    },
    youtube: {
      hint: "Wajib 1 video · Title & Made for Kids wajib",
      maxChars: 5000,
      maxMedia: 1,
      requiresVideo: true,
      noAngleBrackets: true
    },
    x: {
      hint: "Maks 280 kar · Maks 4 media",
      maxChars: 280,
      maxMedia: 4
    },
    linkedin: {
      hint: "Maks 3.000 kar",
      maxChars: 3000,
      maxMedia: 20
    },
    linkedin_page: {
      hint: "Maks 3.000 kar",
      maxChars: 3000,
      maxMedia: 20
    },
    telegram: {
      hint: "Maks 4.096 kar (1.024 dgn media)",
      maxChars: 4096,
      maxCharsWithMedia: 1024,
      maxMedia: 10
    },
    discord: {
      hint: "Maks 2.000 kar · Maks 10 media",
      maxChars: 2000,
      maxMedia: 10
    },
    pinterest: {
      hint: "Wajib 1 foto · Board wajib · Maks 800 kar",
      maxChars: 800,
      maxMedia: 1,
      requiresImage: true
    }
  };

  function initPostComposerPage() {
    const form = document.getElementById("post-composer-form");
    if (!form) return;

    const targetsStrip = document.getElementById("composer-targets-strip");
    const addAccountBtn = document.getElementById("btn-composer-add-account");
    const accountPopover = document.getElementById("composer-account-popover");
    const accountPopoverList = document.getElementById("composer-account-popover-list");
    const avatarHint = document.getElementById("composer-avatar-hint");
    const tabsListEl = document.getElementById("composer-tabs-list");
    const customToggleWrap = document.getElementById("composer-custom-toggle-wrap");
    const customSwitch = document.getElementById("composer-custom-switch");
    const contentEl = document.getElementById("composer-content");
    const charCountEl = document.getElementById("composer-char-count");
    const charRingEl = document.getElementById("composer-char-ring");
    const fileInput = document.getElementById("composer-file-input");
    const uploadStatus = document.getElementById("composer-upload-status");
    const mediaChipsEl = document.getElementById("composer-media-chips");
    const urlDrawerEl = document.getElementById("composer-url-drawer");
    const toggleUrlBtn = document.getElementById("btn-toggle-url-drawer");
    const closeUrlBtn = document.getElementById("btn-close-url-drawer");
    const mediaUrlsEl = document.getElementById("composer-media-urls");
    const toolbarPillsEl = document.getElementById("composer-toolbar-pills");
    const optionPopoverEl = document.getElementById("composer-option-popover");
    const tiktokLegalEl = document.getElementById("composer-tiktok-legal");
    const validationEl = document.getElementById("composer-validation-list");
    const previewStackEl = document.getElementById("composer-preview-stack");
    const footerSummaryEl = document.getElementById("composer-footer-summary");
    const scheduleBtn = document.getElementById("btn-schedule-popover");
    const schedulePopover = document.getElementById("composer-schedule-popover");
    const scheduleLabel = document.getElementById("composer-schedule-label");
    const scheduleWrap = document.getElementById("composer-schedule-wrap");
    const scheduleInput = document.getElementById("composer-schedule");
    const submitBtn = document.getElementById("btn-submit-composer");
    const submitLabel = document.getElementById("composer-submit-label");
    const errorBox = document.getElementById("composer-error");

    const availAccounts = Array.isArray(payload.accounts) ? payload.accounts : [];
    const selectedIds = new Set();
    const targetConfigs = {}; // keyed by account.id: { useCustomContent, customContent, options: {} }
    const pinterestBoardsCache = {};
    let uploadedMedia = []; // { id, name, kind: 'image'|'video', previewUrl }
    let masterContent = "";
    let activeTab = "all"; // 'all' or account.id
    let openPillKey = null;
    let publishMode = "now";

    // Pre-select requested account_id or active workspace accounts (up to 10) for immediate preview UX
    const queryAccountId = new URLSearchParams(window.location.search).get("account_id");
    if (queryAccountId && availAccounts.some((a) => a.id === queryAccountId)) {
      selectedIds.add(queryAccountId);
    } else {
      const preferred = availAccounts.filter((a) => !a.is_expired);
      (preferred.length > 0 ? preferred : availAccounts).slice(0, 10).forEach((a) => selectedIds.add(a.id));
    }

    function ensureTargetConfig(acc) {
      if (!targetConfigs[acc.id]) {
        const opts = {};
        if (acc.platform === "instagram") {
          opts.format = "feed";
          opts.share_to_feed = true;
        } else if (acc.platform === "tiktok") {
          opts.post_mode = "direct";
          opts.privacy_level = "PUBLIC_TO_EVERYONE";
          opts.allow_comment = true;
        } else if (acc.platform === "youtube") {
          opts.privacy = "public";
          opts.made_for_kids = "false";
          opts.notify_subscribers = true;
        } else if (acc.platform === "linkedin") {
          opts.visibility = "PUBLIC";
        } else if (acc.platform === "threads") {
          opts.reply_control = "everyone";
        }
        targetConfigs[acc.id] = {
          useCustomContent: false,
          customContent: "",
          options: opts
        };
      }
      return targetConfigs[acc.id];
    }

    function showError(msg) {
      if (!errorBox) return;
      if (!msg) {
        errorBox.textContent = "";
        errorBox.hidden = true;
      } else {
        errorBox.textContent = msg;
        errorBox.hidden = false;
      }
    }

    function getSelectedAccounts() {
      return availAccounts.filter((a) => selectedIds.has(a.id));
    }

    function getMediaStats() {
      const urls = (mediaUrlsEl?.value || "")
        .split(/\r?\n/)
        .map((u) => u.trim())
        .filter(Boolean);

      const items = [];
      let imageCount = 0;
      let videoCount = 0;
      uploadedMedia.forEach((m) => {
        if (m.kind === "video") videoCount++;
        else imageCount++;
        items.push({ kind: m.kind, src: m.previewUrl || "", name: m.name });
      });
      urls.forEach((u) => {
        const isVideo = /\.(mp4|mov|webm|mkv)(\?|$)/i.test(u);
        if (isVideo) videoCount++;
        else imageCount++;
        items.push({ kind: isVideo ? "video" : "image", src: u, name: u });
      });

      return {
        urls,
        mediaIds: uploadedMedia.map((m) => m.id),
        items,
        total: uploadedMedia.length + urls.length,
        imageCount,
        videoCount
      };
    }

    function getTargetEffectiveText(acc) {
      const cfg = ensureTargetConfig(acc);
      return cfg.useCustomContent ? cfg.customContent : masterContent;
    }

    function validateTarget(acc, cfg, stats) {
      const rule = PLATFORM_RULES[acc.platform] || { maxChars: 5000, maxMedia: 20 };
      const text = (cfg.useCustomContent ? cfg.customContent : masterContent).trim();
      const issues = [];

      const effectiveMaxChars = stats.total > 0 && rule.maxCharsWithMedia
        ? rule.maxCharsWithMedia
        : (rule.maxChars || 5000);

      if (text.length > effectiveMaxChars) {
        issues.push(`Teks melebihi ${effectiveMaxChars} kar (${text.length}/${effectiveMaxChars}).`);
      }

      if (rule.noAngleBrackets && /[<>]/.test(text)) {
        issues.push("Deskripsi YouTube tidak boleh mengandung < atau >.");
      }

      if (acc.platform === "whatsapp" && text.trim().length < 1 && stats.total < 1) {
        issues.push("WhatsApp butuh minimal 1 huruf atau media (foto/video).");
      }

      if (acc.platform === "instagram") {
        if (cfg.options.format === "story") {
          if (stats.total !== 1) issues.push("Instagram Story wajib tepat 1 media.");
          if (text.length > 0) issues.push("Instagram Story tidak menggunakan caption (nyalakan Konten sendiri & kosongkan).");
        } else if (stats.total < 1) {
          issues.push("Instagram butuh minimal 1 foto atau video.");
        }
      } else if (rule.requiresMedia && stats.total < 1) {
        issues.push(`${acc.platform_label} butuh minimal 1 media.`);
      }

      if (rule.requiresVideo && (stats.videoCount !== 1 || stats.imageCount > 0)) {
        issues.push("YouTube wajib tepat 1 video.");
      }

      if (rule.requiresImage && (stats.imageCount !== 1 || stats.videoCount > 0)) {
        issues.push("Pinterest wajib tepat 1 foto.");
      }

      if (rule.noMixedMedia && stats.imageCount > 0 && stats.videoCount > 0) {
        issues.push("TikTok tidak boleh campur foto & video.");
      }

      if (rule.noMixedMedia && stats.videoCount > 1) {
        issues.push("TikTok maksimal 1 video per post.");
      }

      if (rule.maxMedia && stats.total > rule.maxMedia) {
        issues.push(`${acc.platform_label} maksimal ${rule.maxMedia} media.`);
      }

      if (acc.platform === "youtube") {
        const ytTitle = (cfg.options.title || "").trim();
        if (!ytTitle) issues.push("YouTube wajib mengisi Judul video.");
        else if (ytTitle.length > 100 || /[<>]/.test(ytTitle)) issues.push("Judul YouTube maks 100 kar tanpa < atau >.");
      }

      if (acc.platform === "pinterest" && !(cfg.options.board_id || "").trim()) {
        issues.push("Pinterest wajib memilih Board.");
      }

      if ((acc.platform === "threads" && cfg.options.link_attachment && stats.total > 0)
        || (acc.platform === "facebook" && cfg.options.link && stats.total > 0)
        || ((acc.platform === "linkedin" || acc.platform === "linkedin_page") && cfg.options.link && stats.total > 0)) {
        issues.push("Opsi link card hanya untuk post tanpa media.");
      }

      return issues;
    }

    function maybeFetchPinterestBoards(acc) {
      if (acc.platform !== "pinterest" || pinterestBoardsCache[acc.id] || !window.__TEBAR_PINTEREST_BOARDS_BASE__) return;
      pinterestBoardsCache[acc.id] = [];
      fetch(`${window.__TEBAR_PINTEREST_BOARDS_BASE__}/${encodeURIComponent(acc.id)}/pinterest-boards`, {
        headers: { Accept: "application/json" }
      })
        .then((r) => r.json())
        .then((res) => {
          if (res.ok && Array.isArray(res.boards) && res.boards.length > 0) {
            pinterestBoardsCache[acc.id] = res.boards;
            if (activeTab === acc.id && openPillKey === "board") {
              renderOptionPopover();
            }
          }
        })
        .catch(() => {});
    }

    function updateCharRing() {
      const stats = getMediaStats();
      const selected = getSelectedAccounts();
      let currentLen = masterContent.length;
      let limit = 5000;

      if (activeTab !== "all") {
        const acc = selected.find((a) => a.id === activeTab);
        if (acc) {
          const cfg = ensureTargetConfig(acc);
          const rule = PLATFORM_RULES[acc.platform] || { maxChars: 5000 };
          limit = stats.total > 0 && rule.maxCharsWithMedia ? rule.maxCharsWithMedia : (rule.maxChars || 5000);
          currentLen = (cfg.useCustomContent ? cfg.customContent : masterContent).length;
        }
      } else if (selected.length > 0) {
        const limits = selected.map((acc) => {
          const rule = PLATFORM_RULES[acc.platform] || { maxChars: 5000 };
          return stats.total > 0 && rule.maxCharsWithMedia ? rule.maxCharsWithMedia : (rule.maxChars || 5000);
        });
        limit = Math.min(...limits);
      }

      if (charCountEl) {
        charCountEl.textContent = `${currentLen}/${limit}`;
        charCountEl.classList.toggle("over", currentLen > limit);
      }

      if (charRingEl) {
        const circumference = 47.12;
        const ratio = limit > 0 ? Math.min(currentLen / limit, 1) : 0;
        charRingEl.setAttribute("stroke-dashoffset", (circumference * (1 - ratio)).toFixed(2));
        charRingEl.setAttribute("stroke", currentLen > limit ? "#dc2626" : ratio > 0.85 ? "#d97706" : "#00795E");
      }
    }

    function syncTextareaForActiveTab() {
      if (!contentEl) return;
      if (activeTab === "all") {
        if (customToggleWrap) customToggleWrap.hidden = true;
        contentEl.readOnly = false;
        contentEl.classList.remove("is-inherited");
        contentEl.value = masterContent;
        contentEl.placeholder = "Tulis konten atau caption untuk semua akun...";
      } else {
        const acc = getSelectedAccounts().find((a) => a.id === activeTab);
        if (!acc) {
          activeTab = "all";
          syncTextareaForActiveTab();
          return;
        }
        const cfg = ensureTargetConfig(acc);
        if (customToggleWrap) customToggleWrap.hidden = false;
        if (customSwitch) customSwitch.checked = cfg.useCustomContent;

        if (!cfg.useCustomContent) {
          contentEl.readOnly = true;
          contentEl.classList.add("is-inherited");
          contentEl.value = masterContent;
          contentEl.placeholder = 'Mengikuti tab Semua. Nyalakan "Konten sendiri" untuk menulis khusus akun ini.';
        } else {
          contentEl.readOnly = false;
          contentEl.classList.remove("is-inherited");
          contentEl.value = cfg.customContent;
          contentEl.placeholder = acc.platform === "instagram" && cfg.options.format === "story"
            ? "Instagram Story tidak memakai caption..."
            : `Tulis konten khusus untuk ${acc.username} (${acc.platform_label})...`;
        }
      }
      updateCharRing();
    }

    function getPlatformPills(acc, cfg) {
      const p = acc.platform;
      const o = cfg.options;

      if (p === "instagram") {
        const collabCount = (o.collaborators_text || "").split(",").map((s) => s.trim()).filter(Boolean).length;
        const pills = [
          {
            key: "ig_format",
            label: o.format === "story" ? "Story" : "Post",
            active: o.format === "story" || Boolean(o.trial) || o.share_to_feed === false,
            caret: true
          }
        ];
        if (o.format !== "story") {
          pills.push({
            key: "ig_collab",
            label: collabCount > 0 ? `Collab (${collabCount})` : "Collab",
            active: collabCount > 0,
            caret: true
          });
          pills.push({
            key: "first_comment",
            label: "Komentar pertama",
            active: Boolean((o.first_comment || "").trim()),
            caret: true
          });
        }
        pills.push({
          key: "ig_ai",
          label: "Label AI",
          active: Boolean(o.is_ai_generated),
          caret: true
        });
        return pills;
      }

      if (p === "tiktok") {
        return [
          { key: "tt_mode", label: o.post_mode === "draft" ? "Draf TikTok" : "Langsung", active: o.post_mode === "draft" || o.privacy_level !== "PUBLIC_TO_EVERYONE", caret: true },
          { key: "tt_interact", label: "Interaksi", active: Boolean(o.allow_duet || o.allow_stitch || o.allow_comment === false), caret: true },
          { key: "first_comment", label: "Komentar pertama", active: Boolean((o.first_comment || "").trim() || (o.photo_title || "").trim()), caret: true },
          { key: "tt_ai", label: "Label AI", active: Boolean(o.is_aigc), caret: true }
        ];
      }

      if (p === "threads") {
        return [
          { key: "th_reply", label: "Balasan", active: o.reply_control && o.reply_control !== "everyone", caret: true },
          { key: "th_meta", label: "Topik & Link", active: Boolean((o.topic_tag || "").trim() || (o.link_attachment || "").trim()), caret: true },
          { key: "th_ai", label: "Label AI", active: Boolean(o.is_made_with_ai), caret: true }
        ];
      }

      if (p === "facebook") {
        return [
          { key: "fb_mode", label: o.video_as === "reel" ? "Reel" : "Mode & Link", active: Boolean(o.video_as || (o.link || "").trim()), caret: true },
          { key: "first_comment", label: "Komentar pertama", active: Boolean((o.first_comment || "").trim()), caret: true },
          { key: "ig_ai", label: "Label AI", active: Boolean(o.is_ai_generated), caret: true }
        ];
      }

      if (p === "youtube") {
        return [
          { key: "yt_meta", label: (o.title || "").trim() ? "Judul & Anak" : "Judul Video *", active: Boolean((o.title || "").trim()), needsInput: !(o.title || "").trim(), caret: true },
          { key: "yt_vis", label: o.privacy ? `Privasi: ${o.privacy}` : "Privasi & Tags", active: Boolean((o.tags_text || "").trim() || o.contains_synthetic_media), caret: true }
        ];
      }

      if (p === "linkedin" || p === "linkedin_page") {
        return [
          { key: "li_vis", label: "Visibilitas & Link", active: Boolean((o.link || "").trim() || o.visibility === "CONNECTIONS"), caret: true },
          { key: "li_doc", label: "Carousel PDF", active: Boolean((o.document_title || "").trim()), caret: true }
        ];
      }

      if (p === "pinterest") {
        return [
          { key: "board", label: (o.board_id || "").trim() ? "Board ✓" : "Pilih Board *", active: Boolean((o.board_id || "").trim()), needsInput: !(o.board_id || "").trim(), caret: true },
          { key: "pin_meta", label: "Judul & Link", active: Boolean((o.title || "").trim() || (o.link || "").trim()), caret: true }
        ];
      }

      if (p === "x") {
        return [
          { key: "x_ai", label: "Made with AI", active: Boolean(o.made_with_ai), caret: true }
        ];
      }

      if (p === "telegram" || p === "discord") {
        return [
          { key: "msg_opts", label: "Opsi Kirim", active: Boolean(o.silent || o.protect_content || o.no_link_preview), caret: true }
        ];
      }

      return [];
    }

    function renderOptionPopover() {
      if (!optionPopoverEl) return;
      if (!openPillKey || activeTab === "all") {
        optionPopoverEl.hidden = true;
        optionPopoverEl.innerHTML = "";
        return;
      }

      const acc = getSelectedAccounts().find((a) => a.id === activeTab);
      if (!acc) {
        optionPopoverEl.hidden = true;
        return;
      }
      const cfg = ensureTargetConfig(acc);
      const o = cfg.options;
      let title = "Opsi Platform";
      let bodyHtml = "";

      if (openPillKey === "ig_format") {
        title = "Format Instagram";
        bodyHtml = `
          <div class="field-group">
            <label>Format Post</label>
            <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="format">
              <option value="feed" ${o.format !== "story" ? "selected" : ""}>Feed / Reels / Carousel</option>
              <option value="story" ${o.format === "story" ? "selected" : ""}>Story (1 media, tanpa caption)</option>
            </select>
          </div>
          <div class="field-group">
            <label>Trial Reel (khusus 1 video)</label>
            <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="trial">
              <option value="" ${!o.trial ? "selected" : ""}>Nonaktif (Reguler)</option>
              <option value="manual" ${o.trial === "manual" ? "selected" : ""}>Manual</option>
              <option value="auto" ${o.trial === "auto" ? "selected" : ""}>Auto</option>
            </select>
          </div>
          <label class="option-check-row">
            <input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="share_to_feed" ${o.share_to_feed !== false ? "checked" : ""} />
            <span>Tampilkan Reel di Feed (share_to_feed)</span>
          </label>`;
      } else if (openPillKey === "ig_collab") {
        title = "Kolaborator Instagram (maks 3)";
        bodyHtml = `
          <div class="field-group">
            <label>Username (pisahkan dengan koma)</label>
            <input type="text" class="field-control" value="${escapeHtml(o.collaborators_text || "")}" placeholder="contoh: akun1, akun2" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="collaborators_text" />
          </div>`;
      } else if (openPillKey === "first_comment") {
        title = "Komentar Pertama";
        const maxLen = acc.platform === "tiktok" ? 150 : acc.platform === "facebook" ? 8000 : 2200;
        bodyHtml = `
          <div class="field-group">
            <label>Isi Komentar Pertama (maks ${maxLen} kar)</label>
            <textarea class="field-control" style="height:74px;padding:8px 10px;resize:vertical;" maxlength="${maxLen}" placeholder="Contoh: Cek link lengkap di bio..." data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="first_comment">${escapeHtml(o.first_comment || "")}</textarea>
          </div>`;
      } else if (openPillKey === "ig_ai" || openPillKey === "tt_ai" || openPillKey === "th_ai" || openPillKey === "x_ai") {
        const keyMap = { ig_ai: "is_ai_generated", tt_ai: "is_aigc", th_ai: "is_made_with_ai", x_ai: "made_with_ai" };
        const keyName = keyMap[openPillKey];
        title = "Label Konten AI";
        bodyHtml = `
          <label class="option-check-row">
            <input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="${keyName}" ${o[keyName] ? "checked" : ""} />
            <span>Tandai konten ini sebagai dibuat dengan AI (${keyName})</span>
          </label>`;
      } else if (openPillKey === "tt_mode") {
        title = "Mode & Privasi TikTok";
        bodyHtml = `
          <div class="field-group">
            <label>Mode Posting</label>
            <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="post_mode">
              <option value="direct" ${o.post_mode !== "draft" ? "selected" : ""}>Langsung Terbit (direct)</option>
              <option value="draft" ${o.post_mode === "draft" ? "selected" : ""}>Kirim ke Draf (draft)</option>
            </select>
          </div>
          <div class="field-group">
            <label>Privasi</label>
            <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="privacy_level">
              <option value="PUBLIC_TO_EVERYONE" ${o.privacy_level === "PUBLIC_TO_EVERYONE" ? "selected" : ""}>Publik</option>
              <option value="MUTUAL_FOLLOW_FRIENDS" ${o.privacy_level === "MUTUAL_FOLLOW_FRIENDS" ? "selected" : ""}>Teman</option>
              <option value="FOLLOWER_OF_CREATOR" ${o.privacy_level === "FOLLOWER_OF_CREATOR" ? "selected" : ""}>Pengikut</option>
              <option value="SELF_ONLY" ${o.privacy_level === "SELF_ONLY" ? "selected" : ""}>Privat</option>
            </select>
          </div>
          <div class="field-group">
            <label>Judul Foto (khusus carousel foto, maks 90 kar)</label>
            <input type="text" class="field-control" maxlength="90" value="${escapeHtml(o.photo_title || "")}" placeholder="Opsional..." data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="photo_title" />
          </div>`;
      } else if (openPillKey === "tt_interact") {
        title = "Interaksi TikTok";
        bodyHtml = `
          <label class="option-check-row"><input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="allow_comment" ${o.allow_comment !== false ? "checked" : ""} /><span>Izinkan Komentar</span></label>
          <label class="option-check-row"><input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="allow_duet" ${o.allow_duet ? "checked" : ""} /><span>Izinkan Duet (khusus video)</span></label>
          <label class="option-check-row"><input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="allow_stitch" ${o.allow_stitch ? "checked" : ""} /><span>Izinkan Stitch (khusus video)</span></label>`;
      } else if (openPillKey === "th_reply") {
        title = "Kontrol Balasan Threads";
        bodyHtml = `
          <div class="field-group">
            <label>Siapa yang bisa membalas</label>
            <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="reply_control">
              <option value="everyone" ${o.reply_control === "everyone" ? "selected" : ""}>Semua orang (everyone)</option>
              <option value="accounts_you_follow" ${o.reply_control === "accounts_you_follow" ? "selected" : ""}>Akun yang diikuti</option>
              <option value="mentioned_only" ${o.reply_control === "mentioned_only" ? "selected" : ""}>Hanya yang disebut</option>
              <option value="followers_only" ${o.reply_control === "followers_only" ? "selected" : ""}>Hanya pengikut</option>
            </select>
          </div>`;
      } else if (openPillKey === "th_meta") {
        title = "Topik & Link Threads";
        bodyHtml = `
          <div class="field-group">
            <label>Topic Tag (1–50 kar)</label>
            <input type="text" class="field-control" maxlength="50" value="${escapeHtml(o.topic_tag || "")}" placeholder="Contoh: Kopi Nusantara" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="topic_tag" />
          </div>
          <div class="field-group">
            <label>Link Attachment (khusus tanpa media)</label>
            <input type="url" class="field-control" value="${escapeHtml(o.link_attachment || "")}" placeholder="https://..." data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="link_attachment" />
          </div>`;
      } else if (openPillKey === "fb_mode") {
        title = "Mode Video & Link Facebook";
        bodyHtml = `
          <div class="field-group">
            <label>Mode Video</label>
            <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="video_as">
              <option value="" ${!o.video_as ? "selected" : ""}>Bawaan</option>
              <option value="video" ${o.video_as === "video" ? "selected" : ""}>Video Biasa</option>
              <option value="reel" ${o.video_as === "reel" ? "selected" : ""}>Facebook Reel</option>
            </select>
          </div>
          <div class="field-group">
            <label>Link Preview (khusus tanpa media)</label>
            <input type="url" class="field-control" value="${escapeHtml(o.link || "")}" placeholder="https://..." data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="link" />
          </div>`;
      } else if (openPillKey === "yt_meta") {
        title = "Judul & Audiens YouTube";
        bodyHtml = `
          <div class="field-group">
            <label>Judul Video (wajib, maks 100 kar) *</label>
            <input type="text" class="field-control" maxlength="100" value="${escapeHtml(o.title || "")}" placeholder="Judul video YouTube" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="title" />
          </div>
          <div class="field-group">
            <label>Dibuat untuk Anak? *</label>
            <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="made_for_kids">
              <option value="false" ${o.made_for_kids !== "true" ? "selected" : ""}>Tidak (false)</option>
              <option value="true" ${o.made_for_kids === "true" ? "selected" : ""}>Ya, untuk anak-anak (true)</option>
            </select>
          </div>`;
      } else if (openPillKey === "yt_vis") {
        title = "Privasi & Tags YouTube";
        bodyHtml = `
          <div class="field-group">
            <label>Privasi Video</label>
            <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="privacy">
              <option value="public" ${o.privacy === "public" ? "selected" : ""}>Public</option>
              <option value="unlisted" ${o.privacy === "unlisted" ? "selected" : ""}>Unlisted</option>
              <option value="private" ${o.privacy === "private" ? "selected" : ""}>Private</option>
            </select>
          </div>
          <div class="field-group">
            <label>Tags (pisah koma)</label>
            <input type="text" class="field-control" value="${escapeHtml(o.tags_text || "")}" placeholder="kopi, vlog, promo" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="tags_text" />
          </div>
          <label class="option-check-row"><input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="notify_subscribers" ${o.notify_subscribers !== false ? "checked" : ""} /><span>Beri tahu subscriber</span></label>
          <label class="option-check-row"><input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="contains_synthetic_media" ${o.contains_synthetic_media ? "checked" : ""} /><span>Mengandung media AI / sintetis</span></label>`;
      } else if (openPillKey === "li_vis") {
        title = "Visibilitas & Link LinkedIn";
        bodyHtml = `
          ${acc.platform === "linkedin" ? `
          <div class="field-group">
            <label>Visibilitas</label>
            <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="visibility">
              <option value="PUBLIC" ${o.visibility !== "CONNECTIONS" ? "selected" : ""}>Semua orang (PUBLIC)</option>
              <option value="CONNECTIONS" ${o.visibility === "CONNECTIONS" ? "selected" : ""}>Koneksi saja (CONNECTIONS)</option>
            </select>
          </div>` : ""}
          <div class="field-group">
            <label>Link Artikel (khusus tanpa media)</label>
            <input type="url" class="field-control" value="${escapeHtml(o.link || "")}" placeholder="https://..." data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="link" />
          </div>`;
      } else if (openPillKey === "li_doc") {
        title = "Carousel PDF LinkedIn";
        bodyHtml = `
          <div class="field-group">
            <label>Judul Dokumen PDF (khusus foto)</label>
            <input type="text" class="field-control" maxlength="200" value="${escapeHtml(o.document_title || "")}" placeholder="Opsional: gabungkan foto jadi PDF" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="document_title" />
          </div>`;
      } else if (openPillKey === "board") {
        title = "Board Pinterest (wajib)";
        const boards = pinterestBoardsCache[acc.id] || [];
        const boardField = boards.length > 0
          ? `<select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="board_id">
               <option value="">-- Pilih Board --</option>
               ${boards.map((b) => `<option value="${escapeHtml(b.id)}" ${o.board_id === b.id ? "selected" : ""}>${escapeHtml(b.name)}</option>`).join("")}
             </select>`
          : `<input type="text" class="field-control" value="${escapeHtml(o.board_id || "")}" placeholder="ID atau nama board Pinterest" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="board_id" />`;
        bodyHtml = `<div class="field-group"><label>Pilih Board *</label>${boardField}</div>`;
      } else if (openPillKey === "pin_meta") {
        title = "Detail Pin Pinterest";
        bodyHtml = `
          <div class="field-group">
            <label>Judul Pin (maks 100 kar)</label>
            <input type="text" class="field-control" maxlength="100" value="${escapeHtml(o.title || "")}" placeholder="Judul Pin..." data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="title" />
          </div>
          <div class="field-group">
            <label>Link Tujuan</label>
            <input type="url" class="field-control" value="${escapeHtml(o.link || "")}" placeholder="https://..." data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="link" />
          </div>`;
      } else if (openPillKey === "msg_opts") {
        title = `Opsi Kirim ${acc.platform_label}`;
        bodyHtml = `
          <label class="option-check-row"><input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="silent" ${o.silent ? "checked" : ""} /><span>Kirim Senyap (silent)</span></label>
          ${acc.platform === "telegram" ? `<label class="option-check-row"><input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="protect_content" ${o.protect_content ? "checked" : ""} /><span>Lindungi Konten (protect_content)</span></label>` : ""}
          <label class="option-check-row"><input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="no_link_preview" ${o.no_link_preview ? "checked" : ""} /><span>Tanpa Preview Link (no_link_preview)</span></label>`;
      }

      optionPopoverEl.innerHTML = `
        <div class="composer-option-popover-head">
          <span>${escapeHtml(title)}</span>
          <button type="button" class="filter-clear-link" id="btn-close-opt-popover">Selesai</button>
        </div>
        <div class="composer-option-popover-body">${bodyHtml}</div>`;
      optionPopoverEl.hidden = false;

      document.getElementById("btn-close-opt-popover")?.addEventListener("click", () => {
        openPillKey = null;
        renderToolbarPills();
        renderOptionPopover();
      });

      optionPopoverEl.querySelectorAll("[data-opt-acc]").forEach((el) => {
        const handler = () => {
          const id = el.getAttribute("data-opt-acc");
          const key = el.getAttribute("data-opt-key");
          if (!targetConfigs[id]) return;
          targetConfigs[id].options[key] = el.type === "checkbox" ? el.checked : el.value;
          if (key === "format") {
            syncTextareaForActiveTab();
            renderOptionPopover();
          }
          renderToolbarPills();
          renderValidationAndNotices();
          renderLivePreviews();
        };
        el.addEventListener("input", handler);
        el.addEventListener("change", handler);
      });
    }

    function renderToolbarPills() {
      if (!toolbarPillsEl) return;
      const selected = getSelectedAccounts();

      if (selected.length === 0) {
        toolbarPillsEl.innerHTML = `<span style="font-size:11.5px;color:var(--muted-text);">Pilih akun di atas untuk mengatur opsi platform</span>`;
        return;
      }

      if (activeTab === "all") {
        toolbarPillsEl.innerHTML = selected
          .map((acc) => {
            const cfg = ensureTargetConfig(acc);
            const issues = validateTarget(acc, cfg, getMediaStats());
            const needsAction = (acc.platform === "youtube" && !(cfg.options.title || "").trim())
              || (acc.platform === "pinterest" && !(cfg.options.board_id || "").trim());
            return `<button type="button" class="composer-pill-btn ${needsAction ? "needs-input" : ""}" data-jump-tab="${escapeHtml(acc.id)}">
              <span class="composer-tab-icon ${escapeHtml(acc.platform_css)}">${platformIcon(acc.platform)}</span>
              <span>Opsi ${escapeHtml(acc.platform_label)}${issues.length > 0 ? " !" : ""}</span>
            </button>`;
          })
          .join("");

        toolbarPillsEl.querySelectorAll("[data-jump-tab]").forEach((btn) => {
          btn.addEventListener("click", () => {
            activeTab = btn.getAttribute("data-jump-tab") || "all";
            openPillKey = null;
            syncTextareaForActiveTab();
            renderTabsBar();
            renderToolbarPills();
            renderOptionPopover();
          });
        });
        return;
      }

      const acc = selected.find((a) => a.id === activeTab);
      if (!acc) return;
      const cfg = ensureTargetConfig(acc);
      if (acc.platform === "pinterest") maybeFetchPinterestBoards(acc);

      const pills = getPlatformPills(acc, cfg);
      toolbarPillsEl.innerHTML = pills
        .map((pill) => `
          <button type="button" class="composer-pill-btn ${pill.active ? "active" : ""} ${pill.needsInput ? "needs-input" : ""} ${openPillKey === pill.key ? "is-open" : ""}" data-pill-key="${escapeHtml(pill.key)}">
            <span>${escapeHtml(pill.label)}</span>
            ${pill.caret ? `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>` : ""}
          </button>`)
        .join("");

      toolbarPillsEl.querySelectorAll("[data-pill-key]").forEach((btn) => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          const key = btn.getAttribute("data-pill-key");
          openPillKey = openPillKey === key ? null : key;
          renderToolbarPills();
          renderOptionPopover();
        });
      });
    }

    function renderTabsBar() {
      if (!tabsListEl) return;
      const selected = getSelectedAccounts();
      const stats = getMediaStats();

      let html = `<button type="button" class="composer-tab-btn ${activeTab === "all" ? "active" : ""}" data-tab-target="all">Semua</button>`;
      html += selected
        .map((acc) => {
          const cfg = ensureTargetConfig(acc);
          const issues = validateTarget(acc, cfg, stats);
          const shortName = (acc.username || acc.display_name || acc.platform_label).replace(/^@/, "");
          const display = shortName.length > 16 ? `${shortName.slice(0, 14)}..` : shortName;
          return `<button type="button" class="composer-tab-btn ${activeTab === acc.id ? "active" : ""}" data-tab-target="${escapeHtml(acc.id)}" title="${escapeHtml(acc.username)} • ${escapeHtml(acc.platform_label)}">
            <span class="composer-tab-icon ${escapeHtml(acc.platform_css)}">${platformIcon(acc.platform)}</span>
            <span>${escapeHtml(display)}</span>
            ${issues.length > 0 ? `<span class="composer-tab-dot" title="${escapeHtml(issues[0])}"></span>` : ""}
          </button>`;
        })
        .join("");

      tabsListEl.innerHTML = html;

      tabsListEl.querySelectorAll("[data-tab-target]").forEach((btn) => {
        btn.addEventListener("click", () => {
          activeTab = btn.getAttribute("data-tab-target") || "all";
          openPillKey = null;
          syncTextareaForActiveTab();
          renderTabsBar();
          renderToolbarPills();
          renderOptionPopover();
        });
      });
    }

    function renderValidationAndNotices() {
      const selected = getSelectedAccounts();
      const hasTikTok = selected.some((a) => a.platform === "tiktok");
      if (tiktokLegalEl) tiktokLegalEl.hidden = !hasTikTok;

      const stats = getMediaStats();
      let okCount = 0;
      const errorChips = [];

      selected.forEach((acc) => {
        const cfg = ensureTargetConfig(acc);
        const issues = validateTarget(acc, cfg, stats);
        if (issues.length === 0) okCount++;
        else errorChips.push({ acc, msg: issues[0] });
      });

      if (validationEl) {
        if (selected.length === 0) {
          validationEl.innerHTML = "";
        } else {
          validationEl.innerHTML = errorChips
            .map(({ acc, msg }) => `<button type="button" class="composer-val-chip" data-focus-acc="${escapeHtml(acc.id)}">
              <span>&#9888;</span>
              <span><strong>${escapeHtml(acc.platform_label)}:</strong> ${escapeHtml(msg)}</span>
            </button>`)
            .join("");

          validationEl.querySelectorAll("[data-focus-acc]").forEach((btn) => {
            btn.addEventListener("click", () => {
              activeTab = btn.getAttribute("data-focus-acc") || "all";
              openPillKey = null;
              syncTextareaForActiveTab();
              renderTabsBar();
              renderToolbarPills();
              renderOptionPopover();
            });
          });
        }
      }

      if (footerSummaryEl) {
        if (selected.length === 0) {
          footerSummaryEl.textContent = "Pilih minimal 1 akun tujuan";
        } else if (errorChips.length === 0) {
          footerSummaryEl.textContent = `${selected.length} akun dipilih · Siap diterbitkan`;
        } else {
          footerSummaryEl.textContent = `${selected.length} akun dipilih · ${okCount} memenuhi aturan, ${errorChips.length} perlu dicek`;
        }
      }
    }

    function renderLivePreviews() {
      if (!previewStackEl) return;
      const selected = getSelectedAccounts();
      if (selected.length === 0) {
        previewStackEl.innerHTML = `<div class="composer-preview-empty">Pilih minimal 1 akun tujuan di sebelah kiri untuk melihat pratinjau langsung per platform.</div>`;
        return;
      }

      const stats = getMediaStats();
      const firstMedia = stats.items[0] || null;
      const mediaPreviewHtml = (fallbackText) => {
        if (!firstMedia) return `<div class="preview-ig-placeholder">${escapeHtml(fallbackText)}</div>`;
        if (firstMedia.kind === "video") {
          return firstMedia.src
            ? `<video src="${escapeHtml(firstMedia.src)}" muted playsinline controls></video>`
            : `<div class="preview-ig-placeholder">Video terlampir: ${escapeHtml(firstMedia.name)}</div>`;
        }
        return firstMedia.src
          ? `<img src="${escapeHtml(firstMedia.src)}" alt="Preview" onerror="this.style.display='none';" />`
          : `<div class="preview-ig-placeholder">Foto terlampir: ${escapeHtml(firstMedia.name)}</div>`;
      };

      previewStackEl.innerHTML = selected
        .map((acc) => {
          const cfg = ensureTargetConfig(acc);
          const rawText = getTargetEffectiveText(acc).trim();
          const uname = (acc.username || acc.display_name || "").replace(/^@/, "");
          const safeAvatar = `<img class="preview-card-avatar" src="${escapeHtml(acc.avatar_url)}" alt="${escapeHtml(acc.display_name)}" onerror="this.onerror=null;this.src='${escapeHtml(acc.fallback_avatar)}';" />`;

          if (acc.platform === "instagram") {
            const isStory = cfg.options.format === "story";
            const metaTags = [];
            if (isStory) metaTags.push("Format: Story");
            if (cfg.options.collaborators_text) metaTags.push(`Collab: ${cfg.options.collaborators_text}`);
            if (cfg.options.first_comment) metaTags.push("Ada komentar pertama");
            if (cfg.options.is_ai_generated) metaTags.push("Label AI");

            return `
              <div class="preview-platform-block">
                <div class="preview-platform-label">
                  <span class="composer-tab-icon ${escapeHtml(acc.platform_css)}">${platformIcon(acc.platform)}</span>
                  <span>Instagram</span>
                </div>
                <div class="preview-card">
                  <div class="preview-card-header">
                    <div class="preview-card-user">
                      ${safeAvatar}
                      <span class="preview-card-username">${escapeHtml(uname)}</span>
                    </div>
                    <span style="color:var(--muted-text);font-size:13px;">•••</span>
                  </div>
                  <div class="preview-ig-media ${isStory ? "is-story" : ""}">
                    ${mediaPreviewHtml("Instagram butuh foto atau video")}
                  </div>
                  <div class="preview-ig-actions">
                    <div class="preview-ig-actions-left">
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                    </div>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                  </div>
                  ${isStory ? "" : `
                  <div class="preview-card-caption">
                    <strong>${escapeHtml(uname)}</strong>
                    ${rawText ? escapeHtml(rawText) : `<span class="muted-ph">Tulis caption...</span>`}
                  </div>`}
                  ${metaTags.length > 0 ? `<div class="preview-meta-tags">${metaTags.map((t) => `<span class="preview-meta-tag">${escapeHtml(t)}</span>`).join("")}</div>` : ""}
                </div>
              </div>`;
          }

          const titleLine = acc.platform === "youtube" && cfg.options.title
            ? `<div style="font-size:12.5px;font-weight:700;color:var(--foreground);margin-bottom:3px;">${escapeHtml(cfg.options.title)}</div>`
            : "";

          const feedFallback = acc.platform === "tiktok"
            ? (rawText ? escapeHtml(rawText) : `<span class="muted-ph">Mulai menulis...</span>`)
            : (rawText ? escapeHtml(rawText) : `<span class="muted-ph">Mulai menulis...</span>`);

          return `
            <div class="preview-platform-block">
              <div class="preview-platform-label">
                <span class="composer-tab-icon ${escapeHtml(acc.platform_css)}">${platformIcon(acc.platform)}</span>
                <span>${escapeHtml(acc.platform_label)}</span>
              </div>
              <div class="preview-card">
                <div class="preview-card-header" style="padding-bottom:4px;">
                  <div class="preview-card-user">
                    ${safeAvatar}
                    <span class="preview-card-username">${escapeHtml(uname)}<span class="preview-card-sub">sekarang</span></span>
                  </div>
                  <span style="color:var(--muted-text);font-size:13px;">•••</span>
                </div>
                <div class="preview-feed-body">
                  ${titleLine}
                  <div style="font-size:12.5px;line-height:1.45;color:var(--foreground);word-break:break-word;">${feedFallback}</div>
                  ${firstMedia ? `<div class="preview-feed-media">${mediaPreviewHtml("")}</div>` : ""}
                  <div class="preview-mini-actions">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/></svg>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                  </div>
                </div>
              </div>
            </div>`;
        })
        .join("");
    }

    function renderTargets() {
      if (targetsStrip) {
        if (availAccounts.length === 0) {
          targetsStrip.innerHTML = `<span style="font-size:12px;color:var(--muted-text);">Belum ada akun tertaut di workspace ini. <a href="/akun/" style="color:var(--primary);font-weight:600;">Hubungkan akun</a></span>`;
        } else {
          targetsStrip.innerHTML = availAccounts
            .map((acc) => {
              const isSelected = selectedIds.has(acc.id);
              return `
                <button type="button" class="composer-avatar-pill ${isSelected ? "selected" : ""}" data-toggle-avatar="${escapeHtml(acc.id)}" title="${escapeHtml(acc.display_name)} (${escapeHtml(acc.username)}) • ${escapeHtml(acc.platform_label)}">
                  <div class="akun-avatar-wrap">
                    <div class="akun-avatar">
                      <img src="${escapeHtml(acc.avatar_url)}" alt="${escapeHtml(acc.display_name)}" onerror="this.onerror=null;this.src='${escapeHtml(acc.fallback_avatar)}';" />
                    </div>
                    <span class="avatar-platform-badge ${escapeHtml(acc.platform_css)}">${platformIcon(acc.platform)}</span>
                  </div>
                </button>`;
            })
            .join("");

          targetsStrip.querySelectorAll("[data-toggle-avatar]").forEach((btn) => {
            btn.addEventListener("click", () => {
              const id = btn.getAttribute("data-toggle-avatar");
              if (!id) return;
              if (selectedIds.has(id)) {
                selectedIds.delete(id);
                if (activeTab === id) {
                  activeTab = "all";
                  openPillKey = null;
                }
              } else {
                if (selectedIds.size >= 10) {
                  showToast("Maksimal 10 akun tujuan per post.");
                  return;
                }
                selectedIds.add(id);
              }
              renderAll();
            });
          });
        }
      }

      if (avatarHint) {
        avatarHint.textContent = availAccounts.length > 0 && selectedIds.size === 0 ? "Klik avatar untuk pilih akun" : "";
      }

      if (accountPopoverList) {
        accountPopoverList.innerHTML = availAccounts.length === 0
          ? `<div style="padding:10px;font-size:12px;color:var(--muted-text);">Belum ada akun tertaut.</div>`
          : availAccounts
              .map((acc) => `
                <label class="composer-popover-account-item">
                  <input type="checkbox" value="${escapeHtml(acc.id)}" ${selectedIds.has(acc.id) ? "checked" : ""} />
                  <div class="akun-avatar-wrap" style="width:28px;height:28px;">
                    <div class="akun-avatar" style="width:28px;height:28px;">
                      <img src="${escapeHtml(acc.avatar_url)}" alt="${escapeHtml(acc.display_name)}" onerror="this.onerror=null;this.src='${escapeHtml(acc.fallback_avatar)}';" />
                    </div>
                    <span class="avatar-platform-badge ${escapeHtml(acc.platform_css)}" style="width:13px;height:13px;">${platformIcon(acc.platform)}</span>
                  </div>
                  <div style="min-width:0;flex:1;">
                    <div style="font-weight:600;color:var(--foreground);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(acc.display_name)}</div>
                    <div style="font-size:11px;color:var(--muted-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(acc.username)} &middot; ${escapeHtml(acc.platform_label)}</div>
                  </div>
                </label>`)
              .join("");

        accountPopoverList.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
          cb.addEventListener("change", () => {
            if (cb.checked) {
              if (selectedIds.size >= 10) {
                cb.checked = false;
                showToast("Maksimal 10 akun tujuan per post.");
                return;
              }
              selectedIds.add(cb.value);
            } else {
              selectedIds.delete(cb.value);
              if (activeTab === cb.value) {
                activeTab = "all";
                openPillKey = null;
              }
            }
            renderAll();
          });
        });
      }
    }

    function renderUploadedMedia() {
      if (!mediaChipsEl) return;
      if (uploadedMedia.length === 0) {
        mediaChipsEl.innerHTML = "";
        mediaChipsEl.hidden = true;
      } else {
        mediaChipsEl.hidden = false;
        mediaChipsEl.innerHTML = uploadedMedia
          .map((m, i) => `
            <div class="composer-media-thumb" title="${escapeHtml(m.name)}">
              ${m.previewUrl
                ? (m.kind === "video"
                    ? `<video src="${escapeHtml(m.previewUrl)}" muted playsinline></video>`
                    : `<img src="${escapeHtml(m.previewUrl)}" alt="${escapeHtml(m.name)}" />`)
                : `<span class="composer-media-thumb-kind">${escapeHtml(m.kind)}</span>`}
              <button type="button" class="composer-media-remove" data-remove-media="${i}" aria-label="Hapus media">&times;</button>
            </div>`)
          .join("");

        mediaChipsEl.querySelectorAll("[data-remove-media]").forEach((btn) => {
          btn.addEventListener("click", () => {
            const idx = Number(btn.getAttribute("data-remove-media"));
            const removed = uploadedMedia[idx];
            if (removed?.previewUrl?.startsWith("blob:")) URL.revokeObjectURL(removed.previewUrl);
            uploadedMedia.splice(idx, 1);
            renderUploadedMedia();
            renderTabsBar();
            renderValidationAndNotices();
            renderLivePreviews();
            updateCharRing();
          });
        });
      }
    }

    function renderAll() {
      renderTargets();
      syncTextareaForActiveTab();
      renderTabsBar();
      renderToolbarPills();
      renderOptionPopover();
      renderValidationAndNotices();
      renderLivePreviews();
    }

    function buildTargetOptionsPayload(acc, cfg) {
      const p = acc.platform;
      const o = cfg.options;
      const out = {};

      if (p === "threads") {
        if (o.reply_control && o.reply_control !== "everyone") out.reply_control = o.reply_control;
        if ((o.topic_tag || "").trim()) out.topic_tag = o.topic_tag.trim();
        if ((o.link_attachment || "").trim()) out.link_attachment = o.link_attachment.trim();
        if (o.is_made_with_ai) out.is_made_with_ai = true;
      } else if (p === "instagram") {
        if (o.format) out.format = o.format;
        if (o.format !== "story") {
          if (o.share_to_feed === false) out.share_to_feed = false;
          if (o.trial) out.trial = o.trial;
          const collabs = (o.collaborators_text || "").split(",").map((s) => s.trim()).filter(Boolean).slice(0, 3);
          if (collabs.length > 0) out.collaborators = collabs;
          if ((o.first_comment || "").trim()) out.first_comment = o.first_comment.trim();
        }
        if (o.is_ai_generated) out.is_ai_generated = true;
      } else if (p === "tiktok") {
        out.post_mode = o.post_mode || "direct";
        if (o.privacy_level) out.privacy_level = o.privacy_level;
        out.allow_comment = o.allow_comment !== false;
        out.allow_duet = Boolean(o.allow_duet);
        out.allow_stitch = Boolean(o.allow_stitch);
        if ((o.photo_title || "").trim()) out.photo_title = o.photo_title.trim();
        if (o.is_aigc) out.is_aigc = true;
        if ((o.first_comment || "").trim()) out.first_comment = o.first_comment.trim();
      } else if (p === "youtube") {
        out.title = (o.title || "").trim();
        out.made_for_kids = o.made_for_kids === "true";
        out.privacy = o.privacy || "public";
        const tags = (o.tags_text || "").split(",").map((s) => s.trim()).filter(Boolean);
        if (tags.length > 0) out.tags = tags;
        if (o.contains_synthetic_media) out.contains_synthetic_media = true;
        out.notify_subscribers = o.notify_subscribers !== false;
      } else if (p === "facebook") {
        if (o.video_as) out.video_as = o.video_as;
        if ((o.link || "").trim()) out.link = o.link.trim();
        if ((o.first_comment || "").trim()) out.first_comment = o.first_comment.trim();
        if (o.is_ai_generated) out.is_ai_generated = true;
      } else if (p === "linkedin" || p === "linkedin_page") {
        if (p === "linkedin" && o.visibility) out.visibility = o.visibility;
        if ((o.link || "").trim()) out.link = o.link.trim();
        if ((o.document_title || "").trim()) out.document = { title: o.document_title.trim() };
      } else if (p === "pinterest") {
        if ((o.board_id || "").trim()) out.board_id = o.board_id.trim();
        if ((o.title || "").trim()) out.title = o.title.trim();
        if ((o.link || "").trim()) out.link = o.link.trim();
      } else if (p === "x") {
        if (o.made_with_ai) out.made_with_ai = true;
      } else if (p === "telegram") {
        if (o.silent) out.silent = true;
        if (o.protect_content) out.protect_content = true;
        if (o.no_link_preview) out.no_link_preview = true;
      } else if (p === "discord") {
        if (o.silent) out.silent = true;
        if (o.no_link_preview) out.no_link_preview = true;
      }

      return out;
    }

    addAccountBtn?.addEventListener("click", (e) => {
      e.stopPropagation();
      if (!accountPopover) return;
      const open = accountPopover.hidden;
      accountPopover.hidden = !open;
      addAccountBtn.setAttribute("aria-expanded", open ? "true" : "false");
    });

    document.getElementById("btn-composer-select-all")?.addEventListener("click", () => {
      availAccounts.slice(0, 10).forEach((a) => selectedIds.add(a.id));
      renderAll();
    });

    document.getElementById("btn-composer-clear-all")?.addEventListener("click", () => {
      selectedIds.clear();
      activeTab = "all";
      openPillKey = null;
      renderAll();
    });

    customSwitch?.addEventListener("change", () => {
      if (activeTab === "all") return;
      const acc = getSelectedAccounts().find((a) => a.id === activeTab);
      if (!acc) return;
      const cfg = ensureTargetConfig(acc);
      cfg.useCustomContent = customSwitch.checked;
      if (cfg.useCustomContent && !cfg.customContent && masterContent && !(acc.platform === "instagram" && cfg.options.format === "story")) {
        cfg.customContent = masterContent;
      }
      syncTextareaForActiveTab();
      renderTabsBar();
      renderValidationAndNotices();
      renderLivePreviews();
      if (cfg.useCustomContent) contentEl?.focus();
    });

    contentEl?.addEventListener("input", () => {
      if (activeTab === "all") {
        masterContent = contentEl.value;
      } else {
        const acc = getSelectedAccounts().find((a) => a.id === activeTab);
        if (acc) {
          const cfg = ensureTargetConfig(acc);
          if (cfg.useCustomContent) cfg.customContent = contentEl.value;
        }
      }
      updateCharRing();
      renderTabsBar();
      renderValidationAndNotices();
      renderLivePreviews();
    });

    toggleUrlBtn?.addEventListener("click", () => {
      if (urlDrawerEl) urlDrawerEl.hidden = !urlDrawerEl.hidden;
    });

    closeUrlBtn?.addEventListener("click", () => {
      if (urlDrawerEl) urlDrawerEl.hidden = true;
    });

    mediaUrlsEl?.addEventListener("input", () => {
      renderTabsBar();
      renderValidationAndNotices();
      renderLivePreviews();
      updateCharRing();
    });

    scheduleBtn?.addEventListener("click", (e) => {
      e.stopPropagation();
      if (!schedulePopover) return;
      const open = schedulePopover.hidden;
      schedulePopover.hidden = !open;
      scheduleBtn.setAttribute("aria-expanded", open ? "true" : "false");
    });

    function syncScheduleLabels() {
      if (publishMode === "now") {
        if (scheduleLabel) scheduleLabel.textContent = "Sekarang";
        if (submitLabel) submitLabel.textContent = "Posting";
      } else {
        const val = scheduleInput?.value || "";
        if (scheduleLabel) {
          scheduleLabel.textContent = val ? val.replace("T", " ") + " WIB" : "Jadwalkan";
        }
        if (submitLabel) submitLabel.textContent = "Jadwalkan";
      }
    }

    form.querySelectorAll("[data-composer-mode]").forEach((btn) => {
      btn.addEventListener("click", () => {
        publishMode = btn.getAttribute("data-composer-mode");
        form.querySelectorAll("[data-composer-mode]").forEach((b) => {
          b.classList.toggle("active", b.getAttribute("data-composer-mode") === publishMode);
        });
        if (scheduleWrap) scheduleWrap.hidden = publishMode !== "schedule";
        syncScheduleLabels();
      });
    });

    scheduleInput?.addEventListener("input", syncScheduleLabels);

    document.addEventListener("click", (e) => {
      if (accountPopover && !accountPopover.hidden && !accountPopover.contains(e.target) && !addAccountBtn?.contains(e.target)) {
        accountPopover.hidden = true;
        addAccountBtn?.setAttribute("aria-expanded", "false");
      }
      if (schedulePopover && !schedulePopover.hidden && !schedulePopover.contains(e.target) && !scheduleBtn?.contains(e.target)) {
        schedulePopover.hidden = true;
        scheduleBtn?.setAttribute("aria-expanded", "false");
      }
      if (optionPopoverEl && !optionPopoverEl.hidden && !optionPopoverEl.contains(e.target) && !toolbarPillsEl?.contains(e.target)) {
        openPillKey = null;
        renderToolbarPills();
        renderOptionPopover();
      }
    });

    fileInput?.addEventListener("change", async () => {
      const files = Array.from(fileInput.files || []);
      if (files.length === 0) return;

      showError("");
      if (uploadStatus) uploadStatus.textContent = "Mengunggah...";

      for (const file of files) {
        const fd = new FormData();
        fd.append("file", file);
        const kind = file.type.startsWith("video/") ? "video" : "image";
        const previewUrl = URL.createObjectURL(file);

        try {
          const res = await fetch(window.__TEBAR_MEDIA_UPLOAD_URL__, {
            method: "POST",
            headers: {
              Accept: "application/json",
              "X-CSRF-TOKEN": csrfToken()
            },
            body: fd
          });
          const data = await res.json();
          if (!res.ok || !data.ok || !data.media?.id) {
            URL.revokeObjectURL(previewUrl);
            showError(data?.error?.message || data?.message || `Gagal mengunggah ${file.name}`);
          } else {
            uploadedMedia.push({
              id: data.media.id,
              media_asset_id: data.media_asset_id || null,
              name: file.name,
              kind,
              previewUrl: data.preview_url || previewUrl
            });
            renderUploadedMedia();
            renderTabsBar();
            renderToolbarPills();
            renderValidationAndNotices();
            renderLivePreviews();
            updateCharRing();
          }
        } catch (err) {
          URL.revokeObjectURL(previewUrl);
          showError(`Gagal mengunggah ${file.name}: ${err.message}`);
        }
      }

      if (uploadStatus) uploadStatus.textContent = "";
      fileInput.value = "";
    });

    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      showError("");

      const selected = getSelectedAccounts();
      if (selected.length === 0) {
        showError("Pilih minimal 1 akun tujuan.");
        return;
      }

      const stats = getMediaStats();
      const firstError = [];
      selected.forEach((acc) => {
        const cfg = ensureTargetConfig(acc);
        const issues = validateTarget(acc, cfg, stats);
        if (issues.length > 0 && firstError.length === 0) {
          firstError.push(`${acc.platform_label} (${acc.display_name}): ${issues[0]}`);
        }
      });

      if (firstError.length > 0) {
        showError(firstError[0]);
        return;
      }

      const scheduledAt = publishMode === "schedule" ? (scheduleInput?.value || "") : null;
      if (publishMode === "schedule" && !scheduledAt) {
        showError("Pilih tanggal dan waktu jadwal terbit.");
        if (schedulePopover) schedulePopover.hidden = false;
        return;
      }

      const targets = selected.map((acc) => {
        const cfg = ensureTargetConfig(acc);
        const item = { account_id: acc.id };
        if (cfg.useCustomContent) {
          item.content = cfg.customContent.trim();
        }
        const opts = buildTargetOptionsPayload(acc, cfg);
        if (Object.keys(opts).length > 0) {
          item.options = opts;
        }
        return item;
      });

      if (submitBtn) submitBtn.disabled = true;
      swalLoading("Memproses Post...", "Sedang memposting / menjadwalkan postingan...");
      try {
        const res = await fetch(window.__TEBAR_POST_CREATE_URL__, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrfToken()
          },
          body: JSON.stringify({
            content: masterContent.trim(),
            media_ids: stats.mediaIds,
            media_urls: stats.urls,
            targets,
            scheduled_at: scheduledAt,
            auto_delete_policy: document.getElementById("composer-auto-delete-policy")?.value || window.__TEBAR_AUTO_DELETE_POLICY__ || "never"
          })
        });

        const data = await res.json();
        if (!res.ok || !data.ok) {
          const msg = data?.error?.message || data?.message || `HTTP ${res.status}`;
          showError(msg);
          await swalAlert("error", "Gagal Mengirim Post", msg);
          return;
        }

        if (currentSingleDraftId) {
          try {
            await fetch(`${window.__TEBAR_DRAFTS_API__ || "/api/drafts"}/${encodeURIComponent(currentSingleDraftId)}`, {
              method: "DELETE",
              headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
            });
            setActiveSingleDraftId(null);
            if (window.history?.replaceState) {
              const cleanUrl = new URL(window.location.href);
              cleanUrl.searchParams.delete("draft");
              window.history.replaceState({}, "", cleanUrl.toString());
            }
          } catch {
            // Non-fatal: post is already published to Tebar
          }
        }

        await swalAlert("success", "Post Berhasil Diproses", "Postingan berhasil diproses.");
        window.location.href = data.redirect || window.__TEBAR_POSTS_INDEX_URL__;
      } catch (err) {
        showError(`Gagal mengirim post: ${err.message}`);
        await swalAlert("error", "Gagal Mengirim Post", err.message);
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });

    let currentSingleDraftId = null;
    const singleDraftBadge = document.getElementById("composer-active-draft-badge");
    const singleDraftIdSpan = document.getElementById("composer-active-draft-id");
    const singleDraftsCountEl = document.getElementById("composer-drafts-count");
    const saveSingleDraftBtn = document.getElementById("btn-composer-save-draft");
    const composerAutoDeleteEl = document.getElementById("composer-auto-delete-policy");

    function setActiveSingleDraftId(id) {
      currentSingleDraftId = id ? Number(id) : null;
      if (singleDraftBadge && singleDraftIdSpan) {
        singleDraftBadge.hidden = !currentSingleDraftId;
        singleDraftIdSpan.textContent = currentSingleDraftId ? String(currentSingleDraftId) : "";
      }
    }

    function applySingleDraft(draft) {
      const p = draft?.payload || {};
      setActiveSingleDraftId(draft?.id || null);

      selectedIds.clear();
      (Array.isArray(p.selected_ids) ? p.selected_ids : []).forEach((id) => {
        if (availAccounts.some((a) => a.id === id)) selectedIds.add(id);
      });

      Object.keys(targetConfigs).forEach((k) => delete targetConfigs[k]);
      if (p.target_configs && typeof p.target_configs === "object") {
        Object.entries(p.target_configs).forEach(([accId, cfg]) => {
          if (cfg && typeof cfg === "object") {
            targetConfigs[accId] = {
              useCustomContent: Boolean(cfg.useCustomContent),
              customContent: String(cfg.customContent || ""),
              options: cfg.options && typeof cfg.options === "object" ? { ...cfg.options } : {}
            };
          }
        });
      }

      masterContent = String(p.master_content || "");
      activeTab = p.active_tab && (p.active_tab === "all" || selectedIds.has(p.active_tab)) ? p.active_tab : "all";
      uploadedMedia = Array.isArray(p.uploaded_media) ? p.uploaded_media.map((m) => ({ ...m })) : [];
      if (mediaUrlsEl) {
        mediaUrlsEl.value = String(p.media_urls_text || "");
        if (urlDrawerEl && mediaUrlsEl.value.trim() !== "") urlDrawerEl.hidden = false;
      }

      publishMode = p.publish_mode === "schedule" ? "schedule" : "now";
      form.querySelectorAll("[data-composer-mode]").forEach((b) => {
        b.classList.toggle("active", b.getAttribute("data-composer-mode") === publishMode);
      });
      if (scheduleWrap) scheduleWrap.hidden = publishMode !== "schedule";
      if (scheduleInput) scheduleInput.value = String(p.scheduled_at || "");
      if (composerAutoDeleteEl && p.auto_delete_policy) {
        composerAutoDeleteEl.value = String(p.auto_delete_policy);
      }
      syncScheduleLabels();

      renderUploadedMedia();
      renderAll();
      showToast(`Draft #${draft.id} dimuat ke editor.`);
    }

    const singleDraftsModal = initLocalDraftsModal({
      openBtnId: "btn-composer-drafts",
      modalId: "composer-drafts-modal",
      listId: "composer-drafts-list",
      closeBtnId: "btn-close-composer-drafts",
      cancelBtnId: "btn-cancel-composer-drafts",
      countElId: "composer-drafts-count",
      kind: "single",
      onSelectDraft: applySingleDraft
    });

    saveSingleDraftBtn?.addEventListener("click", async () => {
      showError("");
      const hasAnyContent = masterContent.trim() !== ""
        || uploadedMedia.length > 0
        || (mediaUrlsEl?.value || "").trim() !== ""
        || Object.values(targetConfigs).some((c) => c?.useCustomContent && (c.customContent || "").trim() !== "");
      if (!hasAnyContent && selectedIds.size === 0) {
        showError("Isi caption, media, atau pilih akun terlebih dahulu sebelum menyimpan draft.");
        return;
      }

      saveSingleDraftBtn.disabled = true;
      swalLoading("Menyimpan Draft...", "Menyimpan draft post satuan ke database lokal...");
      try {
        const res = await fetch(window.__TEBAR_DRAFTS_API__ || "/api/drafts", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrfToken()
          },
          body: JSON.stringify({
            draft_id: currentSingleDraftId,
            kind: "single",
            items_count: Math.max(1, selectedIds.size),
            payload: {
              selected_ids: Array.from(selectedIds),
              master_content: masterContent,
              active_tab: activeTab,
              target_configs: targetConfigs,
              media_urls_text: mediaUrlsEl?.value || "",
              uploaded_media: uploadedMedia,
              publish_mode: publishMode,
              scheduled_at: scheduleInput?.value || "",
              auto_delete_policy: composerAutoDeleteEl?.value || "never"
            }
          })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          const msg = data?.message || "Gagal menyimpan draft lokal.";
          showError(msg);
          await swalAlert("error", "Gagal Menyimpan Draft", msg);
          return;
        }
        setActiveSingleDraftId(data.draft?.id || null);
        await singleDraftsModal.refreshCount();
        await swalAlert("success", "Draft Tersimpan", "Draft post satuan berhasil disimpan di aplikasi.");
      } catch (err) {
        showError(`Gagal menyimpan draft: ${err.message}`);
        await swalAlert("error", "Gagal Menyimpan Draft", err.message);
      } finally {
        saveSingleDraftBtn.disabled = false;
      }
    });

    if (selectedIds.size === 0 && !window.__TEBAR_INITIAL_DRAFT__) {
      availAccounts.forEach((a) => {
        if (!a.is_expired) selectedIds.add(a.id);
      });
    }
    renderUploadedMedia();
    renderAll();
    if (window.__TEBAR_INITIAL_DRAFT__) {
      applySingleDraft(window.__TEBAR_INITIAL_DRAFT__);
    }
  }

  /* ========================================================================
     Shared Config Modal, Sidebar Toggle & Toast
     ======================================================================== */
  function initConfigModal() {
    const modal = document.getElementById("api-config-modal");
    if (!modal) return;
    const openers = document.querySelectorAll("[data-open-api-modal]");
    const closeBtn = document.getElementById("btn-close-modal");
    const cancelBtn = document.getElementById("btn-cancel-modal");
    const form = document.getElementById("api-config-form");

    const closeModal = () => modal.classList.remove("open");
    openers.forEach((btn) => {
      btn.addEventListener("click", () => {
        modal.classList.add("open");
        const input = document.getElementById("input-api-key");
        if (input) input.focus();
      });
    });
    if (closeBtn) closeBtn.addEventListener("click", closeModal);
    if (cancelBtn) cancelBtn.addEventListener("click", closeModal);
    modal.addEventListener("click", (e) => {
      if (e.target === modal) closeModal();
    });

    form?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const submitter = e.submitter || null;
      const isClear = submitter?.name === "clear";
      if (isClear) {
        const ok = await swalConfirm({
          title: "Hapus API Key Tebar?",
          text: "API Key Tebar akan dihapus dari database pengaturan aplikasi.",
          icon: "warning",
          confirmButtonText: "Ya, Hapus Key",
          danger: true
        });
        if (!ok) return;
      }

      const fd = new FormData(form);
      if (submitter?.name) {
        fd.append(submitter.name, submitter.value || "1");
      }

      swalLoading(
        isClear ? "Menghapus Konfigurasi..." : "Menyimpan Konfigurasi...",
        "Memperbarui konfigurasi API Tebar..."
      );
      try {
        const res = await fetch(form.getAttribute("action"), {
          method: "POST",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: fd
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
          await swalAlert("error", "Gagal Menyimpan Konfigurasi", firstErr || data?.message || `HTTP ${res.status}`);
          return;
        }
        closeModal();
        await swalAlert("success", "Konfigurasi Tersimpan", data.message || "Konfigurasi API berhasil disimpan.");
        window.location.reload();
      } catch (err) {
        await swalAlert("error", "Gagal Menyimpan Konfigurasi", err.message);
      }
    });
  }

  let toastTimer = null;
  const TEBAR_SWAL_CUSTOM_CLASS = {
    popup: "tebar-swal-popup",
    title: "tebar-swal-title",
    htmlContainer: "tebar-swal-html",
    actions: "tebar-swal-actions",
    confirmButton: "tebar-swal-confirm",
    cancelButton: "tebar-swal-cancel"
  };

  function inferSwalIcon(msg, explicitIcon) {
    if (explicitIcon) return explicitIcon;
    const text = String(msg || "").toLowerCase();
    if (/^(gagal|error|terjadi error)/.test(text) || text.includes("belum diisi") || text.includes("tidak ditemukan")) {
      return "error";
    }
    if (text.includes("memuat ulang") || text.includes("mengunggah") || text.includes("sedang")) {
      return "info";
    }
    return "success";
  }

  function showToast(msg, icon = null) {
    const resolvedIcon = inferSwalIcon(msg, icon);
    if (typeof Swal !== "undefined") {
      Swal.fire({
        toast: true,
        position: "bottom-end",
        backdrop: false,
        icon: resolvedIcon,
        title: String(msg || ""),
        showConfirmButton: false,
        timer: 3200,
        timerProgressBar: true,
        customClass: {
          container: "tebar-swal-toast-container",
          popup: "tebar-swal-popup tebar-swal-toast",
          title: "tebar-swal-title"
        },
        buttonsStyling: false
      });
      return;
    }
    const el = document.getElementById("app-toast");
    if (!el) return;
    el.textContent = msg;
    el.classList.add("show");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove("show"), 2800);
  }

  function swalLoading(title, text = "Mohon tunggu sebentar...") {
    if (typeof Swal === "undefined") return;
    Swal.fire({
      title,
      text,
      width: 380,
      allowOutsideClick: false,
      allowEscapeKey: false,
      showConfirmButton: false,
      showCancelButton: false,
      buttonsStyling: false,
      customClass: TEBAR_SWAL_CUSTOM_CLASS,
      didOpen: () => {
        Swal.showLoading();
      }
    });
  }

  async function swalAlert(icon, title, text = "") {
    if (typeof Swal === "undefined") {
      showToast(text || title, icon);
      return;
    }
    return Swal.fire({
      icon: icon || "info",
      title,
      text,
      width: 420,
      confirmButtonText: "OK",
      buttonsStyling: false,
      customClass: TEBAR_SWAL_CUSTOM_CLASS
    });
  }

  async function swalConfirm({
    title = "Konfirmasi",
    text = "",
    icon = "question",
    confirmButtonText = "Ya, Lanjutkan",
    cancelButtonText = "Batal",
    danger = false
  } = {}) {
    if (typeof Swal === "undefined") {
      return window.confirm(text || title);
    }
    const res = await Swal.fire({
      icon,
      title,
      text,
      width: 430,
      showCancelButton: true,
      reverseButtons: true,
      confirmButtonText,
      cancelButtonText,
      buttonsStyling: false,
      customClass: {
        ...TEBAR_SWAL_CUSTOM_CLASS,
        confirmButton: danger ? "tebar-swal-confirm tebar-swal-confirm-danger" : "tebar-swal-confirm"
      }
    });
    return Boolean(res.isConfirmed);
  }

  async function submitWorkspaceSwitchForm(form) {
    if (!form) return;
    swalLoading("Mengganti Workspace...", "Memuat akun dan data workspace terpilih...");
    try {
      const res = await fetch(form.getAttribute("action"), {
        method: "POST",
        headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
        body: new FormData(form)
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
        await swalAlert("error", "Gagal Mengganti Workspace", firstErr || data?.message || `HTTP ${res.status}`);
        return;
      }
      await swalAlert("success", "Workspace Aktif", data.message || "Workspace berhasil diganti.");
      if (data.redirect) {
        window.location.href = data.redirect;
      } else {
        const curUrl = new URL(window.location.href);
        if (curUrl.searchParams.has("draft")) {
          curUrl.searchParams.delete("draft");
          window.location.href = curUrl.toString();
        } else {
          window.location.reload();
        }
      }
    } catch (err) {
      await swalAlert("error", "Gagal Mengganti Workspace", err.message);
    }
  }

  function initWorkspaceUI() {
    // Hydrate platform icons on SSR avatar badges
    document.querySelectorAll("[data-platform-icon]").forEach((el) => {
      if (!el.innerHTML.trim()) {
        el.innerHTML = platformIcon(el.getAttribute("data-platform-icon"));
      }
    });

    const switcherBtn = document.getElementById("btn-workspace-switcher");
    const popover = document.getElementById("workspace-popover");
    const createModal = document.getElementById("create-workspace-modal");
    const popoverCreateBtn = document.getElementById("btn-popover-create-ws");
    const closeCreateBtn = document.getElementById("btn-close-ws-modal");
    const cancelCreateBtn = document.getElementById("btn-cancel-ws-modal");

    const closePopover = () => {
      if (popover) popover.classList.remove("open");
      if (switcherBtn) switcherBtn.setAttribute("aria-expanded", "false");
    };

    if (switcherBtn && popover) {
      switcherBtn.addEventListener("click", (e) => {
        e.stopPropagation();
        const isOpen = popover.classList.contains("open");
        if (isOpen) {
          closePopover();
          return;
        }
        const rect = switcherBtn.getBoundingClientRect();
        popover.style.top = `${Math.max(12, rect.top)}px`;
        popover.style.left = `${Math.min(window.innerWidth - 280, rect.right + 10)}px`;
        popover.classList.add("open");
        switcherBtn.setAttribute("aria-expanded", "true");
      });

      document.addEventListener("click", (e) => {
        if (popover.classList.contains("open") && !popover.contains(e.target) && !switcherBtn.contains(e.target)) {
          closePopover();
        }
      });
      document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") closePopover();
      });
      window.addEventListener("resize", closePopover);
    }

    const openCreateModal = () => {
      closePopover();
      if (!createModal) return;
      createModal.classList.add("open");
      document.getElementById("input-ws-name")?.focus();
    };
    const closeCreateModal = () => createModal && createModal.classList.remove("open");

    if (popoverCreateBtn) popoverCreateBtn.addEventListener("click", openCreateModal);
    document.querySelectorAll("[data-open-create-ws]").forEach((btn) => btn.addEventListener("click", openCreateModal));
    if (closeCreateBtn) closeCreateBtn.addEventListener("click", closeCreateModal);
    if (cancelCreateBtn) cancelCreateBtn.addEventListener("click", closeCreateModal);
    if (createModal) {
      createModal.addEventListener("click", (e) => {
        if (e.target === createModal) closeCreateModal();
      });
    }

    const createForm = document.getElementById("create-workspace-form");
    createForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      swalLoading("Membuat Workspace...", "Menyimpan workspace baru...");
      try {
        const res = await fetch(createForm.getAttribute("action"), {
          method: "POST",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: new FormData(createForm)
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
          await swalAlert("error", "Gagal Membuat Workspace", firstErr || data?.message || `HTTP ${res.status}`);
          return;
        }
        closeCreateModal();
        await swalAlert("success", "Workspace Dibuat", data.message || "Workspace baru berhasil dibuat.");
        window.location.reload();
      } catch (err) {
        await swalAlert("error", "Gagal Membuat Workspace", err.message);
      }
    });

    document.addEventListener("submit", (e) => {
      const targetForm = e.target;
      if (targetForm instanceof HTMLFormElement && targetForm.matches('form[action*="workspace/switch"]')) {
        e.preventDefault();
        closePopover();
        submitWorkspaceSwitchForm(targetForm);
      }
    });

    // Edit Workspace Modal (/workspace)
    const editModal = document.getElementById("edit-workspace-modal");
    const editForm = document.getElementById("edit-workspace-form");
    const closeEditBtn = document.getElementById("btn-close-edit-ws");
    const cancelEditBtn = document.getElementById("btn-cancel-edit-ws");
    const closeEditModal = () => editModal && editModal.classList.remove("open");

    const openEditWorkspaceModal = (ws) => {
      if (!editModal || !editForm || !ws) return;
      editForm.action = `${window.__TEBAR_WORKSPACE_UPDATE_BASE__}/${encodeURIComponent(ws.id)}`;
      document.getElementById("edit-ws-name").value = ws.name || "";
      document.getElementById("edit-ws-external").value = ws.external_id || "";
      editModal.classList.add("open");
      document.getElementById("edit-ws-name")?.focus();
    };

    if (closeEditBtn) closeEditBtn.addEventListener("click", closeEditModal);
    if (cancelEditBtn) cancelEditBtn.addEventListener("click", closeEditModal);
    if (editModal) {
      editModal.addEventListener("click", (e) => {
        if (e.target === editModal) closeEditModal();
      });
    }

    editForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      swalLoading("Menyimpan Workspace...", "Memperbarui detail workspace...");
      try {
        const res = await fetch(editForm.getAttribute("action"), {
          method: "POST",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: new FormData(editForm)
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
          await swalAlert("error", "Gagal Memperbarui Workspace", firstErr || data?.message || `HTTP ${res.status}`);
          return;
        }
        closeEditModal();
        await swalAlert("success", "Workspace Diperbarui", data.message || "Perubahan workspace berhasil disimpan.");
        window.location.reload();
      } catch (err) {
        await swalAlert("error", "Gagal Memperbarui Workspace", err.message);
      }
    });

    document.querySelectorAll("[data-sync-workspaces]").forEach((syncBtn) => {
      syncBtn.addEventListener("click", async () => {
        if (!window.__TEBAR_WORKSPACE_SYNC_URL__) return;
        swalLoading("Menyinkronkan Workspace...", "Mengambil & menyinkronkan daftar workspace serta akun terhubung dari API Tebar...");
        try {
          const res = await fetch(window.__TEBAR_WORKSPACE_SYNC_URL__, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            await swalAlert("error", "Sinkronisasi Gagal", data?.message || data?.error?.message || `HTTP ${res.status}`);
            return;
          }
          await swalAlert("success", "Sinkronisasi Workspace Selesai", data.message || "Workspace berhasil disinkronkan dengan API Tebar.");
          window.location.reload();
        } catch (err) {
          await swalAlert("error", "Sinkronisasi Gagal", err.message || "Gagal terhubung ke server.");
        }
      });
    });

    initWorkspaceTablePage(openEditWorkspaceModal);
  }

  function initWorkspaceTablePage(openEditWorkspaceModal) {
    const tbody = document.getElementById("workspace-tbody");
    if (!tbody) return;

    const rawWorkspaces = Array.isArray(payload.workspaces) ? payload.workspaces : [];
    const activeId = window.__TEBAR_WORKSPACE_ACTIVE_ID__ || "";

    const workspaces = rawWorkspaces.map((ws) => {
      const isActive = activeId === ws.id;
      const hasAccounts = (ws.accounts_count || 0) > 0;
      const flags = [];
      if (isActive) flags.push("active");
      if (ws.is_default) flags.push("default");
      if (ws.access_role === "employee") flags.push("employee");
      else flags.push("owner");
      if (hasAccounts) flags.push("has_accounts");
      else flags.push("empty_accounts");

      return Object.assign({}, ws, {
        is_active: isActive,
        filter_flags: flags
      });
    });

    const wsState = {
      search: "",
      flags: []
    };

    const WS_FILTER_OPTIONS = [
      { key: "active", label: "Sedang Aktif" },
      { key: "owner", label: "Pemilik" },
      { key: "employee", label: "Karyawan" },
      { key: "default", label: "Bawaan" },
      { key: "has_accounts", label: "Memiliki Akun" },
      { key: "empty_accounts", label: "Belum Ada Akun" }
    ];

    let activeWsTrigger = null;

    function closeWsDropdown() {
      const menu = document.getElementById("ws-action-menu");
      if (menu) {
        menu.classList.remove("open");
        menu.innerHTML = "";
      }
      if (activeWsTrigger) {
        activeWsTrigger.setAttribute("aria-expanded", "false");
        activeWsTrigger = null;
      }
    }

    function openWsDropdown(triggerBtn, wsId) {
      const menu = document.getElementById("ws-action-menu");
      const ws = workspaces.find((w) => w.id === wsId);
      if (!menu || !ws) return;

      if (activeWsTrigger === triggerBtn && menu.classList.contains("open")) {
        closeWsDropdown();
        return;
      }

      closeWsDropdown();
      activeWsTrigger = triggerBtn;
      triggerBtn.setAttribute("aria-expanded", "true");

      const canManage = Boolean(ws.can_manage);

      const activateBtn = !ws.is_active
        ? `<button type="button" class="action-dropdown-item primary" role="menuitem" data-ws-activate="${escapeHtml(ws.id)}">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
             <span>Aktifkan</span>
           </button>`
        : "";

      const membersMenuBtn = canManage
        ? `<button type="button" class="action-dropdown-item" role="menuitem" data-ws-members-open="${escapeHtml(ws.id)}">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
             <span>Kelola Karyawan</span>
           </button>`
        : "";

      const editBtn = canManage
        ? `<button type="button" class="action-dropdown-item" role="menuitem" data-ws-edit="${escapeHtml(ws.id)}">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
             <span>Edit</span>
           </button>`
        : "";

      const deleteBtn = canManage && !ws.is_default
        ? `<button type="button" class="action-dropdown-item" style="color:#b91c1c;" role="menuitem" data-ws-delete="${escapeHtml(ws.id)}">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
             <span>Hapus</span>
           </button>`
        : "";

      menu.innerHTML = activateBtn + membersMenuBtn + editBtn + deleteBtn;
      if (!menu.innerHTML.trim()) {
        menu.innerHTML = `<div style="padding:8px 12px;font-size:12px;color:var(--muted-text);">Workspace aktif (Karyawan)</div>`;
      }
      menu.classList.add("open");

      const rect = triggerBtn.getBoundingClientRect();
      const menuRect = menu.getBoundingClientRect();
      let top = rect.bottom + 6;
      if (top + menuRect.height > window.innerHeight - 16) {
        top = Math.max(12, rect.top - menuRect.height - 6);
      }
      const left = Math.max(12, Math.min(window.innerWidth - menuRect.width - 12, rect.right - menuRect.width));
      menu.style.top = `${top}px`;
      menu.style.left = `${left}px`;

      menu.querySelector("[data-ws-activate]")?.addEventListener("click", () => {
        closeWsDropdown();
        const form = document.getElementById("ws-switch-form");
        if (form) {
          document.getElementById("ws-switch-id").value = ws.id;
          document.getElementById("ws-switch-name").value = ws.name;
          submitWorkspaceSwitchForm(form);
        }
      });

      menu.querySelector("[data-ws-members-open]")?.addEventListener("click", () => {
        closeWsDropdown();
        openMembersModal(ws.id);
      });

      menu.querySelector("[data-ws-edit]")?.addEventListener("click", () => {
        closeWsDropdown();
        openEditWorkspaceModal(ws);
      });

      menu.querySelector("[data-ws-delete]")?.addEventListener("click", async () => {
        closeWsDropdown();
        const confirmed = await swalConfirm({
          title: "Hapus Workspace?",
          text: `Hapus workspace "${ws.name}"? Tindakan ini tidak dapat dibatalkan.`,
          icon: "warning",
          confirmButtonText: "Ya, Hapus",
          danger: true
        });
        if (!confirmed) return;

        swalLoading("Menghapus Workspace...", `Menghapus "${ws.name}"...`);
        try {
          const res = await fetch(`${window.__TEBAR_WORKSPACE_UPDATE_BASE__}/${encodeURIComponent(ws.id)}`, {
            method: "DELETE",
            headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            await swalAlert("error", "Gagal Menghapus Workspace", data?.message || `HTTP ${res.status}`);
            return;
          }
          await swalAlert("success", "Workspace Dihapus", data.message || `Workspace "${ws.name}" dihapus.`);
          window.location.reload();
        } catch (err) {
          await swalAlert("error", "Gagal Menghapus Workspace", err.message);
        }
      });
    }

    function renderWorkspaceRow(ws) {
      const sourceBadge = (ws.source || "local") === "tebar"
        ? `<span style="font-size:11px;font-weight:600;padding:2px 7px;border-radius:999px;background:rgba(37,99,235,.08);color:#2563eb;border:1px solid rgba(37,99,235,.2);">Tebar API</span>`
        : `<span style="font-size:11px;font-weight:600;padding:2px 7px;border-radius:999px;background:rgba(245,158,11,.10);color:#b45309;border:1px solid rgba(245,158,11,.25);">Lokal</span>`;
      const defaultPill = ws.is_default ? `<span class="ws-pill-default">Bawaan</span>` : "";
      const activePill = ws.is_active
        ? `<span class="ws-pill-active">
             <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
             <span>Aktif</span>
           </span>`
        : "";

      const canManage = Boolean(ws.can_manage);
      const isEmployee = ws.access_role === "employee";
      const membersCount = Number(ws.members_count || 0);
      const roleHtml = isEmployee
        ? `<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
             <span class="ws-role-chip is-employee">Karyawan</span>
             ${ws.owner_name ? `<span style="font-size:12px;color:var(--muted-text);">Pemilik: ${escapeHtml(ws.owner_name)}</span>` : ""}
           </div>`
        : `<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
             <span class="ws-role-chip is-owner">Pemilik</span>
             ${membersCount > 0 ? `<span style="font-size:12px;color:var(--muted-text);">${membersCount} karyawan</span>` : ""}
           </div>`;

      const manageBtnHtml = canManage
        ? `<button type="button" class="btn-secondary" data-ws-members-open="${escapeHtml(ws.id)}" style="height:32px;padding:0 11px;font-size:12px;">Karyawan (${membersCount})</button>`
        : "";

      const accs = Array.isArray(ws.accounts) ? ws.accounts : [];
      let accountsHtml = `<span style="font-size:13px;color:var(--muted-text);">Belum ada akun</span>`;
      if (accs.length > 0) {
        const shown = accs.slice(0, 5);
        const extra = Math.max(0, accs.length - 5);
        const avatars = shown
          .map((acc) => `<span class="ws-avatar-stack-item" title="${escapeHtml(acc.display_name)} (${escapeHtml(acc.username)} · ${escapeHtml(acc.platform_label)})">
              <img src="${escapeHtml(acc.avatar_url)}" alt="${escapeHtml(acc.display_name)}" onerror="this.onerror=null;this.src='${escapeHtml(acc.fallback_avatar)}';" />
            </span>`)
          .join("");
        const moreBadge = extra > 0 ? `<span class="ws-avatar-more">+${extra}</span>` : "";
        accountsHtml = `<div class="ws-avatar-stack">${avatars}${moreBadge}</div>`;
      }

      return `
        <tr>
          <td>
            <div class="ws-row-identity">
              <span class="ws-row-initial">${escapeHtml(ws.initial)}</span>
              <span class="ws-row-name">${escapeHtml(ws.name)}</span>
              ${sourceBadge}
              ${defaultPill}
              ${activePill}
            </div>
          </td>
          <td>${roleHtml}</td>
          <td>${accountsHtml}</td>
          <td style="text-align:right;">
            <div class="ws-row-actions">
              ${manageBtnHtml}
              <form method="POST" action="${escapeHtml(window.__TEBAR_WORKSPACE_SWITCH_URL__)}" style="display:inline;">
                <input type="hidden" name="_token" value="${escapeHtml(csrfToken())}" />
                <input type="hidden" name="profile_id" value="${escapeHtml(ws.id)}" />
                <input type="hidden" name="workspace_name" value="${escapeHtml(ws.name)}" />
                <input type="hidden" name="redirect_to" value="akun" />
                <button type="submit" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Hubungkan akun</button>
              </form>

              <button
                type="button"
                class="ws-dots-btn"
                data-ws-action-trigger="${escapeHtml(ws.id)}"
                aria-haspopup="menu"
                aria-expanded="false"
                aria-label="Opsi workspace ${escapeHtml(ws.name)}"
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
              </button>
            </div>
          </td>
        </tr>
      `;
    }

    function renderWorkspaceTable() {
      closeWsDropdown();
      const q = wsState.search.trim().toLowerCase();
      const filtered = workspaces.filter((ws) => {
        if (wsState.flags.length > 0 && !wsState.flags.some((f) => ws.filter_flags.includes(f))) {
          return false;
        }
        if (q) {
          const accHay = (ws.accounts || []).map((a) => `${a.display_name} ${a.username} ${a.platform_label}`).join(" ");
          const hay = `${ws.name} ${ws.external_id || ""} ${accHay}`.toLowerCase();
          if (!hay.includes(q)) return false;
        }
        return true;
      });

      const tableEl = document.getElementById("workspace-table");
      const emptyEl = document.getElementById("workspace-empty");
      if (filtered.length === 0) {
        tbody.innerHTML = "";
        if (emptyEl) emptyEl.hidden = false;
        if (tableEl) tableEl.style.display = "none";
      } else {
        if (emptyEl) emptyEl.hidden = true;
        if (tableEl) tableEl.style.display = "";
        tbody.innerHTML = filtered.map(renderWorkspaceRow).join("");
      }

      tbody.querySelectorAll("[data-ws-action-trigger]").forEach((btn) => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          openWsDropdown(btn, btn.getAttribute("data-ws-action-trigger"));
        });
      });

      tbody.querySelectorAll("[data-ws-members-open]").forEach((btn) => {
        btn.addEventListener("click", () => openMembersModal(btn.getAttribute("data-ws-members-open")));
      });
    }

    // Workspace Karyawan (Members) Modal
    const membersModal = document.getElementById("ws-members-modal");
    const membersSub = document.getElementById("ws-members-modal-sub");
    const membersListEl = document.getElementById("ws-members-list");
    const membersCountLabel = document.getElementById("ws-members-count-label");
    const addMemberForm = document.getElementById("ws-add-member-form");
    const memberEmailInput = document.getElementById("ws-member-email-input");
    const closeMembersBtn = document.getElementById("btn-close-ws-members");
    const cancelMembersBtn = document.getElementById("btn-cancel-ws-members");
    let currentMembersWsId = null;

    function closeMembersModal() {
      membersModal?.classList.remove("open");
      currentMembersWsId = null;
    }

    closeMembersBtn?.addEventListener("click", closeMembersModal);
    cancelMembersBtn?.addEventListener("click", closeMembersModal);
    membersModal?.addEventListener("click", (e) => {
      if (e.target === membersModal) closeMembersModal();
    });

    function renderMembersModalBody(data) {
      const members = Array.isArray(data.members) ? data.members : [];
      if (membersSub && data.workspace) {
        membersSub.textContent = `${data.workspace.name} · Pemilik: ${data.workspace.owner_name}`;
      }
      if (membersCountLabel) membersCountLabel.textContent = String(members.length);

      if (membersListEl) {
        if (members.length === 0) {
          membersListEl.innerHTML = `<div style="padding:12px;border:1px dashed var(--border);border-radius:8px;font-size:12.5px;color:var(--muted-text);text-align:center;">Belum ada karyawan di workspace ini.</div>`;
        } else {
          membersListEl.innerHTML = members
            .map((m) => `
              <div class="ws-member-row">
                <div class="ws-member-meta">
                  <div class="ws-member-name">${escapeHtml(m.name)} <span class="ws-role-chip is-employee" style="height:17px;font-size:10px;margin-left:4px;">Karyawan</span></div>
                  <div class="ws-member-email">${escapeHtml(m.email)}</div>
                </div>
                <button type="button" class="btn-secondary" data-ws-remove-member="${escapeHtml(String(m.id))}" data-ws-remove-name="${escapeHtml(m.name)}" style="height:30px;padding:0 10px;font-size:12px;color:#b91c1c;border-color:#fecaca;">Keluarkan</button>
              </div>
            `)
            .join("");

          membersListEl.querySelectorAll("[data-ws-remove-member]").forEach((btn) => {
            btn.addEventListener("click", async () => {
              const uid = btn.getAttribute("data-ws-remove-member");
              const uname = btn.getAttribute("data-ws-remove-name") || "karyawan ini";
              const confirmed = await swalConfirm({
                title: "Keluarkan Karyawan?",
                text: `Keluarkan ${uname} dari workspace ini?`,
                icon: "warning",
                confirmButtonText: "Ya, Keluarkan",
                danger: true
              });
              if (!confirmed || !currentMembersWsId) return;

              swalLoading("Memproses...", `Mengeluarkan ${uname}...`);
              try {
                const res = await fetch(`${window.__TEBAR_WORKSPACE_UPDATE_BASE__}/${encodeURIComponent(currentMembersWsId)}/members/${encodeURIComponent(uid)}`, {
                  method: "DELETE",
                  headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
                });
                const d = await res.json().catch(() => ({}));
                if (!res.ok || !d.ok) {
                  await swalAlert("error", "Gagal Mengeluarkan Karyawan", d?.message || `HTTP ${res.status}`);
                  return;
                }
                if (typeof Swal !== "undefined") Swal.close();
                renderMembersModalBody(d);
                const ws = workspaces.find((w) => w.id === currentMembersWsId);
                if (ws) {
                  ws.members_count = Array.isArray(d.members) ? d.members.length : 0;
                  renderWorkspaceTable();
                }
                showToast(`${uname} dikeluarkan dari workspace.`, "success");
              } catch (err) {
                await swalAlert("error", "Gagal Mengeluarkan Karyawan", err.message);
              }
            });
          });
        }
      }
    }

    async function openMembersModal(wsId) {
      if (!membersModal || !wsId) return;
      currentMembersWsId = wsId;
      swalLoading("Memuat Karyawan...", "Mengambil daftar karyawan workspace...");
      try {
        const res = await fetch(`${window.__TEBAR_WORKSPACE_UPDATE_BASE__}/${encodeURIComponent(wsId)}/members`, {
          headers: { Accept: "application/json" }
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          await swalAlert("error", "Gagal Memuat Karyawan", data?.message || `HTTP ${res.status}`);
          return;
        }
        if (typeof Swal !== "undefined") Swal.close();
        renderMembersModalBody(data);
        membersModal.classList.add("open");
        if (memberEmailInput) {
          memberEmailInput.value = "";
          memberEmailInput.focus();
        }
      } catch (err) {
        await swalAlert("error", "Gagal Memuat Karyawan", err.message);
      }
    }

    addMemberForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (!currentMembersWsId || !memberEmailInput) return;
      const email = memberEmailInput.value.trim();
      if (!email) return;

      swalLoading("Menambahkan Karyawan...", `Menambahkan ${email} ke workspace...`);
      try {
        const res = await fetch(`${window.__TEBAR_WORKSPACE_UPDATE_BASE__}/${encodeURIComponent(currentMembersWsId)}/members`, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({ email })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
          await swalAlert("error", "Gagal Menambahkan Karyawan", firstErr || data?.message || `HTTP ${res.status}`);
          return;
        }
        memberEmailInput.value = "";
        if (typeof Swal !== "undefined") Swal.close();
        renderMembersModalBody(data);
        const ws = workspaces.find((w) => w.id === currentMembersWsId);
        if (ws) {
          ws.members_count = Array.isArray(data.members) ? data.members.length : 0;
          renderWorkspaceTable();
        }
        showToast("Karyawan berhasil ditambahkan ke workspace.", "success");
      } catch (err) {
        await swalAlert("error", "Gagal Menambahkan Karyawan", err.message);
      }
    });

    // Override createMultiselectFilter counts slightly via custom filter if needed:
    const openBtn = document.getElementById("btn-open-filter");
    const badgeEl = document.getElementById("filter-count-badge");
    const chipsEl = document.getElementById("active-filter-chips");
    const modal = document.getElementById("multiselect-filter-modal");
    const sectionsEl = document.getElementById("filter-modal-sections");
    const closeBtn = document.getElementById("btn-close-filter-modal");
    const cancelBtn = document.getElementById("btn-cancel-filter");
    const resetBtn = document.getElementById("btn-reset-filters");
    const applyBtn = document.getElementById("btn-apply-filter");

    let draftFlags = [];

    function syncWsFilterIndicators() {
      const count = wsState.flags.length;
      if (badgeEl) {
        badgeEl.textContent = String(count);
        badgeEl.hidden = count === 0;
      }
      if (openBtn) openBtn.classList.toggle("has-filters", count > 0);
      if (chipsEl) {
        if (count === 0) {
          chipsEl.innerHTML = "";
          chipsEl.hidden = true;
        } else {
          chipsEl.hidden = false;
          chipsEl.innerHTML = wsState.flags
            .map((val) => {
              const opt = WS_FILTER_OPTIONS.find((o) => o.key === val);
              return `<button type="button" class="active-chip" data-remove-ws-flag="${escapeHtml(val)}">
                  <span>Status: ${escapeHtml(opt ? opt.label : val)}</span>
                  <span aria-hidden="true">&times;</span>
                </button>`;
            })
            .join("");
          chipsEl.querySelectorAll("[data-remove-ws-flag]").forEach((btn) => {
            btn.addEventListener("click", () => {
              const v = btn.getAttribute("data-remove-ws-flag");
              wsState.flags = wsState.flags.filter((f) => f !== v);
              syncWsFilterIndicators();
              renderWorkspaceTable();
            });
          });
        }
      }
    }

    function renderWsModal() {
      if (!sectionsEl) return;
      const optionsHtml = WS_FILTER_OPTIONS
        .map((opt) => {
          const cnt = workspaces.filter((w) => w.filter_flags.includes(opt.key)).length;
          const isChecked = draftFlags.includes(opt.key);
          return `
            <label class="filter-check-pill ${isChecked ? "checked" : ""}">
              <input type="checkbox" value="${escapeHtml(opt.key)}" ${isChecked ? "checked" : ""} />
              <span>${escapeHtml(opt.label)}</span>
              <span class="filter-check-count">${cnt}</span>
            </label>
          `;
        })
        .join("");

      sectionsEl.innerHTML = `
        <div class="filter-modal-section">
          <div class="filter-section-head">
            <span class="filter-section-title">Status Workspace</span>
            <button type="button" class="filter-clear-link" id="btn-clear-ws-flags">Kosongkan</button>
          </div>
          <div class="filter-options-grid">${optionsHtml}</div>
        </div>
      `;

      sectionsEl.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
        cb.addEventListener("change", () => {
          const set = new Set(draftFlags);
          if (cb.checked) set.add(cb.value);
          else set.delete(cb.value);
          draftFlags = Array.from(set);
          cb.closest(".filter-check-pill")?.classList.toggle("checked", cb.checked);
        });
      });

      document.getElementById("btn-clear-ws-flags")?.addEventListener("click", () => {
        draftFlags = [];
        renderWsModal();
      });
    }

    if (openBtn && modal) {
      openBtn.addEventListener("click", () => {
        draftFlags = wsState.flags.slice();
        renderWsModal();
        modal.classList.add("open");
      });
      closeBtn?.addEventListener("click", () => modal.classList.remove("open"));
      cancelBtn?.addEventListener("click", () => modal.classList.remove("open"));
      modal.addEventListener("click", (e) => {
        if (e.target === modal) modal.classList.remove("open");
      });
      resetBtn?.addEventListener("click", () => {
        draftFlags = [];
        wsState.flags = [];
        modal.classList.remove("open");
        syncWsFilterIndicators();
        renderWorkspaceTable();
      });
      applyBtn?.addEventListener("click", () => {
        wsState.flags = draftFlags.slice();
        modal.classList.remove("open");
        syncWsFilterIndicators();
        renderWorkspaceTable();
      });
    }

    document.getElementById("search-workspace")?.addEventListener("input", (e) => {
      wsState.search = e.target.value;
      renderWorkspaceTable();
    });

    document.addEventListener("click", (e) => {
      const menu = document.getElementById("ws-action-menu");
      if (menu && menu.classList.contains("open") && !menu.contains(e.target)) {
        closeWsDropdown();
      }
    });
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") closeWsDropdown();
    });
    window.addEventListener("resize", closeWsDropdown);
    document.querySelector(".app-main")?.addEventListener("scroll", closeWsDropdown, { passive: true });

    syncWsFilterIndicators();
    renderWorkspaceTable();
  }

  /* ========================================================================
     Dedicated /posts/bulk Page — Bulk Post AI & Interval Scheduler
     ======================================================================== */
  function initBulkPostPage() {
    const root = document.getElementById("bulk-post-app");
    if (!root) return;

    const availAccounts = Array.isArray(payload.accounts) ? payload.accounts : [];
    const platformPillsEl = document.getElementById("bulk-platform-pills");
    const accountsGridEl = document.getElementById("bulk-accounts-grid");
    const distModeEl = document.getElementById("bulk-dist-mode");
    const platformImageModeEl = document.getElementById("bulk-platform-image-mode");
    const distSummaryEl = document.getElementById("bulk-dist-summary");
    const dynamicTableEl = document.getElementById("bulk-dynamic-table");
    const addColBtn = document.getElementById("btn-bulk-add-col");
    const addRowBtn = document.getElementById("btn-bulk-add-row");
    const excelInput = document.getElementById("bulk-excel-input");
    const colFileInput = document.getElementById("bulk-col-file-input");
    const colImportPopover = document.getElementById("bulk-col-import-popover");
    const colImportTitle = document.getElementById("bulk-col-import-title");
    const colPasteTextarea = document.getElementById("bulk-col-paste-text");
    const colSkipHeaderCb = document.getElementById("bulk-col-import-skip-header");
    const colAppendCb = document.getElementById("bulk-col-import-append");
    const excelHasHeader = document.getElementById("bulk-excel-has-header");
    const excelBadge = document.getElementById("bulk-excel-badge");
    const combineModeEl = document.getElementById("bulk-data-combine-mode");
    const tokenHintEl = document.getElementById("bulk-token-hint");
    const templateTabsEl = document.getElementById("bulk-template-tabs");
    const templateCustomWrap = document.getElementById("bulk-template-custom-wrap");
    const templateCustomLabel = document.getElementById("bulk-template-custom-label");
    const templateCustomSwitch = document.getElementById("bulk-template-custom-switch");
    const filenameScopeBadge = document.getElementById("bulk-filename-scope-badge");
    const limitTextEl = document.getElementById("bulk-platform-limit-text");
    const limitBadgeTitle = document.getElementById("bulk-limit-badge-title");
    const limitBadgeDesc = document.getElementById("bulk-limit-badge-desc");
    const limitBadgeHash = document.getElementById("bulk-limit-badge-hash");
    const formsTitleEl = document.getElementById("bulk-forms-title");
    const formsDescEl = document.getElementById("bulk-forms-desc");
    const formsHashEl = document.getElementById("bulk-forms-hash");
    const filenamePromptEl = document.getElementById("bulk-filename-prompt");
    const estDataCountEl = document.getElementById("est-data-count");
    const estSpintaxCountEl = document.getElementById("est-spintax-count");
    const estTotalContentsEl = document.getElementById("est-total-contents");
    const estBreakdownNoteEl = document.getElementById("est-breakdown-note");
    const refDropzone = document.getElementById("bulk-ref-dropzone");
    const refEmptyWrap = document.getElementById("bulk-ref-empty");
    const refInput = document.getElementById("bulk-ref-input");
    const refStatus = document.getElementById("bulk-ref-status");
    const refPreviewWrap = document.getElementById("bulk-ref-preview-wrap");
    const refPreviewImg = document.getElementById("bulk-ref-preview");
    const refChangeBtn = document.getElementById("btn-bulk-ref-change");
    const refClearBtn = document.getElementById("btn-bulk-ref-clear");
    const overlayInput = document.getElementById("bulk-overlay-input");
    const overlayStatus = document.getElementById("bulk-overlay-status");
    const optionBFields = document.getElementById("bulk-option-b-fields");
    const startAtEl = document.getElementById("bulk-start-at");
    const bulkAutoDeleteEl = document.getElementById("bulk-auto-delete-policy");
    const intervalValEl = document.getElementById("bulk-interval-val");
    const intervalMaxWrap = document.getElementById("bulk-interval-max-wrap");
    const intervalMaxEl = document.getElementById("bulk-interval-max");
    const intervalRandomEl = document.getElementById("bulk-interval-random");
    const intervalMinLabel = document.getElementById("bulk-interval-min-label");
    const intervalUnitEl = document.getElementById("bulk-interval-unit");
    const scheduleScopeEl = document.getElementById("bulk-schedule-scope");
    const prepareBtn = document.getElementById("btn-bulk-prepare");
    const uploadBulkImagesBtn = document.getElementById("btn-bulk-upload-images");
    const selectBulkGalleryBtn = document.getElementById("btn-bulk-select-gallery");
    const manualSingleInput = document.getElementById("bulk-manual-single-input");
    const manualBulkInput = document.getElementById("bulk-manual-bulk-input");
    const generateBtn = document.getElementById("btn-bulk-generate");
    const publishAllBtn = document.getElementById("btn-bulk-publish-all");
    let pendingSingleUploadUid = null;
    let manualAssetId = null;
    const progressWrap = document.getElementById("bulk-progress-wrap");
    const progressLabel = document.getElementById("bulk-progress-label");
    const progressCount = document.getElementById("bulk-progress-count");
    const progressFill = document.getElementById("bulk-progress-fill");
    const errorBox = document.getElementById("bulk-error-box");
    const previewTbody = document.getElementById("bulk-preview-tbody");
    const previewSub = document.getElementById("bulk-preview-sub");

    const selectedPlatforms = new Set();
    const selectedAccountIds = new Set();
    const expandedRows = new Set();
    let currentStep = 1;
    const totalSteps = 5;

    const STEP_HINTS = {
      1: "Pilih platform & akun tujuan agar pembagian konten dihitung otomatis.",
      2: "Atur data kata kunci kolom & variasi spintax judul, deskripsi, dan hashtag.",
      3: "Upload gambar acuan, pilih Opsi A/B, dan tentukan format nama file.",
      4: "Tentukan jam mulai terbit dan interval waktu antar postingan.",
      5: "Pilih Generate per baris (satuan) atau klik Generate Semua, lalu jadwalkan ke Tebar."
    };

    function syncPreviewQueueOnEnter() {
      const planned = buildPlannedAssignments();
      if (planned.length === 0) return;
      if (batchItems.length === 0 || batchItems.every((it) => it.status === "pending")) {
        const editedByUid = new Map(
          batchItems
            .filter((it) => it._editedTitle || it._editedCaption || it._editedFilename)
            .map((it) => [it.uid, it])
        );
        batchItems = planned.map((item) => {
          const prev = editedByUid.get(item.uid);
          if (!prev) return item;
          if (prev._editedTitle) {
            item.title = prev.title;
            item._editedTitle = true;
          }
          if (prev._editedCaption) {
            item.caption = prev.caption;
            item._editedCaption = true;
          }
          if (prev._editedFilename) {
            item.filename = prev.filename;
            item._editedFilename = true;
          }
          return item;
        });
        renderBatchPreviewTable();
      }
    }

    function goToBulkStep(step, skipSync = false) {
      currentStep = Math.max(1, Math.min(totalSteps, Number(step) || 1));
      root.querySelectorAll("[data-bulk-step-panel]").forEach((panel) => {
        const panelStep = Number(panel.getAttribute("data-bulk-step-panel"));
        panel.hidden = panelStep !== currentStep;
      });
      root.querySelectorAll("[data-bulk-step-btn]").forEach((btn) => {
        const btnStep = Number(btn.getAttribute("data-bulk-step-btn"));
        const isActive = btnStep === currentStep;
        btn.classList.toggle("is-active", isActive);
        btn.setAttribute("aria-selected", isActive ? "true" : "false");
      });
      const stepBadgeEl = document.getElementById("bulk-wizard-step-badge");
      const stepHintEl = document.getElementById("bulk-wizard-step-hint");
      const prevBtn = document.getElementById("btn-bulk-prev-step");
      const nextBtn = document.getElementById("btn-bulk-next-step");
      if (stepBadgeEl) stepBadgeEl.textContent = `Langkah ${currentStep} / ${totalSteps}`;
      if (stepHintEl) stepHintEl.textContent = STEP_HINTS[currentStep] || "";
      if (prevBtn) prevBtn.hidden = currentStep <= 1;
      if (nextBtn) {
        nextBtn.hidden = currentStep >= totalSteps;
        nextBtn.textContent = `Lanjut ke Langkah ${currentStep + 1} →`;
      }
      if (currentStep === 5 && !skipSync) {
        syncPreviewQueueOnEnter();
      }
      document.getElementById("bulk-wizard-main")?.scrollIntoView({ behavior: "smooth", block: "start" });
    }

    let importedRawPayload = null;
    let activeImportColIdx = null;
    let dataColumns = [
      { token: "kata_kunci" },
      { token: "kota" },
      { token: "kolom_3" },
      { token: "kolom_4" },
      { token: "kolom_5" }
    ];
    let dataGridRows = [
      ["Jersey Futsal Custom", "Malang", "", "", ""],
      ["Seragam Kerja PDH", "Surabaya", "", "", ""],
      ["Kaos Polo Komunitas", "Bandung", "", "", ""],
      ["", "", "", "", ""],
      ["", "", "", "", ""]
    ];
    const BULK_PLATFORM_LIMITS = {
      default: { label: "Default", maxTitle: 100, maxDesc: 2200, maxHashtags: 30, note: "Default: IG 2.200 kar / 30 tag · Threads 500 kar · TikTok 2.200 kar · X 280 kar" },
      instagram: { label: "Instagram", maxTitle: 120, maxDesc: 2200, maxHashtags: 30, note: "Instagram: Maks 2.200 karakter · Maks 30 hashtag · Maks 20 mention" },
      facebook: { label: "Facebook Page", maxTitle: 200, maxDesc: 63206, maxHashtags: 30, note: "Facebook Page: Maks 63.206 karakter · 1–10 foto atau 1 video" },
      threads: { label: "Threads", maxTitle: 120, maxDesc: 500, maxHashtags: 3, note: "Threads: Maks 500 karakter · Disarankan maks 3 hashtag (gunakan topic tag)" },
      tiktok: { label: "TikTok", maxTitle: 90, maxDesc: 2200, maxHashtags: 30, note: "TikTok: Judul foto maks 90 kar · Caption maks 2.200 kar" },
      youtube: { label: "YouTube", maxTitle: 100, maxDesc: 5000, maxHashtags: 30, note: "YouTube: Judul wajib 1–100 kar (tanpa < >) · Deskripsi maks 5.000 kar" },
      linkedin: { label: "LinkedIn", maxTitle: 150, maxDesc: 3000, maxHashtags: 5, note: "LinkedIn: Maks 3.000 karakter · Disarankan maks 5 hashtag profesional" },
      linkedin_page: { label: "LinkedIn Page", maxTitle: 150, maxDesc: 3000, maxHashtags: 5, note: "LinkedIn Page: Maks 3.000 karakter · Disarankan maks 5 hashtag" },
      pinterest: { label: "Pinterest", maxTitle: 100, maxDesc: 800, maxHashtags: 30, note: "Pinterest: Judul Pin maks 100 kar · Deskripsi maks 800 kar" },
      x: { label: "X", maxTitle: 80, maxDesc: 280, maxHashtags: 3, note: "X: Maks 280 karakter berbobot termasuk hashtag · Maks 3 hashtag" },
      telegram: { label: "Telegram", maxTitle: 120, maxDesc: 1024, maxHashtags: 10, note: "Telegram: Maks 1.024 karakter bila ada media" },
      discord: { label: "Discord", maxTitle: 120, maxDesc: 2000, maxHashtags: 10, note: "Discord: Maks 2.000 karakter" }
    };

    let activeTemplateTab = "default";
    const defaultTemplateState = {
      titles: [
        "Promo {kata_kunci} Terbaik di {kota}",
        "Diskon Spesial {kata_kunci} Pilihan {kota}"
      ],
      descriptions: [
        "Halo Kak, sedang mencari {kata_kunci} berkualitas di area {kota}? Konsultasi dan pemesanan langsung ke WA 0812-3456-7890.",
        "Hai Sahabat! Butuh {kata_kunci} terbaik wilayah {kota}? Hubungi WA 0812-3456-7890 sekarang untuk pengiriman cepat."
      ],
      hashtags: [
        "#{kata_kunci} #{kota} #promo",
        "#{kata_kunci} #{kota} #diskon #terbaru"
      ],
      filename: filenamePromptEl?.value || ""
    };
    const platformTemplates = {}; // { [platform]: { custom: false, titles: [], descriptions: [], hashtags: [], filename: "" } }
    let refFileObj = null;
    let overlayFileObj = null;
    let uploadedAssetInfo = null; // { asset_id, reference_file, overlay_file }
    let batchItems = []; // generated items state
    let isBusy = false;

    // Default start datetime = next full hour in local time
    if (startAtEl && !startAtEl.value) {
      const now = new Date();
      now.setMinutes(0, 0, 0);
      now.setHours(now.getHours() + 1);
      const pad = (n) => String(n).padStart(2, "0");
      startAtEl.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
    }

    const platformMap = new Map();
    availAccounts.forEach((acc) => {
      if (!platformMap.has(acc.platform)) {
        platformMap.set(acc.platform, { key: acc.platform, label: acc.platform_label, css: acc.platform_css });
        selectedPlatforms.add(acc.platform);
      }
      if (!acc.is_expired) selectedAccountIds.add(acc.id);
    });

    function showBulkError(msg) {
      if (!errorBox) return;
      errorBox.textContent = msg || "";
      errorBox.hidden = !msg;
    }

    function setProgress(show, label, done, total) {
      if (!progressWrap) return;
      progressWrap.hidden = !show;
      if (progressLabel) progressLabel.textContent = label || "Memproses...";
      if (progressCount) progressCount.textContent = `${done}/${total}`;
      if (progressFill) {
        const pct = total > 0 ? Math.round((done / total) * 100) : 0;
        progressFill.style.width = `${pct}%`;
      }
    }

    function renderPlatformAndAccounts() {
      if (platformPillsEl) {
        if (platformMap.size === 0) {
          platformPillsEl.innerHTML = `<span style="font-size:12.5px;color:var(--muted-text);">Belum ada platform/akun tertaut. <a href="/akun/" style="color:var(--primary);font-weight:600;">Hubungkan akun</a></span>`;
        } else {
          platformPillsEl.innerHTML = Array.from(platformMap.values())
            .map((p) => `
              <button type="button" class="bulk-platform-chip ${selectedPlatforms.has(p.key) ? "active" : ""}" data-bulk-plat="${escapeHtml(p.key)}">
                <span class="composer-tab-icon ${escapeHtml(p.css)}">${platformIcon(p.key)}</span>
                <span>${escapeHtml(p.label)}</span>
              </button>`)
            .join("");

          platformPillsEl.querySelectorAll("[data-bulk-plat]").forEach((btn) => {
            btn.addEventListener("click", () => {
              const p = btn.getAttribute("data-bulk-plat");
              if (!p) return;
              if (selectedPlatforms.has(p)) {
                selectedPlatforms.delete(p);
                availAccounts.filter((a) => a.platform === p).forEach((a) => selectedAccountIds.delete(a.id));
              } else {
                selectedPlatforms.add(p);
                availAccounts.filter((a) => a.platform === p).forEach((a) => selectedAccountIds.add(a.id));
              }
              renderPlatformAndAccounts();
            });
          });
        }
      }

      if (accountsGridEl) {
        const visibleAccounts = availAccounts.filter((a) => selectedPlatforms.has(a.platform));
        if (visibleAccounts.length === 0) {
          accountsGridEl.innerHTML = `<div style="grid-column:1/-1;padding:14px;border:1px dashed var(--border);border-radius:8px;font-size:12px;color:var(--muted-text);text-align:center;">Pilih minimal 1 platform di atas untuk menampilkan akunnya.</div>`;
        } else {
          accountsGridEl.innerHTML = visibleAccounts
            .map((acc) => {
              const checked = selectedAccountIds.has(acc.id);
              return `
                <label class="target-account-pill ${checked ? "checked" : ""}">
                  <input type="checkbox" value="${escapeHtml(acc.id)}" ${checked ? "checked" : ""} />
                  <div class="akun-avatar-wrap" style="width:32px;height:32px;">
                    <div class="akun-avatar" style="width:32px;height:32px;">
                      <img src="${escapeHtml(acc.avatar_url)}" alt="${escapeHtml(acc.display_name)}" onerror="this.onerror=null;this.src='${escapeHtml(acc.fallback_avatar)}';" />
                    </div>
                    <span class="avatar-platform-badge ${escapeHtml(acc.platform_css)}" style="width:16px;height:16px;">${platformIcon(acc.platform)}</span>
                  </div>
                  <div style="min-width:0;flex:1;">
                    <div style="font-size:12.5px;font-weight:600;color:var(--foreground);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(acc.display_name)}</div>
                    <div style="font-family:var(--font-mono);font-size:11px;color:var(--muted-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(acc.username)} &middot; ${escapeHtml(acc.platform_label)}</div>
                  </div>
                </label>`;
            })
            .join("");

          accountsGridEl.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
            cb.addEventListener("change", () => {
              if (cb.checked) selectedAccountIds.add(cb.value);
              else selectedAccountIds.delete(cb.value);
              cb.closest(".target-account-pill")?.classList.toggle("checked", cb.checked);
              updateDistributionSummary();
            });
          });
        }
      }

      updateDistributionSummary();
    }

    function getSelectedTargetAccounts() {
      return availAccounts.filter((a) => selectedPlatforms.has(a.platform) && selectedAccountIds.has(a.id));
    }

    function countSpintaxPermutations(text) {
      if (!text) return 1;
      let expr = String(text);
      const innerPattern = /\{([^{}]*\|[^{}]*)\}/g;
      // Evaluate bottom-up replacing spintax groups with numeric branch counts via marker __N__
      let guard = 0;
      let total = 1;
      // Flatten recursively by computing product of leaf branch sums
      function evalSegment(str) {
        let out = 1;
        let i = 0;
        while (i < str.length) {
          if (str[i] === "{") {
            let depth = 1;
            let j = i + 1;
            const branchStarts = [j];
            while (j < str.length && depth > 0) {
              if (str[j] === "{") depth++;
              else if (str[j] === "}") depth--;
              else if (str[j] === "|" && depth === 1) branchStarts.push(j + 1);
              j++;
            }
            if (depth === 0 && branchStarts.length > 1) {
              let branchSum = 0;
              for (let b = 0; b < branchStarts.length; b++) {
                const start = branchStarts[b];
                const end = b + 1 < branchStarts.length ? branchStarts[b + 1] - 1 : j - 1;
                branchSum += evalSegment(str.slice(start, end));
              }
              out = Math.min(9999999, out * Math.max(1, branchSum));
              i = j;
              continue;
            }
          }
          i++;
        }
        return out;
      }
      if (guard < 1 && innerPattern.test(expr)) {
        total = evalSegment(expr);
      }
      return total;
    }

    function colIndexToLetter(idx) {
      let n = idx;
      let letters = "";
      while (n >= 0) {
        letters = String.fromCharCode((n % 26) + 65) + letters;
        n = Math.floor(n / 26) - 1;
      }
      return letters;
    }

    function getActiveColumnIndices() {
      return dataColumns
        .map((_, idx) => idx)
        .filter((idx) => getColumnNonEmptyValues(idx).length > 0);
    }

    function getColumnNonEmptyValues(colIdx) {
      return dataGridRows
        .map((r) => String(r[colIdx] || "").trim())
        .filter(Boolean);
    }

    function getEffectiveDataMeta() {
      const mode = combineModeEl?.value || "cartesian";
      const safetyCap = 2000;

      if (mode === "cartesian") {
        const factorCounts = [];
        const activeColValues = dataColumns.map((_, cIdx) => {
          const vals = getColumnNonEmptyValues(cIdx);
          if (vals.length > 0) {
            factorCounts.push(vals.length);
            return vals;
          }
          return null;
        });

        const hasAnyData = activeColValues.some((v) => v !== null);
        if (!hasAnyData) {
          return { rows: [], rawTotal: 0, factorCounts: [], mode };
        }

        let rawTotal = 1;
        const factorLists = activeColValues.map((vals) => {
          if (vals === null) return [""];
          rawTotal *= vals.length;
          return vals;
        });

        let combos = [[]];
        for (const list of factorLists) {
          const next = [];
          for (const prefix of combos) {
            for (const val of list) {
              next.push([...prefix, val]);
              if (next.length >= safetyCap) break;
            }
            if (next.length >= safetyCap) break;
          }
          combos = next;
        }
        return { rows: combos, rawTotal, factorCounts, mode };
      }

      if (mode === "rows_cycle") {
        const colLists = dataColumns.map((_, cIdx) => getColumnNonEmptyValues(cIdx));
        const rawTotal = colLists.reduce((mx, list) => Math.max(mx, list.length), 0);
        if (rawTotal === 0) {
          return { rows: [], rawTotal: 0, factorCounts: [], mode };
        }
        const rows = [];
        for (let i = 0; i < rawTotal; i++) {
          rows.push(colLists.map((list) => (list.length > 0 ? list[i % list.length] : "")));
        }
        return { rows, rawTotal, factorCounts: [], mode };
      }

      const activeRows = dataGridRows.filter((r) => r.some((cell) => String(cell || "").trim() !== ""));
      return {
        rows: activeRows,
        rawTotal: activeRows.length,
        factorCounts: [],
        mode
      };
    }

    function getEffectiveDataRows() {
      return getEffectiveDataMeta().rows;
    }

    function getAvailableTemplatePlatforms() {
      if (platformMap.size > 0) {
        return Array.from(platformMap.values());
      }
      return [
        { key: "instagram", label: "Instagram", css: "plat-instagram" },
        { key: "threads", label: "Threads", css: "plat-threads" },
        { key: "tiktok", label: "TikTok", css: "plat-tiktok" },
        { key: "facebook", label: "Facebook", css: "plat-facebook" },
        { key: "youtube", label: "YouTube", css: "plat-youtube" },
        { key: "linkedin", label: "LinkedIn", css: "plat-linkedin" },
        { key: "pinterest", label: "Pinterest", css: "plat-pinterest" },
        { key: "x", label: "X", css: "plat-x" }
      ];
    }

    function cloneTemplateArray(arr) {
      return Array.isArray(arr) && arr.length > 0 ? arr.map((s) => String(s)) : [""];
    }

    function ensurePlatformTemplateState(platKey) {
      if (!platformTemplates[platKey]) {
        platformTemplates[platKey] = {
          custom: false,
          titles: cloneTemplateArray(defaultTemplateState.titles),
          descriptions: cloneTemplateArray(defaultTemplateState.descriptions),
          hashtags: cloneTemplateArray(defaultTemplateState.hashtags),
          filename: defaultTemplateState.filename
        };
      }
      return platformTemplates[platKey];
    }

    function getEffectiveTemplateForPlatform(platKey) {
      const custom = platformTemplates[platKey];
      if (custom && custom.custom) {
        return {
          titles: cloneTemplateArray(custom.titles),
          descriptions: cloneTemplateArray(custom.descriptions),
          hashtags: cloneTemplateArray(custom.hashtags),
          filename: custom.filename
        };
      }
      return defaultTemplateState;
    }

    function countHashtagsInText(str) {
      const s = String(str || "").trim();
      if (!s) return 0;
      const hashMatches = s.match(/#[^\s#]+/g);
      if (hashMatches) return hashMatches.length;
      return s.split(/[\s,]+/).filter(Boolean).length;
    }

    function computeVariantPermutations(tpl) {
      const sumGroup = (arr) => {
        const list = (arr || []).filter((x) => String(x || "").trim() !== "");
        if (list.length === 0) return 1;
        return list.reduce((acc, item) => acc + countSpintaxPermutations(item), 0);
      };
      return Math.min(9999999, sumGroup(tpl.titles) * sumGroup(tpl.descriptions) * sumGroup(tpl.hashtags));
    }

    function renderVariantColumnForms(containerEl, list, bucketKey, maxLimit, isHashtagCol, isEditable, limitObj) {
      if (!containerEl) return;
      containerEl.innerHTML = list
        .map((val, idx) => {
          const count = isHashtagCol ? countHashtagsInText(val) : String(val || "").length;
          const unit = isHashtagCol ? "tag" : "kar";
          const isOver = count > maxLimit;
          return `
            <div class="bulk-variant-item" data-readonly="${isEditable ? "false" : "true"}">
              <div class="bulk-variant-item-head">
                <span class="bulk-variant-idx">#${idx + 1}</span>
                <div style="display:flex;align-items:center;gap:6px;">
                  <span class="bulk-var-count-badge ${isOver ? "over" : ""}" data-var-badge="${bucketKey}-${idx}">${count}/${maxLimit} ${unit}</span>
                  ${isEditable && list.length > 1 ? `<button type="button" class="bulk-mini-del" data-del-var="${bucketKey}:${idx}" title="Hapus variasi">&times;</button>` : ""}
                </div>
              </div>
              <textarea class="bulk-variant-input" data-var-bucket="${bucketKey}" data-var-idx="${idx}" ${isEditable ? "" : "readonly"} placeholder="Tulis variasi ${bucketKey} #${idx + 1}...">${escapeHtml(val)}</textarea>
            </div>`;
        })
        .join("");

      containerEl.querySelectorAll("[data-var-bucket]").forEach((ta) => {
        ta.addEventListener("input", () => {
          const b = ta.getAttribute("data-var-bucket");
          const i = Number(ta.getAttribute("data-var-idx"));
          const state = activeTemplateTab === "default" ? defaultTemplateState : ensurePlatformTemplateState(activeTemplateTab);
          if (state[b]) {
            state[b][i] = ta.value;
          }
          const badge = containerEl.querySelector(`[data-var-badge="${b}-${i}"]`);
          if (badge) {
            const c = b === "hashtags" ? countHashtagsInText(ta.value) : ta.value.length;
            const lim = b === "titles" ? limitObj.maxTitle : b === "hashtags" ? limitObj.maxHashtags : limitObj.maxDesc;
            badge.textContent = `${c}/${lim} ${b === "hashtags" ? "tag" : "kar"}`;
            badge.classList.toggle("over", c > lim);
          }
          updateDistributionSummary();
        });
      });

      containerEl.querySelectorAll("[data-del-var]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const [b, idxStr] = (btn.getAttribute("data-del-var") || "").split(":");
          const idx = Number(idxStr);
          const state = activeTemplateTab === "default" ? defaultTemplateState : ensurePlatformTemplateState(activeTemplateTab);
          if (!state[b] || state[b].length <= 1) return;
          state[b].splice(idx, 1);
          syncTemplateInputsFromActiveTab();
          updateDistributionSummary();
        });
      });
    }

    function syncTemplateInputsFromActiveTab() {
      const limitObj = BULK_PLATFORM_LIMITS[activeTemplateTab] || BULK_PLATFORM_LIMITS.default;
      const isDefault = activeTemplateTab === "default";
      const state = isDefault ? defaultTemplateState : ensurePlatformTemplateState(activeTemplateTab);
      const isEditable = isDefault || Boolean(state.custom);
      const viewTpl = isDefault ? defaultTemplateState : (state.custom ? state : defaultTemplateState);

      if (limitTextEl) limitTextEl.textContent = limitObj.note;
      if (limitBadgeTitle) limitBadgeTitle.textContent = `Maks ${limitObj.maxTitle} kar`;
      if (limitBadgeDesc) limitBadgeDesc.textContent = `Maks ${limitObj.maxDesc.toLocaleString("id-ID")} kar`;
      if (limitBadgeHash) limitBadgeHash.textContent = `Maks ${limitObj.maxHashtags} tag`;

      if (isDefault) {
        if (templateCustomWrap) templateCustomWrap.hidden = true;
        if (filenameScopeBadge) filenameScopeBadge.textContent = "Template: Default";
      } else {
        const platInfo = getAvailableTemplatePlatforms().find((p) => p.key === activeTemplateTab);
        if (templateCustomWrap) templateCustomWrap.hidden = false;
        if (templateCustomLabel) templateCustomLabel.textContent = `Khusus ${platInfo?.label || activeTemplateTab}`;
        if (templateCustomSwitch) templateCustomSwitch.checked = Boolean(state.custom);
        if (filenameScopeBadge) {
          filenameScopeBadge.textContent = state.custom
            ? `Template: ${platInfo?.label || activeTemplateTab} (Khusus)`
            : `Template: ${platInfo?.label || activeTemplateTab} (Ikut Default)`;
        }
      }

      ["btn-add-var-title", "btn-add-var-desc", "btn-add-var-hash"].forEach((id) => {
        const b = document.getElementById(id);
        if (b) b.disabled = !isEditable;
      });

      renderVariantColumnForms(formsTitleEl, viewTpl.titles, "titles", limitObj.maxTitle, false, isEditable, limitObj);
      renderVariantColumnForms(formsDescEl, viewTpl.descriptions, "descriptions", limitObj.maxDesc, false, isEditable, limitObj);
      renderVariantColumnForms(formsHashEl, viewTpl.hashtags, "hashtags", limitObj.maxHashtags, true, isEditable, limitObj);

      if (filenamePromptEl) {
        filenamePromptEl.readOnly = !isEditable;
        filenamePromptEl.value = viewTpl.filename || "";
      }
    }

    function renderTemplateTabsBar() {
      if (!templateTabsEl) return;
      const plats = getAvailableTemplatePlatforms();
      let html = `<button type="button" class="composer-tab-btn ${activeTemplateTab === "default" ? "active" : ""}" data-tpl-tab="default">Default (Semua)</button>`;
      html += plats
        .map((p) => {
          const st = ensurePlatformTemplateState(p.key);
          return `<button type="button" class="composer-tab-btn ${activeTemplateTab === p.key ? "active" : ""}" data-tpl-tab="${escapeHtml(p.key)}">
            <span class="composer-tab-icon ${escapeHtml(p.css)}">${platformIcon(p.key)}</span>
            <span>${escapeHtml(p.label)}</span>
            ${st.custom ? `<span class="composer-tab-dot" style="background:var(--primary);" title="Memakai template khusus"></span>` : ""}
          </button>`;
        })
        .join("");

      templateTabsEl.innerHTML = html;
      templateTabsEl.querySelectorAll("[data-tpl-tab]").forEach((btn) => {
        btn.addEventListener("click", () => {
          activeTemplateTab = btn.getAttribute("data-tpl-tab") || "default";
          renderTemplateTabsBar();
          syncTemplateInputsFromActiveTab();
          updateDistributionSummary();
        });
      });
    }

    function updateDistributionSummary() {
      const accs = getSelectedTargetAccounts();
      const meta = getEffectiveDataMeta();
      const rowCount = meta.rows.length;
      const distMode = distModeEl?.value || "round_robin_per_platform";
      const platImgMode = platformImageModeEl?.value || "same";

      const activeTpl = activeTemplateTab === "default"
        ? defaultTemplateState
        : getEffectiveTemplateForPlatform(activeTemplateTab);
      const tCount = Math.max(1, (activeTpl.titles || []).filter((s) => s.trim() !== "").length);
      const dCount = Math.max(1, (activeTpl.descriptions || []).filter((s) => s.trim() !== "").length);
      const hCount = Math.max(1, (activeTpl.hashtags || []).filter((s) => s.trim() !== "").length);
      const spintaxCount = computeVariantPermutations(activeTpl);

      const byPlat = {};
      accs.forEach((a) => {
        byPlat[a.platform_label] = (byPlat[a.platform_label] || 0) + 1;
      });
      const platKeys = Object.keys(byPlat);
      const perPlatDiff = distMode === "round_robin_per_platform" && platImgMode === "different" && platKeys.length > 0;
      const totalContents = perPlatDiff ? rowCount * platKeys.length : rowCount;
      const totalPublishTargets = accs.length === 0
        ? rowCount
        : (distMode === "round_robin_per_platform" ? rowCount * platKeys.length : rowCount);

      const activeColCount = getActiveColumnIndices().length;
      if (excelBadge) {
        excelBadge.textContent = activeColCount > 0
          ? `${activeColCount} Kolom Terisi · Kolom Kosong Diabaikan`
          : "Belum ada kolom terisi";
      }

      if (estDataCountEl) {
        if (meta.mode === "cartesian") {
          const formulaSuffix = meta.factorCounts && meta.factorCounts.length > 1
            ? ` (${meta.factorCounts.join(" × ")})`
            : "";
          estDataCountEl.textContent = `${meta.rawTotal} kombinasi${formulaSuffix}`;
        } else {
          estDataCountEl.textContent = `${rowCount} baris`;
        }
      }
      if (estSpintaxCountEl) {
        estSpintaxCountEl.textContent = spintaxCount >= 9999999
          ? "> 9.999.999 variasi"
          : `${spintaxCount.toLocaleString("id-ID")} variasi (${tCount}×${dCount}×${hCount})`;
      }
      if (estTotalContentsEl) {
        if (accs.length === 0) {
          estTotalContentsEl.textContent = `${rowCount} draf konten`;
        } else if (perPlatDiff && platKeys.length > 1) {
          estTotalContentsEl.textContent = `${totalContents} konten (${rowCount} × ${platKeys.length} platform)`;
        } else if (distMode === "round_robin_per_platform" && platKeys.length > 1) {
          estTotalContentsEl.textContent = `${totalContents} konten (${totalPublishTargets} target publish)`;
        } else {
          estTotalContentsEl.textContent = `${totalContents} konten`;
        }
      }

      const imgCountHintEl = document.getElementById("bulk-image-count-hint");
      if (imgCountHintEl) {
        imgCountHintEl.textContent = `${totalContents} gambar akan digenerate`;
      }

      const startAt = startAtEl?.value || "";
      const intervalVal = Math.max(1, Number(intervalValEl?.value || 1));
      const isRandomInterval = Boolean(intervalRandomEl?.checked);
      const intervalMax = Math.max(intervalVal, Number(intervalMaxEl?.value || intervalVal));
      const intervalUnit = intervalUnitEl?.value || "hours";
      const scope = scheduleScopeEl?.value || "per_platform";

      let finishNote = "";
      let endTimeShort = "";
      if (totalContents > 0 && startAt) {
        const lastSlot = perPlatDiff && scope === "per_platform"
          ? Math.max(0, rowCount - 1)
          : Math.max(0, totalContents - 1);
        const estPerSlot = isRandomInterval && intervalMax > intervalVal
          ? (intervalVal + intervalMax) / 2
          : intervalVal;
        const endIso = buildScheduledIso(startAt, lastSlot, estPerSlot, intervalUnit);
        if (endIso) {
          finishNote = ` · ${isRandomInterval ? "Estimasi" : "Perkiraan"} selesai: ${endIso.replace("T", " ")} WIB`;
          endTimeShort = endIso.split("T")[1] || endIso;
        }
      }

      const imageModeVal = document.querySelector('input[name="bulk_image_mode"]:checked')?.value || "option_a";
      const imageModeShort = imageModeVal === "option_b" ? "Opsi B" : "Opsi A";
      const unitLabelShort = intervalUnit === "minutes" ? "mnt" : "jam";
      const intervalDisplayShort = isRandomInterval && intervalMax > intervalVal
        ? `Acak ${intervalVal}-${intervalMax} ${unitLabelShort}`
        : `Per ${intervalVal} ${unitLabelShort}`;
      const intervalDisplayLong = isRandomInterval && intervalMax > intervalVal
        ? `Acak ${intervalVal}-${intervalMax} ${intervalUnit === "minutes" ? "Menit" : "Jam"}`
        : `Per ${intervalVal} ${intervalUnit === "minutes" ? "Menit" : "Jam"}`;

      const hudTotalEl = document.getElementById("hud-total-contents");
      const hudTargetsEl = document.getElementById("hud-targets");
      const hudDataEl = document.getElementById("hud-data-spintax");
      const hudImgEl = document.getElementById("hud-image-status");
      const hudSchedEl = document.getElementById("hud-schedule-window");

      if (hudTotalEl) {
        hudTotalEl.textContent = accs.length === 0
          ? `${rowCount} draf konten`
          : (perPlatDiff && platKeys.length > 1 ? `${totalContents} konten (${rowCount}×${platKeys.length})` : `${totalContents} konten unik`);
      }
      if (hudTargetsEl) {
        if (accs.length === 0) {
          hudTargetsEl.textContent = "0 akun dipilih";
        } else if (distMode === "round_robin_per_platform" && platKeys.length > 1) {
          hudTargetsEl.textContent = `${accs.length} akun · ${platKeys.length} plat (${totalPublishTargets} publish)`;
        } else {
          hudTargetsEl.textContent = `${accs.length} akun · ${platKeys.length} platform`;
        }
      }
      if (hudDataEl) {
        const spintaxLabel = spintaxCount >= 9999999 ? ">9,9jt" : spintaxCount.toLocaleString("id-ID");
        hudDataEl.textContent = `${rowCount} variasi · ${spintaxLabel} spintax`;
      }
      const refLabel = refFileObj?.name || uploadedAssetInfo?.reference_file || "";
      if (hudImgEl) {
        hudImgEl.textContent = refLabel ? `${refLabel} · ${imageModeShort}` : `Belum dipilih · ${imageModeShort}`;
      }
      if (hudSchedEl) {
        hudSchedEl.textContent = `${intervalDisplayShort}${endTimeShort ? ` · Selesai ${endTimeShort}` : ""}`;
      }

      const sub1 = document.getElementById("hud-step-sub-1");
      const sub2 = document.getElementById("hud-step-sub-2");
      const sub3 = document.getElementById("hud-step-sub-3");
      const sub4 = document.getElementById("hud-step-sub-4");
      const sub5 = document.getElementById("hud-step-sub-5");
      if (sub1) sub1.textContent = accs.length > 0 ? `${accs.length} akun dipilih` : "Belum dipilih";
      if (sub2) sub2.textContent = rowCount > 0 ? `${rowCount} variasi data` : "Belum ada data";
      if (sub3) sub3.textContent = refLabel || `Belum dipilih · ${imageModeShort}`;
      if (sub4) sub4.textContent = intervalDisplayLong;
      if (sub5) sub5.textContent = batchItems.length > 0 ? `${batchItems.length} item preview` : "Siap generate";

      root.querySelector('[data-bulk-step-btn="1"]')?.classList.toggle("is-ready", accs.length > 0);
      root.querySelector('[data-bulk-step-btn="2"]')?.classList.toggle("is-ready", rowCount > 0);
      root.querySelector('[data-bulk-step-btn="3"]')?.classList.toggle("is-ready", Boolean(refLabel));
      root.querySelector('[data-bulk-step-btn="4"]')?.classList.toggle("is-ready", Boolean(startAt));

      if (estBreakdownNoteEl) {
        if (rowCount === 0) {
          estBreakdownNoteEl.textContent = "Isi minimal 1 baris data di salah satu kolom di atas.";
        } else if (accs.length === 0) {
          estBreakdownNoteEl.textContent = `Menghasilkan ${rowCount} gambar & caption. Pilih platform & akun di Langkah 1 untuk target publikasi${finishNote}.`;
        } else if (perPlatDiff) {
          const perPlatParts = platKeys.map((p) => `${p}: ~${Math.ceil(rowCount / byPlat[p])} gambar/akun`);
          estBreakdownNoteEl.textContent = `Beda platform beda gambar (${rowCount} × ${platKeys.length} platform = ${totalContents} gambar unik): ${perPlatParts.join(" · ")}${finishNote}`;
        } else if (distMode === "round_robin_per_platform") {
          const perPlatParts = platKeys.map((p) => `${p}: ~${Math.ceil(rowCount / byPlat[p])}×/akun`);
          estBreakdownNoteEl.textContent = `Generate ${totalContents} gambar & ${totalContents} caption — tiap konten dipublish serentak ke ${platKeys.length} platform (${totalPublishTargets} target publish): ${perPlatParts.join(" · ")}${finishNote}`;
        } else {
          const perPlatParts = platKeys.map((p) => `${p}: ~${Math.ceil(rowCount / accs.length)} konten/akun`);
          estBreakdownNoteEl.textContent = `Generate ${totalContents} gambar & ${totalContents} caption dibagi 1 per 1 ke ${accs.length} akun: ${perPlatParts.join(" · ")}${finishNote}`;
        }
      }

      if (distSummaryEl) {
        if (accs.length === 0) {
          distSummaryEl.textContent = "Pilih minimal 1 akun tujuan untuk menghitung pembagian konten merata.";
        } else {
          const platText = Object.entries(byPlat).map(([k, v]) => `${k} (${v} akun)`).join(", ");
          if (perPlatDiff) {
            distSummaryEl.innerHTML = `<strong>Beda platform beda gambar:</strong> ${totalContents} gambar &amp; caption unik (${rowCount} data × ${platKeys.length} platform) ke: ${escapeHtml(platText)}.`;
          } else if (distMode === "round_robin_per_platform") {
            distSummaryEl.innerHTML = `<strong>Beda platform gambar sama:</strong> ${totalContents} gambar &amp; caption digenerate, tiap konten dipublish ke <strong>${platKeys.length} platform</strong> (${totalPublishTargets} target): ${escapeHtml(platText)}.`;
          } else {
            distSummaryEl.innerHTML = `<strong>${totalContents} gambar &amp; caption</strong> dibagi merata 1 per 1 (round-robin global) ke: ${escapeHtml(platText)}.`;
          }
        }
      }
    }

    function openColumnImportPopover(colIdx) {
      if (!colImportPopover) return;
      activeImportColIdx = colIdx;
      const letter = colIndexToLetter(colIdx);
      const token = dataColumns[colIdx]?.token || `kolom_${colIdx + 1}`;
      if (colImportTitle) colImportTitle.textContent = `Import ke Kolom ${letter} (${token})`;
      if (colPasteTextarea) colPasteTextarea.value = getColumnNonEmptyValues(colIdx).join("\n");
      colImportPopover.hidden = false;
      colPasteTextarea?.focus();
    }

    function applyValuesToSingleColumn(colIdx, newValues, appendMode) {
      const cleaned = newValues.map((v) => String(v || "").trim()).filter(Boolean);
      const existing = appendMode ? getColumnNonEmptyValues(colIdx) : [];
      const merged = appendMode ? [...existing, ...cleaned] : cleaned;

      // Ensure grid has enough rows for merged values while preserving other columns untouched
      const neededRows = Math.max(dataGridRows.length, merged.length, 5);
      while (dataGridRows.length < neededRows) {
        dataGridRows.push(Array.from({ length: dataColumns.length }, () => ""));
      }

      for (let r = 0; r < dataGridRows.length; r++) {
        dataGridRows[r][colIdx] = merged[r] !== undefined ? merged[r] : "";
      }

      renderDynamicDataTable();
    }

    function renderDynamicDataTable() {
      if (!dynamicTableEl) return;

      const headCols = dataColumns
        .map((col, cIdx) => {
          const letter = colIndexToLetter(cIdx);
          const count = getColumnNonEmptyValues(cIdx).length;
          return `
            <th>
              <div class="bulk-excel-col-bar">
                <span>
                  <span class="bulk-excel-col-letter">${escapeHtml(letter)}</span>
                  <span class="bulk-excel-col-count">(${count})</span>
                </span>
                <span class="bulk-col-actions-mini">
                  <button type="button" class="bulk-col-import-btn" data-col-import="${cIdx}" title="Import / Paste ke Kolom ${escapeHtml(letter)}">Import</button>
                  ${dataColumns.length > 1 ? `<button type="button" class="bulk-mini-del" data-del-col="${cIdx}" title="Hapus kolom ${escapeHtml(letter)}">&times;</button>` : ""}
                </span>
              </div>
              <input type="text" class="bulk-col-token-input" data-col-token="${cIdx}" value="${escapeHtml(col.token)}" placeholder="token_${cIdx + 1}" />
            </th>`;
        })
        .join("");

      const bodyRows = dataGridRows
        .map((row, rIdx) => `
          <tr>
            <td class="bulk-excel-row-num">${rIdx + 1}</td>
            ${dataColumns.map((col, cIdx) => `
              <td>
                <input type="text" class="bulk-cell-input" data-cell-r="${rIdx}" data-cell-c="${cIdx}" value="${escapeHtml(row[cIdx] || "")}" placeholder="${escapeHtml(col.token)}" />
              </td>`).join("")}
            <td style="width:28px;text-align:center;">
              ${dataGridRows.length > 1 ? `<button type="button" class="bulk-mini-del" data-del-row="${rIdx}" title="Hapus baris ${rIdx + 1}">&times;</button>` : ""}
            </td>
          </tr>`)
        .join("");

      dynamicTableEl.innerHTML = `
        <thead>
          <tr>
            <th class="bulk-excel-row-num">#</th>
            ${headCols}
            <th style="width:28px;"></th>
          </tr>
        </thead>
        <tbody>${bodyRows}</tbody>`;

      dynamicTableEl.querySelectorAll("[data-col-import]").forEach((btn) => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          openColumnImportPopover(Number(btn.getAttribute("data-col-import")));
        });
      });

      dynamicTableEl.querySelectorAll("[data-col-token]").forEach((inp) => {
        inp.addEventListener("input", () => {
          const idx = Number(inp.getAttribute("data-col-token"));
          const clean = inp.value.toLowerCase().replace(/[^a-z0-9_]/g, "");
          if (dataColumns[idx]) dataColumns[idx].token = clean || `col_${idx + 1}`;
          renderTokenHint();
        });
      });

      dynamicTableEl.querySelectorAll("[data-del-col]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const idx = Number(btn.getAttribute("data-del-col"));
          if (dataColumns.length <= 1) return;
          dataColumns.splice(idx, 1);
          dataGridRows.forEach((r) => r.splice(idx, 1));
          renderDynamicDataTable();
        });
      });

      dynamicTableEl.querySelectorAll("[data-cell-r]").forEach((inp) => {
        inp.addEventListener("input", () => {
          const r = Number(inp.getAttribute("data-cell-r"));
          const c = Number(inp.getAttribute("data-cell-c"));
          if (!dataGridRows[r]) dataGridRows[r] = Array.from({ length: dataColumns.length }, () => "");
          dataGridRows[r][c] = inp.value;
          const countEl = dynamicTableEl.querySelectorAll(".bulk-excel-col-count")[c];
          if (countEl) countEl.textContent = `(${getColumnNonEmptyValues(c).length})`;
          renderTokenHint();
          updateDistributionSummary();
        });
      });

      dynamicTableEl.querySelectorAll("[data-del-row]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const r = Number(btn.getAttribute("data-del-row"));
          if (dataGridRows.length <= 1) return;
          dataGridRows.splice(r, 1);
          renderDynamicDataTable();
        });
      });

      renderTokenHint();
      updateDistributionSummary();
    }

    function applyImportedExcelData() {
      if (!importedRawPayload || !Array.isArray(importedRawPayload.raw_rows)) return;
      // Keep minimum 5 columns matching Excel sheet rule
      const cols = Math.max(5, importedRawPayload.columns_count || 1);
      const hasHdr = Boolean(excelHasHeader?.checked);
      const firstRow = importedRawPayload.raw_rows[0] || [];

      dataColumns = [];
      for (let c = 0; c < cols; c++) {
        const hdrSlug = hasHdr
          ? String(firstRow[c] || "").toLowerCase().replace(/[^a-z0-9_]+/g, "_").replace(/^_|_$/g, "")
          : "";
        dataColumns.push({
          token: hdrSlug || (c === 0 ? "kata_kunci" : c === 1 ? "kota" : `kolom_${c + 1}`)
        });
      }

      const rawBody = hasHdr ? importedRawPayload.raw_rows.slice(1) : importedRawPayload.raw_rows;
      const minRows = Math.max(5, rawBody.length);
      dataGridRows = [];
      for (let r = 0; r < minRows; r++) {
        const srcRow = rawBody[r] || [];
        dataGridRows.push(Array.from({ length: cols }, (_, i) => String(srcRow[i] || "")));
      }

      renderDynamicDataTable();
    }

    function renderTokenHint() {
      if (!tokenHintEl) return;
      const activeIndices = getActiveColumnIndices();
      const pills = activeIndices.map((i) => {
        const col = dataColumns[i];
        const name = (col && col.token) ? col.token : `kolom_${i + 1}`;
        return `<span class="bulk-token-pill">{${escapeHtml(name)}}</span>`;
      }).join("");
      tokenHintEl.innerHTML = `<span>Token kolom terisi (${activeIndices.length}):</span> ${pills || `<span style="color:var(--muted-text);font-size:11.5px;">Belum ada kolom terisi</span>`} <span class="bulk-token-pill">{platform}</span> <span class="bulk-token-pill">{akun}</span> <span class="bulk-token-pill">{index}</span>`;
    }

    function formatOffsetIso(baseStr, offsetMs) {
      if (!baseStr) return "";
      const dt = new Date(baseStr);
      if (Number.isNaN(dt.getTime())) return baseStr;
      const target = new Date(dt.getTime() + offsetMs);
      const pad = (n) => String(n).padStart(2, "0");
      return `${target.getFullYear()}-${pad(target.getMonth() + 1)}-${pad(target.getDate())}T${pad(target.getHours())}:${pad(target.getMinutes())}`;
    }

    function buildScheduledIso(baseStr, slotIndex, val, unit) {
      const addMs = unit === "minutes" ? Math.round(slotIndex * val * 60000) : Math.round(slotIndex * val * 3600000);
      return formatOffsetIso(baseStr, addMs);
    }

    function buildRandomSlotOffsets(count, minVal, maxVal, unit, isRandom) {
      const offsets = [];
      let cumulativeMs = 0;
      const unitMs = unit === "minutes" ? 60000 : 3600000;
      const minMinutes = Math.max(1, Math.round(unit === "minutes" ? minVal : minVal * 60));
      const maxMinutes = Math.max(minMinutes, Math.round(unit === "minutes" ? maxVal : maxVal * 60));

      for (let i = 0; i < count; i++) {
        offsets.push(cumulativeMs);
        if (isRandom && maxMinutes > minMinutes) {
          const randMin = minMinutes + Math.floor(Math.random() * (maxMinutes - minMinutes + 1));
          cumulativeMs += randMin * 60000;
        } else {
          cumulativeMs += minVal * unitMs;
        }
      }
      return offsets;
    }

    function getNextBulkIntervalStepMs() {
      const intervalVal = Math.max(1, Number(intervalValEl?.value || 1));
      const isRand = Boolean(intervalRandomEl?.checked);
      const intervalMax = Math.max(intervalVal, Number(intervalMaxEl?.value || intervalVal));
      const unit = intervalUnitEl?.value || "hours";
      const unitMs = unit === "minutes" ? 60000 : 3600000;
      const minMinutes = Math.max(1, Math.round(unit === "minutes" ? intervalVal : intervalVal * 60));
      const maxMinutes = Math.max(minMinutes, Math.round(unit === "minutes" ? intervalMax : intervalMax * 60));

      if (isRand && maxMinutes > minMinutes) {
        const randMin = minMinutes + Math.floor(Math.random() * (maxMinutes - minMinutes + 1));
        return randMin * 60000;
      }

      return intervalVal * unitMs;
    }

    function isScheduleOverdue(item) {
      if (!item || !item.scheduled_at) return false;
      const ts = parseWibInputMs(String(item.scheduled_at));
      if (ts === null) return false;
      return ts <= Date.now() + 60000;
    }

    function getLastBulkScheduleMs(forItem = null) {
      const scheduleScope = scheduleScopeEl?.value || "per_platform";
      const targetAccs = forItem
        ? (Array.isArray(forItem.accounts) && forItem.accounts.length > 0 ? forItem.accounts : (forItem.account ? [forItem.account] : []))
        : [];
      const scopePlatform = scheduleScope === "per_platform" && targetAccs.length === 1
        ? String(targetAccs[0]?.platform || "")
        : "";

      let maxTs = Date.now();
      batchItems.forEach((it) => {
        if (!it || (forItem && it.uid === forItem.uid) || !it.scheduled_at) return;
        if (scopePlatform !== "") {
          const itAccs = Array.isArray(it.accounts) && it.accounts.length > 0 ? it.accounts : (it.account ? [it.account] : []);
          const itPlat = itAccs.length === 1 ? String(itAccs[0]?.platform || "") : "";
          if (itPlat !== "" && itPlat !== scopePlatform) return;
        }
        const ts = parseWibInputMs(String(it.scheduled_at));
        if (ts !== null && ts > maxTs) {
          maxTs = ts;
        }
      });

      return maxTs;
    }

    function rescheduleIfOverdue(item) {
      if (!isScheduleOverdue(item)) return false;
      const nextMs = getLastBulkScheduleMs(item) + getNextBulkIntervalStepMs();
      item.scheduled_at = formatWibInputFromMs(nextMs);
      item._rescheduled = true;
      return true;
    }

    function syncRandomIntervalUi() {
      const isRand = Boolean(intervalRandomEl?.checked);
      if (intervalMaxWrap) intervalMaxWrap.hidden = !isRand;
      if (intervalMinLabel) intervalMinLabel.textContent = isRand ? "Interval Minimal" : "Interval Antar Konten";
      if (isRand && intervalValEl && intervalMaxEl) {
        const minV = Math.max(1, Number(intervalValEl.value || 1));
        const maxV = Number(intervalMaxEl.value || minV);
        if (maxV < minV) intervalMaxEl.value = String(minV);
      }
    }

    function interpolateAndSpinText(tpl, vars) {
      let out = String(tpl || "");
      Object.entries(vars || {}).forEach(([k, v]) => {
        out = out.split(`{${k}}`).join(String(v ?? ""));
      });
      let guard = 0;
      const pat = /\{([^{}]*\|[^{}]*)\}/;
      while (pat.test(out) && guard < 25) {
        out = out.replace(/\{([^{}]*\|[^{}]*)\}/g, (_, inner) => {
          const parts = inner.split("|");
          return parts[Math.floor(Math.random() * parts.length)];
        });
        guard++;
      }
      return out.replace(/[ \t]{2,}/g, " ").trim();
    }

    function sanitizeBulkPreviewFilename(raw, ext = "png") {
      const cleanExt = String(ext || "png").toLowerCase().replace(/[^a-z0-9]/g, "") || "png";
      const base = String(raw || "")
        .replace(/\.[a-z0-9]{2,5}$/i, "")
        .normalize("NFKD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "-")
        .replace(/^-+|-+$/g, "")
        .slice(0, 70);
      return `${base || "tebar-post"}.${cleanExt}`;
    }

    function normalizePlatformHashtags(platformKey, rawTags) {
      const limitObj = BULK_PLATFORM_LIMITS[platformKey] || BULK_PLATFORM_LIMITS.default;
      if (!rawTags) return "";
      const seen = new Set();
      const out = [];
      String(rawTags)
        .split("#")
        .map((p) => p.replace(/[^\p{L}\p{N}_]/gu, ""))
        .filter(Boolean)
        .forEach((tag) => {
          const lower = tag.toLowerCase();
          if (seen.has(lower)) return;
          seen.add(lower);
          out.push(`#${tag}`);
        });
      return out.slice(0, limitObj.maxHashtags).join(" ");
    }

    function composePlatformPreviewCaption(platformKey, title, body, hashtags) {
      const limitObj = BULK_PLATFORM_LIMITS[platformKey] || BULK_PLATFORM_LIMITS.default;
      const parts = [];
      if (title && platformKey !== "youtube" && platformKey !== "pinterest") {
        const titlePrefix = title.slice(0, 20).toLowerCase();
        if (!body || !body.toLowerCase().startsWith(titlePrefix)) {
          parts.push(title);
        }
      }
      if (body) parts.push(body);
      if (hashtags && (!body || !body.includes(hashtags))) {
        parts.push(hashtags);
      }
      let combined = parts.join("\n\n").trim();
      if (platformKey === "youtube") {
        combined = combined.replace(/[<>]/g, "");
      }
      if (combined.length > limitObj.maxDesc) {
        combined = `${combined.slice(0, Math.max(1, limitObj.maxDesc - 1)).trimEnd()}…`;
      }
      return combined;
    }

    function populateItemDefaultCopy(item) {
      const targetPlatformKey = item.accounts && item.accounts.length > 1 ? "default" : item.account.platform;
      const tpl = getEffectiveTemplateForPlatform(targetPlatformKey);
      const titlesList = (tpl.titles || []).filter((s) => s.trim() !== "");
      const descsList = (tpl.descriptions || []).filter((s) => s.trim() !== "");
      const hashList = (tpl.hashtags || []).filter((s) => s.trim() !== "");
      const idxZero = Math.max(0, (item.index || 1) - 1);

      const pickedTitle = titlesList.length > 0 ? titlesList[idxZero % titlesList.length] : "";
      const pickedDesc = descsList.length > 0
        ? descsList[Math.floor(idxZero / Math.max(1, titlesList.length)) % descsList.length]
        : "";
      const pickedHash = hashList.length > 0
        ? hashList[Math.floor(idxZero / Math.max(1, titlesList.length * Math.max(1, descsList.length))) % hashList.length]
        : "";

      const limitObj = BULK_PLATFORM_LIMITS[targetPlatformKey] || BULK_PLATFORM_LIMITS.default;
      let title = interpolateAndSpinText(pickedTitle, item.variables);
      if (targetPlatformKey === "youtube") {
        title = title.replace(/[<>]/g, "");
      }
      if (title.length > limitObj.maxTitle) {
        title = `${title.slice(0, Math.max(1, limitObj.maxTitle - 1)).trimEnd()}…`;
      }
      const body = interpolateAndSpinText(pickedDesc, item.variables);
      const hashtags = normalizePlatformHashtags(targetPlatformKey, interpolateAndSpinText(pickedHash, item.variables));
      const caption = composePlatformPreviewCaption(targetPlatformKey, title, body, hashtags);

      const rawFilename = interpolateAndSpinText(tpl.filename || "", item.variables)
        || `${item.variables?.keyword || "post"}-${item.variables?.index || "01"}`;
      const refExt = refFileObj?.name ? (refFileObj.name.split(".").pop() || "png") : "png";

      item.title = title;
      item.hashtags = hashtags;
      item.caption = caption;
      item.filename = sanitizeBulkPreviewFilename(rawFilename, refExt);
    }

    function createPlannedItem({ uid, index, account, accounts, variables, scheduled_at }) {
      const item = {
        uid,
        index,
        account,
        accounts,
        asset_id: "",
        manual_file: "",
        variables,
        scheduled_at,
        status: "pending",
        generated_file: "",
        preview_url: "",
        filename: "",
        title: "",
        hashtags: "",
        caption: "",
        error: ""
      };
      populateItemDefaultCopy(item);
      return item;
    }

    function buildPlannedAssignments() {
      const accs = getSelectedTargetAccounts();
      const dataRows = getEffectiveDataRows();
      const distMode = distModeEl?.value || "round_robin_per_platform";
      const platImgMode = platformImageModeEl?.value || "same";
      const startAt = startAtEl?.value || "";
      const intervalVal = Math.max(1, Number(intervalValEl?.value || 1));
      const isRandomInterval = Boolean(intervalRandomEl?.checked);
      const intervalMax = Math.max(intervalVal, Number(intervalMaxEl?.value || intervalVal));
      const intervalUnit = intervalUnitEl?.value || "hours";
      const scheduleScope = scheduleScopeEl?.value || "per_platform";

      const plan = [];
      if (accs.length === 0 || dataRows.length === 0) return plan;

      const totalSlotBudget = Math.max(dataRows.length * Math.max(1, accs.length), dataRows.length + 1);
      const slotOffsets = buildRandomSlotOffsets(totalSlotBudget, intervalVal, intervalMax, intervalUnit, isRandomInterval);
      const isoForSlot = (slotIdx) => formatOffsetIso(startAt, slotOffsets[slotIdx] ?? (slotIdx * intervalVal * (intervalUnit === "minutes" ? 60000 : 3600000)));

      const activeCols = getActiveColumnIndices();
      const makeVariables = (row, rowNumber) => {
        const firstFilledIdx = activeCols[0] ?? 0;
        const firstVal = String(row[firstFilledIdx] || "");
        const vars = {
          keyword: firstVal,
          kata_kunci: firstVal,
          index: String(rowNumber).padStart(2, "0")
        };
        activeCols.forEach((i) => {
          const col = dataColumns[i];
          const val = String(row[i] || "");
          vars[`col_${i + 1}`] = val;
          if (col && col.token) vars[col.token] = val;
        });
        return vars;
      };

      if (distMode === "round_robin_global") {
        dataRows.forEach((row, idx) => {
          const acc = accs[idx % accs.length];
          const vars = makeVariables(row, idx + 1);
          vars.platform = acc.platform_label;
          vars.account = acc.display_name;
          vars.akun = acc.display_name;
          plan.push(createPlannedItem({
            uid: `item-${idx + 1}`,
            index: idx + 1,
            account: acc,
            accounts: [acc],
            variables: vars,
            scheduled_at: isoForSlot(idx)
          }));
        });
        return plan;
      }

      const groupedByPlatform = {};
      accs.forEach((acc) => {
        if (!groupedByPlatform[acc.platform]) groupedByPlatform[acc.platform] = [];
        groupedByPlatform[acc.platform].push(acc);
      });

      const platformKeys = Object.keys(groupedByPlatform);
      if (platImgMode === "different" && platformKeys.length > 0) {
        let globalSeq = 0;
        dataRows.forEach((row, rIdx) => {
          platformKeys.forEach((platKey) => {
            const platAccounts = groupedByPlatform[platKey];
            const acc = platAccounts[rIdx % platAccounts.length];
            const slotIndex = scheduleScope === "per_platform" ? rIdx : globalSeq;
            globalSeq++;
            const vars = makeVariables(row, rIdx + 1);
            vars.platform = acc.platform_label;
            vars.account = acc.display_name;
            vars.akun = acc.display_name;

            plan.push(createPlannedItem({
              uid: `item-${rIdx + 1}-${platKey}`,
              index: plan.length + 1,
              account: acc,
              accounts: [acc],
              variables: vars,
              scheduled_at: isoForSlot(slotIndex)
            }));
          });
        });

        return plan;
      }

      dataRows.forEach((row, rIdx) => {
        const pickedAccounts = platformKeys.map((platKey) => {
          const platAccounts = groupedByPlatform[platKey];
          return platAccounts[rIdx % platAccounts.length];
        });
        const primaryAcc = pickedAccounts[0];
        const vars = makeVariables(row, rIdx + 1);
        vars.platform = pickedAccounts.map((a) => a.platform_label).join(" + ");
        vars.account = pickedAccounts.map((a) => a.display_name).join(", ");
        vars.akun = pickedAccounts.map((a) => a.display_name).join(", ");

        plan.push(createPlannedItem({
          uid: `item-${rIdx + 1}`,
          index: rIdx + 1,
          account: primaryAcc,
          accounts: pickedAccounts,
          variables: vars,
          scheduled_at: isoForSlot(rIdx)
        }));
      });

      return plan;
    }

    const bulkTableSort = {
      key: "index",
      dir: "asc"
    };

    function getSortedBatchItems() {
      const statusRank = { error: 1, pending: 2, generating: 3, ready: 4, publishing: 5, published: 6 };
      return [...batchItems].sort((a, b) => {
        let cmp = 0;
        if (bulkTableSort.key === "index") {
          cmp = (Number(a.index) || 0) - (Number(b.index) || 0);
        } else if (bulkTableSort.key === "account") {
          const accA = ((a.accounts && a.accounts[0]) || a.account || {}).display_name || "";
          const accB = ((b.accounts && b.accounts[0]) || b.account || {}).display_name || "";
          cmp = String(accA).localeCompare(String(accB), "id");
        } else if (bulkTableSort.key === "scheduled_at") {
          const tA = a.scheduled_at ? Date.parse(String(a.scheduled_at)) || 0 : 0;
          const tB = b.scheduled_at ? Date.parse(String(b.scheduled_at)) || 0 : 0;
          cmp = tA - tB;
        } else if (bulkTableSort.key === "filename") {
          const fA = a.filename || a.variables?.keyword || "";
          const fB = b.filename || b.variables?.keyword || "";
          cmp = String(fA).localeCompare(String(fB), "id");
        } else if (bulkTableSort.key === "caption") {
          cmp = String(a.caption || "").localeCompare(String(b.caption || ""), "id");
        } else if (bulkTableSort.key === "status") {
          cmp = (statusRank[a.status] || 9) - (statusRank[b.status] || 9);
        }
        if (cmp === 0) {
          cmp = (Number(a.index) || 0) - (Number(b.index) || 0);
        }
        return bulkTableSort.dir === "asc" ? cmp : -cmp;
      });
    }

    function renderBatchPreviewTable() {
      if (!previewTbody) return;
      document.querySelectorAll("[data-bulk-sort-icon]").forEach((icon) => {
        const k = icon.getAttribute("data-bulk-sort-icon");
        icon.textContent = k === bulkTableSort.key ? (bulkTableSort.dir === "asc" ? "↑" : "↓") : "↕";
      });
      if (batchItems.length === 0) {
        previewTbody.innerHTML = `<tr><td colspan="8" style="text-align:center;padding:34px 16px;color:var(--muted-text);font-size:13px;">Siapkan akun, data kata kunci, dan gambar acuan, lalu klik <strong>Muat Daftar</strong> untuk generate satuan atau <strong>Generate Semua</strong>.</td></tr>`;
        if (publishAllBtn) publishAllBtn.disabled = true;
        if (generateBtn) generateBtn.textContent = "Generate Semua";
        return;
      }

      const pendingCount = batchItems.filter((it) => it.status === "pending" || it.status === "error").length;
      const readyCount = batchItems.filter((it) => it.status === "ready").length;
      const publishedCount = batchItems.filter((it) => it.status === "published").length;
      if (previewSub) {
        previewSub.textContent = `${batchItems.length} item (${pendingCount} menunggu gambar, ${readyCount} siap jadwal, ${publishedCount} terjadwal). Judul & caption sudah terisi otomatis — klik Generate atau Upload gambar.`;
      }
      if (generateBtn) {
        generateBtn.textContent = pendingCount > 0 && pendingCount < batchItems.length
          ? `Generate Sisa (${pendingCount})`
          : "Generate Semua";
      }
      if (publishAllBtn) {
        publishAllBtn.disabled = isBusy || readyCount === 0;
      }

      const displayBatchItems = getSortedBatchItems();
      previewTbody.innerHTML = displayBatchItems
        .map((it) => {
          const isOpen = expandedRows.has(it.uid);
          const accsList = Array.isArray(it.accounts) && it.accounts.length > 0 ? it.accounts : [it.account];
          const acc = accsList[0];
          const targetsHtml = accsList.length === 1
            ? `<div class="akun-cell">
                <div class="akun-avatar-wrap" style="width:30px;height:30px;">
                  <div class="akun-avatar" style="width:30px;height:30px;">
                    <img src="${escapeHtml(acc.avatar_url)}" alt="${escapeHtml(acc.display_name)}" onerror="this.onerror=null;this.src='${escapeHtml(acc.fallback_avatar)}';" />
                  </div>
                  <span class="avatar-platform-badge ${escapeHtml(acc.platform_css)}" style="width:14px;height:14px;">${platformIcon(acc.platform)}</span>
                </div>
                <div style="min-width:0;">
                  <div style="font-size:12.5px;font-weight:600;color:var(--foreground);white-space:nowrap;">${escapeHtml(acc.display_name)}</div>
                  <div style="font-size:11px;color:var(--muted-text);">${escapeHtml(acc.username)}</div>
                </div>
              </div>`
            : `<div style="display:flex;flex-direction:column;gap:4px;">
                <div style="font-size:11.5px;font-weight:600;color:var(--foreground);">${accsList.length} platform (1 konten serentak)</div>
                <div style="display:flex;flex-wrap:wrap;gap:4px;">
                  ${accsList.map((a) => `<span class="badge-type" style="font-size:10.5px;padding:1px 6px;">${escapeHtml(a.platform_label)}: ${escapeHtml(a.display_name)}</span>`).join("")}
                </div>
              </div>`;
          const rawCaptionOneLine = it.caption ? String(it.caption).replace(/\s+/g, " ").trim() : "";
          const shortCaption = rawCaptionOneLine
            ? (rawCaptionOneLine.length > 36 ? `${rawCaptionOneLine.slice(0, 36)}...` : rawCaptionOneLine)
            : "Menunggu generate...";
          const schedParts = it.scheduled_at ? String(it.scheduled_at).split("T") : [];
          const schedDate = schedParts[0] || "Langsung";
          const schedTime = schedParts[1] ? `${schedParts[1]} WIB` : "";

          let statusHtml = `<span class="status-badge scheduled"><span class="dot"></span><span>Menunggu</span></span>`;
          if (it.status === "generating") statusHtml = `<span class="status-badge scheduled"><span class="dot"></span><span>Generating...</span></span>`;
          else if (it.status === "ready") statusHtml = `<span class="status-badge connected"><span class="dot"></span><span>Siap</span></span>`;
          else if (it.status === "publishing") statusHtml = `<span class="status-badge scheduled"><span class="dot"></span><span>Mengirim...</span></span>`;
          else if (it.status === "published") statusHtml = `<span class="status-badge connected"><span class="dot"></span><span>Terjadwal ✓</span></span>`;
          else if (it.status === "error") statusHtml = `<span class="status-badge failed" title="${escapeHtml(it.error)}"><span class="dot"></span><span>Error</span></span>`;

          const thumbHtml = it.preview_url
            ? `<img src="${escapeHtml(it.preview_url)}" alt="${escapeHtml(it.filename)}" class="bulk-preview-thumb" />`
            : `<div class="bulk-preview-thumb" style="display:flex;align-items:center;justify-content:center;font-size:10px;color:var(--muted-text);background:var(--surface-subtle);">...</div>`;

          const collapseIcon = isOpen
            ? `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>`
            : `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>`;

          const summaryRow = `
            <tr>
              <td style="padding-right:0;text-align:center;">
                <button
                  type="button"
                  class="bulk-collapse-btn"
                  data-toggle-detail="${escapeHtml(it.uid)}"
                  aria-expanded="${isOpen ? "true" : "false"}"
                  title="${isOpen ? "Tutup Detail" : "Lihat Detail"}"
                >${collapseIcon}</button>
              </td>
              <td class="font-mono" style="font-size:12px;">${it.index}</td>
              <td>${targetsHtml}</td>
              <td class="font-mono" style="white-space:nowrap;" title="${it._rescheduled ? "Dijadwal ulang otomatis ke akhir antrean karena jadwal lama terlewat" : ""}">
                <div style="font-size:12px;font-weight:600;color:var(--foreground);">${escapeHtml(schedDate)}</div>
                ${schedTime ? `<div style="font-size:11px;color:var(--muted-text);margin-top:1px;">${escapeHtml(schedTime)}${it._rescheduled ? ` <span style="color:#2563eb;font-weight:600;">· Auto</span>` : ""}</div>` : ""}
              </td>
              <td>
                <div style="display:flex;align-items:center;gap:8px;">
                  ${thumbHtml}
                  <div style="min-width:0;">
                    <div class="font-mono" style="font-size:11.5px;color:var(--foreground);max-width:170px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${escapeHtml(it.filename)}">${escapeHtml(it.filename || "-")}</div>
                    <div style="font-size:11px;color:var(--muted-text);max-width:170px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${escapeHtml(it.variables.keyword || "-")}">${escapeHtml(it.variables.keyword || "-")}</div>
                  </div>
                </div>
              </td>
              <td style="max-width:190px;font-size:12px;color:var(--body);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escapeHtml(it.caption || "")}">${escapeHtml(shortCaption)}</td>
              <td>${statusHtml}</td>
              <td class="col-actions">
                <button
                  type="button"
                  class="action-dropdown-trigger"
                  data-bulk-action-trigger="${escapeHtml(it.uid)}"
                  aria-haspopup="menu"
                  aria-expanded="false"
                  aria-label="Menu aksi item #${it.index}"
                >
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
                </button>
              </td>
            </tr>`;

          const detailRow = isOpen ? `
            <tr class="bulk-detail-row">
              <td colspan="8" style="padding:0;border-bottom:1px solid var(--border);">
                <div class="bulk-detail-card">
                  <div>
                    ${it.preview_url ? `<img src="${escapeHtml(it.preview_url)}" alt="Detail Gambar" class="bulk-detail-full-img" />` : `<div style="padding:24px;border:1px dashed var(--border);border-radius:10px;text-align:center;font-size:12px;color:var(--muted-text);">Gambar belum digenerate</div>`}
                    <div style="margin-top:8px;display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                      <button type="button" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;" data-gallery-item="${escapeHtml(it.uid)}" ${isBusy || it.status === "published" ? "disabled" : ""}>Pilih dari Galeri</button>
                      <a href="https://share.gemini.google/cCV1QgGUW90x" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;">Buka Gemini Kanvas &#8599;</a>
                    </div>
                    ${it.error ? `<div style="margin-top:8px;font-size:11.5px;color:#b91c1c;">${escapeHtml(it.error)}</div>` : ""}
                  </div>
                  <div style="display:flex;flex-direction:column;gap:10px;">
                    <div class="bulk-two-col">
                      <div class="field-group">
                        <label>Nama File Upload (?name=...)</label>
                        <input type="text" class="field-control font-mono" style="height:34px;font-size:12px;" data-edit-filename="${escapeHtml(it.uid)}" value="${escapeHtml(it.filename)}" />
                      </div>
                      <div class="field-group">
                        <label>Jadwal Terbit (WIB)</label>
                        <input type="datetime-local" class="field-control" style="height:34px;font-size:12px;" data-edit-sched="${escapeHtml(it.uid)}" value="${escapeHtml(it.scheduled_at)}" />
                      </div>
                    </div>
                    <div class="field-group">
                      <label>Judul (untuk YouTube / Pinterest / Hook)</label>
                      <input type="text" class="field-control" style="height:34px;font-size:12px;" data-edit-title="${escapeHtml(it.uid)}" value="${escapeHtml(it.title || "")}" />
                    </div>
                    <div class="field-group">
                      <label>Artikel / Caption + Hashtag Lengkap (Bisa Diedit Sebelum Jadwal)</label>
                      <textarea class="field-control textarea-control" style="min-height:96px;font-size:12.5px;" data-edit-caption="${escapeHtml(it.uid)}">${escapeHtml(it.caption)}</textarea>
                    </div>
                  </div>
                </div>
              </td>
            </tr>` : "";

          return summaryRow + detailRow;
        })
        .join("");

      const bulkMenu = document.getElementById("bulk-row-action-menu");
      let activeBulkMenuTrigger = null;

      function closeBulkRowMenu() {
        if (bulkMenu) {
          bulkMenu.classList.remove("open");
          bulkMenu.innerHTML = "";
        }
        if (activeBulkMenuTrigger) {
          activeBulkMenuTrigger.setAttribute("aria-expanded", "false");
          activeBulkMenuTrigger = null;
        }
      }

      function toggleBulkRowDetail(uid) {
        if (expandedRows.has(uid)) expandedRows.delete(uid);
        else expandedRows.add(uid);
        renderBatchPreviewTable();
      }

      function triggerBulkSingleUpload(uid) {
        if (isBusy) return;
        pendingSingleUploadUid = uid;
        manualSingleInput?.click();
      }

      function triggerBulkSingleGallery(uid) {
        if (isBusy) return;
        openBulkGalleryModal("single", uid);
      }

      async function triggerBulkSingleRegen(uid) {
        const item = batchItems.find((x) => x.uid === uid);
        if (!item || isBusy) return;
        showBulkError("");
        isBusy = true;
        if (generateBtn) generateBtn.disabled = true;
        renderBatchPreviewTable();

        try {
          if (!item.manual_file) {
            const ready = await ensureAssetsUploaded();
            if (!ready) {
              setProgress(false, "", 0, 0);
              return;
            }
          }
          setProgress(true, `Men-generate satuan item #${item.index} (${item.variables.keyword || "konten"})...`, 0, 1);
          await generateSingleItem(item);
          if (item.status === "error" && item.error) {
            showBulkError(`Item #${item.index}: ${item.error}`);
          }
          setProgress(true, item.status === "error" ? `Item #${item.index} gagal digenerate.` : `Generate satuan item #${item.index} selesai.`, 1, 1);
        } finally {
          isBusy = false;
          if (generateBtn) generateBtn.disabled = false;
          renderBatchPreviewTable();
        }
      }

      async function triggerBulkSinglePublish(uid) {
        const item = batchItems.find((x) => x.uid === uid);
        if (!item || isBusy) return;

        const confirmed = await swalConfirm({
          title: `Jadwalkan Item #${item.index}?`,
          text: "Konten dan media item ini akan diunggah dan dijadwalkan ke Tebar.",
          icon: "question",
          confirmButtonText: "Ya, Jadwalkan"
        });
        if (!confirmed) return;

        showBulkError("");
        isBusy = true;
        if (generateBtn) generateBtn.disabled = true;
        setProgress(true, `Mengunggah & menjadwalkan item #${item.index}...`, 0, 1);
        const ok = await publishSingleItem(item);
        setProgress(true, ok ? `Item #${item.index} berhasil dijadwalkan.` : `Gagal menjadwalkan item #${item.index}.`, 1, 1);
        isBusy = false;
        if (generateBtn) generateBtn.disabled = false;
        renderBatchPreviewTable();
        if (ok) {
          const draftSyncState = await syncOrCleanupActiveBulkDraft();
          const suffix = draftSyncState === "deleted" ? " Semua item selesai sehingga draft otomatis dihapus." : "";
          await swalAlert("success", "Berhasil Dijadwalkan", `Item #${item.index} berhasil dijadwalkan ke Tebar.${suffix}`);
        } else {
          await swalAlert("error", "Gagal Menjadwalkan", item.error || `Gagal menjadwalkan item #${item.index}.`);
        }
      }

      function openBulkRowDropdown(triggerBtn, uid) {
        const item = batchItems.find((x) => x.uid === uid);
        if (!bulkMenu || !item) return;

        if (activeBulkMenuTrigger === triggerBtn && bulkMenu.classList.contains("open")) {
          closeBulkRowMenu();
          return;
        }
        closeBulkRowMenu();
        activeBulkMenuTrigger = triggerBtn;
        triggerBtn.setAttribute("aria-expanded", "true");

        const isRowOpen = expandedRows.has(item.uid);
        const isLocked = isBusy || item.status === "published";
        const isPending = item.status === "pending" || item.status === "error";
        const genLabel = isPending ? "Generate" : "Regen";

        bulkMenu.innerHTML = `
          <button type="button" class="action-dropdown-item" data-bmenu-detail="${escapeHtml(item.uid)}">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <span>${isRowOpen ? "Tutup Detail" : "Detail &amp; Edit"}</span>
          </button>
          <button type="button" class="action-dropdown-item" data-bmenu-upload="${escapeHtml(item.uid)}" ${isLocked ? "disabled" : ""}>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
            <span>Upload Gambar</span>
          </button>
          <button type="button" class="action-dropdown-item" data-bmenu-gallery="${escapeHtml(item.uid)}" ${isLocked ? "disabled" : ""}>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            <span>Pilih dari Galeri</span>
          </button>
          <button type="button" class="action-dropdown-item" data-bmenu-regen="${escapeHtml(item.uid)}" ${isLocked ? "disabled" : ""}>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
            <span>${genLabel}</span>
          </button>
          ${item.status === "ready" ? `
            <button type="button" class="action-dropdown-item" style="color:#047857;font-weight:600;" data-bmenu-publish="${escapeHtml(item.uid)}" ${isBusy ? "disabled" : ""}>
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
              <span>Jadwalkan ke Tebar</span>
            </button>
          ` : ""}
        `;

        bulkMenu.classList.add("open");
        const rect = triggerBtn.getBoundingClientRect();
        const menuRect = bulkMenu.getBoundingClientRect();
        let top = rect.bottom + 6;
        if (top + menuRect.height > window.innerHeight - 16) {
          top = Math.max(12, rect.top - menuRect.height - 6);
        }
        const left = Math.max(12, Math.min(window.innerWidth - menuRect.width - 12, rect.right - menuRect.width));
        bulkMenu.style.top = `${top}px`;
        bulkMenu.style.left = `${left}px`;

        bulkMenu.querySelector("[data-bmenu-detail]")?.addEventListener("click", () => {
          closeBulkRowMenu();
          toggleBulkRowDetail(item.uid);
        });
        bulkMenu.querySelector("[data-bmenu-upload]")?.addEventListener("click", () => {
          closeBulkRowMenu();
          triggerBulkSingleUpload(item.uid);
        });
        bulkMenu.querySelector("[data-bmenu-gallery]")?.addEventListener("click", () => {
          closeBulkRowMenu();
          triggerBulkSingleGallery(item.uid);
        });
        bulkMenu.querySelector("[data-bmenu-regen]")?.addEventListener("click", () => {
          closeBulkRowMenu();
          triggerBulkSingleRegen(item.uid);
        });
        bulkMenu.querySelector("[data-bmenu-publish]")?.addEventListener("click", () => {
          closeBulkRowMenu();
          triggerBulkSinglePublish(item.uid);
        });
      }

      closeBulkRowMenu();

      previewTbody.querySelectorAll("[data-toggle-detail]").forEach((btn) => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          toggleBulkRowDetail(btn.getAttribute("data-toggle-detail"));
        });
      });

      previewTbody.querySelectorAll("[data-bulk-action-trigger]").forEach((btn) => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          openBulkRowDropdown(btn, btn.getAttribute("data-bulk-action-trigger"));
        });
      });

      previewTbody.querySelectorAll("[data-gallery-item]").forEach((btn) => {
        btn.addEventListener("click", () => triggerBulkSingleGallery(btn.getAttribute("data-gallery-item")));
      });

      previewTbody.querySelectorAll("[data-edit-filename]").forEach((inp) => {
        inp.addEventListener("input", () => {
          const item = batchItems.find((x) => x.uid === inp.getAttribute("data-edit-filename"));
          if (item) {
            item.filename = inp.value;
            item._editedFilename = true;
          }
        });
      });

      previewTbody.querySelectorAll("[data-edit-sched]").forEach((inp) => {
        inp.addEventListener("input", () => {
          const item = batchItems.find((x) => x.uid === inp.getAttribute("data-edit-sched"));
          if (item) item.scheduled_at = inp.value;
        });
      });

      previewTbody.querySelectorAll("[data-edit-title]").forEach((inp) => {
        inp.addEventListener("input", () => {
          const item = batchItems.find((x) => x.uid === inp.getAttribute("data-edit-title"));
          if (item) {
            item.title = inp.value;
            item._editedTitle = true;
          }
        });
      });

      previewTbody.querySelectorAll("[data-edit-caption]").forEach((ta) => {
        ta.addEventListener("input", () => {
          const item = batchItems.find((x) => x.uid === ta.getAttribute("data-edit-caption"));
          if (item) {
            item.caption = ta.value;
            item._editedCaption = true;
          }
        });
      });
    }

    async function generateSingleItem(item, options = {}) {
      item.status = "generating";
      item.error = "";
      renderBatchPreviewTable();

      const targetPlatformKey = item.accounts && item.accounts.length > 1 ? "default" : item.account.platform;
      const tpl = getEffectiveTemplateForPlatform(targetPlatformKey);
      const titlesList = (tpl.titles || []).filter((s) => s.trim() !== "");
      const descsList = (tpl.descriptions || []).filter((s) => s.trim() !== "");
      const hashList = (tpl.hashtags || []).filter((s) => s.trim() !== "");
      const idxZero = Math.max(0, (item.index || 1) - 1);
      const pickedTitle = titlesList.length > 0 ? titlesList[idxZero % titlesList.length] : "";
      const pickedDesc = descsList.length > 0
        ? descsList[Math.floor(idxZero / Math.max(1, titlesList.length)) % descsList.length]
        : "";
      const pickedHash = hashList.length > 0
        ? hashList[Math.floor(idxZero / Math.max(1, titlesList.length * descsList.length)) % hashList.length]
        : "";

      const imageMode = document.querySelector('input[name="bulk_image_mode"]:checked')?.value || "option_a";
      const resolvedAssetId = item.asset_id || uploadedAssetInfo?.asset_id;
      const payloadBody = {
        asset_id: resolvedAssetId,
        reference_file: item.manual_file ? null : (uploadedAssetInfo?.reference_file || null),
        manual_file: item.manual_file || null,
        media_asset_id: item.media_asset_id || null,
        overlay_file: item.manual_file ? null : (uploadedAssetInfo?.overlay_file || null),
        index: item.index,
        platform: targetPlatformKey,
        variables: item.variables,
        title_template: pickedTitle,
        caption_prompt: pickedDesc,
        hashtag_template: pickedHash,
        filename_prompt: tpl.filename || "",
        image_mode: imageMode,
        use_ai_text: Boolean(document.getElementById("bulk-use-ai-text")?.checked),
        use_ai_image: item.manual_file ? false : Boolean(document.getElementById("bulk-use-ai-image")?.checked),
        image_prompt: document.getElementById("bulk-image-prompt")?.value || "",
        fixed_rules: document.getElementById("bulk-fixed-rules")?.value || "",
        banner_text: document.getElementById("bulk-banner-text")?.value || "",
        banner_position: document.getElementById("bulk-banner-pos")?.value || "bottom",
        ai_override: {}
      };

      try {
        const res = await fetch(window.__TEBAR_BULK_GENERATE_ITEM_URL__, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrfToken()
          },
          signal: options?.signal,
          body: JSON.stringify(payloadBody)
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          item.status = "error";
          item.error = data?.error?.message || data?.message || `HTTP ${res.status}`;
        } else {
          item.status = "ready";
          item.media_asset_id = data.media_asset_id || item.media_asset_id || null;
          item.generated_file = data.generated_file;
          item.preview_url = data.preview_url;
          if (!item._editedFilename && data.filename) item.filename = data.filename;
          if (!item._editedTitle) item.title = data.title || item.title || "";
          item.hashtags = data.hashtags || item.hashtags || "";
          if (!item._editedCaption && data.caption) item.caption = data.caption;
          rescheduleIfOverdue(item);
        }
      } catch (err) {
        if (err?.name === "AbortError" || options?.signal?.aborted) {
          item.status = "pending";
          item.error = "";
          throw err;
        }
        item.status = "error";
        item.error = err.message;
      }
    }

    document.getElementById("btn-bulk-select-all")?.addEventListener("click", () => {
      availAccounts.forEach((a) => {
        selectedPlatforms.add(a.platform);
        selectedAccountIds.add(a.id);
      });
      renderPlatformAndAccounts();
    });

    document.getElementById("btn-bulk-clear-all")?.addEventListener("click", () => {
      selectedAccountIds.clear();
      renderPlatformAndAccounts();
    });

    addColBtn?.addEventListener("click", () => {
      const nextNum = dataColumns.length + 1;
      dataColumns.push({ token: `kolom_${nextNum}` });
      dataGridRows.forEach((r) => r.push(""));
      renderDynamicDataTable();
    });

    addRowBtn?.addEventListener("click", () => {
      dataGridRows.push(Array.from({ length: dataColumns.length }, () => ""));
      renderDynamicDataTable();
    });

    function addVariantForm(bucketKey) {
      const state = activeTemplateTab === "default" ? defaultTemplateState : ensurePlatformTemplateState(activeTemplateTab);
      if (activeTemplateTab !== "default" && !state.custom) return;
      state[bucketKey].push("");
      syncTemplateInputsFromActiveTab();
      updateDistributionSummary();
      const listEl = bucketKey === "titles" ? formsTitleEl : bucketKey === "descriptions" ? formsDescEl : formsHashEl;
      const inputs = listEl?.querySelectorAll("textarea");
      if (inputs && inputs.length > 0) inputs[inputs.length - 1].focus();
    }

    document.getElementById("btn-add-var-title")?.addEventListener("click", () => addVariantForm("titles"));
    document.getElementById("btn-add-var-desc")?.addEventListener("click", () => addVariantForm("descriptions"));
    document.getElementById("btn-add-var-hash")?.addEventListener("click", () => addVariantForm("hashtags"));

    document.getElementById("btn-bulk-spin-sample")?.addEventListener("click", () => {
      const box = document.getElementById("bulk-spin-sample-box");
      if (!box) return;
      const rows = getEffectiveDataRows();
      const row = rows[Math.floor(Math.random() * Math.max(1, rows.length))] || [];
      const activeCols = getActiveColumnIndices();
      const firstVal = String(row[activeCols[0] ?? 0] || "Produk");
      const vars = {
        keyword: firstVal,
        kata_kunci: firstVal,
        index: "01",
        platform: activeTemplateTab === "default" ? "Instagram" : activeTemplateTab,
        akun: "Akun Contoh"
      };
      activeCols.forEach((i) => {
        const col = dataColumns[i];
        vars[`col_${i + 1}`] = String(row[i] || "");
        if (col?.token) vars[col.token] = String(row[i] || "");
      });

      const spinStr = (tpl) => interpolateAndSpinText(tpl, vars);

      const viewTpl = activeTemplateTab === "default"
        ? defaultTemplateState
        : getEffectiveTemplateForPlatform(activeTemplateTab);
      const pick = (arr) => {
        const clean = (arr || []).filter((s) => s.trim() !== "");
        return clean.length > 0 ? clean[Math.floor(Math.random() * clean.length)] : "";
      };

      const limitObj = BULK_PLATFORM_LIMITS[activeTemplateTab] || BULK_PLATFORM_LIMITS.default;
      const sTitle = spinStr(pick(viewTpl.titles)).slice(0, limitObj.maxTitle);
      const sCap = spinStr(pick(viewTpl.descriptions)).slice(0, limitObj.maxDesc);
      const rawHash = spinStr(pick(viewTpl.hashtags));
      const cleanTags = rawHash
        ? rawHash.split("#").map((p) => p.replace(/[^\p{L}\p{N}_]/gu, "")).filter(Boolean).slice(0, limitObj.maxHashtags).map((t) => `#${t}`).join(" ")
        : "";

      box.hidden = false;
      box.innerHTML = `<div style="font-size:11px;font-weight:700;color:var(--foreground);margin-bottom:3px;">Contoh Hasil Variasi (${escapeHtml(limitObj.label)}):</div>`
        + (sTitle ? `<div><strong>${escapeHtml(sTitle)}</strong></div>` : "")
        + `<div>${escapeHtml(sCap)}</div>`
        + (cleanTags ? `<div style="color:var(--primary);margin-top:2px;">${escapeHtml(cleanTags)}</div>` : "");
    });

    templateCustomSwitch?.addEventListener("change", () => {
      if (activeTemplateTab === "default") return;
      const state = ensurePlatformTemplateState(activeTemplateTab);
      state.custom = templateCustomSwitch.checked;
      if (state.custom && state.titles.every((x) => !x) && state.descriptions.every((x) => !x)) {
        state.titles = cloneTemplateArray(defaultTemplateState.titles);
        state.descriptions = cloneTemplateArray(defaultTemplateState.descriptions);
        state.hashtags = cloneTemplateArray(defaultTemplateState.hashtags);
        state.filename = defaultTemplateState.filename;
      }
      renderTemplateTabsBar();
      syncTemplateInputsFromActiveTab();
      updateDistributionSummary();
    });

    filenamePromptEl?.addEventListener("input", () => {
      const target = activeTemplateTab === "default"
        ? defaultTemplateState
        : ensurePlatformTemplateState(activeTemplateTab);
      if (activeTemplateTab === "default" || target.custom) {
        target.filename = filenamePromptEl.value;
      }
    });

    distModeEl?.addEventListener("change", updateDistributionSummary);
    platformImageModeEl?.addEventListener("change", updateDistributionSummary);
    combineModeEl?.addEventListener("change", updateDistributionSummary);
    startAtEl?.addEventListener("input", updateDistributionSummary);
    intervalValEl?.addEventListener("input", () => {
      syncRandomIntervalUi();
      updateDistributionSummary();
    });
    intervalMaxEl?.addEventListener("input", updateDistributionSummary);
    intervalRandomEl?.addEventListener("change", () => {
      syncRandomIntervalUi();
      updateDistributionSummary();
    });
    intervalUnitEl?.addEventListener("change", updateDistributionSummary);
    scheduleScopeEl?.addEventListener("change", updateDistributionSummary);
    syncRandomIntervalUi();
    excelHasHeader?.addEventListener("change", applyImportedExcelData);

    document.getElementById("btn-close-col-import")?.addEventListener("click", () => {
      if (colImportPopover) colImportPopover.hidden = true;
    });

    document.getElementById("btn-col-apply-paste")?.addEventListener("click", () => {
      if (activeImportColIdx === null) return;
      const lines = (colPasteTextarea?.value || "").split(/\r?\n/);
      applyValuesToSingleColumn(activeImportColIdx, lines, Boolean(colAppendCb?.checked));
      if (colImportPopover) colImportPopover.hidden = true;
    });

    document.getElementById("btn-col-upload-file")?.addEventListener("click", () => {
      colFileInput?.click();
    });

    colFileInput?.addEventListener("change", async () => {
      const file = colFileInput.files?.[0];
      if (!file || activeImportColIdx === null) return;
      showBulkError("");
      const fd = new FormData();
      fd.append("file", file);
      try {
        const res = await fetch(window.__TEBAR_BULK_PARSE_EXCEL_URL__, {
          method: "POST",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: fd
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          showBulkError(data?.error?.message || data?.message || "Gagal membaca file kolom.");
        } else {
          const skipHdr = Boolean(colSkipHeaderCb?.checked);
          const rows = Array.isArray(data.raw_rows) ? (skipHdr ? data.raw_rows.slice(1) : data.raw_rows) : [];
          const vals = rows.map((r) => String(r[0] || "")).filter(Boolean);
          applyValuesToSingleColumn(activeImportColIdx, vals, Boolean(colAppendCb?.checked));
          if (colImportPopover) colImportPopover.hidden = true;
          showToast(`Berhasil import ${vals.length} baris ke Kolom ${colIndexToLetter(activeImportColIdx)}.`);
        }
      } catch (err) {
        showBulkError(`Gagal import kolom: ${err.message}`);
      } finally {
        colFileInput.value = "";
      }
    });

    document.addEventListener("click", (e) => {
      if (colImportPopover && !colImportPopover.hidden && !colImportPopover.contains(e.target) && !e.target.closest("[data-col-import]")) {
        colImportPopover.hidden = true;
      }
    });

    document.querySelectorAll('input[name="bulk_image_mode"]').forEach((rad) => {
      rad.addEventListener("change", () => {
        const mode = rad.value;
        document.querySelectorAll(".bulk-mode-card").forEach((c) => {
          c.classList.toggle("active", c.getAttribute("data-mode-card") === mode);
        });
        if (optionBFields) optionBFields.hidden = mode !== "option_b";
        updateDistributionSummary();
      });
    });

    excelInput?.addEventListener("change", async () => {
      const file = excelInput.files?.[0];
      if (!file) return;
      showBulkError("");
      if (excelBadge) excelBadge.textContent = "Membaca file...";

      const fd = new FormData();
      fd.append("file", file);
      try {
        const res = await fetch(window.__TEBAR_BULK_PARSE_EXCEL_URL__, {
          method: "POST",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: fd
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          if (excelBadge) excelBadge.textContent = "Gagal membaca";
          showBulkError(data?.error?.message || data?.message || "Gagal membaca Excel.");
          return;
        }
        importedRawPayload = data;
        if (excelBadge) excelBadge.textContent = `${data.file_name} (${data.total_rows} baris)`;
        applyImportedExcelData();
      } catch (err) {
        showBulkError(`Gagal upload Excel: ${err.message}`);
      }
    });

    function setReferenceFile(file) {
      if (!file || !file.type.startsWith("image/")) {
        showBulkError("File harus berupa gambar (JPG, PNG, WebP).");
        return;
      }
      showBulkError("");
      refFileObj = file;
      uploadedAssetInfo = null;
      if (refStatus) refStatus.textContent = file.name;
      if (refPreviewImg) refPreviewImg.src = URL.createObjectURL(file);
      if (refEmptyWrap) refEmptyWrap.hidden = true;
      if (refPreviewWrap) refPreviewWrap.hidden = false;
      refDropzone?.classList.add("has-file");
      updateDistributionSummary();
    }

    function clearReferenceFile() {
      refFileObj = null;
      uploadedAssetInfo = null;
      if (refInput) refInput.value = "";
      if (refPreviewImg) refPreviewImg.src = "";
      if (refPreviewWrap) refPreviewWrap.hidden = true;
      if (refEmptyWrap) refEmptyWrap.hidden = false;
      refDropzone?.classList.remove("has-file");
      updateDistributionSummary();
    }

    refInput?.addEventListener("change", () => {
      const file = refInput.files?.[0];
      if (file) setReferenceFile(file);
    });

    refDropzone?.addEventListener("click", (e) => {
      if (e.target.closest("#btn-bulk-ref-clear")) return;
      if (!refFileObj || e.target.closest("#btn-bulk-ref-change")) {
        refInput?.click();
      }
    });

    refDropzone?.addEventListener("keydown", (e) => {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        refInput?.click();
      }
    });

    refDropzone?.addEventListener("dragenter", (e) => {
      e.preventDefault();
      refDropzone.classList.add("is-dragover");
    });

    refDropzone?.addEventListener("dragover", (e) => {
      e.preventDefault();
      refDropzone.classList.add("is-dragover");
    });

    refDropzone?.addEventListener("dragleave", (e) => {
      if (!refDropzone.contains(e.relatedTarget)) {
        refDropzone.classList.remove("is-dragover");
      }
    });

    refDropzone?.addEventListener("drop", (e) => {
      e.preventDefault();
      refDropzone.classList.remove("is-dragover");
      const file = e.dataTransfer?.files?.[0];
      if (file) setReferenceFile(file);
    });

    refClearBtn?.addEventListener("click", (e) => {
      e.stopPropagation();
      clearReferenceFile();
    });

    overlayInput?.addEventListener("change", () => {
      const file = overlayInput.files?.[0];
      if (!file) return;
      overlayFileObj = file;
      uploadedAssetInfo = null;
      if (overlayStatus) overlayStatus.textContent = file.name;
    });

    async function ensureAssetsUploaded() {
      const accs = getSelectedTargetAccounts();
      if (accs.length === 0) {
        showBulkError("Pilih minimal 1 platform dan 1 akun tujuan di Langkah 1 terlebih dahulu.");
        return false;
      }
      if (getEffectiveDataRows().length === 0) {
        showBulkError("Isi minimal 1 baris kata kunci pada tabel Langkah 2 atau import file Excel/CSV.");
        return false;
      }
      if (uploadedAssetInfo && uploadedAssetInfo.asset_id && uploadedAssetInfo.reference_file) return true;
      if (!refFileObj) {
        showBulkError("Pilih 1 gambar acuan pada Langkah 3 terlebih dahulu.");
        return false;
      }

      setProgress(true, "Mengunggah gambar acuan...", 0, 1);
      const fd = new FormData();
      fd.append("reference_image", refFileObj);
      if (overlayFileObj) fd.append("overlay_image", overlayFileObj);

      const assetRes = await fetch(window.__TEBAR_BULK_UPLOAD_ASSETS_URL__, {
        method: "POST",
        headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
        body: fd
      });
      const assetData = await assetRes.json();
      if (!assetRes.ok || !assetData.ok) {
        showBulkError(assetData?.error?.message || assetData?.message || "Gagal upload gambar acuan.");
        return false;
      }
      uploadedAssetInfo = assetData;
      return true;
    }

    async function publishSingleItem(item) {
      rescheduleIfOverdue(item);
      item.status = "publishing";
      renderBatchPreviewTable();
      const itemAccs = Array.isArray(item.accounts) && item.accounts.length > 0 ? item.accounts : [item.account];
      const hasOtherUnpublishedSameMedia = batchItems.some((other) => {
        if (!other || other.uid === item.uid || other.status === "published") return false;
        if (item.media_asset_id && other.media_asset_id) {
          return Number(item.media_asset_id) === Number(other.media_asset_id);
        }
        return Boolean(
          item.generated_file
          && other.generated_file
          && other.generated_file === item.generated_file
          && (other.asset_id || uploadedAssetInfo?.asset_id) === (item.asset_id || uploadedAssetInfo?.asset_id)
        );
      });
      try {
        const res = await fetch(window.__TEBAR_BULK_PUBLISH_ITEM_URL__, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrfToken()
          },
          body: JSON.stringify({
            asset_id: item.asset_id || uploadedAssetInfo?.asset_id,
            generated_file: item.generated_file,
            media_asset_id: item.media_asset_id || null,
            filename: item.filename,
            title: item.title || null,
            caption: item.caption,
            keyword: item.variables?.keyword || item.variables?.kata_kunci || "",
            targets: itemAccs.map((a) => ({
              account_id: a.id,
              platform: a.platform,
              platform_label: a.platform_label,
              account_name: a.display_name
            })),
            scheduled_at: item.scheduled_at || null,
            auto_delete_policy: bulkAutoDeleteEl?.value || window.__TEBAR_AUTO_DELETE_POLICY__ || "never",
            defer_auto_delete: hasOtherUnpublishedSameMedia
          })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          item.status = "error";
          item.error = data?.error?.message || data?.message || `HTTP ${res.status}`;
          return false;
        }
        if (data.asset_deleted) {
          item.media_asset_id = null;
          item.asset_deleted = true;
        }
        item.status = "published";
        return true;
      } catch (err) {
        item.status = "error";
        item.error = err.message;
        return false;
      }
    }

    async function uploadManualImagesFiles(files, sourceType, onProgress = null, signal = null) {
      const fd = new FormData();
      const chosenAssetId = manualAssetId || uploadedAssetInfo?.asset_id || "";
      if (chosenAssetId) fd.append("asset_id", chosenAssetId);
      fd.append("source_type", sourceType);
      Array.from(files).forEach((f) => fd.append("images[]", f));

      const data = await new Promise((resolve, reject) => {
        const makeAbortError = () => {
          const e = new Error("Proses upload dibatalkan.");
          e.name = "AbortError";
          return e;
        };

        if (signal?.aborted) {
          reject(makeAbortError());
          return;
        }

        const xhr = new XMLHttpRequest();
        xhr.open("POST", window.__TEBAR_BULK_UPLOAD_MANUAL_URL__, true);
        xhr.setRequestHeader("Accept", "application/json");
        xhr.setRequestHeader("X-CSRF-TOKEN", csrfToken());

        const handleAbortSignal = () => {
          try {
            xhr.abort();
          } catch {
            // ignore
          }
        };
        const cleanupSignal = () => {
          if (signal) signal.removeEventListener("abort", handleAbortSignal);
        };
        if (signal) {
          signal.addEventListener("abort", handleAbortSignal, { once: true });
        }

        if (typeof onProgress === "function" && xhr.upload) {
          xhr.upload.addEventListener("progress", (ev) => {
            if (!ev.lengthComputable || signal?.aborted) return;
            const pct = ev.total > 0 ? Math.min(100, Math.round((ev.loaded / ev.total) * 100)) : 0;
            onProgress({ phase: "upload", loaded: ev.loaded, total: ev.total, percent: pct });
          });
          xhr.upload.addEventListener("load", () => {
            if (signal?.aborted) return;
            onProgress({ phase: "processing", loaded: 1, total: 1, percent: 100 });
          });
        }

        xhr.onload = () => {
          cleanupSignal();
          let parsed = null;
          try {
            parsed = JSON.parse(xhr.responseText || "{}");
          } catch {
            parsed = null;
          }
          if (xhr.status >= 200 && xhr.status < 300 && parsed?.ok) {
            resolve(parsed);
            return;
          }
          reject(new Error(parsed?.error?.message || parsed?.message || "Gagal mengunggah gambar manual."));
        };

        xhr.onerror = () => {
          cleanupSignal();
          reject(new Error("Koneksi terputus saat mengunggah gambar."));
        };

        xhr.onabort = () => {
          cleanupSignal();
          reject(makeAbortError());
        };

        xhr.send(fd);
      });

      manualAssetId = data.asset_id;
      return data;
    }

    manualSingleInput?.addEventListener("change", async () => {
      const file = manualSingleInput.files?.[0];
      const targetUid = pendingSingleUploadUid;
      manualSingleInput.value = "";
      pendingSingleUploadUid = null;
      if (!file || !targetUid || isBusy) return;

      const item = batchItems.find((x) => x.uid === targetUid);
      if (!item) return;

      showBulkError("");
      isBusy = true;
      if (generateBtn) generateBtn.disabled = true;
      setProgress(true, `Mengunggah gambar satuan untuk item #${item.index}...`, 0, 1);

      try {
        const up = await uploadManualImagesFiles([file], "manual_single");
        const first = up.items?.[0];
        if (!first) throw new Error("Tidak ada gambar yang tersimpan.");
        item.asset_id = up.asset_id;
        item.manual_file = first.stored_file;
        setProgress(true, `Menyiapkan caption & rename untuk item #${item.index}...`, 0, 1);
        await generateSingleItem(item);
        if (item.status === "error" && item.error) {
          showBulkError(`Item #${item.index}: ${item.error}`);
        } else {
          showToast(`Gambar satuan #${item.index} diupload & direname (${item.filename}).`);
        }
        setProgress(true, `Upload satuan item #${item.index} selesai.`, 1, 1);
      } catch (err) {
        showBulkError(err.message);
        setProgress(false, "", 0, 0);
      } finally {
        isBusy = false;
        if (generateBtn) generateBtn.disabled = false;
        renderBatchPreviewTable();
      }
    });

    uploadBulkImagesBtn?.addEventListener("click", () => {
      if (isBusy) return;
      showBulkError("");
      const accs = getSelectedTargetAccounts();
      if (accs.length === 0) {
        showBulkError("Pilih minimal 1 platform dan 1 akun tujuan di Langkah 1 terlebih dahulu.");
        return;
      }
      if (getEffectiveDataRows().length === 0) {
        showBulkError("Isi minimal 1 baris kata kunci pada tabel Langkah 2.");
        return;
      }
      manualBulkInput?.click();
    });

    function openBulkUploadSwal(hasZip, fileCount, queueCount, onCancel = null) {
      if (!window.Swal) {
        return { update() {}, close() {} };
      }

      const escText = (v) => String(v ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");

      const initialStatus = hasZip
        ? `Mengunggah arsip ZIP / ${fileCount} file ke server...`
        : `Mengunggah ${fileCount} gambar ke server...`;

      let modalClosed = false;

      Swal.fire({
        title: hasZip ? "Memproses Upload Bulk ZIP" : "Memproses Upload Gambar Bulk",
        html: `
          <div style="text-align:left; font-size:13px; color:var(--text, #1f2937);">
            <div style="display:flex; gap:8px; margin-bottom:12px;">
              <div id="swal-bulk-step-1" style="flex:1; padding:8px 10px; border-radius:10px; border:1px solid #3b82f6; background:rgba(59,130,246,.08); font-weight:600; font-size:12px;">
                1. Upload &amp; Ekstrak
              </div>
              <div id="swal-bulk-step-2" style="flex:1; padding:8px 10px; border-radius:10px; border:1px solid rgba(148,163,184,.35); background:rgba(148,163,184,.08); font-weight:500; font-size:12px; opacity:.75;">
                2. Sebar &amp; Rename (${queueCount} antrean)
              </div>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
              <span id="swal-bulk-stage" style="font-weight:600;">${escText(initialStatus)}</span>
              <span id="swal-bulk-pct" style="font-weight:700; color:#2563eb; white-space:nowrap;">0%</span>
            </div>
            <div style="height:10px; border-radius:999px; background:rgba(148,163,184,.25); overflow:hidden; margin-bottom:8px;">
              <div id="swal-bulk-bar" style="width:0%; height:100%; border-radius:999px; background:linear-gradient(90deg, #2563eb, #0ea5e9); transition:width .2s ease;"></div>
            </div>
            <div id="swal-bulk-detail" style="font-size:12px; color:#64748b; line-height:1.45; min-height:18px;">
              Menyiapkan file... klik Batalkan Upload jika ingin menghentikan proses.
            </div>
          </div>
        `,
        width: 460,
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        showCancelButton: true,
        cancelButtonText: "Batalkan Upload",
        buttonsStyling: false,
        customClass: {
          popup: "tebar-swal-popup",
          title: "tebar-swal-title",
          htmlContainer: "tebar-swal-html",
          actions: "tebar-swal-actions",
          cancelButton: "tebar-swal-cancel"
        }
      }).then((res) => {
        modalClosed = true;
        if (res?.dismiss === Swal.DismissReason.cancel && typeof onCancel === "function") {
          onCancel();
        }
      });

      return {
        update(stageText, detailText, percent, activeStep = 1) {
          if (modalClosed) return;
          const container = Swal.getHtmlContainer();
          if (!container) return;
          const pct = Math.max(0, Math.min(100, Math.round(Number(percent) || 0)));
          const stageEl = container.querySelector("#swal-bulk-stage");
          const pctEl = container.querySelector("#swal-bulk-pct");
          const barEl = container.querySelector("#swal-bulk-bar");
          const detailEl = container.querySelector("#swal-bulk-detail");
          const step1El = container.querySelector("#swal-bulk-step-1");
          const step2El = container.querySelector("#swal-bulk-step-2");

          if (stageEl) stageEl.textContent = stageText || "";
          if (pctEl) pctEl.textContent = `${pct}%`;
          if (barEl) barEl.style.width = `${pct}%`;
          if (detailEl) detailEl.textContent = detailText || "";

          if (step1El && step2El) {
            if (activeStep <= 1) {
              step1El.style.borderColor = "#3b82f6";
              step1El.style.background = "rgba(59,130,246,.08)";
              step1El.style.fontWeight = "600";
              step1El.style.opacity = "1";
              step2El.style.borderColor = "rgba(148,163,184,.35)";
              step2El.style.background = "rgba(148,163,184,.08)";
              step2El.style.fontWeight = "500";
              step2El.style.opacity = ".75";
            } else {
              step1El.style.borderColor = "#16a34a";
              step1El.style.background = "rgba(22,163,74,.10)";
              step1El.style.fontWeight = "600";
              step1El.style.opacity = "1";
              step1El.textContent = "1. Upload & Ekstrak ✓";
              step2El.style.borderColor = "#3b82f6";
              step2El.style.background = "rgba(59,130,246,.08)";
              step2El.style.fontWeight = "600";
              step2El.style.opacity = "1";
            }
          }
        },
        close() {
          if (!modalClosed && window.Swal && Swal.isVisible()) {
            modalClosed = true;
            Swal.close();
          }
        }
      };
    }

    function getEmptyImageQueueItems() {
      return batchItems.filter(
        (it) => it.status !== "published" && !it.manual_file && !it.generated_file && !it.preview_url && it.status !== "ready"
      );
    }

    async function resolveTargetBulkQueue() {
      if (batchItems.length === 0) {
        batchItems = buildPlannedAssignments();
        expandedRows.clear();
        renderBatchPreviewTable();
      }

      const emptyQueue = getEmptyImageQueueItems();
      if (emptyQueue.length > 0) {
        return { queue: emptyQueue, isReplacingAll: false };
      }

      const nonPublished = batchItems.filter((it) => it.status !== "published");
      if (nonPublished.length === 0) {
        return { queue: [], isReplacingAll: false };
      }

      const replaceAll = await swalConfirm({
        title: "Semua Antrean Sudah Terisi Gambar",
        text: `Seluruh ${nonPublished.length} item antrean sudah memiliki gambar. Ganti ulang gambar dari baris pertama?`,
        icon: "question",
        confirmButtonText: "Ya, Ganti Ulang"
      });
      if (!replaceAll) {
        return { queue: null, isReplacingAll: false };
      }

      return { queue: nonPublished, isReplacingAll: true };
    }

    manualBulkInput?.addEventListener("change", async () => {
      const files = manualBulkInput.files;
      if (!files || files.length === 0 || isBusy) {
        manualBulkInput.value = "";
        return;
      }
      const chosenFiles = Array.from(files);
      manualBulkInput.value = "";

      showBulkError("");

      const targetResolution = await resolveTargetBulkQueue();
      if (!targetResolution.queue || targetResolution.queue.length === 0) {
        if (targetResolution.queue && targetResolution.queue.length === 0) {
          showBulkError("Tidak ada antrean yang dapat diisi gambar.");
        }
        return;
      }
      const queue = targetResolution.queue;

      isBusy = true;
      if (generateBtn) generateBtn.disabled = true;

      let progressModal = null;
      const abortController = typeof AbortController === "function" ? new AbortController() : null;
      let isCancelled = false;
      let assignedSoFar = 0;

      const cancelUpload = () => {
        if (isCancelled) return;
        isCancelled = true;
        abortController?.abort();
      };

      try {
        const hasZip = chosenFiles.some((f) => /\.zip$/i.test(f.name || "") || String(f.type || "").includes("zip"));
        const formatMb = (bytes) => `${(Math.max(0, Number(bytes) || 0) / (1024 * 1024)).toFixed(2)} MB`;

        setProgress(true, hasZip ? `Mengekstrak & mengunggah gambar dari ${chosenFiles.length} file/ZIP...` : `Mengunggah ${chosenFiles.length} gambar untuk ${queue.length} antrean...`, 0, Math.max(1, queue.length));
        progressModal = openBulkUploadSwal(hasZip, chosenFiles.length, queue.length, cancelUpload);

        const sourceType = (hasZip || chosenFiles.length > 1) ? "manual_bulk" : "manual_single";
        const uploadChunks = [];
        if (hasZip || chosenFiles.length <= 10) {
          uploadChunks.push(chosenFiles);
        } else {
          for (let idx = 0; idx < chosenFiles.length; idx += 10) {
            uploadChunks.push(chosenFiles.slice(idx, idx + 10));
          }
        }

        let aggregatedAssetId = manualAssetId || uploadedAssetInfo?.asset_id || "";
        const uploadedList = [];

        for (let c = 0; c < uploadChunks.length; c++) {
          if (isCancelled) {
            const abortErr = new Error("Proses upload dibatalkan.");
            abortErr.name = "AbortError";
            throw abortErr;
          }

          const chunk = uploadChunks[c];
          if (aggregatedAssetId) manualAssetId = aggregatedAssetId;

          const up = await uploadManualImagesFiles(
            chunk,
            sourceType,
            ({ phase, loaded, total, percent }) => {
              if (isCancelled) return;
              const chunkBasePct = (c / uploadChunks.length) * 40;
              const chunkSpanPct = 40 / uploadChunks.length;
              const batchSuffix = uploadChunks.length > 1 ? ` · Batch ${c + 1}/${uploadChunks.length}` : "";
              if (phase === "upload") {
                const overallPct = Math.round(chunkBasePct + (percent / 100) * (chunkSpanPct * 0.85));
                progressModal?.update(
                  hasZip ? `Mengunggah file / ZIP (${percent}%)${batchSuffix}` : `Mengunggah gambar (${percent}%)${batchSuffix}`,
                  `Terkirim ${formatMb(loaded)} dari ${formatMb(total)} ke server lokal...`,
                  overallPct,
                  1
                );
              } else {
                progressModal?.update(
                  hasZip ? `Mengekstrak ZIP ke penyimpanan lokal...${batchSuffix}` : `Menyimpan gambar ke server lokal...${batchSuffix}`,
                  "File 100% terkirim. Menyimpan gambar ke penyimpanan lokal server...",
                  Math.round(chunkBasePct + chunkSpanPct),
                  1
                );
              }
            },
            abortController?.signal || null
          );

          aggregatedAssetId = up.asset_id || aggregatedAssetId;
          if (Array.isArray(up.items)) {
            uploadedList.push(...up.items);
          }
        }

        if (isCancelled) {
          const abortErr = new Error("Proses upload dibatalkan.");
          abortErr.name = "AbortError";
          throw abortErr;
        }

        if (uploadedList.length === 0) throw new Error("Tidak ada gambar yang berhasil diupload.");

        await assignImagePoolToQueue({
          assetId: aggregatedAssetId,
          uploadedList,
          queue,
          randomize: true,
          isFromGallery: false,
          progressModal,
          abortController,
          checkCancelled: () => isCancelled || Boolean(abortController?.signal?.aborted),
          onProgressAssigned: (cnt) => {
            assignedSoFar = cnt;
          }
        });
      } catch (err) {
        progressModal?.close();
        if (isCancelled || err?.name === "AbortError" || abortController?.signal?.aborted) {
          setProgress(false, "", 0, 0);
          const msg = assignedSoFar > 0
            ? `Proses upload gambar bulk dibatalkan. ${assignedSoFar} item yang sudah selesai tetap tersimpan.`
            : "Proses upload gambar bulk dibatalkan.";
          await swalAlert("info", "Upload Dibatalkan", msg);
        } else {
          showBulkError(err.message);
          setProgress(false, "", 0, 0);
          await swalAlert("error", "Upload Gambar Bulk Gagal", err.message || "Terjadi kesalahan saat memproses upload bulk.");
        }
      } finally {
        isBusy = false;
        if (generateBtn) generateBtn.disabled = false;
        renderBatchPreviewTable();
      }
    });

    async function assignImagePoolToQueue({
      assetId,
      uploadedList,
      queue,
      randomize = true,
      isFromGallery = false,
      progressModal = null,
      abortController = null,
      checkCancelled = () => false,
      onProgressAssigned = () => {}
    }) {
      const pool = [...uploadedList];
      if (randomize) {
        for (let k = pool.length - 1; k > 0; k--) {
          const j = Math.floor(Math.random() * (k + 1));
          [pool[k], pool[j]] = [pool[j], pool[k]];
        }
      }

      const assignCount = Math.min(pool.length, queue.length);
      const missingCount = Math.max(0, queue.length - assignCount);

      progressModal?.update(
        `Ditemukan ${uploadedList.length} gambar unik`,
        assignCount > 0
          ? `Memasang & merename otomatis untuk ${assignCount} antrean kosong...`
          : "Tidak ada antrean yang perlu diisi gambar.",
        45,
        2
      );

      for (let i = 0; i < assignCount; i++) {
        if (checkCancelled()) {
          const abortErr = new Error("Proses dibatalkan.");
          abortErr.name = "AbortError";
          throw abortErr;
        }

        const picked = pool[i];
        const itemLabel = queue[i].keyword || queue[i].title || `Baris #${i + 1}`;
        const fileName = picked.original_name || picked.stored_file || "gambar";
        const overallPct = 45 + Math.round(((i + 1) / assignCount) * 55);

        queue[i].asset_id = assetId;
        queue[i].manual_file = picked.stored_file;
        queue[i].media_asset_id = picked.media_asset_id || null;
        setProgress(true, `Memasang gambar unik & rename ${i + 1} dari ${assignCount}...`, i + 1, assignCount);
        progressModal?.update(
          `Memasang & Merename Gambar (${i + 1}/${assignCount})`,
          `File: ${fileName} → ${itemLabel}`,
          overallPct,
          2
        );

        try {
          await generateSingleItem(queue[i], { signal: abortController?.signal });
        } catch (itemErr) {
          if (itemErr?.name === "AbortError" || checkCancelled()) {
            queue[i].asset_id = null;
            queue[i].manual_file = "";
            queue[i].media_asset_id = null;
            queue[i].status = "pending";
            queue[i].error = "";
            throw itemErr;
          }
        }
        onProgressAssigned(i + 1);
        renderBatchPreviewTable();
      }

      progressModal?.close();

      if (missingCount > 0) {
        setProgress(true, `Selesai: ${assignCount} gambar dipasang unik (${missingCount} antrean masih kosong & siap diisi upload berikutnya).`, assignCount, queue.length);
        await swalAlert(
          "success",
          isFromGallery ? "Pilih Gambar Galeri Selesai" : "Upload Gambar Bulk Selesai",
          `Berhasil menyiapkan ${uploadedList.length} gambar unik dan memasang ${assignCount} antrean kosong tanpa menimpa baris sebelumnya.\nMasih ada ${missingCount} antrean kosong yang bisa dilanjutkan dengan upload / pilih gambar berikutnya.`
        );
      } else {
        setProgress(true, `Selesai (${assignCount} gambar unik dipasang ke ${queue.length} antrean target).`, assignCount, assignCount);
        await swalAlert(
          "success",
          isFromGallery ? "Pilih Gambar Galeri Selesai" : "Upload Gambar Bulk Selesai",
          `Berhasil menyiapkan ${uploadedList.length} gambar unik dan memasang serta merename ${assignCount} item antrean. Klik "Jadwalkan Semua ke Tebar" untuk queue ke Instagram.`
        );
      }
    }

    // Step 5: Galeri Picker Modal (Single Row & Bulk Mode)
    const galleryModal = document.getElementById("bulk-gallery-modal");
    const galleryModalTitle = document.getElementById("bulk-gallery-modal-title");
    const galleryModalSub = document.getElementById("bulk-gallery-modal-sub");
    const gallerySearchInput = document.getElementById("bulk-gallery-search");
    const galleryUsageFilter = document.getElementById("bulk-gallery-usage-filter");
    const galleryScopeFilter = document.getElementById("bulk-gallery-scope-filter");
    const galleryBulkBar = document.getElementById("bulk-gallery-bulk-bar");
    const galleryPickedCount = document.getElementById("bulk-gallery-picked-count");
    const galleryPickAutoBtn = document.getElementById("btn-bulk-gallery-pick-auto");
    const galleryPickAllBtn = document.getElementById("btn-bulk-gallery-pick-all");
    const galleryPickClearBtn = document.getElementById("btn-bulk-gallery-pick-clear");
    const galleryGrid = document.getElementById("bulk-gallery-grid");
    const galleryFootHint = document.getElementById("bulk-gallery-foot-hint");
    const galleryConfirmBtn = document.getElementById("btn-confirm-bulk-gallery");
    const galleryCancelBtn = document.getElementById("btn-cancel-bulk-gallery");
    const galleryCloseBtn = document.getElementById("btn-close-bulk-gallery");

    const galleryPickerState = {
      mode: "bulk",
      targetUid: null,
      items: [],
      selectedIds: [],
      searchTimer: null
    };

    function closeBulkGalleryModal() {
      galleryModal?.classList.remove("open");
    }

    function getPendingQueueItemsCount() {
      if (batchItems.length === 0) return getEffectiveDataRows().length * Math.max(1, getSelectedTargetAccounts().length);
      const emptyCount = getEmptyImageQueueItems().length;
      if (emptyCount > 0) return emptyCount;
      return batchItems.filter((it) => it.status !== "published").length;
    }

    function updateGallerySelectionUi() {
      const count = galleryPickerState.selectedIds.length;
      const queueCount = getPendingQueueItemsCount();
      if (galleryPickerState.mode === "bulk") {
        if (galleryBulkBar) galleryBulkBar.hidden = false;
        if (galleryPickedCount) {
          galleryPickedCount.textContent = `Dipilih: ${count} gambar (antrean: ${queueCount})`;
        }
        if (galleryPickAutoBtn) {
          galleryPickAutoBtn.textContent = `Pilih Otomatis (${queueCount})`;
        }
        if (galleryConfirmBtn) {
          galleryConfirmBtn.disabled = count === 0;
          galleryConfirmBtn.textContent = count > 0 ? `Pasang ${count} Gambar ke Antrean` : "Pilih Minimal 1 Gambar";
        }
        if (galleryFootHint) {
          galleryFootHint.textContent = count > queueCount && queueCount > 0
            ? `Catatan: hanya ${queueCount} gambar pertama yang dipasang sesuai jumlah antrean.`
            : "Gambar terpasang unik sesuai urutan pilihan Anda (tanpa duplikasi).";
        }
      } else {
        if (galleryBulkBar) galleryBulkBar.hidden = true;
        if (galleryConfirmBtn) {
          galleryConfirmBtn.disabled = count !== 1;
          galleryConfirmBtn.textContent = count === 1 ? "Pasang ke Baris Ini" : "Pilih 1 Gambar";
        }
        if (galleryFootHint) {
          galleryFootHint.textContent = "Klik 1 gambar lalu tekan Pasang ke Baris Ini (atau klik dua kali gambar).";
        }
      }
    }

    function renderGalleryGrid() {
      if (!galleryGrid) return;
      const items = galleryPickerState.items;
      if (items.length === 0) {
        galleryGrid.innerHTML = `<div style="grid-column:1 / -1;padding:28px;text-align:center;font-size:12.5px;color:var(--muted-text);border:1px dashed var(--border);border-radius:10px;">Tidak ada gambar di galeri yang sesuai filter saat ini.</div>`;
        updateGallerySelectionUi();
        return;
      }

      galleryGrid.innerHTML = items.map((g) => {
        const idx = galleryPickerState.selectedIds.indexOf(g.id);
        const isSelected = idx !== -1;
        const badgeText = isSelected
          ? (galleryPickerState.mode === "bulk" ? `#${idx + 1}` : "✓")
          : "";
        const usageTag = g.usages_count > 0
          ? `<span style="font-size:10px;padding:1px 6px;border-radius:999px;background:rgba(148,163,184,.18);color:var(--muted-text);">Dipakai ${g.usages_count}x</span>`
          : `<span style="font-size:10px;padding:1px 6px;border-radius:999px;background:rgba(22,163,74,.12);color:#15803d;font-weight:600;">Baru</span>`;

        return `
          <button
            type="button"
            data-gallery-card="${g.id}"
            style="text-align:left;padding:6px;border-radius:10px;border:${isSelected ? "2px solid #2563eb" : "1px solid var(--border)"};background:${isSelected ? "rgba(37,99,235,.06)" : "var(--surface)"};cursor:pointer;position:relative;display:flex;flex-direction:column;gap:5px;transition:border-color .15s ease;"
          >
            ${isSelected ? `<span style="position:absolute;top:10px;right:10px;min-width:22px;height:22px;padding:0 6px;border-radius:999px;background:#2563eb;color:#fff;font-size:11px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;box-shadow:0 2px 6px rgba(0,0,0,.22);">${badgeText}</span>` : ""}
            <div style="width:100%;aspect-ratio:1/1;border-radius:7px;overflow:hidden;background:#f1f5f9;">
              <img src="${escapeHtml(g.preview_url)}" alt="${escapeHtml(g.name)}" loading="lazy" style="width:100%;height:100%;object-fit:cover;display:block;" />
            </div>
            <div style="font-size:11.5px;font-weight:600;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escapeHtml(g.name)}">${escapeHtml(g.name)}</div>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:4px;">
              ${usageTag}
            </div>
          </button>
        `;
      }).join("");

      galleryGrid.querySelectorAll("[data-gallery-card]").forEach((card) => {
        const gid = Number(card.getAttribute("data-gallery-card"));
        card.addEventListener("click", () => {
          if (galleryPickerState.mode === "single") {
            galleryPickerState.selectedIds = galleryPickerState.selectedIds[0] === gid ? [] : [gid];
          } else {
            const pos = galleryPickerState.selectedIds.indexOf(gid);
            if (pos === -1) galleryPickerState.selectedIds.push(gid);
            else galleryPickerState.selectedIds.splice(pos, 1);
          }
          renderGalleryGrid();
        });

        card.addEventListener("dblclick", () => {
          if (galleryPickerState.mode === "single") {
            galleryPickerState.selectedIds = [gid];
            applySelectedGalleryImages();
          }
        });
      });

      updateGallerySelectionUi();
    }

    async function loadGalleryPickerItems() {
      if (!galleryGrid || !window.__TEBAR_GALLERY_ITEMS_URL__) return;
      galleryGrid.innerHTML = `<div style="grid-column:1 / -1;padding:28px;text-align:center;font-size:12.5px;color:var(--muted-text);">Memuat gambar galeri...</div>`;

      try {
        const params = new URLSearchParams();
        params.set("scope", galleryScopeFilter?.value || "workspace");
        params.set("usage", galleryUsageFilter?.value || "all");
        const q = (gallerySearchInput?.value || "").trim();
        if (q) params.set("q", q);

        const res = await fetch(`${window.__TEBAR_GALLERY_ITEMS_URL__}?${params.toString()}`, {
          headers: { Accept: "application/json" }
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          throw new Error(data?.message || `HTTP ${res.status}`);
        }
        galleryPickerState.items = Array.isArray(data.items) ? data.items : [];
        if (galleryModalSub) {
          const wsLabel = data.workspace_name || "Workspace Aktif";
          galleryModalSub.textContent = galleryPickerState.mode === "bulk"
            ? `Sumber: ${wsLabel} · Pilih gambar untuk dipasang sekaligus ke antrean.`
            : `Sumber: ${wsLabel} · Pilih 1 gambar untuk baris ini.`;
        }
        renderGalleryGrid();
      } catch (err) {
        galleryGrid.innerHTML = `<div style="grid-column:1 / -1;padding:24px;text-align:center;font-size:12.5px;color:#b91c1c;">Gagal memuat galeri: ${escapeHtml(err.message)}</div>`;
      }
    }

    async function openBulkGalleryModal(mode, targetUid = null) {
      if (isBusy || !galleryModal) return;
      showBulkError("");

      if (mode === "bulk") {
        const accs = getSelectedTargetAccounts();
        if (accs.length === 0) {
          showBulkError("Pilih minimal 1 platform dan 1 akun tujuan di Langkah 1 terlebih dahulu.");
          return;
        }
        if (getEffectiveDataRows().length === 0) {
          showBulkError("Isi minimal 1 baris kata kunci pada tabel Langkah 2.");
          return;
        }
      }

      galleryPickerState.mode = mode;
      galleryPickerState.targetUid = targetUid;
      galleryPickerState.selectedIds = [];

      if (galleryModalTitle) {
        if (mode === "single" && targetUid) {
          const targetItem = batchItems.find((it) => it.uid === targetUid);
          galleryModalTitle.textContent = targetItem
            ? `Pilih Gambar dari Galeri — Item #${targetItem.index}`
            : "Pilih Gambar dari Galeri (Satuan)";
        } else {
          galleryModalTitle.textContent = "Pilih Banyak Gambar dari Galeri (Bulk)";
        }
      }

      updateGallerySelectionUi();
      galleryModal.classList.add("open");
      await loadGalleryPickerItems();
    }

    async function applySelectedGalleryImages() {
      const selectedIds = [...galleryPickerState.selectedIds];
      if (selectedIds.length === 0 || isBusy || !window.__TEBAR_BULK_SELECT_GALLERY_URL__) return;

      closeBulkGalleryModal();
      showBulkError("");
      isBusy = true;
      if (generateBtn) generateBtn.disabled = true;

      if (galleryPickerState.mode === "single") {
        const item = batchItems.find((x) => x.uid === galleryPickerState.targetUid);
        if (!item) {
          isBusy = false;
          if (generateBtn) generateBtn.disabled = false;
          return;
        }
        setProgress(true, `Mengambil gambar dari galeri untuk item #${item.index}...`, 0, 1);
        swalLoading("Memasang Gambar Galeri...", `Menyiapkan gambar dari Galeri untuk item #${item.index}...`);
        try {
          const res = await fetch(window.__TEBAR_BULK_SELECT_GALLERY_URL__, {
            method: "POST",
            headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
            body: JSON.stringify({
              asset_id: manualAssetId || uploadedAssetInfo?.asset_id || null,
              media_asset_ids: [selectedIds[0]]
            })
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok || !data.items?.[0]) {
            throw new Error(data?.error?.message || data?.message || "Gagal mengambil gambar dari galeri.");
          }
          manualAssetId = data.asset_id;
          const first = data.items[0];
          item.asset_id = data.asset_id;
          item.manual_file = first.stored_file;
          item.media_asset_id = first.media_asset_id || selectedIds[0];

          setProgress(true, `Menyiapkan caption & rename untuk item #${item.index}...`, 0, 1);
          await generateSingleItem(item);
          if (typeof Swal !== "undefined") Swal.close();

          if (item.status === "error" && item.error) {
            showBulkError(`Item #${item.index}: ${item.error}`);
            await swalAlert("error", "Gagal Memasang Gambar", item.error);
          } else {
            showToast(`Gambar galeri #${item.index} dipasang & direname (${item.filename}).`);
          }
          setProgress(true, `Gambar galeri item #${item.index} siap.`, 1, 1);
        } catch (err) {
          if (typeof Swal !== "undefined") Swal.close();
          showBulkError(err.message);
          setProgress(false, "", 0, 0);
          await swalAlert("error", "Gagal Memilih Gambar Galeri", err.message);
        } finally {
          isBusy = false;
          if (generateBtn) generateBtn.disabled = false;
          renderBatchPreviewTable();
        }
        return;
      }

      // Bulk gallery mode
      const targetResolution = await resolveTargetBulkQueue();
      if (!targetResolution.queue || targetResolution.queue.length === 0) {
        isBusy = false;
        if (generateBtn) generateBtn.disabled = false;
        if (targetResolution.queue && targetResolution.queue.length === 0) {
          showBulkError("Tidak ada antrean yang dapat diisi gambar.");
        }
        return;
      }
      const queue = targetResolution.queue;

      let progressModal = null;
      const abortController = typeof AbortController === "function" ? new AbortController() : null;
      let isCancelled = false;
      let assignedSoFar = 0;

      try {
        setProgress(true, `Menyiapkan ${selectedIds.length} gambar dari galeri...`, 0, Math.max(1, queue.length));
        progressModal = openBulkUploadSwal(false, selectedIds.length, queue.length, () => {
          isCancelled = true;
          abortController?.abort();
        });
        progressModal?.update(
          `Mengambil ${selectedIds.length} gambar dari Galeri...`,
          "Menyiapkan file lokal untuk pemasangan ke antrean...",
          25,
          1
        );

        const res = await fetch(window.__TEBAR_BULK_SELECT_GALLERY_URL__, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          signal: abortController?.signal,
          body: JSON.stringify({
            asset_id: manualAssetId || uploadedAssetInfo?.asset_id || null,
            media_asset_ids: selectedIds
          })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          throw new Error(data?.error?.message || data?.message || "Gagal mengambil gambar dari galeri.");
        }
        manualAssetId = data.asset_id;
        const selectedList = Array.isArray(data.items) ? data.items : [];
        if (selectedList.length === 0) throw new Error("Tidak ada gambar galeri yang berhasil disiapkan.");

        await assignImagePoolToQueue({
          assetId: data.asset_id,
          uploadedList: selectedList,
          queue,
          randomize: false,
          isFromGallery: true,
          progressModal,
          abortController,
          checkCancelled: () => isCancelled || Boolean(abortController?.signal?.aborted),
          onProgressAssigned: (cnt) => {
            assignedSoFar = cnt;
          }
        });
      } catch (err) {
        progressModal?.close();
        if (isCancelled || err?.name === "AbortError" || abortController?.signal?.aborted) {
          setProgress(false, "", 0, 0);
          const msg = assignedSoFar > 0
            ? `Pemilihan gambar galeri dibatalkan. ${assignedSoFar} item yang sudah selesai tetap tersimpan.`
            : "Pemilihan gambar galeri dibatalkan.";
          await swalAlert("info", "Proses Dibatalkan", msg);
        } else {
          showBulkError(err.message);
          setProgress(false, "", 0, 0);
          await swalAlert("error", "Gagal Memilih Gambar Galeri", err.message || "Terjadi kesalahan.");
        }
      } finally {
        isBusy = false;
        if (generateBtn) generateBtn.disabled = false;
        renderBatchPreviewTable();
      }
    }

    selectBulkGalleryBtn?.addEventListener("click", () => openBulkGalleryModal("bulk"));
    galleryCloseBtn?.addEventListener("click", closeBulkGalleryModal);
    galleryCancelBtn?.addEventListener("click", closeBulkGalleryModal);
    galleryModal?.addEventListener("click", (e) => {
      if (e.target === galleryModal) closeBulkGalleryModal();
    });
    gallerySearchInput?.addEventListener("input", () => {
      clearTimeout(galleryPickerState.searchTimer);
      galleryPickerState.searchTimer = setTimeout(loadGalleryPickerItems, 240);
    });
    galleryUsageFilter?.addEventListener("change", loadGalleryPickerItems);
    galleryScopeFilter?.addEventListener("change", loadGalleryPickerItems);
    galleryPickAutoBtn?.addEventListener("click", () => {
      const targetCount = Math.max(1, getPendingQueueItemsCount());
      galleryPickerState.selectedIds = galleryPickerState.items.slice(0, targetCount).map((g) => g.id);
      renderGalleryGrid();
    });
    galleryPickAllBtn?.addEventListener("click", () => {
      galleryPickerState.selectedIds = galleryPickerState.items.map((g) => g.id);
      renderGalleryGrid();
    });
    galleryPickClearBtn?.addEventListener("click", () => {
      galleryPickerState.selectedIds = [];
      renderGalleryGrid();
    });
    galleryConfirmBtn?.addEventListener("click", applySelectedGalleryImages);

    prepareBtn?.addEventListener("click", () => {
      if (isBusy) return;
      showBulkError("");
      const accs = getSelectedTargetAccounts();
      if (accs.length === 0) {
        showBulkError("Pilih minimal 1 platform dan 1 akun tujuan di Langkah 1 terlebih dahulu.");
        return;
      }
      if (getEffectiveDataRows().length === 0) {
        showBulkError("Isi minimal 1 baris kata kunci pada tabel Langkah 2.");
        return;
      }
      batchItems = buildPlannedAssignments();
      expandedRows.clear();
      setProgress(false, "", 0, 0);
      renderBatchPreviewTable();
      showToast(`${batchItems.length} item siap digenerate satuan atau semua.`);
    });

    generateBtn?.addEventListener("click", async () => {
      if (isBusy) return;
      showBulkError("");

      isBusy = true;
      generateBtn.disabled = true;

      try {
        const ready = await ensureAssetsUploaded();
        if (!ready) {
          setProgress(false, "", 0, 0);
          return;
        }

        if (batchItems.length === 0) {
          batchItems = buildPlannedAssignments();
          expandedRows.clear();
          renderBatchPreviewTable();
        }

        let queue = batchItems.filter((it) => it.status === "pending" || it.status === "error");
        if (queue.length === 0) {
          queue = batchItems.filter((it) => it.status !== "published");
        }

        for (let i = 0; i < queue.length; i++) {
          const itemLabel = queue[i].accounts && queue[i].accounts.length > 1
            ? `${queue[i].accounts.length} platform`
            : queue[i].account.platform_label;
          setProgress(true, `Men-generate konten ${i + 1} dari ${queue.length} (${itemLabel})...`, i, queue.length);
          await generateSingleItem(queue[i]);
          renderBatchPreviewTable();
        }
        setProgress(true, `Proses generate selesai (${queue.length} item).`, queue.length, queue.length);
      } catch (err) {
        showBulkError(`Terjadi error saat generate: ${err.message}`);
      } finally {
        isBusy = false;
        generateBtn.disabled = false;
        renderBatchPreviewTable();
      }
    });

    publishAllBtn?.addEventListener("click", async () => {
      if (isBusy) return;
      showBulkError("");
      const readyItems = batchItems.filter((it) => it.status === "ready");
      if (readyItems.length === 0) {
        showBulkError("Belum ada item berstatus Siap untuk dijadwalkan.");
        await swalAlert("warning", "Belum Ada Item Siap", "Generate atau siapkan minimal 1 item berstatus Siap terlebih dahulu.");
        return;
      }

      const overdueCount = readyItems.filter(isScheduleOverdue).length;
      const confirmMsg = overdueCount > 0
        ? `Seluruh ${readyItems.length} item siap akan diunggah dan dijadwalkan ke Tebar.\n(${overdueCount} item yang jadwalnya terlewat otomatis digeser ke akhir antrean mengikuti interval Langkah 4.)`
        : "Seluruh item berstatus Siap akan diunggah dan dijadwalkan ke Tebar secara berurutan.";

      const confirmed = await swalConfirm({
        title: `Jadwalkan ${readyItems.length} Post?`,
        text: confirmMsg,
        icon: "question",
        confirmButtonText: "Ya, Jadwalkan Semua"
      });
      if (!confirmed) return;

      isBusy = true;
      publishAllBtn.disabled = true;
      if (generateBtn) generateBtn.disabled = true;

      let successCount = 0;
      let rescheduledCount = 0;
      for (let i = 0; i < readyItems.length; i++) {
        const item = readyItems[i];
        const wasRescheduled = rescheduleIfOverdue(item);
        if (wasRescheduled) rescheduledCount++;
        const itemAccs = Array.isArray(item.accounts) && item.accounts.length > 0 ? item.accounts : [item.account];
        const targetLabel = itemAccs.length > 1 ? `${itemAccs.length} platform` : itemAccs[0].platform_label;
        setProgress(true, `Mengunggah & menjadwalkan ${i + 1} dari ${readyItems.length} (${targetLabel})...`, i, readyItems.length);
        if (await publishSingleItem(item)) successCount++;
        renderBatchPreviewTable();
      }

      setProgress(true, `Selesai: ${successCount}/${readyItems.length} post berhasil dijadwalkan.`, readyItems.length, readyItems.length);
      isBusy = false;
      if (generateBtn) generateBtn.disabled = false;
      renderBatchPreviewTable();
      const draftSyncState = successCount > 0 ? await syncOrCleanupActiveBulkDraft() : "none";
      const baseBulkSummary = rescheduledCount > 0
        ? `${successCount} dari ${readyItems.length} post berhasil dijadwalkan ke Tebar (${rescheduledCount} item terlewat otomatis dijadwalkan di akhir antrean).`
        : `${successCount} dari ${readyItems.length} post berhasil dijadwalkan ke Tebar.`;
      const draftRemovedNote = draftSyncState === "deleted"
        ? "\nSemua item sudah terjadwal sehingga draft ini otomatis dihapus dari daftar."
        : "";
      await swalAlert(
        successCount > 0 ? "success" : "error",
        "Proses Bulk Publish Selesai",
        baseBulkSummary + draftRemovedNote
      );
    });

    root.querySelectorAll("[data-bulk-step-btn]").forEach((btn) => {
      btn.addEventListener("click", () => {
        goToBulkStep(Number(btn.getAttribute("data-bulk-step-btn")));
      });
    });

    document.getElementById("btn-bulk-prev-step")?.addEventListener("click", () => {
      goToBulkStep(currentStep - 1);
    });

    document.getElementById("btn-bulk-next-step")?.addEventListener("click", () => {
      goToBulkStep(currentStep + 1);
    });

    let currentBulkDraftId = null;
    const bulkDraftBadge = document.getElementById("bulk-active-draft-badge");
    const bulkDraftIdSpan = document.getElementById("bulk-active-draft-id");
    const saveBulkDraftBtn = document.getElementById("btn-bulk-save-draft");
    const saveBulkDraftStep5Btn = document.getElementById("btn-bulk-save-draft-step5");

    function setActiveBulkDraftId(id) {
      currentBulkDraftId = id ? Number(id) : null;
      if (bulkDraftBadge && bulkDraftIdSpan) {
        bulkDraftBadge.hidden = !currentBulkDraftId;
        bulkDraftIdSpan.textContent = currentBulkDraftId ? String(currentBulkDraftId) : "";
      }
    }

    function applyBulkDraft(draft) {
      const p = draft?.payload || {};
      setActiveBulkDraftId(draft?.id || null);

      selectedPlatforms.clear();
      (Array.isArray(p.selected_platforms) ? p.selected_platforms : []).forEach((pk) => selectedPlatforms.add(pk));
      selectedAccountIds.clear();
      (Array.isArray(p.selected_account_ids) ? p.selected_account_ids : []).forEach((aid) => {
        if (availAccounts.some((a) => a.id === aid)) selectedAccountIds.add(aid);
      });

      if (distModeEl && p.dist_mode) distModeEl.value = p.dist_mode;
      if (platformImageModeEl && p.platform_image_mode) platformImageModeEl.value = p.platform_image_mode;
      if (combineModeEl && p.data_combine_mode) combineModeEl.value = p.data_combine_mode;

      if (Array.isArray(p.data_columns) && p.data_columns.length > 0) {
        dataColumns = p.data_columns.map((c) => ({ token: String(c?.token || "kolom") }));
      }
      if (Array.isArray(p.data_grid_rows) && p.data_grid_rows.length > 0) {
        dataGridRows = p.data_grid_rows.map((r) => Array.isArray(r) ? r.map((v) => String(v ?? "")) : []);
      }

      if (p.default_template && typeof p.default_template === "object") {
        defaultTemplateState.titles = Array.isArray(p.default_template.titles) && p.default_template.titles.length > 0
          ? p.default_template.titles.slice() : [""];
        defaultTemplateState.descriptions = Array.isArray(p.default_template.descriptions) && p.default_template.descriptions.length > 0
          ? p.default_template.descriptions.slice() : [""];
        defaultTemplateState.hashtags = Array.isArray(p.default_template.hashtags) && p.default_template.hashtags.length > 0
          ? p.default_template.hashtags.slice() : [""];
        defaultTemplateState.filename = String(p.default_template.filename || "");
      }

      Object.keys(platformTemplates).forEach((k) => delete platformTemplates[k]);
      if (p.platform_templates && typeof p.platform_templates === "object") {
        Object.entries(p.platform_templates).forEach(([k, v]) => {
          if (v && typeof v === "object") platformTemplates[k] = JSON.parse(JSON.stringify(v));
        });
      }

      const useAiTextEl = document.getElementById("bulk-use-ai-text");
      const useAiImgEl = document.getElementById("bulk-use-ai-image");
      if (useAiTextEl && typeof p.use_ai_text === "boolean") useAiTextEl.checked = p.use_ai_text;
      if (useAiImgEl && typeof p.use_ai_image === "boolean") useAiImgEl.checked = p.use_ai_image;

      const modeVal = p.image_mode === "option_b" ? "option_b" : "option_a";
      const modeRad = document.querySelector(`input[name="bulk_image_mode"][value="${modeVal}"]`);
      if (modeRad) {
        modeRad.checked = true;
        document.querySelectorAll(".bulk-mode-card").forEach((c) => {
          c.classList.toggle("active", c.getAttribute("data-mode-card") === modeVal);
        });
        if (optionBFields) optionBFields.hidden = modeVal !== "option_b";
      }

      const setVal = (id, val) => {
        const el = document.getElementById(id);
        if (el && val !== undefined && val !== null) el.value = String(val);
      };
      setVal("bulk-fixed-rules", p.fixed_rules ?? "");
      setVal("bulk-image-prompt", p.image_prompt ?? "");
      setVal("bulk-filename-prompt", p.filename_prompt ?? defaultTemplateState.filename);
      setVal("bulk-banner-text", p.banner_text ?? "");
      setVal("bulk-banner-pos", p.banner_position ?? "bottom");
      if (startAtEl && p.start_at) startAtEl.value = String(p.start_at);
      if (intervalValEl && p.interval_val) intervalValEl.value = String(p.interval_val);
      if (intervalMaxEl && p.interval_max) intervalMaxEl.value = String(p.interval_max);
      if (intervalRandomEl) intervalRandomEl.checked = Boolean(p.interval_random);
      syncRandomIntervalUi();
      if (intervalUnitEl && p.interval_unit) intervalUnitEl.value = String(p.interval_unit);
      if (scheduleScopeEl && p.schedule_scope) scheduleScopeEl.value = String(p.schedule_scope);
      if (bulkAutoDeleteEl && p.auto_delete_policy) bulkAutoDeleteEl.value = String(p.auto_delete_policy);

      uploadedAssetInfo = p.uploaded_asset_info || null;
      manualAssetId = p.manual_asset_id || null;
      refFileObj = null;
      if (uploadedAssetInfo?.reference_url) {
        if (refStatus) refStatus.textContent = uploadedAssetInfo.reference_file || "gambar-acuan";
        if (refPreviewImg) refPreviewImg.src = uploadedAssetInfo.reference_url;
        if (refEmptyWrap) refEmptyWrap.hidden = true;
        if (refPreviewWrap) refPreviewWrap.hidden = false;
        refDropzone?.classList.add("has-file");
      }

      batchItems = Array.isArray(p.batch_items) ? p.batch_items.map((it) => ({ ...it })) : [];
      expandedRows.clear();

      renderDynamicDataTable();
      renderTemplateTabsBar();
      syncTemplateInputsFromActiveTab();
      renderPlatformAndAccounts();
      renderBatchPreviewTable();
      goToBulkStep(Number(p.current_step) || (batchItems.length > 0 ? 5 : 1), batchItems.length > 0);
      showToast(`Draft bulk #${draft.id} dimuat.`);
    }

    const bulkDraftsModal = initLocalDraftsModal({
      openBtnId: "btn-bulk-drafts",
      modalId: "bulk-drafts-modal",
      listId: "bulk-drafts-list",
      closeBtnId: "btn-close-bulk-drafts",
      cancelBtnId: "btn-cancel-bulk-drafts",
      countElId: "bulk-drafts-count",
      kind: "bulk",
      onSelectDraft: applyBulkDraft
    });

    async function saveBulkDraft(options = {}) {
      if (isBusy) return false;
      const isSilent = Boolean(options && options.silent === true);
      if (!isSilent) showBulkError("");

      const toggleBtns = (disabled) => {
        if (saveBulkDraftBtn) saveBulkDraftBtn.disabled = disabled;
        if (saveBulkDraftStep5Btn) saveBulkDraftStep5Btn.disabled = disabled;
      };
      toggleBtns(true);
      if (!isSilent) {
        swalLoading("Menyimpan Draft Bulk...", "Menyimpan konfigurasi dan item bulk ke database lokal...");
      }

      try {
        // Persist local reference image into bulk_assets if chosen in browser and not uploaded yet
        if (refFileObj && !uploadedAssetInfo) {
          const fd = new FormData();
          fd.append("reference_image", refFileObj);
          if (overlayFileObj) fd.append("overlay_image", overlayFileObj);
          const assetRes = await fetch(window.__TEBAR_BULK_UPLOAD_ASSETS_URL__, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
            body: fd
          });
          const assetData = await assetRes.json();
          if (assetRes.ok && assetData.ok) {
            uploadedAssetInfo = assetData;
          }
        }

        const itemsToSave = (batchItems.length > 0 ? batchItems : buildPlannedAssignments()).map((it) => ({
          ...it,
          status: it.status === "generating" || it.status === "publishing" ? "pending" : it.status
        }));

        const payloadData = {
          current_step: currentStep,
          selected_platforms: Array.from(selectedPlatforms),
          selected_account_ids: Array.from(selectedAccountIds),
          dist_mode: distModeEl?.value || "round_robin_per_platform",
          platform_image_mode: platformImageModeEl?.value || "same",
          data_combine_mode: combineModeEl?.value || "cartesian",
          data_columns: dataColumns,
          data_grid_rows: dataGridRows,
          default_template: defaultTemplateState,
          platform_templates: platformTemplates,
          use_ai_text: Boolean(document.getElementById("bulk-use-ai-text")?.checked),
          use_ai_image: Boolean(document.getElementById("bulk-use-ai-image")?.checked),
          image_mode: document.querySelector('input[name="bulk_image_mode"]:checked')?.value || "option_a",
          fixed_rules: document.getElementById("bulk-fixed-rules")?.value || "",
          image_prompt: document.getElementById("bulk-image-prompt")?.value || "",
          filename_prompt: document.getElementById("bulk-filename-prompt")?.value || "",
          banner_text: document.getElementById("bulk-banner-text")?.value || "",
          banner_position: document.getElementById("bulk-banner-pos")?.value || "bottom",
          uploaded_asset_info: uploadedAssetInfo,
          manual_asset_id: manualAssetId,
          start_at: startAtEl?.value || "",
          interval_val: intervalValEl?.value || "1",
          interval_max: intervalMaxEl?.value || intervalValEl?.value || "3",
          interval_random: Boolean(intervalRandomEl?.checked),
          interval_unit: intervalUnitEl?.value || "hours",
          schedule_scope: scheduleScopeEl?.value || "per_platform",
          auto_delete_policy: bulkAutoDeleteEl?.value || "never",
          batch_items: itemsToSave
        };

        const res = await fetch(window.__TEBAR_DRAFTS_API__ || "/api/drafts", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrfToken()
          },
          body: JSON.stringify({
            draft_id: currentBulkDraftId,
            kind: "bulk",
            items_count: Math.max(1, itemsToSave.length),
            payload: payloadData
          })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          const msg = data?.message || "Gagal menyimpan draft bulk lokal.";
          if (!isSilent) {
            showBulkError(msg);
            await swalAlert("error", "Gagal Menyimpan Draft", msg);
          }
          return false;
        }
        setActiveBulkDraftId(data.draft?.id || null);
        await bulkDraftsModal.refreshCount();
        if (!isSilent) {
          await swalAlert("success", "Draft Bulk Tersimpan", "Draft bulk post berhasil disimpan di aplikasi.");
        }
        return true;
      } catch (err) {
        if (!isSilent) {
          showBulkError(`Gagal menyimpan draft bulk: ${err.message}`);
          await swalAlert("error", "Gagal Menyimpan Draft", err.message);
        }
        return false;
      } finally {
        toggleBtns(false);
      }
    }

    async function syncOrCleanupActiveBulkDraft() {
      if (!currentBulkDraftId) return "none";

      const allPublished = batchItems.length > 0 && batchItems.every((it) => it.status === "published");
      if (allPublished) {
        const draftIdToDelete = currentBulkDraftId;
        try {
          const res = await fetch(`${window.__TEBAR_DRAFTS_API__ || "/api/drafts"}/${encodeURIComponent(draftIdToDelete)}`, {
            method: "DELETE",
            headers: {
              Accept: "application/json",
              "X-CSRF-TOKEN": csrfToken()
            }
          });
          if (res.ok) {
            setActiveBulkDraftId(null);
            if (window.history?.replaceState) {
              const cleanUrl = new URL(window.location.href);
              cleanUrl.searchParams.delete("draft");
              window.history.replaceState({}, "", cleanUrl.toString());
            }
            await bulkDraftsModal.refreshCount();
            return "deleted";
          }
        } catch {
          // Fall through silently: posts were published even if draft cleanup hit a transient error
        }
        return "none";
      }

      const saved = await saveBulkDraft({ silent: true });
      return saved ? "updated" : "none";
    }

    saveBulkDraftBtn?.addEventListener("click", saveBulkDraft);
    saveBulkDraftStep5Btn?.addEventListener("click", saveBulkDraft);

    const dismissBulkRowMenu = () => {
      const m = document.getElementById("bulk-row-action-menu");
      if (m && m.classList.contains("open")) {
        m.classList.remove("open");
        m.innerHTML = "";
        previewTbody?.querySelectorAll('[data-bulk-action-trigger][aria-expanded="true"]').forEach((t) => t.setAttribute("aria-expanded", "false"));
      }
    };
    document.addEventListener("click", (e) => {
      const m = document.getElementById("bulk-row-action-menu");
      if (m && m.classList.contains("open") && !m.contains(e.target)) {
        dismissBulkRowMenu();
      }
    });
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") dismissBulkRowMenu();
    });
    window.addEventListener("resize", dismissBulkRowMenu);
    document.querySelector(".app-main")?.addEventListener("scroll", dismissBulkRowMenu, { passive: true });

    document.querySelectorAll("th.sortable[data-bulk-sort]").forEach((th) => {
      th.addEventListener("click", () => {
        const key = th.getAttribute("data-bulk-sort");
        if (!key) return;
        if (bulkTableSort.key === key) {
          bulkTableSort.dir = bulkTableSort.dir === "asc" ? "desc" : "asc";
        } else {
          bulkTableSort.key = key;
          bulkTableSort.dir = "asc";
        }
        renderBatchPreviewTable();
      });
    });

    renderDynamicDataTable();
    renderTemplateTabsBar();
    syncTemplateInputsFromActiveTab();
    renderPlatformAndAccounts();
    if (window.__TEBAR_INITIAL_DRAFT__) {
      applyBulkDraft(window.__TEBAR_INITIAL_DRAFT__);
    } else {
      goToBulkStep(1);
    }
  }

  function initGalleryPage() {
    const uploadModal = document.getElementById("gallery-upload-modal");
    const uploadForm = document.getElementById("gallery-upload-form");
    const uploadFilesInput = document.getElementById("gallery-upload-files");
    const uploadFileListEl = document.getElementById("gallery-upload-file-list");
    const closeUploadModal = () => uploadModal?.classList.remove("open");

    document.querySelectorAll("[data-open-gallery-upload]").forEach((btn) => {
      btn.addEventListener("click", () => {
        uploadForm?.reset();
        if (uploadFileListEl) uploadFileListEl.textContent = "Belum ada file dipilih.";
        uploadModal?.classList.add("open");
      });
    });
    document.getElementById("btn-close-gallery-upload")?.addEventListener("click", closeUploadModal);
    document.getElementById("btn-cancel-gallery-upload")?.addEventListener("click", closeUploadModal);
    uploadModal?.addEventListener("click", (e) => {
      if (e.target === uploadModal) closeUploadModal();
    });

    uploadFilesInput?.addEventListener("change", () => {
      const files = Array.from(uploadFilesInput.files || []);
      if (!uploadFileListEl) return;
      if (files.length === 0) {
        uploadFileListEl.textContent = "Belum ada file dipilih.";
        return;
      }
      const names = files.slice(0, 4).map((f) => f.name).join(", ");
      uploadFileListEl.textContent = `${files.length} file dipilih: ${names}${files.length > 4 ? ` (+${files.length - 4} lainnya)` : ""}`;
    });

    uploadForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const files = uploadFilesInput?.files;
      if (!files || files.length === 0) {
        await swalAlert("warning", "Pilih Gambar", "Pilih minimal satu file gambar untuk diunggah.");
        return;
      }
      swalLoading("Mengunggah Gambar...", `Menyimpan ${files.length} gambar ke galeri workspace...`);
      try {
        const res = await fetch(uploadForm.getAttribute("action") || "/gallery/upload", {
          method: "POST",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: new FormData(uploadForm)
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
          await swalAlert("error", "Upload Gagal", firstErr || data?.message || `HTTP ${res.status}`);
          return;
        }
        closeUploadModal();
        await swalAlert("success", "Berhasil Diunggah", data.message || "Gambar tersimpan ke galeri.");
        window.location.reload();
      } catch (err) {
        await swalAlert("error", "Upload Gagal", err.message);
      }
    });

    const root = document.getElementById("gallery-browser-root");
    const gridView = document.getElementById("gallery-grid-view");
    const listView = document.getElementById("gallery-list-view");
    const emptyEl = document.getElementById("gallery-filter-empty");
    const searchInput = document.getElementById("search-gallery");
    const resetEmptyBtn = document.getElementById("btn-clear-gallery-filter");
    const viewButtons = document.querySelectorAll("[data-gallery-view]");
    const viewStorageKey = "tebar_gallery_view";

    const GALLERY_SOURCES = [
      { key: "ai_generated", label: "AI Generated" },
      { key: "manual_bulk", label: "Upload Bulk" },
      { key: "manual_single", label: "Upload Satuan" },
      { key: "reference", label: "Gambar Acuan" },
      { key: "composer_upload", label: "Upload Post" }
    ];
    const GALLERY_USAGE_STATUSES = [
      { key: "used", label: "Sudah Digunakan" },
      { key: "unused", label: "Belum Dipublish" }
    ];
    const GALLERY_STORAGES = [
      { key: "telegram", label: "Telegram Storage" },
      { key: "local", label: "Disk Lokal Server" }
    ];

    const galleryState = {
      search: "",
      sources: [],
      usageStatuses: [],
      storages: [],
      platforms: []
    };

    const galleryItems = [];
    if (root) {
      root.querySelectorAll(".drive-file-card[data-gallery-detail]").forEach((card) => {
        try {
          const d = JSON.parse(card.getAttribute("data-gallery-detail") || "{}");
          const usages = Array.isArray(d.usages) ? d.usages : [];
          const usagePieces = usages.map((u) => [
            u.platform_label || "",
            u.platform || "",
            u.account_name || "",
            u.account_id || "",
            u.keyword || "",
            u.scheduled_at || ""
          ].join(" "));
          galleryItems.push({
            id: String(d.id),
            source_type: String(d.source_type || ""),
            usage_status: String(d.usage_status || (usages.length > 0 ? "used" : "unused")),
            storage: String(d.storage || (d.telegram ? "telegram" : "local")),
            platforms: Array.isArray(d.platforms) ? d.platforms : [],
            publications_count: Number(d.publications_count ?? usages.length ?? 0),
            search_text: [
              d.name || "",
              d.original_name || "",
              d.source || "",
              usagePieces.join(" ")
            ].join(" ").toLowerCase(),
            detail: d
          });
        } catch {}
      });
    }

    let currentView = "grid";
    try {
      const saved = localStorage.getItem(viewStorageKey);
      if (saved === "list" || saved === "grid") currentView = saved;
    } catch {}

    function syncHeaderCounts(visibleCount) {
      const total = galleryItems.length;
      const usedTotal = galleryItems.filter((it) => it.usage_status === "used").length;
      const pubsTotal = galleryItems.reduce((acc, it) => acc + (it.publications_count || 0), 0);

      const pill = document.getElementById("gallery-count-pill");
      const summary = document.getElementById("gallery-summary");
      const ratio = document.getElementById("gallery-ratio-text");
      const mobileCount = document.getElementById("mobile-gallery-count");

      if (pill) pill.textContent = `${total} gambar`;
      if (summary) summary.textContent = `Menampilkan ${visibleCount} dari ${total} gambar · ${pubsTotal} publikasi tercatat`;
      if (ratio) ratio.textContent = `${usedTotal}/${total} dipakai`;
      if (mobileCount) mobileCount.textContent = `${total} gambar`;
    }

    function applyGalleryFilters() {
      if (!root) return;
      const q = galleryState.search.trim().toLowerCase();

      const matchedIds = new Set();
      galleryItems.forEach((it) => {
        if (galleryState.sources.length > 0 && !galleryState.sources.includes(it.source_type)) return;
        if (galleryState.usageStatuses.length > 0 && !galleryState.usageStatuses.includes(it.usage_status)) return;
        if (galleryState.storages.length > 0 && !galleryState.storages.includes(it.storage)) return;
        if (galleryState.platforms.length > 0 && !it.platforms.some((p) => galleryState.platforms.includes(p))) return;
        if (q && !it.search_text.includes(q)) return;
        matchedIds.add(it.id);
      });

      root.querySelectorAll("[data-gallery-item]").forEach((el) => {
        const id = String(el.getAttribute("data-gallery-item") || "");
        el.hidden = !matchedIds.has(id);
      });

      const visibleCount = matchedIds.size;
      if (gridView) gridView.hidden = visibleCount === 0 || currentView !== "grid";
      if (listView) listView.hidden = visibleCount === 0 || currentView !== "list";
      if (emptyEl) emptyEl.hidden = visibleCount > 0;
      syncHeaderCounts(visibleCount);
    }

    function applyView(mode) {
      currentView = mode === "list" ? "list" : "grid";
      if (root) root.setAttribute("data-view", currentView);
      viewButtons.forEach((btn) => {
        const active = btn.getAttribute("data-gallery-view") === currentView;
        btn.classList.toggle("is-active", active);
        btn.setAttribute("aria-pressed", active ? "true" : "false");
      });
      try {
        localStorage.setItem(viewStorageKey, currentView);
      } catch {}
      applyGalleryFilters();
    }

    const filterCtrl = document.getElementById("search-gallery")
      ? createMultiselectFilter({
          state: galleryState,
          getItems: () => galleryItems,
          groups: [
            { title: "Sumber Gambar", stateKey: "sources", itemField: "source_type", options: GALLERY_SOURCES },
            { title: "Status Pemakaian", stateKey: "usageStatuses", itemField: "usage_status", options: GALLERY_USAGE_STATUSES },
            { title: "Penyimpanan", stateKey: "storages", itemField: "storage", options: GALLERY_STORAGES },
            { title: "Platform Digunakan", stateKey: "platforms", itemField: "platforms", options: ALL_PLATFORMS }
          ],
          onChange: applyGalleryFilters
        })
      : { syncIndicators: () => {} };

    searchInput?.addEventListener("input", () => {
      galleryState.search = searchInput.value;
      applyGalleryFilters();
    });

    resetEmptyBtn?.addEventListener("click", () => {
      galleryState.search = "";
      galleryState.sources = [];
      galleryState.usageStatuses = [];
      galleryState.storages = [];
      galleryState.platforms = [];
      if (searchInput) searchInput.value = "";
      filterCtrl.syncIndicators();
      applyGalleryFilters();
    });

    viewButtons.forEach((btn) => {
      btn.addEventListener("click", () => applyView(btn.getAttribute("data-gallery-view")));
    });

    applyView(currentView);
    if (!root) return;

    function openDetailModal(itemId) {
      const card = root.querySelector(`.drive-file-card[data-gallery-item="${itemId}"]`);
      const raw = card?.getAttribute("data-gallery-detail");
      if (!raw || typeof Swal === "undefined") return;

      let d = null;
      try {
        d = JSON.parse(raw);
      } catch {
        return;
      }

      const usages = Array.isArray(d.usages) ? d.usages : [];
      const usagesHtml = usages.length === 0
        ? `<p style="margin:0;font-size:12px;color:var(--muted-text);">Belum ada publikasi tercatat (belum digunakan di akun/platform mana pun).</p>`
        : `<ul class="drive-detail-usage-list">${usages.map((u) => {
            const pLabel = escapeHtml(u.platform_label || u.platform || "Platform");
            const acc = escapeHtml(u.account_name || u.account_id || "-");
            const kw = u.keyword ? `<span>${escapeHtml(u.keyword)}</span>` : "";
            const sched = u.scheduled_at ? `<span> &middot; ${escapeHtml(String(u.scheduled_at).replace("T", " "))} WIB</span>` : "";
            const pid = u.tebar_post_id ? `<span> &middot; #${escapeHtml(String(u.tebar_post_id).slice(0, 10))}</span>` : "";
            return `<li class="drive-detail-usage-item"><strong>${pLabel}</strong> &middot; ${acc}<div style="font-size:11px;color:var(--muted-text);margin-top:2px;">${kw}${sched}${pid}</div></li>`;
          }).join("")}</ul>`;

      const html = `
        <div class="drive-detail-modal">
          <div class="drive-detail-preview">
            <img src="${escapeHtml(d.preview_url)}" alt="${escapeHtml(d.name)}" />
          </div>
          <div class="drive-detail-meta-grid">
            <div><span class="drive-detail-meta-label">Sumber</span><span class="drive-detail-meta-val">${escapeHtml(d.source || "-")}</span></div>
            <div><span class="drive-detail-meta-label">Ukuran</span><span class="drive-detail-meta-val">${escapeHtml(String(d.size_kb || 0))} KB${d.dimensions ? ` &middot; ${escapeHtml(d.dimensions)}` : ""}</span></div>
            <div><span class="drive-detail-meta-label">Penyimpanan</span><span class="drive-detail-meta-val">${d.telegram ? "Telegram Storage + Cache" : "Disk Lokal Server"}</span></div>
            <div><span class="drive-detail-meta-label">Diunggah</span><span class="drive-detail-meta-val">${escapeHtml(d.created_at || "-")}</span></div>
            ${d.original_name && d.original_name !== d.name ? `<div style="grid-column:1 / -1;"><span class="drive-detail-meta-label">Nama File Asli</span><span class="drive-detail-meta-val">${escapeHtml(d.original_name)}</span></div>` : ""}
          </div>
          <div>
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted-text);margin-bottom:6px;">Digunakan di (${usages.length})</div>
            ${usagesHtml}
          </div>
        </div>
      `;

      Swal.fire({
        title: d.name || "Detail Gambar",
        html,
        width: 560,
        confirmButtonText: "Tutup",
        buttonsStyling: false,
        customClass: TEBAR_SWAL_CUSTOM_CLASS
      });
    }

    root.addEventListener("click", async (e) => {
      const btn = e.target.closest("[data-gallery-delete]");
      if (!btn) {
        const previewBtn = e.target.closest("[data-gallery-preview]");
        const itemEl = e.target.closest("[data-gallery-item]");
        const targetId = previewBtn?.getAttribute("data-gallery-preview") || itemEl?.getAttribute("data-gallery-item");
        if (targetId) {
          openDetailModal(targetId);
        }
        return;
      }
      const url = btn.getAttribute("data-gallery-delete");
      const itemId = btn.getAttribute("data-gallery-id") || btn.closest("[data-gallery-item]")?.getAttribute("data-gallery-item");
      const filename = btn.getAttribute("data-gallery-name") || "gambar ini";

      const confirmed = await swalConfirm({
        title: "Hapus Gambar dari Galeri?",
        text: `Hapus "${filename}" dari penyimpanan aplikasi?`,
        icon: "warning",
        confirmButtonText: "Ya, Hapus Gambar",
        danger: true
      });
      if (!confirmed) return;

      btn.disabled = true;
      swalLoading("Menghapus Gambar...", `Menghapus "${filename}"...`);
      try {
        const res = await fetch(url, {
          method: "DELETE",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          await swalAlert("error", "Gagal Menghapus Gambar", data?.message || `HTTP ${res.status}`);
          btn.disabled = false;
          return;
        }

        const itemEls = itemId ? root.querySelectorAll(`[data-gallery-item="${itemId}"]`) : [];
        itemEls.forEach((el) => el.remove());

        const idx = galleryItems.findIndex((it) => it.id === String(itemId));
        if (idx !== -1) galleryItems.splice(idx, 1);
        filterCtrl.syncIndicators();
        applyGalleryFilters();

        await swalAlert("success", "Gambar Dihapus", data.message || "Gambar berhasil dihapus dari galeri.");
        if (galleryItems.length === 0) {
          window.location.reload();
        }
      } catch (err) {
        await swalAlert("error", "Gagal Menghapus Gambar", err.message);
        btn.disabled = false;
      }
    });
  }

  function initLogoutAction() {
    const logoutForm = document.getElementById("logout-form");
    logoutForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const confirmed = await swalConfirm({
        title: "Keluar dari TEBAR?",
        text: "Sesi login Anda akan diakhiri.",
        icon: "question",
        confirmButtonText: "Ya, Keluar",
        danger: true
      });
      if (!confirmed) return;

      swalLoading("Mengakhiri Sesi...", "Mohon tunggu...");
      try {
        const res = await fetch(logoutForm.getAttribute("action"), {
          method: "POST",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
        });
        const data = await res.json().catch(() => ({}));
        window.location.href = data.redirect || "/login";
      } catch {
        logoutForm.submit();
      }
    });
  }

  function initUsersAdminPage() {
    const table = document.getElementById("users-table");
    const tbody = document.getElementById("users-tbody");
    if (!table || !tbody) return;

    const users = Array.isArray(window.__TEBAR_USERS_LIST__) ? window.__TEBAR_USERS_LIST__ : [];
    const baseUrl = window.__TEBAR_USERS_BASE__ || "/admin/users";
    const currentUid = Number(window.__TEBAR_CURRENT_USER_ID__ || 0);
    const searchInput = document.getElementById("search-users");

    const usersState = {
      search: "",
      roles: [],
      statuses: []
    };

    function renderUsersRows() {
      const q = usersState.search.trim().toLowerCase();
      const filtered = users.filter((u) => {
        const st = u.is_active ? "active" : "inactive";
        if (usersState.roles.length > 0 && !usersState.roles.includes(u.role)) return false;
        if (usersState.statuses.length > 0 && !usersState.statuses.includes(st)) return false;
        if (q && !`${u.name} ${u.email}`.toLowerCase().includes(q)) return false;
        return true;
      });

      const summary = document.getElementById("users-summary");
      if (summary) summary.textContent = `Menampilkan ${filtered.length} dari ${users.length} user · Khusus Admin`;

      if (filtered.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:28px;color:var(--muted-text);">Tidak ada user yang cocok.</td></tr>`;
        return;
      }

      tbody.innerHTML = filtered.map((u) => {
        const roleHtml = u.role === "admin"
          ? `<span class="role-pill is-admin">Admin</span>`
          : `<span class="role-pill is-user">User</span>`;
        const statusHtml = u.is_active
          ? `<span class="badge-status connected"><span class="dot"></span><span>Aktif</span></span>`
          : `<span class="badge-status disconnected"><span class="dot"></span><span>Nonaktif</span></span>`;
        const delHtml = Number(u.id) !== currentUid
          ? `<button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;" data-merge-user="${escapeHtml(String(u.id))}">Merge</button>
             <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;color:#b91c1c;border-color:#fecaca;" data-delete-user="${escapeHtml(String(u.id))}" data-delete-user-name="${escapeHtml(u.name)}">Hapus</button>`
          : "";
        return `
          <tr>
            <td>
              <div class="akun-cell">
                <div class="ws-row-initial" style="width:32px;height:32px;font-size:12px;">${escapeHtml(String(u.name || "U").slice(0, 1).toUpperCase())}</div>
                <div class="akun-info">
                  <span class="akun-name">${escapeHtml(u.name)}</span>
                  <span class="akun-username">${escapeHtml(u.email)}</span>
                </div>
              </div>
            </td>
            <td>${roleHtml}</td>
            <td><span style="font-size:12.5px;color:var(--body);">${u.owned_workspaces_count || 0} Pemilik &middot; ${u.member_workspaces_count || 0} Karyawan</span></td>
            <td>${statusHtml}</td>
            <td><span style="font-size:12.5px;color:var(--muted-text);">${escapeHtml(u.created_at_formatted || "-")}</span></td>
            <td style="text-align:right;">
              <div style="display:inline-flex;align-items:center;gap:6px;">
                <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;" data-edit-user="${escapeHtml(JSON.stringify(u))}">Edit</button>
                ${delHtml}
              </div>
            </td>
          </tr>
        `;
      }).join("");
    }

    const mappedForCounts = users.map((u) => ({ ...u, status_key: u.is_active ? "active" : "inactive" }));
    createMultiselectFilter({
      state: usersState,
      getItems: () => mappedForCounts,
      groups: [
        { title: "Role", stateKey: "roles", itemField: "role", options: [{ key: "admin", label: "Admin" }, { key: "user", label: "User" }] },
        { title: "Status Akun", stateKey: "statuses", itemField: "status_key", options: [{ key: "active", label: "Aktif" }, { key: "inactive", label: "Nonaktif" }] }
      ],
      onChange: renderUsersRows
    });

    searchInput?.addEventListener("input", () => {
      usersState.search = searchInput.value;
      renderUsersRows();
    });

    const userModal = document.getElementById("user-form-modal");
    const userForm = document.getElementById("admin-user-form");
    const modalTitle = document.getElementById("user-modal-title");
    const idInput = document.getElementById("user-form-id");
    const nameInput = document.getElementById("user-form-name");
    const emailInput = document.getElementById("user-form-email");
    const roleInput = document.getElementById("user-form-role");
    const passInput = document.getElementById("user-form-password");
    const passHint = document.getElementById("user-password-hint");
    const activeInput = document.getElementById("user-form-active");

    const closeUserModal = () => userModal?.classList.remove("open");
    document.getElementById("btn-close-user-modal")?.addEventListener("click", closeUserModal);
    document.getElementById("btn-cancel-user-modal")?.addEventListener("click", closeUserModal);
    userModal?.addEventListener("click", (e) => {
      if (e.target === userModal) closeUserModal();
    });

    function openUserModal(u = null) {
      if (!userModal) return;
      if (u) {
        if (modalTitle) modalTitle.textContent = `Edit User — ${u.name}`;
        if (idInput) idInput.value = String(u.id);
        if (nameInput) nameInput.value = u.name || "";
        if (emailInput) emailInput.value = u.email || "";
        if (roleInput) roleInput.value = u.role || "user";
        if (passInput) {
          passInput.value = "";
          passInput.required = false;
        }
        if (passHint) passHint.textContent = "(kosongkan jika tidak diubah)";
        if (activeInput) activeInput.checked = Boolean(u.is_active);
      } else {
        if (modalTitle) modalTitle.textContent = "Tambah User Baru";
        if (idInput) idInput.value = "";
        if (nameInput) nameInput.value = "";
        if (emailInput) emailInput.value = "";
        if (roleInput) roleInput.value = "user";
        if (passInput) {
          passInput.value = "";
          passInput.required = true;
        }
        if (passHint) passHint.textContent = "(minimal 6 karakter)";
        if (activeInput) activeInput.checked = true;
      }
      userModal.classList.add("open");
      nameInput?.focus();
    }

    document.querySelectorAll("[data-open-create-user]").forEach((btn) => {
      btn.addEventListener("click", () => openUserModal(null));
    });

    tbody.addEventListener("click", async (e) => {
      const editBtn = e.target.closest("[data-edit-user]");
      if (editBtn) {
        try {
          openUserModal(JSON.parse(editBtn.getAttribute("data-edit-user") || "{}"));
        } catch {}
        return;
      }

      const mergeBtn = e.target.closest("[data-merge-user]");
      if (mergeBtn) {
        openMergeModal(mergeBtn.getAttribute("data-merge-user") || "");
        return;
      }

      const delBtn = e.target.closest("[data-delete-user]");
      if (!delBtn) return;
      const uid = delBtn.getAttribute("data-delete-user");
      const uname = delBtn.getAttribute("data-delete-user-name") || "user ini";
      const confirmed = await swalConfirm({
        title: "Hapus User?",
        text: `Hapus akun "${uname}"? Semua pengaturan dan draft pribadinya akan ikut terhapus.`,
        icon: "warning",
        confirmButtonText: "Ya, Hapus User",
        danger: true
      });
      if (!confirmed) return;

      swalLoading("Menghapus User...", `Menghapus "${uname}"...`);
      try {
        const res = await fetch(`${baseUrl}/${encodeURIComponent(uid)}`, {
          method: "DELETE",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          await swalAlert("error", "Gagal Menghapus User", data?.message || `HTTP ${res.status}`);
          return;
        }
        await swalAlert("success", "User Dihapus", data.message || "User berhasil dihapus.");
        window.location.reload();
      } catch (err) {
        await swalAlert("error", "Gagal Menghapus User", err.message);
      }
    });

    userForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const uid = idInput?.value || "";
      const isEdit = uid !== "";
      const payloadBody = {
        name: nameInput?.value.trim() || "",
        email: emailInput?.value.trim() || "",
        role: roleInput?.value || "user",
        is_active: Boolean(activeInput?.checked)
      };
      if (passInput?.value) {
        payloadBody.password = passInput.value;
      }

      swalLoading(isEdit ? "Menyimpan Perubahan..." : "Menambahkan User...", "Memperbarui data user...");
      try {
        const res = await fetch(isEdit ? `${baseUrl}/${encodeURIComponent(uid)}` : baseUrl, {
          method: isEdit ? "PATCH" : "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify(payloadBody)
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
          await swalAlert("error", "Gagal Menyimpan User", firstErr || data?.message || `HTTP ${res.status}`);
          return;
        }
        closeUserModal();
        await swalAlert("success", isEdit ? "User Diperbarui" : "User Ditambahkan", data.message || "Data user tersimpan.");
        window.location.reload();
      } catch (err) {
        await swalAlert("error", "Gagal Menyimpan User", err.message);
      }
    });

    // Merge User Modal & AJAX Handler
    const mergeModal = document.getElementById("user-merge-modal");
    const mergeForm = document.getElementById("admin-user-merge-form");
    const mergeSourceSel = document.getElementById("merge-source-user");
    const mergeTargetSel = document.getElementById("merge-target-user");
    const closeMergeModal = () => mergeModal?.classList.remove("open");

    document.getElementById("btn-close-merge-modal")?.addEventListener("click", closeMergeModal);
    document.getElementById("btn-cancel-merge-modal")?.addEventListener("click", closeMergeModal);
    mergeModal?.addEventListener("click", (e) => {
      if (e.target === mergeModal) closeMergeModal();
    });

    function syncMergeTargetOptions() {
      if (!mergeSourceSel || !mergeTargetSel) return;
      const srcId = String(mergeSourceSel.value || "");
      const prevTarget = String(mergeTargetSel.value || "");
      const targetCandidates = users.filter((u) => String(u.id) !== srcId);
      mergeTargetSel.innerHTML = targetCandidates.map((u) =>
        `<option value="${escapeHtml(String(u.id))}">${escapeHtml(u.name)} (${escapeHtml(u.email)}) — ${u.role === "admin" ? "Admin" : "User"}</option>`
      ).join("");
      if (targetCandidates.some((u) => String(u.id) === prevTarget)) {
        mergeTargetSel.value = prevTarget;
      }
    }

    function openMergeModal(preferredSourceId = "") {
      if (!mergeModal || !mergeSourceSel || !mergeTargetSel) return;
      const sourceCandidates = users.filter((u) => Number(u.id) !== currentUid);
      if (sourceCandidates.length === 0 || users.length < 2) {
        swalAlert("info", "Minimal 2 User", "Dibutuhkan minimal 2 akun user untuk melakukan merge.");
        return;
      }
      mergeSourceSel.innerHTML = sourceCandidates.map((u) =>
        `<option value="${escapeHtml(String(u.id))}">${escapeHtml(u.name)} (${escapeHtml(u.email)}) — ${u.role === "admin" ? "Admin" : "User"}</option>`
      ).join("");
      if (preferredSourceId && sourceCandidates.some((u) => String(u.id) === String(preferredSourceId))) {
        mergeSourceSel.value = String(preferredSourceId);
      }
      syncMergeTargetOptions();
      mergeModal.classList.add("open");
    }

    mergeSourceSel?.addEventListener("change", syncMergeTargetOptions);
    document.querySelectorAll("[data-open-merge-user]").forEach((btn) => {
      btn.addEventListener("click", () => openMergeModal(""));
    });

    mergeForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const srcId = mergeSourceSel?.value || "";
      const tgtId = mergeTargetSel?.value || "";
      if (!srcId || !tgtId || srcId === tgtId) {
        await swalAlert("warning", "Pilihan Tidak Valid", "Akun sumber dan tujuan harus berbeda.");
        return;
      }
      const srcUser = users.find((u) => String(u.id) === String(srcId));
      const tgtUser = users.find((u) => String(u.id) === String(tgtId));
      const confirmed = await swalConfirm({
        title: "Gabungkan Akun User?",
        text: `Akun "${srcUser?.name || srcId}" (${srcUser?.email || ""}) akan digabung ke "${tgtUser?.name || tgtId}" (${tgtUser?.email || ""}) dan akun sumber dihapus permanen.`,
        icon: "warning",
        confirmButtonText: "Ya, Gabungkan User",
        danger: true
      });
      if (!confirmed) return;

      swalLoading("Menggabungkan User...", "Memindahkan workspace, media, draft, dan pengaturan...");
      try {
        const res = await fetch(`${baseUrl}/merge`, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({
            source_user_id: Number(srcId),
            target_user_id: Number(tgtId)
          })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
          await swalAlert("error", "Merge User Gagal", firstErr || data?.message || `HTTP ${res.status}`);
          return;
        }
        closeMergeModal();
        await swalAlert("success", "Merge User Berhasil", data.message || "Akun berhasil digabungkan.");
        window.location.reload();
      } catch (err) {
        await swalAlert("error", "Merge User Gagal", err.message);
      }
    });

    // Import / Buat User dari app.damaijaya.my.id
    const erpModal = document.getElementById("erp-user-import-modal");
    const erpKeyBox = document.getElementById("erp-api-key-box");
    const erpKeyInput = document.getElementById("erp-import-api-key");
    const erpSearchInput = document.getElementById("erp-user-search");
    const erpFetchBtn = document.getElementById("btn-fetch-erp-users");
    const erpToggleKeyBtn = document.getElementById("btn-toggle-erp-key");
    const erpStatusEl = document.getElementById("erp-user-status");
    const erpTbody = document.getElementById("erp-users-tbody");
    const erpSelectAll = document.getElementById("erp-select-all");
    const erpCountEl = document.getElementById("erp-selected-count");
    const erpImportBtn = document.getElementById("btn-submit-erp-import");
    const erpCfg = window.__TEBAR_ERP_USER_CFG__ || {};
    let loadedErpUsers = [];

    const closeErpModal = () => erpModal?.classList.remove("open");
    document.getElementById("btn-close-erp-modal")?.addEventListener("click", closeErpModal);
    document.getElementById("btn-cancel-erp-modal")?.addEventListener("click", closeErpModal);
    erpModal?.addEventListener("click", (e) => {
      if (e.target === erpModal) closeErpModal();
    });

    erpToggleKeyBtn?.addEventListener("click", () => {
      if (!erpKeyBox) return;
      erpKeyBox.hidden = !erpKeyBox.hidden;
      if (!erpKeyBox.hidden) erpKeyInput?.focus();
    });

    function updateErpSelectionCount() {
      const checked = erpTbody ? erpTbody.querySelectorAll("input[data-erp-check]:checked").length : 0;
      if (erpCountEl) erpCountEl.textContent = `${checked} user dipilih`;
      if (erpImportBtn) erpImportBtn.disabled = checked === 0;
    }

    function renderErpUsersTable(list) {
      if (!erpTbody) return;
      if (!Array.isArray(list) || list.length === 0) {
        erpTbody.innerHTML = `<tr><td colspan="4" style="text-align:center;padding:24px;color:var(--muted-text);">Tidak ada user yang cocok di ${escapeHtml(erpCfg.host || "app.damaijaya.my.id")}.</td></tr>`;
        updateErpSelectionCount();
        return;
      }

      erpTbody.innerHTML = list.map((u, idx) => {
        const existsBadge = u.already_exists
          ? `<span class="badge-status connected"><span class="dot"></span><span>Sudah di TEBAR</span></span>`
          : `<span class="badge-status" style="background:rgba(37,99,235,0.08);color:var(--primary);"><span>Belum Ada</span></span>`;
        const sug = u.suggested_role === "admin" ? "admin" : "user";
        return `
          <tr>
            <td>
              <input type="checkbox" data-erp-check="${idx}" ${u.already_exists ? "" : ""} />
            </td>
            <td>
              <div style="font-weight:600;color:var(--heading);">${escapeHtml(u.name)}</div>
              <div style="font-size:11.5px;color:var(--muted-text);">${escapeHtml(u.email)} &middot; <span style="color:var(--body);">${escapeHtml(u.role_name)}</span></div>
            </td>
            <td>
              <select class="field-control" data-erp-role="${idx}" style="height:30px;font-size:12px;min-width:110px;" ${u.already_exists ? "disabled" : ""}>
                <option value="user" ${sug === "user" ? "selected" : ""}>User</option>
                <option value="admin" ${sug === "admin" ? "selected" : ""}>Admin</option>
              </select>
            </td>
            <td>${existsBadge}</td>
          </tr>
        `;
      }).join("");

      if (erpSelectAll) erpSelectAll.checked = false;
      updateErpSelectionCount();
    }

    erpTbody?.addEventListener("change", (e) => {
      if (e.target.matches("input[data-erp-check]")) {
        updateErpSelectionCount();
      }
    });

    erpSelectAll?.addEventListener("change", () => {
      if (!erpTbody) return;
      const want = Boolean(erpSelectAll.checked);
      erpTbody.querySelectorAll("input[data-erp-check]").forEach((cb) => {
        const idx = Number(cb.getAttribute("data-erp-check"));
        const row = loadedErpUsers[idx];
        cb.checked = want ? Boolean(row && !row.already_exists) : false;
      });
      updateErpSelectionCount();
    });

    async function loadErpUsers({ silent = false } = {}) {
      if (!erpFetchBtn) return;
      erpFetchBtn.disabled = true;
      if (erpStatusEl) {
        erpStatusEl.style.color = "var(--muted-text)";
        erpStatusEl.textContent = `Mengambil daftar user dari ${erpCfg.host || "app.damaijaya.my.id"}...`;
      }
      if (!silent) {
        swalLoading("Memuat User ERP...", `Menghubungi ${erpCfg.host || "app.damaijaya.my.id"}...`);
      }
      try {
        const res = await fetch(`${baseUrl}/erp`, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({
            search: erpSearchInput?.value?.trim() || "",
            erp_api_key: erpKeyInput?.value?.trim() || "",
            save_api_key: true
          })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          if (data.needs_api_key && erpKeyBox) {
            erpKeyBox.hidden = false;
            erpKeyInput?.focus();
          }
          const msg = data?.message || `HTTP ${res.status}`;
          if (erpStatusEl) {
            erpStatusEl.style.color = "#b91c1c";
            erpStatusEl.textContent = msg;
          }
          if (!silent) await swalAlert("error", "Gagal Memuat User ERP", msg);
          return;
        }
        if (window.Swal && !silent && Swal.isVisible()) Swal.close();
        if (erpKeyBox && data.has_saved_key) {
          erpKeyBox.hidden = true;
          erpCfg.has_api_key = true;
        }
        loadedErpUsers = Array.isArray(data.users) ? data.users : [];
        const newCount = loadedErpUsers.filter((u) => !u.already_exists).length;
        if (erpStatusEl) {
          erpStatusEl.style.color = "#047857";
          erpStatusEl.textContent = `Ditemukan ${loadedErpUsers.length} user aktif di ${erpCfg.host || "app.damaijaya.my.id"} (${newCount} belum terdaftar di TEBAR).`;
        }
        renderErpUsersTable(loadedErpUsers);
      } catch (err) {
        if (erpStatusEl) {
          erpStatusEl.style.color = "#b91c1c";
          erpStatusEl.textContent = err.message;
        }
        if (!silent) await swalAlert("error", "Error Jaringan", err.message);
      } finally {
        erpFetchBtn.disabled = false;
      }
    }

    document.querySelectorAll("[data-open-erp-users]").forEach((btn) => {
      btn.addEventListener("click", () => {
        if (!erpModal) return;
        erpModal.classList.add("open");
        if (erpCfg.has_api_key) {
          loadErpUsers({ silent: true });
        } else if (erpKeyBox) {
          erpKeyBox.hidden = false;
          erpKeyInput?.focus();
        }
      });
    });

    erpFetchBtn?.addEventListener("click", () => loadErpUsers({ silent: false }));
    erpSearchInput?.addEventListener("keydown", (e) => {
      if (e.key === "Enter") {
        e.preventDefault();
        loadErpUsers({ silent: false });
      }
    });

    erpImportBtn?.addEventListener("click", async () => {
      if (!erpTbody) return;
      const selected = [];
      erpTbody.querySelectorAll("input[data-erp-check]:checked").forEach((cb) => {
        const idx = Number(cb.getAttribute("data-erp-check"));
        const item = loadedErpUsers[idx];
        const roleSel = erpTbody.querySelector(`select[data-erp-role="${idx}"]`);
        if (item) {
          selected.push({
            erp_id: String(item.erp_id || ""),
            name: item.name,
            email: item.email,
            role: roleSel?.value || item.suggested_role || "user"
          });
        }
      });

      if (selected.length === 0) {
        await swalAlert("warning", "Belum Ada User Dipilih", "Centang minimal satu user untuk dibuat atau ditautkan.");
        return;
      }

      swalLoading("Membuat Akun User...", `Memproses ${selected.length} user dari ${erpCfg.host || "app.damaijaya.my.id"}...`);
      try {
        const res = await fetch(`${baseUrl}/import-erp`, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({ users: selected })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
          await swalAlert("error", "Import User Gagal", firstErr || data?.message || `HTTP ${res.status}`);
          return;
        }
        closeErpModal();
        await swalAlert("success", "Berhasil Import User", data.message || "User berhasil dibuat.");
        window.location.reload();
      } catch (err) {
        await swalAlert("error", "Import User Gagal", err.message);
      }
    });
  }

  function initUserDropdownMenu() {
    const btn = document.getElementById("btn-user-menu");
    const popover = document.getElementById("user-menu-popover");
    if (!btn || !popover) return;

    const closeMenu = () => {
      popover.classList.remove("open");
      btn.setAttribute("aria-expanded", "false");
    };

    btn.addEventListener("click", (e) => {
      e.stopPropagation();
      const willOpen = !popover.classList.contains("open");
      popover.classList.toggle("open", willOpen);
      btn.setAttribute("aria-expanded", willOpen ? "true" : "false");
    });

    document.addEventListener("click", (e) => {
      if (!popover.contains(e.target) && !btn.contains(e.target)) {
        closeMenu();
      }
    });

    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") closeMenu();
    });
  }

  function initSidebarToggle() {
    const toggleBtn = document.getElementById("btn-toggle-sidebar");
    const shell = document.getElementById("app-shell");
    if (toggleBtn && shell) {
      toggleBtn.addEventListener("click", () => {
        shell.classList.toggle("sidebar-collapsed");
      });
    }
  }

  window.TebarApp = { showToast, swalAlert, swalConfirm, swalLoading };

  document.addEventListener("DOMContentLoaded", () => {
    initSidebarToggle();
    initUserDropdownMenu();
    initLogoutAction();
    initWorkspaceUI();
    initConfigModal();
    initAkunPage();
    initPostsPage();
    initPostComposerPage();
    initBulkPostPage();
    initGalleryPage();
    initUsersAdminPage();
    if (window.__TEBAR_FLASH__) showToast(window.__TEBAR_FLASH__, "success");
  });
})();
