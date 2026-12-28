const DEFAULT_SETTINGS = {
  serverUrl: "https://tebar.damaijaya.my.id",
  token: "",
  workspaceId: "",
  groupId: "",
  groupName: ""
};

async function getSettings() {
  const stored = await chrome.storage.local.get(DEFAULT_SETTINGS);
  return {
    serverUrl: String(stored.serverUrl || DEFAULT_SETTINGS.serverUrl).trim().replace(/\/+$/, ""),
    token: String(stored.token || "").trim(),
    workspaceId: String(stored.workspaceId || "").trim(),
    groupId: String(stored.groupId || "").trim(),
    groupName: String(stored.groupName || "").trim()
  };
}

async function apiRequest(method, path, body = null, override = null) {
  const cfg = { ...(await getSettings()), ...(override || {}) };
  const base = String(cfg.serverUrl || "").trim().replace(/\/+$/, "");
  const token = String(cfg.token || "").trim();

  if (!base || !token) {
    throw new Error("Server URL dan Token Ekstensi belum diatur.");
  }

  const headers = {
    Accept: "application/json",
    Authorization: `Bearer ${token}`
  };
  const init = { method, headers };

  if (body !== null) {
    headers["Content-Type"] = "application/json";
    init.body = JSON.stringify(body);
  }

  const res = await fetch(`${base}${path}`, init);
  const data = await res.json().catch(() => ({}));
  if (!res.ok || !data.ok) {
    throw new Error(data.message || `HTTP ${res.status}`);
  }
  return data;
}

chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
  if (!msg || typeof msg !== "object") return false;

  if (msg.type === "TEBAR_API_CALL") {
    apiRequest(msg.method || "GET", msg.path || "", msg.body ?? null, msg.override ?? null)
      .then((data) => sendResponse({ ok: true, data }))
      .catch((err) => sendResponse({ ok: false, error: err.message || "Gagal menghubungi server TEBAR." }));
    return true;
  }

  if (msg.type === "TEBAR_QUICK_SAVE_PROFILE" || msg.type === "TEBAR_QUICK_SAVE_BATCH") {
    (async () => {
      try {
        const cfg = await getSettings();
        if (!cfg.token) {
          sendResponse({ ok: false, code: "no_token", error: "Klik ikon Ekstensi TEBAR di toolbar Chrome lalu masukkan Token terlebih dahulu." });
          return;
        }
        if (!cfg.groupId) {
          sendResponse({ ok: false, code: "no_group", error: "Buka popup Ekstensi TEBAR lalu pilih Grup Target tujuan terlebih dahulu." });
          return;
        }
        const targets = msg.type === "TEBAR_QUICK_SAVE_BATCH"
          ? (Array.isArray(msg.targets) ? msg.targets : [])
          : (msg.target ? [msg.target] : []);
        const validTargets = targets.filter((t) => t && t.username);
        if (validTargets.length === 0) {
          sendResponse({ ok: false, error: "Username Instagram pada area ini tidak terbaca." });
          return;
        }
        const data = await apiRequest("POST", "/api/ext/dm/targets/add", {
          group_id: Number(cfg.groupId),
          workspace_id: cfg.workspaceId || null,
          source_label: msg.source_label || (validTargets.length > 1 ? "chrome_ext_list_bulk" : "chrome_ext_profile"),
          targets: validTargets
        });
        sendResponse({ ok: true, data });
      } catch (err) {
        sendResponse({ ok: false, error: err.message || "Gagal menyimpan profil ke TEBAR." });
      }
    })();
    return true;
  }

  return false;
});
