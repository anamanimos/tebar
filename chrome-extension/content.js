(() => {
  const RESERVED_PATHS = new Set([
    "explore", "reels", "reel", "p", "tv", "stories", "direct", "accounts",
    "about", "legal", "privacy", "terms", "developer", "api", "directory",
    "nametag", "challenge", "session", "emails", "qr", "your_activity",
    "notifications", "settings", "archive"
  ]);

  function normalizeUsername(raw) {
    const clean = String(raw || "").trim().replace(/^@+/, "").split(/[/?#]/)[0].toLowerCase();
    if (!clean || RESERVED_PATHS.has(clean)) return "";
    if (!/^[a-z0-9._]{1,30}$/.test(clean)) return "";
    return clean;
  }

  function detectActiveProfile() {
    const path = window.location.pathname || "/";
    const m = path.match(/^\/([a-zA-Z0-9._]{1,30})\/?$/);
    if (!m) return null;

    const username = normalizeUsername(m[1]);
    if (!username) return null;

    const header = document.querySelector("header") || document.querySelector("main header");
    let fullName = "";
    let avatarUrl = "";
    let isVerified = false;
    let bio = "";

    if (header) {
      const imgs = Array.from(header.querySelectorAll("img"));
      const profImg = imgs.find((img) => {
        const alt = (img.getAttribute("alt") || "").toLowerCase();
        return alt.includes(username) || alt.includes("profile picture") || alt.includes("foto profil");
      }) || imgs[0];
      if (profImg?.src) avatarUrl = profImg.src;

      const h1 = header.querySelector("h1");
      if (h1?.textContent) fullName = h1.textContent.trim();
      if (!fullName) {
        const spans = Array.from(header.querySelectorAll("span"))
          .map((s) => (s.textContent || "").trim())
          .filter((t) => t && t.toLowerCase() !== username && !/^\d[\d.,\s]*$/.test(t));
        if (spans.length > 0) fullName = spans[0].slice(0, 120);
      }

      if (header.querySelector('svg[aria-label*="Verified"], svg[aria-label*="Terverifikasi"]')) {
        isVerified = true;
      }

      const bioEl = header.querySelector("h1")?.parentElement?.parentElement;
      if (bioEl?.innerText) {
        const lines = bioEl.innerText.split("\n").map((s) => s.trim()).filter(Boolean);
        if (lines.length > 1) {
          bio = lines.slice(1).join(" ").slice(0, 300);
        }
      }
    }

    return {
      username,
      full_name: fullName && fullName.toLowerCase() !== username ? fullName : null,
      avatar_url: avatarUrl || null,
      biography: bio || null,
      is_verified: isVerified,
      source_label: "chrome_ext_profile"
    };
  }

  function scanVisibleCandidates() {
    const dialog = document.querySelector('div[role="dialog"]');
    const root = dialog || document.querySelector("main") || document.body;
    if (!root) return [];

    const active = detectActiveProfile();
    const seen = new Map();

    const links = Array.from(root.querySelectorAll("a[href]"));
    for (const a of links) {
      if (a.closest("nav") && !dialog) continue;
      const href = a.getAttribute("href") || "";
      const match = href.match(/^\/([a-zA-Z0-9._]{1,30})\/?$/);
      if (!match) continue;

      const uname = normalizeUsername(match[1]);
      if (!uname) continue;
      if (!dialog && active && uname === active.username && a.closest("header")) continue;

      const row = a.closest("div[role='listitem'], li, div") || a.parentElement;
      let avatarUrl = null;
      let fullName = null;
      let isVerified = false;

      if (row) {
        const img = row.querySelector("img");
        if (img?.src) avatarUrl = img.src;
        if (row.querySelector('svg[aria-label*="Verified"], svg[aria-label*="Terverifikasi"]')) {
          isVerified = true;
        }
        const texts = Array.from(row.querySelectorAll("span"))
          .map((s) => (s.textContent || "").trim())
          .filter((t) => t && t.toLowerCase() !== uname && t.toLowerCase() !== `@${uname}` && !/^(follow|following|requested|ikuti|mengikuti|verified)$/i.test(t));
        if (texts.length > 0 && texts[0].length <= 80) {
          fullName = texts[0];
        }
      }

      const prev = seen.get(uname);
      if (!prev) {
        seen.set(uname, {
          username: uname,
          full_name: fullName,
          avatar_url: avatarUrl,
          is_verified: isVerified,
          source_label: dialog ? "chrome_ext_modal" : "chrome_ext_scan"
        });
      } else {
        if (!prev.avatar_url && avatarUrl) prev.avatar_url = avatarUrl;
        if (!prev.full_name && fullName) prev.full_name = fullName;
        if (isVerified) prev.is_verified = true;
      }

      if (seen.size >= 300) break;
    }

    return Array.from(seen.values());
  }

  // Floating non-intrusive "+ Simpan ke TEBAR" button on IG profile pages
  const BTN_ID = "tebar-ext-floating-save";
  let lastPath = "";

  function showToast(text, isErr = false) {
    let toast = document.getElementById("tebar-ext-inline-toast");
    if (!toast) {
      toast = document.createElement("div");
      toast.id = "tebar-ext-inline-toast";
      document.body.appendChild(toast);
    }
    toast.textContent = text;
    toast.style.cssText = `
      position: fixed; right: 20px; bottom: 66px; z-index: 2147483647;
      max-width: 320px; padding: 10px 14px; border-radius: 10px;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      font-size: 12.5px; font-weight: 600; line-height: 1.4;
      color: ${isErr ? "#991b1b" : "#065f46"};
      background: ${isErr ? "#fef2f2" : "#ecfdf5"};
      border: 1px solid ${isErr ? "#fecaca" : "#a7f3d0"};
      box-shadow: 0 10px 25px rgba(15, 23, 42, 0.16);
    `;
    clearTimeout(window.__tebarToastTimer);
    window.__tebarToastTimer = setTimeout(() => toast.remove(), 3500);
  }

  function syncFloatingButton() {
    const profile = detectActiveProfile();
    let btn = document.getElementById(BTN_ID);

    if (!profile) {
      if (btn) btn.remove();
      return;
    }

    if (!btn) {
      btn = document.createElement("button");
      btn.id = BTN_ID;
      btn.type = "button";
      btn.style.cssText = `
        position: fixed; right: 20px; bottom: 20px; z-index: 2147483646;
        height: 36px; padding: 0 14px; border: none; border-radius: 9999px;
        background: #00795E; color: #ffffff; cursor: pointer;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        font-size: 12.5px; font-weight: 700; letter-spacing: -0.01em;
        box-shadow: 0 8px 20px rgba(0, 121, 94, 0.28);
        display: inline-flex; align-items: center; gap: 6px;
      `;
      btn.addEventListener("click", () => {
        const current = detectActiveProfile();
        if (!current) return;
        btn.disabled = true;
        btn.textContent = "Menyimpan...";
        chrome.runtime.sendMessage({ type: "TEBAR_QUICK_SAVE_PROFILE", target: current }, (resp) => {
          btn.disabled = false;
          btn.textContent = `+ Simpan @${current.username} ke TEBAR`;
          if (!resp || !resp.ok) {
            showToast(resp?.error || "Gagal menyimpan ke TEBAR.", true);
            return;
          }
          showToast(resp.data?.message || `@${current.username} disimpan ke TEBAR.`, false);
        });
      });
      document.body.appendChild(btn);
    }

    if (lastPath !== window.location.pathname) {
      btn.textContent = `+ Simpan @${profile.username} ke TEBAR`;
      lastPath = window.location.pathname;
    }
  }

  chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
    if (msg?.type === "TEBAR_EXTRACT_PAGE") {
      sendResponse({
        ok: true,
        activeProfile: detectActiveProfile(),
        candidates: scanVisibleCandidates(),
        pageUrl: window.location.href
      });
      return true;
    }
    return false;
  });

  syncFloatingButton();
  setInterval(syncFloatingButton, 1000);
})();
