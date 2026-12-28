(() => {
  const RESERVED = new Set([
    "explore", "reels", "reel", "p", "tv", "stories", "direct", "accounts",
    "about", "legal", "privacy", "terms", "developer", "api", "directory",
    "nametag", "challenge", "session", "emails", "qr", "your_activity"
  ]);

  const els = {
    connBadge: document.getElementById("conn-badge"),
    connDot: document.getElementById("conn-dot"),
    selWs: document.getElementById("sel-workspace"),
    selGroup: document.getElementById("sel-group"),
    btnToggleNewGroup: document.getElementById("btn-toggle-new-group"),
    newGroupBox: document.getElementById("new-group-box"),
    newGroupInput: document.getElementById("input-new-group-name"),
    btnCreateGroup: document.getElementById("btn-create-group"),
    banner: document.getElementById("status-banner"),
    apCard: document.getElementById("active-profile-card"),
    apUser: document.getElementById("ap-username"),
    apFull: document.getElementById("ap-fullname"),
    btnSaveActive: document.getElementById("btn-save-active-profile"),
    btnScanTab: document.getElementById("btn-scan-tab"),
    btnScanAll: document.getElementById("btn-scan-all"),
    btnScanNone: document.getElementById("btn-scan-none"),
    scanFilter: document.getElementById("scan-filter"),
    scanList: document.getElementById("scan-list"),
    scanCountLabel: document.getElementById("scan-count-label"),
    btnSubmitScan: document.getElementById("btn-submit-scan"),
    bulkTa: document.getElementById("bulk-textarea"),
    bulkParsedLabel: document.getElementById("bulk-parsed-label"),
    btnSubmitBulk: document.getElementById("btn-submit-bulk"),
    cfgServer: document.getElementById("cfg-server-url"),
    cfgToken: document.getElementById("cfg-token"),
    btnSaveConnect: document.getElementById("btn-save-connect")
  };

  let activeProfile = null;
  let scannedCandidates = [];
  let cachedGroups = [];

  function esc(s) {
    return String(s ?? "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }

  function showBanner(msg, isErr = false) {
    if (!msg) {
      els.banner.hidden = true;
      return;
    }
    els.banner.textContent = msg;
    els.banner.className = `banner ${isErr ? "is-err" : "is-ok"}`;
    els.banner.hidden = false;
  }

  function switchTab(name) {
    document.querySelectorAll(".tab-btn").forEach((b) => {
      b.classList.toggle("active", b.dataset.tab === name);
    });
    document.querySelectorAll(".tab-panel").forEach((p) => {
      const active = p.id === `panel-${name}`;
      p.classList.toggle("active", active);
      p.hidden = !active;
    });
  }

  document.querySelectorAll(".tab-btn").forEach((b) => {
    b.addEventListener("click", () => switchTab(b.dataset.tab));
  });

  function sendBg(payload) {
    return new Promise((resolve) => {
      chrome.runtime.sendMessage(payload, (resp) => {
        if (chrome.runtime.lastError) {
          resolve({ ok: false, error: chrome.runtime.lastError.message });
        } else {
          resolve(resp || { ok: false, error: "Tidak ada respons." });
        }
      });
    });
  }

  function parseBulkUsernames(raw) {
    const tokens = String(raw || "").split(/[\r\n,;\s]+/);
    const seen = new Set();
    const list = [];

    for (const tok of tokens) {
      const t = tok.trim();
      if (!t) continue;
      let uname = "";
      const urlMatch = t.match(/(?:https?:\/\/)?(?:www\.)?instagram\.com\/([^/?#]+)/i);
      if (urlMatch) {
        uname = urlMatch[1];
      } else {
        uname = t;
      }
      uname = uname.replace(/^@+/, "").split(/[/?#]/)[0].toLowerCase();
      if (!uname || RESERVED.has(uname) || !/^[a-z0-9._]{1,30}$/.test(uname) || seen.has(uname)) {
        continue;
      }
      seen.add(uname);
      list.push(uname);
    }
    return list;
  }

  function renderGroupsDropdown(preferredGroupId = "") {
    const wsId = els.selWs.value;
    const filtered = wsId
      ? cachedGroups.filter((g) => String(g.workspace_id || "") === wsId || !g.workspace_id)
      : cachedGroups;

    if (filtered.length === 0) {
      els.selGroup.innerHTML = `<option value="">-- Belum ada grup (klik + Grup Baru) --</option>`;
      return;
    }

    els.selGroup.innerHTML = filtered
      .map((g) => `<option value="${esc(g.id)}">${esc(g.name)} (${g.selected_count ?? 0} target)</option>`)
      .join("");

    const match = filtered.find((g) => String(g.id) === String(preferredGroupId));
    els.selGroup.value = match ? String(match.id) : String(filtered[0].id);
    const activeOpt = els.selGroup.selectedOptions?.[0];
    chrome.storage.local.set({
      groupId: els.selGroup.value,
      groupName: activeOpt ? activeOpt.textContent.replace(/\s*\(\d+\s+target\)\s*$/i, "").trim() : ""
    });
  }

  async function refreshContext(override = null) {
    const res = await sendBg({
      type: "TEBAR_API_CALL",
      method: "GET",
      path: "/api/ext/dm/context",
      override
    });

    if (!res.ok) {
      els.connDot.classList.remove("ok");
      els.connBadge.textContent = "Koneksi gagal / belum diatur";
      throw new Error(res.error);
    }

    const d = res.data;
    els.connDot.classList.add("ok");
    els.connBadge.textContent = `${d.user?.name || "Terhubung"} · ${d.token_name || "Token"}`;

    const stored = await chrome.storage.local.get({ workspaceId: "", groupId: "" });
    const workspaces = Array.isArray(d.workspaces) ? d.workspaces : [];
    els.selWs.innerHTML = `<option value="">Semua Workspace</option>` + workspaces
      .map((w) => `<option value="${esc(w.id)}">${esc(w.name)}</option>`)
      .join("");
    if (stored.workspaceId && workspaces.some((w) => String(w.id) === String(stored.workspaceId))) {
      els.selWs.value = String(stored.workspaceId);
    }

    cachedGroups = Array.isArray(d.groups) ? d.groups : [];
    renderGroupsDropdown(stored.groupId);
  }

  function updateScanControls() {
    const chosen = scannedCandidates.filter((c) => c.is_selected).length;
    els.scanCountLabel.textContent = `${chosen} dari ${scannedCandidates.length} dipilih`;
    els.btnSubmitScan.disabled = chosen === 0 || !els.selGroup.value;
  }

  function renderScannedList() {
    const q = (els.scanFilter.value || "").trim().toLowerCase();
    const visible = scannedCandidates
      .map((c, idx) => ({ c, idx }))
      .filter(({ c }) => !q || c.username.toLowerCase().includes(q) || String(c.full_name || "").toLowerCase().includes(q));

    if (scannedCandidates.length === 0) {
      els.scanList.innerHTML = `<div class="empty-note">Belum ada hasil scan. Buka halaman Instagram lalu klik <strong>Scan Akun di Halaman IG</strong>.</div>`;
      updateScanControls();
      return;
    }

    if (visible.length === 0) {
      els.scanList.innerHTML = `<div class="empty-note">Tidak ada username yang cocok dengan filter.</div>`;
      updateScanControls();
      return;
    }

    els.scanList.innerHTML = visible.map(({ c, idx }) => `
      <label class="cand-row">
        <input type="checkbox" class="scan-cb" data-idx="${idx}" ${c.is_selected ? "checked" : ""} />
        <div class="cand-meta">
          <div class="cand-user">@${esc(c.username)}</div>
          ${c.full_name ? `<div class="cand-name">${esc(c.full_name)}</div>` : ""}
        </div>
      </label>
    `).join("");

    els.scanList.querySelectorAll(".scan-cb").forEach((cb) => {
      cb.addEventListener("change", () => {
        const i = Number(cb.dataset.idx);
        if (scannedCandidates[i]) scannedCandidates[i].is_selected = cb.checked;
        updateScanControls();
      });
    });

    updateScanControls();
  }

  async function inspectActiveInstagramTab(autoPopulateScan = false) {
    try {
      const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
      if (!tab?.id || !tab.url || !/instagram\.com/i.test(tab.url)) {
        els.apCard.hidden = true;
        return;
      }

      let resp = await new Promise((resolve) => {
        chrome.tabs.sendMessage(tab.id, { type: "TEBAR_EXTRACT_PAGE" }, (r) => {
          if (chrome.runtime.lastError) resolve(null);
          else resolve(r);
        });
      });

      if (!resp) {
        await chrome.scripting.executeScript({ target: { tabId: tab.id }, files: ["content.js"] }).catch(() => {});
        resp = await new Promise((resolve) => {
          chrome.tabs.sendMessage(tab.id, { type: "TEBAR_EXTRACT_PAGE" }, (r) => {
            if (chrome.runtime.lastError) resolve(null);
            else resolve(r);
          });
        });
      }

      if (!resp?.ok) return;

      activeProfile = resp.activeProfile || null;
      if (activeProfile) {
        els.apCard.hidden = false;
        els.apUser.textContent = `@${activeProfile.username}`;
        els.apFull.textContent = activeProfile.full_name || "Profil Instagram aktif";
      } else {
        els.apCard.hidden = true;
      }

      if (autoPopulateScan) {
        const rawList = Array.isArray(resp.candidates) ? resp.candidates : [];
        scannedCandidates = rawList.map((c) => ({ ...c, is_selected: true }));
        renderScannedList();
        if (scannedCandidates.length === 0) {
          showBanner("Tidak ditemukan link @username lain di tampilan saat ini. Scroll daftar lalu klik Scan lagi.", true);
        } else {
          showBanner(`${scannedCandidates.length} akun ditemukan di halaman Instagram ini.`, false);
        }
      }
    } catch (_) {}
  }

  els.selWs.addEventListener("change", () => {
    chrome.storage.local.set({ workspaceId: els.selWs.value });
    renderGroupsDropdown();
    updateScanControls();
    updateBulkState();
  });

  els.selGroup.addEventListener("change", () => {
    const activeOpt = els.selGroup.selectedOptions?.[0];
    chrome.storage.local.set({
      groupId: els.selGroup.value,
      groupName: activeOpt ? activeOpt.textContent.replace(/\s*\(\d+\s+target\)\s*$/i, "").trim() : ""
    });
    updateScanControls();
    updateBulkState();
  });

  els.btnToggleNewGroup.addEventListener("click", () => {
    els.newGroupBox.hidden = !els.newGroupBox.hidden;
    if (!els.newGroupBox.hidden) els.newGroupInput.focus();
  });

  els.btnCreateGroup.addEventListener("click", async () => {
    const name = els.newGroupInput.value.trim();
    if (!name) return;
    els.btnCreateGroup.disabled = true;
    const res = await sendBg({
      type: "TEBAR_API_CALL",
      method: "POST",
      path: "/api/ext/dm/groups",
      body: { name, workspace_id: els.selWs.value || null }
    });
    els.btnCreateGroup.disabled = false;
    if (!res.ok) {
      showBanner(res.error, true);
      return;
    }
    const g = res.data.group;
    cachedGroups.unshift(g);
    els.newGroupInput.value = "";
    els.newGroupBox.hidden = true;
    renderGroupsDropdown(String(g.id));
    showBanner(res.data.message || "Grup baru dibuat.", false);
    updateScanControls();
    updateBulkState();
  });

  els.btnSaveActive.addEventListener("click", async () => {
    if (!activeProfile) return;
    if (!els.selGroup.value) {
      showBanner("Pilih atau buat Grup Target DM terlebih dahulu.", true);
      return;
    }
    els.btnSaveActive.disabled = true;
    const res = await sendBg({
      type: "TEBAR_API_CALL",
      method: "POST",
      path: "/api/ext/dm/targets/add",
      body: {
        group_id: Number(els.selGroup.value),
        workspace_id: els.selWs.value || null,
        source_label: "chrome_ext_profile",
        targets: [activeProfile]
      }
    });
    els.btnSaveActive.disabled = false;
    if (!res.ok) {
      showBanner(res.error, true);
      return;
    }
    showBanner(res.data.message || `@${activeProfile.username} ditambahkan.`, false);
    await refreshContext().catch(() => {});
  });

  els.btnScanTab.addEventListener("click", () => inspectActiveInstagramTab(true));
  els.btnScanAll.addEventListener("click", () => {
    scannedCandidates.forEach((c) => { c.is_selected = true; });
    renderScannedList();
  });
  els.btnScanNone.addEventListener("click", () => {
    scannedCandidates.forEach((c) => { c.is_selected = false; });
    renderScannedList();
  });
  els.scanFilter.addEventListener("input", renderScannedList);

  els.btnSubmitScan.addEventListener("click", async () => {
    const chosen = scannedCandidates.filter((c) => c.is_selected);
    if (chosen.length === 0 || !els.selGroup.value) return;
    els.btnSubmitScan.disabled = true;
    els.btnSubmitScan.textContent = "Menyimpan...";
    const res = await sendBg({
      type: "TEBAR_API_CALL",
      method: "POST",
      path: "/api/ext/dm/targets/add",
      body: {
        group_id: Number(els.selGroup.value),
        workspace_id: els.selWs.value || null,
        source_label: "chrome_ext_scan",
        targets: chosen
      }
    });
    els.btnSubmitScan.textContent = "Tambahkan ke Grup";
    updateScanControls();
    if (!res.ok) {
      showBanner(res.error, true);
      return;
    }
    showBanner(res.data.message, false);
    await refreshContext().catch(() => {});
  });

  function updateBulkState() {
    const parsed = parseBulkUsernames(els.bulkTa.value);
    els.bulkParsedLabel.textContent = `${parsed.length} akun unik terdeteksi`;
    els.btnSubmitBulk.disabled = parsed.length === 0 || !els.selGroup.value;
  }

  els.bulkTa.addEventListener("input", updateBulkState);
  els.btnSubmitBulk.addEventListener("click", async () => {
    const raw = els.bulkTa.value.trim();
    if (!raw || !els.selGroup.value) return;
    els.btnSubmitBulk.disabled = true;
    els.btnSubmitBulk.textContent = "Mengirim...";
    const res = await sendBg({
      type: "TEBAR_API_CALL",
      method: "POST",
      path: "/api/ext/dm/targets/add",
      body: {
        group_id: Number(els.selGroup.value),
        workspace_id: els.selWs.value || null,
        source_label: "chrome_ext_bulk",
        raw_text: raw
      }
    });
    els.btnSubmitBulk.textContent = "Kirim Bulk ke Grup";
    if (!res.ok) {
      updateBulkState();
      showBanner(res.error, true);
      return;
    }
    els.bulkTa.value = "";
    updateBulkState();
    showBanner(res.data.message, false);
    await refreshContext().catch(() => {});
  });

  els.btnSaveConnect.addEventListener("click", async () => {
    const serverUrl = els.cfgServer.value.trim().replace(/\/+$/, "");
    const token = els.cfgToken.value.trim();
    if (!serverUrl || !token) {
      showBanner("Isi URL Server TEBAR dan Token Ekstensi.", true);
      return;
    }
    els.btnSaveConnect.disabled = true;
    els.btnSaveConnect.textContent = "Menghubungkan...";
    try {
      await chrome.storage.local.set({ serverUrl, token });
      await refreshContext({ serverUrl, token });
      showBanner("Terhubung ke TEBAR! Grup Target berhasil dimuat.", false);
      switchTab("scan");
      updateBulkState();
    } catch (err) {
      showBanner(err.message || "Gagal terhubung ke server.", true);
    } finally {
      els.btnSaveConnect.disabled = false;
      els.btnSaveConnect.textContent = "Simpan & Uji Koneksi";
    }
  });

  (async () => {
    const stored = await chrome.storage.local.get({
      serverUrl: "https://tebar.damaijaya.my.id",
      token: ""
    });
    els.cfgServer.value = stored.serverUrl || "https://tebar.damaijaya.my.id";
    els.cfgToken.value = stored.token || "";

    await inspectActiveInstagramTab(false);

    if (!stored.token) {
      switchTab("settings");
      showBanner("Masukkan Token Ekstensi dari halaman Grup Target DM TEBAR.", false);
      return;
    }

    try {
      await refreshContext();
      updateScanControls();
      updateBulkState();
    } catch (err) {
      switchTab("settings");
      showBanner(err.message || "Token perlu diperbarui.", true);
    }
  })();
})();
