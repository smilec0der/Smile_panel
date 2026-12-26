<?php
/**
 * v57: public download page of the bot's own app (and its logo / ad images / installers).
 *   ?logo=…  the brand logo      ?img=name  an ad image      ?f=android|windows  the installer
 */
include "../baseInfo.php";
include "../config.php";
if ($connection->connect_error) { http_response_code(500); exit('error'); }
$connection->set_charset("utf8mb4");
require_once __DIR__ . '/ov_app.php';
if (!app_allowed()) { http_response_code(404); exit('not found'); }
$c = app_cfg();
$dir = app_files_dir();

function dl_send($path, $type, $name = '')
{
    if (!is_file($path)) { http_response_code(404); exit('not found'); }
    header('Content-Type: ' . $type);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: public, max-age=' . ($name ? 600 : 86400));
    if ($name) header('Content-Disposition: attachment; filename="' . $name . '"');
    readfile($path); exit;
}
if (isset($_GET['logo'])) {   // v89: ?p=icon|dl picks the logo of that place
    $lf = $dir . '/' . basename(app_logo_file(in_array($_GET['p'] ?? '', ['icon', 'dl'], true) ? $_GET['p'] : 'head') ?: ($c['logo'] ?: 'none'));
    dl_send($lf, is_file($lf) ? (mime_content_type($lf) ?: 'image/png') : 'image/png');
}
if (isset($_GET['img'])) {   // ad / reseller images, and (v66) full-screen ad pictures and videos
    $f = basename((string)$_GET['img']);
    if (!preg_match('/^(ad|rl|iad)_[a-z0-9]+\.(png|jpe?g|webp|gif|mp4|webm)$/', $f, $m)) { http_response_code(404); exit; }
    $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'mp4' => 'video/mp4', 'webm' => 'video/webm'];
    dl_send($dir . '/' . $f, $types[$m[2]]);
}
$slug = preg_replace('/[^A-Za-z0-9]+/', '-', $c['app_name'] ?: app_brand_name()) ?: 'app';
if (($_GET['f'] ?? '') === 'android') { if (is_file($dir . '/android.apk')) dl_send($dir . '/android.apk', 'application/vnd.android.package-archive', $slug . '.apk'); if ($c['apk_url']) { header('Location: ' . $c['apk_url']); exit; } }
if (($_GET['f'] ?? '') === 'windows') { if (is_file($dir . '/windows.exe')) dl_send($dir . '/windows.exe', 'application/vnd.microsoft.portable-executable', $slug . '-setup.exe'); if (is_file($dir . '/windows.zip')) dl_send($dir . '/windows.zip', 'application/zip', $slug . '-windows.zip'); if ($c['exe_url']) { header('Location: ' . $c['exe_url']); exit; } }
if (!(int)$c['on']) {   // v89: say why, instead of a bare «not found»
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    $bot = $GLOBALS['__overalTenant']['bot_username'] ?? '';
    $h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $h(app_brand_name()) . '</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px;background:#05061A;color:#EEF0FF;font-family:Vazirmatn,system-ui,sans-serif;text-align:center}'
        . '.c{max-width:380px;padding:28px 22px;border-radius:24px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1)}h1{font-size:19px;margin:0 0 10px}p{color:#AEB3D6;font-size:14px;line-height:1.9;margin:0}a{color:#8be9c5}</style></head><body><div class="c">'
        . '<h1>برنامهٔ ' . $h(app_brand_name()) . ' فعلاً در دسترس نیست</h1>'
        . '<p>دانلود این برنامه هنوز باز نشده است.' . ($bot ? ' برای خرید و پشتیبانی به <a href="https://t.me/' . $h($bot) . '">@' . $h($bot) . '</a> پیام بدهید.' : '') . '</p>'
        . '<p style="margin-top:14px;font-size:12px;color:#7d82a8">مدیر این مجموعه: برنامه را از پنل ربات، بخش «داشبورد برنامه» روشن کنید.</p>'
        . '</div></body></html>';
    exit;
}

// v75: ?go=ID.SIG — opens the app already logged in (a fresh 8-letter code each time, valid 30 minutes)
if (isset($_GET['go'])) {
    $go = null;
    if (preg_match('/^(\d+)\.([a-f0-9]{16})$/', (string)$_GET['go'], $gm) && hash_equals(app_go_sig((int)$gm[1]), $gm[2])) $go = app_q1("SELECT * FROM app_accounts WHERE id=?", 'i', (int)$gm[1]);
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $name = app_brand_name(); $acc = preg_match('/^#[0-9a-fA-F]{6}$/', $c['accent']) ? $c['accent'] : '#7C5CFF'; $acc2 = preg_match('/^#[0-9a-fA-F]{6}$/', $c['accent2']) ? $c['accent2'] : '#12D6C5';
    $code = ''; $err = '';
    if (!$go) $err = 'این لینک معتبر نیست.';
    elseif ((int)$go['status'] !== 1) $err = 'حساب برنامه این سرویس غیرفعال شده است.';
    else {
        $now = time();
        app_q("DELETE FROM app_codes WHERE expires<?", 'i', $now);
        $code = strtoupper(app_rand(8, 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'));
        app_q("INSERT INTO app_codes (code, account_id, created, expires) VALUES (?,?,?,?)", 'siii', $code, (int)$go['id'], $now, $now + 1800);
    }
    $scheme = app_scheme();
    $deep = $code !== '' && $scheme !== '' ? $scheme . '://login?code=' . $code : '';
    $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $android = strpos($ua, 'android') !== false;
    $intent = $deep !== '' && $android && preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $scheme) ? 'intent://login?code=' . $code . '#Intent;scheme=' . $scheme . ';package=' . $scheme . ';S.browser_fallback_url=' . rawurlencode(app_dl_url()) . ';end' : $deep;
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); ?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>ورود به <?= $e($name) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap">
<style>:root{--a:<?= $acc ?>;--b:<?= $acc2 ?>}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px;background:radial-gradient(70% 50% at 100% 0,color-mix(in srgb,var(--a) 35%,transparent),transparent),radial-gradient(60% 50% at 0 100%,color-mix(in srgb,var(--b) 25%,transparent),transparent),#05061A;color:#EEF0FF;font-family:Vazirmatn,system-ui,sans-serif}
.c{width:min(420px,100%);padding:28px 22px;border-radius:26px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);text-align:center;backdrop-filter:blur(14px)}
.lg{width:84px;height:84px;border-radius:28%;margin:0 auto 14px;display:grid;place-items:center;background:<?= $e(app_logo_bg()) ?>;box-shadow:0 10px 28px rgba(0,0,0,.45);overflow:hidden;font-size:34px;font-weight:900;color:#111}.lg img{width:78%;height:78%;object-fit:contain}
h1{margin:0 0 6px;font-size:21px}p{margin:0 0 18px;color:#AEB3D6;font-size:14px;line-height:1.9}
a.b,button.b{display:block;width:100%;padding:15px;border-radius:16px;border:0;margin-top:10px;font:inherit;font-weight:900;font-size:15px;text-decoration:none;color:#fff;background:linear-gradient(120deg,var(--a),var(--b));cursor:pointer}
a.g{background:rgba(255,255,255,.08);color:#EEF0FF}
.code{direction:ltr;letter-spacing:6px;font-size:26px;font-weight:900;padding:12px;border-radius:14px;background:rgba(255,255,255,.07);border:1px dashed rgba(255,255,255,.25);margin:6px 0 4px}
small{color:#8E93B8;font-size:12px}.err{color:#FF8FA3}</style></head><body><div class="c">
<div class="lg"><?= $c['logo'] !== '' ? '<img src="?logo=' . substr(md5($c['logo']), 0, 8) . '" alt="">' : $e(mb_substr($name, 0, 1)) ?></div>
<?php if ($err): ?><h1><?= $e($name) ?></h1><p class="err"><?= $e($err) ?></p><a class="b g" href="<?= $e(app_dl_url()) ?>">دانلود برنامه</a>
<?php else: ?><h1>ورود به <?= $e($name) ?></h1><p>برنامه باید خودش باز شود و با سرویس <b><?= $e($go['username']) ?></b> وارد شود. اگر باز نشد، دکمه زیر را بزنید.</p>
<?php if ($deep): ?><a class="b" id="open" href="<?= $e($intent) ?>">📲 باز کردن برنامه</a><?php endif; ?>
<a class="b g" href="<?= $e(app_dl_url()) ?>">⬇️ برنامه را ندارم — دانلود</a>
<p style="margin:18px 0 4px">یا در برنامه «ورود با کد» را بزنید و این کد را وارد کنید:</p><div class="code"><?= $e($code) ?></div><small>این کد ۳۰ دقیقه اعتبار دارد.</small>
<?php if ($deep): ?><script>setTimeout(function(){location.href=document.getElementById('open').href;},350);</script><?php endif; endif; ?>
</div></body></html>
<?php exit;
}

$name = app_brand_name();
$hasA = is_file($dir . '/android.apk') || $c['apk_url'];
$hasW = is_file($dir . '/windows.exe') || is_file($dir . '/windows.zip') || $c['exe_url'];
$acc = preg_match('/^#[0-9a-fA-F]{6}$/', $c['accent']) ? $c['accent'] : '#7C5CFF';
$acc2 = preg_match('/^#[0-9a-fA-F]{6}$/', $c['accent2']) ? $c['accent2'] : '#12D6C5';
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
// relative, so the page also works under the owner's own domain (v66)
$ownDl = $c['logo_dl'] !== '';
$logo = $ownDl ? '?logo=' . substr(md5($c['logo_dl']), 0, 8) . '&p=dl' : ($c['logo'] !== '' ? '?logo=' . substr(md5($c['logo']), 0, 8) : '');
$bot = $GLOBALS['__overalTenant']['bot_username'] ?? '';
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>دانلود برنامه <?= $e($name) ?></title>
<meta name="theme-color" content="#05061A">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;800;900&display=swap">
<style>
:root{--a:<?= $acc ?>;--b:<?= $acc2 ?>}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;background:#05061A;color:#EEF0FF;font-family:Vazirmatn,system-ui,sans-serif;display:flex;align-items:center;justify-content:center;padding:24px 16px;overflow-x:hidden}
.aur{position:fixed;inset:0;pointer-events:none;overflow:hidden}
.aur i{position:absolute;border-radius:50%;filter:blur(40px);opacity:.5;animation:fl 16s ease-in-out infinite}
.aur i:nth-child(1){width:520px;height:420px;top:-160px;right:-160px;background:radial-gradient(closest-side,var(--a),transparent)}
.aur i:nth-child(2){width:460px;height:380px;bottom:-140px;left:-160px;background:radial-gradient(closest-side,var(--b),transparent);opacity:.3;animation-direction:reverse}
@keyframes fl{50%{transform:translate(40px,50px) scale(1.15)}}
@keyframes br{50%{box-shadow:0 0 70px 14px color-mix(in srgb,var(--a) 60%,transparent)}}
main{position:relative;width:100%;max-width:440px;text-align:center}
.logo{width:104px;height:104px;margin:0 auto 18px;border-radius:28%;display:grid;place-items:center;font-size:42px;font-weight:900;color:<?= app_logo_bg() === '#FFFFFF' ? '#111' : '#fff' ?>;background:<?= $e(app_logo_bg()) ?>;box-shadow:0 14px 36px rgba(0,0,0,.45);overflow:hidden}
.logo img{width:78%;height:78%;object-fit:contain}
/* v89: the download page's own logo (with its words): shown as it is, no tile */
.logo.own{width:auto;max-width:260px;height:110px;border-radius:0;background:none;box-shadow:none}.logo.own img{width:auto;max-width:100%;height:100%}
h1{margin:0;font-size:28px;font-weight:900}
p{color:#A6ABD6;margin:8px 0 26px;line-height:1.9}
.btn{display:flex;align-items:center;gap:14px;padding:16px 18px;border-radius:20px;text-decoration:none;color:#EEF0FF;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);margin-bottom:12px;backdrop-filter:blur(12px);transition:transform .15s}
.btn:active{transform:scale(.98)}
.btn.pri{background:linear-gradient(135deg,var(--a),color-mix(in srgb,var(--a) 60%,var(--b)));border:0;box-shadow:0 10px 40px -10px var(--a)}
.btn svg{flex:none}.btn b{display:block;font-size:16px}.btn small{color:inherit;opacity:.75;font-size:12px}
.btn.off{opacity:.45;pointer-events:none}
.steps{margin-top:24px;text-align:right;font-size:13px;color:#A6ABD6;line-height:2;background:rgba(255,255,255,.04);border-radius:18px;padding:14px 18px;border:1px solid rgba(255,255,255,.08)}
.steps b{color:#EEF0FF}
.foot{margin-top:18px;font-size:12px;color:#6E7398}.foot a{color:var(--b)}
</style>
</head>
<body>
<div class="aur" aria-hidden="true"><i></i><i></i></div>
<main>
  <div class="logo<?= $ownDl ? ' own' : '' ?>"><?= $logo ? '<img src="' . $e($logo) . '" alt="">' : $e(mb_substr($c['short'] ?: $name, 0, 1)) ?></div>
  <h1><?= $e($name) ?></h1>
  <p><?= $e($c['slogan']) ?><br>بدون وارد کردن کانفیگ؛ با نام کاربری و رمز وارد شوید.</p>
  <a class="btn pri<?= $hasA ? '' : ' off' ?>" href="?f=android">
    <svg width="30" height="30" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.6 9.48l1.84-3.18a.38.38 0 0 0-.66-.38l-1.86 3.22a11.5 11.5 0 0 0-9.84 0L5.22 5.92a.38.38 0 0 0-.66.38L6.4 9.48A10.8 10.8 0 0 0 1 18h22a10.8 10.8 0 0 0-5.4-8.52zM7 15.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5zm10 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5z"/></svg>
    <span><b>دانلود برای اندروید</b><small><?= $hasA ? 'فایل APK — اندروید ۷ به بالا' : 'به‌زودی' ?></small></span>
  </a>
  <a class="btn<?= $hasW ? '' : ' off' ?>" href="?f=windows">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 5.5l7.5-1v7H3zM11.5 4.4L21 3v8.5h-9.5zM3 12.5h7.5v7L3 18.5zM11.5 12.5H21V21l-9.5-1.4z"/></svg>
    <span><b>دانلود برای ویندوز</b><small><?= $hasW ? 'نصب با یک کلیک — ویندوز ۱۰ و ۱۱' : 'به‌زودی' ?></small></span>
  </a>
  <div class="steps">
    <b>نصب و ورود</b><br>
    ۱. برنامه را دانلود و نصب کنید (در اندروید اجازه «نصب از منابع ناشناس» را بدهید).<br>
    ۲. در ربات، روی سرویس خود بزنید و «📱 ورود به برنامه» را انتخاب کنید.<br>
    ۳. نام کاربری و رمز را در برنامه وارد کنید و دکمه اتصال را بزنید.
  </div>
  <?php if ($bot): ?><div class="foot">خرید و پشتیبانی: <a href="https://t.me/<?= $e($bot) ?>">@<?= $e($bot) ?></a></div><?php endif; ?>
</main>
</body>
</html>
