<?php
/**
 * «افزودن به برنامه»: opens the user's VPN app with a subscription / config link.
 * Telegram buttons can only open http(s) addresses, so this page hands the link over with the apps' own schemes.
 * Nothing is read from the database: the link comes in the address (?u=).
 */
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$u = trim((string)($_GET['u'] ?? ''));
if ($u === '' || strlen($u) > 4000 || !preg_match('#^(https?|vless|vmess|trojan|ss|hysteria2|hy2|tuic)://#i', $u)) { http_response_code(400); exit('لینک نامعتبر است.'); }
$isSub = (bool)preg_match('#^https?://#i', $u);
$enc = rawurlencode($u);
$name = rawurlencode('VPN');
$apps = $isSub ? [
    ['Hiddify', 'hiddify://import/' . $u, 'اندروید · iOS · ویندوز · مک'],
    ['v2rayNG', 'v2rayng://install-sub?url=' . $enc . '&name=' . $name, 'اندروید'],
    ['Streisand', 'streisand://import/' . $u, 'iOS'],
    ['V2Box', 'v2box://install-sub?url=' . $enc . '&name=' . $name, 'iOS · اندروید'],
    ['Happ', 'happ://add/' . $u, 'iOS · اندروید'],
    ['Karing', 'karing://install-config?url=' . $enc . '&name=' . $name, 'همه سیستم‌ها'],
    ['NekoBox', 'sn://subscription?url=' . $enc . '&name=' . $name, 'اندروید'],
    ['Shadowrocket', 'sub://' . base64_encode($u), 'iOS'],
] : [
    ['Hiddify', 'hiddify://import/' . $u, 'اندروید · iOS · ویندوز · مک'],
    ['v2rayNG', 'v2rayng://install-config?url=' . $enc, 'اندروید'],
    ['Streisand', 'streisand://import/' . $u, 'iOS'],
    ['V2Box', 'v2box://install-config?url=' . $enc, 'iOS · اندروید'],
    ['Happ', 'happ://add/' . $u, 'iOS · اندروید'],
];
$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
// v84: «افزودن به Happ» from the bot / mini app: open Happ right away; install links if it is not installed yet
$happ = ($_GET['app'] ?? '') === 'happ';
$happLink = 'happ://add/' . $u;
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>افزودن به برنامه</title>
<style>
  :root { --bg: #070a1c; --card: #121733; --line: #252c57; --text: #eef0ff; --dim: #9aa2d6; --a: #00e5ff; --b: #ff2d95; }
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100vh; font-family: Vazirmatn, Tahoma, sans-serif; color: var(--text);
         background: radial-gradient(60% 40% at 15% 0%, #00e5ff33, transparent), radial-gradient(60% 40% at 100% 100%, #ff2d9533, transparent), var(--bg); }
  main { max-width: 440px; margin: 0 auto; padding: 28px 16px 40px; }
  h1 { font-size: 20px; margin: 0 0 6px; }
  p { color: var(--dim); margin: 0 0 20px; line-height: 1.9; font-size: 14px; }
  a.app { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 15px 16px; margin-bottom: 10px;
          border-radius: 14px; background: var(--card); border: 1px solid var(--line); color: var(--text); text-decoration: none; }
  a.app:active { border-color: var(--a); }
  a.app b { font-size: 16px; direction: ltr; }
  a.app span { color: var(--dim); font-size: 12px; }
  .copy { width: 100%; margin-top: 8px; padding: 14px; border-radius: 14px; border: 0; font: inherit; font-size: 15px; color: #fff;
          background: linear-gradient(90deg, var(--a), #7c4dff, var(--b)); cursor: pointer; }
  code { display: block; margin-top: 18px; padding: 12px; border-radius: 12px; background: #0c1028; border: 1px solid var(--line);
         color: var(--dim); font-size: 12px; direction: ltr; text-align: left; word-break: break-all; }
</style>
</head>
<body>
<main>
<?php if ($happ): ?>
  <h1>افزودن به Happ</h1>
  <p>اگر Happ روی گوشی‌ات نصب است، الان باز می‌شود و <?= $isSub ? 'اشتراک' : 'کانفیگ' ?> خودکار داخلش اضافه می‌شود. اگر باز نشد، دکمهٔ زیر را بزن یا اول Happ را نصب کن.</p>
  <a class="app" href="<?= $h($happLink) ?>" style="border-color:var(--a)"><b>باز کردن در Happ</b><span>⟵</span></a>
  <a class="app" href="https://apps.apple.com/app/happ-proxy-utility/id6504287215"><b>App Store</b><span>نصب Happ روی آیفون و مک</span></a>
  <a class="app" href="https://play.google.com/store/apps/details?id=com.happproxy"><b>Google Play</b><span>نصب Happ روی اندروید</span></a>
  <a class="app" href="https://github.com/Happ-proxy/happ-desktop/releases/latest"><b>Windows</b><span>نصب Happ روی ویندوز</span></a>
  <button class="copy" type="button" id="cp">کپی لینک</button>
  <code id="lk"><?= $h($u) ?></code>
  <script>setTimeout(function () { location.href = <?= json_encode($happLink, JSON_UNESCAPED_SLASHES) ?>; }, 300);</script>
<?php else: ?>
  <h1>افزودن به برنامه</h1>
  <p>برنامه‌ای که روی گوشی‌ات نصب است را انتخاب کن تا <?= $isSub ? 'لینک ساب' : 'کانفیگ' ?> مستقیم داخلش اضافه شود.</p>
  <?php foreach ($apps as [$n, $link, $os]): ?>
    <a class="app" href="<?= $h($link) ?>"><b><?= $h($n) ?></b><span><?= $h($os) ?></span></a>
  <?php endforeach; ?>
  <button class="copy" type="button" id="cp">کپی لینک</button>
  <code id="lk"><?= $h($u) ?></code>
<?php endif; ?>
</main>
<script>
document.getElementById('cp').onclick = function () {
  var t = document.getElementById('lk').textContent, b = this;
  (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { b.textContent = 'کپی شد ✓'; },
    function () { var r = document.createRange(); r.selectNode(document.getElementById('lk')); getSelection().removeAllRanges(); getSelection().addRange(r); document.execCommand('copy'); b.textContent = 'کپی شد ✓'; });
};
</script>
<!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body>
</html>
