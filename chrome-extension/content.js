(() => {
  const RESERVED_PATHS = new Set([
    "explore", "reels", "reel", "p", "tv", "stories", "direct", "accounts",
    "about", "legal", "privacy", "terms", "developer", "api", "directory",
    "nametag", "challenge", "session", "emails", "qr", "your_activity",
    "notifications", "settings", "archive", "people"
  ]);

  const FOLLOW_BTN_RE = /^(ikuti|follow|follow back|ikuti balik|mengikuti|following|diminta|requested)$/i;
  const SECTION_HEADER_RE = /^(disarankan untuk anda|disarankan|suggested for you|suggested)$/i;
  const IGNORE_SPAN_RE = /^(ikuti|follow|follow back|ikuti balik|mengikuti|following|diminta|requested|verified|terverifikasi|disarankan untuk anda|suggested for you|lihat semua|see all|hapus|remove)$/i;

  const savedSessionUsers = new Set();
  let activeGroupLabel = "";

  try {
    chrome.storage.local.get({ groupName: "" }, (res) => {
      activeGroupLabel = String(res?.groupName || "").trim();
      refreshExistingGroupTooltips();
    });
    chrome.storage.onChanged.addListener((changes, area) => {
      if (area === "local" && changes.groupName) {
        activeGroupLabel = String(changes.groupName.newValue || "").trim();
        refreshExistingGroupTooltips();
      }
    });
  } catch (_) {}

  function refreshExistingGroupTooltips() {
    const suffix = activeGroupLabel ? ` (${activeGroupLabel})` : "";
    document.querySelectorAll('[data-tebar-ext-btn="1"]').forEach((btn) => {
      const uname = btn.getAttribute("data-tebar-user") || "";
      btn.title = `Tambahkan @${uname} ke Grup Target TEBAR${suffix}`;
    });
    document.querySelectorAll('[data-tebar-bulk-btn="1"]').forEach((btn) => {
      btn.title = `Tambahkan semua akun di daftar ini ke Grup Target TEBAR${suffix}`;
    });
  }

  function normalizeUsername(raw) {
    const clean = String(raw || "").trim().replace(/^@+/, "").split(/[/?#]/)[0].toLowerCase();
    if (!clean || RESERVED_PATHS.has(clean)) return "";
    if (!/^[a-z0-9._]{1,30}$/.test(clean)) return "";
    return clean;
  }

  function extractUsernameFromHref(href) {
    const raw = String(href || "");
    const m = raw.match(/^\/([a-zA-Z0-9._]{1,30})\/?(?:\?.*)?$/);
    if (!m) return "";
    return normalizeUsername(m[1]);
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

  function extractTargetFromRow(row, sourceLabel = "chrome_ext_suggested") {
    const anchors = Array.from(row.querySelectorAll("a[href]"));
    let username = "";
    let primaryAnchor = null;

    for (const a of anchors) {
      const u = extractUsernameFromHref(a.getAttribute("href"));
      if (u) {
        username = u;
        primaryAnchor = a;
        break;
      }
    }

    if (!username || !primaryAnchor) return null;

    let avatarUrl = null;
    const img = row.querySelector("img");
    if (img?.src) avatarUrl = img.src;

    const isVerified = Boolean(
      row.querySelector('svg[aria-label*="Verified"], svg[aria-label*="Terverifikasi"]')
    );

    let fullName = null;
    const spans = Array.from(row.querySelectorAll("span, div"))
      .map((el) => (el.childElementCount === 0 ? (el.textContent || "").trim() : ""))
      .filter((t) => {
        if (!t) return false;
        const low = t.toLowerCase();
        if (low === username || low === `@${username}`) return false;
        if (IGNORE_SPAN_RE.test(t)) return false;
        if (/^(diikuti oleh|followed by|baru di instagram|new to instagram)/i.test(t)) return false;
        if (t.length > 80) return false;
        return true;
      });

    if (spans.length > 0) {
      fullName = spans[0];
    }

    return {
      username,
      full_name: fullName,
      avatar_url: avatarUrl,
      is_verified: isVerified,
      source_label: sourceLabel
    };
  }

  function markButtonsSaved(usernames) {
    const set = new Set(usernames.map((u) => String(u).toLowerCase()));
    set.forEach((u) => savedSessionUsers.add(u));

    document.querySelectorAll('[data-tebar-ext-btn="1"]').forEach((btn) => {
      const u = (btn.getAttribute("data-tebar-user") || "").toLowerCase();
      if (set.has(u)) {
        applySavedBtnState(btn);
      }
    });
  }

  function applySavedBtnState(btn) {
    btn.setAttribute("data-tebar-saved", "1");
    btn.textContent = "✓ TEBAR";
    btn.style.background = "#ecfdf5";
    btn.style.color = "#065f46";
    btn.style.borderColor = "#10b981";
  }

  function createInlineAddButton(target, isCard) {
    const btn = document.createElement("button");
    btn.type = "button";
    btn.setAttribute("data-tebar-ext-btn", "1");
    btn.setAttribute("data-tebar-user", target.username);
    const suffix = activeGroupLabel ? ` (${activeGroupLabel})` : "";
    btn.title = `Tambahkan @${target.username} ke Grup Target TEBAR${suffix}`;

    const isSaved = savedSessionUsers.has(target.username);
    btn.textContent = isSaved ? "✓ TEBAR" : "+ TEBAR";

    if (isCard) {
      btn.style.cssText = `
        display: flex; align-items: center; justify-content: center; gap: 4px;
        width: 100%; height: 28px; margin-top: 6px; padding: 0 10px;
        border-radius: 8px; border: 1px solid ${isSaved ? "#10b981" : "#00795E"};
        background: ${isSaved ? "#ecfdf5" : "#f0fdf4"};
        color: ${isSaved ? "#065f46" : "#00795E"};
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        font-size: 11.5px; font-weight: 700; cursor: pointer;
        transition: all 120ms ease; box-sizing: border-box;
      `;
    } else {
      btn.style.cssText = `
        display: inline-flex; align-items: center; justify-content: center; gap: 4px;
        height: 28px; padding: 0 9px; margin-right: 6px; flex-shrink: 0;
        border-radius: 7px; border: 1px solid ${isSaved ? "#10b981" : "#00795E"};
        background: ${isSaved ? "#ecfdf5" : "#f0fdf4"};
        color: ${isSaved ? "#065f46" : "#00795E"};
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        font-size: 11px; font-weight: 700; cursor: pointer; white-space: nowrap;
        transition: all 120ms ease; box-sizing: border-box;
      `;
    }

    btn.addEventListener("click", (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (btn.disabled) return;
      btn.disabled = true;
      btn.textContent = "...";
      chrome.runtime.sendMessage(
        { type: "TEBAR_QUICK_SAVE_PROFILE", target, source_label: target.source_label || "chrome_ext_suggested" },
        (resp) => {
          btn.disabled = false;
          if (!resp || !resp.ok) {
            btn.textContent = isSaved ? "✓ TEBAR" : "+ TEBAR";
            showToast(resp?.error || "Gagal menambahkan ke TEBAR.", true);
            return;
          }
          markButtonsSaved([target.username]);
          showToast(resp.data?.message || `@${target.username} ditambahkan ke Grup Target.`, false);
        }
      );
    });

    return btn;
  }

  function findRowContainerForFollowButton(followBtn) {
    let cur = followBtn.parentElement;
    for (let depth = 0; depth < 8 && cur && cur !== document.body; depth++) {
      const links = Array.from(cur.querySelectorAll("a[href]")).filter((a) => extractUsernameFromHref(a.getAttribute("href")) !== "");
      const distinctUsers = new Set(links.map((a) => extractUsernameFromHref(a.getAttribute("href"))));
      const childFollowCount = Array.from(cur.querySelectorAll("button, [role='button']")).filter((b) =>
        FOLLOW_BTN_RE.test((b.textContent || "").trim())
      ).length;

      if (distinctUsers.size === 1 && childFollowCount === 1) {
        return cur;
      }
      if (distinctUsers.size > 1 || childFollowCount > 1) {
        break;
      }
      cur = cur.parentElement;
    }
    return null;
  }

  function injectInlineButtonsOnFollowRows() {
    const activeProfile = detectActiveProfile();
    const candidates = Array.from(document.querySelectorAll("button, div[role='button']"));

    for (const followBtn of candidates) {
      if (followBtn.closest("[data-tebar-ext-btn], [data-tebar-bulk-bar], #tebar-ext-floating-save")) continue;
      const txt = (followBtn.textContent || "").trim();
      if (!FOLLOW_BTN_RE.test(txt)) continue;

      // Skip primary profile header action bar (handled by floating button)
      if (followBtn.closest("main header") || followBtn.closest("section > main header")) continue;

      const row = findRowContainerForFollowButton(followBtn);
      if (!row) continue;

      // Already has our button inside this row?
      if (row.querySelector('[data-tebar-ext-btn="1"]')) continue;

      const target = extractTargetFromRow(
        row,
        window.location.pathname.includes("/explore/people") ? "chrome_ext_explore_people" : "chrome_ext_suggested"
      );
      if (!target) continue;
      if (activeProfile && target.username === activeProfile.username && row.closest("header")) continue;

      row.setAttribute("data-tebar-row-user", target.username);
      const rowRect = row.getBoundingClientRect();
      const btnRect = followBtn.getBoundingClientRect();
      if (rowRect.width === 0 || btnRect.width === 0) continue;

      const isCard = rowRect.width < 245 && rowRect.height >= 150;
      const tebarBtn = createInlineAddButton(target, isCard);

      if (isCard) {
        const parent = followBtn.parentElement;
        const pStyle = parent ? getComputedStyle(parent) : null;
        if (pStyle && pStyle.display.includes("flex") && pStyle.flexDirection.startsWith("column")) {
          parent.insertBefore(tebarBtn, followBtn.nextSibling);
        } else if (parent?.parentElement) {
          parent.insertAdjacentElement("afterend", tebarBtn);
        } else {
          row.appendChild(tebarBtn);
        }
      } else {
        // Horizontal row: try placing right beside the Follow button cell inside the row flex container
        let anchor = followBtn;
        let inserted = false;
        let walker = followBtn;

        for (let step = 0; step < 4 && walker.parentElement && walker.parentElement !== row.parentElement; step++) {
          const p = walker.parentElement;
          const st = getComputedStyle(p);
          const hasProfileLink = Array.from(walker.querySelectorAll("a[href]")).some(
            (a) => extractUsernameFromHref(a.getAttribute("href")) !== ""
          );

          if (!hasProfileLink && st.display.includes("flex") && !st.flexDirection.startsWith("column")) {
            p.insertBefore(tebarBtn, walker);
            inserted = true;
            break;
          }
          if (walker === row) break;
          walker = p;
        }

        if (!inserted && anchor.parentElement) {
          anchor.parentElement.insertBefore(tebarBtn, anchor);
        }
      }
    }
  }

  function collectTargetsInContainer(container, sourceLabel = "chrome_ext_list_bulk") {
    const rows = Array.from(container.querySelectorAll("[data-tebar-row-user]"));
    const seen = new Set();
    const list = [];

    for (const row of rows) {
      const target = extractTargetFromRow(row, sourceLabel);
      if (!target || seen.has(target.username)) continue;
      seen.add(target.username);
      list.push(target);
    }
    return list;
  }

  function createBulkBar(container, sourceLabel) {
    const bar = document.createElement("div");
    bar.setAttribute("data-tebar-bulk-bar", "1");
    bar.style.cssText = `
      display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;
      margin: 6px 0 10px 0; padding: 7px 10px; border-radius: 9px;
      background: #f0fdf4; border: 1px solid #bbf7d0;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      box-sizing: border-box; width: 100%;
    `;

    const left = document.createElement("div");
    left.style.cssText = "display:flex;align-items:center;gap:6px;min-width:0;";

    const tag = document.createElement("span");
    tag.textContent = "TEBAR";
    tag.style.cssText = "background:#00795E;color:#fff;font-size:10px;font-weight:800;padding:2px 6px;border-radius:5px;letter-spacing:0.03em;";

    const info = document.createElement("span");
    info.setAttribute("data-tebar-bulk-count", "1");
    info.style.cssText = "font-size:11.5px;font-weight:600;color:#065f46;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;";
    info.textContent = "0 akun terdeteksi";

    left.appendChild(tag);
    left.appendChild(info);

    const btn = document.createElement("button");
    btn.type = "button";
    btn.setAttribute("data-tebar-bulk-btn", "1");
    const suffix = activeGroupLabel ? ` (${activeGroupLabel})` : "";
    btn.title = `Tambahkan semua akun di daftar ini ke Grup Target TEBAR${suffix}`;
    btn.textContent = "+ Bulk Add ke TEBAR";
    btn.style.cssText = `
      height: 27px; padding: 0 11px; border: none; border-radius: 7px;
      background: #00795E; color: #ffffff; font-size: 11.5px; font-weight: 700;
      cursor: pointer; white-space: nowrap; flex-shrink: 0;
    `;

    btn.addEventListener("click", (e) => {
      e.preventDefault();
      e.stopPropagation();
      const targets = collectTargetsInContainer(container, sourceLabel);
      if (targets.length === 0) {
        showToast("Belum ada akun target yang terbaca pada daftar ini.", true);
        return;
      }
      btn.disabled = true;
      btn.textContent = `Menyimpan ${targets.length}...`;
      chrome.runtime.sendMessage(
        { type: "TEBAR_QUICK_SAVE_BATCH", targets, source_label: sourceLabel },
        (resp) => {
          btn.disabled = false;
          updateBulkBarCount(bar, container);
          if (!resp || !resp.ok) {
            showToast(resp?.error || "Gagal menyimpan bulk ke TEBAR.", true);
            return;
          }
          markButtonsSaved(targets.map((t) => t.username));
          showToast(resp.data?.message || `${targets.length} akun ditambahkan ke TEBAR.`, false);
        }
      );
    });

    bar.appendChild(left);
    bar.appendChild(btn);
    return bar;
  }

  function updateBulkBarCount(bar, container) {
    const count = collectTargetsInContainer(container).length;
    const info = bar.querySelector('[data-tebar-bulk-count="1"]');
    const btn = bar.querySelector('[data-tebar-bulk-btn="1"]');
    const grpSuffix = activeGroupLabel ? ` → ${activeGroupLabel}` : "";
    if (info) info.textContent = `${count} akun tampil${grpSuffix}`;
    if (btn && !btn.disabled) {
      btn.textContent = `+ Bulk Add (${count})`;
    }
  }

  function injectBulkBarsOnSuggestedLists() {
    const textNodes = Array.from(document.querySelectorAll("span, h1, h2, h3, h4, div"));
    for (const el of textNodes) {
      if (el.childElementCount > 0) continue;
      if (el.closest("[data-tebar-bulk-bar], [data-tebar-ext-btn]")) continue;
      const txt = (el.textContent || "").trim();
      if (!SECTION_HEADER_RE.test(txt)) continue;

      let container = el.parentElement;
      let headerRow = el.parentElement;
      let matchedContainer = null;

      for (let d = 0; d < 6 && container && container !== document.body; d++) {
        const rowsCount = container.querySelectorAll("[data-tebar-row-user]").length;
        if (rowsCount >= 2) {
          matchedContainer = container;
          break;
        }
        headerRow = container;
        container = container.parentElement;
      }

      if (!matchedContainer) continue;

      let bar = matchedContainer.querySelector(':scope > [data-tebar-bulk-bar="1"], :scope [data-tebar-bulk-bar="1"]');
      if (!bar) {
        bar = createBulkBar(
          matchedContainer,
          window.location.pathname.includes("/explore/people") ? "chrome_ext_explore_people" : "chrome_ext_suggested_list"
        );
        if (headerRow && headerRow.parentElement === matchedContainer) {
          headerRow.insertAdjacentElement("afterend", bar);
        } else {
          matchedContainer.insertBefore(bar, matchedContainer.firstChild);
        }
      }
      updateBulkBarCount(bar, matchedContainer);
    }

    const dialog = document.querySelector('div[role="dialog"]');
    if (dialog && dialog.querySelectorAll("[data-tebar-row-user]").length >= 2) {
      let bar = dialog.querySelector('[data-tebar-bulk-bar="1"]');
      if (!bar) {
        bar = createBulkBar(dialog, "chrome_ext_modal_bulk");
        bar.style.margin = "8px 14px";
        bar.style.width = "auto";
        const firstListChild = dialog.querySelector("[data-tebar-row-user]")?.parentElement;
        if (firstListChild && firstListChild.parentElement) {
          firstListChild.parentElement.insertBefore(bar, firstListChild);
        }
      }
      updateBulkBarCount(bar, dialog);
    }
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
      const uname = extractUsernameFromHref(a.getAttribute("href"));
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
          .filter((t) => t && t.toLowerCase() !== uname && t.toLowerCase() !== `@${uname}` && !IGNORE_SPAN_RE.test(t));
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

  // Floating non-intrusive "+ Simpan @username ke TEBAR" button on IG profile pages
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
      max-width: 340px; padding: 10px 14px; border-radius: 10px;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      font-size: 12.5px; font-weight: 600; line-height: 1.4;
      color: ${isErr ? "#991b1b" : "#065f46"};
      background: ${isErr ? "#fef2f2" : "#ecfdf5"};
      border: 1px solid ${isErr ? "#fecaca" : "#a7f3d0"};
      box-shadow: 0 10px 25px rgba(15, 23, 42, 0.16);
    `;
    clearTimeout(window.__tebarToastTimer);
    window.__tebarToastTimer = setTimeout(() => toast.remove(), 3800);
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
          markButtonsSaved([current.username]);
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

  function runPageSync() {
    syncFloatingButton();
    injectInlineButtonsOnFollowRows();
    injectBulkBarsOnSuggestedLists();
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

  runPageSync();
  setInterval(runPageSync, 1000);
})();
