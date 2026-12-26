<?php
/**
 * Owner panel UI kit: layout, navigation, helpers.
 * Uses the same design system as the Overal admin panel (../admin/style.css).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../../settings/jdf.php';

if (empty($_SESSION['ovt']) || !defined('OVERAL_TENANT_ID')) {
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'api.php') { http_response_code(401); exit('{"ok":false,"error":"login"}'); }
    header('Location: login.php');
    exit;
}
ov_handle_lang_switch(function ($l) {
    $_SESSION['plang'] = $l;
    overal_q("UPDATE tenants SET panel_lang=? WHERE id=?", 'si', $l, OVERAL_TENANT_ID);
});
ov_handle_theme_switch(function ($v) {
    $_SESSION['ptheme'] = $v;
    overal_q("UPDATE tenants SET panel_theme=? WHERE id=?", 'si', $v, OVERAL_TENANT_ID);
});
if (empty($GLOBALS['OV_NO_TRANSLATE'])) ov_begin_output();

function h($s) { return ov_protect(htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8')); }
/** Escape static text (it is still translated in English mode). */
function hs($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function fa_num($n) { return ov_num($n); }
function money($n) { return fa_num(number_format((float)$n)); }
function jd($ts, $fmt = 'Y/m/d') { $ts = is_numeric($ts) ? (int)$ts : strtotime((string)$ts); return $ts ? fa_num(ov_date($fmt, $ts)) : '—'; }
function en_num($s) { return strtr((string)$s, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٬'=>'',','=>'']); }
function post_int($k, $d = 0) { $v = preg_replace('/[^0-9\-]/', '', en_num($_POST[$k] ?? '')); return $v === '' || $v === '-' ? $d : (int)$v; }
function post_num($k, $d = 0) { $v = preg_replace('/[^0-9.\-]/', '', en_num($_POST[$k] ?? '')); return $v === '' ? $d : (float)$v; }
function post_str($k, $max = 255) { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }

function csrf_token() { if (empty($_SESSION['pcsrf'])) $_SESSION['pcsrf'] = bin2hex(random_bytes(16)); return $_SESSION['pcsrf']; }
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check()
{
    if (!hash_equals($_SESSION['pcsrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('درخواست نامعتبر است. صفحه را دوباره باز کنید.'); }
}
function flash($type, $msg) { $_SESSION['pflash'][] = [$type, $msg]; }
function back($q = '') { header('Location: ' . basename($_SERVER['SCRIPT_NAME']) . ($q !== '' ? '?' . $q : '')); exit; }

/** Prepared query on the bot database. SELECT returns rows, others return affected rows. */
function q($sql, $types = '', ...$params)
{
    global $conn;
    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new RuntimeException('خطای دیتابیس: ' . $conn->error);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) throw new RuntimeException('خطای دیتابیس: ' . $stmt->error);
    $res = $stmt->get_result();
    $out = $res ? $res->fetch_all(MYSQLI_ASSOC) : $stmt->affected_rows;
    $stmt->close();
    return $out;
}
function q1($sql, $types = '', ...$params) { $r = q($sql, $types, ...$params); return is_array($r) ? ($r[0] ?? null) : null; }
function qv($sql, $types = '', ...$params) { $r = q1($sql, $types, ...$params); return $r ? reset($r) : null; }

/** Run a POST handler with CSRF check, error flash and redirect. */
function handle_post(callable $fn, $redirect = '')
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    csrf_check();
    try { $fn($_POST['action'] ?? ''); }
    catch (Throwable $e) { flash('error', $e->getMessage()); }
    back($redirect);
}

function svg($d, $size = 20) { return '<svg viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>'; }
const ICONS = [
    'image'  => '<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
    'upload' => '<path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
    'chat'   => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8.5 11h7M8.5 14h4"/>',
    'home'   => '<path d="M3 12l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>',
    'users'  => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'orders' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/>',
    'pay'    => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
    'server' => '<rect x="4" y="4" width="16" height="6" rx="1.5"/><rect x="4" y="14" width="16" height="6" rx="1.5"/><path d="M8 7h.01M8 17h.01"/>',
    'cat'    => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M17.5 14v7M14 17.5h7"/>',
    'plan'   => '<path d="M6 3h12l4 6-10 12L2 9z"/><path d="M2 9h20"/>',
    'volume' => '<path d="M12 2v20M2 12h20"/><circle cx="12" cy="12" r="9"/>',
    'tag'    => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
    'gift'   => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v9H5v-9M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
    'app'    => '<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/>',
    'backup' => '<path d="M4 7v10c0 1.7 3.6 3 8 3s8-1.3 8-3V7"/><ellipse cx="12" cy="7" rx="8" ry="3"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
    'gear'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
    'cart'   => '<path d="M3 4h2l2.4 11h11L21 8H7"/><circle cx="9.5" cy="19.5" r="1.3"/><circle cx="17.5" cy="19.5" r="1.3"/>',
    'coin'   => '<circle cx="12" cy="12" r="9"/><path d="M15 9.5c-.5-1-1.6-1.5-3-1.5-1.7 0-3 .9-3 2s1.3 1.7 3 2 3 .9 3 2-1.3 2-3 2c-1.4 0-2.5-.5-3-1.5M12 6v2M12 16v2"/>',
    'chat'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    'check'  => '<path d="M20 6 9 17l-5-5"/>',
    'plus'   => '<path d="M12 5v14M5 12h14"/>',
    'card'   => '<rect x="2" y="5" width="20" height="14" rx="2.5"/><path d="M2 10h20"/><circle cx="17" cy="15" r="1.2"/>',
    'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
    'shield' => '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.3 7.5 9.5 4.3-1.2 7.5-4.9 7.5-9.5V6z"/><path d="m9 12 2 2 4-4"/>',
    'ticket' => '<path d="M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z"/><path d="M13 6v12" stroke-dasharray="2 2"/>',
    'chart'  => '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>',
    'pie'    => '<path d="M21 12A9 9 0 1 1 12 3v9z"/><path d="M15 3.5A9 9 0 0 1 20.5 9H15z"/>',
    'wallet' => '<path d="M20 7H5a2 2 0 0 1 0-4h13v4"/><path d="M3 5v14a2 2 0 0 0 2 2h15V7"/><path d="M16 14h.01"/>',
    'crown'  => '<path d="m3 7 4.5 4L12 4l4.5 7L21 7l-2 12H5z"/>',
    'route'  => '<circle cx="6" cy="19" r="2.5"/><circle cx="18" cy="5" r="2.5"/><path d="M8.5 19H16a3.5 3.5 0 0 0 0-7H8a3.5 3.5 0 0 1 0-7h7.5"/>',
    'box'    => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
    'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h3l6 4V6L7 10H4a1 1 0 0 0-1 1z"/><path d="M16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/>',
    'sliders'=> '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
    'text'   => '<path d="M4 6V4h16v2M12 4v16M9 20h6"/>',
    'up'     => '<path d="m6 15 6-6 6 6"/>',
    'down'   => '<path d="m6 9 6 6 6-6"/>',
    'copy'   => '<rect x="8" y="8" width="12" height="12" rx="2.5"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
    'phone'  => '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M11 18.5h2"/>',
    'key'    => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M14.5 8.5l2 2"/>',
    'bolt'   => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
    'more'   => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
    'trash'  => '<path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/>',
    'eye'    => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
    'edit'   => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
    'send'   => '<path d="M21 3 3 10.5l7 2.5 2.5 7z"/><path d="m10 13 4-4"/>',
    'refresh'=> '<path d="M20 11a8 8 0 0 0-14.6-4.5L4 8M4 4v4h4M4 13a8 8 0 0 0 14.6 4.5L20 16M20 20v-4h-4"/>',
    'brush'  => '<path d="M9.06 11.9 17 4a2.1 2.1 0 0 1 3 3l-7.9 7.94"/><path d="M7.07 14.94c-1.66 0-3 1.35-3 3.02 0 1.33-2.5 1.52-2 2.02 1.08 1.1 2.49 2.02 4 2.02 2.2 0 4-1.8 4-4.04a3.01 3.01 0 0 0-3-3.02z"/>',
];
/* v46: back to the plain list of v43 (heading + links); pages an admin may not open are left out */
const PANEL_NAV = [
    ['', 'عمومی', ['index.php' => ['داشبورد', 'home'], 'users.php' => ['کاربران', 'users'], 'user.php' => ['جزئیات کاربر', 'search'], 'orders.php' => ['سفارش‌ها', 'orders'],
        'servers.php' => ['سرورها', 'server'], 'agents.php' => ['نمایندگی‌ها', 'shield'], 'invoices.php' => ['فاکتور همکاران', 'card'], 'tickets.php' => ['تیکت‌ها', 'ticket'], 'reports.php' => ['گزارش‌ها', 'chart'],
        'stats.php' => ['آمار حرفه‌ای', 'pie'], 'finance.php' => ['بخش مالی', 'wallet'], 'admins.php' => ['ادمین‌ها', 'crown']]],
    ['shop', 'فروشگاه', ['category.php' => ['دسته‌بندی‌ها', 'cat'], 'plans.php' => ['پلن‌ها', 'plan'], 'rahgozar.php' => ['پلن رهگذر', 'route'],
        'volume.php' => ['حجم و زمان اضافه', 'volume'], 'pays.php' => ['پرداخت‌ها', 'pay'], 'gateways.php' => ['درگاه‌های پرداخت', 'card'], 'aireceipt.php' => ['تأیید هوشمند رسید', 'shield'],
        'discount.php' => ['کد تخفیف', 'tag'], 'offers.php' => ['تخفیف ویژه و شگفت‌انگیز', 'bolt'], 'gift.php' => ['هدیه', 'gift'], 'ready.php' => ['کانفیگ آماده', 'box'], 'software.php' => ['نرم‌افزارها', 'app']]],
    ['bot', 'ربات', ['broadcast.php' => ['پیام همگانی', 'megaphone'], 'botsettings.php' => ['تنظیمات ربات', 'sliders'], 'flags.php' => ['وضعیت دکمه‌ها', 'sliders'],
        'texts.php' => ['متن‌های ربات', 'text'], 'welcome.php' => ['پیام خوشامد', 'chat'], 'guide.php' => ['آموزش اتصال', 'app'], 'happ.php' => ['اتصال آیفون (Happ)', 'app'], 'buttons.php' => ['ظاهر دکمه‌ها', 'brush'], 'certificate.php' => ['گواهی دامنه', 'lock'], 'miniui.php' => ['ظاهر مینی‌اپ', 'phone'], 'minitheme.php' => ['تم مینی‌اپ', 'brush']]],
    ['sys', 'سیستم', ['backup.php' => ['بکاپ', 'backup'], 'settings.php' => ['تنظیمات پنل', 'gear']]],
];

/* ---------- v45: who is using the panel and what they may open ---------- */

/** Telegram id of a bot admin using the panel, 0 for the owner. */
function panel_admin_uid()
{
    global $admin;
    $u = (int)($_SESSION['tgu'] ?? 0);
    return ($u > 0 && $u !== (int)$admin && ($_SESSION['username'] ?? '') !== 'owner') ? $u : 0;
}
/** May the current person use this permission? '' = everyone, 'owner' = only the owner. */
function panel_can($perm)
{
    static $have = null;
    $uid = panel_admin_uid();
    if ($perm === '' || !$uid) return true;
    if ($perm === 'owner') return false;
    if ($have === null) $have = ov_perm_resolve(json_decode((string)qv("SELECT value FROM setting WHERE type='ADMIN_PERMS'"), true) ?: [], $uid);
    return in_array($perm, $have, true);
}
function panel_page_perm($file) { return OV_PANEL_PAGE_PERM[$file] ?? 'owner'; }
/** Stops pages (and api actions) this admin may not open. */
function panel_gate()
{
    $uid = panel_admin_uid();
    if (!$uid) return;
    // an admin who was removed (or lost «پنل وب») is logged out at once
    $row = q1("SELECT isAdmin FROM users WHERE userid=?", 's', (string)$uid);
    if (empty($row['isAdmin']) || !panel_can('webpanel')) { $_SESSION = []; session_destroy(); header('Location: login.php?e=perm'); exit; }
    $file = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    if ($file === 'api.php') {
        $need = OV_PANEL_API_PERM[$_GET['a'] ?? ''] ?? 'owner';
        if (!panel_can($need)) { http_response_code(403); header('Content-Type: application/json'); exit('{"ok":false,"error":"perm","msg":"به این بخش دسترسی ندارید."}'); }
        return;
    }
    if (panel_can(panel_page_perm($file))) return;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { http_response_code(403); exit('به این بخش دسترسی ندارید.'); }
    page_head('دسترسی ندارید');
    echo '<main class="wrap"><section class="card empty-card"><div class="empty-ico">' . svg(ICONS['shield'], 26) . '</div><h2>به این بخش دسترسی ندارید</h2>'
       . '<p>مالک ربات این بخش را برای شما باز نکرده است. اگر لازم دارید، از او بخواهید در «ادمین‌ها» دسترسی آن را روشن کند.</p><a class="btn primary" href="index.php">برگشت به داشبورد</a></section></main>';
    page_foot();
    exit;
}

function stat_card($label, $value, $icon, $tone = '')
{
    return '<div class="stat ' . $tone . '"><i class="ico">' . svg(ICONS[$icon], 22) . '</i><div><span>' . $label . '</span><b>' . $value . '</b></div></div>';
}

/** Remaining-time ring (same component as the admin panel). */
function ring_html($left, $total, $size = '')
{
    $pct = $total ? max(0, min(100, 100 * $left / $total)) : 0;
    $tone = $left <= 3 ? 'bad' : (($left <= 7 || $pct < 25) ? 'warn' : 'ok');
    return '<div class="dring pulse ' . $tone . ' ' . $size . '" style="--p:' . round($pct, 1) . '">'
        . '<svg viewBox="0 0 120 120" aria-hidden="true"><circle class="trk" cx="60" cy="60" r="52"/><circle class="arc" cx="60" cy="60" r="52" pathLength="100"/></svg>'
        . '<div class="dring-in"><b>' . fa_num($left) . '</b><span>روز مانده</span></div></div>';
}

function page_head($title)
{
    $current = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $t = OVERAL_TENANT;
    ?><!doctype html>
<html lang="<?= ov_lang() ?>" dir="<?= ov_dir() ?>"<?= ov_theme_html_attrs() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#060a13">
<title><?= hs($title) ?> | پنل ربات</title>
<link rel="icon" type="image/png" href="../assets/brand/favicon.png">
<?= ov_theme_head() ?>
<link rel="stylesheet" href="../admin/style.css?v=<?= (int)@filemtime(__DIR__ . '/../../admin/style.css') ?>">
<link rel="stylesheet" href="assets/panel.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/panel.css') ?>">
<script>window.CSRF=<?= json_encode(csrf_token()) ?>;window.I18N=<?= ov_js_dict() ?>;</script>
<script src="../admin/ui.js?v=2"></script>
</head>
<body class="has-nav">
<header class="topbar">
  <button class="menu-btn" type="button" aria-label="منو" onclick="document.body.classList.toggle('nav-open')"><?= svg('<path d="M4 6h16M4 12h16M4 18h16"/>', 22) ?></button>
  <div class="brand"><img src="../assets/brand/overal-logo-white.png" alt=""></div>
  <span class="page-title"><?= hs($title) ?></span>
  <?= ov_theme_picker_html('top') ?>
  <?= ov_lang_switch_html() ?>
</header>
<aside class="sidenav">
  <div class="brand side-brand"><img src="../assets/brand/overal-logo-white.png" alt=""><span>پنل ربات</span></div>
  <?php if (tenant_feature('app') && panel_can('app')): /* v57: switch to the app panel */ ?>
  <a class="app-switch" href="app.php"><span><?= svg(ICONS['phone'], 18) ?></span><b>برنامه اختصاصی</b><i>🔒</i></a>
  <style>.app-switch{display:flex;align-items:center;gap:10px;margin:0 0 12px;padding:11px 12px;border-radius:14px;text-decoration:none;color:#fff;background:linear-gradient(135deg,#7C5CFF,#12D6C5);box-shadow:0 8px 26px -10px #7C5CFF;font-size:14px}.app-switch b{flex:1}.app-switch span{display:grid;place-items:center;width:28px;height:28px;border-radius:9px;background:rgba(255,255,255,.2)}[dir=ltr] .app-switch i{transform:scaleX(-1)}</style>
  <?php endif; ?>
  <nav>
  <?php foreach (PANEL_NAV as [$gk, $gl, $items]):
      $links = '';
      foreach ($items as $file => [$label, $icon]) {
          if (!panel_can(panel_page_perm($file))) continue;
          $links .= '<a href="' . $file . '" class="' . ($current === $file ? 'active' : '') . '">' . svg(ICONS[$icon]) . '<span>' . $label . '</span>' . (panel_locked_info($file) ? '<em class="nav-lock" title="با حمایت از پروژه فعال می‌شود">🔒</em>' : '') . '</a>';
      }
      if ($links === '') continue;
      echo '<b class="nav-h">' . $gl . '</b>' . $links; ?>
  <?php endforeach; ?>
  </nav>
  <?= ov_support_button(OV_SUPPORT_HANDLE, 'side') ?>
  <?= ov_theme_picker_html('side') ?>
  <?= ov_lang_switch_html() ?>
  <div class="side-user">
    <span class="avatar"><?= h(mb_strtoupper(mb_substr(ltrim(tenant_display_name($t), '@'), 0, 1))) ?></span>
    <div><b><?= h(tenant_display_name($t)) ?></b><span class="muted small" dir="ltr">@<?= h($t['bot_username']) ?></span></div>
  </div>
  <a class="btn ghost sm block side-out" href="exit.php">خروج از پنل</a>
</aside>
<div class="nav-backdrop" onclick="document.body.classList.remove('nav-open')"></div>
<div class="page-h"><h1><?= hs($title) ?></h1></div>
<?php
    // v50: announcement from the Overal management (main panel → پیام همگانی → صاحبان ربات)
    $ob = json_decode((string)(function_exists('overal_setting') ? overal_setting('OWNER_BANNER', '') : ''), true);
    if ($ob && (int)($ob['until'] ?? 0) > time() && (empty($ob['ids']) || in_array((int)OVERAL_TENANT_ID, array_map('intval', (array)$ob['ids']), true))) {
        echo '<div class="ob-banner ' . hs($ob['tone'] ?? 'info') . '" id="obB" data-j="' . (int)($ob['job'] ?? 0) . '"><span>📣</span><div>' . strip_tags((string)$ob['text'], '<b><i><a>') . '</div>'
           . '<button type="button" aria-label="بستن" onclick="try{localStorage.setItem(\'obB\',this.parentNode.dataset.j)}catch(e){};this.parentNode.remove()">✕</button></div>'
           . '<script>try{var b=document.getElementById("obB");if(b&&localStorage.getItem("obB")===b.dataset.j)b.remove()}catch(e){}</script>';
    }
    echo '<div class="flashes">';
    foreach ($_SESSION['pflash'] ?? [] as [$type, $msg]) echo '<div class="flash ' . hs($type) . '">' . hs($msg) . '</div>';
    unset($_SESSION['pflash']);
    echo '</div>';
}

function page_foot()
{
    ?>
<div class="toast" id="toast" hidden></div>
<script>
var CSRF=window.CSRF;
function fa2en(s){return String(s).replace(/[۰-۹]/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);});}
function fmtMoney(i){var v=fa2en(i.value).replace(/[^0-9]/g,'');i.value=v?Number(v).toLocaleString('en-US'):'';}
function openDlg(id){var d=document.getElementById(id);if(d&&d.showModal)d.showModal();}
function filterRows(inp,sel){var q=inp.value.trim().toLowerCase();document.querySelectorAll(sel).forEach(function(r){r.hidden=q&&r.textContent.toLowerCase().indexOf(q)<0;});}
/* fill an edit dialog from a row's data-* JSON */
function editRow(dlg,data){var d=document.getElementById(dlg),f=d.querySelector('form');Object.keys(data).forEach(function(k){var el=f.elements[k];if(!el)return;if(el.type==='checkbox')el.checked=!!+data[k];else el.value=data[k]==null?'':data[k];});d.showModal();}
/* v45: forms with data-confirm ask in a small dialog instead of the browser's confirm() */
(function(){
  var dlg=null, pending=null;
  function make(){
    dlg=document.createElement('dialog'); dlg.className='sheet mini ov-confirm';
    dlg.innerHTML='<div class="mini-body"><div class="ovc-ico"></div><p class="ovc-msg"></p><div class="btn-row"><button type="button" class="btn danger ovc-yes"></button><button type="button" class="btn ghost ovc-no"></button></div></div>';
    dlg.querySelector('.ovc-yes').textContent=(window.T?T('بله، انجام شود'):'بله، انجام شود');
    dlg.querySelector('.ovc-no').textContent=(window.T?T('انصراف'):'انصراف');
    dlg.querySelector('.ovc-no').onclick=function(){pending=null;dlg.close();};
    dlg.querySelector('.ovc-yes').onclick=function(){var f=pending;pending=null;dlg.close();if(f){f.dataset.ok='1';if(f.requestSubmit)f.requestSubmit(by&&by.form===f?by:undefined);else f.submit();}};
    document.body.appendChild(dlg);
  }
  var by=null;
  document.addEventListener('submit',function(e){
    var f=e.target, sb=e.submitter||null, msg=(f.dataset&&f.dataset.confirm)||(sb&&sb.dataset&&sb.dataset.ask)||'';
    if(!msg||f.dataset.ok==='1'){ if(f.dataset) delete f.dataset.ok; return; }
    e.preventDefault(); if(!dlg) make(); pending=f; by=sb;
    dlg.querySelector('.ovc-msg').textContent=msg;
    var danger=!!f.querySelector('.mi-danger,.danger,.btn.danger'); dlg.classList.toggle('is-danger',danger);
    dlg.querySelector('.ovc-ico').innerHTML=danger?'<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/></svg>':'<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>';
    var y=dlg.querySelector('.ovc-yes'); y.className='btn '+(danger?'danger':'primary')+' ovc-yes';
    var m=document.querySelector('.more-pop.floating,.more-pop.as-sheet'); if(m) document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));
    dlg.showModal(); y.focus();
  },true);
})();
/* «⋮» menus: the list is moved to <body> while open, so cards and tables can't clip or cover it;
   it opens upwards when there is no room below; on phones it comes up from the bottom */
(function(){
  var cur=null, pop=null, home=null, shade=null;
  function close(){
    if(!cur) return;
    var d=cur; cur=null;
    if(pop){ pop.classList.remove('floating','as-sheet'); pop.removeAttribute('style'); home.appendChild(pop); }
    if(shade){ shade.remove(); shade=null; }
    pop=null; home=null; d.removeAttribute('open');
  }
  function openMenu(d){
    pop=d.querySelector('.more-pop'); if(!pop) return; home=d; cur=d;
    var r=d.querySelector('summary').getBoundingClientRect();
    document.body.appendChild(pop);
    if(window.innerWidth<640){
      shade=document.createElement('div'); shade.className='more-shade'; shade.addEventListener('click', close);
      document.body.insertBefore(shade, pop); pop.classList.add('as-sheet'); return;
    }
    pop.classList.add('floating'); pop.style.visibility='hidden';
    var w=pop.offsetWidth, h=pop.offsetHeight, rtl=getComputedStyle(document.documentElement).direction==='rtl'||document.dir==='rtl';
    var left=rtl? r.left : r.right-w; left=Math.max(8, Math.min(left, window.innerWidth-w-8));
    var top=r.bottom+6; if(top+h>window.innerHeight-8 && r.top-h-6>8) top=r.top-h-6;
    top=Math.max(8, Math.min(top, window.innerHeight-h-8));
    pop.style.left=left+'px'; pop.style.top=top+'px'; pop.style.visibility='';
  }
  document.addEventListener('click', function(e){
    var s=e.target.closest('details.more > summary');
    if(s){ e.preventDefault(); var d=s.parentNode; if(cur===d){ close(); return; } close(); d.setAttribute('open',''); openMenu(d); return; }
    if(cur && pop && !pop.contains(e.target)) close();
  });
  document.addEventListener('keydown', function(e){ if(e.key==='Escape') close(); });
  window.addEventListener('resize', close);
  window.addEventListener('scroll', function(e){ if(cur && pop && !pop.classList.contains('as-sheet') && !pop.contains(e.target)) close(); }, true);
})();
</script>
<!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body></html>
<?php
}

/** Small action form (button) for list rows. */
function row_btn($action, $id, $label, $class = 'ghost', $confirm = '', $extra = [])
{
    $h = '<form method="post"' . ($confirm ? ' data-confirm="' . h($confirm) . '"' : '') . '>' . csrf_field()
       . '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="id" value="' . (int)$id . '">';
    foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return $h . '<button class="btn ' . $class . ' sm" type="submit">' . $label . '</button></form>';
}

function empty_state($text, $btnLabel = '', $dialog = '')
{
    return '<div class="card empty-card"><div class="empty-ico">' . svg(ICONS['plus'], 26) . '</div><p>' . $text . '</p>'
        . ($btnLabel ? '<button class="btn primary" type="button" onclick="openDlg(\'' . $dialog . '\')">' . $btnLabel . '</button>' : '') . '</div>';
}


/* ---------- shared kit (v12) ---------- */

/** Rows per page from ?n= (25/50/100/all) and the current page from ?p=. Returns [limit, offset, page, per]. */
function pg_args($default = 50)
{
    $n = $_GET['n'] ?? (string)$default;
    $per = $n === 'all' ? 0 : (in_array((int)$n, [25, 50, 100], true) ? (int)$n : $default);
    $page = max(1, (int)($_GET['p'] ?? 1));
    return [$per ?: 1000000, $per ? ($page - 1) * $per : 0, $page, $per];
}
/** "Show 25/50/100/all" selector plus page arrows. */
function pager_bar($total, $per, $page, array $keep = [])
{
    $pages = $per ? max(1, (int)ceil($total / $per)) : 1;
    $url = function ($over) use ($keep) { return '?' . h(http_build_query(array_merge($keep, $over))); };
    $cur = $per ?: 'all';
    $h = '<div class="pgbar"><div class="pg-n"><span>نمایش:</span>';
    foreach ([25, 50, 100, 'all'] as $o) $h .= '<a class="' . ((string)$cur === (string)$o ? 'on' : '') . '" href="' . $url(['n' => $o, 'p' => 1]) . '">' . ($o === 'all' ? 'همه' : fa_num($o)) . '</a>';
    $h .= '</div><div class="pg-nav"><span class="muted small">کل: ' . fa_num($total) . ($pages > 1 ? ' · صفحه ' . fa_num($page) . ' از ' . fa_num($pages) : '') . '</span>';
    if ($pages > 1) {
        $h .= '<a class="pg-a' . ($page <= 1 ? ' dis' : '') . '" href="' . $url(['n' => $cur, 'p' => max(1, $page - 1)]) . '" aria-label="قبلی">' . svg('<path d="m9 6 6 6-6 6"/>', 16) . '</a>';
        $h .= '<a class="pg-a' . ($page >= $pages ? ' dis' : '') . '" href="' . $url(['n' => $cur, 'p' => min($pages, $page + 1)]) . '" aria-label="بعدی">' . svg('<path d="m15 6-6 6 6 6"/>', 16) . '</a>';
    }
    return $h . '</div></div>';
}
/** On/off switch that posts at once. */
function toggle_form($action, $id, $on, $label, $sub = '', $extra = [])
{
    $h = '<form method="post" class="tgl">' . csrf_field() . '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="id" value="' . h($id) . '">';
    foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return $h . '<label class="tgl-row"><span><b>' . $label . '</b>' . ($sub !== '' ? '<small>' . $sub . '</small>' : '') . '</span>'
        . '<span class="switch"><input type="checkbox"' . ($on ? ' checked' : '') . ' onchange="this.form.submit()"><i></i></span></label></form>';
}
/** Square icon button that posts an action. */
function icon_btn($action, $id, $icon, $title, $tone = '', $confirm = '', $extra = [])
{
    $h = '<form method="post"' . ($confirm ? ' data-confirm="' . h($confirm) . '"' : '') . '>' . csrf_field()
       . '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="id" value="' . h($id) . '">';
    foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return $h . '<button class="ibtn ' . $tone . '" type="submit" title="' . h($title) . '" aria-label="' . h($title) . '">' . svg(ICONS[$icon], 17) . '</button></form>';
}
/** "⋯" menu holding rarely used or dangerous actions. $items: html strings (forms / links). */
function more_menu(array $items)
{
    return '<details class="more"><summary class="ibtn" aria-label="بیشتر">' . svg(ICONS['more'], 17) . '</summary><div class="more-pop">' . implode('', $items) . '</div></details>';
}
/** Full-width item for more_menu(). */
function menu_item($action, $id, $label, $tone = '', $confirm = '', $extra = [])
{
    $h = '<form method="post"' . ($confirm ? ' data-confirm="' . h($confirm) . '"' : '') . '>' . csrf_field()
       . '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="id" value="' . h($id) . '">';
    foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    $ico = ['copy' => 'copy', 'delete' => 'trash', 'del' => 'trash', 'remove' => 'trash', 'down' => 'down', 'up' => 'up', 'edit' => 'edit'][$action] ?? ($tone === 'danger' ? 'trash' : '');
    $label = preg_replace('/^[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}\s]+/u', '', (string)$label);   // the icon replaces a leading emoji
    return $h . '<button type="submit" class="mi ' . ($tone === 'danger' ? 'mi-danger' : $tone) . '">' . ($ico ? '<i>' . svg(ICONS[$ico], 17) . '</i>' : '<i></i>') . '<span>' . $label . '</span></button></form>';
}
/** Tab links: [key => label]; current one from $_GET[$param]. */
function tabs_bar(array $tabs, $cur, $param = 'tab', array $keep = [])
{
    $h = '<nav class="tabs">';
    foreach ($tabs as $k => $label) $h .= '<a class="' . ($k === $cur ? 'active' : '') . '" href="?' . h(http_build_query(array_merge($keep, [$param => $k]))) . '">' . $label . '</a>';
    return $h . '</nav>';
}
/** Card heading with an optional note. */
function card_h($title, $note = '') { return '<div class="card-h"><h2>' . $title . '</h2>' . ($note !== '' ? '<p class="muted small">' . $note . '</p>' : '') . '</div>'; }
/** Send through the bot. */
function bot_api($method, array $params) { global $botToken; return tg($botToken, $method, $params); }
/** Bot settings (BOT_STATES) as an array, and save. */
function bot_states() { $v = qv("SELECT value FROM setting WHERE type='BOT_STATES'"); return json_decode((string)$v, true) ?: []; }
function bot_states_save(array $st)
{
    $j = json_encode($st, JSON_UNESCAPED_UNICODE);
    if (qv("SELECT COUNT(*) FROM setting WHERE type='BOT_STATES'")) q("UPDATE setting SET value=? WHERE type='BOT_STATES'", 's', $j);
    else q("INSERT INTO setting (type, value) VALUES ('BOT_STATES', ?)", 's', $j);
}
function setting_get($type, $default = null) { $v = qv("SELECT value FROM setting WHERE type=?", 's', $type); return $v === null ? $default : $v; }
function setting_set($type, $value)
{
    if (qv("SELECT COUNT(*) FROM setting WHERE type=?", 's', $type) > 0) q("UPDATE setting SET value=? WHERE type=?", 'ss', $value, $type);
    else q("INSERT INTO setting (type, value) VALUES (?, ?)", 'ss', $type, $value);
}
/** Protocol badge from an order's protocol / first link. */
function proto_badge($protocol, $link = '')
{
    $p = strtolower((string)$protocol);
    if ($p === '' && $link) $p = strtolower(strtok((string)$link, ':'));
    $sec = '';
    if ($link && preg_match('/security=(reality|tls)/', (string)$link, $m)) $sec = $m[1];
    return '<span class="proto">' . h(strtoupper($p ?: '—')) . ($sec ? '<i>' . h($sec) . '</i>' : '') . '</span>';
}

/** Daily totals for the last $days days (Tehran day boundaries). $tsExpr is a column holding a unix time. Returns [day start => value]. */
function day_series($table, $tsExpr, $days = 14, $valueExpr = 'COUNT(*)', $where = '1')
{
    $tz = 12600;
    $today = (int)(floor((time() + $tz) / 86400) * 86400 - $tz);
    $from = $today - ($days - 1) * 86400;
    $out = [];
    for ($i = 0; $i < $days; $i++) $out[$from + $i * 86400] = 0;
    $rows = q("SELECT FLOOR((CAST($tsExpr AS SIGNED) + $tz) / 86400) d, $valueExpr v FROM $table WHERE $where AND CAST($tsExpr AS SIGNED) >= ? GROUP BY d", 'i', $from);
    foreach ($rows as $r) { $k = (int)$r['d'] * 86400 - $tz; if (isset($out[$k])) $out[$k] = (float)$r['v']; }
    return $out;
}
/** Small line for a stat card. */
function spark_svg(array $vals, $tone = 'acc')
{
    $vals = array_values($vals);
    $n = count($vals); if ($n < 2) return '';
    $max = max($vals) ?: 1; $w = 120; $hgt = 34;
    $pts = [];
    foreach ($vals as $i => $v) $pts[] = round($i * $w / ($n - 1), 1) . ',' . round($hgt - 3 - ($v / $max) * ($hgt - 8), 1);
    $line = implode(' ', $pts);
    return '<svg class="spark ' . $tone . '" viewBox="0 0 ' . $w . ' ' . $hgt . '" preserveAspectRatio="none" aria-hidden="true"><polygon points="0,' . $hgt . ' ' . $line . ' ' . $w . ',' . $hgt . '"/><polyline points="' . $line . '"/></svg>';
}
/** Bar chart with day labels under each bar. */
function bars_svg(array $series, $money = false)
{
    $vals = array_values($series); $keys = array_keys($series);
    $n = count($vals); if (!$n) return '';
    $max = max($vals) ?: 1;
    $h = '<div class="bars" style="--n:' . $n . '">';
    foreach ($vals as $i => $v) {
        $label = $money ? money($v) . ' تومان' : fa_num($v);
        $h .= '<div class="bar-c" title="' . h(ov_date('l j F', $keys[$i]) . ': ' . $label) . '"><i style="height:' . max(2, round(100 * $v / $max)) . '%"></i><span>' . fa_num(ov_date('j', $keys[$i])) . '</span></div>';
    }
    return $h . '</div>';
}
/** Percent change between two numbers as a small badge. */
function delta_badge($now, $before)
{
    if (!$before) return $now ? '<span class="delta up">جدید</span>' : '';
    $p = round(100 * ($now - $before) / $before, 1);
    return '<span class="delta ' . ($p >= 0 ? 'up' : 'down') . '">' . ($p >= 0 ? '▲ ' : '▼ ') . fa_num(abs($p)) . '٪</span>';
}
/** Sales value (configs sold + extra volume/time), the same figure the bot reports as income. */
function sales_series($days = 14)
{
    $a = day_series('orders_list', 'date', $days, 'SUM(amount)');
    foreach (day_series('increase_order', 'date', $days, 'SUM(amount)') as $k => $v) $a[$k] += $v;
    return $a;
}
function sales_sum($from = 0, $to = null)
{
    $to = $to ?? time() + 1;
    return (int)qv("SELECT COALESCE(SUM(amount),0) FROM orders_list WHERE CAST(date AS SIGNED) >= ? AND CAST(date AS SIGNED) < ?", 'ii', $from, $to)
         + (int)qv("SELECT COALESCE(SUM(amount),0) FROM increase_order WHERE CAST(date AS SIGNED) >= ? AND CAST(date AS SIGNED) < ?", 'ii', $from, $to);
}

/* ---------- v21.2: sections that are switched on with project support ---------- */
const OV_SUPPORT_HANDLE = '@OveralTeam';
const OV_SUPPORT_URL = 'https://t.me/OveralTeam';
const OV_LOCKED = [
    'minitheme.php' => ['تم مینی‌اپ', '🎨'],
    'certificate.php' => ['گواهی دامنه', '🔐'],
    'miniui.php'    => ['ظاهر مینی‌اپ', '📱'],
    'buttons.php'   => ['ظاهر دکمه‌ها', '🔘'],
    'texts.php'     => ['متن‌های ربات', '✍️'],
    'offers.php'    => ['تخفیف ویژه و شگفت‌انگیز', '⚡'],
    'aireceipt.php' => ['تأیید هوشمند رسید', '🧠'],
];
/** [title, emoji] when this file is a locked section, else null. */
function panel_locked_info($file)
{
    if (isset(OV_LOCKED[$file])) return OV_LOCKED[$file];
    if ($file === 'app.php' || strpos($file, 'app_') === 0) return ['برنامه اختصاصی', '📲'];
    return null;
}
/** Veil that sits over a locked section: the real page stays visible (blurred) behind the message. */
function panel_lock_veil($title, $emoji)
{
    return '<div class="lock-veil" role="status"><div class="lock-card">'
        . '<div class="lock-orbit"><span class="lock-emoji">' . $emoji . '</span><span class="lock-upd">🔄</span></div>'
        . '<span class="lock-tag">🚀 به‌زودی · با حمایت شما</span>'
        . '<h2>' . htmlspecialchars($title) . '</h2>'
        . '<p class="lock-msg">✨ با <b>حمایت از پروژه</b> این قسمت فعال می‌شود و به‌صورت منظم به‌روزرسانی خواهد شد.</p>'
        . '<p class="lock-sub">هر حمایت شما یعنی امکانات تازه‌تر و پنلی قدرتمندتر 💛</p>'
        . '<div class="lock-actions"><a class="btn primary" href="' . OV_SUPPORT_URL . '" target="_blank" rel="noopener">💛 حمایت از پروژه</a>'
        . '<a class="btn ghost" href="index.php">بازگشت به داشبورد</a></div>'
        . '</div></div>'
        . '<script>document.addEventListener("DOMContentLoaded",function(){var m=document.querySelector("main[data-lock]");if(!m)return;'
        . 'Array.prototype.forEach.call(m.children,function(c){if(!c.classList.contains("lock-veil")&&c.tagName!=="SCRIPT"){c.setAttribute("inert","");c.setAttribute("aria-hidden","true");}});});</script>';
}
/**
 * Locked sections («با حمایت از پروژه فعال می‌شود»): the page is drawn as usual, then blurred with the message in its middle.
 * Nothing on it can be used: no clicks (inert), no POST, no actions through the address bar.
 */
function panel_lock_gate()
{
    $file = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $info = panel_locked_info($file);
    if (!$info) return;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { http_response_code(403); exit('این بخش با حمایت از پروژه فعال می‌شود.'); }
    $q = $_GET;
    foreach (['settheme', 'tmode', 'lang'] as $k) unset($q[$k]);
    if ($q) { header('Location: ' . $file); exit; }
    [$title, $emoji] = $info;
    ob_start(function ($html) use ($title, $emoji) {
        $veil = panel_lock_veil($title, $emoji);
        $n = 0;
        $out = preg_replace_callback('/<main\b([^>]*)>/i', function ($m) use ($veil) { return '<main' . $m[1] . ' data-lock="1">' . $veil; }, $html, 1, $n);
        if (!$n || $out === null) {
            $out = preg_replace_callback('/<\/body>/i', function () use ($veil) { return '<div class="lock-fixed" data-lock="1">' . $veil . '</div></body>'; }, $html, 1) ?? $html;
        }
        return $out;
    });
}

panel_gate();   // last: it may draw a page, which needs the constants above
panel_lock_gate();
