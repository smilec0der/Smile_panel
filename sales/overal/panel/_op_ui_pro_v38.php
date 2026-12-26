<?php if (!defined('OP_BOT_UI_V38_DONE')): define('OP_BOT_UI_V38_DONE', true); ?>
<style id="op-bot-ui-v38-css" data-ver="v42">
  :root {
    --op-ac: #3b82f6;
    --op-ac-rgb: 59, 130, 246;
    --op-ac-dark: #2563eb;
    --op-ac-light: #93c5fd;
    --op-ac-text: #ffffff;
    --op-s-ico-bg: rgba(255, 255, 255, 0.055);
    --op-s-ico-bd: rgba(255, 255, 255, 0.09);
    --op-s-hover: rgba(255, 255, 255, 0.07);
    --op-s-text: rgba(226, 232, 240, 0.88);
    --op-pop-bg: rgba(13, 19, 34, 0.98);
    --op-pop-bd: rgba(255, 255, 255, 0.11);
    --op-pop-txt: #f1f5f9;
    --op-l-card: linear-gradient(165deg, rgba(21, 30, 48, 0.92) 0%, rgba(11, 17, 29, 0.97) 100%);
    --op-l-bd: rgba(255, 255, 255, 0.11);
    --op-l-sh: 0 28px 68px rgba(0, 0, 0, 0.60), inset 0 1px 0 rgba(255, 255, 255, 0.09);
    --op-l-inp: #0b1220;
    --op-l-inp-bd: rgba(255, 255, 255, 0.13);
    --op-l-inp-txt: #f8fafc;
    --op-font: "Vazirmatn", "Vazir", "IRANSans", system-ui, -apple-system, "Segoe UI", sans-serif;
  }

  html.op-v38-light {
    --op-s-ico-bg: rgba(15, 23, 42, 0.05);
    --op-s-ico-bd: rgba(15, 23, 42, 0.10);
    --op-s-hover: rgba(15, 23, 42, 0.055);
    --op-s-text: #1e293b;
    --op-pop-bg: rgba(255, 255, 255, 0.99);
    --op-pop-bd: rgba(15, 23, 42, 0.12);
    --op-pop-txt: #0f172a;
    --op-l-card: linear-gradient(165deg, rgba(255, 255, 255, 0.97) 0%, rgba(248, 250, 252, 0.99) 100%);
    --op-l-bd: rgba(15, 23, 42, 0.11);
    --op-l-sh: 0 22px 52px rgba(15, 23, 42, 0.13), inset 0 1px 0 rgba(255, 255, 255, 0.96);
    --op-l-inp: #f8fafc;
    --op-l-inp-bd: rgba(15, 23, 42, 0.16);
    --op-l-inp-txt: #0f172a;
  }

  .op-v38-hide { display: none !important; }

  /* Sharp Vazirmatn font on ALL custom controls & popups */
  .login-tools, .login-tools *,
  .op-v38-sl-bar, .op-v38-sl-bar *,
  .op-v38-lpop, .op-v38-lpop * {
    font-family: var(--op-font) !important;
    -webkit-font-smoothing: antialiased !important;
    -moz-osx-font-smoothing: grayscale !important;
    text-rendering: optimizeLegibility !important;
    letter-spacing: 0 !important;
  }

  /* ===== 1) CENTERED ACTION ICONS IN USERS, ORDERS & ALL TABLES ===== */
  .op-v40-icon-btn {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding: 0 !important;
    line-height: 1 !important;
    text-align: center !important;
    vertical-align: middle !important;
    box-sizing: border-box !important;
  }
  .op-v40-icon-btn > svg, .op-v40-icon-btn > i, .op-v40-icon-btn > span {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    margin: 0 !important;
    padding: 0 !important;
    line-height: 1 !important;
    position: static !important;
    inset: auto !important;
    transform: none !important;
  }
  .op-v40-icon-btn svg { display: block !important; margin: 0 auto !important; flex-shrink: 0 !important; }

  /* ===== 2) OVERAL-BOT SIDEBAR MENU: DYNAMIC PRIMARY-COLOR ICON BOXES ===== */
  .op-v38-sidebar .op-v38-nav-item {
    position: relative !important;
    display: flex !important;
    flex-direction: row !important;
    flex-wrap: nowrap !important;
    align-items: center !important;
    justify-content: flex-start !important;
    gap: 10px !important;
    min-height: 36px !important;
    padding: 5px 10px !important;
    margin: 2px 6px !important;
    border-radius: 10px !important;
    border: 1px solid transparent !important;
    color: var(--op-s-text) !important;
    font-size: 12.5px !important;
    font-weight: 500 !important;
    text-decoration: none !important;
    box-sizing: border-box !important;
    background: transparent !important;
    transition: background 0.14s ease, border-color 0.14s ease, color 0.14s ease !important;
  }
  .op-v38-sidebar .op-v38-nav-item:hover {
    background: var(--op-s-hover) !important;
    border-color: rgba(var(--op-ac-rgb), 0.24) !important;
    color: var(--op-pop-txt) !important;
  }
  .op-v38-sidebar .op-v38-nav-item.op-v38-nav-active {
    background: linear-gradient(270deg, rgba(var(--op-ac-rgb), 0.22) 0%, rgba(var(--op-ac-rgb), 0.08) 68%, rgba(var(--op-ac-rgb), 0.02) 100%) !important;
    border: 1px solid rgba(var(--op-ac-rgb), 0.44) !important;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.10), 0 4px 12px rgba(0, 0, 0, 0.20) !important;
    color: var(--op-ac) !important;
    font-weight: 700 !important;
  }
  html[dir="ltr"] .op-v38-sidebar .op-v38-nav-item.op-v38-nav-active {
    background: linear-gradient(90deg, rgba(var(--op-ac-rgb), 0.22) 0%, rgba(var(--op-ac-rgb), 0.08) 68%, rgba(var(--op-ac-rgb), 0.02) 100%) !important;
  }
  .op-v38-sidebar .op-v38-nav-item.op-v38-nav-active::before {
    content: "" !important;
    position: absolute !important;
    inset-inline-start: 2px !important;
    top: 7px !important; bottom: 7px !important; width: 3px !important; border-radius: 99px !important;
    background: var(--op-ac) !important;
    box-shadow: 0 0 9px rgba(var(--op-ac-rgb), 0.85) !important;
  }
  .op-v38-sidebar .op-v38-ico {
    width: 26px !important; height: 26px !important; min-width: 26px !important; min-height: 26px !important;
    border-radius: 8px !important;
    display: inline-flex !important; align-items: center !important; justify-content: center !important;
    background: var(--op-s-ico-bg) !important; border: 1px solid var(--op-s-ico-bd) !important;
    color: inherit !important; margin: 0 !important; padding: 0 !important; flex-shrink: 0 !important;
    font-size: 13px !important; line-height: 1 !important; box-sizing: border-box !important;
  }
  .op-v38-sidebar .op-v38-ico svg { width: 14px !important; height: 14px !important; display: block !important; margin: 0 !important; }
  .op-v38-sidebar .op-v38-nav-item:hover .op-v38-ico {
    background: rgba(var(--op-ac-rgb), 0.16) !important; border-color: rgba(var(--op-ac-rgb), 0.40) !important; color: var(--op-ac) !important;
  }
  .op-v38-sidebar .op-v38-nav-item.op-v38-nav-active .op-v38-ico {
    background: rgba(var(--op-ac-rgb), 0.24) !important; border-color: rgba(var(--op-ac-rgb), 0.56) !important;
    color: var(--op-ac) !important; box-shadow: 0 0 10px rgba(var(--op-ac-rgb), 0.30) !important;
  }

  /* ===== 3) HD SHARP SVG FLAGS & FIXED BODY-PORTAL LANGUAGE POPUP (ZERO CLIPPING / ZERO H-SCROLL) ===== */
  .op-v38-flag {
    position: relative !important; display: inline-flex !important; align-items: center !important; justify-content: center !important;
    width: 22px !important; height: 15px !important; border-radius: 3.5px !important; overflow: hidden !important;
    border: 1px solid rgba(255, 255, 255, 0.28) !important; box-shadow: 0 1px 4px rgba(0, 0, 0, 0.38) !important; flex-shrink: 0 !important;
  }
  .op-v38-flag::after {
    content: "" !important; position: absolute !important; inset: 0 !important;
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.16) 0%, rgba(255, 255, 255, 0) 52%, rgba(0, 0, 0, 0.12) 100%) !important;
    pointer-events: none !important;
  }
  .op-v38-flag svg { width: 100% !important; height: 100% !important; display: block !important; }

  .op-v38-sl-wrap { position: relative !important; margin: 6px 8px 6px !important; z-index: 80 !important; }
  .op-v38-sl-bar {
    display: flex !important; align-items: center !important; justify-content: space-between !important; gap: 8px !important;
    width: 100% !important; height: 37px !important; padding: 0 11px !important; border-radius: 11px !important;
    background: rgba(var(--op-ac-rgb), 0.09) !important; border: 1px solid rgba(var(--op-ac-rgb), 0.44) !important;
    color: var(--op-pop-txt) !important; font-size: 12px !important; font-weight: 600 !important;
    cursor: pointer !important; user-select: none !important; box-sizing: border-box !important;
  }
  .op-v38-sl-bar:hover, .op-v38-sl-bar.is-open {
    background: rgba(var(--op-ac-rgb), 0.17) !important; border-color: rgba(var(--op-ac-rgb), 0.70) !important;
  }
  .op-v38-sl-l, .op-v38-sl-r { display: inline-flex !important; align-items: center !important; gap: 7px !important; }
  .op-v38-sl-r { color: var(--op-ac) !important; font-weight: 700 !important; font-size: 12px !important; }
  .op-v38-chev { display: inline-flex !important; transition: transform 0.16s ease !important; }
  .is-open .op-v38-chev { transform: rotate(180deg) !important; }

  .op-v38-lpop {
    position: fixed !important;
    width: 244px !important;
    max-width: calc(100vw - 16px) !important;
    padding: 9px !important;
    border-radius: 15px !important;
    background: var(--op-pop-bg) !important;
    backdrop-filter: blur(20px) !important;
    -webkit-backdrop-filter: blur(20px) !important;
    border: 1px solid rgba(var(--op-ac-rgb), 0.48) !important;
    box-shadow: 0 16px 44px rgba(0, 0, 0, 0.58), inset 0 1px 0 rgba(255, 255, 255, 0.08) !important;
    display: none !important;
    flex-direction: column !important;
    gap: 7px !important;
    z-index: 99995 !important;
    box-sizing: border-box !important;
  }
  .op-v38-lpop.is-open { display: flex !important; }
  .op-v38-lp-hd {
    display: flex !important; align-items: center !important; justify-content: space-between !important;
    padding: 2px 4px 6px !important; border-bottom: 1px solid var(--op-pop-bd) !important;
    font-size: 11.5px !important; font-weight: 700 !important; color: var(--op-ac) !important;
  }
  .op-v38-lp-hd b {
    padding: 1px 7px !important; border-radius: 999px !important;
    background: rgba(var(--op-ac-rgb), 0.16) !important; border: 1px solid rgba(var(--op-ac-rgb), 0.38) !important; font-size: 10px !important;
  }
  .op-v38-lp-grid { display: grid !important; grid-template-columns: repeat(2, minmax(0, 1fr)) !important; gap: 6px !important; direction: ltr !important; }
  .op-v38-lp-opt {
    display: flex !important; align-items: center !important; gap: 7px !important; padding: 7px 8px !important; border-radius: 10px !important;
    background: var(--op-s-ico-bg) !important; border: 1px solid transparent !important; color: var(--op-pop-txt) !important;
    font-size: 12px !important; font-weight: 600 !important; text-decoration: none !important; cursor: pointer !important;
    white-space: nowrap !important; overflow: hidden !important;
  }
  .op-v38-lp-opt:hover { background: rgba(var(--op-ac-rgb), 0.16) !important; border-color: rgba(var(--op-ac-rgb), 0.48) !important; }
  .op-v38-lp-opt.is-active {
    background: linear-gradient(135deg, rgba(var(--op-ac-rgb), 0.24), rgba(var(--op-ac-rgb), 0.10)) !important;
    border-color: rgba(var(--op-ac-rgb), 0.65) !important; color: var(--op-ac) !important; font-weight: 700 !important;
  }
  .op-v38-lp-name { flex: 1 1 auto !important; overflow: hidden !important; text-overflow: ellipsis !important; }
  .op-v38-lp-dot {
    width: 6.5px !important; height: 6.5px !important; min-width: 6.5px !important; border-radius: 50% !important;
    background: var(--op-ac) !important; box-shadow: 0 0 8px rgba(var(--op-ac-rgb), 0.9) !important; flex-shrink: 0 !important;
  }

  /* ===== 4) PRO LOGIN PAGE: DIRECT .login-tools GLASS PILL (THEME + FLAG LANG SIDE-BY-SIDE!) ===== */
  body.op-v38-login {
    background-image:
      radial-gradient(circle at 18% 16%, rgba(var(--op-ac-rgb), 0.15), transparent 40%),
      radial-gradient(circle at 82% 84%, rgba(var(--op-ac-rgb), 0.11), transparent 44%),
      linear-gradient(rgba(148, 163, 184, 0.03) 1px, transparent 1px),
      linear-gradient(90deg, rgba(148, 163, 184, 0.03) 1px, transparent 1px) !important;
    background-size: 100% 100%, 100% 100%, 40px 40px, 40px 40px !important;
    background-attachment: fixed !important;
  }
  body.op-v38-login .op-v38-lcard {
    position: relative !important;
    background: var(--op-l-card) !important;
    backdrop-filter: blur(22px) !important;
    -webkit-backdrop-filter: blur(22px) !important;
    border: 1px solid var(--op-l-bd) !important;
    border-radius: 24px !important;
    box-shadow: var(--op-l-sh) !important;
    overflow: visible !important;
  }
  body.op-v38-login .op-v38-lcard::before {
    content: "" !important; position: absolute !important; top: 0 !important; left: 14% !important; right: 14% !important;
    height: 2.5px !important; border-radius: 99px !important;
    background: linear-gradient(90deg, transparent, var(--op-ac) 50%, transparent) !important;
    box-shadow: 0 0 14px rgba(var(--op-ac-rgb), 0.78) !important; pointer-events: none !important;
  }

  /* Direct styling of native <div class="login-tools"> containing BOTH theme picker & lang switch! */
  body.op-v38-login .login-tools {
    position: relative !important;
    inset: auto !important;
    top: auto !important; right: auto !important; left: auto !important; bottom: auto !important;
    display: inline-flex !important;
    flex-direction: row !important;
    flex-wrap: nowrap !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 8px !important;
    margin: 0 auto 14px !important;
    padding: 5px 7px !important;
    width: fit-content !important;
    border-radius: 15px !important;
    background: var(--op-s-ico-bg) !important;
    border: 1px solid var(--op-l-bd) !important;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.06), 0 6px 18px rgba(0, 0, 0, 0.22) !important;
    direction: ltr !important;
    z-index: 60 !important;
  }
  body.op-v38-login .op-v38-lcard > .login-tools {
    left: 50% !important;
    transform: translateX(-50%) !important;
  }
  /* Polish native Theme Picker button INSIDE .login-tools without breaking its native popover! */
  body.op-v38-login .login-tools > *:first-child {
    position: relative !important;
    display: inline-flex !important;
    align-items: center !important;
    margin: 0 !important;
  }
  body.op-v38-login .login-tools > *:first-child > button,
  body.op-v38-login .login-tools > button:first-child {
    position: static !important;
    inset: auto !important;
    transform: none !important;
    height: 34px !important;
    min-width: 36px !important;
    padding: 0 10px !important;
    margin: 0 !important;
    border-radius: 10px !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    background: rgba(var(--op-ac-rgb), 0.14) !important;
    border: 1px solid rgba(var(--op-ac-rgb), 0.44) !important;
    color: var(--op-ac) !important;
    cursor: pointer !important;
  }
  body.op-v38-login .login-tools > *:first-child > button:hover,
  body.op-v38-login .login-tools > button:first-child:hover {
    background: rgba(var(--op-ac-rgb), 0.24) !important;
    border-color: rgba(var(--op-ac-rgb), 0.72) !important;
  }
  .op-v42-lbtn {
    height: 34px !important;
    padding: 0 13px !important;
    border-radius: 10px !important;
    background: rgba(var(--op-ac-rgb), 0.14) !important;
    border: 1px solid rgba(var(--op-ac-rgb), 0.44) !important;
    color: var(--op-pop-txt) !important;
    display: inline-flex !important;
    align-items: center !important;
    gap: 8px !important;
    font-size: 12.6px !important;
    font-weight: 700 !important;
    line-height: 1 !important;
    cursor: pointer !important;
    margin: 0 !important;
    transition: all 0.15s ease !important;
  }
  .op-v42-lbtn:hover, .op-v42-lbtn.is-open {
    background: rgba(var(--op-ac-rgb), 0.24) !important;
    border-color: rgba(var(--op-ac-rgb), 0.72) !important;
  }

  .op-v40-login-logo-ring {
    width: 68px !important; height: 68px !important; margin: 2px auto 12px !important; border-radius: 20px !important;
    display: flex !important; align-items: center !important; justify-content: center !important;
    background: radial-gradient(circle at 30% 25%, rgba(var(--op-ac-rgb), 0.24), rgba(var(--op-ac-rgb), 0.04)) !important;
    border: 1px solid rgba(var(--op-ac-rgb), 0.48) !important;
    box-shadow: 0 10px 28px rgba(var(--op-ac-rgb), 0.20), inset 0 1px 0 rgba(255, 255, 255, 0.16) !important;
    padding: 7px !important; box-sizing: border-box !important;
  }
  .op-v40-login-logo-ring img, .op-v40-login-logo-ring svg {
    width: 48px !important; height: 48px !important; object-fit: contain !important; border-radius: 50% !important; display: block !important; margin: 0 !important;
  }

  .op-v38-inp-shell { position: relative !important; display: flex !important; align-items: center !important; width: 100% !important; }
  .op-v38-inp-ico { position: absolute !important; inset-inline-start: 13px !important; color: rgba(148, 163, 184, 0.85) !important; display: inline-flex !important; pointer-events: none !important; z-index: 2 !important; }
  .op-v38-inp-shell:focus-within .op-v38-inp-ico { color: var(--op-ac) !important; }
  body.op-v38-login .op-v38-lcard input[type="text"],
  body.op-v38-login .op-v38-lcard input[type="password"],
  body.op-v38-login .op-v38-lcard input[type="email"] {
    width: 100% !important; height: 44px !important; padding-inline-start: 40px !important; padding-inline-end: 40px !important;
    background-color: var(--op-l-inp) !important; border: 1px solid var(--op-l-inp-bd) !important;
    border-radius: 12px !important; color: var(--op-l-inp-txt) !important; font-size: 13.5px !important; box-sizing: border-box !important;
  }
  body.op-v38-login .op-v38-lcard input:focus {
    border-color: var(--op-ac) !important; box-shadow: 0 0 0 3.5px rgba(var(--op-ac-rgb), 0.18) !important; outline: none !important;
  }
  body.op-v38-login .op-v38-lcard input:-webkit-autofill,
  body.op-v38-login .op-v38-lcard input:-webkit-autofill:focus {
    -webkit-box-shadow: 0 0 0 1000px var(--op-l-inp) inset !important;
    -webkit-text-fill-color: var(--op-l-inp-txt) !important; caret-color: var(--op-l-inp-txt) !important;
  }
  .op-v38-eye {
    position: absolute !important; inset-inline-end: 9px !important; width: 30px !important; height: 30px !important;
    border-radius: 8px !important; border: none !important; background: transparent !important;
    color: rgba(148, 163, 184, 0.85) !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; cursor: pointer !important; z-index: 2 !important;
  }
  .op-v38-eye:hover { color: var(--op-ac) !important; background: var(--op-s-hover) !important; }
  body.op-v38-login .op-v38-lcard button[type="submit"],
  body.op-v38-login .op-v38-lcard input[type="submit"] {
    height: 45px !important; border-radius: 12px !important; font-weight: 800 !important; font-size: 14px !important;
    background: linear-gradient(135deg, var(--op-ac-light) 0%, var(--op-ac) 52%, var(--op-ac-dark) 100%) !important;
    border: 1px solid rgba(var(--op-ac-rgb), 0.60) !important; color: var(--op-ac-text) !important;
    box-shadow: 0 10px 26px rgba(var(--op-ac-rgb), 0.30), inset 0 1px 0 rgba(255, 255, 255, 0.35) !important;
  }
  body.op-v38-login .op-v38-lcard a[href*="t.me"],
  body.op-v38-login .op-v38-lcard a[href*="telegram"] {
    border-radius: 13px !important; background: linear-gradient(135deg, rgba(56, 189, 248, 0.14) 0%, rgba(14, 165, 233, 0.05) 100%) !important;
    border: 1px solid rgba(56, 189, 248, 0.34) !important;
  }
</style>
<script id="op-bot-ui-v38-js" data-ver="v42">
(function () {
  if (window.__OP_BOT_UI_V42__) return;
  window.__OP_BOT_UI_V42__ = true;

  var FLAGS = {
    FA: '<svg viewBox="0 0 28 20" shape-rendering="geometricPrecision"><rect width="28" height="6.7" fill="#239f40"/><rect y="6.65" width="28" height="6.7" fill="#ffffff"/><rect y="13.3" width="28" height="6.7" fill="#da0000"/><path d="M0 6.5h28M0 13.5h28" stroke="#ffffff" stroke-width=".6" stroke-dasharray="1.4 1"/><g fill="#da0000"><path d="M14 7.5c.3 0 .5.4.5 1.1v2.9c0 .7-.2 1.1-.5 1.1s-.5-.4-.5-1.1V8.6c0-.7.2-1.1.5-1.1Z"/><path d="M12.2 8.2c-.8.7-1 2.2-.3 3.2.5.7 1.2 1 2.1 1-.6-.4-1.1-1-1.2-1.8-.1-.9.2-1.7.6-2.4-.5 0-.9 0-1.2 0Zm3.6 0c.8.7 1 2.2.3 3.2-.5.7-1.2 1-2.1 1 .6-.4 1.1-1 1.2-1.8.1-.9-.2-1.7-.6-2.4.5 0 .9 0 1.2 0Z"/></g></svg>',
    EN: '<svg viewBox="0 0 28 20" shape-rendering="geometricPrecision"><rect width="28" height="20" fill="#b22234"/><g fill="#ffffff"><rect y="1.54" width="28" height="1.54"/><rect y="4.62" width="28" height="1.54"/><rect y="7.69" width="28" height="1.54"/><rect y="10.77" width="28" height="1.54"/><rect y="13.85" width="28" height="1.54"/><rect y="16.92" width="28" height="1.54"/></g><rect width="12.2" height="10.77" fill="#3c3b6e"/><g fill="#ffffff"><circle cx="2" cy="2" r=".65"/><circle cx="4.7" cy="2" r=".65"/><circle cx="7.4" cy="2" r=".65"/><circle cx="10.1" cy="2" r=".65"/><circle cx="3.35" cy="3.8" r=".65"/><circle cx="6.05" cy="3.8" r=".65"/><circle cx="8.75" cy="3.8" r=".65"/><circle cx="2" cy="5.5" r=".65"/><circle cx="4.7" cy="5.5" r=".65"/><circle cx="7.4" cy="5.5" r=".65"/><circle cx="10.1" cy="5.5" r=".65"/><circle cx="3.35" cy="7.2" r=".65"/><circle cx="6.05" cy="7.2" r=".65"/><circle cx="8.75" cy="7.2" r=".65"/><circle cx="2" cy="8.9" r=".65"/><circle cx="4.7" cy="8.9" r=".65"/><circle cx="7.4" cy="8.9" r=".65"/><circle cx="10.1" cy="8.9" r=".65"/></g></svg>',
    AR: '<svg viewBox="0 0 28 20" shape-rendering="geometricPrecision"><rect width="28" height="20" fill="#006c35"/><path d="M5.5 7.2h17M7 9.6h14M6.5 5.4h3m2.5 0h5m2.5 0h2" stroke="#ffffff" stroke-width="1.35" stroke-linecap="round"/><path d="M6.5 14.3h14.5l1.3-.9" stroke="#ffffff" stroke-width="1.35" stroke-linecap="round" fill="none"/></svg>',
    TR: '<svg viewBox="0 0 28 20" shape-rendering="geometricPrecision"><rect width="28" height="20" fill="#e30a17"/><circle cx="11.2" cy="10" r="5" fill="#ffffff"/><circle cx="12.6" cy="10" r="4" fill="#e30a17"/><polygon points="18.2,7.3 19,9.3 21.1,9.3 19.4,10.5 20,12.6 18.2,11.4 16.4,12.6 17,10.5 15.3,9.3 17.4,9.3" fill="#ffffff"/></svg>',
    RU: '<svg viewBox="0 0 28 20" shape-rendering="geometricPrecision"><rect width="28" height="6.7" fill="#ffffff"/><rect y="6.65" width="28" height="6.7" fill="#0039a6"/><rect y="13.3" width="28" height="6.7" fill="#d52b1e"/></svg>',
    ZH: '<svg viewBox="0 0 28 20" shape-rendering="geometricPrecision"><rect width="28" height="20" fill="#de2910"/><polygon points="6,2.8 6.9,5.5 9.7,5.5 7.4,7.1 8.3,9.8 6,8.1 3.7,9.8 4.6,7.1 2.3,5.5 5.1,5.5" fill="#ffde00"/><g fill="#ffde00"><circle cx="11.8" cy="3.1" r=".85"/><circle cx="13.5" cy="5.2" r=".85"/><circle cx="13.5" cy="7.9" r=".85"/><circle cx="11.8" cy="10" r=".85"/></g></svg>',
    ES: '<svg viewBox="0 0 28 20" shape-rendering="geometricPrecision"><rect width="28" height="5" fill="#aa151b"/><rect y="5" width="28" height="10" fill="#f1bf00"/><rect y="15" width="28" height="5" fill="#aa151b"/></svg>',
    DE: '<svg viewBox="0 0 28 20" shape-rendering="geometricPrecision"><rect width="28" height="6.7" fill="#111827"/><rect y="6.65" width="28" height="6.7" fill="#dd0000"/><rect y="13.3" width="28" height="6.7" fill="#ffce00"/></svg>',
    FR: '<svg viewBox="0 0 28 20" shape-rendering="geometricPrecision"><rect width="9.4" height="20" fill="#002395"/><rect x="9.3" width="9.4" height="20" fill="#ffffff"/><rect x="18.6" width="9.4" height="20" fill="#ed2939"/></svg>'
  };
  var LABELS = { FA: "فارسی", EN: "English", AR: "العربية", TR: "Türkçe", RU: "Русский", ZH: "中文", ES: "Español", DE: "Deutsch", FR: "Français" };
  var NAMED = {
    gold: "#f5c451", yellow: "#eab308", amber: "#f59e0b", emerald: "#10b981", green: "#22c55e",
    blue: "#3b82f6", sky: "#0ea5e9", cyan: "#06b6d4", teal: "#14b8a6", indigo: "#6366f1",
    purple: "#a855f7", violet: "#8b5cf6", red: "#ef4444", rose: "#f43f5e", crimson: "#dc2626", orange: "#f97316", overpay: "#10b981"
  };
  var SVG = {
    globe: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
    chev: '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>',
    user: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
    lock: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
    eye: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
    eyeOff: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>'
  };

  function parseRgb(str) {
    if (!str) return null;
    str = String(str).trim().toLowerCase();
    if (NAMED[str]) str = NAMED[str];
    var h = str.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
    if (h) {
      var x = h[1]; if (x.length === 3) x = x[0]+x[0]+x[1]+x[1]+x[2]+x[2];
      return [parseInt(x.slice(0,2),16), parseInt(x.slice(2,4),16), parseInt(x.slice(4,6),16)];
    }
    var m = str.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);
    return m ? [+m[1], +m[2], +m[3]] : null;
  }
  function isVibrant(rgb) {
    if (!rgb) return false;
    var mx = Math.max(rgb[0], rgb[1], rgb[2]), mn = Math.min(rgb[0], rgb[1], rgb[2]);
    return (mx - mn) >= 22 && mx >= 55;
  }
  function detectLivePrimary() {
    var csH = getComputedStyle(document.documentElement), csB = getComputedStyle(document.body);
    var vars = ["--primary", "--primaryLite", "--brand", "--theme-primary", "--theme-color", "--accent"];
    for (var i = 0; i < vars.length; i++) {
      var v = (csH.getPropertyValue(vars[i]) || csB.getPropertyValue(vars[i]) || "").trim();
      var rgb = parseRgb(v);
      if (isVibrant(rgb)) return rgb;
    }
    var dt = (document.documentElement.getAttribute("data-theme") || document.body.getAttribute("data-theme") || "").toLowerCase();
    if (dt && NAMED[dt]) return parseRgb(NAMED[dt]);
    return [59, 130, 246];
  }
  function detectIsLight() {
    var dm = (document.documentElement.getAttribute("data-mode") || document.body.getAttribute("data-mode") || "").toLowerCase();
    if (dm === "light") return true;
    if (dm === "dark") return false;
    var bg = parseRgb(getComputedStyle(document.body).backgroundColor);
    if (bg) {
      var luma = 0.299 * bg[0] + 0.587 * bg[1] + 0.114 * bg[2];
      if (luma > 165) return true;
      if (luma < 90) return false;
    }
    return /\blight\b/.test(((document.documentElement.className || "") + " " + (document.body.className || "")).toLowerCase());
  }
  function syncTheme() {
    var rgb = detectLivePrimary();
    var r = rgb[0], g = rgb[1], b = rgb[2];
    var root = document.documentElement;
    root.style.setProperty("--op-ac", "rgb(" + r + "," + g + "," + b + ")");
    root.style.setProperty("--op-ac-rgb", r + ", " + g + ", " + b);
    root.style.setProperty("--op-ac-light", "rgb(" + Math.min(255, Math.round(r + (255-r)*0.28)) + "," + Math.min(255, Math.round(g + (255-g)*0.28)) + "," + Math.min(255, Math.round(b + (255-b)*0.28)) + ")");
    root.style.setProperty("--op-ac-dark", "rgb(" + Math.round(r*0.78) + "," + Math.round(g*0.78) + "," + Math.round(b*0.78) + ")");
    root.style.setProperty("--op-ac-text", (0.299*r + 0.587*g + 0.114*b) > 165 ? "#0b1120" : "#ffffff");
    root.classList.toggle("op-v38-light", detectIsLight());
    var bf = getComputedStyle(document.body).fontFamily;
    if (bf && bf.length > 2) root.style.setProperty("--op-font", bf);
  }

  function fixTableActionIcons() {
    document.querySelectorAll("table td a, table td button").forEach(function (el) {
      if (el.classList.contains("op-v40-icon-btn")) return;
      var rect = el.getBoundingClientRect();
      if (rect.width < 18 || rect.width > 48 || rect.height < 18 || rect.height > 48) return;
      var txt = (el.textContent || "").trim();
      var hasIcon = !!el.querySelector("svg, i, img");
      if (hasIcon ? (txt.length <= 2) : (txt.length >= 1 && txt.length <= 3)) el.classList.add("op-v40-icon-btn");
    });
  }

  function langCodeOf(txt, href) {
    var s = ((href || "") + " " + (txt || "")).toLowerCase();
    if (/lang=fa|\bfa\b|فارسی/.test(s)) return "FA";
    if (/lang=ar|\bar\b|العربية/.test(s)) return "AR";
    if (/lang=tr|\btr\b|türkçe/.test(s)) return "TR";
    if (/lang=ru|\bru\b|русский/.test(s)) return "RU";
    if (/lang=zh|lang=cn|\bzh\b|\bcn\b|中文/.test(s)) return "ZH";
    if (/lang=es|\bes\b|español/.test(s)) return "ES";
    if (/lang=de|\bde\b|deutsch/.test(s)) return "DE";
    if (/lang=fr|\bfr\b|français/.test(s)) return "FR";
    return "EN";
  }
  function guessCurLang() {
    var u = (new URLSearchParams(window.location.search).get("lang") || "").slice(0,2).toUpperCase();
    if (u && FLAGS[u]) return u;
    var dl = (document.documentElement.getAttribute("lang") || "").slice(0,2).toUpperCase();
    if (dl && FLAGS[dl]) return dl;
    var t = (document.body.innerText || "").slice(0, 320);
    if (/[\u0600-\u06FF]/.test(t)) return /داشبورد|کاربران|ورود|نام کاربری|تنظیمات|پنل/.test(t) ? "FA" : "AR";
    if (/[\u4E00-\u9FFF]/.test(t)) return "ZH";
    if (/[\u0400-\u04FF]/.test(t)) return "RU";
    return "EN";
  }
  function collectLangLinks(scopeEl) {
    var raw = Array.from(scopeEl.querySelectorAll("a[href*='lang='], button[data-lang], a[data-lang], [onclick*='lang']"));
    if (raw.length < 2) {
      raw = Array.from(scopeEl.querySelectorAll("a, button")).filter(function (el) {
        if (el.closest("form") || /t\.me|telegram/i.test(el.getAttribute("href") || "")) return false;
        var t = (el.textContent || "").trim();
        return t.length > 0 && t.length <= 14 && /^(FA|EN|ZH|CN|TR|RU|AR|DE|FR|ES|فارسی|English|العربية|中文|Русский|Türkçe)$/i.test(t);
      });
    }
    if (raw.length < 2) return null;
    var cur = guessCurLang(), seen = {}, items = [];
    raw.forEach(function (el) {
      var href = el.getAttribute("href") || "";
      var code = langCodeOf(el.textContent, href);
      if (seen[code]) return;
      seen[code] = 1;
      items.push({
        code: code, label: LABELS[code] || (el.textContent || "").trim(), href: href,
        active: el.classList.contains("active") || el.classList.contains("is-active") || code === cur, el: el
      });
    });
    items.sort(function (a, b) {
      var r = function (x) { return x.code === "FA" ? 0 : (x.code === "EN" ? 1 : 2); };
      return r(a) - r(b);
    });
    var act = items.find(function (x) { return x.active; }) || items.find(function (x) { return x.code === cur; }) || items[0];
    return { items: items, activeItem: act, raw: raw, parent: raw[0].parentElement };
  }

  function createPortalLangPopup(items, activeItem) {
    var isFa = activeItem.code === "FA";
    var pop = document.createElement("div");
    pop.className = "op-v38-lpop";
    pop.innerHTML =
      '<div class="op-v38-lp-hd"><span>' + (isFa ? "انتخاب زبان پنل" : "Panel Language") + '</span><b>' + items.length + '</b></div>' +
      '<div class="op-v38-lp-grid"></div>';
    var grid = pop.querySelector(".op-v38-lp-grid");
    items.forEach(function (it) {
      var a = document.createElement("a");
      a.className = "op-v38-lp-opt" + (it.code === activeItem.code ? " is-active" : "");
      a.href = it.href || "javascript:void(0)";
      a.innerHTML =
        '<span class="op-v38-flag">' + (FLAGS[it.code] || FLAGS.EN) + '</span>' +
        '<span class="op-v38-lp-name"' + ((it.code === "FA" || it.code === "AR") ? ' dir="rtl"' : '') + '>' + it.label + '</span>' +
        (it.code === activeItem.code ? '<span class="op-v38-lp-dot"></span>' : '');
      a.addEventListener("click", function (ev) {
        if (!it.href || it.href === "#") { ev.preventDefault(); pop.classList.remove("is-open"); it.el.click(); }
      });
      grid.appendChild(a);
    });
    document.body.appendChild(pop);
    return pop;
  }

  function positionPortalPopup(pop, anchorEl, placeAbove) {
    var r = anchorEl.getBoundingClientRect();
    var popW = Math.min(246, window.innerWidth - 16);
    pop.style.width = popW + "px";
    var left = placeAbove ? (r.right - popW) : (r.left + r.width / 2 - popW / 2);
    if (left < 10) left = r.left;
    left = Math.max(10, Math.min(left, window.innerWidth - popW - 10));
    pop.style.left = Math.round(left) + "px";
    pop.style.right = "auto";
    if (placeAbove) {
      pop.style.top = "auto";
      pop.style.bottom = Math.max(10, Math.round(window.innerHeight - r.top + 8)) + "px";
    } else {
      pop.style.bottom = "auto";
      pop.style.top = Math.round(r.bottom + 8) + "px";
    }
  }

  function enhanceBotSidebar() {
    var sider = document.querySelector("aside, .sidebar, #sidebar, nav.sidebar");
    if (!sider) {
      var dash = Array.from(document.querySelectorAll("a")).find(function (a) {
        return /داشبورد|Dashboard|دسته‌بندی|نمایندگی/i.test((a.textContent || "").trim());
      });
      if (dash) sider = dash.closest("aside, nav, div[class*='side'], div[class*='nav']") || (dash.parentElement && dash.parentElement.parentElement);
    }
    if (!sider) return;
    sider.classList.add("op-v38-sidebar");

    var ld = collectLangLinks(sider);
    if (ld && !sider.querySelector(".op-v38-sl-wrap")) {
      var isFa = ld.activeItem.code === "FA";
      var wrap = document.createElement("div"); wrap.className = "op-v38-sl-wrap";
      var bar = document.createElement("div"); bar.setAttribute("role", "button"); bar.setAttribute("tabindex", "0"); bar.className = "op-v38-sl-bar";
      bar.innerHTML =
        '<span class="op-v38-sl-l">' + SVG.globe + '<span>' + (isFa ? "تغییر زبان" : "Language") + '</span></span>' +
        '<span class="op-v38-sl-r"><span class="op-v38-flag">' + (FLAGS[ld.activeItem.code] || FLAGS.EN) + '</span><span>' + ld.activeItem.label + '</span><span class="op-v38-chev">' + SVG.chev + '</span></span>';

      var pop = createPortalLangPopup(ld.items, ld.activeItem);
      var closePop = function () { pop.classList.remove("is-open"); bar.classList.remove("is-open"); };
      bar.addEventListener("click", function (ev) {
        ev.preventDefault(); ev.stopPropagation();
        if (!pop.classList.contains("is-open")) {
          positionPortalPopup(pop, bar, true);
          pop.classList.add("is-open"); bar.classList.add("is-open");
        } else closePop();
      });
      document.addEventListener("click", function (ev) { if (!wrap.contains(ev.target) && !pop.contains(ev.target)) closePop(); });
      window.addEventListener("resize", closePop);
      sider.addEventListener("scroll", closePop, { passive: true });

      wrap.appendChild(bar);
      if (ld.parent && ld.parent !== sider && ld.parent.querySelectorAll("a,button").length <= ld.raw.length + 1) {
        ld.parent.parentNode.insertBefore(wrap, ld.parent); ld.parent.classList.add("op-v38-hide");
      } else {
        ld.raw[0].parentNode.insertBefore(wrap, ld.raw[0]);
        ld.raw.forEach(function (el) { el.classList.add("op-v38-hide"); });
      }
    }

    var curFile = (window.location.pathname.split("/").pop() || "index.php").toLowerCase();
    Array.from(sider.querySelectorAll("a")).forEach(function (a) {
      if (a.closest(".op-v38-sl-wrap, .op-v38-hide")) return;
      var href = (a.getAttribute("href") || "").toLowerCase();
      if (!href || href.indexOf("lang=") !== -1 || /t\.me|telegram/i.test(href)) return;
      if (a.classList.contains("btn") || a.classList.contains("brand")) return;
      var rect = a.getBoundingClientRect();
      if (rect.height > 62) return;

      a.classList.add("op-v38-nav-item");
      var linkFile = href.split("?")[0].split("/").pop();
      var isAct =
        a.classList.contains("active") || a.classList.contains("is-active") || a.classList.contains("selected") ||
        a.getAttribute("aria-current") === "page" || (a.parentElement && a.parentElement.classList.contains("active")) ||
        (curFile && linkFile === curFile && (href.indexOf("?") === -1 || window.location.search === href.slice(href.indexOf("?"))));
      if (isAct) a.classList.add("op-v38-nav-active");

      if (!a.querySelector(".op-v38-ico")) {
        var iconEl = a.querySelector("svg, i, .icon, .nav-icon, .menu-icon, .ico");
        if (iconEl) {
          var box = document.createElement("span"); box.className = "op-v38-ico";
          iconEl.parentNode.insertBefore(box, iconEl); box.appendChild(iconEl);
        } else {
          var fc = a.firstElementChild;
          if (fc && (fc.textContent || "").trim().length <= 3 && !fc.classList.contains("badge")) fc.classList.add("op-v38-ico");
          else {
            var tn = Array.from(a.childNodes).find(function (n) { return n.nodeType === 3 && n.nodeValue.trim(); });
            if (tn) {
              var m = tn.nodeValue.match(/^(\s*)([\u{1F300}-\u{1FAFF}\u2600-\u27BF\u2300-\u23FF][\uFE0F\u200D\u{1F300}-\u{1FAFF}]*)\s+(.+)$/u);
              if (m) { var sp = document.createElement("span"); sp.className = "op-v38-ico"; sp.textContent = m[2]; tn.nodeValue = m[3]; a.insertBefore(sp, tn); }
            }
          }
        }
      }
    });
  }

  function enhanceBotLogin() {
    document.body.classList.add("op-v38-login");
    var form = document.querySelector("form");
    if (!form) return;

    var card =
      form.closest(".login-card, .auth-card, .login-box, .card, .panel-card") ||
      (form.parentElement && form.parentElement !== document.body && form.parentElement.offsetHeight < window.innerHeight * 0.92 ? form.parentElement : null);
    if (!card) return;
    card.classList.add("op-v38-lcard");

    var logoImg = card.querySelector("img");
    if (logoImg && !logoImg.closest(".op-v40-login-logo-ring")) {
      var ring = document.createElement("div"); ring.className = "op-v40-login-logo-ring";
      logoImg.parentNode.insertBefore(ring, logoImg); ring.appendChild(logoImg);
    }

    // Use native <div class="login-tools"> directly (it ALREADY holds BOTH ov_theme_picker_html + ov_lang_switch_html!)
    var tools = document.querySelector(".login-tools");
    if (tools) {
      // Ensure .login-tools sits cleanly at the top inside card
      if (!card.contains(tools)) card.insertBefore(tools, card.firstChild);

      var ld = collectLangLinks(tools) || collectLangLinks(card);
      if (ld && !tools.querySelector(".op-v42-lbtn")) {
        var lBtn = document.createElement("button");
        lBtn.type = "button";
        lBtn.className = "op-v42-lbtn";
        lBtn.innerHTML =
          '<span class="op-v38-flag">' + (FLAGS[ld.activeItem.code] || FLAGS.EN) + '</span>' +
          '<span>' + ld.activeItem.label + '</span>' +
          '<span class="op-v38-chev">' + SVG.chev + '</span>';

        var lPop = createPortalLangPopup(ld.items, ld.activeItem);
        lBtn.addEventListener("click", function (ev) {
          ev.preventDefault(); ev.stopPropagation();
          if (!lPop.classList.contains("is-open")) {
            positionPortalPopup(lPop, lBtn, false);
            lPop.classList.add("is-open"); lBtn.classList.add("is-open");
          } else {
            lPop.classList.remove("is-open"); lBtn.classList.remove("is-open");
          }
        });
        document.addEventListener("click", function (ev) {
          if (!lBtn.contains(ev.target) && !lPop.contains(ev.target)) {
            lPop.classList.remove("is-open"); lBtn.classList.remove("is-open");
          }
        });

        // Hide ONLY the raw language links container inside .login-tools & insert our flag pill right beside the theme picker!
        if (ld.parent && ld.parent !== tools && ld.parent !== card && ld.parent.querySelectorAll("a,button").length <= ld.raw.length + 1) {
          ld.parent.classList.add("op-v38-hide");
        } else {
          ld.raw.forEach(function (el) { el.classList.add("op-v38-hide"); });
        }
        tools.appendChild(lBtn);
      }
    }

    Array.from(form.querySelectorAll("input[type='text'], input[type='password'], input[type='email']")).forEach(function (inp) {
      if (inp.closest(".op-v38-inp-shell")) return;
      var isPwd = inp.type === "password";
      var shell = document.createElement("div"); shell.className = "op-v38-inp-shell";
      inp.parentNode.insertBefore(shell, inp);
      var ico = document.createElement("span"); ico.className = "op-v38-inp-ico"; ico.innerHTML = isPwd ? SVG.lock : SVG.user;
      shell.appendChild(ico); shell.appendChild(inp);
      if (isPwd) {
        var eye = document.createElement("button"); eye.type = "button"; eye.className = "op-v38-eye"; eye.innerHTML = SVG.eye;
        eye.addEventListener("click", function () {
          var show = inp.type === "password"; inp.type = show ? "text" : "password"; eye.innerHTML = show ? SVG.eyeOff : SVG.eye;
        });
        shell.appendChild(eye);
      }
    });

    document.addEventListener("click", function () { setTimeout(syncTheme, 20); setTimeout(syncTheme, 130); }, true);
  }

  function boot() {
    syncTheme();
    var obs = new MutationObserver(function () { syncTheme(); });
    obs.observe(document.documentElement, { attributes: true, attributeFilter: ["class", "style", "data-theme", "data-mode", "data-accent", "data-color"] });
    obs.observe(document.body, { attributes: true, attributeFilter: ["class", "style", "data-theme", "data-mode", "data-accent", "data-color"] });

    var isLogin = /login\.php/i.test(window.location.pathname) || (!!document.querySelector("form input[type='password']") && !document.querySelector("aside, .sidebar, #sidebar"));
    if (isLogin) enhanceBotLogin();
    else {
      enhanceBotSidebar();
      fixTableActionIcons();
      setTimeout(fixTableActionIcons, 400);
    }
    document.addEventListener("click", function () { setTimeout(syncTheme, 25); setTimeout(syncTheme, 150); }, true);
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();
})();
</script>
<?php endif; ?>
