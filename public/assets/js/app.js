/* ==========================================================================
   TEBAR Laravel Frontend — Standard Multiselect Filter, /akun & /posts
   ========================================================================== */

(function () {
  "use strict";

  const PLATFORM_ICONS = {
    instagram: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>',
    tiktok: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/></svg>',
    x: '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 4l16 16M20 4L4 20"/></svg>',
    whatsapp: '<img src="/assets/images/whatsapp-logo.avif" alt="WhatsApp" style="width:14px;height:14px;border-radius:9999px;object-fit:cover;display:block;" />',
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
    { key: "whatsapp", label: "WhatsApp" },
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

  const POST_SCHEDULES = [
    { key: "scheduled", label: "Terjadwal" },
    { key: "unscheduled", label: "Tidak Terjadwal" }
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
    accounts: [],
    statuses: initialStatus.slice(),
    schedules: [],
    sortKey: "scheduled_ts",
    sortDir: "desc"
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

    if (!openBtn || !modal || !sectionsEl) return { syncIndicators: () => {}, refreshCounts: () => {} };

    let draft = {};
    const groupSearchTerms = {};

    function resolveGroupOptions(g) {
      return typeof g.getOptions === "function" ? g.getOptions(draft) : (g.options || []);
    }

    function syncIndicators() {
      const activeChips = [];
      config.groups.forEach((g) => {
        const opts = resolveGroupOptions(g);
        const selected = config.state[g.stateKey] || [];
        selected.forEach((val) => {
          const opt = opts.find((o) => o.key === val);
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
          const opts = resolveGroupOptions(g);
          const q = String(groupSearchTerms[g.stateKey] || "").trim().toLowerCase();
          const filteredOpts = q
            ? opts.filter((opt) => `${opt.label || ""} ${opt.searchText || ""}`.toLowerCase().includes(q))
            : opts;
          const optionsHtml = filteredOpts.length > 0
            ? filteredOpts
                .map((opt) => {
                  const customCnt = typeof config.getCount === "function" ? config.getCount(g, opt, items) : null;
                  const cnt = customCnt !== null && customCnt !== undefined
                    ? customCnt
                    : items.filter((item) => item[g.itemField] === opt.key).length;
                  const isChecked = selected.includes(opt.key);
                  return `
                    <label class="filter-check-pill ${isChecked ? "checked" : ""}">
                      <input type="checkbox" data-filter-group="${escapeHtml(g.stateKey)}" value="${escapeHtml(opt.key)}" ${isChecked ? "checked" : ""} />
                      <span>${escapeHtml(opt.label)}</span>
                      <span class="filter-check-count">${cnt}</span>
                    </label>
                  `;
                })
                .join("")
            : `<span style="font-size:12px;color:var(--muted-text);padding:4px 0;">${escapeHtml(g.emptyText || "Tidak ada opsi tersedia.")}</span>`;

          const showSearch = Boolean(g.searchable && opts.length > 5);
          const searchHtml = showSearch
            ? `<input type="search" class="filter-group-search" data-filter-group-search="${escapeHtml(g.stateKey)}" value="${escapeHtml(groupSearchTerms[g.stateKey] || "")}" placeholder="${escapeHtml(g.searchPlaceholder || "Cari...")}" autocomplete="off" />`
            : "";
          const scrollCls = opts.length > 8 ? " is-scrollable" : "";

          return `
            <div class="filter-modal-section">
              <div class="filter-section-head">
                <span class="filter-section-title">${escapeHtml(g.title)}${opts.length > 0 ? ` (${opts.length})` : ""}</span>
                <button type="button" class="filter-clear-link" data-clear-group="${escapeHtml(g.stateKey)}">Kosongkan</button>
              </div>
              ${searchHtml}
              <div class="filter-options-grid${scrollCls}" data-filter-grid="${escapeHtml(g.stateKey)}">${optionsHtml}</div>
            </div>
          `;
        })
        .join("");

      sectionsEl.querySelectorAll("[data-filter-group-search]").forEach((inp) => {
        inp.addEventListener("input", () => {
          const gk = inp.getAttribute("data-filter-group-search");
          const caretPos = inp.selectionStart;
          groupSearchTerms[gk] = inp.value;
          renderModalSections();
          const refreshed = sectionsEl.querySelector(`[data-filter-group-search="${gk}"]`);
          if (refreshed) {
            refreshed.focus();
            if (typeof caretPos === "number") refreshed.setSelectionRange(caretPos, caretPos);
          }
        });
      });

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
      if (typeof config.onOpen === "function") {
        config.onOpen(renderModalSections);
      }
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
    const statusDetail = acc.expired_reason
      ? String(acc.expired_reason)
      : acc.permission_issues_count > 0
        ? `${acc.permission_issues_count} izin perlu diperiksa`
        : "";

    const followersText = typeof acc.followers_count === "number"
      ? ` · ${acc.followers_count.toLocaleString("id-ID")} pengikut`
      : "";
    const isWa = acc.provider === "gowa_whatsapp" && acc.wa_connection_id;
    const isWaNl = acc.provider === "gowa_whatsapp_newsletter" && acc.wa_newsletter_id;
    const isIg = acc.platform === "instagram";
    const actionCell = (isWa || isWaNl || isIg)
      ? `<td style="text-align:right;width:48px;">
          <button
            type="button"
            class="action-dropdown-trigger"
            data-akun-action-trigger="${escapeHtml(acc.id)}"
            aria-haspopup="menu"
            aria-expanded="false"
            aria-label="Menu aksi ${escapeHtml(acc.display_name)}"
          >
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
          </button>
        </td>`
      : `<td style="width:48px;"></td>`;

    const isIgRelogin = acc.platform === "instagram" && Boolean(acc.has_aiograpi_connection) && acc.status !== "active";
    const cleanHandle = String(acc.username || "").replace(/^@+/, "").trim();
    const reloginAttrs = (statusDetail && isIgRelogin)
      ? ` data-relogin-ig-handle="${escapeHtml(cleanHandle)}" data-relogin-ig-session="${escapeHtml(acc.aiograpi_session_name || "")}" data-relogin-url="/akun?connect=instagram${cleanHandle && cleanHandle !== "—" ? `&relogin=${encodeURIComponent(cleanHandle)}` : ""}"`
      : "";
    const connList = Array.isArray(acc.connections) ? acc.connections : [];
    const connPillsHtml = connList.length > 0
      ? `<div class="akun-conn-pills">${connList.map((c, idx) => {
          const cls = c.status === "active" ? "is-ok" : "is-warn";
          const prefix = connList.length > 1 ? `${idx + 1}. ` : "";
          return `<span class="akun-conn-pill ${cls}">${escapeHtml(prefix + (c.label || c.key))}</span>`;
        }).join("")}</div>`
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
          ${connPillsHtml}
        </td>
        <td>
          <div class="connected-date">${escapeHtml(acc.connected_at_formatted)}</div>
          <div class="connected-ago">${escapeHtml(acc.connected_at_relative)}</div>
        </td>
        <td>
          <span class="badge-status ${escapeHtml(acc.badge_class)}${statusDetail ? " has-detail" : ""}"${statusDetail ? ` data-status-detail="${escapeHtml(statusDetail)}" data-status-title="Detail Status Akun"${reloginAttrs} role="button" tabindex="0"` : ""}>
            <span class="dot"></span>
            <span>${escapeHtml(acc.status_label)}</span>
            ${statusDetail ? `<svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>` : ""}
          </span>
        </td>
        ${actionCell}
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

    window.__TEBAR_RELOAD_POSTS_PAGE__ = async (opts = {}) => {
      if (opts.resetCounts) globalFilterCounts = null;
      await loadPostsPage(currentPage, { refresh: true, announce: false });
    };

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

    updateAkunCounts();
    renderAccountsTable();

    const akunMenu = document.getElementById("row-action-menu");
    let activeAkunTrigger = null;

    function closeAkunMenu() {
      if (akunMenu) akunMenu.classList.remove("open");
      if (activeAkunTrigger) {
        activeAkunTrigger.setAttribute("aria-expanded", "false");
        activeAkunTrigger = null;
      }
    }

    const swalClass = {
      popup: "tebar-swal-popup",
      title: "tebar-swal-title",
      htmlContainer: "tebar-swal-html",
      actions: "tebar-swal-actions",
      confirmButton: "btn-primary",
      cancelButton: "btn-secondary",
    };

    async function moveWaToWorkspace(acc) {
      const wsList = Array.isArray(window.__TEBAR_WORKSPACES_LIST__) ? window.__TEBAR_WORKSPACES_LIST__ : [];
      const activeWs = String(window.__TEBAR_ACTIVE_WORKSPACE_ID__ || "");
      const choices = wsList.filter((w) => String(w.id) !== activeWs);

      if (choices.length === 0) {
        if (typeof Swal !== "undefined") {
          await Swal.fire({
            icon: "info",
            title: "Tidak Ada Workspace Tujuan",
            text: "Buat workspace lain terlebih dahulu di menu Kelola Workspace.",
            buttonsStyling: false,
            customClass: swalClass,
          });
        }
        return;
      }

      const optionsHtml = choices.map((w) => `<option value="${escapeHtml(w.id)}">${escapeHtml(w.name)}</option>`).join("");
      const resSwal = await Swal.fire({
        title: `Pindahkan ${acc.display_name}`,
        html: `
          <div style="text-align:left;font-size:13px;color:#475569;margin-bottom:10px;">Cek dulu apa yang ikut pindah ke workspace tujuan:</div>
          <div style="text-align:left;margin-bottom:12px;">
            <label style="display:block;font-size:12.5px;font-weight:600;color:#0f172a;margin-bottom:5px;">Ke workspace</label>
            <select id="swal-move-ws-select" style="width:100%;height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px;font-family:inherit;">${optionsHtml}</select>
          </div>
          <div style="text-align:left;padding:10px 12px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;font-size:12px;color:#475569;line-height:1.5;">
            <div><strong>Ikut pindah:</strong> percakapan Inbox &amp; WA Newsletter terkait</div>
          </div>
        `,
        showCancelButton: true,
        confirmButtonText: "Pindahkan",
        cancelButtonText: "Batal",
        buttonsStyling: false,
        customClass: swalClass,
        preConfirm: () => document.getElementById("swal-move-ws-select")?.value || "",
      });

      if (!resSwal.isConfirmed || !resSwal.value) return;
      const moveRes = await fetch(`${window.__TEBAR_WA_BASE__ || "/api/whatsapp"}/${acc.wa_connection_id}/move`, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
        body: JSON.stringify({ workspace_id: resSwal.value }),
      });
      const moveData = await moveRes.json().catch(() => ({}));
      if (moveRes.ok && moveData.ok) {
        await Swal.fire({ icon: "success", title: "Berhasil Dipindahkan", text: moveData.message || "Akun dipindahkan.", buttonsStyling: false, customClass: swalClass });
        window.location.reload();
      } else {
        Swal.fire({ icon: "error", title: "Gagal Memindahkan", text: moveData.message || "Terjadi kesalahan.", buttonsStyling: false, customClass: swalClass });
      }
    }

    tbody.addEventListener("click", async (e) => {
      const trigger = e.target.closest("[data-akun-action-trigger]");
      if (!trigger || !akunMenu) return;
      e.stopPropagation();

      const accId = trigger.getAttribute("data-akun-action-trigger");
      const acc = accounts.find((a) => String(a.id) === String(accId));
      if (!acc) return;

      if (activeAkunTrigger === trigger && akunMenu.classList.contains("open")) {
        closeAkunMenu();
        return;
      }

      activeAkunTrigger = trigger;
      trigger.setAttribute("aria-expanded", "true");

      const isWa = acc.provider === "gowa_whatsapp" && acc.wa_connection_id;
      const isWaNl = acc.provider === "gowa_whatsapp_newsletter" && acc.wa_newsletter_id;
      const isIg = acc.platform === "instagram";

      if (isWaNl) {
        akunMenu.innerHTML = `<button type="button" class="action-dropdown-item" role="menuitem" data-akun-disconnect-nl="${acc.wa_newsletter_id}" style="color:#b91c1c;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/></svg><span>Putuskan</span></button>`;
      } else if (isWa) {
        akunMenu.innerHTML = `
          <button type="button" class="action-dropdown-item" role="menuitem" data-akun-menu="move">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
            <span>Pindahkan</span>
          </button>
          <button type="button" class="action-dropdown-item" role="menuitem" data-akun-menu="disconnect" style="color:#b91c1c;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/></svg>
            <span>Putuskan</span>
          </button>
        `;
      } else if (isIg) {
        let igHtml = "";
        if (!acc.has_aiograpi_connection) {
          igHtml += `<button type="button" class="action-dropdown-item" role="menuitem" data-akun-ig="link-new">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
            <span>Hubungkan Aiograpi (Koneksi 2)</span>
          </button>`;
        } else {
          const needsIgRelogin = acc.status !== "active" || acc.aiograpi_status !== "active";
          const reloginBtnHtml = `<button type="button" class="action-dropdown-item" role="menuitem" data-akun-ig="relogin"${needsIgRelogin ? ' style="color:#b45309;font-weight:700;"' : ""}>
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
              <span>Login Ulang Instagram</span>
            </button>`;
          if (needsIgRelogin) {
            igHtml += reloginBtnHtml;
          }
          igHtml += `
            <button type="button" class="action-dropdown-item" role="menuitem" data-akun-ig="sync">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>
              <span>Sync Sesi Aiograpi</span>
            </button>`;
          if (!needsIgRelogin) {
            igHtml += reloginBtnHtml;
          }
          igHtml += `
            <button type="button" class="action-dropdown-item" role="menuitem" data-akun-ig="proxy">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
              <span>${acc.aiograpi_has_proxy ? 'Ubah Proxy (Terpasang)' : 'Atur Proxy (Residential)'}</span>
            </button>
            <button type="button" class="action-dropdown-item" role="menuitem" data-akun-ig="export">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
              <span>Ekspor Session JSON</span>
            </button>`;
          if (!acc.has_tebar_connection) {
            igHtml += `
              <button type="button" class="action-dropdown-item" role="menuitem" data-akun-ig="pair-tebar">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                <span>Tautkan ke Akun Tebar</span>
              </button>
              <button type="button" class="action-dropdown-item" role="menuitem" data-akun-ig="move">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
                <span>Pindahkan</span>
              </button>`;
          }
          igHtml += `
            <button type="button" class="action-dropdown-item" role="menuitem" data-akun-ig="disconnect" style="color:#b91c1c;">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/></svg>
              <span>Putuskan Aiograpi</span>
            </button>`;
        }
        akunMenu.innerHTML = igHtml;
      }

      const rect = trigger.getBoundingClientRect();
      akunMenu.classList.add("open");
      const menuWidth = akunMenu.offsetWidth || 190;
      const left = Math.min(window.innerWidth - menuWidth - 10, Math.max(10, rect.right - menuWidth));
      const top = Math.min(window.innerHeight - (akunMenu.offsetHeight || 90) - 10, rect.bottom + 6);
      akunMenu.style.left = `${left}px`;
      akunMenu.style.top = `${top}px`;

      akunMenu.querySelector('[data-akun-ig="link-new"]')?.addEventListener("click", () => {
        closeAkunMenu();
        window.__TEBAR_OPEN_IG_LINK__?.(acc);
      });

      akunMenu.querySelector('[data-akun-ig="relogin"]')?.addEventListener("click", () => {
        closeAkunMenu();
        window.__TEBAR_OPEN_IG_RELOGIN__?.(acc);
      });

      akunMenu.querySelector('[data-akun-ig="sync"]')?.addEventListener("click", async () => {
        closeAkunMenu();
        Swal.fire({ title: "Memeriksa Sesi...", text: "Menyinkronkan sesi Aiograpi...", allowOutsideClick: false, showConfirmButton: false, customClass: swalClass, didOpen: () => Swal.showLoading() });
        const r = await fetch(`${window.__TEBAR_IG_BASE__ || "/api/instagram"}/${acc.aiograpi_connection_id}/sync`, {
          method: "POST",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
        });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok) {
          await Swal.fire({ icon: "success", title: "Sesi Aktif", text: d.message || "Selesai.", buttonsStyling: false, customClass: swalClass });
          window.location.reload();
        } else {
          const resSync = await Swal.fire({
            icon: "error",
            title: "Perlu Login Ulang Instagram",
            text: d.message || "Sesi Instagram berakhir. Silakan login ulang.",
            showCancelButton: true,
            confirmButtonText: "Login Ulang Instagram",
            cancelButtonText: "Tutup",
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (resSync.isConfirmed && window.__TEBAR_OPEN_IG_RELOGIN__) {
            window.__TEBAR_OPEN_IG_RELOGIN__(acc);
          } else {
            window.location.reload();
          }
        }
      });

      akunMenu.querySelector('[data-akun-ig="proxy"]')?.addEventListener("click", async () => {
        closeAkunMenu();
        const res = await Swal.fire({
          title: `Proxy Akun ${acc.name || acc.username || "Instagram"}`,
          html: `
            <div style="text-align:left;font-size:12.5px;color:#475569;margin-bottom:10px;line-height:1.5;">
              Gunakan <strong>1 proxy residential / mobile Indonesia khusus per 1 akun</strong> agar selaras dengan profil Aiograpi (<code>id_ID / GMT+07:00</code>) dan mencegah <code>AccountSuspended / challenge_required</code>. Kosongkan untuk menghapus proxy.
            </div>
            <input id="swal-ig-proxy-input" class="field-control" type="text" placeholder="http://user:pass@ip:port atau socks5://user:pass@ip:port" style="width:100%;height:38px;padding:0 12px;border:1px solid #cbd5e1;border-radius:8px;font-family:'JetBrains Mono',monospace;font-size:12px;" />
          `,
          showCancelButton: true,
          confirmButtonText: "Simpan Proxy",
          cancelButtonText: "Batal",
          buttonsStyling: false,
          customClass: swalClass,
          preConfirm: () => document.getElementById("swal-ig-proxy-input")?.value?.trim() || "",
        });
        if (!res.isConfirmed) return;
        const r = await fetch(`${window.__TEBAR_IG_BASE__ || "/api/instagram"}/${acc.aiograpi_connection_id}/proxy`, {
          method: "PATCH",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({ proxy: res.value || null }),
        });
        const d = await r.json().catch(() => ({}));
        await Swal.fire({
          icon: r.ok && d.ok ? "success" : "error",
          title: r.ok && d.ok ? "Proxy Diperbarui" : "Gagal Menyimpan Proxy",
          text: d.message || "Selesai.",
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (r.ok && d.ok) window.location.reload();
      });

      akunMenu.querySelector('[data-akun-ig="export"]')?.addEventListener("click", async () => {
        closeAkunMenu();
        const r = await fetch(`${window.__TEBAR_IG_BASE__ || "/api/instagram"}/${acc.aiograpi_connection_id}/export`, {
          headers: { Accept: "application/json" },
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || !d.ok) {
          Swal.fire({ icon: "error", title: "Gagal Ekspor", text: d.message || "Session JSON tidak tersedia.", buttonsStyling: false, customClass: swalClass });
          return;
        }
        const jsonStr = JSON.stringify({ session_name: d.session_name, settings: d.settings }, null, 2);
        const res = await Swal.fire({
          title: `Session JSON (${d.session_name})`,
          html: `<div style="text-align:left;font-size:11.5px;color:#92400e;background:#fffbeb;border:1px solid #fcd34d;padding:7px 10px;border-radius:8px;margin-bottom:8px;line-height:1.45;">Jangan jalankan file session ini secara bersamaan di 2 server/perangkat berbeda agar fingerprint <code>id_ID / GMT+07:00</code> tidak memicu checkpoint Instagram.</div><textarea id="swal-ig-export-box" readonly style="width:100%;height:170px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-family:'JetBrains Mono',monospace;font-size:11px;">${escapeHtml(jsonStr)}</textarea>`,
          showCancelButton: true,
          confirmButtonText: "Unduh .json",
          cancelButtonText: "Salin & Tutup",
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (res.isConfirmed) {
          const blob = new Blob([jsonStr], { type: "application/json" });
          const a = document.createElement("a");
          a.href = URL.createObjectURL(blob);
          a.download = `${d.session_name || "instagram-session"}.json`;
          a.click();
          URL.revokeObjectURL(a.href);
        } else {
          navigator.clipboard?.writeText(jsonStr);
        }
      });

      akunMenu.querySelector('[data-akun-ig="pair-tebar"]')?.addEventListener("click", () => {
        closeAkunMenu();
        window.__TEBAR_OPEN_IG_PAIR__?.(acc);
      });

      akunMenu.querySelector('[data-akun-ig="move"]')?.addEventListener("click", async () => {
        closeAkunMenu();
        const wsList = Array.isArray(window.__TEBAR_WORKSPACES_LIST__) ? window.__TEBAR_WORKSPACES_LIST__ : [];
        const activeWs = String(window.__TEBAR_ACTIVE_WORKSPACE_ID__ || "");
        const choices = wsList.filter((w) => String(w.id) !== activeWs);
        if (choices.length === 0) {
          await Swal.fire({ icon: "info", title: "Tidak Ada Workspace Tujuan", text: "Buat workspace lain terlebih dahulu di Kelola Workspace.", buttonsStyling: false, customClass: swalClass });
          return;
        }
        const optionsHtml = choices.map((w) => `<option value="${escapeHtml(w.id)}">${escapeHtml(w.name)}</option>`).join("");
        const resSwal = await Swal.fire({
          title: `Pindahkan ${acc.display_name}`,
          html: `<select id="swal-move-ig-ws" style="width:100%;height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px;">${optionsHtml}</select>`,
          showCancelButton: true,
          confirmButtonText: "Pindahkan",
          cancelButtonText: "Batal",
          buttonsStyling: false,
          customClass: swalClass,
          preConfirm: () => document.getElementById("swal-move-ig-ws")?.value || "",
        });
        if (!resSwal.isConfirmed || !resSwal.value) return;
        const r = await fetch(`${window.__TEBAR_IG_BASE__ || "/api/instagram"}/${acc.aiograpi_connection_id}/move`, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
          body: JSON.stringify({ workspace_id: resSwal.value }),
        });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok) window.location.reload();
        else Swal.fire({ icon: "error", title: "Gagal Memindahkan", text: d.message || "Terjadi kesalahan.", buttonsStyling: false, customClass: swalClass });
      });

      akunMenu.querySelector('[data-akun-ig="disconnect"]')?.addEventListener("click", async () => {
        closeAkunMenu();
        const c = await Swal.fire({
          icon: "warning",
          title: "Putuskan Koneksi Aiograpi?",
          html: `<div style="font-size:13px;color:#475569;margin-bottom:10px;">Putuskan koneksi Aiograpi untuk <strong>${escapeHtml(acc.display_name)}</strong>? ${acc.has_tebar_connection ? "Koneksi Tebar API tetap dipertahankan." : ""}</div>
            <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:#b91c1c;cursor:pointer;">
              <input type="checkbox" id="swal-ig-delete-remote" />
              <span>Hapus juga file session di server Aiograpi</span>
            </label>`,
          showCancelButton: true,
          confirmButtonText: "Ya, Putuskan",
          cancelButtonText: "Batal",
          buttonsStyling: false,
          customClass: swalClass,
          preConfirm: () => Boolean(document.getElementById("swal-ig-delete-remote")?.checked),
        });
        if (!c.isConfirmed) return;
        const qs = c.value ? "?delete_remote=1" : "";
        const r = await fetch(`${window.__TEBAR_IG_DELETE_BASE__ || "/instagram/connections"}/${acc.aiograpi_connection_id}${qs}`, {
          method: "DELETE",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
        });
        if (r.ok) window.location.reload();
      });

      akunMenu.querySelector("[data-akun-disconnect-nl]")?.addEventListener("click", async () => {
        closeAkunMenu();
        const c = await Swal.fire({
          icon: "warning",
          title: "Putuskan WA Newsletter?",
          text: `Putuskan "${acc.display_name}" dari workspace ini?`,
          showCancelButton: true,
          confirmButtonText: "Ya, Putuskan",
          cancelButtonText: "Batal",
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!c.isConfirmed) return;
        const r = await fetch(`/api/whatsapp/newsletters/${acc.wa_newsletter_id}`, {
          method: "DELETE",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
        });
        if (r.ok) window.location.reload();
      });

      akunMenu.querySelector('[data-akun-menu="move"]')?.addEventListener("click", () => {
        closeAkunMenu();
        moveWaToWorkspace(acc);
      });

      akunMenu.querySelector('[data-akun-menu="disconnect"]')?.addEventListener("click", async () => {
        closeAkunMenu();
        const c = await Swal.fire({
          icon: "warning",
          title: "Putuskan WhatsApp?",
          text: `Putuskan akun WhatsApp "${acc.display_name}" dari GOWA & workspace ini?`,
          showCancelButton: true,
          confirmButtonText: "Ya, Putuskan",
          cancelButtonText: "Batal",
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!c.isConfirmed) return;
        const r = await fetch(`${window.__TEBAR_WA_DELETE_BASE__ || "/whatsapp/connections"}/${acc.wa_connection_id}`, {
          method: "DELETE",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
        });
        if (r.ok) window.location.reload();
      });
    });

    document.addEventListener("click", (e) => {
      if (akunMenu && !akunMenu.contains(e.target) && !e.target.closest("[data-akun-action-trigger]")) {
        closeAkunMenu();
      }
    });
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

    const cancelItem = post.can_cancel
      ? `<button type="button" class="action-dropdown-item danger" role="menuitem" data-menu-cancel="${escapeHtml(post.id)}">
           <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
           <span>Batalkan</span>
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

    menu.innerHTML = editItem + duplicateItem + linkItem + cancelItem;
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
    menu.querySelector("[data-menu-cancel]")?.addEventListener("click", () => {
      const id = menu.querySelector("[data-menu-cancel]").getAttribute("data-menu-cancel");
      closeActionDropdown();
      confirmAndCancelPost(id);
    });
    menu.querySelector("[data-menu-duplicate]")?.addEventListener("click", () => {
      const id = menu.querySelector("[data-menu-duplicate]").getAttribute("data-menu-duplicate");
      closeActionDropdown();
      openPostActionModal("duplicate", id);
    });
  }

  const selectedPostRowIds = new Set();

  function renderPostRow(post) {
    const thumbHtml = post.thumb_url
      ? `<img class="post-thumb" src="${escapeHtml(post.thumb_url)}" alt="Media post" />`
      : "";
    const statusDetail = post.error_message ? String(post.error_message) : "";
    const statusDetailAttrs = statusDetail
      ? ` data-status-detail="${escapeHtml(statusDetail)}" data-status-title="Alasan Gagal Publish" role="button" tabindex="0"`
      : "";
    const statusInfoIcon = statusDetail
      ? `<svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>`
      : "";
    const canCancel = Boolean(post.can_cancel);
    const isChecked = canCancel && selectedPostRowIds.has(post.id);

    return `
      <tr>
        <td style="width:38px;">
          <input
            type="checkbox"
            class="post-row-check"
            data-post-row-id="${escapeHtml(post.id)}"
            aria-label="Pilih post untuk dibatalkan"
            style="width:15px;height:15px;accent-color:var(--primary);vertical-align:middle;${canCancel ? "cursor:pointer;" : "opacity:0.35;cursor:not-allowed;"}"
            ${canCancel ? "" : 'disabled title="Hanya post Terjadwal atau Draft yang bisa dibatalkan"'}
            ${isChecked ? "checked" : ""}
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
                ${post.publish_via_label ? `<span class="post-type-chip" style="${post.publish_via === "gowa" ? "background:#ecfdf5;color:#047857;border-color:#a7f3d0;" : "background:#eef2ff;color:#4338ca;border-color:#c7d2fe;"}">${escapeHtml(post.publish_via_label)}</span>` : ""}
                ${post.schedule_interval_label ? `<span class="post-type-chip">${escapeHtml(post.schedule_interval_label)}</span>` : ""}
              </div>
            </div>
          </div>
        </td>
        <td>
          <span class="badge-status ${escapeHtml(post.badge_class)}${statusDetail ? " has-detail" : ""}"${statusDetailAttrs}>
            <span class="dot"></span>
            <span>${escapeHtml(post.status_label)}</span>
            ${statusInfoIcon}
          </span>
        </td>
        <td>
          <div class="connected-date">${escapeHtml(post.scheduled_at_formatted)}</div>
          <div class="connected-ago">${escapeHtml(post.scheduled_at_relative)}</div>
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
      if (postsState.accounts.length > 0 && !postsState.accounts.includes(String(post.account_id || ""))) return false;
      if (postsState.statuses.length > 0 && !postsState.statuses.includes(post.status)) return false;
      if (postsState.schedules.length > 0 && !postsState.schedules.includes(post.schedule_state || "unscheduled")) return false;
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
    const totalLabel = String(payload.total_label ?? total);

    const badge = document.getElementById("posts-published-badge");
    if (badge) badge.textContent = `${pubCount} Sudah Publish`;
    const mobBadge = document.getElementById("mobile-posts-published");
    if (mobBadge) mobBadge.textContent = `${pubCount} terbit`;
    const ratio = document.getElementById("posts-ratio-text");
    if (ratio) ratio.textContent = `${pubCount}/${total} publish (hal. ini)`;
    const pillCount = document.getElementById("posts-count-pill");
    if (pillCount) pillCount.textContent = `${totalLabel} post`;
    renderTopbarMode();
  }

  function syncPostsBulkSelectionUI() {
    const cancelablePosts = posts.filter((p) => Boolean(p.can_cancel));
    const cancelableIds = new Set(cancelablePosts.map((p) => p.id));
    for (const id of Array.from(selectedPostRowIds)) {
      if (!cancelableIds.has(id)) selectedPostRowIds.delete(id);
    }

    const count = selectedPostRowIds.size;
    const bulkBar = document.getElementById("posts-bulk-bar");
    const countEl = document.getElementById("posts-bulk-selected-count");
    const selectAllEl = document.getElementById("posts-select-all");
    const bulkCancelBtn = document.getElementById("btn-posts-bulk-cancel");
    const bulkSchedSelectedBtn = document.getElementById("btn-posts-bulk-schedule-selected");

    if (bulkBar) bulkBar.hidden = count === 0;
    if (countEl) countEl.textContent = `${count} post dipilih`;
    if (bulkCancelBtn) bulkCancelBtn.disabled = count === 0;
    if (bulkSchedSelectedBtn) bulkSchedSelectedBtn.disabled = count === 0;

    if (selectAllEl) {
      if (cancelablePosts.length === 0) {
        selectAllEl.checked = false;
        selectAllEl.indeterminate = false;
        selectAllEl.disabled = true;
        selectAllEl.title = "Tidak ada post Terjadwal atau Draft di halaman ini";
      } else {
        selectAllEl.disabled = false;
        selectAllEl.title = "Pilih semua post yang bisa dibatalkan";
        selectAllEl.checked = count > 0 && count === cancelablePosts.length;
        selectAllEl.indeterminate = count > 0 && count < cancelablePosts.length;
      }
    }
  }

  async function confirmAndBulkCancelPosts() {
    const selectedPosts = posts.filter((p) => p.can_cancel && selectedPostRowIds.has(p.id));
    if (selectedPosts.length === 0) return;

    const swalClass = {
      popup: "tebar-swal-popup",
      title: "tebar-swal-title",
      htmlContainer: "tebar-swal-html",
      actions: "tebar-swal-actions",
      confirmButton: "btn-primary",
      cancelButton: "btn-secondary",
    };

    const confirmRes = typeof Swal !== "undefined"
      ? await Swal.fire({
          icon: "warning",
          title: `Batalkan ${selectedPosts.length} Post?`,
          html: `<div style="font-size:13px;line-height:1.55;">Sebanyak <strong>${selectedPosts.length} target post</strong> berstatus Terjadwal/Draft akan dibatalkan via Tebar API sebelum terbit.</div>`,
          showCancelButton: true,
          confirmButtonText: `Ya, Batalkan (${selectedPosts.length})`,
          cancelButtonText: "Kembali",
          reverseButtons: true,
          buttonsStyling: false,
          customClass: swalClass,
        })
      : { isConfirmed: true };

    if (!confirmRes.isConfirmed) return;

    if (typeof Swal !== "undefined") {
      Swal.fire({
        title: "Membatalkan Post...",
        text: `Memproses pembatalan ${selectedPosts.length} target post di Tebar API...`,
        allowOutsideClick: false,
        showConfirmButton: false,
        customClass: swalClass,
        didOpen: () => Swal.showLoading(),
      });
    }

    const items = selectedPosts.map((p) => ({
      post_id: p.post_id || p.id,
      account_id: p.account_id || null,
    }));

    try {
      const url = window.__TEBAR_POST_BULK_CANCEL_URL__ || "/api/posts/bulk-cancel";
      const res = await fetch(url, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-CSRF-TOKEN": csrfToken(),
        },
        body: JSON.stringify({ items }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        const msg = data?.error?.message || data?.message || `HTTP ${res.status}`;
        if (typeof Swal !== "undefined") {
          await Swal.fire({
            icon: "error",
            title: "Gagal Bulk Batalkan",
            text: msg,
            buttonsStyling: false,
            customClass: swalClass,
          });
        } else {
          showToast(`Gagal membatalkan post terpilih: ${msg}`);
        }
        return;
      }

      selectedPostRowIds.clear();
      if (typeof Swal !== "undefined") Swal.close();

      if (typeof window.__TEBAR_RELOAD_POSTS_PAGE__ === "function") {
        await window.__TEBAR_RELOAD_POSTS_PAGE__({ resetCounts: true });
      } else if (data.payload) {
        payload = data.payload;
        posts = Array.isArray(payload.posts) ? payload.posts : [];
        updatePostsCounts();
        renderPostsTable();
      }
      showToast(data.message || `${selectedPosts.length} post berhasil dibatalkan`);
    } catch (err) {
      if (typeof Swal !== "undefined") {
        await Swal.fire({
          icon: "error",
          title: "Gagal Bulk Batalkan",
          text: err?.message || "Terjadi kesalahan jaringan.",
          buttonsStyling: false,
          customClass: swalClass,
        });
      } else {
        showToast(`Gagal membatalkan post terpilih: ${err.message}`);
      }
    }
  }

  async function confirmAndCancelPost(rowId) {
    const post = posts.find((p) => p.id === rowId);
    if (!post || !post.can_cancel) return;

    const swalClass = {
      popup: "tebar-swal-popup",
      title: "tebar-swal-title",
      htmlContainer: "tebar-swal-html",
      actions: "tebar-swal-actions",
      confirmButton: "btn-primary",
      cancelButton: "btn-secondary",
    };

    const targetName = [post.display_name, post.username && post.username !== "—" ? post.username : ""]
      .filter(Boolean)
      .join(" ");
    const schedNote = post.scheduled_at_formatted ? ` (${post.scheduled_at_formatted})` : "";
    const confirmRes = typeof Swal !== "undefined"
      ? await Swal.fire({
          icon: "warning",
          title: "Batalkan Post?",
          html: `<div style="font-size:13px;line-height:1.55;">Post untuk <strong>${escapeHtml(targetName || post.platform_label || "akun ini")}</strong>${escapeHtml(schedNote)} akan dibatalkan via Tebar API sebelum terbit.</div>`,
          showCancelButton: true,
          confirmButtonText: "Ya, Batalkan",
          cancelButtonText: "Kembali",
          reverseButtons: true,
          buttonsStyling: false,
          customClass: swalClass,
        })
      : { isConfirmed: true };

    if (!confirmRes.isConfirmed) return;

    const base = window.__TEBAR_POST_UPDATE_BASE__ || "/api/posts";
    const targetPostId = post.post_id || rowId;
    const qs = post.account_id ? `?account_ids=${encodeURIComponent(post.account_id)}` : "";
    const url = `${base}/${encodeURIComponent(targetPostId)}${qs}`;

    if (typeof Swal !== "undefined") {
      Swal.fire({
        title: "Membatalkan Post...",
        text: "Mengirim permintaan pembatalan ke Tebar API...",
        allowOutsideClick: false,
        showConfirmButton: false,
        customClass: swalClass,
        didOpen: () => Swal.showLoading(),
      });
    }

    try {
      const res = await fetch(url, {
        method: "DELETE",
        headers: {
          Accept: "application/json",
          "X-CSRF-TOKEN": csrfToken(),
        },
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        const msg = data?.error?.message || data?.message || `HTTP ${res.status}`;
        if (typeof Swal !== "undefined") {
          await Swal.fire({
            icon: "error",
            title: "Gagal Membatalkan Post",
            text: msg,
            buttonsStyling: false,
            customClass: swalClass,
          });
        } else {
          showToast(`Gagal membatalkan post: ${msg}`);
        }
        return;
      }

      if (typeof Swal !== "undefined") Swal.close();

      if (typeof window.__TEBAR_RELOAD_POSTS_PAGE__ === "function") {
        await window.__TEBAR_RELOAD_POSTS_PAGE__({ resetCounts: true });
      } else if (data.payload) {
        payload = data.payload;
        posts = Array.isArray(payload.posts) ? payload.posts : [];
        updatePostsCounts();
        renderPostsTable();
      }
      showToast(data.message || "Post berhasil dibatalkan");
    } catch (err) {
      if (typeof Swal !== "undefined") {
        await Swal.fire({
          icon: "error",
          title: "Gagal Membatalkan Post",
          text: err?.message || "Terjadi kesalahan jaringan.",
          buttonsStyling: false,
          customClass: swalClass,
        });
      } else {
        showToast(`Gagal membatalkan post: ${err.message}`);
      }
    }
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

    const list = getFilteredSortedPosts();
    if (list.length === 0) {
      tbody.innerHTML = "";
      if (emptyEl) emptyEl.hidden = false;
      if (tableEl) tableEl.style.display = "none";
    } else {
      if (emptyEl) emptyEl.hidden = true;
      if (tableEl) tableEl.style.display = "";
      tbody.innerHTML = list.map(renderPostRow).join("");
    }

    const pageNum = Number(payload.page || 1);
    const totalLabel = String(payload.total_label ?? posts.length);
    const startRow = Number(payload.start_row ?? (posts.length > 0 ? 1 : 0));
    const endRow = Number(payload.end_row ?? posts.length);
    const rangeText = posts.length > 0 ? (startRow === endRow ? String(startRow) : `${startRow}–${endRow}`) : "0";
    const displayLabel = list.length !== posts.length
      ? `Menampilkan ${list.length} dari ${posts.length} post di Halaman ${pageNum} (total ${totalLabel} post)`
      : `Menampilkan ${rangeText} dari ${totalLabel} post (Halaman ${pageNum})`;

    const summary = document.getElementById("posts-summary");
    if (summary) {
      summary.textContent = `${displayLabel} · Sumber: ${payload.endpoint || "https://api.tebar.app/v1/posts"}`;
    }
    const footerCount = document.getElementById("posts-footer-count");
    if (footerCount) footerCount.textContent = displayLabel;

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

    tbody.querySelectorAll(".post-row-check").forEach((cb) => {
      cb.addEventListener("change", () => {
        const id = cb.getAttribute("data-post-row-id");
        if (!id || cb.disabled) return;
        if (cb.checked) selectedPostRowIds.add(id);
        else selectedPostRowIds.delete(id);
        syncPostsBulkSelectionUI();
      });
    });

    syncPostsBulkSelectionUI();
  }

  function initPostsPage() {
    const tbody = document.getElementById("posts-tbody");
    if (!tbody) return;

    document.getElementById("posts-select-all")?.addEventListener("change", (e) => {
      const checked = Boolean(e.target.checked);
      selectedPostRowIds.clear();
      if (checked) {
        posts.filter((p) => Boolean(p.can_cancel)).forEach((p) => selectedPostRowIds.add(p.id));
      }
      renderPostsTable();
    });

    document.getElementById("btn-posts-bulk-clear")?.addEventListener("click", () => {
      selectedPostRowIds.clear();
      renderPostsTable();
    });

    document.getElementById("btn-posts-bulk-cancel")?.addEventListener("click", () => {
      confirmAndBulkCancelPosts();
    });

    const bulkSchedModal = document.getElementById("posts-bulk-schedule-modal");
    const bulkSchedForm = document.getElementById("posts-bulk-schedule-form");
    const bulkSchedScopeEl = document.getElementById("bulk-sched-scope");
    const bulkSchedTitleEl = document.getElementById("posts-bulk-sched-title");
    const bulkSchedStartEl = document.getElementById("bulk-sched-start-at");
    const bulkSchedMinEl = document.getElementById("bulk-sched-interval-min");
    const bulkSchedMaxEl = document.getElementById("bulk-sched-interval-max");
    const bulkSchedUnitEl = document.getElementById("bulk-sched-interval-unit");
    const bulkSchedDistEl = document.getElementById("bulk-sched-dist-mode");
    const bulkSchedOrderEl = document.getElementById("bulk-sched-order-mode");
    const bulkSchedPreviewEl = document.getElementById("bulk-sched-preview-summary");
    const bulkSchedSubmitBtn = document.getElementById("btn-submit-posts-bulk-sched");

    function defaultWibBulkStartValue() {
      const dt = new Date(Date.now() + 10 * 60000);
      const parts = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Jakarta",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        hour12: false
      }).formatToParts(dt);
      const m = {};
      parts.forEach((p) => { m[p.type] = p.value; });
      const hh = m.hour === "24" ? "00" : m.hour;
      return `${m.year}-${m.month}-${m.day}T${hh}:${m.minute}`;
    }

    function updateBulkScheduleModalSummary() {
      if (!bulkSchedScopeEl) return;
      const selectedList = posts.filter((p) => p.can_cancel && selectedPostRowIds.has(p.id));
      const scope = bulkSchedScopeEl.value === "selected" && selectedList.length > 0 ? "selected" : "all_scheduled";
      const scheduledGlobalCount = globalFilterCounts?.statuses?.scheduled ?? null;
      const pageScheduledCount = posts.filter((p) => p.status === "scheduled").length;
      const minVal = Math.max(1, Number(bulkSchedMinEl?.value || 1));
      const maxVal = Math.max(minVal, Number(bulkSchedMaxEl?.value || minVal));
      const unitLabel = (bulkSchedUnitEl?.value || "hours") === "minutes" ? "menit" : "jam";
      const rangeText = maxVal > minVal ? `${minVal}–${maxVal} ${unitLabel}` : `${minVal} ${unitLabel}`;
      const startStr = (bulkSchedStartEl?.value || "").replace("T", " ");

      if (bulkSchedTitleEl) {
        bulkSchedTitleEl.textContent = scope === "selected"
          ? `Bulk Schedule (${selectedList.length} Post Terpilih)`
          : "Bulk Schedule (Semua Post Terjadwal)";
      }

      if (bulkSchedPreviewEl) {
        const distDesc = (bulkSchedDistEl?.value || "per_account") === "per_account"
          ? "per akun mulai sejajar"
          : "berurutan global";
        const targetInfo = scope === "selected"
          ? `${selectedList.length} post terpilih`
          : (scheduledGlobalCount !== null
              ? `${scheduledGlobalCount} post Terjadwal`
              : `semua post Terjadwal (min. ${pageScheduledCount}+)`);
        bulkSchedPreviewEl.textContent = startStr
          ? `Target: ${targetInfo} · Mulai ${startStr} WIB · jeda ${rangeText} · pola ${distDesc}.`
          : `Target: ${targetInfo} · jeda ${rangeText} · pola ${distDesc}.`;
      }
    }

    function openPostsBulkScheduleModal() {
      if (!bulkSchedModal) return;
      const selectedCount = posts.filter((p) => p.can_cancel && selectedPostRowIds.has(p.id)).length;
      if (selectedCount === 0) {
        showToast("Pilih minimal 1 post terlebih dahulu.");
        return;
      }
      if (bulkSchedScopeEl) {
        bulkSchedScopeEl.value = "selected";
      }
      if (bulkSchedStartEl && !bulkSchedStartEl.value) {
        bulkSchedStartEl.value = defaultWibBulkStartValue();
      }
      updateBulkScheduleModalSummary();
      bulkSchedModal.classList.add("open");
    }

    const closeBulkSchedModal = () => bulkSchedModal?.classList.remove("open");

    document.getElementById("btn-posts-bulk-schedule-selected")?.addEventListener("click", () => {
      openPostsBulkScheduleModal();
    });
    document.getElementById("btn-close-posts-bulk-sched")?.addEventListener("click", closeBulkSchedModal);
    document.getElementById("btn-cancel-posts-bulk-sched")?.addEventListener("click", closeBulkSchedModal);
    bulkSchedModal?.addEventListener("click", (e) => {
      if (e.target === bulkSchedModal) closeBulkSchedModal();
    });

    [bulkSchedStartEl, bulkSchedMinEl, bulkSchedMaxEl, bulkSchedUnitEl, bulkSchedDistEl, bulkSchedOrderEl]
      .filter(Boolean)
      .forEach((el) => el.addEventListener("change", updateBulkScheduleModalSummary));
    bulkSchedStartEl?.addEventListener("input", updateBulkScheduleModalSummary);

    bulkSchedForm?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const scope = bulkSchedScopeEl?.value === "selected" ? "selected" : "all_scheduled";
      const selectedPosts = posts.filter((p) => p.can_cancel && selectedPostRowIds.has(p.id));
      if (scope === "selected" && selectedPosts.length === 0) {
        showToast("Pilih minimal 1 post terlebih dahulu.");
        return;
      }

      const startAt = bulkSchedStartEl?.value || "";
      if (!startAt) {
        showToast("Waktu mulai terbit (WIB) wajib diisi.");
        return;
      }

      const intervalMin = Math.max(1, Number(bulkSchedMinEl?.value || 1));
      const intervalMax = Math.max(intervalMin, Number(bulkSchedMaxEl?.value || intervalMin));
      const intervalUnit = bulkSchedUnitEl?.value === "minutes" ? "minutes" : "hours";
      const distributionMode = bulkSchedDistEl?.value === "sequential" ? "sequential" : "per_account";
      const orderMode = bulkSchedOrderEl?.value === "random" ? "random" : "existing";

      const swalClass = {
        popup: "tebar-swal-popup",
        title: "tebar-swal-title",
        htmlContainer: "tebar-swal-html",
        actions: "tebar-swal-actions",
        confirmButton: "btn-primary",
        cancelButton: "btn-secondary",
      };

      const confirmRes = typeof Swal !== "undefined"
        ? await Swal.fire({
            icon: "question",
            title: scope === "selected" ? `Jadwalkan Ulang ${selectedPosts.length} Post?` : "Bulk Schedule Semua Post Terjadwal?",
            text: `Jadwal terbit akan diperbarui mulai ${startAt.replace("T", " ")} WIB (${distributionMode === "per_account" ? "per akun sejajar" : "berurutan global"}).`,
            showCancelButton: true,
            confirmButtonText: "Ya, Terapkan",
            cancelButtonText: "Batal",
            reverseButtons: true,
            buttonsStyling: false,
            customClass: swalClass,
          })
        : { isConfirmed: true };

      if (!confirmRes.isConfirmed) return;

      if (bulkSchedSubmitBtn) bulkSchedSubmitBtn.disabled = true;
      if (typeof Swal !== "undefined") {
        Swal.fire({
          title: "Memperbarui Jadwal...",
          text: "Mengatur ulang jadwal post via Tebar API & Aiograpi...",
          allowOutsideClick: false,
          showConfirmButton: false,
          customClass: swalClass,
          didOpen: () => Swal.showLoading(),
        });
      }

      try {
        const res = await fetch(window.__TEBAR_POST_BULK_SCHEDULE_URL__ || "/api/posts/bulk-schedule", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrfToken(),
          },
          body: JSON.stringify({
            scope,
            items: scope === "selected"
              ? selectedPosts.map((p) => ({
                  post_id: p.post_id || p.id,
                  account_id: p.account_id || null,
                  scheduled_ts: Number(p.scheduled_ts || 0),
                }))
              : [],
            filters: {
              platforms: postsState.platforms,
              accounts: postsState.accounts,
              q: postsState.search.trim(),
            },
            start_at: startAt,
            interval_min: intervalMin,
            interval_max: intervalMax,
            interval_unit: intervalUnit,
            distribution_mode: distributionMode,
            order_mode: orderMode,
          }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          const msg = data?.error?.message || data?.message || `HTTP ${res.status}`;
          if (typeof Swal !== "undefined") {
            await Swal.fire({
              icon: "error",
              title: "Gagal Bulk Schedule",
              text: msg,
              buttonsStyling: false,
              customClass: swalClass,
            });
          } else {
            showToast(`Gagal bulk schedule: ${msg}`);
          }
          return;
        }

        if (typeof Swal !== "undefined") Swal.close();
        closeBulkSchedModal();
        if (scope === "selected") selectedPostRowIds.clear();

        if (typeof window.__TEBAR_RELOAD_POSTS_PAGE__ === "function") {
          await window.__TEBAR_RELOAD_POSTS_PAGE__({ resetCounts: true });
        } else if (data.payload) {
          payload = data.payload;
          posts = Array.isArray(payload.posts) ? payload.posts : [];
          updatePostsCounts();
          renderPostsTable();
        }
        showToast(data.message || "Jadwal massal berhasil diperbarui.");
      } catch (err) {
        if (typeof Swal !== "undefined") {
          await Swal.fire({
            icon: "error",
            title: "Gagal Bulk Schedule",
            text: err?.message || "Terjadi kesalahan jaringan.",
            buttonsStyling: false,
            customClass: swalClass,
          });
        } else {
          showToast(`Gagal bulk schedule: ${err.message}`);
        }
      } finally {
        if (bulkSchedSubmitBtn) bulkSchedSubmitBtn.disabled = false;
      }
    });

    let globalFilterCounts = payload.filter_counts || null;
    let isLoadingCounts = false;

    const hasServerFilters = () =>
      postsState.platforms.length > 0 ||
      postsState.accounts.length > 0 ||
      postsState.statuses.length > 0 ||
      postsState.schedules.length > 0 ||
      postsState.search.trim() !== "";

    function buildPostAccountOptions() {
      const byId = new Map();
      const upsert = (id, label, searchText, sortPlat) => {
        const cleanId = String(id || "").trim();
        if (!cleanId) return;
        if (!byId.has(cleanId)) {
          byId.set(cleanId, {
            key: cleanId,
            label: label || cleanId,
            searchText: searchText || label || cleanId,
            sortPlat: sortPlat || "",
          });
        }
      };

      const accList = Array.isArray(payload.accounts) ? payload.accounts : [];
      accList.forEach((acc) => {
        const id = String(acc?.id || "");
        if (!id) return;
        if (acc.has_tebar_connection === false && (id.startsWith("ig_priv:") || id.startsWith("wa:") || id.startsWith("wa_nl:"))) {
          return;
        }
        const uname = String(acc.username || "").trim();
        const dname = String(acc.display_name || "").trim();
        const platLabel = String(acc.platform_label || acc.platform || "").trim();
        const primary = uname && uname !== "—" ? uname : (dname || id);
        const label = platLabel ? `${primary} · ${platLabel}` : primary;
        upsert(id, label, `${primary} ${dname} ${platLabel}`, platLabel);
      });

      const metaMap = globalFilterCounts?.account_meta;
      if (metaMap && typeof metaMap === "object") {
        Object.values(metaMap).forEach((m) => {
          if (m && m.key) upsert(m.key, m.label, `${m.label} ${m.platform_label || ""}`, m.platform_label || "");
        });
      }

      posts.forEach((p) => {
        const aid = String(p?.account_id || "").trim();
        if (!aid) return;
        const uname = String(p.username || "").trim();
        const dname = String(p.display_name || "").trim();
        const platLabel = String(p.platform_label || p.platform || "").trim();
        const primary = uname && uname !== "—" ? uname : (dname || aid);
        const label = platLabel ? `${primary} · ${platLabel}` : primary;
        upsert(aid, label, `${primary} ${dname} ${platLabel}`, platLabel);
      });

      return Array.from(byId.values()).sort((a, b) => {
        const pCmp = String(a.sortPlat).localeCompare(String(b.sortPlat), "id");
        return pCmp !== 0 ? pCmp : String(a.label).localeCompare(String(b.label), "id");
      });
    }

    const postsFilterCtrl = createMultiselectFilter({
      state: postsState,
      getItems: () => posts,
      groups: [
        { title: "Platform", stateKey: "platforms", itemField: "platform", options: ALL_PLATFORMS },
        {
          title: "Akun",
          stateKey: "accounts",
          itemField: "account_id",
          searchable: true,
          searchPlaceholder: "Cari username atau nama akun...",
          emptyText: "Belum ada akun tersedia.",
          getOptions: buildPostAccountOptions
        },
        { title: "Status Post", stateKey: "statuses", itemField: "status", options: POST_STATUSES },
        { title: "Jadwal", stateKey: "schedules", itemField: "schedule_state", options: POST_SCHEDULES }
      ],
      getCount: (group, opt) => {
        if (!globalFilterCounts) return null;
        if (group.stateKey === "platforms") return Number(globalFilterCounts.platforms?.[opt.key] ?? 0);
        if (group.stateKey === "accounts") return Number(globalFilterCounts.accounts?.[opt.key] ?? 0);
        if (group.stateKey === "statuses") return Number(globalFilterCounts.statuses?.[opt.key] ?? 0);
        if (group.stateKey === "schedules") return Number(globalFilterCounts.schedules?.[opt.key] ?? 0);
        return null;
      },
      onOpen: async (rerenderModal) => {
        if (globalFilterCounts || isLoadingCounts || !payload.has_api_key) return;
        if (!payload.has_more_pages && Number(payload.known_pages || 1) <= 1) return;
        isLoadingCounts = true;
        try {
          const apiUrl = window.__TEBAR_POSTS_API__ || "/api/posts";
          const res = await fetch(`${apiUrl}?counts_only=1`, { headers: { Accept: "application/json" } });
          if (res.ok) {
            const json = await res.json();
            if (json.ok && json.filter_counts) {
              globalFilterCounts = json.filter_counts;
              postsFilterCtrl.syncIndicators();
              rerenderModal();
            }
          }
        } catch (_) {
          // Non-fatal; falls back to current page counts
        } finally {
          isLoadingCounts = false;
        }
      },
      onChange: () => {
        loadPostsPage(1, {});
      }
    });

    const searchInput = document.getElementById("search-posts");
    let searchTimer = null;
    if (searchInput) {
      searchInput.addEventListener("input", () => {
        postsState.search = searchInput.value;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
          loadPostsPage(1, {});
        }, 280);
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

    let currentPage = Number(payload.page || 1);
    let currentLimit = String(payload.limit || 50) === "all" ? "all" : Number(payload.limit || 50);
    let isLoadingPage = false;

    function buildPageItems(page, knownPages, hasMore) {
      const items = [];
      const total = Math.max(1, knownPages);
      const addPage = (n) => {
        if (!items.some((x) => x.type === "page" && x.page === n)) {
          items.push({ type: "page", page: n });
        }
      };

      addPage(1);
      const winStart = Math.max(2, page - 2);
      const winEnd = Math.min(total, Math.max(5, page + 2));

      if (winStart > 2) {
        items.push({ type: "gap", page: Math.max(2, winStart - 1) });
      }
      for (let p = winStart; p <= winEnd; p++) {
        addPage(p);
      }
      if (winEnd < total) {
        if (winEnd + 1 < total) {
          items.push({ type: "gap", page: winEnd + 1 });
        }
        addPage(total);
      }
      if (hasMore) {
        items.push({ type: "more", page: total + 1 });
      }
      return items;
    }

    function renderPostsPagination() {
      const bar = document.getElementById("posts-pagination-controls");
      const numbersEl = document.getElementById("posts-page-numbers");
      const perPageSelect = document.getElementById("posts-per-page");
      const knownPages = Math.max(currentPage, Number(payload.known_pages || 1));
      const hasMore = Boolean(payload.has_more_pages);

      if (bar) bar.hidden = posts.length === 0 && knownPages <= 1 && !hasMore;
      if (perPageSelect && String(perPageSelect.value) !== String(currentLimit)) {
        perPageSelect.value = String(currentLimit);
      }

      if (!numbersEl) return;
      const items = buildPageItems(currentPage, knownPages, hasMore);
      numbersEl.innerHTML = items.map((it) => {
        if (it.type === "page") {
          const activeClass = it.page === currentPage ? " is-active" : "";
          const disabledAttr = isLoadingPage && it.page !== currentPage ? " disabled" : "";
          return `<button type="button" class="posts-page-btn${activeClass}" data-posts-page="${it.page}"${disabledAttr}>${it.page}</button>`;
        }
        const disabledAttr = isLoadingPage ? " disabled" : "";
        return `<button type="button" class="posts-page-btn" data-posts-page="${it.page}" title="Halaman ${it.page}"${disabledAttr}>...</button>`;
      }).join("");
    }

    async function loadPostsPage(targetPage, options = {}) {
      if (isLoadingPage) return;
      isLoadingPage = true;
      renderPostsPagination();

      const apiUrl = window.__TEBAR_POSTS_API__ || "/api/posts";
      const params = new URLSearchParams({
        page: String(Math.max(1, targetPage)),
        limit: String(currentLimit),
      });
      if (postsState.platforms.length > 0) params.set("platforms", postsState.platforms.join(","));
      if (postsState.accounts.length > 0) params.set("accounts", postsState.accounts.join(","));
      if (postsState.statuses.length > 0) params.set("statuses", postsState.statuses.join(","));
      if (postsState.schedules.length > 0) params.set("schedules", postsState.schedules.join(","));
      if (postsState.search.trim() !== "") params.set("q", postsState.search.trim());
      if (options.refresh) params.set("refresh", "1");

      try {
        const res = await fetch(`${apiUrl}?${params.toString()}`, { headers: { Accept: "application/json" } });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        payload = await res.json();
        posts = Array.isArray(payload.posts) ? payload.posts : [];
        if (payload.filter_counts) globalFilterCounts = payload.filter_counts;
        currentPage = Number(payload.page || targetPage || 1);

        updatePostsCounts();
        renderPostsTable();
        const updatedEl = document.getElementById("posts-updated-label");
        if (updatedEl && payload.fetched_at) updatedEl.textContent = `Diperbarui ${payload.fetched_at}`;
        if (payload.error) showToast(`Gagal memuat API (${payload.error.code}): ${payload.error.message}`);
        else if (payload.source === "unconfigured") showToast("TEBAR_API_KEY belum diisi. Silakan klik Set API Key.");
        else if (options.announce) showToast(`Berhasil memuat ${posts.length} post dari Tebar API`);

        const tableWrap = document.getElementById("posts-table");
        tableWrap?.scrollIntoView({ behavior: "smooth", block: "nearest" });
      } catch (err) {
        showToast(`Gagal menghubungi server Laravel: ${err.message}`);
      } finally {
        isLoadingPage = false;
        renderPostsPagination();
      }
    }

    document.getElementById("posts-page-numbers")?.addEventListener("click", (e) => {
      const btn = e.target.closest("[data-posts-page]");
      if (!btn) return;
      const target = Number(btn.getAttribute("data-posts-page") || 1);
      if (target >= 1 && target !== currentPage) {
        loadPostsPage(target, {});
      }
    });

    document.getElementById("posts-per-page")?.addEventListener("change", (e) => {
      const raw = String(e.target.value || "50");
      if (raw === "all") {
        currentLimit = "all";
        showToast("Memuat semua post...");
      } else {
        const val = Number(raw);
        currentLimit = [25, 50, 100].includes(val) ? val : 50;
      }
      loadPostsPage(1, {});
    });

    renderPostsPagination();

    window.__TEBAR_RELOAD_POSTS_PAGE__ = async (opts = {}) => {
      if (opts.resetCounts) globalFilterCounts = null;
      await loadPostsPage(currentPage, { refresh: true, announce: false });
    };

    const reload = async () => {
      showToast("Memuat ulang daftar post dari /v1/posts...");
      await loadPostsPage(currentPage, { refresh: true, announce: true });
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

        try {
          let url = "";
          let method = "POST";
          let body = {};

          if (mode === "edit") {
            const targetPostId = sourcePost.post_id || postId;
            url = `${window.__TEBAR_POST_UPDATE_BASE__}/${encodeURIComponent(targetPostId)}`;
            method = "PATCH";
            body = {
              content,
              scheduled_at: scheduledAt || null,
              account_id: sourcePost.account_id || null
            };
          } else {
            url = window.__TEBAR_POST_DUPLICATE_URL__;
            method = "POST";
            body = {
              source_post_id: sourcePost.post_id || null,
              account_id: sourcePost.account_id || null,
              publish_via: sourcePost.publish_via || null,
              target_options: sourcePost.target_options || null,
              content,
              account_ids: sourcePost.account_ids || [],
              media_asset_ids: sourcePost.media_asset_ids || [],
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
            showToast(`Gagal memproses post: ${msg}`);
            return;
          }

          closeModal();
          if (data.payload) {
            payload = data.payload;
            posts = Array.isArray(payload.posts) ? payload.posts : [];
            updatePostsCounts();
            renderPostsTable();
          }
          showToast(mode === "edit" ? "Post berhasil diperbarui" : "Post berhasil diduplikasi");
        } catch (err) {
          showToast(`Gagal mengirim request: ${err.message}`);
        }
      });
    }

    updatePostsCounts();
    renderPostsTable();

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

  let galleryPickerController = null;

  function initGalleryPickerModal() {
    const modal = document.getElementById("gallery-picker-modal");
    if (!modal) return null;

    const titleEl = document.getElementById("gallery-picker-title");
    const subtitleEl = document.getElementById("gallery-picker-subtitle");
    const closeBtn = document.getElementById("btn-close-gallery-picker");
    const cancelBtn = document.getElementById("btn-cancel-gallery-picker");
    const confirmBtn = document.getElementById("btn-confirm-gallery-picker");
    const searchEl = document.getElementById("gallery-picker-search");
    const sourceEl = document.getElementById("gallery-picker-source");
    const usageTabs = document.getElementById("gallery-picker-usage-tabs");
    const bulkBar = document.getElementById("gallery-picker-bulk-actions");
    const hintEl = document.getElementById("gallery-picker-hint");
    const selectVisibleBtn = document.getElementById("btn-gp-select-visible");
    const clearSelBtn = document.getElementById("btn-gp-clear-selection");
    const gridEl = document.getElementById("gallery-picker-grid");
    const statusEl = document.getElementById("gallery-picker-selection-status");
    const countAllEl = document.getElementById("gp-count-all");
    const countUnusedEl = document.getElementById("gp-count-unused");
    const countUsedEl = document.getElementById("gp-count-used");

    const state = {
      mode: "single",
      usage: "all",
      inUseIds: [],
      emptySlots: 0,
      limitToEmptySlots: false,
      items: [],
      selectedIds: new Set(),
      selectedMap: new Map(),
      onConfirm: null,
      searchTimer: null
    };

    const closeModal = () => modal.classList.remove("open");

    function updateSelectionUi() {
      const count = state.selectedIds.size;
      if (confirmBtn) {
        confirmBtn.disabled = count === 0;
        confirmBtn.textContent = count > 0 ? `Terapkan Gambar (${count})` : "Terapkan Gambar";
      }
      if (selectVisibleBtn && state.mode === "multiple") {
        if (state.limitToEmptySlots) {
          if (state.emptySlots <= 0) {
            selectVisibleBtn.textContent = "Semua Item Terisi";
            selectVisibleBtn.disabled = true;
          } else {
            const avail = state.items.length;
            const targetPick = avail > 0 ? Math.min(state.emptySlots, avail) : state.emptySlots;
            selectVisibleBtn.textContent = avail > state.emptySlots
              ? `Pilih ${targetPick} Gambar Tampil`
              : `Pilih Semua Tampil (${targetPick})`;
            selectVisibleBtn.disabled = count >= state.emptySlots || avail === 0;
          }
        } else {
          selectVisibleBtn.textContent = "Pilih Semua Tampil";
          selectVisibleBtn.disabled = state.items.length === 0;
        }
      }
      if (statusEl) {
        if (count === 0) {
          statusEl.textContent = state.mode === "multiple" && state.emptySlots > 0
            ? `Belum ada gambar dipilih · Item kosong saat ini: ${state.emptySlots}`
            : "Belum ada gambar dipilih";
        } else if (state.mode === "multiple" && state.emptySlots > 0) {
          statusEl.textContent = `Terpilih: ${count} / ${state.emptySlots} gambar (sesuai item kosong)`;
        } else {
          statusEl.textContent = `Terpilih: ${count} gambar`;
        }
      }
    }

    function renderGrid() {
      if (!gridEl) return;
      if (state.items.length === 0) {
        gridEl.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:34px 16px;font-size:12.5px;color:var(--muted-text);">Tidak ada gambar di galeri yang cocok dengan filter ini.</div>`;
        updateSelectionUi();
        return;
      }

      gridEl.innerHTML = state.items.map((item) => {
        const isSelected = state.selectedIds.has(item.id);
        let badgeHtml = `<span class="gallery-picker-badge">Belum Digunakan</span>`;
        if (item.in_current_batch && item.usage_count === 0) {
          badgeHtml = `<span class="gallery-picker-badge is-batch">Dipakai di Antrean</span>`;
        } else if (item.is_used) {
          badgeHtml = `<span class="gallery-picker-badge is-used">Sudah Digunakan (${Math.max(1, item.usage_count)}&times;)</span>`;
        }

        const isVideo = Boolean(item.is_video || item.media_kind === "video");
        const dims = item.width && item.height
          ? `${item.width}&times;${item.height}`
          : (item.size_formatted || `${Math.max(1, Math.round((item.file_size || 0) / 1024))} KB`);
        const subText = item.usage_summary || `${item.source_label || "Galeri"} · ${dims}`;
        const thumbMediaHtml = isVideo
          ? `<video src="${escapeHtml(item.preview_url)}#t=0.3" preload="metadata" muted playsinline style="width:100%;height:100%;object-fit:cover;display:block;background:#0f172a;"></video>`
          : `<img src="${escapeHtml(item.preview_url)}" alt="${escapeHtml(item.display_name)}" loading="lazy" />`;

        return `
          <div class="gallery-picker-card ${isSelected ? "is-selected" : ""}" data-gp-id="${item.id}" role="button" tabindex="0">
            <div class="gallery-picker-thumb">
              ${thumbMediaHtml}
              <span class="gallery-picker-check">${isSelected ? "&#10003;" : ""}</span>
              ${badgeHtml}
            </div>
            <div class="gallery-picker-meta">
              <div class="gallery-picker-name font-mono" title="${escapeHtml(item.display_name)}">${escapeHtml(item.display_name)}</div>
              <div class="gallery-picker-sub" title="${escapeHtml(subText)}">${escapeHtml(subText)}</div>
            </div>
          </div>
        `;
      }).join("");

      gridEl.querySelectorAll("[data-gp-id]").forEach((card) => {
        const toggle = () => {
          const id = Number(card.getAttribute("data-gp-id"));
          const found = state.items.find((x) => x.id === id);
          if (!found) return;
          if (state.mode === "single") {
            state.selectedIds.clear();
            state.selectedMap.clear();
            state.selectedIds.add(id);
            state.selectedMap.set(id, found);
          } else if (state.selectedIds.has(id)) {
            state.selectedIds.delete(id);
            state.selectedMap.delete(id);
          } else {
            if (state.limitToEmptySlots && state.emptySlots > 0 && state.selectedIds.size >= state.emptySlots) {
              showToast(`Maksimal ${state.emptySlots} gambar sesuai jumlah post yang belum memiliki gambar.`);
              return;
            }
            state.selectedIds.add(id);
            state.selectedMap.set(id, found);
          }
          renderGrid();
        };
        card.addEventListener("click", toggle);
        card.addEventListener("keydown", (e) => {
          if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            toggle();
          }
        });
      });

      updateSelectionUi();
    }

    async function loadItems() {
      if (!gridEl) return;
      gridEl.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:34px 16px;font-size:12.5px;color:var(--muted-text);">Memuat gambar dari galeri...</div>`;
      const params = new URLSearchParams();
      params.set("usage", state.usage);
      if (sourceEl && sourceEl.value && sourceEl.value !== "all") params.set("source", sourceEl.value);
      if (searchEl && searchEl.value.trim() !== "") params.set("q", searchEl.value.trim());
      if (state.inUseIds.length > 0) params.set("in_use_ids", state.inUseIds.join(","));

      try {
        const res = await fetch(`${window.__TEBAR_GALLERY_API_URL__ || "/api/gallery"}?${params.toString()}`, {
          headers: { Accept: "application/json" }
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          gridEl.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:30px 16px;font-size:12.5px;color:#b91c1c;">Gagal memuat galeri.</div>`;
          return;
        }
        state.items = Array.isArray(data.items) ? data.items : [];
        if (countAllEl) countAllEl.textContent = String(data.stats?.total ?? 0);
        if (countUnusedEl) countUnusedEl.textContent = String(data.stats?.unused ?? 0);
        if (countUsedEl) countUsedEl.textContent = String(data.stats?.used ?? 0);
        renderGrid();
      } catch (err) {
        gridEl.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:30px 16px;font-size:12.5px;color:#b91c1c;">Error memuat galeri: ${escapeHtml(err.message)}</div>`;
      }
    }

    usageTabs?.querySelectorAll("[data-gp-usage]").forEach((tab) => {
      tab.addEventListener("click", () => {
        state.usage = tab.getAttribute("data-gp-usage") || "all";
        usageTabs.querySelectorAll("[data-gp-usage]").forEach((t) => {
          t.classList.toggle("is-active", t === tab);
        });
        loadItems();
      });
    });

    sourceEl?.addEventListener("change", loadItems);
    searchEl?.addEventListener("input", () => {
      clearTimeout(state.searchTimer);
      state.searchTimer = setTimeout(loadItems, 220);
    });

    selectVisibleBtn?.addEventListener("click", () => {
      if (state.limitToEmptySlots) {
        if (state.emptySlots <= 0) {
          showToast("Semua item pada antrean sudah memiliki gambar.");
          return;
        }
        if (state.selectedIds.size >= state.emptySlots) {
          showToast(`Sudah terpilih ${state.emptySlots} gambar sesuai jumlah item kosong.`);
          return;
        }
        for (const it of state.items) {
          if (state.selectedIds.size >= state.emptySlots) break;
          if (!state.selectedIds.has(it.id)) {
            state.selectedIds.add(it.id);
            state.selectedMap.set(it.id, it);
          }
        }
        renderGrid();
        return;
      }

      state.items.forEach((it) => {
        state.selectedIds.add(it.id);
        state.selectedMap.set(it.id, it);
      });
      renderGrid();
    });

    clearSelBtn?.addEventListener("click", () => {
      state.selectedIds.clear();
      state.selectedMap.clear();
      renderGrid();
    });

    closeBtn?.addEventListener("click", closeModal);
    cancelBtn?.addEventListener("click", closeModal);
    modal.addEventListener("click", (e) => {
      if (e.target === modal) closeModal();
    });

    confirmBtn?.addEventListener("click", async () => {
      const chosen = Array.from(state.selectedMap.values());
      if (chosen.length === 0 || typeof state.onConfirm !== "function") return;
      closeModal();
      await state.onConfirm(chosen);
    });

    return {
      open(opts = {}) {
        state.mode = opts.mode === "multiple" ? "multiple" : "single";
        state.usage = opts.defaultUsage || "all";
        state.inUseIds = Array.isArray(opts.inUseIds) ? opts.inUseIds : [];
        state.emptySlots = Number(opts.emptySlots || 0);
        state.limitToEmptySlots = Boolean(opts.limitToEmptySlots);
        state.selectedIds.clear();
        state.selectedMap.clear();
        state.onConfirm = opts.onConfirm || null;

        if (titleEl) titleEl.textContent = opts.title || "Pilih Gambar dari Galeri";
        if (subtitleEl) {
          subtitleEl.textContent = opts.subtitle || (state.mode === "multiple"
            ? "Mode Bulk — pilih beberapa gambar untuk diisi ke item kosong"
            : "Mode Satuan — pilih 1 gambar dari galeri");
        }
        if (bulkBar) bulkBar.hidden = state.mode !== "multiple";
        if (hintEl && state.emptySlots > 0) {
          hintEl.textContent = `Klik kartu untuk memilih gambar (${state.emptySlots} item kosong siap diisi).`;
        } else if (hintEl) {
          hintEl.textContent = "Klik kartu untuk memilih banyak gambar.";
        }
        if (searchEl) searchEl.value = "";
        if (sourceEl) sourceEl.value = "all";
        usageTabs?.querySelectorAll("[data-gp-usage]").forEach((t) => {
          t.classList.toggle("is-active", t.getAttribute("data-gp-usage") === state.usage);
        });

        updateSelectionUi();
        modal.classList.add("open");
        loadItems();
      }
    };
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
        const completedBulkIds = items
          .filter((d) => d.kind === "bulk" && d.batch_summary?.is_completed)
          .map((d) => d.id);
        const cleanupHeaderHtml = completedBulkIds.length > 0
          ? `<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 12px;border-radius:9px;background:#ecfdf5;border:1px solid #a7f3d0;margin-bottom:2px;">
               <span style="font-size:12px;font-weight:600;color:#047857;">Ada ${completedBulkIds.length} draft yang sudah 100% terjadwal.</span>
               <button type="button" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;color:#047857;border-color:#6ee7b7;" id="btn-cleanup-completed-drafts">Bersihkan yang Selesai</button>
             </div>`
          : "";

        listEl.innerHTML = cleanupHeaderHtml + items.map((d) => {
          const badge = d.kind === "bulk" ? `Bulk · ${d.items_count} konten` : "Post Satuan";
          const bs = d.batch_summary;
          let progressPillHtml = "";
          if (bs && bs.total > 0) {
            if (bs.is_completed) {
              progressPillHtml = `<span class="badge-status connected" style="font-size:10.5px;padding:2px 8px;"><span class="dot"></span><span>Selesai (${bs.published}/${bs.total} Terjadwal)</span></span>`;
            } else if (bs.published > 0 || bs.error > 0 || bs.partial > 0) {
              const errSum = (bs.error || 0) + (bs.partial || 0);
              const parts = [`${bs.published}/${bs.total} Terjadwal`];
              if (errSum > 0) parts.push(`${errSum} Error`);
              progressPillHtml = `<span class="badge-status warning" style="font-size:10.5px;padding:2px 8px;"><span class="dot"></span><span>${escapeHtml(parts.join(" · "))}</span></span>`;
            }
          }
          const reuseBtnHtml = bs && bs.is_completed && typeof cfg.onReuseSetup === "function"
            ? `<button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:11.5px;" data-reuse-draft="${d.id}" title="Muat pengaturan & kata kunci sebagai batch baru tanpa antrean lama">Batch Baru</button>`
            : "";

          return `
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;background:#fff;">
              <div style="min-width:0;flex:1;">
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:3px;">
                  <span class="badge-type" style="font-size:10.5px;padding:1px 7px;">${escapeHtml(badge)}</span>
                  ${progressPillHtml}
                  <span style="font-size:11px;color:var(--muted-text);">${escapeHtml(d.updated_at_formatted || "")}</span>
                </div>
                <div style="font-size:13px;font-weight:600;color:var(--foreground);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(d.title)}</div>
              </div>
              <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                ${reuseBtnHtml}
                <button type="button" class="btn-primary" style="height:30px;padding:0 11px;font-size:12px;" data-load-draft="${d.id}" data-resume-url="${escapeHtml(d.resume_url || "")}">${cfg.onSelectDraft ? "Muat" : "Lanjutkan"}</button>
                <button type="button" class="btn-secondary" style="height:30px;padding:0 10px;font-size:12px;color:#b91c1c;" data-delete-draft="${d.id}">Hapus</button>
              </div>
            </div>`;
        }).join("");

        listEl.querySelector("#btn-cleanup-completed-drafts")?.addEventListener("click", async (e) => {
          const btn = e.currentTarget;
          btn.disabled = true;
          try {
            for (const cid of completedBulkIds) {
              await fetch(`${draftsBase}/${encodeURIComponent(cid)}`, {
                method: "DELETE",
                headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
              });
              if (typeof cfg.onDeletedDraft === "function") cfg.onDeletedDraft(cid);
            }
            showToast(`${completedBulkIds.length} draft selesai berhasil dibersihkan.`);
            await renderList();
          } catch (err) {
            showToast(`Gagal membersihkan draft: ${err.message}`);
            btn.disabled = false;
          }
        });

        listEl.querySelectorAll("[data-reuse-draft]").forEach((btn) => {
          btn.addEventListener("click", async () => {
            const id = btn.getAttribute("data-reuse-draft");
            btn.disabled = true;
            try {
              const res = await fetch(`${draftsBase}/${encodeURIComponent(id)}`, { headers: { Accept: "application/json" } });
              const data = await res.json();
              if (!res.ok || !data.ok || !data.draft) throw new Error(data?.message || "Gagal memuat draft.");
              cfg.onReuseSetup(data.draft);
              closeModal();
            } catch (err) {
              showToast(`Gagal memuat setup: ${err.message}`);
            } finally {
              btn.disabled = false;
            }
          });
        });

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
            btn.disabled = true;
            try {
              const res = await fetch(`${draftsBase}/${encodeURIComponent(id)}`, {
                method: "DELETE",
                headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
              });
              if (!res.ok) throw new Error(`HTTP ${res.status}`);
              if (typeof cfg.onDeletedDraft === "function") cfg.onDeletedDraft(Number(id));
              showToast("Draft lokal dihapus.");
              await renderList();
            } catch (err) {
              showToast(`Gagal menghapus draft: ${err.message}`);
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
    const recurringWrap = document.getElementById("composer-recurring-wrap");
    const recStartInput = document.getElementById("composer-recurring-start");
    const recIntervalVal = document.getElementById("composer-recurring-interval-value");
    const recIntervalUnit = document.getElementById("composer-recurring-interval-unit");
    const recLimitType = document.getElementById("composer-recurring-limit-type");
    const recEndWrap = document.getElementById("composer-recurring-end-wrap");
    const recEndInput = document.getElementById("composer-recurring-end");
    const recMaxWrap = document.getElementById("composer-recurring-max-wrap");
    const recMaxInput = document.getElementById("composer-recurring-max");
    const recSummaryEl = document.getElementById("composer-recurring-summary");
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

    function resolveInstagramDefaultVia(acc) {
      if (!acc || acc.platform !== "instagram") return "tebar";
      if (!acc.has_tebar_connection && acc.has_aiograpi_connection) return "aiograpi";
      if (acc.has_tebar_connection && acc.has_aiograpi_connection && acc.raw_status && acc.raw_status !== "active" && acc.aiograpi_status === "active") {
        return "aiograpi";
      }
      return "tebar";
    }

    function isAiograpiRoute(acc, cfg) {
      if (!acc || acc.platform !== "instagram") return false;
      if (!acc.has_tebar_connection && acc.has_aiograpi_connection) return true;
      return (cfg?.options?.publish_via || resolveInstagramDefaultVia(acc)) === "aiograpi";
    }

    function ensureTargetConfig(acc) {
      if (!targetConfigs[acc.id]) {
        const opts = {};
        if (acc.platform === "instagram") {
          opts.publish_via = resolveInstagramDefaultVia(acc);
          opts.format = "feed";
          opts.video_as = "clip";
          opts.share_to_feed = true;
          opts.reel_cover_mode = "auto";
          opts.cover_media_id = "";
          opts.cover_media_asset_id = null;
          opts.cover_name = "";
          opts.cover_preview_url = "";
          opts.thumb_offset_ms = "";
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

      if (acc.platform === "instagram") {
        if (isAiograpiRoute(acc, cfg)) {
          if (!acc.has_aiograpi_connection) {
            issues.push("Koneksi Aiograpi tidak tersedia.");
          } else if (acc.aiograpi_status && acc.aiograpi_status !== "active") {
            issues.push("Sesi Aiograpi nonaktif / terkarantina. Periksa di halaman Akun.");
          }
          if (stats.urls.length > 0 && uploadedMedia.length === 0) {
            issues.push("Jalur Aiograpi wajib upload file langsung atau pilih dari Galeri (bukan URL eksternal).");
          }
          if (cfg.options.format === "story") {
            if (stats.total !== 1) issues.push("Instagram Story via Aiograpi wajib tepat 1 media.");
          } else if (stats.total < 1) {
            issues.push("Instagram via Aiograpi butuh minimal 1 foto atau video (maks 10 untuk Carousel).");
          }
        } else if (cfg.options.format === "story") {
          if (stats.total !== 1) issues.push("Instagram Story wajib tepat 1 media.");
          if (text.length > 0) issues.push("Instagram Story tidak menggunakan caption (nyalakan Konten sendiri & kosongkan).");
        } else if (stats.total < 1) {
          issues.push("Instagram butuh minimal 1 foto atau video.");
        } else if (stats.videoCount === 1 && stats.imageCount === 0) {
          if (cfg.options.reel_cover_mode === "custom" && !(cfg.options.cover_media_id || "").trim()) {
            issues.push("Pilih gambar cover Reels atau ubah mode cover ke Otomatis.");
          } else if (cfg.options.reel_cover_mode === "offset" && cfg.options.thumb_offset_ms !== "" && (!Number.isFinite(Number(cfg.options.thumb_offset_ms)) || Number(cfg.options.thumb_offset_ms) < 0)) {
            issues.push("Offset frame cover Reels harus berupa angka milidetik >= 0.");
          }
        }
      } else if (rule.requiresMedia && stats.total < 1) {
        issues.push(`${acc.platform_label} butuh minimal 1 media.`);
      }

      if (acc.platform === "whatsapp" && text.length === 0 && stats.total === 0) {
        issues.push(`${acc.platform_label} butuh teks/caption atau minimal 1 foto/video.`);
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

    function formatMmSsTenth(totalSeconds) {
      const sec = Math.max(0, Number(totalSeconds) || 0);
      const mins = Math.floor(sec / 60);
      const rem = sec - mins * 60;
      const whole = Math.floor(rem);
      const tenth = Math.min(9, Math.floor((rem - whole) * 10 + 1e-6));
      return `${mins}:${String(whole).padStart(2, "0")}.${tenth}`;
    }

    function getCoverPillLabel(o) {
      const hasCustom = o.reel_cover_mode === "custom" && Boolean((o.cover_media_id || "").trim() || o.cover_media_asset_id);
      if (hasCustom) return "Cover: Gambar";
      const hasOffset = o.reel_cover_mode === "offset" && o.thumb_offset_ms !== "" && o.thumb_offset_ms !== undefined && o.thumb_offset_ms !== null && Number.isFinite(Number(o.thumb_offset_ms));
      if (hasOffset) return `Cover: ${formatMmSsTenth(Math.max(0, Number(o.thumb_offset_ms)) / 1000)}`;
      return "Cover";
    }

    function getPlatformPills(acc, cfg) {
      const p = acc.platform;
      const o = cfg.options;

      if (p === "instagram") {
        const viaAiograpi = isAiograpiRoute(acc, cfg);
        const mediaStats = getMediaStats();
        const mediaTotal = mediaStats.total;
        const isSingleVideo = mediaStats.videoCount === 1 && mediaStats.imageCount === 0;
        const collabCount = (o.collaborators_text || "").split(",").map((s) => s.trim()).filter(Boolean).length;
        const hasCustomCover = o.reel_cover_mode === "custom" && Boolean((o.cover_media_id || "").trim() || o.cover_media_asset_id);
        const hasOffsetCover = o.reel_cover_mode === "offset" && o.thumb_offset_ms !== "" && o.thumb_offset_ms !== undefined && o.thumb_offset_ms !== null;
        const hasReelCover = o.format !== "story" && isSingleVideo && (hasCustomCover || hasOffsetCover);
        const formatLabel = o.format === "story"
          ? "Story"
          : (o.ig_media_mode === "post" || (isSingleVideo && o.video_as === "video")
            ? "Post"
            : (isSingleVideo || o.ig_media_mode === "reel" ? "Reel" : (mediaTotal >= 2 ? `Carousel (${mediaTotal})` : "Post")));
        const formatIcon = formatLabel === "Reel"
          ? '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"/><line x1="7" y1="2" x2="7" y2="22"/><line x1="17" y1="2" x2="17" y2="22"/><line x1="2" y1="12" x2="22" y2="12"/><line x1="2" y1="7" x2="7" y2="7"/><line x1="2" y1="17" x2="7" y2="17"/><line x1="17" y1="17" x2="22" y2="17"/><line x1="17" y1="7" x2="22" y2="7"/></svg>'
          : "";
        const pills = [
          {
            key: "ig_channel",
            label: viaAiograpi ? "Jalur: Aiograpi" : "Jalur: Tebar API",
            active: viaAiograpi || Boolean(acc.has_tebar_connection && acc.has_aiograpi_connection),
            caret: true
          },
          {
            key: "ig_format",
            iconHtml: formatIcon,
            label: formatLabel,
            active: o.format === "story" || formatLabel === "Reel" || mediaTotal >= 2 || Boolean(o.trial) || o.share_to_feed === false || (viaAiograpi && o.video_as === "video"),
            caret: true
          }
        ];
        if (o.format !== "story" && isSingleVideo) {
          pills.push({
            key: "ig_cover",
            iconHtml: '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
            label: getCoverPillLabel(o),
            active: hasReelCover,
            caret: true
          });
        }
        if (o.format !== "story") {
          if (!viaAiograpi) {
            pills.push({
              key: "ig_collab",
              label: collabCount > 0 ? `Collab (${collabCount})` : "Collab",
              active: collabCount > 0,
              caret: true
            });
          }
          pills.push({
            key: "first_comment",
            label: "Komentar pertama",
            active: Boolean((o.first_comment || "").trim()),
            caret: true
          });
        }
        if (!viaAiograpi) {
          pills.push({
            key: "ig_ai",
            label: "Label AI",
            active: Boolean(o.is_ai_generated),
            caret: true
          });
        }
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

      if (openPillKey === "ig_channel") {
        const hasDual = Boolean(acc.has_tebar_connection && acc.has_aiograpi_connection);
        const viaAiograpi = isAiograpiRoute(acc, cfg);
        title = "Jalur Posting Instagram";
        if (hasDual) {
          bodyHtml = `
            <div class="field-group">
              <label>Pilih Jalur Pengiriman (2 Koneksi Aktif)</label>
              <select class="field-control" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="publish_via">
                <option value="tebar" ${!viaAiograpi ? "selected" : ""}>Tebar API (Resmi &middot; Jadwal &amp; Carousel)</option>
                <option value="aiograpi" ${viaAiograpi ? "selected" : ""}>Aiograpi (Langsung &middot; Foto/Carousel/Reels/Story)</option>
              </select>
            </div>
            <div style="font-size:11.5px;color:var(--muted-text);line-height:1.45;">
              ${viaAiograpi
                ? `Aiograpi mengirim langsung memakai sesi <code>${escapeHtml(acc.aiograpi_session_name || "-")}</code> (1–10 media Carousel/Feed/Reels/Story · ${acc.aiograpi_has_proxy ? "Proxy terpasang" : "Belum pakai proxy"}).`
                : "Tebar API mendukung multi-foto carousel, jadwal terbit, dan riwayat di daftar Posts."}
            </div>`;
        } else if (acc.has_aiograpi_connection) {
          bodyHtml = `
            <div style="font-size:12px;color:var(--body);line-height:1.5;">
              Akun ini terhubung via <strong>Aiograpi</strong> (<code>${escapeHtml(acc.aiograpi_session_name || "-")}</code>). Mendukung upload langsung Foto Feed, Carousel / Album (2–10 foto/video), Reels, Video Feed, atau Story tanpa memerlukan API Key Tebar.<br/>
              <a href="/akun/" style="color:var(--primary);font-weight:600;">Tautkan ke Tebar API di halaman Akun</a> bila butuh 2 koneksi &amp; penjadwalan.
            </div>`;
        } else {
          bodyHtml = `
            <div style="font-size:12px;color:var(--body);line-height:1.5;">
              Akun ini terhubung melalui <strong>Tebar API</strong>. <a href="/akun/" style="color:var(--primary);font-weight:600;">Hubungkan Aiograpi (Koneksi 2)</a> di halaman Akun bila ingin opsi upload langsung via Aiograpi.
            </div>`;
        }
      } else if (openPillKey === "ig_format") {
        const viaAiograpi = isAiograpiRoute(acc, cfg);
        const stats = getMediaStats();
        const isSingleVideo = stats.videoCount === 1 && stats.imageCount === 0;
        const selectedMode = o.format === "story"
          ? "story"
          : (o.ig_media_mode === "reel"
            ? "reel"
            : (o.ig_media_mode === "post"
              ? "post"
              : (isSingleVideo && o.video_as !== "video" ? "reel" : "post")));
        const checkSvg = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';

        title = viaAiograpi ? "Format Instagram (Aiograpi)" : "Format Instagram";
        bodyHtml = `
          <div class="ig-format-list" role="radiogroup" aria-label="Format Instagram">
            <button type="button" class="ig-format-option ${selectedMode === "post" ? "is-selected" : ""}" data-ig-mode-pick="post">
              <div>
                <div class="ig-format-option-title">Post</div>
                <div class="ig-format-option-desc">${viaAiograpi ? "Foto, video feed, atau carousel hingga 10 item" : "Foto atau carousel hingga 20 item, tampil di feed"}</div>
              </div>
              ${selectedMode === "post" ? checkSvg : ""}
            </button>
            <button type="button" class="ig-format-option ${selectedMode === "reel" ? "is-selected" : ""}" data-ig-mode-pick="reel">
              <div>
                <div class="ig-format-option-title">Reel</div>
                <div class="ig-format-option-desc">1 video, 3 detik sampai 15 menit</div>
              </div>
              ${selectedMode === "reel" ? checkSvg : ""}
            </button>
            <button type="button" class="ig-format-option ${selectedMode === "story" ? "is-selected" : ""}" data-ig-mode-pick="story">
              <div>
                <div class="ig-format-option-title">Story</div>
                <div class="ig-format-option-desc">1 foto atau video 3&ndash;60 detik, tampil 24 jam, tanpa caption</div>
              </div>
              ${selectedMode === "story" ? checkSvg : ""}
            </button>
          </div>
          ${selectedMode !== "story" && !viaAiograpi ? `
            <div class="ig-format-divider"></div>
            <label class="ig-format-switch-row">
              <div>
                <div class="ig-format-option-title">Tampil di feed</div>
                <div class="ig-format-option-desc">Kalau dimatikan, reel hanya muncul di tab Reels</div>
              </div>
              <span class="ig-switch-control">
                <input type="checkbox" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="share_to_feed" ${o.share_to_feed !== false ? "checked" : ""} />
                <span class="ig-switch-slider"></span>
              </span>
            </label>
            <label class="ig-format-switch-row">
              <div>
                <div class="ig-format-option-title">Trial Reel</div>
                <div class="ig-format-option-desc">Awalnya hanya ditampilkan ke non-pengikut. Instagram yang menentukan akun mana yang bisa.</div>
              </div>
              <span class="ig-switch-control">
                <input type="checkbox" id="chk-ig-trial-toggle" data-trial-acc="${escapeHtml(acc.id)}" ${o.trial ? "checked" : ""} />
                <span class="ig-switch-slider"></span>
              </span>
            </label>
          ` : ""}`;
      } else if (openPillKey === "ig_cover") {
        title = "Cover video";
        const stats = getMediaStats();
        const videoItem = stats.items.find((m) => m.kind === "video");
        const coverMode = o.reel_cover_mode === "custom" ? "custom" : "offset";
        const currentSec = o.thumb_offset_ms !== "" && o.thumb_offset_ms !== undefined && o.thumb_offset_ms !== null && Number.isFinite(Number(o.thumb_offset_ms))
          ? Math.max(0, Number(o.thumb_offset_ms) / 1000)
          : 0;
        const maxDurationGuess = Math.max(10, Math.ceil(currentSec + 5));

        bodyHtml = `
          <div class="segmented-track" role="tablist">
            <button type="button" class="segmented-btn ${coverMode === "offset" ? "active" : ""}" data-cover-tab="offset">Frame video</button>
            <button type="button" class="segmented-btn ${coverMode === "custom" ? "active" : ""}" data-cover-tab="custom">Gambar sendiri</button>
          </div>
          ${coverMode === "offset" ? `
            ${videoItem?.src ? `
              <div style="display:flex;flex-direction:column;gap:8px;align-items:center;">
                <video id="ig-cover-video-preview" class="ig-cover-video-frame" src="${escapeHtml(videoItem.src)}" muted playsinline preload="metadata" crossorigin="anonymous"></video>
                <input type="range" id="ig-cover-frame-slider" class="ig-cover-range" min="0" max="${maxDurationGuess}" step="0.1" value="${currentSec.toFixed(1)}" />
                <div class="ig-cover-meta-row" style="width:100%;">
                  <span id="ig-cover-time-readout">${formatMmSsTenth(currentSec)} / <span id="ig-cover-dur-readout">0:00.0</span></span>
                  <button type="button" class="filter-clear-link" id="btn-ig-first-frame" style="font-size:11.5px;">Pakai frame pertama</button>
                </div>
                <span id="ig-reel-cover-status" style="font-size:11px;color:var(--muted-text);width:100%;">Geser slider untuk memilih frame cover video.</span>
              </div>
            ` : `
              <div class="field-group">
                <label>Offset Frame Video (milidetik)</label>
                <input type="number" class="field-control font-mono" min="0" step="500" placeholder="Contoh: 7500 (7.5 detik)" value="${escapeHtml(o.thumb_offset_ms ?? "")}" data-opt-acc="${escapeHtml(acc.id)}" data-opt-key="thumb_offset_ms" />
                <span style="font-size:11px;color:var(--muted-text);">Pratinjau frame interaktif tersedia untuk video yang diunggah atau dipilih dari Galeri.</span>
              </div>
            `}
          ` : `
            ${(o.cover_media_id || o.cover_media_asset_id) ? `
            <div class="reel-cover-preview-row">
              ${o.cover_preview_url ? `<img src="${escapeHtml(o.cover_preview_url)}" alt="Cover Reels" class="reel-cover-preview-thumb" />` : ""}
              <div style="min-width:0;flex:1;">
                <div style="font-size:12px;font-weight:600;color:var(--foreground);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(o.cover_name || o.cover_media_id || "Cover Kustom")}</div>
                <div style="font-size:10.5px;color:#047857;">Siap dipakai sebagai cover video</div>
              </div>
              <button type="button" class="filter-clear-link" style="color:#b91c1c;font-size:11.5px;" id="btn-ig-clear-cover" data-cover-acc="${escapeHtml(acc.id)}">Hapus</button>
            </div>` : ""}
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
              <label class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;cursor:pointer;" id="lbl-ig-upload-cover">
                <span>Upload Gambar</span>
                <input type="file" id="ig-reel-cover-file" accept="image/jpeg,image/png,image/webp" data-cover-acc="${escapeHtml(acc.id)}" hidden />
              </label>
              <button type="button" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12px;" id="btn-ig-pick-cover-gallery" data-cover-acc="${escapeHtml(acc.id)}">Pilih dari Galeri</button>
            </div>
            <span id="ig-reel-cover-status" style="font-size:11px;color:var(--muted-text);">Rasio disarankan 9:16 (1080&times;1920 px, JPG/PNG). Tidak ikut terlampir sebagai carousel.</span>
          `}
        `;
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
          if (key === "format" || key === "publish_via" || key === "video_as" || key === "reel_cover_mode") {
            syncTextareaForActiveTab();
            renderOptionPopover();
          }
          if (key === "thumb_offset_ms") {
            const hintEl = document.getElementById("ig-reel-offset-hint");
            if (hintEl) {
              const sec = el.value !== "" && Number.isFinite(Number(el.value))
                ? `${(Math.max(0, Number(el.value)) / 1000).toFixed(1)} detik`
                : "0.0 detik (awal video)";
              hintEl.textContent = `Posisi frame: ${sec}`;
            }
          }
          renderTabsBar();
          renderToolbarPills();
          renderValidationAndNotices();
          renderLivePreviews();
        };
        el.addEventListener("input", handler);
        el.addEventListener("change", handler);
      });

      optionPopoverEl.querySelectorAll("[data-ig-mode-pick]").forEach((pickBtn) => {
        pickBtn.addEventListener("click", (e) => {
          e.stopPropagation();
          const mode = pickBtn.getAttribute("data-ig-mode-pick");
          o.ig_media_mode = mode;
          if (mode === "story") {
            o.format = "story";
          } else if (mode === "reel") {
            o.format = "feed";
            o.video_as = "clip";
          } else {
            o.format = "feed";
            o.video_as = "video";
          }
          syncTextareaForActiveTab();
          renderTabsBar();
          renderToolbarPills();
          renderOptionPopover();
          renderValidationAndNotices();
          renderLivePreviews();
        });
      });

      document.getElementById("chk-ig-trial-toggle")?.addEventListener("change", (e) => {
        const cb = e.currentTarget;
        const id = cb.getAttribute("data-trial-acc");
        if (!targetConfigs[id]) return;
        targetConfigs[id].options.trial = cb.checked ? "auto" : "";
        renderTabsBar();
        renderToolbarPills();
        renderValidationAndNotices();
        renderLivePreviews();
      });

      optionPopoverEl.querySelectorAll("[data-cover-tab]").forEach((tabBtn) => {
        tabBtn.addEventListener("click", (e) => {
          e.stopPropagation();
          const mode = tabBtn.getAttribute("data-cover-tab") === "custom" ? "custom" : "offset";
          o.reel_cover_mode = mode;
          renderToolbarPills();
          renderOptionPopover();
          renderValidationAndNotices();
          renderLivePreviews();
        });
      });

      const coverVid = document.getElementById("ig-cover-video-preview");
      const coverSlider = document.getElementById("ig-cover-frame-slider");
      const coverTimeEl = document.getElementById("ig-cover-time-readout");
      const firstFrameBtn = document.getElementById("btn-ig-first-frame");

      if (coverVid && coverSlider) {
        const updateScrubVisual = (sec, dur) => {
          const safeDur = Number.isFinite(dur) && dur > 0 ? dur : Math.max(10, sec);
          const safeSec = Math.min(safeDur, Math.max(0, sec));
          if (coverTimeEl) {
            coverTimeEl.textContent = `${formatMmSsTenth(safeSec)} / ${formatMmSsTenth(safeDur)}`;
          }
          const coverPillTextEl = toolbarPillsEl?.querySelector('[data-pill-key="ig_cover"] .js-pill-text');
          if (coverPillTextEl) {
            coverPillTextEl.textContent = `Cover: ${formatMmSsTenth(safeSec)}`;
          }
        };

        const seekTo = (sec) => {
          const dur = coverVid.duration;
          const target = Number.isFinite(dur) && dur > 0 ? Math.min(dur, Math.max(0, sec)) : Math.max(0, sec);
          try { coverVid.currentTime = target; } catch {}
          updateScrubVisual(target, dur);
        };

        coverVid.addEventListener("loadedmetadata", () => {
          const dur = Number(coverVid.duration || 0);
          if (dur > 0) {
            coverSlider.max = dur.toFixed(1);
            const initSec = o.thumb_offset_ms !== "" && o.thumb_offset_ms !== undefined && o.thumb_offset_ms !== null
              ? Math.min(dur, Math.max(0, Number(o.thumb_offset_ms) / 1000))
              : 0;
            coverSlider.value = initSec.toFixed(1);
            seekTo(initSec);
          }
        });

        coverSlider.addEventListener("input", () => {
          const sec = Math.max(0, Number(coverSlider.value || 0));
          o.reel_cover_mode = "offset";
          o.thumb_offset_ms = Math.round(sec * 1000);
          seekTo(sec);
        });

        coverSlider.addEventListener("change", async () => {
          const sec = Math.max(0, Number(coverSlider.value || 0));
          o.reel_cover_mode = "offset";
          o.thumb_offset_ms = Math.round(sec * 1000);
          renderToolbarPills();
          renderValidationAndNotices();
          renderLivePreviews();

          if (isAiograpiRoute(acc, cfg) && sec > 0 && coverVid.videoWidth > 0 && coverVid.videoHeight > 0) {
            const stEl = document.getElementById("ig-reel-cover-status");
            if (stEl) stEl.textContent = "Menangkap frame sebagai thumbnail Aiograpi...";
            try {
              const canvas = document.createElement("canvas");
              canvas.width = coverVid.videoWidth;
              canvas.height = coverVid.videoHeight;
              canvas.getContext("2d")?.drawImage(coverVid, 0, 0, canvas.width, canvas.height);
              const blob = await new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg", 0.9));
              if (blob) {
                const fd = new FormData();
                fd.append("file", blob, `frame-${Math.round(sec * 10)}ds.jpg`);
                fd.append("skip_tebar", "1");
                const res = await uploadMediaWithProgress(window.__TEBAR_MEDIA_UPLOAD_URL__, fd);
                if (res.ok && res.data?.ok) {
                  o.cover_media_asset_id = res.data.media_asset_id || null;
                  o.cover_preview_url = res.data.preview_url || "";
                  if (stEl) stEl.textContent = `Frame ${formatMmSsTenth(sec)} tersimpan untuk thumbnail.`;
                }
              }
            } catch {
              if (stEl) stEl.textContent = "Geser slider untuk memilih frame cover video.";
            }
          }
        });

        firstFrameBtn?.addEventListener("click", (e) => {
          e.stopPropagation();
          o.reel_cover_mode = "offset";
          o.thumb_offset_ms = 0;
          o.cover_media_asset_id = null;
          coverSlider.value = "0.0";
          seekTo(0);
          renderToolbarPills();
          renderValidationAndNotices();
          renderLivePreviews();
        });
      }

      document.getElementById("btn-ig-clear-cover")?.addEventListener("click", (e) => {
        e.stopPropagation();
        const id = e.currentTarget.getAttribute("data-cover-acc");
        if (!targetConfigs[id]) return;
        if (targetConfigs[id].options.cover_preview_url?.startsWith("blob:")) {
          URL.revokeObjectURL(targetConfigs[id].options.cover_preview_url);
        }
        targetConfigs[id].options.cover_media_id = "";
        targetConfigs[id].options.cover_media_asset_id = null;
        targetConfigs[id].options.cover_name = "";
        targetConfigs[id].options.cover_preview_url = "";
        renderOptionPopover();
        renderToolbarPills();
        renderValidationAndNotices();
        renderLivePreviews();
      });

      document.getElementById("ig-reel-cover-file")?.addEventListener("change", async (e) => {
        const inputEl = e.currentTarget;
        const id = inputEl.getAttribute("data-cover-acc");
        const file = inputEl.files?.[0];
        if (!file || !id || !targetConfigs[id]) return;
        if (!file.type.startsWith("image/")) {
          showError("Cover Reels harus berupa file gambar (JPG, PNG, WebP).");
          inputEl.value = "";
          return;
        }
        showError("");
        const stEl = document.getElementById("ig-reel-cover-status");
        if (stEl) stEl.textContent = `Mengunggah cover ${file.name}...`;
        const coverViaAiograpi = isAiograpiRoute(acc, targetConfigs[id]);
        const fd = new FormData();
        fd.append("file", file);
        fd.append("skip_tebar", coverViaAiograpi ? "1" : "0");
        try {
          const res = await uploadMediaWithProgress(window.__TEBAR_MEDIA_UPLOAD_URL__, fd, (pct) => {
            if (stEl) stEl.textContent = pct >= 100 ? `Menyimpan cover ${file.name}...` : `Mengunggah cover (${pct}%)...`;
          });
          const data = res.data;
          if (!res.ok || !data?.ok || !data?.media?.id) {
            showError(data?.error?.message || data?.message || `Gagal mengunggah cover ${file.name}.`);
          } else {
            const opts = targetConfigs[id].options;
            opts.reel_cover_mode = "custom";
            opts.cover_media_id = data.media.id;
            opts.cover_media_asset_id = data.media_asset_id || null;
            opts.cover_name = file.name;
            opts.cover_preview_url = data.preview_url || URL.createObjectURL(file);
            renderOptionPopover();
            renderToolbarPills();
            renderValidationAndNotices();
            renderLivePreviews();
          }
        } catch (err) {
          showError(`Gagal mengunggah cover Reels: ${err.message}`);
        } finally {
          inputEl.value = "";
        }
      });

      document.getElementById("btn-ig-pick-cover-gallery")?.addEventListener("click", (e) => {
        e.stopPropagation();
        const id = e.currentTarget.getAttribute("data-cover-acc");
        if (!galleryPickerController || !id || !targetConfigs[id]) return;
        galleryPickerController.open({
          mode: "single",
          defaultUsage: "all",
          title: "Pilih Gambar Cover Reels",
          subtitle: "Pilih 1 file gambar (JPG/PNG) untuk sampul Reels Instagram",
          onConfirm: async (chosenAssets) => {
            const picked = chosenAssets?.[0];
            if (!picked) return;
            if (picked.is_video) {
              showError("Cover Reels harus berupa gambar (JPG/PNG), bukan video.");
              return;
            }
            showError("");
            const stEl = document.getElementById("ig-reel-cover-status");
            if (stEl) stEl.textContent = `Menyiapkan cover ${picked.display_name}...`;
            try {
              const coverViaAiograpi = isAiograpiRoute(acc, targetConfigs[id]);
              const res = await fetch(window.__TEBAR_MEDIA_FROM_GALLERY_URL__ || "/api/media/upload-from-gallery", {
                method: "POST",
                headers: {
                  "Content-Type": "application/json",
                  Accept: "application/json",
                  "X-CSRF-TOKEN": csrfToken()
                },
                body: JSON.stringify({ media_asset_id: picked.id, skip_tebar: coverViaAiograpi })
              });
              const data = await res.json();
              if (!res.ok || !data.ok || !data.media?.id) {
                showError(data?.error?.message || data?.message || `Gagal memilih cover ${picked.display_name}.`);
              } else {
                const opts = targetConfigs[id].options;
                opts.reel_cover_mode = "custom";
                opts.cover_media_id = data.media.id;
                opts.cover_media_asset_id = data.media_asset_id || picked.id;
                opts.cover_name = data.name || picked.display_name;
                opts.cover_preview_url = data.preview_url || picked.preview_url;
                openPillKey = "ig_cover";
                renderToolbarPills();
                renderOptionPopover();
                renderValidationAndNotices();
                renderLivePreviews();
              }
            } catch (err) {
              showError(`Gagal memilih cover dari galeri: ${err.message}`);
            }
          }
        });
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
            ${pill.iconHtml || ""}
            <span class="js-pill-text">${escapeHtml(pill.label)}</span>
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
            const viaAiograpi = isAiograpiRoute(acc, cfg);
            const isStory = cfg.options.format === "story";
            const isSingleVideoReel = !isStory && stats.items.length === 1 && firstMedia?.kind === "video";
            const coverPoster = isSingleVideoReel && cfg.options.cover_preview_url && (cfg.options.reel_cover_mode === "custom" || viaAiograpi)
              ? cfg.options.cover_preview_url
              : "";
            const offsetSecPreview = isSingleVideoReel && cfg.options.reel_cover_mode === "offset" && Number(cfg.options.thumb_offset_ms || 0) > 0
              ? (Number(cfg.options.thumb_offset_ms) / 1000).toFixed(1)
              : "";
            const metaTags = [];
            if (isStory) metaTags.push("Format: Story");
            else if (stats.items.length >= 2) metaTags.push(`Carousel (${stats.items.length} media)`);
            else if (firstMedia?.kind === "video") {
              metaTags.push(viaAiograpi && cfg.options.video_as === "video" ? "Video Feed" : "Reels");
              if (cfg.options.reel_cover_mode === "custom" && (cfg.options.cover_media_id || cfg.options.cover_media_asset_id)) {
                metaTags.push(`Cover: ${cfg.options.cover_name || "Kustom"}`);
              } else if (cfg.options.reel_cover_mode === "offset" && cfg.options.thumb_offset_ms !== "" && cfg.options.thumb_offset_ms !== undefined) {
                metaTags.push(`Cover: ${formatMmSsTenth(Math.max(0, Number(cfg.options.thumb_offset_ms)) / 1000)}`);
              }
            }
            if (!viaAiograpi && cfg.options.collaborators_text) metaTags.push(`Collab: ${cfg.options.collaborators_text}`);
            if (cfg.options.first_comment) metaTags.push("Ada komentar pertama");
            if (!viaAiograpi && cfg.options.is_ai_generated) metaTags.push("Label AI");

            const igMediaBody = (() => {
              if (!firstMedia) return `<div class="preview-ig-placeholder">Instagram butuh foto atau video</div>`;
              if (firstMedia.kind === "video") {
                const badge = (coverPoster || offsetSecPreview) ? `<span class="preview-reel-cover-badge">${offsetSecPreview ? `Cover ${formatMmSsTenth(Number(offsetSecPreview))}` : "Cover Reels"}</span>` : "";
                const vidSrc = firstMedia.src + (offsetSecPreview && !coverPoster ? `#t=${offsetSecPreview}` : "");
                return firstMedia.src
                  ? `${badge}<video src="${escapeHtml(vidSrc)}" ${coverPoster ? `poster="${escapeHtml(coverPoster)}"` : ""} muted playsinline controls></video>`
                  : `${badge}<div class="preview-ig-placeholder">Video terlampir: ${escapeHtml(firstMedia.name)}</div>`;
              }
              return mediaPreviewHtml("Instagram butuh foto atau video");
            })();

            return `
              <div class="preview-platform-block">
                <div class="preview-platform-label">
                  <span class="composer-tab-icon ${escapeHtml(acc.platform_css)}">${platformIcon(acc.platform)}</span>
                  <span>Instagram</span>
                  <span class="badge-type" style="font-size:10px;padding:1px 6px;margin-left:auto;">${viaAiograpi ? "via Aiograpi" : "via Tebar API"}</span>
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
                    ${igMediaBody}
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
                    <div style="font-size:11px;color:var(--muted-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(acc.username)} &middot; ${escapeHtml(acc.platform_label)}${acc.platform === "instagram" ? (acc.has_tebar_connection && acc.has_aiograpi_connection ? " &middot; 2 Koneksi" : (acc.has_aiograpi_connection ? " &middot; Aiograpi" : "")) : ""}</div>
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
        const viaAiograpi = isAiograpiRoute(acc, cfg);
        out.publish_via = viaAiograpi ? "aiograpi" : "tebar";
        if (o.format) out.format = o.format;
        if (viaAiograpi) {
          if (o.format !== "story") {
            const mediaStats = getMediaStats();
            const isSingleVideoReel = mediaStats.videoCount === 1 && mediaStats.imageCount === 0;
            if (o.video_as) out.video_as = o.video_as;
            if ((o.first_comment || "").trim()) out.first_comment = o.first_comment.trim();
            if (isSingleVideoReel && Number(o.cover_media_asset_id || 0) > 0) {
              out.cover_media_asset_id = Number(o.cover_media_asset_id);
            }
          }
        } else {
          if (o.format !== "story") {
            const mediaStats = getMediaStats();
            const isSingleVideoReel = mediaStats.videoCount === 1 && mediaStats.imageCount === 0;
            if (o.share_to_feed === false) out.share_to_feed = false;
            if (isSingleVideoReel) {
              if (o.reel_cover_mode === "custom" && (o.cover_media_id || "").trim()) {
                out.cover_media_id = o.cover_media_id.trim();
              } else if (o.reel_cover_mode === "offset" && o.thumb_offset_ms !== "" && o.thumb_offset_ms !== undefined && o.thumb_offset_ms !== null) {
                const ms = Math.max(0, Math.round(Number(o.thumb_offset_ms)));
                if (Number.isFinite(ms)) out.thumb_offset_ms = ms;
              }
            }
            if (o.trial) out.trial = o.trial;
            const collabs = (o.collaborators_text || "").split(",").map((s) => s.trim()).filter(Boolean).slice(0, 3);
            if (collabs.length > 0) out.collaborators = collabs;
            if ((o.first_comment || "").trim()) out.first_comment = o.first_comment.trim();
          }
          if (o.is_ai_generated) out.is_ai_generated = true;
        }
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

    function toWibLocalInput(dateObj) {
      try {
        const parts = new Intl.DateTimeFormat("sv-SE", {
          timeZone: "Asia/Jakarta",
          year: "numeric",
          month: "2-digit",
          day: "2-digit",
          hour: "2-digit",
          minute: "2-digit",
          hour12: false
        }).formatToParts(dateObj);
        const map = {};
        parts.forEach((p) => { map[p.type] = p.value; });
        return `${map.year}-${map.month}-${map.day}T${map.hour}:${map.minute}`;
      } catch {
        return "";
      }
    }

    function ensureRecurringDefaults() {
      if (recStartInput && !recStartInput.value) {
        recStartInput.value = toWibLocalInput(new Date());
      }
      if (recEndInput && !recEndInput.value) {
        recEndInput.value = toWibLocalInput(new Date(Date.now() + 7 * 86400000));
      }
    }

    function getRecurringPayload() {
      const val = Math.max(1, Number(recIntervalVal?.value || 24));
      const unit = recIntervalUnit?.value || "hours";
      const limitType = recLimitType?.value || "max_runs";
      return {
        start_at: recStartInput?.value || "",
        interval_value: val,
        interval_unit: unit,
        limit_type: limitType,
        end_at: (limitType === "end_at" || limitType === "both") ? (recEndInput?.value || "") : "",
        max_runs: (limitType === "max_runs" || limitType === "both") ? Math.max(1, Number(recMaxInput?.value || 7)) : null
      };
    }

    function syncRecurringLimitVisibility() {
      const lt = recLimitType?.value || "max_runs";
      if (recEndWrap) recEndWrap.hidden = lt !== "end_at" && lt !== "both";
      if (recMaxWrap) recMaxWrap.hidden = lt !== "max_runs" && lt !== "both";
    }

    function syncScheduleLabels() {
      if (scheduleWrap) scheduleWrap.hidden = publishMode !== "schedule";
      if (recurringWrap) recurringWrap.hidden = publishMode !== "recurring";
      syncRecurringLimitVisibility();

      if (publishMode === "now") {
        if (scheduleLabel) scheduleLabel.textContent = "Sekarang";
        if (submitLabel) submitLabel.textContent = "Posting";
      } else if (publishMode === "recurring") {
        ensureRecurringDefaults();
        const rp = getRecurringPayload();
        const unitText = rp.interval_unit === "days" ? "Hari" : (rp.interval_unit === "weeks" ? "Minggu" : "Jam");
        const intLabel = `Tiap ${rp.interval_value} ${unitText}`;
        if (scheduleLabel) scheduleLabel.textContent = `Berulang · ${intLabel}`;
        if (submitLabel) submitLabel.textContent = "Aktifkan Berulang";
        if (recSummaryEl) {
          const startTxt = rp.start_at ? rp.start_at.replace("T", " ") + " WIB" : "-";
          const limParts = [];
          if (rp.limit_type === "max_runs" || rp.limit_type === "both") limParts.push(`maks. ${rp.max_runs}x`);
          if ((rp.limit_type === "end_at" || rp.limit_type === "both") && rp.end_at) limParts.push(`s.d. ${rp.end_at.replace("T", " ")} WIB`);
          recSummaryEl.textContent = `${intLabel}, mulai ${startTxt}${limParts.length ? `, batas ${limParts.join(" / ")}` : ""}.`;
        }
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
        syncScheduleLabels();
        renderTabsBar();
        renderValidationAndNotices();
      });
    });

    scheduleInput?.addEventListener("input", syncScheduleLabels);
    [recStartInput, recIntervalVal, recIntervalUnit, recLimitType, recEndInput, recMaxInput].forEach((el) => {
      el?.addEventListener("input", syncScheduleLabels);
      el?.addEventListener("change", syncScheduleLabels);
    });
    form.querySelectorAll(".js-rec-preset").forEach((btn) => {
      btn.addEventListener("click", () => {
        if (recIntervalVal) recIntervalVal.value = btn.dataset.val || "24";
        if (recIntervalUnit) recIntervalUnit.value = btn.dataset.unit || "hours";
        syncScheduleLabels();
      });
    });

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

    const MAX_UPLOAD_BYTES = 100 * 1024 * 1024;

    function uploadMediaWithProgress(url, formData, onProgress) {
      return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open("POST", url, true);
        xhr.setRequestHeader("Accept", "application/json");
        xhr.setRequestHeader("X-CSRF-TOKEN", csrfToken());

        xhr.upload.addEventListener("progress", (evt) => {
          if (evt.lengthComputable && typeof onProgress === "function") {
            const pct = Math.min(100, Math.round((evt.loaded / evt.total) * 100));
            onProgress(pct);
          }
        });

        xhr.addEventListener("load", () => {
          let data = null;
          try {
            data = xhr.responseText ? JSON.parse(xhr.responseText) : null;
          } catch {
            data = null;
          }
          resolve({
            ok: xhr.status >= 200 && xhr.status < 300,
            status: xhr.status,
            data,
            rawText: xhr.responseText || ""
          });
        });

        xhr.addEventListener("error", () => {
          reject(new Error("Koneksi jaringan terputus saat mengunggah."));
        });
        xhr.addEventListener("timeout", () => {
          reject(new Error("Waktu unggah melebihi batas."));
        });

        xhr.send(formData);
      });
    }

    fileInput?.addEventListener("change", async () => {
      const files = Array.from(fileInput.files || []);
      if (files.length === 0) return;

      showError("");
      if (submitBtn) submitBtn.disabled = true;
      fileInput.disabled = true;

      try {
        const needsTebarUpload = getSelectedAccounts().some((acc) => !isAiograpiRoute(acc, ensureTargetConfig(acc)));
        for (const file of files) {
          if (file.size > MAX_UPLOAD_BYTES) {
            showError(`Ukuran ${file.name} melebihi batas 100 MB.`);
            continue;
          }

          const fd = new FormData();
          fd.append("file", file);
          fd.append("skip_tebar", needsTebarUpload ? "0" : "1");
          const kind = file.type.startsWith("video/") ? "video" : "image";
          const previewUrl = URL.createObjectURL(file);

          if (uploadStatus) uploadStatus.textContent = `Mengunggah ${file.name}...`;

          try {
            const res = await uploadMediaWithProgress(window.__TEBAR_MEDIA_UPLOAD_URL__, fd, (pct) => {
              if (!uploadStatus) return;
              uploadStatus.textContent = pct >= 100
                ? (needsTebarUpload ? `Memproses ${file.name} di server Tebar...` : `Menyimpan ${file.name} untuk Aiograpi...`)
                : `Mengunggah ${file.name} (${pct}%)...`;
            });
            const data = res.data;
            if (!res.ok || !data?.ok || !data?.media?.id) {
              URL.revokeObjectURL(previewUrl);
              const fallbackMsg = res.status === 413
                ? `Ukuran ${file.name} ditolak server karena terlalu besar.`
                : `Gagal mengunggah ${file.name} (HTTP ${res.status || 0})`;
              showError(data?.error?.message || data?.message || fallbackMsg);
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
      } finally {
        if (uploadStatus) uploadStatus.textContent = "";
        fileInput.disabled = false;
        fileInput.value = "";
        if (submitBtn) submitBtn.disabled = false;
      }
    });

    document.getElementById("btn-composer-pick-gallery")?.addEventListener("click", () => {
      if (!galleryPickerController) return;
      const alreadyAttachedIds = uploadedMedia
        .map((m) => Number(m.media_asset_id || 0))
        .filter((id) => id > 0);

      galleryPickerController.open({
        mode: "multiple",
        defaultUsage: "unused",
        inUseIds: alreadyAttachedIds,
        title: "Pilih Gambar dari Galeri",
        subtitle: "Pilih 1 atau beberapa gambar dari galeri untuk dilampirkan ke post ini",
        onConfirm: async (chosenAssets) => {
          showError("");
          const needsTebarUpload = getSelectedAccounts().some((acc) => !isAiograpiRoute(acc, ensureTargetConfig(acc)));
          if (uploadStatus) uploadStatus.textContent = `Menyiapkan ${chosenAssets.length} gambar dari galeri...`;
          for (const asset of chosenAssets) {
            try {
              const res = await fetch(window.__TEBAR_MEDIA_FROM_GALLERY_URL__ || "/api/media/upload-from-gallery", {
                method: "POST",
                headers: {
                  "Content-Type": "application/json",
                  Accept: "application/json",
                  "X-CSRF-TOKEN": csrfToken()
                },
                body: JSON.stringify({ media_asset_id: asset.id, skip_tebar: !needsTebarUpload })
              });
              const data = await res.json();
              if (!res.ok || !data.ok || !data.media?.id) {
                showError(data?.error?.message || data?.message || `Gagal melampirkan ${asset.display_name}`);
              } else {
                uploadedMedia.push({
                  id: data.media.id,
                  media_asset_id: data.media_asset_id || asset.id,
                  name: data.name || asset.display_name,
                  kind: data.media_kind || (asset.is_video ? "video" : "image"),
                  previewUrl: data.preview_url || asset.preview_url
                });
                renderUploadedMedia();
                renderTabsBar();
                renderToolbarPills();
                renderValidationAndNotices();
                renderLivePreviews();
                updateCharRing();
              }
            } catch (err) {
              showError(`Gagal melampirkan ${asset.display_name}: ${err.message}`);
            }
          }
          if (uploadStatus) uploadStatus.textContent = "";
        }
      });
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

      let recurringPayload = null;
      if (publishMode === "recurring") {
        ensureRecurringDefaults();
        recurringPayload = getRecurringPayload();
        if (!recurringPayload.start_at) {
          showError("Pilih waktu Mulai untuk jadwal berulang.");
          if (schedulePopover) schedulePopover.hidden = false;
          return;
        }
        if ((recurringPayload.limit_type === "end_at" || recurringPayload.limit_type === "both") && !recurringPayload.end_at) {
          showError("Pilih Batas Akhir tanggal untuk jadwal berulang.");
          if (schedulePopover) schedulePopover.hidden = false;
          return;
        }
        if ((recurringPayload.limit_type === "max_runs" || recurringPayload.limit_type === "both") && (!recurringPayload.max_runs || recurringPayload.max_runs < 1)) {
          showError("Isi maksimal jumlah pengulangan (minimal 1 kali).");
          if (schedulePopover) schedulePopover.hidden = false;
          return;
        }
      }

      const targets = selected.map((acc) => {
        const cfg = ensureTargetConfig(acc);
        const item = { account_id: acc.id };
        if (acc.platform === "instagram") {
          item.publish_via = isAiograpiRoute(acc, cfg) ? "aiograpi" : "tebar";
        }
        if (cfg.useCustomContent) {
          item.content = cfg.customContent.trim();
        }
        const opts = buildTargetOptionsPayload(acc, cfg);
        if (Object.keys(opts).length > 0) {
          item.options = opts;
        }
        return item;
      });

      const mediaAssetIds = uploadedMedia
        .map((m) => Number(m.media_asset_id || 0))
        .filter((id) => id > 0);

      if (submitBtn) submitBtn.disabled = true;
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
            media_asset_ids: mediaAssetIds,
            media_urls: stats.urls,
            targets,
            scheduled_at: scheduledAt,
            publish_mode: publishMode,
            recurring: recurringPayload
          })
        });

        const data = await res.json();
        if (!res.ok || !data.ok) {
          showError(data?.error?.message || data?.message || `HTTP ${res.status}`);
          return;
        }

        if ((data.is_recurring || data.is_one_time_scheduled) && data.schedule) {
          const s = data.schedule;
          const isOneTime = Boolean(data.is_one_time_scheduled);
          const runRes = data.run_result || null;
          const partials = Array.isArray(data.partial_errors) ? data.partial_errors : [];
          const limitLine = [s.max_runs ? `Maks. ${s.max_runs}x` : "", s.end_wib ? `s.d. ${s.end_wib}` : ""].filter(Boolean).join(" / ") || "-";
          const infoLines = isOneTime
            ? [
                `<div style="margin-bottom:4px;"><strong>Jadwal Server TEBAR:</strong> ${escapeHtml(s.interval_label)}</div>`,
                `<div style="margin-bottom:4px;"><strong>Waktu Terbit:</strong> ${escapeHtml(s.start_wib)}</div>`,
                data.tebar_dispatched ? '<div style="margin-bottom:4px;"><strong>Tebar API:</strong> Ikut masuk antrean terjadwal Tebar.</div>' : "",
                runRes ? '<div style="margin-top:6px;font-size:12px;color:var(--success-text);">Waktu jadwal sudah tiba & langsung dieksekusi.</div>' : '<div style="margin-top:6px;font-size:12px;color:var(--muted-text);">Otomatis diupload via scheduler server pada waktu di atas.</div>'
              ]
            : [
                `<div style="margin-bottom:4px;"><strong>Interval:</strong> ${escapeHtml(s.interval_label)}</div>`,
                `<div style="margin-bottom:4px;"><strong>Mulai:</strong> ${escapeHtml(s.start_wib)}</div>`,
                `<div style="margin-bottom:4px;"><strong>Batas:</strong> ${escapeHtml(limitLine)}</div>`,
                `<div style="margin-bottom:4px;"><strong>Terbit Berikutnya:</strong> ${escapeHtml(s.next_run_wib || "Selesai")}</div>`,
                runRes ? `<div style="margin-top:6px;font-size:12px;color:var(--success-text);">Eksekusi pertama langsung diproses (${escapeHtml(String(s.runs_count || 1))}/${escapeHtml(String(s.max_runs || "∞"))}).</div>` : ""
              ];
          if (partials.length > 0) {
            infoLines.push(`<div style="margin-top:8px;padding:8px 10px;border-radius:8px;background:#fef2f2;color:#b91c1c;font-size:12px;"><strong>Catatan:</strong><br/>${partials.map((p) => escapeHtml(p)).join("<br/>")}</div>`);
          }
          await Swal.fire({
            icon: partials.length > 0 ? "warning" : "success",
            title: isOneTime ? "Post Terjadwal via Aiograpi / Server" : "Jadwal Berulang Diaktifkan",
            html: `<div style="text-align:left;font-size:13px;line-height:1.5;">${infoLines.join("")}</div>`,
            showCancelButton: true,
            confirmButtonText: "Lihat Log Eksekusi",
            cancelButtonText: "Tetap di Sini",
            buttonsStyling: false,
            customClass: {
              popup: "tebar-swal-popup",
              title: "tebar-swal-title",
              htmlContainer: "tebar-swal-html",
              actions: "tebar-swal-actions",
              confirmButton: "btn-primary",
              cancelButton: "btn-secondary"
            }
          }).then((r) => {
            if (r.isConfirmed && window.__TEBAR_LOGS_RECURRING_URL__) {
              window.location.href = window.__TEBAR_LOGS_RECURRING_URL__;
            } else {
              window.location.reload();
            }
          });
          return;
        }

        const aioResults = Array.isArray(data.aiograpi_results) ? data.aiograpi_results : [];
        const partials = Array.isArray(data.partial_errors) ? data.partial_errors : [];
        if (aioResults.length > 0 || partials.length > 0) {
          const lines = aioResults
            .filter((r) => r.ok)
            .map((r) => `<div style="margin-bottom:4px;">&#9989; <strong>${escapeHtml(r.username)}</strong> (${escapeHtml(r.endpoint || "aiograpi")})${r.permalink ? ` &mdash; <a href="${escapeHtml(r.permalink)}" target="_blank" rel="noopener noreferrer" style="color:var(--primary);font-weight:600;">Lihat di Instagram</a>` : ""}</div>`);
          if (data.tebar_dispatched) {
            lines.unshift('<div style="margin-bottom:4px;">&#9989; <strong>Tebar API</strong> &mdash; Post berhasil dikirim ke antrean Tebar.</div>');
          }
          if (partials.length > 0) {
            lines.push(`<div style="margin-top:8px;padding:8px 10px;border-radius:8px;background:#fef2f2;color:#b91c1c;font-size:12px;"><strong>Catatan/Sebagian Gagal:</strong><br/>${partials.map((p) => escapeHtml(p)).join("<br/>")}</div>`);
          }
          await Swal.fire({
            icon: partials.length > 0 ? "warning" : "success",
            title: data.tebar_dispatched ? "Post Diproses" : "Berhasil Diposting via Aiograpi",
            html: `<div style="text-align:left;font-size:13px;line-height:1.5;">${lines.join("")}</div>`,
            showCancelButton: !data.tebar_dispatched,
            confirmButtonText: data.tebar_dispatched ? "Lihat Daftar Posts" : "Ke Daftar Posts",
            cancelButtonText: "Buat Post Lagi",
            buttonsStyling: false,
            customClass: {
              popup: "tebar-swal-popup",
              title: "tebar-swal-title",
              htmlContainer: "tebar-swal-html",
              actions: "tebar-swal-actions",
              confirmButton: "btn-primary",
              cancelButton: "btn-secondary"
            }
          }).then((r) => {
            if (r.isConfirmed || data.tebar_dispatched) {
              window.location.href = data.redirect || window.__TEBAR_POSTS_INDEX_URL__;
            } else {
              window.location.reload();
            }
          });
          return;
        }

        window.location.href = data.redirect || window.__TEBAR_POSTS_INDEX_URL__;
      } catch (err) {
        showError(`Gagal mengirim post: ${err.message}`);
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });

    let currentSingleDraftId = null;
    const singleDraftBadge = document.getElementById("composer-active-draft-badge");
    const singleDraftIdSpan = document.getElementById("composer-active-draft-id");
    const singleDraftsCountEl = document.getElementById("composer-drafts-count");
    const saveSingleDraftBtn = document.getElementById("btn-composer-save-draft");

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

      publishMode = ["schedule", "recurring"].includes(p.publish_mode) ? p.publish_mode : "now";
      form.querySelectorAll("[data-composer-mode]").forEach((b) => {
        b.classList.toggle("active", b.getAttribute("data-composer-mode") === publishMode);
      });
      if (scheduleInput) scheduleInput.value = String(p.scheduled_at || "");
      if (p.recurring && typeof p.recurring === "object") {
        if (recStartInput && p.recurring.start_at) recStartInput.value = String(p.recurring.start_at);
        if (recIntervalVal && p.recurring.interval_value) recIntervalVal.value = String(p.recurring.interval_value);
        if (recIntervalUnit && p.recurring.interval_unit) recIntervalUnit.value = String(p.recurring.interval_unit);
        if (recLimitType && p.recurring.limit_type) recLimitType.value = String(p.recurring.limit_type);
        if (recEndInput && p.recurring.end_at) recEndInput.value = String(p.recurring.end_at);
        if (recMaxInput && p.recurring.max_runs) recMaxInput.value = String(p.recurring.max_runs);
      }
      syncScheduleLabels();

      renderUploadedMedia();
      renderAll();
      showToast(draft?.id ? `Draft #${draft.id} dimuat ke editor.` : "Ide konten dimuat ke editor.");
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
              recurring: publishMode === "recurring" ? getRecurringPayload() : null
            }
          })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          showError(data?.message || "Gagal menyimpan draft lokal.");
          return;
        }
        setActiveSingleDraftId(data.draft?.id || null);
        await singleDraftsModal.refreshCount();
        showToast("Draft post satuan tersimpan di aplikasi.");
      } catch (err) {
        showError(`Gagal menyimpan draft: ${err.message}`);
      } finally {
        saveSingleDraftBtn.disabled = false;
      }
    });

    renderUploadedMedia();
    renderAll();
    if (window.__TEBAR_INITIAL_DRAFT__) {
      applySingleDraft(window.__TEBAR_INITIAL_DRAFT__);
    }

    // Modal Daftar & Pengelolaan Jadwal Berulang
    const recModal = document.getElementById("composer-recurring-modal");
    const recListEl = document.getElementById("composer-recurring-list");
    const recCountEl = document.getElementById("composer-recurring-count");
    const recOpenBtn = document.getElementById("btn-composer-recurring");
    const recApiBase = window.__TEBAR_RECURRING_API__ || "/api/posts/recurring";

    async function loadRecurringModalList() {
      if (!recListEl) return;
      recListEl.innerHTML = '<div style="font-size:12.5px;color:var(--muted-text);">Memuat daftar jadwal berulang...</div>';
      try {
        const res = await fetch(recApiBase, { headers: { Accept: "application/json" } });
        const data = await res.json();
        const list = Array.isArray(data?.schedules) ? data.schedules : [];
        const activeCount = list.filter((x) => x.status === "active" || x.status === "paused").length;
        if (recCountEl) recCountEl.textContent = String(activeCount);

        if (list.length === 0) {
          recListEl.innerHTML = '<div class="empty-state" style="padding:24px;"><strong>Belum ada jadwal berulang</strong><span>Pilih mode <strong>Berulang</strong> pada tombol waktu terbit di bawah untuk membuat jadwal Status WA / Story IG berulang.</span></div>';
          return;
        }

        recListEl.innerHTML = list.map((s) => {
          const stClass = s.status === "active" ? "connected" : (s.status === "completed" ? "info" : "warning");
          const stLabel = s.status === "active" ? "Aktif" : (s.status === "paused" ? "Dijeda" : (s.status === "completed" ? "Selesai" : s.status));
          const limitInfo = [s.max_runs ? `Maks ${s.max_runs}x` : "", s.end_wib ? `s.d. ${s.end_wib}` : ""].filter(Boolean).join(" / ");
          return `
            <div style="border:1px solid var(--border);border-radius:10px;padding:12px;background:var(--surface-subtle);display:flex;flex-direction:column;gap:6px;">
              <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                <strong style="font-size:13px;color:var(--heading);">${escapeHtml(s.title)}</strong>
                <span class="badge-status ${stClass}"><span class="dot"></span><span>${escapeHtml(stLabel)}</span></span>
              </div>
              <div style="font-size:12px;color:var(--body);">
                ${escapeHtml(s.interval_label)} &middot; ${s.targets_count} akun &middot; Terkirim: <strong>${s.runs_count}${s.max_runs ? "/" + s.max_runs : ""}</strong>
              </div>
              <div style="font-size:11.5px;color:var(--muted-text);">
                Mulai: ${escapeHtml(s.start_wib)}${limitInfo ? ` &middot; Batas: ${escapeHtml(limitInfo)}` : ""}${s.next_run_wib ? ` &middot; Berikutnya: ${escapeHtml(s.next_run_wib)}` : ""}
              </div>
              ${s.last_error ? `<div style="font-size:11.5px;color:#b91c1c;background:#fee2e2;padding:5px 8px;border-radius:6px;">${escapeHtml(s.last_error)}</div>` : ""}
              <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:2px;">
                ${s.status !== "completed" ? `<button type="button" class="btn-secondary js-rec-toggle" data-id="${s.id}" style="height:28px;padding:0 10px;font-size:11.5px;">${s.status === "active" ? "Jeda" : "Lanjutkan"}</button>` : ""}
                <button type="button" class="btn-secondary js-rec-delete" data-id="${s.id}" style="height:28px;padding:0 10px;font-size:11.5px;color:#b91c1c;">Hapus</button>
              </div>
            </div>`;
        }).join("");
      } catch (err) {
        recListEl.innerHTML = `<div style="font-size:12.5px;color:#b91c1c;">Gagal memuat jadwal berulang: ${escapeHtml(err.message)}</div>`;
      }
    }

    recOpenBtn?.addEventListener("click", () => {
      recModal?.classList.add("open");
      loadRecurringModalList();
    });
    document.getElementById("btn-close-composer-recurring")?.addEventListener("click", () => recModal?.classList.remove("open"));
    document.getElementById("btn-cancel-composer-recurring")?.addEventListener("click", () => recModal?.classList.remove("open"));
    recModal?.addEventListener("click", (e) => {
      if (e.target === recModal) recModal.classList.remove("open");
    });

    recListEl?.addEventListener("click", async (e) => {
      const toggleBtn = e.target.closest(".js-rec-toggle");
      if (toggleBtn) {
        const id = toggleBtn.dataset.id;
        toggleBtn.disabled = true;
        try {
          const r = await fetch(`${recApiBase}/${id}/toggle`, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
          });
          if (r.ok) await loadRecurringModalList();
        } finally {
          toggleBtn.disabled = false;
        }
        return;
      }

      const delBtn = e.target.closest(".js-rec-delete");
      if (delBtn && window.Swal) {
        const id = delBtn.dataset.id;
        const confirmRes = await Swal.fire({
          icon: "warning",
          title: "Hapus Jadwal Berulang?",
          text: "Jadwal ini akan berhenti dan dihapus permanen.",
          showCancelButton: true,
          confirmButtonText: "Ya, Hapus",
          cancelButtonText: "Batal",
          buttonsStyling: false,
          customClass: {
            popup: "tebar-swal-popup",
            title: "tebar-swal-title",
            htmlContainer: "tebar-swal-html",
            actions: "tebar-swal-actions",
            confirmButton: "btn-primary",
            cancelButton: "btn-secondary"
          }
        });
        if (!confirmRes.isConfirmed) return;
        const r = await fetch(`${recApiBase}/${id}`, {
          method: "DELETE",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
        });
        if (r.ok) await loadRecurringModalList();
      }
    });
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
  }

  let toastTimer = null;
  function inferToastIcon(msg, explicitIcon) {
    if (explicitIcon) return explicitIcon;
    const text = String(msg || "").toLowerCase();
    if (/^(gagal|error|terjadi error)/.test(text) || text.includes("tidak dapat") || text.includes("tidak ditemukan")) {
      return "error";
    }
    if (text.includes("memuat ulang") || text.includes("mengunggah") || text.includes("sedang")) {
      return "info";
    }
    return "success";
  }

  function showToast(msg, icon = null) {
    if (typeof Swal !== "undefined") {
      Swal.fire({
        toast: true,
        position: "top-end",
        backdrop: false,
        icon: inferToastIcon(msg, icon),
        title: String(msg || ""),
        showConfirmButton: false,
        timer: 3200,
        timerProgressBar: true,
        buttonsStyling: false,
        customClass: {
          container: "tebar-swal-toast-container",
          popup: "tebar-swal-popup tebar-swal-toast",
          title: "tebar-swal-title"
        }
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
      const bp = ws.business_profile || {};
      const setVal = (id, v) => {
        const el = document.getElementById(id);
        if (el) el.value = v || "";
      };
      setVal("edit-ws-biz-name", bp.business_name || ws.name || "");
      setVal("edit-ws-biz-industry", bp.industry || "");
      setVal("edit-ws-biz-desc", bp.business_description || "");
      setVal("edit-ws-biz-ideal", bp.ideal_audience || "");
      setVal("edit-ws-biz-avoid", bp.avoid_audience || "");
      setVal("edit-ws-biz-loc", bp.target_locations || "");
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

      const activateBtn = !ws.is_active
        ? `<button type="button" class="action-dropdown-item primary" role="menuitem" data-ws-activate="${escapeHtml(ws.id)}">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
             <span>Aktifkan</span>
           </button>`
        : "";

      const membersBtn = ws.can_manage
        ? `<button type="button" class="action-dropdown-item" role="menuitem" data-ws-members="${escapeHtml(ws.id)}">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
             <span>Kelola anggota</span>
           </button>`
        : "";

      const bizBtn = `<button type="button" class="action-dropdown-item" role="menuitem" data-ws-biz="${escapeHtml(ws.id)}">
           <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 4.5L18.5 9l-4.6 1.5L12 15l-1.9-4.5L5.5 9l4.6-1.5L12 3z"/></svg>
           <span>Detail Bisnis &amp; Saran AI</span>
         </button>`;

      const editBtn = ws.can_manage
        ? `<button type="button" class="action-dropdown-item" role="menuitem" data-ws-edit="${escapeHtml(ws.id)}">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
             <span>Edit</span>
           </button>`
        : "";

      const deleteBtn = ws.can_manage && !ws.is_default
        ? `<button type="button" class="action-dropdown-item" style="color:#b91c1c;" role="menuitem" data-ws-delete="${escapeHtml(ws.id)}">
             <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
             <span>Hapus</span>
           </button>`
        : "";

      menu.innerHTML = activateBtn + bizBtn + membersBtn + editBtn + deleteBtn;
      if (!menu.innerHTML.trim()) return;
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
          form.submit();
        }
      });

      menu.querySelector("[data-ws-members]")?.addEventListener("click", () => {
        closeWsDropdown();
        document.dispatchEvent(new CustomEvent("tebar:open-ws-members", { detail: { id: ws.id } }));
      });

      menu.querySelector("[data-ws-biz]")?.addEventListener("click", () => {
        closeWsDropdown();
        document.dispatchEvent(new CustomEvent("tebar:open-ws-business", { detail: { id: ws.id } }));
      });

      menu.querySelector("[data-ws-edit]")?.addEventListener("click", () => {
        closeWsDropdown();
        openEditWorkspaceModal(ws);
      });

      menu.querySelector("[data-ws-delete]")?.addEventListener("click", () => {
        closeWsDropdown();
        const submitDelete = () => {
          const form = document.getElementById("ws-delete-form");
          if (form) {
            form.action = `${window.__TEBAR_WORKSPACE_UPDATE_BASE__}/${encodeURIComponent(ws.id)}`;
            form.submit();
          }
        };
        if (typeof Swal !== "undefined") {
          Swal.fire({
            icon: "warning",
            title: `Hapus workspace ${ws.name}?`,
            text: "Workspace ini akan dihapus.",
            showCancelButton: true,
            confirmButtonText: "Ya, Hapus",
            cancelButtonText: "Batal",
            buttonsStyling: false,
            customClass: {
              popup: "tebar-swal-popup",
              title: "tebar-swal-title",
              htmlContainer: "tebar-swal-html",
              actions: "tebar-swal-actions",
              confirmButton: "btn-primary",
              cancelButton: "btn-secondary",
            },
          }).then((r) => {
            if (r.isConfirmed) submitDelete();
          });
        }
      });
    }

    function renderWorkspaceRow(ws) {
      const defaultPill = ws.is_default ? `<span class="ws-pill-default">Bawaan</span>` : "";
      const activePill = ws.is_active
        ? `<span class="ws-pill-active">
             <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
             <span>Aktif</span>
           </span>`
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

      const membersCount = Number(ws.members_count || 0);
      const isEmployee = ws.access_role === "employee";
      const accessHtml = isEmployee
        ? `<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
             <span class="badge-type">Anggota</span>
             ${ws.owner_name ? `<span style="font-size:12px;color:var(--muted-text);">Pemilik: ${escapeHtml(ws.owner_name)}</span>` : ""}
           </div>`
        : `<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
             <span class="badge-status connected" style="padding:2px 8px;font-size:11px;">
               <span class="dot"></span>
               <span>Pemilik / Admin</span>
             </span>
             ${membersCount > 0 ? `<span style="font-size:12px;color:var(--muted-text);">${membersCount} anggota</span>` : ""}
           </div>`;

      const manageMembersBtn = ws.can_manage
        ? `<button type="button" class="btn-secondary js-ws-members-open" data-ws-id="${escapeHtml(ws.id)}" style="height:32px;padding:0 11px;font-size:12px;">Anggota (${membersCount})</button>`
        : "";

      const bizActionBtn = `<button type="button" class="btn-secondary js-ws-biz-open" data-ws-id="${escapeHtml(ws.id)}" style="height:32px;padding:0 11px;font-size:12px;">Detail Bisnis</button>`;

      const bp = ws.business_profile || null;
      const hasBiz = bp && (bp.business_description || bp.ideal_audience || bp.industry);
      const sugLen = Array.isArray(bp?.suggested_keywords) ? bp.suggested_keywords.length : 0;
      const bizSummary = hasBiz
        ? `${escapeHtml(bp.industry || "Bisnis diatur")}${sugLen > 0 ? ` · ${sugLen} saran keyword AI` : ""}`
        : "Detail bisnis belum diatur";

      const dotsBtn = ws.can_manage || !ws.is_active
        ? `<button
             type="button"
             class="ws-dots-btn"
             data-ws-action-trigger="${escapeHtml(ws.id)}"
             aria-haspopup="menu"
             aria-expanded="false"
             aria-label="Opsi workspace ${escapeHtml(ws.name)}"
           >
             <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
           </button>`
        : "";

      return `
        <tr>
          <td>
            <div class="ws-row-identity" style="flex-wrap:wrap;">
              <span class="ws-row-initial">${escapeHtml(ws.initial)}</span>
              <span class="ws-row-name">${escapeHtml(ws.name)}</span>
              ${defaultPill}
              ${activePill}
            </div>
            <div class="js-ws-biz-summary" data-ws-biz-summary="${escapeHtml(ws.id)}" style="padding-left:44px;margin-top:3px;font-size:11.5px;color:var(--muted-text);">${bizSummary}</div>
          </td>
          <td>${accessHtml}</td>
          <td>${accountsHtml}</td>
          <td style="text-align:right;">
            <div class="ws-row-actions">
              ${bizActionBtn}
              ${manageMembersBtn}
              <form method="POST" action="${escapeHtml(window.__TEBAR_WORKSPACE_SWITCH_URL__)}" style="display:inline;">
                <input type="hidden" name="_token" value="${escapeHtml(csrfToken())}" />
                <input type="hidden" name="profile_id" value="${escapeHtml(ws.id)}" />
                <input type="hidden" name="workspace_name" value="${escapeHtml(ws.name)}" />
                <input type="hidden" name="redirect_to" value="akun" />
                <button type="submit" class="btn-secondary" style="height:32px;padding:0 12px;font-size:12.5px;">Hubungkan akun</button>
              </form>
              ${dotsBtn}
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
    }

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
    const intervalValEl = document.getElementById("bulk-interval-val");
    const intervalMaxEl = document.getElementById("bulk-interval-max");
    const intervalUnitEl = document.getElementById("bulk-interval-unit");
    const scheduleScopeEl = document.getElementById("bulk-schedule-scope");
    const recalcScheduleBtn = document.getElementById("btn-bulk-recalc-schedule");
    const prepareBtn = document.getElementById("btn-bulk-prepare");
    const uploadBulkImagesBtn = document.getElementById("btn-bulk-upload-images");
    const pickBulkGalleryBtn = document.getElementById("btn-bulk-pick-gallery");
    const googleCanvasBtn = document.getElementById("btn-bulk-google-canvas");
    const manualSingleInput = document.getElementById("bulk-manual-single-input");
    const manualBulkInput = document.getElementById("bulk-manual-bulk-input");
    const publishAllBtn = document.getElementById("btn-bulk-publish-all");
    let pendingSingleUploadUid = null;
    let manualAssetId = null;
    const progressWrap = document.getElementById("bulk-progress-wrap");
    const progressLabel = document.getElementById("bulk-progress-label");
    const progressCount = document.getElementById("bulk-progress-count");
    const progressFill = document.getElementById("bulk-progress-fill");
    const errorBox = document.getElementById("bulk-error-box");
    const deletedMediaBanner = document.getElementById("bulk-deleted-media-banner");
    const deletedMediaTextEl = document.getElementById("bulk-deleted-media-text");
    const previewTbody = document.getElementById("bulk-preview-tbody");
    const previewSub = document.getElementById("bulk-preview-sub");
    const rowActionMenu = document.getElementById("bulk-row-action-menu");
    let openActionMenuUid = null;
    let lastMediaVerifyAt = 0;
    let mediaVerifyInFlight = false;

    const selectedPlatforms = new Set();
    const selectedAccountIds = new Set();
    const selectedAccountRoutes = new Map();
    const expandedRows = new Set();
    let activeBatchStatusFilter = "all";
    const statusFilterBar = document.getElementById("bulk-step5-status-bar");
    const autosaveIndicatorEl = document.getElementById("bulk-autosave-indicator");
    const retryErrorsBtn = document.getElementById("btn-bulk-retry-errors");
    const retryErrorsCountEl = document.getElementById("bulk-retry-errors-count");
    let currentStep = 1;
    const totalSteps = 4;
    let scheduleDirty = false;
    let lastScheduleSignature = "";

    const STEP_HINTS = {
      1: "Pilih platform & akun tujuan agar pembagian konten dihitung otomatis.",
      2: "Atur data kata kunci kolom, variasi spintax judul, deskripsi, hashtag, dan format nama file.",
      3: "Tentukan jam mulai terbit dan interval waktu antar postingan.",
      4: "Muat daftar, tambahkan gambar (Upload/Galeri/Google Canvas), lalu jadwalkan sesuai koneksi akun."
    };

    function getScheduleSignature() {
      return [
        startAtEl?.value || "",
        intervalValEl?.value || "1",
        intervalMaxEl?.value || intervalValEl?.value || "1",
        intervalUnitEl?.value || "hours",
        scheduleScopeEl?.value || "per_platform",
        distModeEl?.value || "round_robin_per_platform",
        platformImageModeEl?.value || "same"
      ].join("|");
    }

    function syncPreviewQueueOnEnter(prevStep = 1) {
      const planned = buildPlannedAssignments();
      if (planned.length === 0) return;
      const sig = getScheduleSignature();
      const scheduleChanged = scheduleDirty || prevStep === 3 || (lastScheduleSignature !== "" && sig !== lastScheduleSignature);

      if (batchItems.length === 0 || batchItems.every((it) => it.status === "pending")) {
        const editedByUid = new Map(
          batchItems
            .filter((it) => it._editedTitle || it._editedCaption || it._editedFilename || it._editedSched)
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
          if (prev._editedSched && !scheduleChanged) {
            item.scheduled_at = prev.scheduled_at;
            item._editedSched = true;
          }
          return item;
        });
        lastScheduleSignature = sig;
        scheduleDirty = false;
        renderBatchPreviewTable();
      } else if (scheduleChanged) {
        rescheduleBatchItemsFrom(startAtEl?.value || "");
      }
    }

    function goToBulkStep(step, skipSync = false) {
      const prevStep = currentStep;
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
      if (currentStep === 4 && !skipSync) {
        syncPreviewQueueOnEnter(prevStep);
      }
      if (currentStep === 4 && batchItems.length > 0) {
        verifyBatchMediaAvailability({ silent: true, force: true });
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

    function resolveBulkAccountMeta(acc) {
      const idStr = String(acc?.id || "");
      const provider = String(acc?.provider || "");
      const isGowa = idStr.startsWith("wa:")
        || idStr.startsWith("wa_nl:")
        || provider === "gowa_whatsapp"
        || provider === "gowa_whatsapp_newsletter";

      if (isGowa) {
        const isNl = idStr.startsWith("wa_nl:") || provider === "gowa_whatsapp_newsletter";
        return {
          tags: [{ key: "gowa", label: isNl ? "GOWA Channel" : "GOWA WA", status: acc?.status === "active" ? "active" : "expired" }],
          defaultRoute: "gowa",
          isDual: false
        };
      }

      const rawConns = Array.isArray(acc?.connections) ? acc.connections : [];
      const hasTebar = Boolean(acc?.has_tebar_connection) || rawConns.some((c) => c.key === "tebar");
      const hasAiograpi = Boolean(acc?.has_aiograpi_connection) || idStr.startsWith("ig_priv:") || provider === "aiograpi_instagram" || rawConns.some((c) => c.key === "aiograpi");
      const isDual = hasTebar && hasAiograpi;

      let tags = rawConns.length > 0 ? rawConns : [];
      if (tags.length === 0) {
        if (hasAiograpi) {
          tags = [{ key: "aiograpi", label: "Aiograpi", status: acc?.status === "active" ? "active" : "expired" }];
        } else {
          tags = [{ key: "tebar", label: "Tebar API", status: acc?.status === "active" ? "active" : "expired" }];
        }
      }

      let defaultRoute = "tebar";
      if (!hasTebar && hasAiograpi) {
        defaultRoute = "aiograpi";
      } else if (isDual && acc?.raw_status && acc.raw_status !== "active" && acc?.aiograpi_status === "active") {
        defaultRoute = "aiograpi";
      }

      return { tags, defaultRoute, isDual };
    }

    function getBulkAccountRoute(acc) {
      if (!acc) return "tebar";
      const meta = resolveBulkAccountMeta(acc);
      if (meta.isDual) {
        const chosen = selectedAccountRoutes.get(acc.id);
        if (chosen === "tebar" || chosen === "aiograpi") return chosen;
      }
      return meta.defaultRoute;
    }

    function renderConnectionPillBadge(tag, activeRoute = null, showState = true) {
      const key = String(tag?.key || "tebar").toLowerCase();
      const clsType = key === "aiograpi" ? "is-aiograpi" : (key === "gowa" ? "is-gowa" : "is-tebar");
      const isWarn = tag?.status && tag.status !== "active";
      const label = tag?.label || (key === "aiograpi" ? "Aiograpi" : (key === "gowa" ? "GOWA" : "Tebar API"));
      const isChosen = activeRoute && activeRoute === key;
      const suffix = showState && isWarn ? " (Reauth)" : (isChosen ? " ✓" : "");
      return `<span class="akun-conn-pill ${clsType} ${isWarn ? "is-warn" : ""}" style="margin:0;">${escapeHtml(label + suffix)}</span>`;
    }

    const platformMap = new Map();
    availAccounts.forEach((acc) => {
      if (!platformMap.has(acc.platform)) {
        platformMap.set(acc.platform, { key: acc.platform, label: acc.platform_label, css: acc.platform_css });
        selectedPlatforms.add(acc.platform);
      }
      if (!acc.is_expired) selectedAccountIds.add(acc.id);
      const meta = resolveBulkAccountMeta(acc);
      selectedAccountRoutes.set(acc.id, meta.defaultRoute);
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
              const meta = resolveBulkAccountMeta(acc);
              const activeRoute = getBulkAccountRoute(acc);
              const pillsHtml = meta.tags
                .map((tag) => renderConnectionPillBadge(tag, meta.isDual ? activeRoute : null, true))
                .join("");
              const routeSelectorHtml = meta.isDual
                ? `<select class="bulk-acc-route-select" data-bulk-route="${escapeHtml(acc.id)}" title="Pilih jalur posting untuk akun dual-koneksi ini">
                    <option value="tebar" ${activeRoute === "tebar" ? "selected" : ""}>Kirim: Tebar API</option>
                    <option value="aiograpi" ${activeRoute === "aiograpi" ? "selected" : ""}>Kirim: Aiograpi</option>
                  </select>`
                : "";
              return `
                <div class="target-account-pill bulk-acc-pill ${checked ? "checked" : ""}">
                  <label class="bulk-acc-pill-main">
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
                  </label>
                  <div class="bulk-acc-pill-foot">
                    <div class="akun-conn-pills" style="margin-top:0;">${pillsHtml}</div>
                    ${routeSelectorHtml}
                  </div>
                </div>`;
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

          accountsGridEl.querySelectorAll("[data-bulk-route]").forEach((sel) => {
            sel.addEventListener("click", (e) => e.stopPropagation());
            sel.addEventListener("change", () => {
              const accId = sel.getAttribute("data-bulk-route");
              if (!accId) return;
              selectedAccountRoutes.set(accId, sel.value);
              renderPlatformAndAccounts();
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
      const geminiStep3CountEl = document.getElementById("bulk-gemini-needed-count");
      if (geminiStep3CountEl) {
        geminiStep3CountEl.textContent = String(totalContents);
      }
      const geminiStep5CountEl = document.getElementById("bulk-step5-gemini-count");
      if (geminiStep5CountEl) {
        geminiStep5CountEl.textContent = String(totalContents);
      }
      const geminiHudCountEl = document.getElementById("bulk-hud-gemini-count");
      if (geminiHudCountEl) {
        geminiHudCountEl.textContent = String(totalContents);
      }

      const startAt = startAtEl?.value || "";
      const { minVal: intervalVal, maxVal: intervalMax, unit: intervalUnit, scope } = getIntervalRangeConfig();

      let finishNote = "";
      let endTimeShort = "";
      if (totalContents > 0 && startAt) {
        const lastSlot = perPlatDiff && scope === "per_platform"
          ? Math.max(0, rowCount - 1)
          : Math.max(0, totalContents - 1);
        const avgVal = (intervalVal + intervalMax) / 2;
        const endIso = buildScheduledIso(startAt, lastSlot, avgVal, intervalUnit);
        if (endIso) {
          const prefix = intervalMax > intervalVal ? "~" : "";
          finishNote = ` · Perkiraan selesai: ${prefix}${endIso.replace("T", " ")} WIB`;
          endTimeShort = `${prefix}${endIso.split("T")[1] || endIso}`;
        }
      }

      const imageModeVal = document.querySelector('input[name="bulk_image_mode"]:checked')?.value || "option_a";
      const imageModeShort = imageModeVal === "option_b" ? "Opsi B" : "Opsi A";
      const unitLabelShort = intervalUnit === "minutes" ? "mnt" : "jam";
      const intervalRangeShort = intervalMax > intervalVal
        ? `Antara ${intervalVal}–${intervalMax} ${unitLabelShort}`
        : `Per ${intervalVal} ${unitLabelShort}`;
      const intervalRangeFull = intervalMax > intervalVal
        ? `Antara ${intervalVal}–${intervalMax} ${intervalUnit === "minutes" ? "Menit" : "Jam"}`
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
        hudSchedEl.textContent = `${intervalRangeShort}${endTimeShort ? ` · Selesai ${endTimeShort}` : ""}`;
      }

      const sub1 = document.getElementById("hud-step-sub-1");
      const sub2 = document.getElementById("hud-step-sub-2");
      const sub3 = document.getElementById("hud-step-sub-3");
      const sub4 = document.getElementById("hud-step-sub-4");
      if (sub1) sub1.textContent = accs.length > 0 ? `${accs.length} akun dipilih` : "Belum dipilih";
      if (sub2) sub2.textContent = rowCount > 0 ? `${rowCount} variasi data` : "Belum ada data";
      if (sub3) sub3.textContent = intervalRangeFull;
      if (sub4) sub4.textContent = batchItems.length > 0 ? `${batchItems.length} item preview` : "Siap eksekusi";

      root.querySelector('[data-bulk-step-btn="1"]')?.classList.toggle("is-ready", accs.length > 0);
      root.querySelector('[data-bulk-step-btn="2"]')?.classList.toggle("is-ready", rowCount > 0);
      root.querySelector('[data-bulk-step-btn="3"]')?.classList.toggle("is-ready", Boolean(startAt));
      root.querySelector('[data-bulk-step-btn="4"]')?.classList.toggle("is-ready", batchItems.some((it) => hasAssignedImage(it)));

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
          const routeCounts = { tebar: 0, aiograpi: 0, gowa: 0 };
          accs.forEach((a) => {
            const r = getBulkAccountRoute(a);
            routeCounts[r] = (routeCounts[r] || 0) + 1;
          });
          const routeParts = [];
          if (routeCounts.tebar > 0) routeParts.push(`${routeCounts.tebar} Tebar API`);
          if (routeCounts.aiograpi > 0) routeParts.push(`${routeCounts.aiograpi} Aiograpi`);
          if (routeCounts.gowa > 0) routeParts.push(`${routeCounts.gowa} GOWA`);
          const routeNote = routeParts.length > 0 ? `<div style="margin-top:3px;font-size:11.5px;color:var(--muted-text);">Arah koneksi: ${escapeHtml(routeParts.join(" · "))}</div>` : "";
          if (perPlatDiff) {
            distSummaryEl.innerHTML = `<strong>Beda platform beda gambar:</strong> ${totalContents} gambar &amp; caption unik (${rowCount} data × ${platKeys.length} platform) ke: ${escapeHtml(platText)}.${routeNote}`;
          } else if (distMode === "round_robin_per_platform") {
            distSummaryEl.innerHTML = `<strong>Beda platform gambar sama:</strong> ${totalContents} gambar &amp; caption digenerate, tiap konten dipublish ke <strong>${platKeys.length} platform</strong> (${totalPublishTargets} target): ${escapeHtml(platText)}.${routeNote}`;
          } else {
            distSummaryEl.innerHTML = `<strong>${totalContents} gambar &amp; caption</strong> dibagi merata 1 per 1 (round-robin global) ke: ${escapeHtml(platText)}.${routeNote}`;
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

    function formatWibDatetimeLocal(ms) {
      const dt = new Date(ms);
      if (Number.isNaN(dt.getTime())) return "";
      const parts = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Jakarta",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        hour12: false
      }).formatToParts(dt);
      const map = {};
      parts.forEach((p) => { map[p.type] = p.value; });
      const hh = map.hour === "24" ? "00" : map.hour;
      return `${map.year}-${map.month}-${map.day}T${hh}:${map.minute}`;
    }

    function parseWibIsoMs(isoStr) {
      if (!isoStr || typeof isoStr !== "string") return NaN;
      const trimmed = isoStr.trim();
      if (trimmed === "") return NaN;
      const normalized = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(trimmed)
        ? `${trimmed}:00+07:00`
        : trimmed;
      return Date.parse(normalized);
    }

    function isPastSchedule(isoStr) {
      const ms = parseWibIsoMs(isoStr);
      if (Number.isNaN(ms)) return false;
      return ms <= Date.now();
    }

    function getIntervalRangeConfig() {
      const minVal = Math.max(1, Number(intervalValEl?.value || 1));
      const rawMax = Number(intervalMaxEl?.value || minVal);
      const maxVal = Number.isFinite(rawMax) && rawMax >= minVal ? rawMax : minVal;
      const unit = intervalUnitEl?.value || "hours";
      const scope = scheduleScopeEl?.value || "per_platform";
      return { minVal, maxVal, unit, scope };
    }

    function buildScheduledIso(baseStr, slotIndex, val, unit) {
      if (!baseStr) return "";
      const baseMs = parseWibIsoMs(baseStr);
      if (Number.isNaN(baseMs)) return baseStr;
      const addMs = Math.round(unit === "minutes" ? slotIndex * val * 60000 : slotIndex * val * 3600000);
      return formatWibDatetimeLocal(baseMs + addMs);
    }

    function buildScheduleSlotArray(baseStr, slotCount, minVal, maxVal, unit) {
      if (!baseStr || slotCount <= 0) return [];
      const baseMs = parseWibIsoMs(baseStr);
      if (Number.isNaN(baseMs)) {
        return Array.from({ length: slotCount }, () => baseStr);
      }
      const mult = unit === "minutes" ? 1 : 60;
      const minMinutes = Math.max(1, Math.round(minVal * mult));
      const maxMinutes = Math.max(minMinutes, Math.round(maxVal * mult));

      const slots = [formatWibDatetimeLocal(baseMs)];
      let cursorMs = baseMs;
      for (let s = 1; s < slotCount; s++) {
        const stepMinutes = maxMinutes > minMinutes
          ? minMinutes + Math.floor(Math.random() * (maxMinutes - minMinutes + 1))
          : minMinutes;
        cursorMs += stepMinutes * 60000;
        slots.push(formatWibDatetimeLocal(cursorMs));
      }
      return slots;
    }

    function rescheduleBatchItemsFrom(baseStartIso) {
      const { minVal, maxVal, unit, scope } = getIntervalRangeConfig();
      if (startAtEl && baseStartIso) {
        startAtEl.value = baseStartIso;
      }
      const activeStart = baseStartIso || startAtEl?.value || formatWibDatetimeLocal(Date.now() + 2 * 60000);
      const pendingItems = batchItems.filter((it) => it.status !== "published");
      if (pendingItems.length === 0) return;

      const distMode = distModeEl?.value || "round_robin_per_platform";
      const platImgMode = platformImageModeEl?.value || "same";
      const usePerPlatParallel = platImgMode === "different" && distMode !== "round_robin_global" && scope === "per_platform";

      if (usePerPlatParallel) {
        const perPlatIdx = {};
        let maxSlot = 0;
        const slotIndexForItem = new Map();
        pendingItems.forEach((it) => {
          const pKey = it.account?.platform || "default";
          const idx = perPlatIdx[pKey] || 0;
          perPlatIdx[pKey] = idx + 1;
          slotIndexForItem.set(it, idx);
          if (idx + 1 > maxSlot) maxSlot = idx + 1;
        });
        const slots = buildScheduleSlotArray(activeStart, Math.max(1, maxSlot), minVal, maxVal, unit);
        pendingItems.forEach((it) => {
          it.scheduled_at = slots[slotIndexForItem.get(it) || 0] || activeStart;
          it._editedSched = false;
        });
      } else {
        const slots = buildScheduleSlotArray(activeStart, pendingItems.length, minVal, maxVal, unit);
        pendingItems.forEach((it, idx) => {
          it.scheduled_at = slots[idx] || activeStart;
          it._editedSched = false;
        });
      }

      lastScheduleSignature = getScheduleSignature();
      scheduleDirty = false;
      updateDistributionSummary();
      renderBatchPreviewTable();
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
      const { minVal: intervalVal, maxVal: intervalMax, unit: intervalUnit, scope: scheduleScope } = getIntervalRangeConfig();

      const plan = [];
      if (accs.length === 0 || dataRows.length === 0) return plan;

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
        const slots = buildScheduleSlotArray(startAt, dataRows.length, intervalVal, intervalMax, intervalUnit);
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
            scheduled_at: slots[idx] || ""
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
        const totalSlots = scheduleScope === "per_platform" ? dataRows.length : dataRows.length * platformKeys.length;
        const slots = buildScheduleSlotArray(startAt, totalSlots, intervalVal, intervalMax, intervalUnit);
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
              scheduled_at: slots[slotIndex] || ""
            }));
          });
        });

        return plan;
      }

      const slots = buildScheduleSlotArray(startAt, dataRows.length, intervalVal, intervalMax, intervalUnit);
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
          scheduled_at: slots[rIdx] || ""
        }));
      });

      return plan;
    }

    function hasPublishablePayload(it) {
      return Boolean(it && it.status !== "published" && hasAssignedImage(it) && String(it.caption || "").trim() !== "");
    }

    function matchesBatchStatusFilter(it, filterKey) {
      if (filterKey === "all") return true;
      if (filterKey === "error") return it.status === "error" || it.status === "partial";
      if (filterKey === "pending") return it.status === "pending" || it.status === "generating";
      if (filterKey === "ready") return it.status === "ready";
      if (filterKey === "published") return it.status === "published" || it.status === "publishing";
      return true;
    }

    function renderBatchPreviewTable() {
      if (!previewTbody) return;
      if (batchItems.length === 0) {
        if (statusFilterBar) statusFilterBar.hidden = true;
        previewTbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:34px 16px;color:var(--muted-text);font-size:13px;">Siapkan akun, data kata kunci, dan jadwal, lalu klik <strong>Muat Daftar</strong> kemudian isi gambar lewat <strong>Upload Gambar Bulk</strong> atau <strong>Pilih dari Galeri</strong>.</td></tr>`;
        if (publishAllBtn) publishAllBtn.disabled = true;
        if (retryErrorsBtn) retryErrorsBtn.hidden = true;
        return;
      }

      const pendingCount = batchItems.filter((it) => it.status === "pending" || it.status === "generating").length;
      const readyCount = batchItems.filter((it) => it.status === "ready").length;
      const errorPartialItems = batchItems.filter((it) => it.status === "error" || it.status === "partial");
      const errorCount = errorPartialItems.length;
      const retryableErrorsCount = errorPartialItems.filter((it) => hasPublishablePayload(it)).length;
      const publishedCount = batchItems.filter((it) => it.status === "published").length;

      if (statusFilterBar) {
        statusFilterBar.hidden = false;
        const setTxt = (id, v) => {
          const el = document.getElementById(id);
          if (el) el.textContent = String(v);
        };
        setTxt("bulk-cnt-all", batchItems.length);
        setTxt("bulk-cnt-ready", readyCount);
        setTxt("bulk-cnt-error", errorCount);
        setTxt("bulk-cnt-pending", pendingCount);
        setTxt("bulk-cnt-published", publishedCount);
        document.querySelectorAll("[data-bulk-filter]").forEach((pill) => {
          pill.classList.toggle("is-active", pill.getAttribute("data-bulk-filter") === activeBatchStatusFilter);
        });
      }

      if (retryErrorsBtn) {
        retryErrorsBtn.hidden = retryableErrorsCount === 0;
        retryErrorsBtn.disabled = isBusy || retryableErrorsCount === 0;
        if (retryErrorsCountEl) retryErrorsCountEl.textContent = String(retryableErrorsCount);
      }

          const deletedMediaCount = batchItems.filter((it) => it.status !== "published" && !hasAssignedImage(it) && Boolean(it.media_deleted)).length;
          if (deletedMediaBanner && deletedMediaTextEl) {
            const showDel = deletedMediaCount > 0;
            deletedMediaBanner.hidden = !showDel;
            deletedMediaBanner.style.display = showDel ? "flex" : "none";
            if (showDel) {
              deletedMediaTextEl.innerHTML = `<strong>Deteksi Galeri:</strong> <strong>${deletedMediaCount}</strong> gambar pada draf ini telah dihapus dari <strong>Galeri</strong> dan otomatis dikembalikan ke status <strong>Menunggu Gambar</strong>. Silakan isi ulang lewat <em>Pilih dari Galeri</em>, <em>Upload Gambar Bulk</em>, atau <em>Google Canvas</em>.`;
            }
          }

          if (previewSub) {
        const extra = errorCount > 0 ? `, ${errorCount} error/sebagian` : "";
        previewSub.textContent = `${batchItems.length} item (${pendingCount} menunggu gambar, ${readyCount} siap jadwal, ${publishedCount} terjadwal${extra}).`;
      }
      if (publishAllBtn) {
        publishAllBtn.disabled = isBusy || readyCount === 0;
        publishAllBtn.textContent = publishedCount > 0 && readyCount > 0 && readyCount < batchItems.length
          ? `Jadwalkan Sisa (${readyCount})`
          : "Jadwalkan Semua";
      }

      const visibleItems = batchItems.filter((it) => matchesBatchStatusFilter(it, activeBatchStatusFilter));
      if (visibleItems.length === 0) {
        previewTbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:28px 16px;color:var(--muted-text);font-size:12.5px;">Tidak ada item pada filter status ini. Klik tab <strong>Semua</strong> untuk melihat seluruh antrean.</td></tr>`;
        closeRowActionMenu();
        return;
      }

      previewTbody.innerHTML = visibleItems
        .map((it) => {
          const isOpen = expandedRows.has(it.uid);
          const accsList = Array.isArray(it.accounts) && it.accounts.length > 0 ? it.accounts : [it.account];
          const acc = accsList[0];
          const singleRoute = getBulkAccountRoute(acc);
          const singleRouteBadge = renderConnectionPillBadge({
            key: singleRoute,
            label: singleRoute === "aiograpi" ? "Aiograpi" : (singleRoute === "gowa" ? "GOWA" : "Tebar API"),
            status: "active"
          }, null, false);
          const doneAccSet = new Set(Array.isArray(it.published_account_ids) ? it.published_account_ids.map(String) : []);
          const targetsHtml = accsList.length === 1
            ? `<div class="akun-cell">
                <div class="akun-avatar-wrap" style="width:30px;height:30px;">
                  <div class="akun-avatar" style="width:30px;height:30px;">
                    <img src="${escapeHtml(acc.avatar_url)}" alt="${escapeHtml(acc.display_name)}" onerror="this.onerror=null;this.src='${escapeHtml(acc.fallback_avatar)}';" />
                  </div>
                  <span class="avatar-platform-badge ${escapeHtml(acc.platform_css)}" style="width:14px;height:14px;">${platformIcon(acc.platform)}</span>
                </div>
                <div style="min-width:0;">
                  <div style="font-size:12.5px;font-weight:600;color:var(--foreground);white-space:nowrap;display:flex;align-items:center;gap:5px;">
                    <span>${escapeHtml(acc.display_name)}</span>
                    ${singleRouteBadge}
                  </div>
                  <div style="font-size:11px;color:var(--muted-text);">${escapeHtml(acc.platform_label)} · ${escapeHtml(acc.username)}</div>
                </div>
              </div>`
            : `<div style="display:flex;flex-direction:column;gap:4px;">
                <div style="font-size:11.5px;font-weight:600;color:var(--foreground);">${accsList.length} platform (1 konten serentak)</div>
                <div style="display:flex;flex-wrap:wrap;gap:4px;">
                  ${accsList.map((a) => {
                    const rKey = getBulkAccountRoute(a);
                    const rShort = rKey === "aiograpi" ? "Aiograpi" : (rKey === "gowa" ? "GOWA" : "Tebar");
                    const isDoneTarget = it.status === "published" || doneAccSet.has(String(a.id));
                    return `<span class="badge-type" style="font-size:10.5px;padding:1px 6px;${isDoneTarget ? "background:#ecfdf5;color:#047857;border-color:#a7f3d0;" : ""}">${isDoneTarget ? "✓ " : ""}${escapeHtml(a.platform_label)}: ${escapeHtml(a.display_name)} <span style="opacity:0.75;">(${escapeHtml(rShort)})</span></span>`;
                  }).join("")}
                </div>
              </div>`;
          const shortCaption = it.caption ? (it.caption.length > 72 ? `${it.caption.slice(0, 72)}...` : it.caption) : "Menunggu gambar...";
          const schedDisplay = it.scheduled_at ? it.scheduled_at.replace("T", " ") + " WIB" : "Langsung";
          const schedPastBadge = it.status !== "published" && isPastSchedule(it.scheduled_at)
            ? `<span class="badge-type" style="background:#fef3c7;color:#92400e;border-color:#fde68a;font-size:10px;padding:1px 6px;margin-left:4px;">Terlewat</span>`
            : "";

          const bulkErrIcon = it.error
            ? `<svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>`
            : "";
          const bulkErrAttrs = it.error
            ? ` has-detail" data-status-detail="${escapeHtml(it.error)}" data-status-title="Alasan Gagal Bulk Post" role="button" tabindex="0"`
            : `"`;

          let statusHtml = `<span class="badge-status info"><span class="dot"></span><span>Menunggu</span></span>`;
          if (it.status === "generating") statusHtml = `<span class="badge-status info"><span class="dot"></span><span>Generating...</span></span>`;
          else if (it.status === "ready") statusHtml = `<span class="badge-status connected"><span class="dot"></span><span>Siap</span></span>`;
          else if (it.status === "publishing") statusHtml = `<span class="badge-status warning"><span class="dot"></span><span>Mengirim...</span></span>`;
          else if (it.status === "published") statusHtml = `<span class="badge-status connected"><span class="dot"></span><span>Terjadwal &check;</span></span>`;
          else if (it.status === "partial") statusHtml = `<span class="badge-status warning${bulkErrAttrs}><span class="dot"></span><span>Sebagian</span>${bulkErrIcon}</span>`;
          else if (it.status === "error") statusHtml = `<span class="badge-status danger${bulkErrAttrs}><span class="dot"></span><span>Error</span>${bulkErrIcon}</span>`;
          else if (it.media_deleted && !hasAssignedImage(it)) {
            const delMsg = "Gambar sebelumnya dihapus dari Galeri. Isi ulang gambar lewat Upload Bulk, Pilih dari Galeri, atau Google Canvas.";
            statusHtml = `<span class="badge-status danger has-detail" data-status-detail="${escapeHtml(delMsg)}" data-status-title="Gambar Dihapus dari Galeri" role="button" tabindex="0"><span class="dot"></span><span>Gambar Dihapus</span><svg class="status-info-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg></span>`;
          }

          const thumbHtml = it.preview_url
            ? `<img src="${escapeHtml(it.preview_url)}" alt="${escapeHtml(it.filename)}" class="bulk-preview-thumb" data-bulk-img-uid="${escapeHtml(it.uid)}" />`
            : (it.media_deleted
                ? `<div class="bulk-preview-thumb" title="Gambar dihapus dari Galeri" style="display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#b91c1c;background:#fef2f2;border-color:#fecaca;">!</div>`
                : `<div class="bulk-preview-thumb" style="display:flex;align-items:center;justify-content:center;font-size:10px;color:var(--muted-text);background:var(--surface-subtle);">...</div>`);

          const summaryRow = `
            <tr class="bulk-summary-row ${isOpen ? "is-expanded" : ""}" data-row-toggle="${escapeHtml(it.uid)}">
              <td class="font-mono" style="font-size:12px;">
                <button type="button" class="bulk-collapse-toggle" data-toggle-detail="${escapeHtml(it.uid)}" aria-expanded="${isOpen ? "true" : "false"}" title="${isOpen ? "Tutup detail" : "Lihat detail"}">
                  <svg class="bulk-collapse-chevron" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                  <span>${it.index}</span>
                </button>
              </td>
              <td>${targetsHtml}</td>
              <td class="font-mono" style="font-size:11.5px;white-space:nowrap;">${escapeHtml(schedDisplay)}${schedPastBadge}</td>
              <td>
                <div style="display:flex;align-items:center;gap:8px;">
                  ${thumbHtml}
                  <div style="min-width:0;">
                    <div class="font-mono" style="font-size:11.5px;color:var(--foreground);max-width:155px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${escapeHtml(it.filename)}">${escapeHtml(it.filename || "-")}</div>
                    <div style="font-size:11px;color:var(--muted-text);">Kata kunci: ${escapeHtml(it.variables.keyword || "-")}</div>
                  </div>
                </div>
              </td>
              <td style="max-width:210px;font-size:12px;color:var(--body);">${escapeHtml(shortCaption)}</td>
              <td>${statusHtml}</td>
              <td style="text-align:right;white-space:nowrap;" data-no-row-toggle>
                <button type="button" class="btn-secondary bulk-action-dd-btn" data-bulk-action-trigger="${escapeHtml(it.uid)}" aria-haspopup="menu" aria-expanded="${openActionMenuUid === it.uid ? "true" : "false"}">
                  <span>Aksi</span>
                  <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
              </td>
            </tr>`;

          const lockEditAttr = it.status === "published" ? "disabled" : "";
          const lockBannerHtml = it.status === "published"
            ? `<div style="margin-top:8px;padding:7px 10px;border-radius:8px;background:#ecfdf5;border:1px solid #a7f3d0;color:#047857;font-size:11.5px;font-weight:600;">Sudah Terjadwal &amp; Terkunci${it.tebar_post_id ? ` (Post ID: ${escapeHtml(it.tebar_post_id)})` : (it.schedule_id ? ` (Jadwal #${escapeHtml(it.schedule_id)})` : "")}. Aman dari duplikasi.</div>`
            : (doneAccSet.size > 0 ? `<div style="margin-top:8px;padding:7px 10px;border-radius:8px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:11.5px;">Sebagian akun (${doneAccSet.size}/${accsList.length}) sudah terjadwal. Klik <strong>Jadwalkan Ulang</strong> untuk mengirim akun yang tersisa saja.</div>` : "");

          const detailRow = isOpen ? `
            <tr class="bulk-detail-row">
              <td colspan="7" style="padding:0;border-bottom:1px solid var(--border);">
                <div class="bulk-detail-card">
                  <div>
                    ${it.preview_url ? `<img src="${escapeHtml(it.preview_url)}" alt="Detail Gambar" class="bulk-detail-full-img" data-bulk-img-uid="${escapeHtml(it.uid)}" />` : `<div style="padding:24px;border:1px dashed ${it.media_deleted ? "#fca5a5" : "var(--border)"};border-radius:10px;text-align:center;font-size:12px;color:${it.media_deleted ? "#b91c1c" : "var(--muted-text)"};background:${it.media_deleted ? "#fef2f2" : "transparent"};">${it.media_deleted ? "Gambar sebelumnya dihapus dari Galeri. Silakan pilih/upload gambar baru." : "Gambar belum dipilih"}</div>`}
                    ${lockBannerHtml}
                    ${it.error ? `<div style="margin-top:8px;font-size:11.5px;color:#b91c1c;">${escapeHtml(it.error)}</div>` : ""}
                  </div>
                  <div style="display:flex;flex-direction:column;gap:10px;">
                    <div class="bulk-two-col">
                      <div class="field-group">
                        <label>Nama File Upload (?name=...)</label>
                        <input type="text" class="field-control font-mono" style="height:34px;font-size:12px;" data-edit-filename="${escapeHtml(it.uid)}" value="${escapeHtml(it.filename)}" ${lockEditAttr} />
                      </div>
                      <div class="field-group">
                        <label>Jadwal Terbit (WIB)</label>
                        <input type="datetime-local" class="field-control" style="height:34px;font-size:12px;" data-edit-sched="${escapeHtml(it.uid)}" value="${escapeHtml(it.scheduled_at)}" ${lockEditAttr} />
                      </div>
                    </div>
                    <div class="field-group">
                      <label>Judul (untuk YouTube / Pinterest / Hook)</label>
                      <input type="text" class="field-control" style="height:34px;font-size:12px;" data-edit-title="${escapeHtml(it.uid)}" value="${escapeHtml(it.title || "")}" ${lockEditAttr} />
                    </div>
                    <div class="field-group">
                      <label>Artikel / Caption + Hashtag Lengkap (Bisa Diedit Sebelum Jadwal)</label>
                      <textarea class="field-control textarea-control" style="min-height:96px;font-size:12.5px;" data-edit-caption="${escapeHtml(it.uid)}" ${lockEditAttr}>${escapeHtml(it.caption)}</textarea>
                    </div>
                  </div>
                </div>
              </td>
            </tr>` : "";

          return summaryRow + detailRow;
        })
        .join("");

      closeRowActionMenu();

      previewTbody.querySelectorAll("[data-row-toggle]").forEach((rowEl) => {
        rowEl.addEventListener("click", (e) => {
          if (e.target.closest("[data-no-row-toggle], [data-status-detail], button, a, input, textarea, select")) return;
          toggleBulkRowDetail(rowEl.getAttribute("data-row-toggle"));
        });
      });

      previewTbody.querySelectorAll("[data-toggle-detail]").forEach((btn) => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          toggleBulkRowDetail(btn.getAttribute("data-toggle-detail"));
        });
      });

      previewTbody.querySelectorAll("[data-bulk-action-trigger]").forEach((btn) => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          const uid = btn.getAttribute("data-bulk-action-trigger");
          if (openActionMenuUid === uid) {
            closeRowActionMenu();
          } else {
            openRowActionMenu(uid, btn);
          }
        });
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
          if (item) {
            item.scheduled_at = inp.value;
            item._editedSched = true;
          }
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

    function toggleBulkRowDetail(uid) {
      if (!uid) return;
      if (expandedRows.has(uid)) expandedRows.delete(uid);
      else expandedRows.add(uid);
      renderBatchPreviewTable();
    }

    function closeRowActionMenu() {
      openActionMenuUid = null;
      if (rowActionMenu) {
        rowActionMenu.hidden = true;
        rowActionMenu.innerHTML = "";
      }
      previewTbody?.querySelectorAll("[data-bulk-action-trigger]").forEach((b) => {
        b.setAttribute("aria-expanded", "false");
      });
    }

    async function handleBulkRowMenuAction(action, uid) {
      const item = batchItems.find((x) => x.uid === uid);
      if (!item) return;

      if (action === "toggle-detail") {
        toggleBulkRowDetail(uid);
        return;
      }
      if (isBusy || item.status === "published") return;

      if (action === "upload") {
        pendingSingleUploadUid = uid;
        manualSingleInput?.click();
        return;
      }

      if (action === "gallery") {
        if (!galleryPickerController) return;
        galleryPickerController.open({
          mode: "single",
          defaultUsage: "unused",
          inUseIds: getBatchInUseMediaAssetIds(),
          title: `Pilih Gambar Galeri — Item #${item.index}`,
          subtitle: `Pilih 1 gambar untuk akun ${item.account?.display_name || ""} (${item.variables?.keyword || "konten"})`,
          onConfirm: async (chosen) => {
            if (!chosen.length) return;
            await applyGallerySelectionToBatch(chosen, item.uid);
          }
        });
        return;
      }

      if (action === "publish") {
        showBulkError("");
        if (isPastSchedule(item.scheduled_at)) {
          const choice = await promptPastScheduleReschedule([item], item);
          if (choice.action === "cancel") return;
          item.scheduled_at = choice.startIso;
          renderBatchPreviewTable();
          if (choice.action === "adjust_only") {
            showToast(`Jadwal item #${item.index} disesuaikan ke ${choice.startIso.replace("T", " ")} WIB.`);
            return;
          }
        }

        isBusy = true;
        setProgress(true, `Mengunggah & menjadwalkan item #${item.index}...`, 0, 1);
        const ok = await publishSingleItem(item);
        const allDone = batchItems.length > 0 && batchItems.every((it) => it.status === "published");
        if (allDone) {
          await cleanupCompletedBulkDraft();
        } else {
          await saveBulkDraft({ silent: true });
        }
        setProgress(true, ok ? `Item #${item.index} berhasil dijadwalkan.` : `Gagal menjadwalkan item #${item.index}.`, 1, 1);
        if (ok) showToast(item.error ? `Item #${item.index} selesai dengan catatan: ${item.error}` : `Item #${item.index} berhasil dijadwalkan.`);
        else if (item.error) showBulkError(`Item #${item.index}: ${item.error}`);
        isBusy = false;
        renderBatchPreviewTable();
      }
    }

    function openRowActionMenu(uid, triggerBtn) {
      if (!rowActionMenu || !triggerBtn) return;
      const item = batchItems.find((x) => x.uid === uid);
      if (!item) return;

      openActionMenuUid = uid;
      previewTbody?.querySelectorAll("[data-bulk-action-trigger]").forEach((b) => {
        b.setAttribute("aria-expanded", b === triggerBtn ? "true" : "false");
      });

      const isOpen = expandedRows.has(uid);
      const isPending = item.status === "pending" || item.status === "error";
      const locked = isBusy || item.status === "published" || item.status === "partial";
      const canScheduleRow = hasPublishablePayload(item);
      const schedLabel = item.status === "error" || item.status === "partial" ? "Jadwalkan Ulang" : "Jadwalkan";

      rowActionMenu.innerHTML = `
        <button type="button" class="bulk-action-item" role="menuitem" data-menu-action="toggle-detail">
          <span>${isOpen ? "Tutup Detail" : "Lihat Detail"}</span>
        </button>
        <div class="bulk-action-divider"></div>
        <button type="button" class="bulk-action-item ${isPending && !canScheduleRow ? "is-primary" : ""}" role="menuitem" data-menu-action="upload" ${locked ? "disabled" : ""}>
          <span>Upload Gambar</span>
        </button>
        <button type="button" class="bulk-action-item" role="menuitem" data-menu-action="gallery" ${locked ? "disabled" : ""}>
          <span>Pilih dari Galeri</span>
        </button>
        ${canScheduleRow ? `
          <div class="bulk-action-divider"></div>
          <button type="button" class="bulk-action-item is-emerald" role="menuitem" data-menu-action="publish" ${isBusy ? "disabled" : ""}>
            <span>${schedLabel}</span>
          </button>
        ` : ""}
      `;

      rowActionMenu.querySelectorAll("[data-menu-action]").forEach((mBtn) => {
        mBtn.addEventListener("click", (e) => {
          e.stopPropagation();
          const act = mBtn.getAttribute("data-menu-action");
          closeRowActionMenu();
          handleBulkRowMenuAction(act, uid);
        });
      });

      rowActionMenu.hidden = false;
      const rect = triggerBtn.getBoundingClientRect();
      const menuRect = rowActionMenu.getBoundingClientRect();
      const spaceBelow = window.innerHeight - rect.bottom;
      const top = spaceBelow < menuRect.height + 12 && rect.top > menuRect.height + 12
        ? Math.max(8, rect.top - menuRect.height - 6)
        : Math.min(window.innerHeight - menuRect.height - 8, rect.bottom + 6);
      const left = Math.max(8, Math.min(window.innerWidth - menuRect.width - 8, rect.right - menuRect.width));

      rowActionMenu.style.top = `${top}px`;
      rowActionMenu.style.left = `${left}px`;
    }

    document.addEventListener("click", (e) => {
      if (openActionMenuUid && rowActionMenu && !rowActionMenu.contains(e.target) && !e.target.closest("[data-bulk-action-trigger]")) {
        closeRowActionMenu();
      }
    });
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && openActionMenuUid) closeRowActionMenu();
    });
    window.addEventListener("scroll", () => {
      if (openActionMenuUid) closeRowActionMenu();
    }, true);

    async function generateSingleItem(item, opts = {}) {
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

      const useAiText = typeof opts.useAiText === "boolean"
        ? opts.useAiText
        : Boolean(document.getElementById("bulk-use-ai-text")?.checked);
      const preserveExistingCopy = Boolean(opts.preserveExistingCopy && item.caption && String(item.caption).trim() !== "");

      const imageMode = document.querySelector('input[name="bulk_image_mode"]:checked')?.value || "option_a";
      const resolvedAssetId = item.asset_id || uploadedAssetInfo?.asset_id;
      const payloadBody = {
        asset_id: resolvedAssetId,
        media_asset_id: item.media_asset_id || null,
        reference_file: item.manual_file ? null : (uploadedAssetInfo?.reference_file || null),
        manual_file: item.manual_file || null,
        overlay_file: item.manual_file ? null : (uploadedAssetInfo?.overlay_file || null),
        index: item.index,
        platform: targetPlatformKey,
        variables: item.variables,
        title_template: pickedTitle,
        caption_prompt: pickedDesc || String(item.caption || "Konten"),
        hashtag_template: pickedHash,
        filename_prompt: tpl.filename || "",
        image_mode: imageMode,
        use_ai_text: useAiText,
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
          body: JSON.stringify(payloadBody)
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          item.status = "error";
          item.error = data?.error?.message || data?.message || `HTTP ${res.status}`;
        } else {
          item.status = "ready";
          item.media_deleted = false;
          item.media_asset_id = data.media_asset_id || item.media_asset_id || null;
          item.generated_file = data.generated_file;
          item.preview_url = data.preview_url;
          if (!item._editedFilename && data.filename) item.filename = data.filename;
          if (!preserveExistingCopy) {
            if (!item._editedTitle) item.title = data.title || item.title || "";
            item.hashtags = data.hashtags || item.hashtags || "";
            if (!item._editedCaption && data.caption) item.caption = data.caption;
          }
        }
      } catch (err) {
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

    distModeEl?.addEventListener("change", () => { scheduleDirty = true; updateDistributionSummary(); });
    platformImageModeEl?.addEventListener("change", () => { scheduleDirty = true; updateDistributionSummary(); });
    combineModeEl?.addEventListener("change", updateDistributionSummary);
    startAtEl?.addEventListener("input", () => { scheduleDirty = true; updateDistributionSummary(); });
    intervalValEl?.addEventListener("input", () => {
      scheduleDirty = true;
      if (intervalMaxEl && Number(intervalMaxEl.value || 1) < Number(intervalValEl.value || 1)) {
        intervalMaxEl.value = intervalValEl.value;
      }
      updateDistributionSummary();
    });
    intervalMaxEl?.addEventListener("input", () => { scheduleDirty = true; updateDistributionSummary(); });
    intervalUnitEl?.addEventListener("change", () => { scheduleDirty = true; updateDistributionSummary(); });
    scheduleScopeEl?.addEventListener("change", () => { scheduleDirty = true; updateDistributionSummary(); });
    recalcScheduleBtn?.addEventListener("click", () => {
      if (batchItems.length === 0) {
        updateDistributionSummary();
        showToast("Pengaturan interval diperbarui untuk daftar baru.");
        return;
      }
      const chosenStart = startAtEl?.value || formatWibDatetimeLocal(Date.now() + 2 * 60000);
      rescheduleBatchItemsFrom(chosenStart);
      showToast("Jadwal antrean berhasil dihitung ulang sesuai interval.");
    });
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
      if (!item || item.status === "published") return true;
      const itemAccs = Array.isArray(item.accounts) && item.accounts.length > 0 ? item.accounts : [item.account];
      const doneSet = new Set(Array.isArray(item.published_account_ids) ? item.published_account_ids.map(String) : []);
      const pendingAccs = doneSet.size > 0
        ? itemAccs.filter((a) => !doneSet.has(String(a.id)))
        : itemAccs;

      if (pendingAccs.length === 0) {
        item.status = "published";
        item.error = "";
        return true;
      }

      item.status = "publishing";
      renderBatchPreviewTable();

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
            media_asset_id: item.media_asset_id || null,
            generated_file: item.generated_file,
            filename: item.filename,
            title: item.title || null,
            caption: item.caption,
            keyword: item.variables?.keyword || item.variables?.kata_kunci || "",
            targets: pendingAccs.map((a) => ({
              account_id: a.id,
              platform: a.platform,
              publish_via: getBulkAccountRoute(a),
              platform_label: a.platform_label,
              account_name: a.display_name
            })),
            scheduled_at: item.scheduled_at || null
          })
        });
        const data = await res.json().catch(() => ({}));
        if (Array.isArray(data?.succeeded_account_ids)) {
          data.succeeded_account_ids.forEach((id) => doneSet.add(String(id)));
        } else if (res.ok && data?.ok) {
          pendingAccs.forEach((a) => doneSet.add(String(a.id)));
        }
        item.published_account_ids = Array.from(doneSet);
        if (data?.tebar_post_id) item.tebar_post_id = data.tebar_post_id;
        if (data?.schedule_id) item.schedule_id = data.schedule_id;

        const remainingAccs = itemAccs.filter((a) => !doneSet.has(String(a.id)));
        const partialMsgs = Array.isArray(data?.partial_errors) ? data.partial_errors.filter(Boolean) : [];

        if (res.ok && data?.ok && remainingAccs.length === 0) {
          item.status = "published";
          item.error = partialMsgs.join(" | ");
          item.published_at = new Date().toISOString();
          return true;
        }

        if (doneSet.size > 0 && remainingAccs.length > 0) {
          item.status = "partial";
          const remNames = remainingAccs.map((a) => a.display_name || a.id).join(", ");
          item.error = (partialMsgs.join(" | ") || data?.error?.message || "Sebagian target belum terjadwal.")
            + ` (Belum sukses: ${remNames})`;
          return false;
        }

        item.status = res.status === 404 ? (doneSet.size > 0 ? "partial" : "pending") : "error";
        if (res.status === 404 && String(data?.error?.message || "").toLowerCase().includes("tidak ditemukan")) {
          item.asset_id = "";
          item.manual_file = "";
          item.generated_file = "";
          item.media_asset_id = null;
          item.preview_url = "";
          item.media_deleted = true;
          item.error = doneSet.size > 0 ? "Gambar sebelumnya dihapus dari Galeri." : "";
          return false;
        }
        item.error = data?.error?.message || partialMsgs.join(" | ") || data?.message || `HTTP ${res.status}`;
        return false;
      } catch (err) {
        item.status = doneSet.size > 0 ? "partial" : "error";
        item.error = err.message;
        return false;
      }
    }

    async function uploadManualImagesFiles(files, sourceType) {
      const fd = new FormData();
      const chosenAssetId = manualAssetId || uploadedAssetInfo?.asset_id || "";
      if (chosenAssetId) fd.append("asset_id", chosenAssetId);
      fd.append("source_type", sourceType);
      Array.from(files).forEach((f) => fd.append("images[]", f));

      const res = await fetch(window.__TEBAR_BULK_UPLOAD_MANUAL_URL__, {
        method: "POST",
        headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
        body: fd
      });
      const data = await res.json();
      if (!res.ok || !data.ok) {
        throw new Error(data?.error?.message || data?.message || "Gagal mengunggah gambar manual.");
      }
      manualAssetId = data.asset_id;
      return data;
    }

    function applyMissingMediaUids(missingUids) {
      if (!Array.isArray(missingUids) || missingUids.length === 0) return 0;
      const missingSet = new Set(missingUids.map((u) => String(u)));
      let changed = 0;

      batchItems.forEach((it) => {
        if (!missingSet.has(String(it.uid || ""))) return;
        if (it.status === "published") return;
        const doneAccs = Array.isArray(it.published_account_ids) ? it.published_account_ids : [];
        it.asset_id = "";
        it.manual_file = "";
        it.generated_file = "";
        it.media_asset_id = null;
        it.preview_url = "";
        it.media_deleted = true;
        if (it.status === "partial" && doneAccs.length > 0) {
          it.status = "partial";
          it.error = "Gambar sebelumnya dihapus dari Galeri. Isi ulang gambar untuk akun tersisa.";
        } else {
          it.status = "pending";
          it.error = "";
        }
        changed++;
      });

      if (changed > 0) {
        renderBatchPreviewTable();
        updateCanvasModalCountsUI();
      }
      return changed;
    }

    async function verifyBatchMediaAvailability({ silent = true, force = false } = {}) {
      if (mediaVerifyInFlight) return 0;
      const now = Date.now();
      if (!force && now - lastMediaVerifyAt < 2500) return 0;

      const toCheck = batchItems.filter((it) => (
        it.status !== "published"
        && (Number(it.media_asset_id || 0) > 0 || (it.asset_id && (it.generated_file || it.manual_file)))
      ));
      if (toCheck.length === 0) return 0;

      mediaVerifyInFlight = true;
      lastMediaVerifyAt = now;
      try {
        const res = await fetch(window.__TEBAR_BULK_VERIFY_MEDIA_URL__ || "/api/bulk-posts/verify-media", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrfToken()
          },
          body: JSON.stringify({
            draft_id: currentBulkDraftId || null,
            items: toCheck.map((it) => ({
              uid: String(it.uid || ""),
              media_asset_id: Number(it.media_asset_id || 0) || null,
              asset_id: String(it.asset_id || ""),
              file: String(it.generated_file || it.manual_file || "")
            }))
          })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) return 0;
        const missingUids = Array.isArray(data.missing_uids) ? data.missing_uids : [];
        const changed = applyMissingMediaUids(missingUids);
        if (changed > 0) {
          if (currentBulkDraftId) {
            await saveBulkDraft({ silent: true });
          }
          if (!silent) {
            showToast(`${changed} gambar yang dihapus dari Galeri terdeteksi dan dikembalikan ke Menunggu Gambar.`);
          }
        }
        return changed;
      } catch {
        return 0;
      } finally {
        mediaVerifyInFlight = false;
      }
    }

    function hasAssignedImage(it) {
      return Boolean(it && (it.generated_file || it.manual_file));
    }

    function getBatchInUseMediaAssetIds() {
      return Array.from(new Set(
        batchItems
          .map((it) => Number(it.media_asset_id || 0))
          .filter((id) => id > 0)
      ));
    }

    function ensureBulkQueueReadyForMedia() {
      const accs = getSelectedTargetAccounts();
      if (accs.length === 0) {
        showBulkError("Pilih minimal 1 platform dan 1 akun tujuan di Langkah 1 terlebih dahulu.");
        return false;
      }
      if (getEffectiveDataRows().length === 0) {
        showBulkError("Isi minimal 1 baris kata kunci pada tabel Langkah 2.");
        return false;
      }
      if (batchItems.length === 0) {
        batchItems = buildPlannedAssignments();
        expandedRows.clear();
        renderBatchPreviewTable();
      }
      return true;
    }

    async function assignImagesToBatch(poolItems, options = {}) {
      const { targetUid = null, fallbackAssetId = null, fromZip = false, sourceLabel = "upload" } = options;
      if (!Array.isArray(poolItems) || poolItems.length === 0) {
        throw new Error("Tidak ada gambar yang tersedia untuk diterapkan.");
      }

      if (targetUid) {
        const item = batchItems.find((x) => x.uid === targetUid);
        if (!item) return;
        const picked = poolItems[0];
        item.asset_id = picked.asset_id || fallbackAssetId;
        item.manual_file = picked.stored_file;
        item.media_asset_id = picked.media_asset_id || null;
        item.generated_file = null;
        item.media_deleted = false;
        setProgress(true, `Menyiapkan gambar & rename untuk item #${item.index}...`, 0, 1);
        await generateSingleItem(item, { useAiText: false, preserveExistingCopy: true });
        if (item.status === "error" && item.error) {
          showBulkError(`Item #${item.index}: ${item.error}`);
        } else {
          showToast(`Gambar item #${item.index} diterapkan & direname (${item.filename}).`);
        }
        setProgress(true, `Gambar item #${item.index} siap.`, 1, 1);
        return;
      }

      const emptyQueue = batchItems.filter((it) => it.status !== "published" && !hasAssignedImage(it));
      if (emptyQueue.length === 0) {
        const msg = `Semua item sudah terisi gambar. ${poolItems.length} gambar tersimpan di Galeri (Belum Digunakan).`;
        setProgress(true, msg, 1, 1);
        showToast(msg);
        return;
      }

      const pool = [...poolItems];
      for (let k = pool.length - 1; k > 0; k--) {
        const j = Math.floor(Math.random() * (k + 1));
        [pool[k], pool[j]] = [pool[j], pool[k]];
      }

      // 1-to-1 assignment into empty items only (never overwrite existing images or duplicate when fewer images than content)
      const assignCount = Math.min(pool.length, emptyQueue.length);
      for (let i = 0; i < assignCount; i++) {
        const picked = pool[i];
        emptyQueue[i].asset_id = picked.asset_id || fallbackAssetId;
        emptyQueue[i].manual_file = picked.stored_file;
        emptyQueue[i].media_asset_id = picked.media_asset_id || null;
        emptyQueue[i].generated_file = null;
        emptyQueue[i].media_deleted = false;
        setProgress(true, `Menerapkan gambar & rename ${i + 1} dari ${assignCount}...`, i, assignCount);
        await generateSingleItem(emptyQueue[i], { useAiText: false, preserveExistingCopy: true });
        renderBatchPreviewTable();
      }

      const remainingEmpty = batchItems.filter((it) => it.status !== "published" && !hasAssignedImage(it)).length;
      const leftoverCount = Math.max(0, pool.length - assignCount);

      const parts = [`${assignCount} gambar diterapkan ke item kosong`];
      if (remainingEmpty > 0) parts.push(`${remainingEmpty} item masih kosong (bisa upload .ZIP / pilih galeri lagi)`);
      if (leftoverCount > 0) parts.push(`${leftoverCount} gambar lebihnya tersimpan di Galeri (Belum Digunakan)`);
      const prefix = fromZip ? "Ekstrak .ZIP" : (sourceLabel === "gallery" ? "Galeri" : "Upload bulk");
      const summaryMsg = `${prefix}: ${parts.join(" · ")}.`;

      setProgress(true, summaryMsg, assignCount, assignCount);
      await saveBulkDraft({ silent: true });
      showToast(summaryMsg);
    }

    async function applyGallerySelectionToBatch(chosenAssets, targetUid = null) {
      if (!ensureBulkQueueReadyForMedia()) return;
      showBulkError("");
      isBusy = true;
      setProgress(true, `Menyiapkan ${chosenAssets.length} gambar dari Galeri...`, 0, chosenAssets.length);

      try {
        const res = await fetch(window.__TEBAR_BULK_USE_GALLERY_URL__ || "/api/bulk-posts/use-gallery-images", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrfToken()
          },
          body: JSON.stringify({
            asset_id: manualAssetId || uploadedAssetInfo?.asset_id || null,
            media_asset_ids: chosenAssets.map((a) => a.id)
          })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          throw new Error(data?.error?.message || data?.message || "Gagal menyiapkan gambar dari galeri.");
        }
        if (data.asset_id && !manualAssetId) manualAssetId = data.asset_id;
        await assignImagesToBatch(data.items || [], {
          targetUid,
          fallbackAssetId: data.asset_id,
          fromZip: false,
          sourceLabel: "gallery"
        });
      } catch (err) {
        showBulkError(err.message);
        setProgress(false, "", 0, 0);
      } finally {
        isBusy = false;
        renderBatchPreviewTable();
      }
    }

    manualSingleInput?.addEventListener("change", async () => {
      const file = manualSingleInput.files?.[0];
      const targetUid = pendingSingleUploadUid;
      manualSingleInput.value = "";
      pendingSingleUploadUid = null;
      if (!file || !targetUid || isBusy) return;

      showBulkError("");
      isBusy = true;
      setProgress(true, `Mengunggah gambar satuan...`, 0, 1);

      try {
        const up = await uploadManualImagesFiles([file], "manual_single");
        const first = up.items?.[0];
        if (!first) throw new Error("Tidak ada gambar yang tersimpan.");
        await assignImagesToBatch([first], {
          targetUid,
          fallbackAssetId: up.asset_id,
          fromZip: false,
          sourceLabel: "upload"
        });
      } catch (err) {
        showBulkError(err.message);
        setProgress(false, "", 0, 0);
      } finally {
        isBusy = false;
        renderBatchPreviewTable();
      }
    });

    uploadBulkImagesBtn?.addEventListener("click", () => {
      if (isBusy) return;
      showBulkError("");
      if (!ensureBulkQueueReadyForMedia()) return;
      manualBulkInput?.click();
    });

    pickBulkGalleryBtn?.addEventListener("click", () => {
      if (isBusy || !galleryPickerController) return;
      showBulkError("");
      if (!ensureBulkQueueReadyForMedia()) return;
      const emptySlots = batchItems.filter((it) => it.status !== "published" && !hasAssignedImage(it)).length;
      galleryPickerController.open({
        mode: "multiple",
        defaultUsage: "unused",
        inUseIds: getBatchInUseMediaAssetIds(),
        emptySlots,
        limitToEmptySlots: true,
        title: "Pilih Gambar dari Galeri (Bulk)",
        subtitle: emptySlots > 0
          ? `Pilih hingga ${emptySlots} gambar dari galeri untuk mengisi ${emptySlots} item yang masih kosong`
          : "Semua item sudah memiliki gambar (Anda masih bisa memilih per baris lewat tombol Galeri)",
        onConfirm: async (chosen) => {
          if (!chosen.length) return;
          await applyGallerySelectionToBatch(chosen, null);
        }
      });
    });

    manualBulkInput?.addEventListener("change", async () => {
      const files = manualBulkInput.files;
      if (!files || files.length === 0 || isBusy) {
        manualBulkInput.value = "";
        return;
      }
      const chosenFiles = Array.from(files);
      manualBulkInput.value = "";

      showBulkError("");
      isBusy = true;

      try {
        if (!ensureBulkQueueReadyForMedia()) return;

        const hasZipFile = chosenFiles.some((f) => f.name.toLowerCase().endsWith(".zip") || f.type === "application/zip" || f.type === "application/x-zip-compressed");
        setProgress(
          true,
          hasZipFile
            ? `Mengunggah & mengekstrak ${chosenFiles.length} file .ZIP (semua gambar disimpan ke Galeri)...`
            : `Mengunggah ${chosenFiles.length} gambar (semua gambar disimpan ke Galeri)...`,
          0,
          batchItems.length
        );
        const up = await uploadManualImagesFiles(chosenFiles, (chosenFiles.length > 1 || hasZipFile) ? "manual_bulk" : "manual_single");
        const uploadedList = Array.isArray(up.items) ? [...up.items] : [];
        if (uploadedList.length === 0) throw new Error("Tidak ada gambar yang berhasil diupload.");

        await assignImagesToBatch(uploadedList, {
          targetUid: null,
          fallbackAssetId: up.asset_id,
          fromZip: Boolean(up.from_zip),
          sourceLabel: "upload"
        });
      } catch (err) {
        showBulkError(err.message);
        setProgress(false, "", 0, 0);
      } finally {
        isBusy = false;
        renderBatchPreviewTable();
      }
    });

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
      showToast(`${batchItems.length} item siap diisi gambar via Upload Bulk atau Galeri.`);
    });

    function promptPastScheduleReschedule(pastItems, singleItem = null) {
      return new Promise((resolve) => {
        const modal = document.getElementById("bulk-past-schedule-modal");
        const msgEl = document.getElementById("bulk-past-sched-message");
        const previewEl = document.getElementById("bulk-past-sched-preview");
        const closeBtn = document.getElementById("btn-close-past-sched");
        const cancelBtn = document.getElementById("btn-past-sched-cancel");
        const adjustBtn = document.getElementById("btn-past-sched-adjust-only");
        const startNowBtn = document.getElementById("btn-past-sched-start-now");

        const suggestedStartIso = formatWibDatetimeLocal(Date.now() + 2 * 60000);
        if (!modal) {
          resolve({ action: "start_now", startIso: suggestedStartIso });
          return;
        }

        const nowWibStr = formatWibDatetimeLocal(Date.now()).replace("T", " ");
        const earliestPast = pastItems
          .map((it) => it.scheduled_at)
          .filter(Boolean)
          .sort()[0] || "";
        const { minVal, maxVal, unit } = getIntervalRangeConfig();
        const unitLabel = unit === "minutes" ? "menit" : "jam";
        const intervalDesc = maxVal > minVal
          ? `interval acak antara ${minVal}–${maxVal} ${unitLabel}`
          : `interval tetap ${minVal} ${unitLabel}`;

        if (msgEl) {
          msgEl.innerHTML = singleItem
            ? `Jadwal untuk item <strong>#${singleItem.index}</strong> (<code>${escapeHtml((singleItem.scheduled_at || "").replace("T", " "))} WIB</code>) sudah melewati waktu sekarang (<code>${escapeHtml(nowWibStr)} WIB</code>).`
            : `Ditemukan <strong>${pastItems.length} jadwal</strong> yang sudah terlewat (mulai <code>${escapeHtml(earliestPast.replace("T", " "))} WIB</code>, sedangkan sekarang <code>${escapeHtml(nowWibStr)} WIB</code>).`;
        }
        if (previewEl) {
          previewEl.innerHTML = singleItem
            ? `Apakah Anda ingin mulai menjadwalkan item ini dari sekarang (<strong>${escapeHtml(suggestedStartIso.replace("T", " "))} WIB</strong>)?`
            : `Apakah Anda ingin menghitung ulang jadwal agar dimulai dari sekarang (<strong>${escapeHtml(suggestedStartIso.replace("T", " "))} WIB</strong>) dengan ${escapeHtml(intervalDesc)}?`;
        }

        const finish = (action) => {
          modal.classList.remove("open");
          closeBtn?.removeEventListener("click", onCancel);
          cancelBtn?.removeEventListener("click", onCancel);
          adjustBtn?.removeEventListener("click", onAdjust);
          startNowBtn?.removeEventListener("click", onStartNow);
          modal.removeEventListener("click", onBackdrop);
          resolve({ action, startIso: suggestedStartIso });
        };

        const onCancel = () => finish("cancel");
        const onAdjust = () => finish("adjust_only");
        const onStartNow = () => finish("start_now");
        const onBackdrop = (e) => { if (e.target === modal) finish("cancel"); };

        closeBtn?.addEventListener("click", onCancel);
        cancelBtn?.addEventListener("click", onCancel);
        adjustBtn?.addEventListener("click", onAdjust);
        startNowBtn?.addEventListener("click", onStartNow);
        modal.addEventListener("click", onBackdrop);
        modal.classList.add("open");
      });
    }

    async function runBulkPublishQueue(queueItems, queueLabel = "dijadwalkan") {
      if (!Array.isArray(queueItems) || queueItems.length === 0) return;

      const pastItems = queueItems.filter((it) => isPastSchedule(it.scheduled_at));
      if (pastItems.length > 0) {
        const choice = await promptPastScheduleReschedule(pastItems, null);
        if (choice.action === "cancel") return;
        rescheduleBatchItemsFrom(choice.startIso);
        if (choice.action === "adjust_only") {
          await saveBulkDraft({ silent: true });
          showToast(`Semua jadwal yang belum terbit diperbarui mulai dari ${choice.startIso.replace("T", " ")} WIB.`);
          return;
        }
      }

      isBusy = true;
      renderBatchPreviewTable();

      let successCount = 0;
      let failCount = 0;
      for (let i = 0; i < queueItems.length; i++) {
        const item = queueItems[i];
        const itemAccs = Array.isArray(item.accounts) && item.accounts.length > 0 ? item.accounts : [item.account];
        const targetLabel = itemAccs.length > 1 ? `${itemAccs.length} platform` : itemAccs[0].platform_label;
        setProgress(true, `Mengunggah & menjadwalkan ${i + 1} dari ${queueItems.length} (${targetLabel})...`, i, queueItems.length);
        if (await publishSingleItem(item)) successCount++;
        else failCount++;
        renderBatchPreviewTable();
        if ((i + 1) % 3 === 0 || i === queueItems.length - 1) {
          await saveBulkDraft({ silent: true });
        }
      }

      const allCompleted = batchItems.length > 0 && batchItems.every((it) => it.status === "published");
      let cleanedCompletedDraft = false;
      if (allCompleted) {
        cleanedCompletedDraft = await cleanupCompletedBulkDraft();
      }

      setProgress(
        true,
        failCount > 0
          ? `Selesai: ${successCount} berhasil ${queueLabel}, ${failCount} masih error/sebagian (progres tersimpan ke Draft).`
          : (cleanedCompletedDraft
              ? `Selesai: ${successCount}/${queueItems.length} post berhasil ${queueLabel} · Draft selesai otomatis dibersihkan.`
              : `Selesai: ${successCount}/${queueItems.length} post berhasil ${queueLabel}.`),
        queueItems.length,
        queueItems.length
      );
      if (failCount > 0) {
        showBulkError(`${failCount} item gagal atau sebagian terjadwal. Klik tab "Error / Sebagian" atau "Jadwalkan Ulang Error" setelah memperbaiki penyebabnya.`);
      }
      showToast(`${successCount} post berhasil ${queueLabel}${failCount > 0 ? ` · ${failCount} perlu ditinjau` : ""}.`);
      isBusy = false;
      renderBatchPreviewTable();
    }

    document.querySelectorAll("[data-bulk-filter]").forEach((pill) => {
      pill.addEventListener("click", () => {
        activeBatchStatusFilter = pill.getAttribute("data-bulk-filter") || "all";
        renderBatchPreviewTable();
      });
    });

    retryErrorsBtn?.addEventListener("click", async () => {
      if (isBusy) return;
      showBulkError("");
      await verifyBatchMediaAvailability({ silent: false, force: true });
      const retryQueue = batchItems.filter((it) => (it.status === "error" || it.status === "partial") && hasPublishablePayload(it));
      if (retryQueue.length === 0) {
        showBulkError("Tidak ada item Error / Sebagian yang memiliki gambar dan caption siap kirim.");
        return;
      }
      await runBulkPublishQueue(retryQueue, "dijadwalkan ulang");
    });

    publishAllBtn?.addEventListener("click", async () => {
      if (isBusy) return;
      showBulkError("");
      await verifyBatchMediaAvailability({ silent: false, force: true });
      const readyItems = batchItems.filter((it) => it.status === "ready");
      if (readyItems.length === 0) {
        showBulkError("Belum ada item berstatus Siap untuk dijadwalkan.");
        return;
      }
      await runBulkPublishQueue(readyItems, "dijadwalkan");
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

    function applyBulkDraft(draft, options = {}) {
      const asTemplateOnly = Boolean(options && options.asTemplateOnly);
      const p = draft?.payload || {};
      setActiveBulkDraftId(asTemplateOnly ? null : (draft?.id || null));

      selectedPlatforms.clear();
      (Array.isArray(p.selected_platforms) ? p.selected_platforms : []).forEach((pk) => selectedPlatforms.add(pk));
      selectedAccountIds.clear();
      (Array.isArray(p.selected_account_ids) ? p.selected_account_ids : []).forEach((aid) => {
        if (availAccounts.some((a) => a.id === aid)) selectedAccountIds.add(aid);
      });
      if (p.selected_account_routes && typeof p.selected_account_routes === "object") {
        Object.entries(p.selected_account_routes).forEach(([aid, rVal]) => {
          if (rVal === "tebar" || rVal === "aiograpi" || rVal === "gowa") {
            selectedAccountRoutes.set(aid, rVal);
          }
        });
      }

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
      if (intervalMaxEl) {
        intervalMaxEl.value = String(p.interval_max || p.interval_val || intervalValEl?.value || "1");
      }
      if (intervalUnitEl && p.interval_unit) intervalUnitEl.value = String(p.interval_unit);
      if (scheduleScopeEl && p.schedule_scope) scheduleScopeEl.value = String(p.schedule_scope);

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

      batchItems = asTemplateOnly
        ? []
        : (Array.isArray(p.batch_items) ? p.batch_items.map((it) => ({ ...it })) : []);
      if (asTemplateOnly) {
        batchItems.forEach(() => {});
        activeBatchStatusFilter = "all";
        activeCanvasNonce = "";
        canvasRecentUploads = [];
        canvasLiveSyncActive = false;
        if (autosaveIndicatorEl) {
          autosaveIndicatorEl.hidden = true;
          autosaveIndicatorEl.textContent = "";
        }
      } else {
        activeBatchStatusFilter = "all";
        activeCanvasNonce = String(p.canvas_nonce || "");
        canvasRecentUploads = Array.isArray(p.canvas_recent_uploads) ? p.canvas_recent_uploads.slice(0, 20) : [];
        const hasPendingForCanvas = batchItems.some((it) => it.status !== "published" && !hasAssignedImage(it));
        canvasLiveSyncActive = Boolean(activeCanvasNonce && (hasPendingForCanvas || canvasRecentUploads.length > 0));
      }
      expandedRows.clear();

      renderDynamicDataTable();
      renderTemplateTabsBar();
      syncTemplateInputsFromActiveTab();
      renderPlatformAndAccounts();
      renderBatchPreviewTable();
      updateCanvasModalCountsUI();
      if (canvasLiveSyncActive) {
        startCanvasPolling();
      } else {
        stopCanvasPolling();
      }
      if (asTemplateOnly) {
        goToBulkStep(1);
        showToast(`Setup draft #${draft.id} dimuat sebagai batch baru.`);
      } else {
        goToBulkStep(Math.min(totalSteps, Number(p.current_step) || (batchItems.length > 0 ? 4 : 1)), batchItems.length > 0);
        if (batchItems.length > 0) {
          verifyBatchMediaAvailability({ silent: true, force: true });
        }
        showToast(`Draft bulk #${draft.id} dimuat.`);
      }
    }

    async function cleanupCompletedBulkDraft() {
      if (!currentBulkDraftId) {
        if (autosaveIndicatorEl && batchItems.length > 0) {
          autosaveIndicatorEl.hidden = false;
          autosaveIndicatorEl.textContent = `✓ Semua ${batchItems.length}/${batchItems.length} item terjadwal`;
        }
        return false;
      }

      const deleteId = currentBulkDraftId;
      try {
        const res = await fetch(`${window.__TEBAR_DRAFTS_API__ || "/api/drafts"}/${encodeURIComponent(deleteId)}`, {
          method: "DELETE",
          headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() }
        });
        if (!res.ok) return false;
        setActiveBulkDraftId(null);
        await bulkDraftsModal.refreshCount();
        if (autosaveIndicatorEl) {
          autosaveIndicatorEl.hidden = false;
          autosaveIndicatorEl.textContent = `✓ Semua ${batchItems.length}/${batchItems.length} item terjadwal · Draft otomatis dibersihkan`;
        }
        return true;
      } catch {
        return false;
      }
    }

    const bulkDraftsModal = initLocalDraftsModal({
      openBtnId: "btn-bulk-drafts",
      modalId: "bulk-drafts-modal",
      listId: "bulk-drafts-list",
      closeBtnId: "btn-close-bulk-drafts",
      cancelBtnId: "btn-cancel-bulk-drafts",
      countElId: "bulk-drafts-count",
      kind: "bulk",
      onSelectDraft: applyBulkDraft,
      onReuseSetup: (draft) => applyBulkDraft(draft, { asTemplateOnly: true }),
      onDeletedDraft: (deletedId) => {
        if (currentBulkDraftId && Number(currentBulkDraftId) === Number(deletedId)) {
          setActiveBulkDraftId(null);
          if (autosaveIndicatorEl) {
            autosaveIndicatorEl.hidden = true;
            autosaveIndicatorEl.textContent = "";
          }
        }
      }
    });

    let saveDraftInFlight = null;

    async function saveBulkDraft(opts = {}) {
      const silent = Boolean(opts && opts.silent);
      const ensureRef = Boolean(opts && opts.ensureRef);
      if (!silent && isBusy) return null;
      if (saveDraftInFlight) return saveDraftInFlight;
      if (!silent) showBulkError("");

      const toggleBtns = (disabled) => {
        if (silent) return;
        if (saveBulkDraftBtn) saveBulkDraftBtn.disabled = disabled;
        if (saveBulkDraftStep5Btn) saveBulkDraftStep5Btn.disabled = disabled;
      };
      toggleBtns(true);

      const runner = (async () => {
        try {
          // Persist local reference image into bulk_assets if chosen in browser and not uploaded yet
          if ((!silent || ensureRef) && refFileObj && !uploadedAssetInfo) {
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
            status: it.status === "generating" || it.status === "publishing"
              ? (Array.isArray(it.published_account_ids) && it.published_account_ids.length > 0 ? "partial" : "pending")
              : it.status
          }));

          const payloadData = {
            current_step: currentStep,
            selected_platforms: Array.from(selectedPlatforms),
            selected_account_ids: Array.from(selectedAccountIds),
            selected_account_routes: Object.fromEntries(selectedAccountRoutes.entries()),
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
            canvas_nonce: activeCanvasNonce || undefined,
            canvas_recent_uploads: canvasRecentUploads.length > 0 ? canvasRecentUploads.slice(0, 20) : undefined,
            start_at: startAtEl?.value || "",
            interval_val: intervalValEl?.value || "1",
            interval_max: intervalMaxEl?.value || intervalValEl?.value || "1",
            interval_unit: intervalUnitEl?.value || "hours",
            schedule_scope: scheduleScopeEl?.value || "per_platform",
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
            if (!silent) showBulkError(data?.message || "Gagal menyimpan draft bulk lokal.");
            return null;
          }
          setActiveBulkDraftId(data.draft?.id || null);
          await bulkDraftsModal.refreshCount();

          if (autosaveIndicatorEl) {
            const hhmm = new Date().toLocaleTimeString("id-ID", { hour: "2-digit", minute: "2-digit", timeZone: "Asia/Jakarta" });
            autosaveIndicatorEl.hidden = false;
            autosaveIndicatorEl.textContent = `Draft #${data.draft?.id || currentBulkDraftId} · Tersimpan ${hhmm} WIB`;
          }
          if (!silent) showToast("Draft bulk post tersimpan di aplikasi.");
          return data.draft?.id || currentBulkDraftId || null;
        } catch (err) {
          if (!silent) showBulkError(`Gagal menyimpan draft bulk: ${err.message}`);
          return null;
        } finally {
          toggleBtns(false);
        }
      })();

      saveDraftInFlight = runner;
      try {
        return await runner;
      } finally {
        saveDraftInFlight = null;
      }
    }

    const canvasModal = document.getElementById("bulk-google-canvas-modal");
    const canvasShareUrlEl = document.getElementById("bulk-canvas-share-url");
    const canvasTokenInputEl = document.getElementById("bulk-canvas-token-input");
    const canvasDraftPillEl = document.getElementById("bulk-canvas-draft-pill");
    const canvasCountsTextEl = document.getElementById("bulk-canvas-counts-text");
    const canvasProgressPctEl = document.getElementById("bulk-canvas-progress-pct");
    const canvasProgressFillEl = document.getElementById("bulk-canvas-progress-fill");
    const canvasFeedCountEl = document.getElementById("bulk-canvas-feed-count");
    const canvasFeedListEl = document.getElementById("bulk-canvas-feed-list");
    const canvasLiveStripEl = document.getElementById("bulk-canvas-live-strip");
    const canvasLiveLabelEl = document.getElementById("bulk-canvas-live-label");
    const canvasLiveLatestEl = document.getElementById("bulk-canvas-live-latest");
    const canvasLiveFillEl = document.getElementById("bulk-canvas-live-fill");
    const canvasPromptTextEl = document.getElementById("bulk-canvas-prompt-text");
    const canvasSyncStatusEl = document.getElementById("bulk-canvas-sync-status");
    let canvasPollTimer = null;
    let activeCanvasNonce = "";
    let canvasRecentUploads = [];
    let canvasLiveSyncActive = false;

    function buildGoogleCanvasPrompt(canvasUrl, tokenValue = "") {
      return [
        "Tambahkan fitur integrasi TEBAR Bulk Post lewat Link Draft + Token ini di aplikasi Google Canvas:",
        `1. Sediakan input Link Draft Post TEBAR (nilai default: ${canvasUrl}) dan Token (${tokenValue || "otomatis dibaca dari parameter ?token="}).`,
        "2. Saat tombol \"Muat Post Belum Bergambar\" diklik, panggil fetch(linkUrl, { headers: { Accept: 'application/json' } }) (method GET).",
        "   Respons JSON berisi `response.token`, `response.upload_url`, `response.reference_image_url`, serta array `response.items` (khusus post yang belum punya gambar).",
        "3. Setiap item pada `response.items` berisi `item.uid`, `item.index`, `item.filename` (sudah sesuai Format Nama File Tab 2 TEBAR), `item.suggested_prompt`, `item.token`, dan `item.upload_url` (`.../posts/{uid}?token=...`).",
        "4. Generate gambar satu per satu secara bertahap untuk setiap post, lalu begitu 1 gambar selesai LANGSUNG upload menggunakan token yang sama ke masing-masing post:",
        "   POST item.upload_url || response.upload_url",
        "   Headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'Authorization': `Bearer ${item.token || response.token}` }",
        "   Body JSON: { \"token\": item.token || response.token, \"item_uid\": item.uid, \"index\": item.index, \"filename\": item.filename, \"image_base64\": dataUrl }",
        "5. Tampilkan bar progres (X / Y tersimpan), nama file `item.filename`, serta status per kartu (`Generating...` -> `Mengunggah ke Post #index...` -> `Tersimpan ✓`)."
      ].join("\n");
    }

    function renderCanvasFeedList() {
      if (canvasFeedCountEl) {
        canvasFeedCountEl.textContent = `${canvasRecentUploads.length} masuk`;
      }
      if (!canvasFeedListEl) return;
      if (canvasRecentUploads.length === 0) {
        canvasFeedListEl.innerHTML = `<div style="font-size:12px;color:var(--muted-text);padding:6px 0;">Menunggu gambar diunggah bertahap dari Google/Gemini Canvas...</div>`;
        return;
      }
      canvasFeedListEl.innerHTML = canvasRecentUploads.slice(0, 15).map((u) => `
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:6px 8px;border:1px solid var(--border-subtle);border-radius:8px;background:#f8fafc;">
          <div style="display:flex;align-items:center;gap:8px;min-width:0;">
            ${u.preview_url ? `<img src="${escapeHtml(u.preview_url)}" alt="${escapeHtml(u.filename || "")}" style="width:32px;height:32px;border-radius:6px;object-fit:cover;border:1px solid var(--border);flex-shrink:0;" />` : ""}
            <div style="min-width:0;">
              <div class="font-mono" style="font-size:11.5px;font-weight:600;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:340px;">#${escapeHtml(u.index || "-")} &middot; ${escapeHtml(u.filename || "-")}</div>
              <div style="font-size:10.5px;color:var(--muted-text);">${escapeHtml(u.uploaded_at_wib || "Baru masuk")}</div>
            </div>
          </div>
          <span class="badge-status connected" style="flex-shrink:0;font-size:10.5px;padding:2px 8px;"><span class="dot"></span><span>Draft &amp; Galeri &check;</span></span>
        </div>
      `).join("");
    }

    function updateCanvasModalCountsUI() {
      const total = batchItems.length;
      const missing = batchItems.filter((it) => it.status !== "published" && !hasAssignedImage(it)).length;
      const done = Math.max(0, total - missing);
      const ready = batchItems.filter((it) => it.status === "ready").length;
      const pct = total > 0 ? Math.round((done / total) * 100) : 0;

      if (canvasDraftPillEl) {
        canvasDraftPillEl.textContent = currentBulkDraftId ? `Draft #${currentBulkDraftId}` : "Draft #-";
      }
      if (canvasCountsTextEl) {
        canvasCountsTextEl.textContent = `${done} / ${total} konten terisi (${ready} siap jadwal, sisa ${missing} belum bergambar)`;
      }
      if (canvasProgressPctEl) {
        canvasProgressPctEl.textContent = `${pct}%`;
      }
      if (canvasProgressFillEl) {
        canvasProgressFillEl.style.width = `${pct}%`;
      }

      if (canvasLiveStripEl) {
        const showStrip = canvasLiveSyncActive && total > 0;
        canvasLiveStripEl.hidden = !showStrip;
        canvasLiveStripEl.style.display = showStrip ? "flex" : "none";
        if (showStrip) {
          if (canvasLiveLabelEl) {
            canvasLiveLabelEl.textContent = missing > 0
              ? `Upload Bertahap Google Canvas: ${done}/${total} konten terisi (${pct}%) — sisa ${missing} menunggu gambar`
              : `Upload Bertahap Google Canvas Selesai: ${done}/${total} konten siap dijadwalkan!`;
          }
          if (canvasLiveFillEl) {
            canvasLiveFillEl.style.width = `${pct}%`;
          }
          if (canvasLiveLatestEl) {
            const latest = canvasRecentUploads[0];
            canvasLiveLatestEl.textContent = latest?.filename ? `Terbaru: #${latest.index} ${latest.filename}` : "";
          }
        }
      }

      renderCanvasFeedList();
    }

    async function syncBatchImagesFromDraft(showFeedback = false) {
      if (!currentBulkDraftId) return 0;
      const draftBase = (window.__TEBAR_DRAFTS_API__ || "/api/drafts").replace(/\/$/, "");
      try {
        const res = await fetch(`${draftBase}/${currentBulkDraftId}`, { headers: { Accept: "application/json" } });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok || !data.draft?.payload) return 0;
        const serverPayload = data.draft.payload;
        if (serverPayload.canvas_nonce) activeCanvasNonce = String(serverPayload.canvas_nonce);
        if (Array.isArray(serverPayload.canvas_recent_uploads)) {
          canvasRecentUploads = serverPayload.canvas_recent_uploads.slice(0, 20);
        }
        const serverItems = Array.isArray(serverPayload.batch_items) ? serverPayload.batch_items : [];
        const byUid = new Map(serverItems.map((it) => [String(it.uid || ""), it]));
        let updatedCount = 0;

        batchItems.forEach((localIt) => {
          const remote = byUid.get(String(localIt.uid || ""));
          if (!remote) return;
          const remoteFile = remote.generated_file || remote.manual_file || "";
          const localFile = localIt.generated_file || localIt.manual_file || "";
          if (remoteFile !== "" && (remoteFile !== localFile || localIt.status !== remote.status)) {
            localIt.asset_id = remote.asset_id || localIt.asset_id;
            localIt.manual_file = remote.manual_file || remoteFile;
            localIt.generated_file = remote.generated_file || remoteFile;
            localIt.media_asset_id = remote.media_asset_id || localIt.media_asset_id;
            localIt.preview_url = remote.preview_url || localIt.preview_url;
            localIt.media_deleted = false;
            if (remote.filename && !localIt._editedFilename) localIt.filename = remote.filename;
            localIt.status = remote.status === "published" ? "published" : "ready";
            localIt.error = "";
            updatedCount++;
          }
        });

        if (updatedCount > 0) {
          renderBatchPreviewTable();
        }
        updateCanvasModalCountsUI();
        const stillMissing = batchItems.some((it) => it.status !== "published" && !hasAssignedImage(it));
        if (!stillMissing && !canvasModal?.classList.contains("open")) {
          stopCanvasPolling();
        }
        if (canvasSyncStatusEl) {
          const hhmm = new Date().toLocaleTimeString("id-ID", { hour: "2-digit", minute: "2-digit", second: "2-digit", timeZone: "Asia/Jakarta" });
          canvasSyncStatusEl.textContent = updatedCount > 0
            ? `${updatedCount} gambar baru disinkronkan (${hhmm} WIB)`
            : `Terakhir dicek ${hhmm} WIB · Auto-cek tiap 3 dtk`;
        }
        if (showFeedback) {
          showToast(updatedCount > 0
            ? `${updatedCount} gambar baru dari Google Canvas berhasil disinkronkan ke tabel.`
            : "Belum ada gambar baru dari Google Canvas.");
        }
        return updatedCount;
      } catch {
        return 0;
      }
    }

    function startCanvasPolling() {
      stopCanvasPolling();
      canvasPollTimer = setInterval(() => {
        const modalOpen = Boolean(canvasModal?.classList.contains("open"));
        const stillMissing = batchItems.some((it) => it.status !== "published" && !hasAssignedImage(it));
        if (modalOpen || (canvasLiveSyncActive && stillMissing)) {
          syncBatchImagesFromDraft(false);
        } else {
          stopCanvasPolling();
        }
      }, 3000);
    }

    function stopCanvasPolling() {
      if (canvasPollTimer) {
        clearInterval(canvasPollTimer);
        canvasPollTimer = null;
      }
    }

    function closeGoogleCanvasModal() {
      canvasModal?.classList.remove("open");
      const stillMissing = batchItems.some((it) => it.status !== "published" && !hasAssignedImage(it));
      if (!canvasLiveSyncActive || !stillMissing) {
        stopCanvasPolling();
      }
      updateCanvasModalCountsUI();
    }

    async function requestAndShowCanvasLink(regenerate = false) {
      if (isBusy) return;
      showBulkError("");
      if (!ensureBulkQueueReadyForMedia()) return;

      if (googleCanvasBtn) googleCanvasBtn.disabled = true;
      try {
        const draftId = await saveBulkDraft({ silent: true, ensureRef: true });
        if (!draftId) {
          showBulkError("Gagal menyimpan draft Bulk Post sebelum membuat link Google Canvas.");
          return;
        }

        const res = await fetch(window.__TEBAR_BULK_CANVAS_LINK_URL__ || "/api/bulk-posts/canvas-link", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": csrfToken()
          },
          body: JSON.stringify({ draft_id: draftId, regenerate })
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok || !data.canvas_url) {
          showBulkError(data?.message || data?.error?.message || "Gagal membuat link Google Canvas.");
          return;
        }

        if (data.token && String(data.token).includes("_")) {
          const parts = String(data.token).split("_");
          activeCanvasNonce = parts.slice(2).join("_");
        }
        canvasLiveSyncActive = true;
        if (canvasShareUrlEl) canvasShareUrlEl.value = data.canvas_url;
        if (canvasTokenInputEl) canvasTokenInputEl.value = data.token || "";
        if (canvasPromptTextEl) canvasPromptTextEl.value = buildGoogleCanvasPrompt(data.canvas_url, data.token || "");
        updateCanvasModalCountsUI();
        if (canvasSyncStatusEl) canvasSyncStatusEl.textContent = "Draft tersimpan · Auto-cek gambar baru aktif setiap 3 dtk";
        canvasModal?.classList.add("open");

        startCanvasPolling();
        await syncBatchImagesFromDraft(false);

        showToast(regenerate ? "Token & link baru Google Canvas dibuat." : "Draft tersimpan & link + token Google Canvas siap disalin.");
      } catch (err) {
        showBulkError(`Gagal menyiapkan link Google Canvas: ${err.message}`);
      } finally {
        if (googleCanvasBtn) googleCanvasBtn.disabled = false;
      }
    }

    googleCanvasBtn?.addEventListener("click", () => requestAndShowCanvasLink(false));
    document.getElementById("btn-bulk-canvas-reopen")?.addEventListener("click", () => requestAndShowCanvasLink(false));
    document.getElementById("btn-bulk-canvas-regen")?.addEventListener("click", () => requestAndShowCanvasLink(true));
    document.getElementById("btn-close-bulk-canvas-modal")?.addEventListener("click", closeGoogleCanvasModal);
    document.getElementById("btn-close-bulk-canvas-footer")?.addEventListener("click", closeGoogleCanvasModal);
    canvasModal?.addEventListener("click", (e) => {
      if (e.target === canvasModal) closeGoogleCanvasModal();
    });
    document.getElementById("btn-bulk-canvas-copy-url")?.addEventListener("click", async () => {
      const val = canvasShareUrlEl?.value || "";
      if (!val) return;
      await navigator.clipboard?.writeText(val);
      showToast("Link Google Canvas (dengan token) disalin ke clipboard.");
    });
    document.getElementById("btn-bulk-canvas-copy-token")?.addEventListener("click", async () => {
      const val = canvasTokenInputEl?.value || "";
      if (!val) return;
      await navigator.clipboard?.writeText(val);
      showToast("Token upload disalin ke clipboard.");
    });
    document.getElementById("btn-bulk-canvas-copy-prompt")?.addEventListener("click", async () => {
      const val = canvasPromptTextEl?.value || "";
      if (!val) return;
      await navigator.clipboard?.writeText(val);
      showToast("Prompt integrasi Google Canvas disalin.");
    });
    previewTbody?.addEventListener("error", (e) => {
      const img = e.target;
      if (!(img instanceof HTMLImageElement) || !img.hasAttribute("data-bulk-img-uid")) return;
      const uid = img.getAttribute("data-bulk-img-uid");
      if (uid) {
        applyMissingMediaUids([uid]);
        verifyBatchMediaAvailability({ silent: false, force: false });
      }
    }, true);

    document.getElementById("btn-dismiss-deleted-media-banner")?.addEventListener("click", () => {
      if (deletedMediaBanner) {
        deletedMediaBanner.hidden = true;
        deletedMediaBanner.style.display = "none";
      }
    });

    document.addEventListener("visibilitychange", () => {
      if (document.visibilityState === "visible" && currentStep === 4 && batchItems.length > 0) {
        verifyBatchMediaAvailability({ silent: false, force: false });
      }
    });

    window.addEventListener("focus", () => {
      if (currentStep === 4 && batchItems.length > 0) {
        verifyBatchMediaAvailability({ silent: false, force: false });
      }
    });

    document.getElementById("btn-bulk-canvas-sync")?.addEventListener("click", () => syncBatchImagesFromDraft(true));

    saveBulkDraftBtn?.addEventListener("click", () => saveBulkDraft({ silent: false }));
    saveBulkDraftStep5Btn?.addEventListener("click", () => saveBulkDraft({ silent: false }));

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

  function initStatusDetailPopover() {
    let popover = document.getElementById("status-detail-popover");
    if (!popover) {
      popover = document.createElement("div");
      popover.id = "status-detail-popover";
      popover.className = "status-detail-popover";
      popover.setAttribute("role", "tooltip");
      document.body.appendChild(popover);
    }

    let activeBadge = null;

    function hidePopover() {
      activeBadge = null;
      popover.classList.remove("visible");
    }

    function showPopover(badge) {
      const detail = badge?.getAttribute("data-status-detail");
      if (!detail) return;
      activeBadge = badge;
      popover.textContent = detail;
      popover.classList.add("visible");

      const rect = badge.getBoundingClientRect();
      const popWidth = popover.offsetWidth || 320;
      const popHeight = popover.offsetHeight || 80;
      const margin = 10;

      let left = rect.left;
      if (left + popWidth > window.innerWidth - margin) {
        left = window.innerWidth - popWidth - margin;
      }
      left = Math.max(margin, left);

      let top = rect.bottom + 8;
      if (top + popHeight > window.innerHeight - margin) {
        top = Math.max(margin, rect.top - popHeight - 8);
      }

      popover.style.left = `${left}px`;
      popover.style.top = `${top}px`;
    }

    function showStatusDetailModal(badge) {
      const detail = badge?.getAttribute("data-status-detail");
      if (!detail) return;
      hidePopover();
      const title = badge.getAttribute("data-status-title") || "Detail Status & Alasan Gagal";
      const isDanger = badge.classList.contains("danger");
      const isWarning = badge.classList.contains("warning");
      const boxBg = isDanger ? "#fef2f2" : (isWarning ? "#fffbeb" : "#f8fafc");
      const boxBorder = isDanger ? "#fecaca" : (isWarning ? "#fde68a" : "#e2e8f0");
      const boxColor = isDanger ? "#991b1b" : (isWarning ? "#92400e" : "#1e293b");

      const reloginUrl = badge.getAttribute("data-relogin-url") || "";
      const reloginHandle = badge.getAttribute("data-relogin-ig-handle") || "";
      const reloginSession = badge.getAttribute("data-relogin-ig-session") || "";
      const hasReloginAction = Boolean(reloginUrl || reloginSession || reloginHandle);

      if (typeof window.Swal !== "undefined") {
        window.Swal.fire({
          icon: isDanger ? "error" : (isWarning ? "warning" : "info"),
          title,
          html: `<div style="text-align:left;padding:12px 14px;border-radius:10px;background:${boxBg};border:1px solid ${boxBorder};color:${boxColor};font-size:13px;line-height:1.55;white-space:pre-wrap;word-break:break-word;max-height:360px;overflow-y:auto;">${escapeHtml(detail)}</div>`,
          showCancelButton: hasReloginAction,
          confirmButtonText: hasReloginAction ? "Login Ulang Instagram" : "Tutup",
          cancelButtonText: "Tutup",
          buttonsStyling: false,
          customClass: {
            popup: "tebar-swal-popup",
            title: "tebar-swal-title",
            htmlContainer: "tebar-swal-html",
            actions: "tebar-swal-actions",
            confirmButton: "btn-primary",
            cancelButton: "btn-secondary",
          },
        }).then((r) => {
          if (!r.isConfirmed || !hasReloginAction) return;
          if (typeof window.__TEBAR_OPEN_IG_RELOGIN__ === "function") {
            window.__TEBAR_OPEN_IG_RELOGIN__(reloginSession || reloginHandle);
          } else if (reloginUrl) {
            window.location.href = reloginUrl;
          }
        });
      }
    }

    document.addEventListener("mouseover", (e) => {
      const badge = e.target.closest?.("[data-status-detail]");
      if (badge) {
        if (badge !== activeBadge) showPopover(badge);
      } else if (activeBadge) {
        hidePopover();
      }
    });

    document.addEventListener("focusin", (e) => {
      const badge = e.target.closest?.("[data-status-detail]");
      if (badge) showPopover(badge);
    });

    document.addEventListener("focusout", (e) => {
      if (activeBadge && !e.relatedTarget?.closest?.("[data-status-detail]")) {
        hidePopover();
      }
    });

    document.addEventListener("click", (e) => {
      const badge = e.target.closest?.("[data-status-detail]");
      if (!badge) return;
      e.preventDefault();
      e.stopPropagation();
      showStatusDetailModal(badge);
    }, true);

    document.addEventListener("keydown", (e) => {
      if (e.key !== "Enter" && e.key !== " ") return;
      const badge = e.target.closest?.("[data-status-detail]");
      if (!badge) return;
      e.preventDefault();
      e.stopPropagation();
      showStatusDetailModal(badge);
    });

    window.addEventListener("scroll", hidePopover, true);
    window.addEventListener("resize", hidePopover);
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

  window.TebarApp = { showToast };

  document.addEventListener("DOMContentLoaded", () => {
    galleryPickerController = initGalleryPickerModal();
    window.TebarGalleryPicker = galleryPickerController;
    initStatusDetailPopover();
    initSidebarToggle();
    initWorkspaceUI();
    initConfigModal();
    initAkunPage();
    initPostsPage();
    initPostComposerPage();
    initBulkPostPage();
    if (window.__TEBAR_FLASH__) showToast(window.__TEBAR_FLASH__);
  });
})();
