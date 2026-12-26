(function () {
  if (window.__OP_BOT_UI_V37__) return;
  window.__OP_BOT_UI_V37__ = true;

  var HINTS = {"cssVars": [], "lsKeys": [], "attrs": ["data-model", "data-mode", "data-theme"]};

  var FLAGS = {
    FA: '<svg viewBox="0 0 24 16"><rect width="24" height="5.4" fill="#239f40"/><rect y="5.3" width="24" height="5.4" fill="#ffffff"/><rect y="10.6" width="24" height="5.4" fill="#da0000"/><circle cx="12" cy="8" r="1.7" fill="#da0000"/></svg>',
    EN: '<svg viewBox="0 0 24 16"><rect width="24" height="16" fill="#b22234"/><path d="M0 2.5h24M0 5.5h24M0 8.5h24M0 11.5h24M0 14.5h24" stroke="#ffffff" stroke-width="1.3"/><rect width="10.5" height="8.5" fill="#3c3b6e"/></svg>',
    AR: '<svg viewBox="0 0 24 16"><rect width="24" height="16" fill="#006c35"/><path d="M5 7h14M6 10.6h12" stroke="#ffffff" stroke-width="1.4" stroke-linecap="round"/></svg>',
    TR: '<svg viewBox="0 0 24 16"><rect width="24" height="16" fill="#e30a17"/><circle cx="10" cy="8" r="4" fill="#ffffff"/><circle cx="11.2" cy="8" r="3.2" fill="#e30a17"/></svg>',
    RU: '<svg viewBox="0 0 24 16"><rect width="24" height="5.4" fill="#ffffff"/><rect y="5.3" width="24" height="5.4" fill="#0039a6"/><rect y="10.6" width="24" height="5.4" fill="#d52b1e"/></svg>',
    ZH: '<svg viewBox="0 0 24 16"><rect width="24" height="16" fill="#de2910"/><polygon points="5.2,2.4 5.9,4.5 8.1,4.5 6.3,5.8 7,8 5.2,6.6 3.4,8 4.1,5.8 2.3,4.5 4.5,4.5" fill="#ffde00"/></svg>',
    ES: '<svg viewBox="0 0 24 16"><rect width="24" height="4" fill="#aa151b"/><rect y="4" width="24" height="8" fill="#f1bf00"/><rect y="12" width="24" height="4" fill="#aa151b"/></svg>',
    DE: '<svg viewBox="0 0 24 16"><rect width="24" height="5.4" fill="#111111"/><rect y="5.3" width="24" height="5.4" fill="#dd0000"/><rect y="10.6" width="24" height="5.4" fill="#ffce00"/></svg>',
    FR: '<svg viewBox="0 0 24 16"><rect width="8" height="16" fill="#002395"/><rect x="8" width="8" height="16" fill="#ffffff"/><rect x="16" width="8" height="16" fill="#ed2939"/></svg>',
    UK: '<svg viewBox="0 0 24 16"><rect width="24" height="8" fill="#0057b7"/><rect y="8" width="24" height="8" fill="#ffd700"/></svg>',
    PT: '<svg viewBox="0 0 24 16"><rect width="24" height="16" fill="#009b3a"/><polygon points="12,2 21.5,8 12,14 2.5,8" fill="#ffdf00"/><circle cx="12" cy="8" r="3" fill="#002776"/></svg>'
  };

  var LABELS = {
    FA: "فارسی", EN: "English", AR: "العربية", TR: "Türkçe", RU: "Русский",
    ZH: "中文", ES: "Español", DE: "Deutsch", FR: "Français", UK: "Українська", PT: "Português"
  };

  var NAMED_ACCENTS = {
    gold: "#f5c451", yellow: "#eab308", amber: "#f59e0b",
    emerald: "#10b981", green: "#22c55e", mint: "#10b981",
    blue: "#3b82f6", sky: "#0ea5e9", cyan: "#06b6d4", teal: "#14b8a6",
    indigo: "#6366f1", purple: "#a855f7", violet: "#8b5cf6",
    red: "#ef4444", rose: "#f43f5e", crimson: "#dc2626", pink: "#ec4899",
    orange: "#f97316"
  };

  var SVG = {
    globe: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
    chev: '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>',
    palette: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>',
    user: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
    lock: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
    eye: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
    eyeOff: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>'
  };

  function parseColorToRgb(str) {
    if (!str) return null;
    str = String(str).trim().toLowerCase();
    if (NAMED_ACCENTS[str]) str = NAMED_ACCENTS[str];
    var mHex = str.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
    if (mHex) {
      var h = mHex[1];
      if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
      return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
    }
    var mRgb = str.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);
    if (mRgb) {
      return [parseInt(mRgb[1], 10), parseInt(mRgb[2], 10), parseInt(mRgb[3], 10)];
    }
    return null;
  }

  function isVibrantRgb(rgb) {
    if (!rgb) return false;
    var r = rgb[0], g = rgb[1], b = rgb[2];
    var mx = Math.max(r, g, b), mn = Math.min(r, g, b);
    return (mx - mn) >= 24 && mx >= 60;
  }

  function applyAccentRgb(rgb) {
    if (!rgb) return;
    var r = rgb[0], g = rgb[1], b = rgb[2];
    var lr = Math.min(255, Math.round(r + (255 - r) * 0.28));
    var lg = Math.min(255, Math.round(g + (255 - g) * 0.28));
    var lb = Math.min(255, Math.round(b + (255 - b) * 0.28));
    var dr = Math.max(0, Math.round(r * 0.78));
    var dg = Math.max(0, Math.round(g * 0.78));
    var db = Math.max(0, Math.round(b * 0.78));
    var luma = 0.299 * r + 0.587 * g + 0.114 * b;
    var root = document.documentElement;
    root.style.setProperty("--op-ac", "rgb(" + r + "," + g + "," + b + ")");
    root.style.setProperty("--op-ac-rgb", r + ", " + g + ", " + b);
    root.style.setProperty("--op-ac-light", "rgb(" + lr + "," + lg + "," + lb + ")");
    root.style.setProperty("--op-ac-dark", "rgb(" + dr + "," + dg + "," + db + ")");
    root.style.setProperty("--op-ac-text", luma > 165 ? "#0b1120" : "#ffffff");
  }

  function resolveAccentFromNative() {
    var htmlCS = getComputedStyle(document.documentElement);
    var bodyCS = getComputedStyle(document.body);
    var varNames = (HINTS.cssVars || []).concat([
      "--accent", "--primary", "--brand", "--accent-color", "--primary-color",
      "--theme-accent", "--color-primary", "--c-accent", "--gold", "--main-color"
    ]);
    for (var i = 0; i < varNames.length; i++) {
      var val = (htmlCS.getPropertyValue(varNames[i]) || bodyCS.getPropertyValue(varNames[i]) || "").trim();
      var rgb = parseColorToRgb(val);
      if (isVibrantRgb(rgb)) return rgb;
    }

    // Check data-* attributes on html/body
    var attrNames = (HINTS.attrs || []).concat(["data-accent", "data-color", "data-theme-color", "data-palette"]);
    for (var j = 0; j < attrNames.length; j++) {
      var av = (document.documentElement.getAttribute(attrNames[j]) || document.body.getAttribute(attrNames[j]) || "").trim().toLowerCase();
      if (av && NAMED_ACCENTS[av]) return parseColorToRgb(NAMED_ACCENTS[av]);
    }

    // Check localStorage keys
    try {
      var keys = (HINTS.lsKeys || []).slice();
      for (var s = 0; s < localStorage.length; s++) {
        var k = localStorage.key(s);
        if (k && /accent|color|theme|palette/i.test(k) && keys.indexOf(k) === -1) keys.push(k);
      }
      for (var t = 0; t < keys.length; t++) {
        var v = (localStorage.getItem(keys[t]) || "").trim().toLowerCase();
        if (!v) continue;
        if (NAMED_ACCENTS[v]) return parseColorToRgb(NAMED_ACCENTS[v]);
        var rg = parseColorToRgb(v);
        if (isVibrantRgb(rg)) return rg;
      }
    } catch (_) {}

    return [245, 196, 81];
  }

  function resolveIsLightMode() {
    var html = document.documentElement;
    var body = document.body;
    var attrs = [
      html.getAttribute("data-theme"), body.getAttribute("data-theme"),
      html.getAttribute("data-mode"), body.getAttribute("data-mode"),
      html.getAttribute("data-bs-theme"), body.getAttribute("data-bs-theme")
    ].map(function (x) { return (x || "").toLowerCase(); });

    for (var i = 0; i < attrs.length; i++) {
      if (attrs[i] === "light") return true;
      if (attrs[i] === "dark") return false;
      if (attrs[i] === "auto" || attrs[i] === "system") {
        return !!(window.matchMedia && window.matchMedia("(prefers-color-scheme: light)").matches);
      }
    }

    var cls = ((html.className || "") + " " + (body.className || "")).toLowerCase();
    if (/\b(light|theme-light|light-mode|mode-light)\b/.test(cls)) return true;
    if (/\b(dark|theme-dark|dark-mode|mode-dark)\b/.test(cls)) return false;

    try {
      for (var s = 0; s < localStorage.length; s++) {
        var k = localStorage.key(s) || "";
        if (/(theme|mode|appearance)/i.test(k) && !/accent|color/i.test(k)) {
          var v = (localStorage.getItem(k) || "").trim().toLowerCase();
          if (v === "light") return true;
          if (v === "dark") return false;
          if (v === "auto" || v === "system") {
            return !!(window.matchMedia && window.matchMedia("(prefers-color-scheme: light)").matches);
          }
        }
      }
    } catch (_) {}

    return false;
  }

  function syncThemeNow(overrideRgb, overrideLight) {
    var rgb = overrideRgb || resolveAccentFromNative();
    applyAccentRgb(rgb);
    var isLight = typeof overrideLight === "boolean" ? overrideLight : resolveIsLightMode();
    document.documentElement.classList.toggle("op-v37-light", isLight);
  }

  function detectLangCode(text, href) {
    var s = ((href || "") + " " + (text || "")).toLowerCase();
    if (/lang=fa|\bfa\b|فارسی|persian/.test(s)) return "FA";
    if (/lang=ar|\bar\b|العربية|arabic/.test(s)) return "AR";
    if (/lang=tr|\btr\b|türkçe|turkish/.test(s)) return "TR";
    if (/lang=ru|\bru\b|русский|russian/.test(s)) return "RU";
    if (/lang=zh|lang=cn|\bzh\b|\bcn\b|中文|chinese/.test(s)) return "ZH";
    if (/lang=es|\bes\b|español/.test(s)) return "ES";
    if (/lang=de|\bde\b|deutsch/.test(s)) return "DE";
    if (/lang=fr|\bfr\b|français/.test(s)) return "FR";
    if (/lang=uk|\buk\b|україн/.test(s)) return "UK";
    if (/lang=pt|\bpt\b|português/.test(s)) return "PT";
    return "EN";
  }

  function guessPageLang() {
    var u = (new URLSearchParams(window.location.search).get("lang") || "").slice(0, 2).toUpperCase();
    if (u && FLAGS[u]) return u;
    var dl = (document.documentElement.getAttribute("lang") || "").slice(0, 2).toUpperCase();
    if (dl && FLAGS[dl]) return dl;
    var txt = (document.body.innerText || "").slice(0, 320);
    if (/[\u0600-\u06FF]/.test(txt)) return /داشبورد|کاربران|ورود|نام کاربری|تنظیمات/.test(txt) ? "FA" : "AR";
    if (/[\u4E00-\u9FFF]/.test(txt)) return "ZH";
    if (/[\u0400-\u04FF]/.test(txt)) return "RU";
    return "EN";
  }

  function extractLangOptions(scopeEl, excludeEl) {
    var links = Array.from(scopeEl.querySelectorAll("a[href*='lang='], button[data-lang], a[data-lang], [onclick*='lang']"));
    if (links.length < 2) {
      links = Array.from(scopeEl.querySelectorAll("a, button")).filter(function (el) {
        if (el === excludeEl || el.closest("form") || /t\.me|telegram/i.test(el.getAttribute("href") || "")) return false;
        var t = (el.textContent || "").trim();
        return t.length > 0 && t.length <= 14 && /^(FA|EN|ZH|CN|TR|RU|AR|DE|FR|ES|UK|PT|فارسی|English|العربية|中文|Русский|Türkçe)$/i.test(t);
      });
    }
    if (links.length < 2) return null;

    var curGuess = guessPageLang();
    var seen = {};
    var items = [];
    links.forEach(function (el) {
      var href = el.getAttribute("href") || "";
      var code = detectLangCode(el.textContent, href);
      if (seen[code]) return;
      seen[code] = 1;
      var act = el.classList.contains("active") || el.classList.contains("is-active") || code === curGuess;
      items.push({
        code: code,
        label: LABELS[code] || (el.textContent || "").trim(),
        href: href,
        active: act,
        el: el
      });
    });

    items.sort(function (a, b) {
      var r = function (x) { return x.code === "FA" ? 0 : (x.code === "EN" ? 1 : 2); };
      return r(a) - r(b);
    });
    var activeItem = items.find(function (x) { return x.active; }) || items.find(function (x) { return x.code === curGuess; }) || items[0];
    return { items: items, activeItem: activeItem, rawLinks: links, container: links[0].parentElement };
  }

  function buildLangPopup(items, activeItem, dropDown) {
    var isFa = activeItem.code === "FA";
    var pop = document.createElement("div");
    pop.className = "op-v37-lang-pop" + (dropDown ? " drop-down" : "");
    pop.innerHTML =
      '<div class="op-v37-lp-hd"><span>' + (isFa ? "انتخاب زبان پنل" : "Panel Language") + '</span><b>' + items.length + '</b></div>' +
      '<div class="op-v37-lp-grid"></div>';
    var grid = pop.querySelector(".op-v37-lp-grid");
    items.forEach(function (it) {
      var a = document.createElement("a");
      a.className = "op-v37-lp-opt" + (it.code === activeItem.code ? " is-active" : "");
      a.href = it.href || "javascript:void(0)";
      a.innerHTML =
        '<span class="op-v37-flag">' + (FLAGS[it.code] || FLAGS.EN) + '</span>' +
        '<span class="op-v37-lp-lbl">' + it.label + '</span>' +
        (it.code === activeItem.code ? '<span>✓</span>' : '');
      a.addEventListener("click", function (ev) {
        if (!it.href || it.href === "#") {
          ev.preventDefault();
          pop.classList.remove("is-open");
          it.el.click();
        }
      });
      grid.appendChild(a);
    });
    return pop;
  }

  /* ================================================================
     DASHBOARD SIDEBAR ENHANCER (OVER-PANEL STYLE ICONS + LANG BAR)
     ================================================================ */
  function enhanceDashboardSidebar() {
    var sider = document.querySelector("aside, .sidebar, #sidebar, nav.sidebar");
    if (!sider) {
      var dashLink = Array.from(document.querySelectorAll("a")).find(function (a) {
        return /داشبورد|Dashboard/i.test((a.textContent || "").trim()) && /index\.php|dashboard/i.test(a.getAttribute("href") || "");
      });
      if (dashLink) sider = dashLink.closest("aside, nav, div[class*='side'], div[class*='menu']") || dashLink.parentElement.parentElement;
    }
    if (!sider) return;
    sider.classList.add("op-v37-sidebar");

    // 1) Upgrade Sidebar Language Switcher FIRST so its raw links aren't styled as nav items
    var langData = extractLangOptions(sider, null);
    if (langData && !sider.querySelector(".op-v37-sider-lang-wrap")) {
      var isFa = langData.activeItem.code === "FA";
      var wrap = document.createElement("div");
      wrap.className = "op-v37-sider-lang-wrap";

      var bar = document.createElement("div");
      bar.setAttribute("role", "button");
      bar.setAttribute("tabindex", "0");
      bar.className = "op-v37-sider-lang-bar";
      bar.innerHTML =
        '<span class="op-v37-sl-left">' + SVG.globe + '<span>' + (isFa ? "تغییر زبان" : "Language") + '</span></span>' +
        '<span class="op-v37-sl-right"><span class="op-v37-flag">' + (FLAGS[langData.activeItem.code] || FLAGS.EN) + '</span><span>' + langData.activeItem.label + '</span><span class="op-v37-chev">' + SVG.chev + '</span></span>';

      var pop = buildLangPopup(langData.items, langData.activeItem, false);
      bar.addEventListener("click", function (ev) {
        ev.preventDefault();
        ev.stopPropagation();
        var open = !pop.classList.contains("is-open");
        pop.classList.toggle("is-open", open);
        bar.classList.toggle("is-open", open);
      });
      document.addEventListener("click", function (ev) {
        if (!wrap.contains(ev.target)) {
          pop.classList.remove("is-open");
          bar.classList.remove("is-open");
        }
      });

      wrap.appendChild(pop);
      wrap.appendChild(bar);

      if (langData.container && langData.container !== sider && !langData.container.querySelector("form")) {
        langData.container.parentNode.insertBefore(wrap, langData.container);
        langData.container.classList.add("op-v37-hidden-orig");
      } else {
        langData.rawLinks[0].parentNode.insertBefore(wrap, langData.rawLinks[0]);
        langData.rawLinks.forEach(function (el) { el.classList.add("op-v37-hidden-orig"); });
      }
    }

    // 2) Wrap every Sidebar Menu Item Icon in a Crisp 26x26 Glass Icon Badge
    var curFile = (window.location.pathname.split("/").pop() || "index.php").toLowerCase();
    var links = Array.from(sider.querySelectorAll("a"));
    links.forEach(function (a) {
      if (a.closest(".op-v37-sider-lang-wrap, .op-v37-hidden-orig")) return;
      if (a.querySelector("img") && (a.textContent || "").trim().length < 2) return;
      var href = (a.getAttribute("href") || "").toLowerCase();
      if (!href || href.indexOf("lang=") !== -1) return;
      // Skip large CTA buttons like "برنامه اختصاصی" or brand header links
      if (a.classList.contains("btn") || a.classList.contains("brand") || /t\.me|telegram/i.test(href)) return;
      var rect = a.getBoundingClientRect();
      if (rect.height > 62) return;

      a.classList.add("op-v37-nav-item");

      // Active state detection
      var isAct =
        a.classList.contains("active") ||
        a.classList.contains("is-active") ||
        a.classList.contains("selected") ||
        a.getAttribute("aria-current") === "page" ||
        (a.parentElement && a.parentElement.classList.contains("active")) ||
        (curFile && href.split("?")[0].split("/").pop() === curFile && window.location.search === (href.indexOf("?") !== -1 ? href.slice(href.indexOf("?")) : ""));
      if (isAct) a.classList.add("op-v37-nav-active");

      if (!a.querySelector(".op-v37-ico-box")) {
        var iconEl = a.querySelector("svg, i, .icon, .nav-icon, .menu-icon, .ico");
        if (iconEl) {
          var box = document.createElement("span");
          box.className = "op-v37-ico-box";
          iconEl.parentNode.insertBefore(box, iconEl);
          box.appendChild(iconEl);
        } else {
          // Handle icon inside first small span or leading emoji in text node
          var firstChild = a.firstElementChild;
          if (firstChild && (firstChild.textContent || "").trim().length <= 3 && !firstChild.classList.contains("badge")) {
            firstChild.classList.add("op-v37-ico-box");
          } else {
            var firstText = Array.from(a.childNodes).find(function (n) { return n.nodeType === 3 && n.nodeValue.trim(); });
            if (firstText) {
              var m = firstText.nodeValue.match(/^(\s*)([\u{1F300}-\u{1FAFF}\u2600-\u27BF\u2300-\u23FF][\uFE0F\u200D\u{1F300}-\u{1FAFF}]*)\s+(.+)$/u);
              if (m) {
                var sp = document.createElement("span");
                sp.className = "op-v37-ico-box";
                sp.textContent = m[2];
                firstText.nodeValue = m[3];
                a.insertBefore(sp, firstText);
              }
            }
          }
        }
      }
    });
  }

  /* ================================================================
     LOGIN PAGE ENHANCER (UNIFIED TOPBAR + LIVE COLOR/LIGHT/DARK SYNC)
     ================================================================ */
  function findNativeThemeTrigger() {
    var sel = "#theme-toggle, #themeToggle, #themeBtn, .theme-toggle, .theme-btn, .theme-trigger, [data-theme-toggle], [onclick*='theme' i]";
    var el = document.querySelector(sel);
    if (el) return el;
    return Array.from(document.querySelectorAll("button, a, div[role='button']")).find(function (b) {
      if (b.closest("form, #op-v37-login-topbar")) return false;
      var t = ((b.textContent || "") + " " + (b.getAttribute("title") || "") + " " + (b.getAttribute("aria-label") || "")).trim();
      var hasPaletteSvg = !!b.querySelector("svg") && /رنگ|تم|پوسته|theme|palette|mode/i.test(t + " " + (b.className || "") + " " + (b.id || ""));
      return hasPaletteSvg || (/[🎨🌙☀️☀☾🌗🌓]|رنگ پنل|تغییر تم/.test(t) && t.length <= 24);
    }) || null;
  }

  function findThemePopoverEl() {
    return Array.from(document.querySelectorAll("div, section")).find(function (el) {
      if (el.id === "op-v37-login-topbar" || el.closest("#op-v37-login-topbar")) return false;
      var t = (el.textContent || "").trim();
      return t.length > 10 && t.length < 360 && (/رنگ پنل/.test(t) || (/حالت نمایش/.test(t) && /تیره/.test(t) && /روشن/.test(t)));
    }) || null;
  }

  function enhanceLoginPage() {
    document.body.classList.add("op-v37-login-page");

    var form = document.querySelector("form");
    var card = null;
    if (form) {
      card =
        form.closest(".login-card, .auth-card, .login-box, .card, .panel-card") ||
        (form.parentElement && form.parentElement !== document.body && form.parentElement.offsetHeight < window.innerHeight * 0.88 ? form.parentElement : null);
      if (card) card.classList.add("op-v37-login-card");
    }

    // 1) Build unified Top-Right Glass Bar (Theme Palette Button + Language Dropdown)
    var nativeThemeBtn = findNativeThemeTrigger();
    var langData = extractLangOptions(document.body, nativeThemeBtn);

    if ((nativeThemeBtn || langData) && !document.getElementById("op-v37-login-topbar")) {
      var topbar = document.createElement("div");
      topbar.id = "op-v37-login-topbar";

      if (nativeThemeBtn) {
        // Hide original theme button cleanly (keep in DOM so native popover/listeners never break!)
        nativeThemeBtn.classList.add("op-v37-hidden-orig");

        var isFa = guessPageLang() === "FA";
        var tBtn = document.createElement("button");
        tBtn.type = "button";
        tBtn.className = "op-v37-tb-theme";
        tBtn.title = isFa ? "رنگ و تم پنل" : "Theme & Color";
        tBtn.innerHTML = '<span class="op-v37-ac-dot"></span>' + SVG.palette + '<span>' + (isFa ? "تم" : "Theme") + '</span>';
        tBtn.addEventListener("click", function (ev) {
          ev.stopPropagation();
          // Close language popup if open
          var lp = topbar.querySelector(".op-v37-lang-pop");
          var lb = topbar.querySelector(".op-v37-tb-lang-btn");
          if (lp) lp.classList.remove("is-open");
          if (lb) lb.classList.remove("is-open");

          nativeThemeBtn.click();
          setTimeout(function () {
            var tPop = findThemePopoverEl();
            if (tPop) tPop.classList.add("op-v37-pinned-theme-pop");
          }, 20);
        });
        topbar.appendChild(tBtn);
      }

      if (langData) {
        if (langData.container && langData.container !== document.body && !langData.container.querySelector("form, input, img, h1, h2")) {
          if (!nativeThemeBtn || !langData.container.contains(nativeThemeBtn)) {
            langData.container.classList.add("op-v37-hidden-orig");
          } else {
            langData.rawLinks.forEach(function (el) { el.classList.add("op-v37-hidden-orig"); });
          }
        } else {
          langData.rawLinks.forEach(function (el) { el.classList.add("op-v37-hidden-orig"); });
        }

        var lWrap = document.createElement("div");
        lWrap.className = "op-v37-tb-lang-wrap";

        var lBtn = document.createElement("button");
        lBtn.type = "button";
        lBtn.className = "op-v37-tb-lang-btn";
        lBtn.innerHTML =
          '<span class="op-v37-flag">' + (FLAGS[langData.activeItem.code] || FLAGS.EN) + '</span>' +
          '<span>' + langData.activeItem.label + '</span>' +
          '<span class="op-v37-chev">' + SVG.chev + '</span>';

        var lPop = buildLangPopup(langData.items, langData.activeItem, true);
        lBtn.addEventListener("click", function (ev) {
          ev.stopPropagation();
          var open = !lPop.classList.contains("is-open");
          lPop.classList.toggle("is-open", open);
          lBtn.classList.toggle("is-open", open);
        });
        document.addEventListener("click", function (ev) {
          if (!lWrap.contains(ev.target)) {
            lPop.classList.remove("is-open");
            lBtn.classList.remove("is-open");
          }
        });

        lWrap.appendChild(lBtn);
        lWrap.appendChild(lPop);
        topbar.appendChild(lWrap);
      }

      document.body.appendChild(topbar);
    }

    // 2) Live-hook clicks inside the native Theme Popover so EVERY color & Dark/Light/Auto applies IMMEDIATELY on login.php!
    document.addEventListener("click", function (ev) {
      var tPop = findThemePopoverEl();
      if (!tPop || !tPop.contains(ev.target)) return;
      var btn = ev.target.closest("button, [role='button'], a, div");
      if (!btn) return;
      var txt = (btn.textContent || "").trim();

      var pickedLight;
      if (/^روشن$|^light$/i.test(txt)) pickedLight = true;
      else if (/^تیره$|^dark$/i.test(txt)) pickedLight = false;
      else if (/^خودکار$|^auto$|^system$/i.test(txt)) {
        pickedLight = !!(window.matchMedia && window.matchMedia("(prefers-color-scheme: light)").matches);
      }

      // Extract swatch color directly from clicked swatch or its inner circle
      var pickedRgb = null;
      var swatchEl = btn.querySelector("span, i, div") || btn;
      [btn, swatchEl].forEach(function (node) {
        if (pickedRgb || !node) return;
        var bg = getComputedStyle(node).backgroundColor;
        var rg = parseColorToRgb(bg);
        if (isVibrantRgb(rg)) pickedRgb = rg;
      });
      if (!pickedRgb) {
        var low = txt.toLowerCase();
        if (/زمرد|سبز|emerald|green/.test(low)) pickedRgb = parseColorToRgb("#10b981");
        else if (/آبی|blue/.test(low)) pickedRgb = parseColorToRgb("#3b82f6");
        else if (/نیلی|indigo/.test(low)) pickedRgb = parseColorToRgb("#6366f1");
        else if (/بنفش|purple|violet/.test(low)) pickedRgb = parseColorToRgb("#a855f7");
        else if (/قرمز|یاقوتی|red|rose|crimson/.test(low)) pickedRgb = parseColorToRgb("#ef4444");
        else if (/نارنجی|پرتقالی|orange/.test(low)) pickedRgb = parseColorToRgb("#f97316");
        else if (/طلایی|gold|yellow/.test(low)) pickedRgb = parseColorToRgb("#f5c451");
        else if (/فیروز|سماوی|cyan|teal/.test(low)) pickedRgb = parseColorToRgb("#06b6d4");
      }

      setTimeout(function () { syncThemeNow(pickedRgb, pickedLight); }, 25);
      setTimeout(function () { syncThemeNow(pickedRgb, pickedLight); }, 140);
    }, true);

    // 3) Polish Logo Ring, Status Pill & Input Icons + Password Eye Toggle inside Login Card
    if (card) {
      var logoImg = card.querySelector("img");
      if (logoImg && !logoImg.closest(".op-v37-logo-ring")) {
        var ring = document.createElement("div");
        ring.className = "op-v37-logo-ring";
        logoImg.parentNode.insertBefore(ring, logoImg);
        ring.appendChild(logoImg);
      }
      var h = card.querySelector("h1, h2, h3");
      if (h && !card.querySelector(".op-v37-status-pill")) {
        var pw = document.createElement("div");
        pw.style.textAlign = "center";
        pw.innerHTML = '<span class="op-v37-status-pill"><span class="op-v37-online-dot"></span>OVER-BOT · ADMIN</span>';
        h.parentNode.insertBefore(pw, h);
      }
      if (form) {
        Array.from(form.querySelectorAll("input[type='text'], input[type='password'], input[type='email']")).forEach(function (inp) {
          if (inp.closest(".op-v37-inp-shell")) return;
          var isPwd = inp.type === "password";
          var shell = document.createElement("div");
          shell.className = "op-v37-inp-shell";
          inp.parentNode.insertBefore(shell, inp);

          var ico = document.createElement("span");
          ico.className = "op-v37-inp-ico";
          ico.innerHTML = isPwd ? SVG.lock : SVG.user;
          shell.appendChild(ico);
          shell.appendChild(inp);

          if (isPwd) {
            var eye = document.createElement("button");
            eye.type = "button";
            eye.className = "op-v37-eye";
            eye.innerHTML = SVG.eye;
            eye.addEventListener("click", function () {
              var show = inp.type === "password";
              inp.type = show ? "text" : "password";
              eye.innerHTML = show ? SVG.eyeOff : SVG.eye;
            });
            shell.appendChild(eye);
          }
        });
      }
    }
  }

  function boot() {
    syncThemeNow();

    // Observe theme class/attribute/style mutations on html & body so theme changes always stay in sync
    var obs = new MutationObserver(function () { syncThemeNow(); });
    obs.observe(document.documentElement, { attributes: true, attributeFilter: ["class", "style", "data-theme", "data-accent", "data-color", "data-mode", "data-bs-theme"] });
    obs.observe(document.body, { attributes: true, attributeFilter: ["class", "style", "data-theme", "data-accent", "data-color", "data-mode", "data-bs-theme"] });
    if (window.matchMedia) {
      try {
        window.matchMedia("(prefers-color-scheme: light)").addEventListener("change", function () { syncThemeNow(); });
      } catch (_) {}
    }

    var isLogin = /login\.php/i.test(window.location.pathname) || (!!document.querySelector("form input[type='password']") && !document.querySelector("aside, .sidebar, #sidebar"));
    if (isLogin) {
      enhanceLoginPage();
    } else {
      enhanceDashboardSidebar();
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
