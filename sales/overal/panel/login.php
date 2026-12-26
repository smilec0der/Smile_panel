<?php
/**
 * Owner panel login: username + password, or a one-time link from the bot (/panel).
 */
require_once __DIR__ . '/includ/db.php';
ov_handle_lang_switch(function ($l) { $_SESSION['plang'] = $l; });
ov_handle_theme_switch(function ($v) { $_SESSION['ptheme'] = $v; });
ov_begin_output();

function login_ok($tid)
{
    session_regenerate_id(true);
    $_SESSION['ovt'] = (int)$tid;
    unset($_SESSION['tgu']);
    if (!empty($_SESSION['ptheme'])) overal_q("UPDATE tenants SET panel_theme=? WHERE id=?", 'si', $_SESSION['ptheme'], $tid);
    else unset($_SESSION['ptheme']);
    if (isset($_SESSION['plang'])) overal_q("UPDATE tenants SET panel_lang=? WHERE id=?", 'si', $_SESSION['plang'], $tid);
    $_SESSION['username'] = 'owner';
    tenant_log($tid, 'panel_login', $_SERVER['REMOTE_ADDR'] ?? '');
    header('Location: index.php');
    exit;
}

$error = '';
if (isset($_GET['k'])) {
    $tid = overal_panel_consume($_GET['k']);
    $t = $tid ? tenant_get($tid) : null;
    if ($t && tenant_is_active($t)) login_ok($tid);
    $error = $t ? 'اشتراک این ربات فعال نیست.' : 'این لینک نامعتبر است یا منقضی شده. یک لینک جدید از ربات بگیرید.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = 'p:' . ($_SERVER['REMOTE_ADDR'] ?? '');
    $row = overal_q("SELECT attempts, last_at FROM login_attempts WHERE ip=?", 's', $ip)[0] ?? null;
    if ($row && $row['attempts'] >= 6 && strtotime($row['last_at']) > time() - 900) {
        $error = 'تعداد تلاش‌ها زیاد بود. ۱۵ دقیقه دیگر دوباره امتحان کنید.';
    } else {
        $user = strtolower(trim($_POST['username'] ?? ''));
        $t = $user !== '' ? (overal_q("SELECT * FROM tenants WHERE panel_user=? AND `status`<>'deleted'", 's', $user)[0] ?? null) : null;
        if ($t && hash_equals(overal_decrypt($t['panel_pass_enc']), (string)($_POST['password'] ?? ''))) {
            if (!tenant_is_active($t)) {
                $error = $t['status'] === 'suspended' ? 'ربات شما توسط مدیریت غیرفعال شده است.' : 'اشتراک ربات شما به پایان رسیده است.';
            } else {
                overal_q("DELETE FROM login_attempts WHERE ip=?", 's', $ip);
                login_ok($t['id']);
            }
        } else {
            if ($row && strtotime($row['last_at']) < time() - 900) overal_q("UPDATE login_attempts SET attempts=1, last_at=NOW() WHERE ip=?", 's', $ip);
            else overal_q("INSERT INTO login_attempts (ip, attempts) VALUES (?,1) ON DUPLICATE KEY UPDATE attempts=attempts+1, last_at=NOW()", 's', $ip);
            usleep(400000);
            $error = 'نام کاربری یا رمز عبور اشتباه است.';
        }
    }
}
if (!empty($_SESSION['ovt']) && defined('OVERAL_TENANT_ID')) { header('Location: index.php'); exit; }

$msgs = ['expired' => 'اشتراک ربات شما به پایان رسیده است. برای تمدید با پشتیبانی در ارتباط باشید.',
         'suspended' => 'ربات شما توسط مدیریت غیرفعال شده است.', 'out' => 'از پنل خارج شدید.', 'perm' => 'دسترسی پنل وب برای شما فعال نیست.'];
$info = $msgs[$_GET['e'] ?? ''] ?? '';
$support = '@OveralTeam';
?>
<!doctype html>
<html lang="<?= ov_lang() ?>" dir="<?= ov_dir() ?>"<?= ov_theme_html_attrs() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#060a13">
<title>ورود به پنل ربات | Over-Panel</title>
<link rel="icon" type="image/png" href="../assets/brand/favicon.png">
<?= ov_theme_head() ?>
<link rel="stylesheet" href="../admin/style.css?v=<?= (int)@filemtime(__DIR__ . '/../admin/style.css') ?>">
<script src="../admin/ui.js?v=2"></script>
</head>
<body>
<main class="login">
  <form method="post" class="card login-card" autocomplete="on">
    <div class="login-tools"><?= ov_theme_picker_html('login') ?><?= ov_lang_switch_html() ?></div>
    <img class="login-logo" src="../assets/brand/overal-logo-white.png" alt="Over-Panel">
    <h1>پنل مدیریت ربات</h1>
    <?php if ($error): ?><div class="flash error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($info): ?><div class="flash <?= ($_GET['e'] ?? '') === 'out' ? 'ok' : 'warn' ?>"><?= htmlspecialchars($info) ?></div><?php endif; ?>
    <label>نام کاربری<input name="username" required dir="ltr" autocomplete="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"></label>
    <label>رمز عبور<input name="password" type="password" required dir="ltr" autocomplete="current-password"></label>
    <button class="btn primary block" type="submit">ورود</button>
    <p class="muted small" style="line-height:2">یا داخل ربات خود دستور <b dir="ltr" style="color:var(--text)">/panel</b> را بفرستید تا لینک ورود مستقیم دریافت کنید.</p>
    <?php if ($support) echo ov_support_button($support); ?>
  </form>
</main>
<!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body>
</html>
