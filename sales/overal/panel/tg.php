<?php
/**
 * Owner panel as a Telegram mini app: /overal-bot/panel/tg.php?t={bot id}
 * Telegram signs the user (initData) with the bot token; the owner, and admins
 * with the «پنل وب» permission, are logged in without a password.
 */
define('OV_PANEL_TG', 1);
require_once __DIR__ . '/../core/master.php';
require_once __DIR__ . '/includ/psession.php';
require_once __DIR__ . '/includ/tgauth.php';
require_once __DIR__ . '/../settings/miniapp_auth.php';
overal_error_log_setup();

$tid = (int)($_GET['t'] ?? $_POST['t'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $out = function ($ok, $msg = '') { echo json_encode(['ok' => $ok, 'msg' => $msg], JSON_UNESCAPED_UNICODE); exit; };
    $t = $tid ? tenant_get($tid) : null;
    if (!$t || $t['status'] === 'deleted') $out(false, 'ربات پیدا نشد.');
    if (!tenant_is_active($t)) $out(false, $t['status'] === 'suspended' ? 'ربات شما توسط مدیریت غیرفعال شده است.' : 'اشتراک ربات به پایان رسیده است.');
    $u = ov_webapp_user((string)($_POST['init'] ?? ''), $t['bot_token']);
    if (!$u) $out(false, 'لطفا پنل را از داخل ربات باز کنید.');
    $conn = new mysqli('localhost', overal_conf('db_user'), overal_conf('db_pass'), tenant_db_name($tid));
    if ($conn->connect_error) $out(false, 'اتصال به دیتابیس برقرار نشد.');
    $conn->set_charset('utf8mb4');
    if (!panel_tg_allowed($conn, $u['id'], $t['admin_id'])) $out(false, 'دسترسی پنل وب برای شما فعال نیست.');
    session_regenerate_id(true);
    $_SESSION['ovt'] = $tid;
    $_SESSION['tgu'] = (int)$u['id'];
    $_SESSION['username'] = (int)$u['id'] === (int)$t['admin_id'] ? 'owner' : 'tg' . (int)$u['id'];
    tenant_log($tid, 'panel_login', 'telegram:' . (int)$u['id']);
    $out(true);
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>پنل وب</title>
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<style>
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: Vazirmatn, Tahoma, sans-serif;
         background: var(--tg-theme-bg-color, #0e1621); color: var(--tg-theme-text-color, #fff); }
  .box { text-align: center; padding: 24px; max-width: 320px; line-height: 2; }
  .spin { width: 34px; height: 34px; border: 3px solid currentColor; border-top-color: transparent; border-radius: 50%;
          margin: 0 auto 14px; animation: r .8s linear infinite; opacity: .6 }
  @keyframes r { to { transform: rotate(360deg) } }
  .err { color: #ff6b6b }
</style>
</head>
<body>
<div class="box" id="box"><div class="spin"></div>در حال ورود به پنل…</div>
<script>
(function () {
  var tg = window.Telegram && Telegram.WebApp;
  var box = document.getElementById('box');
  function fail(m) { box.innerHTML = '<div class="err">⚠️ ' + m + '</div>'; }
  if (!tg || !tg.initData) { fail('لطفا پنل را از داخل ربات باز کنید.'); return; }
  tg.ready(); tg.expand();
  var f = new FormData(); f.append('t', '<?= $tid ?>'); f.append('init', tg.initData);
  fetch('tg.php', { method: 'POST', body: f, credentials: 'include' })
    .then(function (r) { return r.json(); })
    .then(function (j) { if (j.ok) location.replace('index.php'); else fail(j.msg || 'ورود انجام نشد.'); })
    .catch(function () { fail('ارتباط با سرور برقرار نشد.'); });
})();
</script>
<!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body>
</html>
