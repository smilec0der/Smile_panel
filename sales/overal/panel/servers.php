<?php
require __DIR__ . '/includ/ui.php';

const PANEL_TYPES = ['overpanel' => 'Over-Panel', 'sanaei' => 'سنایی (3x-ui)', 'alireza' => 'علیرضا', 'normal' => 'ساده (نیدوکا / x-ui قدیمی)', 'marzban' => 'مرزبان', 'pasarguard' => 'پاسارگاد (PasarGuard)'];
require_once __DIR__ . '/../settings/ov_pasarguard.php';   // PasarGuard servers are Marzban-type with a mark

require_once __DIR__ . '/../core/xui_login.php';
/** Try to log in to the panel; returns [ok, message]. */
function panel_login_test($url, $user, $pass, $type)
{
    $r = xui_test_login($url, $user, $pass, $type);
    if (!empty($r['jar'])) @unlink($r['jar']);
    return [$r['ok'], $r['msg']];
}

handle_post(function ($a) {
    $id = post_int('id');
    if ($a === 'save') {
        $f = [
            'title' => post_str('title', 200), 'flag' => post_str('flag', 100), 'remark' => post_str('remark', 100), 'ucount' => (string)post_int('ucount', 0),
            'panel_url' => rtrim(post_str('panel_url', 254), '/'), 'username' => post_str('username', 100), 'password' => post_str('password', 100),
            'type' => array_key_exists($_POST['type'] ?? '', PANEL_TYPES) ? $_POST['type'] : 'sanaei',
            'ip' => post_str('ip', 1000), 'sni' => post_str('sni', 254),
            'header_type' => ($_POST['header_type'] ?? '') === 'http' ? 'http' : 'none',
            'request_header' => post_str('request_header', 2000), 'response_header' => post_str('response_header', 2000),
            'security' => in_array($_POST['security'] ?? '', ['tls', 'xtls', 'none'], true) ? $_POST['security'] : 'none',
            'tlsSettings' => post_str('tlsSettings', 5000),
            'reality' => ($_POST['reality'] ?? '') === 'true' ? 'true' : 'false',
        ];
        $isPg = $f['type'] === 'pasarguard'; if ($isPg) $f['type'] = 'marzban';
        $isOp = $f['type'] === 'overpanel'; if ($isOp) $f['type'] = 'sanaei';
        if ($f['title'] === '' || !preg_match('#^https?://#i', $f['panel_url'])) throw new RuntimeException('نام سرور و آدرس کامل پنل (با http یا https) را وارد کنید.');
        if ($f['username']==='smile-token' && ($f['type']!=='sanaei' || !str_starts_with($f['panel_url'],'https://') || !preg_match('/^[a-f0-9]{64}$/D',$f['password']))) throw new RuntimeException('توکن مدیریت Smile با آدرس HTTPS و نوع سنایی لازم است.');
        if ($id) {
            q("UPDATE server_info SET title=?, flag=?, remark=?, ucount=? WHERE id=?", 'ssssi', $f['title'], $f['flag'], $f['remark'], $f['ucount'], $id);
            q("UPDATE server_config SET panel_url=?, username=?, password=?, type=?, ip=?, sni=?, header_type=?, request_header=?, response_header=?, security=?, tlsSettings=? WHERE id=?",
              'sssssssssssi', $f['panel_url'], $f['username'], $f['password'], $f['type'], $f['ip'], $f['sni'], $f['header_type'], $f['request_header'], $f['response_header'], $f['security'], $f['tlsSettings'], $id);
            q("UPDATE server_config SET reality=? WHERE id=?", 'si', $f['reality'], $id);
        } else {
            if (($mx_ = tenant_feature('max_servers')) && (int)(q("SELECT COUNT(*) AS n FROM server_info")[0]['n'] ?? 0) >= $mx_) throw new RuntimeException('پلن اشتراک ربات شما حداکثر ' . ov_num($mx_) . ' سرور دارد؛ برای سرور بیشتر پلن را ارتقا دهید.');
            q("INSERT INTO server_info (title, ucount, remark, flag, active, state) VALUES (?,?,?,?,1,1)", 'ssss', $f['title'], $f['ucount'], $f['remark'], $f['flag']);
            global $conn; $id = $conn->insert_id;
            q("INSERT INTO server_config (id, panel_url, ip, sni, header_type, request_header, response_header, security, tlsSettings, username, password, type) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
              'isssssssssss', $id, $f['panel_url'], $f['ip'], $f['sni'], $f['header_type'], $f['request_header'], $f['response_header'], $f['security'], $f['tlsSettings'], $f['username'], $f['password'], $f['type']);
            q("UPDATE server_config SET reality=? WHERE id=?", 'si', $f['reality'], $id);
        }
        ov_pg_set($id, $isPg);
        ov_op_set($id, $isOp);
        [$ok, $msg] = panel_login_test($f['panel_url'], $f['username'], $f['password'], $f['type']);
        if ($isOp && $ok) $msg = preg_replace('/\([^)]*\)/', '(Over-Panel)', $msg);
        flash($ok ? 'ok' : 'warn', 'سرور ذخیره شد. ' . $msg . ($isPg ? ' برای هر پلن، گروه‌های پنل پاسارگاد را از «نوع شبکه» در ربات انتخاب کنید (انتخاب نکنید = همه گروه‌های فعال).' : ''));
    } elseif ($a === 'test') {
        $s = q1("SELECT * FROM server_config WHERE id=?", 'i', $id);
        if (!$s) throw new RuntimeException('سرور پیدا نشد.');
        [$ok, $msg] = panel_login_test($s['panel_url'], $s['username'], $s['password'], $s['type']);
        if (ov_is_op($id) && $ok) $msg = preg_replace('/\([^)]*\)/', '(Over-Panel)', $msg);
        flash($ok ? 'ok' : 'error', $msg);
    } elseif ($a === 'active' || $a === 'state') {
        q("UPDATE server_info SET `$a` = IF(`$a`=1,0,1) WHERE id=?", 'i', $id);
        flash('ok', 'تغییر ذخیره شد.');
    } elseif ($a === 'delete') {
        $plans = (int)qv("SELECT COUNT(*) FROM server_plans WHERE server_id=? AND active=1", 'i', $id);
        if ($plans) throw new RuntimeException("این سرور {$plans} پلن فعال دارد؛ اول پلن‌هایش را حذف یا به سرور دیگری منتقل کنید.");
        q("DELETE FROM server_info WHERE id=?", 'i', $id);
        q("DELETE FROM server_config WHERE id=?", 'i', $id);
        ov_op_set($id, false);
        flash('ok', 'سرور حذف شد.');
    }
});

$rows = q("SELECT i.*, c.panel_url, c.username, c.password, c.type, c.ip, c.sni, c.header_type, c.request_header, c.response_header, c.security, c.tlsSettings, c.reality,
           (SELECT COUNT(*) FROM orders_list o WHERE o.server_id=i.id AND o.status=1) used,
           (SELECT COUNT(*) FROM server_plans p WHERE p.server_id=i.id AND p.active=1) plans
           FROM server_info i LEFT JOIN server_config c ON c.id=i.id ORDER BY i.id");
foreach ($rows as &$r_) {
    if (($r_['type'] ?? '') === 'marzban' && ov_is_pg($r_['id'])) $r_['type'] = 'pasarguard';
    elseif (($r_['type'] ?? '') === 'sanaei' && ov_is_op($r_['id'])) $r_['type'] = 'overpanel';
} unset($r_);
$empty = ['id' => 0, 'title' => '', 'flag' => '🇩🇪', 'remark' => '', 'ucount' => 100, 'panel_url' => '', 'username' => '', 'password' => '', 'type' => 'overpanel',
          'ip' => '', 'sni' => '', 'header_type' => 'none', 'request_header' => '', 'response_header' => '', 'security' => 'none', 'tlsSettings' => '', 'reality' => 'false'];

page_head('سرورها');
?>
<main class="wrap">
<div class="toolbar-row">
  <span class="muted"><?= fa_num(count($rows)) ?> سرور</span>
  <span class="push"></span>
  <button class="btn primary" type="button" onclick='editRow("dlgServer",<?= json_encode($empty, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>)'>+ افزودن سرور</button>
</div>

<?php if ($rows): ?>
<section class="plan-list bot-grid">
<?php foreach ($rows as $s):
    $data = array_intersect_key($s, $empty);
    $cap = max(1, (int)$s['ucount']); ?>
  <article class="card srv <?= $s['active'] ? 'online' : 'offline' ?>">
    <div class="bot-head">
      <div class="who"><span class="avatar" style="font-size:20px"><?= h($s['flag'] ?: '🌐') ?></span>
        <div><b class="uname"><?= h($s['title']) ?></b><div class="muted small mono"><?= h(parse_url((string)$s['panel_url'], PHP_URL_HOST) ?: '—') ?></div></div></div>
    </div>
    <div class="srv-pills">
      <span class="pill-badge"><?= h(PANEL_TYPES[$s['type']] ?? $s['type'] ?? '—') ?></span>
      <?php if (($s['reality'] ?? '') === 'true'): ?><span class="pill-badge on">Reality</span><?php endif; ?>
      <?php $xs = json_decode((string)@file_get_contents(tenant_data_dir(OVERAL_TENANT_ID) . '/xui/' . (int)$s['id'] . '.json'), true) ?: [];
        if (($xs['offline_until'] ?? 0) > time()): ?><span class="pill-badge off" title="سرور ربات به این پنل وصل نمی‌شود">● آفلاین</span>
      <?php elseif (!empty($xs['cookie']) && !in_array($s['type'], ['marzban', 'pasarguard'], true)): ?><span class="pill-badge on" title="آخرین اتصال موفق"><?= $s['type'] === 'overpanel' ? 'Over-Panel' : (!empty($xs['v3']) ? '3x-ui نسخه ۳' : 'API قدیمی') ?> · متصل</span>
      <?php elseif (!empty($xs['mz_token'])): ?><span class="pill-badge on"><?= $s['type'] === 'pasarguard' ? 'پاسارگاد' : 'مرزبان' ?> · متصل</span><?php endif; ?>
    </div>
    <div class="meta three">
      <div><span>ظرفیت</span><b><?= fa_num((int)$s['ucount']) ?></b></div>
      <div><span>کانفیگ فعال</span><b><?= fa_num($s['used']) ?></b></div>
      <div><span>پلن‌ها</span><b><?= fa_num($s['plans']) ?></b></div>
    </div>
    <div class="hbar" style="margin-top:10px"><div class="bar"><i class="<?= $s['used'] / $cap > .9 ? 'bad' : ($s['used'] / $cap > .7 ? 'warn' : 'ok') ?>" style="width:<?= min(100, round(100 * $s['used'] / $cap)) ?>%"></i></div></div>
    <div class="srv-tgls">
      <?= toggle_form('active', $s['id'], $s['active'], 'سرور فعال', $s['active'] ? 'در ربات نمایش داده می‌شود' : 'از ربات پنهان است') ?>
      <?= toggle_form('state', $s['id'], $s['state'], 'فروش باز', $s['state'] ? 'کاربران می‌توانند بخرند' : 'خرید جدید بسته است') ?>
    </div>
    <div class="srv-foot">
      <button class="btn primary sm" type="button" onclick='editRow("dlgServer",<?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>)'><?= svg(ICONS['edit'], 16) ?> ویرایش</button>
      <?= row_btn('test', $s['id'], svg(ICONS['refresh'], 16) . ' تست اتصال') ?>
      <?= more_menu([menu_item('delete', $s['id'], 'حذف سرور', 'danger', 'سرور حذف شود؟ پلن‌ها و کانفیگ‌های فروخته‌شده روی پنل باقی می‌مانند.')]) ?>
    </div>
  </article>
<?php endforeach; ?>
</section>
<?php else: ?>
  <?= empty_state('هنوز سروری اضافه نکرده‌اید. اول پنل x-ui، مرزبان یا پاسارگاد خود را اضافه کنید تا بتوانید برایش پلن بسازید.', '+ افزودن سرور', 'dlgServer') ?>
<?php endif; ?>
</main>

<dialog class="sheet wide" id="dlgServer">
  <form method="post" class="mini-body">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0">
    <h3>سرور</h3>
    <div class="grid3">
      <label>نام سرور<input name="title" required placeholder="مثلاً آلمان ۱"></label>
      <label>پرچم (ایموجی)<input name="flag" placeholder="🇩🇪"></label>
      <label>ظرفیت (تعداد کانفیگ)<input name="ucount" inputmode="numeric" value="100"></label>
      <label class="full">آدرس کامل پنل<input name="panel_url" required dir="ltr" placeholder="https://1.2.3.4:2053/path"></label>
      <label>نوع پنل<select name="type"><?php foreach (PANEL_TYPES as $k => $v) echo "<option value=\"$k\">$v</option>"; ?></select></label>
      <p class="hint">برای اتصال به Smile_Panel نوع سنایی را انتخاب کنید. در نام کاربری <b dir="ltr">smile-token</b> و در رمز، توکن مدیریت نود را وارد کنید. ورود با حساب عادی هم پشتیبانی می‌شود.</p>
      <label>نام کاربری پنل<input name="username" required dir="ltr" autocomplete="off"></label>
      <label>رمز پنل یا توکن مدیریت<input type="password" name="password" required dir="ltr" autocomplete="new-password"></label>
      <label>پیشوند نام کانفیگ (ریمارک)<input name="remark" dir="ltr" placeholder="Overal"></label>
      <label class="full" style="grid-column: span 2">دامنه/آی‌پی در لینک کانفیگ‌ها<input name="ip" dir="ltr" placeholder="sub.domain.com (خالی = آی‌پی پنل)"></label>
      <label class="full rl-row"><span><b>Reality</b> <small class="muted">— برای پلن‌های اختصاصی، کانفیگ‌ها با VLESS + Reality ساخته می‌شوند (dest و serverNames را در فرم پلن تنظیم کنید). پلن‌های اشتراکی تنظیمات Reality را خودکار از اینباند پنل می‌خوانند.</small></span>
        <select name="reality"><option value="false">خاموش</option><option value="true">روشن</option></select></label>
      <div class="form-sec">تنظیمات پیشرفته (اختیاری)</div>
      <label>SNI<input name="sni" dir="ltr"></label>
      <label>امنیت<select name="security"><option value="none">none</option><option value="tls">tls</option><option value="xtls">xtls</option></select></label>
      <label>نوع هدر<select name="header_type"><option value="none">none</option><option value="http">http</option></select></label>
      <label class="full">Request header<input name="request_header" dir="ltr"></label>
      <label class="full">Response header<input name="response_header" dir="ltr"></label>
      <label class="full">TLS settings<textarea name="tlsSettings" rows="2" dir="ltr"></textarea></label>
      <p class="hint">بعد از ذخیره، اتصال به پنل خودکار تست می‌شود.</p>
    </div>
    <div class="btn-row"><button class="btn primary">ذخیره و تست اتصال</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<?php page_foot();
