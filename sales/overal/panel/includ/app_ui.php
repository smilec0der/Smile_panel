<?php
/**
 * v57: layout of the «برنامه اختصاصی» panel — its own menu, with a way back to the bot panel.
 * Same login and permissions as the bot panel (permission «اپلیکیشن اختصاصی»).
 */
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/../../settings/ov_app.php';
panel_gate();
app_schema();

const APP_NAV = [
    'app.php' => ['داشبورد برنامه', 'home'], 'app_users.php' => ['کاربران و دستگاه‌ها', 'users'], 'app_resellers.php' => ['نمایندگان برنامه', 'shield'], 'app_servers.php' => ['سرورها و مهمان', 'server'],
    'app_support.php' => ['پشتیبانی آنلاین', 'chat'], 'app_content.php' => ['اخبار، سوالات و تبلیغات', 'megaphone'], 'app_brand.php' => ['ظاهر اپ', 'brush'], 'app_build.php' => ['ساخت و انتشار', 'upload'],
];

function app_head($title)
{
    $current = basename($_SERVER['SCRIPT_NAME'] ?? 'app.php');
    $t = OVERAL_TENANT; $c = app_cfg();
    $acc = preg_match('/^#[0-9a-fA-F]{6}$/', $c['accent']) ? $c['accent'] : '#7C5CFF';
    $acc2 = preg_match('/^#[0-9a-fA-F]{6}$/', $c['accent2']) ? $c['accent2'] : '#12D6C5';
    ?><!doctype html>
<html lang="<?= ov_lang() ?>" dir="<?= ov_dir() ?>"<?= ov_theme_html_attrs() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?= hs($title) ?> | برنامه اختصاصی</title>
<link rel="icon" type="image/png" href="../assets/brand/favicon.png">
<?= ov_theme_head() ?>
<link rel="stylesheet" href="../admin/style.css?v=<?= (int)@filemtime(__DIR__ . '/../../admin/style.css') ?>">
<link rel="stylesheet" href="assets/panel.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/panel.css') ?>">
<style>
:root{--app-a:<?= $acc ?>;--app-b:<?= $acc2 ?>}
body.app-mode .sidenav{background:linear-gradient(180deg,color-mix(in srgb,var(--app-a) 16%,var(--panel)) 0,var(--panel) 260px)}
body.app-mode .sidenav nav a.active{background:linear-gradient(90deg,color-mix(in srgb,var(--app-a) 28%,transparent),transparent);color:var(--text);box-shadow:inset -3px 0 0 var(--app-a)}
[dir=ltr] body.app-mode .sidenav nav a.active{box-shadow:inset 3px 0 0 var(--app-a)}
.app-brand{display:flex;align-items:center;gap:12px;padding:6px 6px 14px}
.app-logo{width:44px;height:44px;border-radius:14px;display:grid;place-items:center;font-weight:900;font-size:20px;color:#fff;background:linear-gradient(135deg,var(--app-a),var(--app-b));box-shadow:0 0 24px -2px var(--app-a);overflow:hidden;flex:none;animation:appBr 3.2s ease-in-out infinite}
.app-logo img{width:100%;height:100%;object-fit:cover}
@keyframes appBr{50%{box-shadow:0 0 36px 2px var(--app-a)}}
.app-brand b{display:block;font-size:15px}.app-brand span{font-size:12px;color:var(--muted)}
.app-back{display:flex;align-items:center;gap:8px;margin:0 0 12px;padding:10px 12px;border-radius:12px;border:1px dashed var(--line);color:var(--muted);text-decoration:none;font-size:13px}
.app-back:hover{color:var(--text);border-color:var(--app-a)}
.app-pill{display:inline-flex;align-items:center;gap:6px;font-size:12px;padding:4px 10px;border-radius:99px;background:var(--panel2)}
.app-pill i{width:8px;height:8px;border-radius:50%;background:var(--muted)}.app-pill.on i{background:#3DDC97;box-shadow:0 0 8px #3DDC97}
.app-hero{position:relative;overflow:hidden;border-radius:20px;padding:22px;background:radial-gradient(120% 140% at 100% 0,color-mix(in srgb,var(--app-a) 32%,transparent),transparent 60%),radial-gradient(90% 120% at 0 100%,color-mix(in srgb,var(--app-b) 22%,transparent),transparent 60%),var(--panel);border:1px solid var(--line)}
.app-kpis{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px;margin-top:16px}
.app-chart{display:flex;align-items:flex-end;gap:4px;height:120px;margin-top:12px}
.app-chart i{flex:1;min-width:4px;border-radius:5px 5px 2px 2px;background:linear-gradient(180deg,var(--app-a),color-mix(in srgb,var(--app-a) 30%,transparent))}
.app-chart i.z{background:var(--panel2)}
.app-ax{display:flex;justify-content:space-between;font-size:11px;color:var(--muted);margin-top:6px}
.app-up{border:1px dashed var(--line);border-radius:14px;padding:16px;text-align:center;color:var(--muted)}
.app-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.app-dev{display:flex;align-items:center;gap:10px;padding:10px 12px;border:1px solid var(--line);border-radius:12px;margin-top:8px}
.app-dev .dot{width:8px;height:8px;border-radius:50%;background:var(--muted)}.app-dev .dot.on{background:#3DDC97;box-shadow:0 0 8px #3DDC97}
.app-tag{font-size:11px;padding:2px 8px;border-radius:99px;background:var(--panel2);color:var(--muted)}
.app-tag.main{background:color-mix(in srgb,var(--app-a) 22%,transparent);color:var(--text)}
.app-tag.warn{background:color-mix(in srgb,#FFB547 22%,transparent);color:#FFB547}
.app-tag.bad{background:color-mix(in srgb,#FF6B6B 20%,transparent);color:#FF8A8A}
.app-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px}
.app-tabs a{padding:8px 14px;border-radius:99px;background:var(--panel2);color:var(--muted);text-decoration:none;font-size:13px}
.app-tabs a.on{background:var(--app-a);color:#fff}
code.app-code{direction:ltr;display:inline-block;padding:3px 8px;border-radius:8px;background:var(--panel2);font-size:12px;word-break:break-all}
</style>
<script>window.CSRF=<?= json_encode(csrf_token()) ?>;window.I18N=<?= ov_js_dict() ?>;</script>
<script src="../admin/ui.js?v=2"></script>
</head>
<body class="has-nav app-mode">
<header class="topbar">
  <button class="menu-btn" type="button" aria-label="منو" onclick="document.body.classList.toggle('nav-open')"><?= svg('<path d="M4 6h16M4 12h16M4 18h16"/>', 22) ?></button>
  <div class="brand"><span class="app-logo" style="width:32px;height:32px;font-size:15px;border-radius:10px"><?= app_logo_img() ?></span></div>
  <span class="page-title"><?= hs($title) ?></span>
  <a class="btn ghost sm" href="index.php">↩ پنل ربات</a>
</header>
<aside class="sidenav">
  <div class="app-brand"><span class="app-logo"><?= app_logo_img() ?></span><div><b><?= h(app_brand_name()) ?></b><span>برنامه اختصاصی</span></div></div>
  <a class="app-back" href="index.php"><?= svg('<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>', 18) ?><span>بازگشت به پنل ربات</span></a>
  <nav>
  <?php foreach (APP_NAV as $file => [$label, $icon]) echo '<a href="' . $file . '" class="' . ($current === $file ? 'active' : '') . '">' . svg(ICONS[$icon]) . '<span>' . $label . '</span></a>'; ?>
  </nav>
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
    echo '<div class="flashes">';
    foreach ($_SESSION['pflash'] ?? [] as [$type, $msg]) echo '<div class="flash ' . hs($type) . '">' . hs($msg) . '</div>';
    unset($_SESSION['pflash']);
    echo '</div>';
    if (!app_allowed()) {
        echo '<main class="wrap"><section class="card empty-card"><div class="empty-ico">' . svg(ICONS['phone'], 26) . '</div><h2>اپلیکیشن اختصاصی در اشتراک شما نیست</h2>'
           . '<p>با ارتقای پلن اشتراک ربات، برنامه اندروید و ویندوز با اسم و لوگوی خودتان می‌گیرید: کاربرها با نام کاربری و رمز وارد می‌شوند و بدون وارد کردن کانفیگ به سرورها وصل می‌شوند.</p>'
           . '<a class="btn primary" href="index.php">برگشت به پنل ربات</a></section></main>';
        page_foot(); exit;
    }
}
function app_logo_img()
{
    $c = app_cfg();
    return $c['logo'] !== '' && is_file(app_files_dir() . '/' . basename($c['logo'])) ? '<img src="app_brand.php?logo=' . substr(md5($c['logo']), 0, 8) . '" alt="">' : h(mb_substr($c['short'] ?: app_brand_name(), 0, 1));
}
function app_foot() { page_foot(); }

/** Saves an uploaded image into the app folder; returns the file name or ''. */
function app_save_image($field, $prefix, $maxKb = 1024)
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? 4) === 4) return '';
    if ($f['error'] !== 0) throw new RuntimeException('آپلود تصویر ناموفق بود.');
    if ($f['size'] > $maxKb * 1024) throw new RuntimeException('حجم تصویر باید کمتر از ' . fa_num($maxKb) . ' کیلوبایت باشد.');
    $info = @getimagesize($f['tmp_name']);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? '';
    if (!$ext) throw new RuntimeException('فقط تصویر PNG، JPG یا WEBP قبول می‌شود.');
    $name = $prefix . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], app_files_dir() . '/' . $name)) throw new RuntimeException('ذخیره تصویر ناموفق بود.');
    return $name;
}
/** v66: picture or short video (full-screen ads) */
function app_save_media($field, $prefix, $maxMb = 15)
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? 4) === 4) return '';
    if ($f['error'] !== 0) throw new RuntimeException('آپلود ناموفق بود (حجم مجاز آپلود سرور: ' . ini_get('upload_max_filesize') . ').');
    if ($f['size'] > $maxMb * 1048576) throw new RuntimeException('حجم فایل باید کمتر از ' . fa_num($maxMb) . ' مگابایت باشد.');
    $mime = (string)(function_exists('mime_content_type') ? mime_content_type($f['tmp_name']) : '');
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif', 'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => ''][$mime] ?? '';
    if (!$ext) throw new RuntimeException('فقط عکس (PNG، JPG، WEBP، GIF) یا ویدیوی MP4 / WEBM قبول می‌شود.');
    $name = $prefix . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], app_files_dir() . '/' . $name)) throw new RuntimeException('ذخیره فایل ناموفق بود.');
    return $name;
}
function app_ago($ts)
{
    $ts = (int)$ts; if (!$ts) return 'هرگز';
    $d = time() - $ts;
    if ($d < 90) return 'همین الان';
    if ($d < 3600) return fa_num(intdiv($d, 60)) . ' دقیقه پیش';
    if ($d < 86400) return fa_num(intdiv($d, 3600)) . ' ساعت پیش';
    return fa_num(intdiv($d, 86400)) . ' روز پیش';
}
function app_bytes($b)
{
    $b = (float)$b;
    if ($b >= 1073741824) return fa_num(round($b / 1073741824, 2)) . ' گیگ';
    if ($b >= 1048576) return fa_num(round($b / 1048576, 1)) . ' مگ';
    return fa_num(round($b / 1024)) . ' کیلوبایت';
}
