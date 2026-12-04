/* ==========================================================================
   TEBAR App Logic — Shared Dataset, Matrix, Filters, Table Sort & CSV Export
   ========================================================================== */

(function () {
  "use strict";

  const STORAGE_KEY = "tebar_accounts_v2";

  const PLATFORMS = {
    Instagram: {
      cls: "plat-instagram",
      icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>'
    },
    TikTok: {
      cls: "plat-tiktok",
      icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/></svg>'
    },
    "X / Twitter": {
      cls: "plat-x",
      icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 4l16 16M20 4L4 20"/></svg>'
    },
    Facebook: {
      cls: "plat-facebook",
      icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>'
    },
    YouTube: {
      cls: "plat-youtube",
      icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="6 4 20 12 6 20 6 4" fill="currentColor" stroke="none"/></svg>'
    },
    Threads: {
      cls: "plat-threads",
      icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/></svg>'
    }
  };

  const STATUS_META = {
    terhubung: { label: "Terhubung", badgeCls: "connected", sqCls: "ok", order: 1 },
    reauth: { label: "Perlu Reauth", badgeCls: "warning", sqCls: "warn", order: 2 },
    terputus: { label: "Terputus", badgeCls: "offline", sqCls: "off", order: 3 }
  };

  const DEFAULT_ACCOUNTS = [
    {
      id: "acc-1",
      nama: "Tebar Official Media",
      username: "@tebar.official",
      platform: "Instagram",
      terhubungSejak: "2026-04-12T09:15:00",
      status: "terhubung",
      avatarBg: ["#1D4ED8", "#3B82F6"]
    },
    {
      id: "acc-2",
      nama: "Kabar Harian Nusantara",
      username: "@kabar.nusantara",
      platform: "TikTok",
      terhubungSejak: "2026-05-03T14:30:00",
      status: "terhubung",
      avatarBg: ["#0F172A", "#334155"]
    },
    {
      id: "acc-3",
      nama: "Raka Pratama",
      username: "@rakapratama_id",
      platform: "X / Twitter",
      terhubungSejak: "2026-06-18T11:05:00",
      status: "terhubung",
      avatarBg: ["#0369A1", "#0EA5E9"]
    },
    {
      id: "acc-4",
      nama: "Komunitas Agro Jogja",
      username: "@agrojoga.id",
      platform: "Facebook",
      terhubungSejak: "2026-03-22T08:40:00",
      status: "reauth",
      avatarBg: ["#15803D", "#22C55E"]
    },
    {
      id: "acc-5",
      nama: "Tebar Studio Kreatif",
      username: "@tebarstudio",
      platform: "Instagram",
      terhubungSejak: "2026-07-09T16:20:00",
      status: "terhubung",
      avatarBg: ["#7C3AED", "#A855F7"]
    },
    {
      id: "acc-6",
      nama: "Jelajah Kuliner DIY",
      username: "@kulinerdiy.tv",
      platform: "YouTube",
      terhubungSejak: "2026-02-14T10:00:00",
      status: "terhubung",
      avatarBg: ["#B91C1C", "#EF4444"]
    },
    {
      id: "acc-7",
      nama: "Dina Kartika",
      username: "@dinakartika",
      platform: "Threads",
      terhubungSejak: "2026-08-27T13:45:00",
      status: "terhubung",
      avatarBg: ["#4338CA", "#6366F1"]
    },
    {
      id: "acc-8",
      nama: "Promo Pasar Digital",
      username: "@pasardigital.id",
      platform: "TikTok",
      terhubungSejak: "2026-09-11T17:10:00",
      status: "reauth",
      avatarBg: ["#B45309", "#F59E0B"]
    },
    {
      id: "acc-9",
      nama: "Info Cuaca & Warga",
      username: "@infowarga.diy",
      platform: "X / Twitter",
      terhubungSejak: "2026-10-05T07:50:00",
      status: "terhubung",
      avatarBg: ["#0F766E", "#14B8A6"]
    },
    {
      id: "acc-10",
      nama: "Katalog Produk Lokal",
      username: "@produklokal.id",
      platform: "Instagram",
      terhubungSejak: "2026-10-29T12:15:00",
      status: "terputus",
      avatarBg: ["#475569", "#64748B"]
    },
    {
      id: "acc-11",
      nama: "Suara Komunitas",
      username: "@suarakomunitas",
      platform: "Facebook",
      terhubungSejak: "2026-11-12T15:00:00",
      status: "terhubung",
      avatarBg: ["#1E40AF", "#2563EB"]
    },
    {
      id: "acc-12",
      nama: "Tebar Clips Daily",
      username: "@tebarclips",
      platform: "TikTok",
      terhubungSejak: "2026-11-28T19:25:00",
      status: "terhubung",
      avatarBg: ["#BE185D", "#EC4899"]
    }
  ];

  let accounts = loadAccounts();
  let state = {
    search: "",
    platform: "all",
    status: "all",
    sortKey: "terhubungSejak",
    sortDir: "desc"
  };

  function loadAccounts() {
    try {
      const saved = localStorage.getItem(STORAGE_KEY);
      if (saved) {
        const parsed = JSON.parse(saved);
        if (Array.isArray(parsed) && parsed.length > 0) return parsed;
      }
    } catch (_) {}
    return DEFAULT_ACCOUNTS.slice();
  }

  function saveAccounts() {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(accounts));
    } catch (_) {}
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function makeAvatarDataUri(nama, colors) {
    const parts = nama.trim().split(/\s+/);
    const initials = (parts[0] ? parts[0][0] : "A") + (parts[1] ? parts[1][0] : "");
    const c1 = (colors && colors[0]) || "#1D4ED8";
    const c2 = (colors && colors[1]) || "#3B82F6";
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80">
      <defs>
        <linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%">
          <stop offset="0%" stop-color="${c1}"/>
          <stop offset="100%" stop-color="${c2}"/>
        </linearGradient>
      </defs>
      <rect width="80" height="80" rx="40" fill="url(#g)"/>
      <circle cx="40" cy="30" r="13" fill="rgba(255,255,255,0.22)"/>
      <path d="M18 68c4-13 14-18 22-18s18 5 22 18" fill="rgba(255,255,255,0.18)"/>
      <text x="40" y="47" text-anchor="middle" font-family="system-ui,sans-serif" font-size="24" font-weight="700" fill="#ffffff">${escapeHtml(initials.toUpperCase())}</text>
    </svg>`;
    return "data:image/svg+xml;utf8," + encodeURIComponent(svg);
  }

  function formatDateID(iso) {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return { dateStr: iso, relStr: "-" };
    const months = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
    const day = String(d.getDate()).padStart(2, "0");
    const mon = months[d.getMonth()];
    const yr = d.getFullYear();
    const hh = String(d.getHours()).padStart(2, "0");
    const mm = String(d.getMinutes()).padStart(2, "0");

    const now = new Date("2026-12-04T18:10:00");
    const diffDays = Math.max(0, Math.floor((now - d) / 86400000));
    let relStr = "Hari ini";
    if (diffDays >= 30) {
      relStr = `${Math.floor(diffDays / 30)} bulan lalu`;
    } else if (diffDays >= 7) {
      relStr = `${Math.floor(diffDays / 7)} minggu lalu`;
    } else if (diffDays > 0) {
      relStr = `${diffDays} hari lalu`;
    }
    return { dateStr: `${day} ${mon} ${yr} · ${hh}:${mm}`, relStr };
  }

  function renderAccountRow(acc, clickable) {
    const plat = PLATFORMS[acc.platform] || PLATFORMS.Instagram;
    const st = STATUS_META[acc.status] || STATUS_META.terhubung;
    const dt = formatDateID(acc.terhubungSejak);
    const avatarSrc = makeAvatarDataUri(acc.nama, acc.avatarBg);

    return `
      <tr ${clickable ? `data-account-id="${escapeHtml(acc.id)}" style="cursor:pointer;" title="Klik untuk ganti status koneksi"` : ""}>
        <td>
          <div class="akun-cell">
            <div class="akun-avatar">
              <img src="${avatarSrc}" alt="Avatar ${escapeHtml(acc.nama)}" />
            </div>
            <div class="akun-info">
              <span class="akun-name">${escapeHtml(acc.nama)}</span>
              <span class="akun-username">${escapeHtml(acc.username)}</span>
            </div>
          </div>
        </td>
        <td>
          <span class="platform-badge">
            <span class="platform-icon ${plat.cls}">${plat.icon}</span>
            <span>${escapeHtml(acc.platform)}</span>
          </span>
        </td>
        <td>
          <div class="connected-date">${escapeHtml(dt.dateStr)}</div>
          <div class="connected-ago">${escapeHtml(dt.relStr)}</div>
        </td>
        <td>
          <span class="badge-status ${st.badgeCls}">
            <span class="dot"></span>
            <span>${escapeHtml(st.label)}</span>
          </span>
        </td>
      </tr>
    `;
  }

  function renderMatrix(rowsEl, legendEl, subEl) {
    if (!rowsEl) return;
    const platformOrder = Object.keys(PLATFORMS);
    const connectedTotal = accounts.filter((a) => a.status === "terhubung").length;
    const reauthTotal = accounts.filter((a) => a.status === "reauth").length;
    const offTotal = accounts.filter((a) => a.status === "terputus").length;

    if (subEl) subEl.textContent = `${connectedTotal} terhubung · ${reauthTotal} reauth · ${offTotal} putus`;

    rowsEl.innerHTML = platformOrder
      .map((platName) => {
        const list = accounts.filter((a) => a.platform === platName);
        if (list.length === 0) return "";
        const okCount = list.filter((a) => a.status === "terhubung").length;
        const squares = list
          .map((a) => {
            const st = STATUS_META[a.status] || STATUS_META.terhubung;
            return `<span class="status-sq ${st.sqCls}" title="${escapeHtml(a.nama)} (${escapeHtml(st.label)})"></span>`;
          })
          .join("");
        const plat = PLATFORMS[platName];
        return `
          <div class="matrix-row">
            <div class="matrix-label">
              <span class="platform-icon ${plat.cls}">${plat.icon}</span>
              <span>${escapeHtml(platName)}</span>
            </div>
            <div class="matrix-squares">${squares}</div>
            <div class="matrix-count">${okCount}/${list.length}</div>
          </div>
        `;
      })
      .join("");

    if (legendEl) {
      legendEl.innerHTML = `
        <span class="legend-item"><span class="legend-sq" style="background:#22c55e;"></span>Terhubung</span>
        <span class="legend-item"><span class="legend-sq" style="background:#f59e0b;"></span>Perlu Reauth</span>
        <span class="legend-item"><span class="legend-sq" style="background:#64748b;"></span>Terputus</span>
      `;
    }
  }

  function updateGlobalCounts() {
    document.querySelectorAll("[data-total-accounts]").forEach((el) => {
      el.textContent = accounts.length;
    });
    const connected = accounts.filter((a) => a.status === "terhubung").length;
    const reauth = accounts.filter((a) => a.status === "reauth").length;
    const offline = accounts.filter((a) => a.status === "terputus").length;

    const headerText = document.getElementById("header-connected-text");
    if (headerText) headerText.textContent = `${connected} Koneksi terhubung`;

    const mobileText = document.getElementById("mobile-connected-text");
    if (mobileText) mobileText.textContent = `${connected} terhubung`;

    const ratioText = document.getElementById("section-ratio-text");
    if (ratioText) ratioText.textContent = `${connected}/${accounts.length} terhubung`;

    const pillCount = document.getElementById("table-count-pill");
    if (pillCount) pillCount.textContent = `${accounts.length} akun`;

    const heroSummary = document.getElementById("hero-connected-summary");
    if (heroSummary) heroSummary.textContent = `${connected}/${accounts.length} akun terhubung`;

    const kpiConn = document.getElementById("kpi-connected");
    if (kpiConn) kpiConn.innerHTML = `${connected}<span class="hero-kpi-unit">/ ${accounts.length}</span>`;
    const kpiReauth = document.getElementById("kpi-reauth");
    if (kpiReauth) kpiReauth.innerHTML = `${reauth}<span class="hero-kpi-unit">akun</span>`;
    const kpiOff = document.getElementById("kpi-offline");
    if (kpiOff) kpiOff.innerHTML = `${offline}<span class="hero-kpi-unit">akun</span>`;
  }

  /* ---------- Beranda Page Init ---------- */
  function initHomePage() {
    const matrixEl = document.getElementById("home-platform-matrix");
    const previewBody = document.getElementById("home-preview-tbody");
    if (!matrixEl && !previewBody) return;

    renderMatrix(
      matrixEl,
      document.getElementById("home-matrix-legend"),
      document.getElementById("matrix-subtitle")
    );

    if (previewBody) {
      const top5 = accounts
        .slice()
        .sort((a, b) => new Date(b.terhubungSejak) - new Date(a.terhubungSejak))
        .slice(0, 5);
      previewBody.innerHTML = top5.map((acc) => renderAccountRow(acc, false)).join("");
    }
  }

  /* ---------- /akun Page Init ---------- */
  function getFilteredSortedAccounts() {
    const q = state.search.trim().toLowerCase();
    const filtered = accounts.filter((acc) => {
      if (state.platform !== "all" && acc.platform !== state.platform) return false;
      if (state.status !== "all" && acc.status !== state.status) return false;
      if (q) {
        const hay = `${acc.nama} ${acc.username} ${acc.platform}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    filtered.sort((a, b) => {
      let cmp = 0;
      if (state.sortKey === "terhubungSejak") {
        cmp = new Date(a.terhubungSejak) - new Date(b.terhubungSejak);
      } else if (state.sortKey === "status") {
        cmp = (STATUS_META[a.status]?.order || 9) - (STATUS_META[b.status]?.order || 9);
      } else {
        cmp = String(a[state.sortKey] || "").localeCompare(String(b[state.sortKey] || ""), "id");
      }
      return state.sortDir === "asc" ? cmp : -cmp;
    });

    return filtered;
  }

  function renderPlatformPills() {
    const pillsEl = document.getElementById("platform-pills");
    if (!pillsEl) return;

    const counts = { all: accounts.length };
    Object.keys(PLATFORMS).forEach((p) => {
      counts[p] = accounts.filter((a) => a.platform === p).length;
    });

    const items = [{ key: "all", label: "Semua" }].concat(
      Object.keys(PLATFORMS).map((p) => ({ key: p, label: p }))
    );

    pillsEl.innerHTML = items
      .map((item) => {
        const active = state.platform === item.key ? "active" : "";
        return `
          <button type="button" class="seg-pill ${active}" data-platform="${escapeHtml(item.key)}">
            <span>${escapeHtml(item.label)}</span>
            <span class="pill-count">&middot; ${counts[item.key] || 0}</span>
          </button>
        `;
      })
      .join("");

    pillsEl.querySelectorAll(".seg-pill").forEach((btn) => {
      btn.addEventListener("click", () => {
        state.platform = btn.getAttribute("data-platform");
        renderPlatformPills();
        renderAccountsTable();
      });
    });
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
      tbody.innerHTML = list.map((acc) => renderAccountRow(acc, true)).join("");
    }

    const summary = document.getElementById("table-summary");
    if (summary) {
      summary.textContent = `Menampilkan ${list.length} dari ${accounts.length} akun · Klik header untuk mengurutkan, klik baris untuk ubah status`;
    }
    const footerCount = document.getElementById("table-footer-count");
    if (footerCount) {
      footerCount.textContent = `${list.length} dari ${accounts.length} akun ditampilkan`;
    }

    document.querySelectorAll("[data-sort-icon]").forEach((icon) => {
      const k = icon.getAttribute("data-sort-icon");
      icon.textContent = k === state.sortKey ? (state.sortDir === "asc" ? "↑" : "↓") : "↕";
    });

    tbody.querySelectorAll("tr[data-account-id]").forEach((row) => {
      row.addEventListener("click", () => {
        const id = row.getAttribute("data-account-id");
        const target = accounts.find((a) => a.id === id);
        if (!target) return;
        const cycle = ["terhubung", "reauth", "terputus"];
        const nextStatus = cycle[(cycle.indexOf(target.status) + 1) % cycle.length];
        target.status = nextStatus;
        saveAccounts();
        refreshAkunView();
        showToast(`${target.nama} diubah ke status ${STATUS_META[nextStatus].label}`);
      });
    });
  }

  function refreshAkunView() {
    updateGlobalCounts();
    renderPlatformPills();
    renderAccountsTable();
  }

  function initAkunPage() {
    const tbody = document.getElementById("accounts-tbody");
    if (!tbody) return;

    const params = new URLSearchParams(window.location.search);
    const statusParam = params.get("status");
    if (statusParam && (statusParam === "all" || STATUS_META[statusParam])) {
      state.status = statusParam;
    }

    const statusSelect = document.getElementById("status-filter");
    if (statusSelect) {
      statusSelect.value = state.status;
      statusSelect.addEventListener("change", () => {
        state.status = statusSelect.value;
        renderAccountsTable();
      });
    }

    const searchInput = document.getElementById("search-akun");
    if (searchInput) {
      searchInput.addEventListener("input", () => {
        state.search = searchInput.value;
        renderAccountsTable();
      });
    }

    document.querySelectorAll("th.sortable[data-sort]").forEach((th) => {
      th.addEventListener("click", () => {
        const key = th.getAttribute("data-sort");
        if (state.sortKey === key) {
          state.sortDir = state.sortDir === "asc" ? "desc" : "asc";
        } else {
          state.sortKey = key;
          state.sortDir = key === "terhubungSejak" ? "desc" : "asc";
        }
        renderAccountsTable();
      });
    });

    document.querySelectorAll("[data-quick-status]").forEach((el) => {
      el.addEventListener("click", (e) => {
        e.preventDefault();
        const st = el.getAttribute("data-quick-status");
        state.status = st;
        if (statusSelect) statusSelect.value = st;
        renderAccountsTable();
        showToast(`Filter status: ${STATUS_META[st]?.label || "Semua"}`);
      });
    });

    const handleSync = () => {
      const now = new Date();
      const hh = String(now.getHours()).padStart(2, "0");
      const mm = String(now.getMinutes()).padStart(2, "0");
      const ss = String(now.getSeconds()).padStart(2, "0");
      const updatedEl = document.getElementById("last-updated-label");
      if (updatedEl) updatedEl.textContent = `Diperbarui ${hh}:${mm}:${ss}`;
      const liveEl = document.getElementById("topbar-live-text");
      if (liveEl) liveEl.textContent = `Live · diperbarui ${hh}.${mm} WIB`;
      showToast("Sinkronisasi status koneksi selesai");
    };

    const syncBtn = document.getElementById("btn-sync-all");
    if (syncBtn) syncBtn.addEventListener("click", handleSync);
    const syncMobBtn = document.getElementById("btn-sync-mobile");
    if (syncMobBtn) syncMobBtn.addEventListener("click", handleSync);

    const modal = document.getElementById("connect-modal");
    const openBtns = [
      document.getElementById("btn-open-connect"),
      document.getElementById("btn-open-connect-mobile")
    ].filter(Boolean);
    const closeBtn = document.getElementById("btn-close-modal");
    const cancelBtn = document.getElementById("btn-cancel-modal");
    const form = document.getElementById("connect-form");

    const closeModal = () => modal && modal.classList.remove("open");
    openBtns.forEach((btn) => {
      btn.addEventListener("click", () => {
        if (!modal) return;
        modal.classList.add("open");
        const namaInput = document.getElementById("input-nama");
        if (namaInput) namaInput.focus();
      });
    });
    if (closeBtn) closeBtn.addEventListener("click", closeModal);
    if (cancelBtn) cancelBtn.addEventListener("click", closeModal);
    if (modal) {
      modal.addEventListener("click", (e) => {
        if (e.target === modal) closeModal();
      });
    }
    if (form) {
      form.addEventListener("submit", (e) => {
        e.preventDefault();
        const nama = document.getElementById("input-nama").value.trim();
        let username = document.getElementById("input-username").value.trim();
        const platform = document.getElementById("input-platform").value;
        const status = document.getElementById("input-status").value;
        if (!nama || !username) return;
        if (!username.startsWith("@")) username = "@" + username;

        const palettes = [
          ["#1D4ED8", "#3B82F6"],
          ["#0F766E", "#14B8A6"],
          ["#7C3AED", "#A855F7"],
          ["#B45309", "#F59E0B"],
          ["#15803D", "#22C55E"]
        ];
        const palette = palettes[accounts.length % palettes.length];

        accounts.unshift({
          id: "acc-" + Date.now(),
          nama,
          username,
          platform,
          terhubungSejak: new Date().toISOString().slice(0, 19),
          status,
          avatarBg: palette
        });
        saveAccounts();
        form.reset();
        closeModal();
        refreshAkunView();
        showToast(`Akun ${nama} berhasil ditambahkan`);
      });
    }

    refreshAkunView();
  }

  function exportCSV() {
    const list = document.getElementById("accounts-tbody") ? getFilteredSortedAccounts() : accounts;
    const header = ["Nama", "Username", "Platform", "Terhubung Sejak", "Status"];
    const rows = list.map((a) => [
      a.nama,
      a.username,
      a.platform,
      formatDateID(a.terhubungSejak).dateStr,
      STATUS_META[a.status]?.label || a.status
    ]);
    const csv = [header]
      .concat(rows)
      .map((cols) => cols.map((c) => `"${String(c).replace(/"/g, '""')}"`).join(","))
      .join("\n");

    const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = "daftar-akun-tebar.csv";
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
    showToast("File daftar-akun-tebar.csv diunduh");
  }

  let toastTimer = null;
  function showToast(msg) {
    const el = document.getElementById("app-toast");
    if (!el) return;
    el.textContent = msg;
    el.classList.add("show");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove("show"), 2600);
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

  window.TebarApp = { showToast, exportCSV };

  document.addEventListener("DOMContentLoaded", () => {
    initSidebarToggle();
    updateGlobalCounts();
    initHomePage();
    initAkunPage();
  });
})();
