<?php
/** Sales and health reports in tabs. */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../settings/ov_pasarguard.php';

require_once __DIR__ . '/../settings/ov_pubrep.php';
$tabs = ['channel' => '📣 گزارش در کانال', 'users' => 'کاربران', 'orders' => 'سفارشات', 'income' => 'درآمد', 'cats' => 'دسته‌بندی‌ها', 'stock' => 'موجودی',
         'heavy' => 'پرمصرف‌ها', 'top' => 'برترین خریداران', 'range' => 'خرید در بازه', 'health' => 'سلامت سرورها'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'users';

// v68: post every sale to the owner's channel / group as well
handle_post(function ($a) {
    $c = ov_pubrep_cfg();
    if ($a === 'pubrep') {
        $chat = trim(en_num((string)($_POST['chat'] ?? '')));
        if (preg_match('#(?:t\.me|telegram\.me)/([A-Za-z0-9_]{4,})#', $chat, $m)) $chat = '@' . $m[1];
        if ($chat !== '' && !preg_match('/^(@[A-Za-z0-9_]{4,}|-?\d{5,})$/', $chat)) throw new RuntimeException('آیدی کانال را به شکل @channel یا عددی مثل -1001234567890 وارد کنید.');
        $kinds = array_values(array_intersect(array_keys(OV_PUBREP_KINDS), (array)($_POST['kinds'] ?? [])));
        $btnUrl = trim((string)($_POST['btn_url'] ?? ''));
        if ($btnUrl !== '' && !preg_match('#^(https?://|tg://)#i', $btnUrl)) $btnUrl = 'https://' . ltrim($btnUrl, '/');
        $n = ['on' => !empty($_POST['on']) ? 1 : 0, 'chat' => $chat, 'kinds' => $kinds ?: ['buy'], 'amount' => !empty($_POST['amount']) ? 1 : 0, 'plan' => !empty($_POST['plan']) ? 1 : 0,
            'service' => !empty($_POST['service']) ? 1 : 0, 'buyer' => in_array($_POST['buyer'] ?? '', ['mask', 'full', 'hide'], true) ? $_POST['buyer'] : 'mask',
            'head' => mb_substr(trim((string)($_POST['head'] ?? '')), 0, 60), 'btn' => mb_substr(trim((string)($_POST['btn'] ?? '')), 0, 60), 'btn_url' => mb_substr($btnUrl, 0, 200),
            'footer' => mb_substr(trim((string)($_POST['footer'] ?? '')), 0, 300)];
        if ($n['on'] && $chat !== '') {
            // the bot must be an admin there, or nothing can be posted
            $ch = bot_api('getChat', ['chat_id' => $chat]);
            if (empty($ch['ok'])) throw new RuntimeException('ربات به این کانال/گروه دسترسی ندارد: ' . ($ch['description'] ?? '') . ' — ربات را در کانال ادمین کنید (اجازه ارسال پیام) و دوباره ذخیره کنید.');
            $n['chat'] = (string)$ch['result']['id'];
            $n['chat_title'] = (string)($ch['result']['title'] ?? $chat);
        }
        ov_pubrep_put($n);
        if (isset($n['chat_title'])) { $x = ov_pubrep_cfg(); $x['chat_title'] = $n['chat_title']; ov_setting_put_raw($x); }
        flash('ok', $n['on'] ? 'ذخیره شد؛ از این پس هر خرید موفق در کانال هم گزارش می‌شود.' : 'ذخیره شد (ارسال در کانال خاموش است).');
    } elseif ($a === 'pubrep_test') {
        if (trim((string)$c['chat']) === '') throw new RuntimeException('اول آیدی کانال را ذخیره کنید.');
        [$t, $kb] = ov_pubrep_build($c, ['kind' => 'buy', 'name' => 'Hamid Nazari', 'service' => 'VPN', 'plan' => '۱۵ گیگ · ۳۰ روز', 'amount' => 430000, 'ts' => time(), 'code' => ov_pubrep_code('test' . time())]);
        $p = ['chat_id' => $c['chat'], 'text' => $t, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]; if ($kb) $p['reply_markup'] = $kb;
        $r = bot_api('sendMessage', $p);
        if (empty($r['ok'])) throw new RuntimeException('ارسال نشد: ' . ($r['description'] ?? '') . ' — ربات باید در کانال ادمین با اجازه ارسال پیام باشد.');
        flash('ok', 'یک گزارش نمونه در کانال فرستاده شد.');
    }
}, 'reports.php?tab=channel');
function ov_setting_put_raw(array $x)
{
    $v = json_encode($x, JSON_UNESCAPED_UNICODE);
    if (qv("SELECT COUNT(*) FROM setting WHERE type='OV_PUBREP'")) q("UPDATE setting SET value=? WHERE type='OV_PUBREP'", 's', $v);
    else q("INSERT INTO setting (type, value) VALUES ('OV_PUBREP', ?)", 's', $v);
}
$OK = "('approved','paid','paid_with_wallet')";
$now = time();
page_head('گزارش‌ها');
?>
<main class="wrap">
<?= tabs_bar($tabs, $tab) ?>
<?php if ($tab === 'channel'):
    $c = ov_pubrep_cfg(); [$pv, $pkb] = ov_pubrep_build($c, ['kind' => 'buy', 'name' => 'Hamid Nazari', 'service' => 'VPN', 'plan' => '۱۵ گیگ · ۳۰ روز', 'amount' => 430000, 'ts' => time(), 'code' => ov_pubrep_code('pv')]);
    $pbtn = $pkb ? (json_decode($pkb, true)['inline_keyboard'][0][0]['text'] ?? '') : ''; $ctitle = (string)(json_decode((string)qv("SELECT value FROM setting WHERE type='OV_PUBREP'"), true)['chat_title'] ?? ''); ?>
  <div class="pr-grid">
  <section class="card">
    <?= card_h('گزارش فروش در کانال یا گروه', $c['on'] ? '<span class="tag ok">روشن</span>' : '<span class="tag">خاموش</span>') ?>
    <p class="muted small" style="margin-top:0">هر خرید موفق، علاوه بر گزارش کامل که برای شما می‌آید، به شکل خلاصه و مرتب در کانال یا گروهی که می‌گذارید هم فرستاده می‌شود؛ برای اعتمادسازی و تبلیغ. ربات را در آن کانال <b>ادمین</b> کنید (فقط اجازه ارسال پیام لازم است).</p>
    <form method="post" class="pr-form"><?= csrf_field() ?><input type="hidden" name="action" value="pubrep">
      <label class="check"><input type="checkbox" name="on" value="1" <?= $c['on'] ? 'checked' : '' ?>> ارسال گزارش‌ها در کانال روشن باشد</label>
      <label>آیدی کانال یا گروه<input name="chat" dir="ltr" value="<?= h($c['chat']) ?>" placeholder="@my_channel  یا  -1001234567890"></label>
      <?php if ($ctitle !== '' && $c['chat'] !== ''): ?><p class="muted small" style="margin:-4px 0 0">وصل به: <b><?= h($ctitle) ?></b></p><?php endif; ?>
      <fieldset class="pr-set"><legend>کدام گزارش‌ها</legend>
        <?php foreach (OV_PUBREP_KINDS as $k => [$i, , $l]): ?><label class="check"><input type="checkbox" name="kinds[]" value="<?= $k ?>" <?= in_array($k, (array)$c['kinds'], true) ? 'checked' : '' ?>> <?= $i ?> <?= h($l) ?></label><?php endforeach; ?>
      </fieldset>
      <fieldset class="pr-set"><legend>چه چیزهایی نوشته شود</legend>
        <label class="check"><input type="checkbox" name="service" value="1" <?= $c['service'] ? 'checked' : '' ?>> سرویس (اسم سرور)</label>
        <label class="check"><input type="checkbox" name="plan" value="1" <?= $c['plan'] ? 'checked' : '' ?>> پلن (حجم و زمان)</label>
        <label class="check"><input type="checkbox" name="amount" value="1" <?= $c['amount'] ? 'checked' : '' ?>> مبلغ</label>
        <label>اسم خریدار<select name="buyer"><option value="mask" <?= $c['buyer'] === 'mask' ? 'selected' : '' ?>>نیمه‌پنهان (Ham***ari) — پیشنهادی</option><option value="full" <?= $c['buyer'] === 'full' ? 'selected' : '' ?>>کامل</option><option value="hide" <?= $c['buyer'] === 'hide' ? 'selected' : '' ?>>نوشته نشود</option></select></label>
      </fieldset>
      <fieldset class="pr-set"><legend>ظاهر</legend>
        <label>عنوان خرید جدید<input name="head" maxlength="60" value="<?= h($c['head']) ?>" placeholder="🛒 سفارش موفق"></label>
        <label>متن دکمه<input name="btn" maxlength="60" value="<?= h($c['btn']) ?>" placeholder="🛍 خرید آنی از ربات ما"></label>
        <label>لینک دکمه (خالی = لینک ربات)<input name="btn_url" dir="ltr" value="<?= h($c['btn_url']) ?>" placeholder="https://t.me/your_bot"></label>
        <label>متن پایانی (اختیاری)<textarea name="footer" rows="2" maxlength="300" placeholder="پشتیبانی ۲۴ ساعته · @support"><?= h($c['footer']) ?></textarea></label>
      </fieldset>
      <div class="row-btns"><button class="btn primary">ذخیره</button></div>
    </form>
    <form method="post" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="action" value="pubrep_test"><button class="btn ghost sm" <?= $c['chat'] === '' ? 'disabled' : '' ?>>📨 ارسال یک گزارش نمونه در کانال</button>
      <span class="muted small"><?= (int)$c['sent'] ? ' تا الان ' . fa_num($c['sent']) . ' گزارش فرستاده شده.' : '' ?></span></form>
    <?php if ($c['last_err'] !== ''): ?><p class="flash error" style="margin-top:10px">آخرین ارسال ناموفق بود: <?= h($c['last_err']) ?></p><?php endif; ?>
  </section>
  <section class="card pr-pv-card"><?= card_h('پیش‌نمایش در تلگرام') ?>
    <div class="pr-tg"><div class="pr-bub"><div class="pr-ch"><?= h($ctitle !== '' ? $ctitle : 'کانال شما') ?></div><div class="pr-txt"><?= str_replace(["<br />\n<blockquote>", "</blockquote><br />"], ['<blockquote>', '</blockquote>'], nl2br(strip_tags($pv, '<b><code><blockquote>'))) ?></div><div class="pr-time"><?= fa_num(date('H:i')) ?></div></div>
      <?php if ($pbtn !== ''): ?><div class="pr-kb"><?= h($pbtn) ?></div><?php endif; ?></div>
    <p class="muted small">پیش‌نمایش با تنظیمات ذخیره‌شده است؛ بعد از ذخیره به‌روز می‌شود.</p>
  </section>
  </div>
  <style>.pr-grid{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:16px;align-items:start}@media(max-width:900px){.pr-grid{grid-template-columns:1fr}}
  .pr-form{display:grid;gap:12px}.pr-set{border:1px solid var(--line);border-radius:14px;padding:10px 14px 12px;display:grid;gap:8px;margin:0}.pr-set legend{padding:0 6px;font-weight:700;font-size:13px}
  .pr-tg{background:linear-gradient(160deg,#1c2733,#0e1621);border-radius:18px;padding:22px 16px;min-height:260px}
  .pr-bub{max-width:330px;margin-inline-start:auto;background:#182533;color:#e9eef3;border-radius:14px 14px 4px 14px;padding:10px 12px 6px;box-shadow:0 2px 6px rgba(0,0,0,.25);line-height:1.9;font-size:13.5px}
  .pr-ch{color:#e58bb4;font-weight:800;font-size:13px}.pr-txt code{font-family:ui-monospace,monospace;background:none;color:#fff;direction:ltr;unicode-bidi:embed}.pr-txt blockquote{margin:6px 0;padding:6px 10px;border-inline-start:3px solid #4ea4f6;background:rgba(78,164,246,.12);border-radius:6px}.pr-time{text-align:left;color:#6d7f8f;font-size:11px}
  .pr-kb{max-width:330px;margin:4px 0 0 auto;background:rgba(40,55,70,.85);color:#fff;text-align:center;border-radius:10px;padding:9px;font-weight:700;font-size:13px}</style>
<?php elseif ($tab === 'users'):
    $s = day_series('users', 'date', 30);
    $total = (int)qv("SELECT COUNT(*) FROM users");
    $buyers = (int)qv("SELECT COUNT(DISTINCT userid) FROM orders_list");
    $testers = (int)qv("SELECT COUNT(*) FROM users WHERE freetrial IS NOT NULL AND freetrial<>''");
    $banned = (int)qv("SELECT COUNT(*) FROM users WHERE step='banned'"); ?>
  <section class="stats">
    <?= stat_card('کل کاربران', fa_num($total), 'users') ?>
    <?= stat_card('خریداران', fa_num($buyers) . ' <small class="muted">(' . fa_num($total ? round(100 * $buyers / $total) : 0) . '٪)</small>', 'cart', 'ok') ?>
    <?= stat_card('تست گرفته‌اند', fa_num($testers), 'gift') ?>
    <?= stat_card('مسدود', fa_num($banned), 'users', $banned ? 'off' : '') ?>
  </section>
  <section class="card mt"><?= card_h('کاربران جدید ۳۰ روز اخیر', 'مجموع: ' . fa_num(array_sum($s))) ?><?= bars_svg($s) ?></section>
<?php elseif ($tab === 'orders'):
    $s = day_series('orders_list', 'date', 30);
    $act = (int)qv("SELECT COUNT(*) FROM orders_list WHERE status=1 AND expire_date > ?", 'i', $now);
    $exp = (int)qv("SELECT COUNT(*) FROM orders_list WHERE expire_date > 0 AND expire_date <= ?", 'i', $now);
    $soon = (int)qv("SELECT COUNT(*) FROM orders_list WHERE status=1 AND expire_date > ? AND expire_date <= ?", 'ii', $now, $now + 3 * 86400); ?>
  <section class="stats">
    <?= stat_card('کل سفارش‌ها', fa_num(qv("SELECT COUNT(*) FROM orders_list")), 'orders') ?>
    <?= stat_card('فعال', fa_num($act), 'check', 'ok') ?>
    <?= stat_card('تا ۳ روز دیگر تمام می‌شود', fa_num($soon), 'orders', $soon ? 'warn' : '') ?>
    <?= stat_card('منقضی', fa_num($exp), 'orders', 'off') ?>
  </section>
  <section class="card mt"><?= card_h('سفارش‌های ۳۰ روز اخیر', 'مجموع: ' . fa_num(array_sum($s))) ?><?= bars_svg($s) ?></section>
<?php elseif ($tab === 'income'):
    $s = sales_series(30);
    $from = strtotime('-365 days');
    $months = array_merge(q("SELECT date, amount FROM orders_list WHERE CAST(date AS SIGNED) >= ?", 'i', $from), q("SELECT date, amount FROM increase_order WHERE CAST(date AS SIGNED) >= ?", 'i', $from));
    $byMonth = [];
    foreach ($months as $r) { $k = ov_date('Y/m', (int)$r['date']); $byMonth[$k] = ($byMonth[$k] ?? 0) + $r['amount']; }
    ksort($byMonth); ?>
  <section class="card"><?= card_h('درآمد روزانه ۳۰ روز اخیر', 'مجموع: ' . money(array_sum($s)) . ' تومان') ?><?= bars_svg($s, true) ?></section>
  <section class="card table-card mt"><?= card_h('درآمد ماهانه (۱۲ ماه)') ?>
    <?php if ($byMonth): $mx = max($byMonth) ?: 1; ?><table class="table"><thead><tr><th>ماه</th><th>درآمد</th><th></th></tr></thead><tbody>
    <?php foreach (array_reverse($byMonth, true) as $m => $v): ?><tr><td><?= fa_num($m) ?></td><td><b><?= money($v) ?></b> تومان</td><td style="width:45%"><div class="hbar"><div class="bar"><i class="ok" style="width:<?= round(100 * $v / $mx) ?>%"></i></div></div></td></tr><?php endforeach; ?>
    </tbody></table><?php else: ?><p class="muted empty">پرداخت تأییدشده‌ای نیست.</p><?php endif; ?></section>
<?php elseif ($tab === 'cats'):
    $rows = q("SELECT MAX(c.title) title, COUNT(o.id) n, COALESCE(SUM(o.amount),0) s FROM server_categories c
               LEFT JOIN server_plans p ON p.catid=c.id LEFT JOIN orders_list o ON o.fileid=p.id WHERE c.parent=0 GROUP BY c.id ORDER BY s DESC"); ?>
  <section class="card table-card"><?= card_h('فروش هر دسته‌بندی') ?>
    <?php if ($rows): $mx = max(array_column($rows, 's')) ?: 1; ?><table class="table"><thead><tr><th>دسته</th><th>تعداد فروش</th><th>مبلغ</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><b><?= h($r['title']) ?></b></td><td><?= fa_num($r['n']) ?></td><td><?= money($r['s']) ?></td><td style="width:40%"><div class="hbar"><div class="bar"><i class="ok" style="width:<?= round(100 * $r['s'] / $mx) ?>%"></i></div></div></td></tr><?php endforeach; ?>
    </tbody></table><?php else: ?><p class="muted empty">دسته‌ای نیست.</p><?php endif; ?></section>
<?php elseif ($tab === 'stock'):
    $rows = q("SELECT s.id, s.title, s.flag, s.ucount, s.active, s.state, (SELECT COUNT(*) FROM orders_list o WHERE o.server_id=s.id AND o.status=1 AND o.expire_date > ?) used FROM server_info s ORDER BY s.id", 'i', $now); ?>
  <section class="card table-card"><?= card_h('ظرفیت سرورها', 'ظرفیت باقی‌مانده = ظرفیت تعریف‌شده منهای کانفیگ‌های فعال') ?>
    <?php if ($rows): ?><table class="table"><thead><tr><th>سرور</th><th>ظرفیت</th><th>فعال</th><th>باقی‌مانده</th><th>وضعیت</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): $cap = max(1, (int)$r['ucount']); $pc = min(100, round(100 * $r['used'] / $cap)); ?>
      <tr><td><b><?= h($r['flag']) ?> <?= h($r['title']) ?></b></td><td><?= fa_num($r['ucount']) ?></td><td><?= fa_num($r['used']) ?></td><td><b><?= fa_num(max(0, $r['ucount'] - $r['used'])) ?></b></td>
        <td><span class="pill-badge <?= $r['active'] && $r['state'] ? 'on' : 'off' ?>"><?= !$r['active'] ? 'غیرفعال' : ($r['state'] ? 'فروش باز' : 'فروش بسته') ?></span></td>
        <td style="width:30%"><div class="hbar"><div class="bar"><i class="<?= $pc > 90 ? 'bad' : ($pc > 70 ? 'warn' : 'ok') ?>" style="width:<?= $pc ?>%"></i></div></div></td></tr>
    <?php endforeach; ?></tbody></table><?php else: ?><p class="muted empty">سروری نیست.</p><?php endif; ?></section>
<?php elseif ($tab === 'heavy' || $tab === 'top'):
    $rows = $tab === 'heavy'
        ? q("SELECT o.userid, MAX(u.name) name, MAX(u.username) username, COUNT(*) v, SUM(o.status=1 AND o.expire_date > ?) a FROM orders_list o LEFT JOIN users u ON u.userid=o.userid GROUP BY o.userid ORDER BY a DESC, v DESC LIMIT 30", 'i', $now)
        : q("SELECT o.userid, MAX(u.name) name, MAX(u.username) username, SUM(o.amount) v, COUNT(*) a FROM orders_list o LEFT JOIN users u ON u.userid=o.userid GROUP BY o.userid ORDER BY v DESC LIMIT 30"); ?>
  <section class="card table-card"><?= card_h($tab === 'heavy' ? '۳۰ کاربر با بیشترین سرویس فعال' : '۳۰ خریدار برتر (بر اساس مبلغ خرید)') ?>
    <?php if ($rows): ?><table class="table"><thead><tr><th>#</th><th>کاربر</th><th><?= $tab === 'heavy' ? 'سرویس فعال' : 'مبلغ خرید' ?></th><th><?= $tab === 'heavy' ? 'کل سفارش‌ها' : 'تعداد خرید' ?></th></tr></thead><tbody>
    <?php foreach ($rows as $i => $r): ?><tr><td><span class="rank r<?= $i + 1 ?>"><?= fa_num($i + 1) ?></span></td>
      <td><a href="user.php?id=<?= h($r['userid']) ?>"><b><?= h($r['name'] ?: '—') ?></b> <span class="muted small mono"><?= h($r['userid']) ?></span></a></td>
      <td><b><?= $tab === 'heavy' ? fa_num($r['a']) : money($r['v']) . ' تومان' ?></b></td><td><?= fa_num($tab === 'heavy' ? $r['v'] : $r['a']) ?></td></tr>
    <?php endforeach; ?></tbody></table><?php else: ?><p class="muted empty">داده‌ای نیست.</p><?php endif; ?></section>
<?php elseif ($tab === 'range'):
    $parse = function ($s, $end) {
        $s = trim(en_num($s));
        if (!preg_match('~^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$~', $s, $m)) return null;
        if ((int)$m[1] < 1700) { require_once __DIR__ . '/../settings/jdf.php'; return jmktime($end ? 23 : 0, $end ? 59 : 0, $end ? 59 : 0, (int)$m[2], (int)$m[3], (int)$m[1]); }
        return strtotime("{$m[1]}-{$m[2]}-{$m[3]} " . ($end ? '23:59:59' : '00:00:00'));
    };
    $fromS = $_GET['from'] ?? ov_date('Y/m/d', strtotime('-7 days'));
    $toS = $_GET['to'] ?? ov_date('Y/m/d');
    $from = $parse($fromS, false); $to = $parse($toS, true); ?>
  <form class="card" method="get"><input type="hidden" name="tab" value="range">
    <?= card_h('خرید در بازه زمانی', 'تاریخ را شمسی وارد کنید، مثل ۱۴۰۵/۰۸/۰۱') ?>
    <div class="form-grid"><label>از تاریخ<input name="from" value="<?= h(en_num($fromS)) ?>" dir="ltr"></label><label>تا تاریخ<input name="to" value="<?= h(en_num($toS)) ?>" dir="ltr"></label></div>
    <div class="btn-row mt"><button class="btn primary">نمایش گزارش</button></div>
  </form>
  <?php if ($from && $to):
    $rows = q("SELECT o.*, u.name FROM orders_list o LEFT JOIN users u ON u.userid=o.userid WHERE CAST(o.date AS SIGNED) BETWEEN ? AND ? ORDER BY o.id DESC LIMIT 1000", 'ii', $from, $to);
    $sum = array_sum(array_column($rows, 'amount')); ?>
  <section class="stats mt">
    <?= stat_card('تعداد خرید', fa_num(count($rows)), 'cart') ?>
    <?= stat_card('مبلغ کل', money($sum) . ' تومان', 'coin', 'ok') ?>
    <?= stat_card('خریداران', fa_num(count(array_unique(array_column($rows, 'userid')))), 'users') ?>
  </section>
  <section class="card table-card mt"><?php if ($rows): ?><table class="table"><thead><tr><th>کاربر</th><th>ریمارک</th><th>مبلغ</th><th>تاریخ</th></tr></thead><tbody>
    <?php foreach ($rows as $o): ?><tr><td><a href="user.php?id=<?= h($o['userid']) ?>"><?= h($o['name'] ?: $o['userid']) ?></a></td><td class="mono"><?= h($o['remark']) ?></td><td><?= money($o['amount']) ?></td><td class="muted small"><?= jd($o['date'], 'Y/m/d H:i') ?></td></tr><?php endforeach; ?>
  </tbody></table><?php else: ?><p class="muted empty">در این بازه خریدی ثبت نشده.</p><?php endif; ?></section>
  <?php elseif (isset($_GET['from'])): ?><div class="flash error mt">تاریخ‌ها را به شکل ۱۴۰۵/۰۸/۰۱ وارد کنید.</div><?php endif; ?>
<?php else:
    $rows = q("SELECT c.id, c.panel_url, c.type, i.title, i.flag, i.active FROM server_config c LEFT JOIN server_info i ON i.id=c.id ORDER BY c.id");
    $dir = tenant_data_dir(OVERAL_TENANT_ID) . '/xui/'; ?>
  <section class="card table-card"><?= card_h('سلامت سرورها', 'وضعیت آخرین اتصال ربات به هر پنل. برای تست تازه، از صفحه سرورها «تست اتصال» را بزنید.') ?>
    <?php if ($rows): ?><table class="table"><thead><tr><th>سرور</th><th>نوع پنل</th><th>وضعیت</th><th>آخرین اتصال موفق</th><th>آخرین خطا</th></tr></thead><tbody>
    <?php foreach ($rows as $r): $st = json_decode((string)@file_get_contents($dir . (int)$r['id'] . '.json'), true) ?: [];
        $off = ($st['offline_until'] ?? 0) > $now;
        $okAt = (int)($st['at'] ?? ($st['mz_at'] ?? 0)); ?>
      <tr><td><b><?= h($r['flag']) ?> <?= h($r['title'] ?: '#' . $r['id']) ?></b><div class="muted small mono"><?= h(parse_url((string)$r['panel_url'], PHP_URL_HOST)) ?></div></td>
        <td><?= h($r['type'] === 'marzban' ? (function_exists('ov_is_pg') && ov_is_pg($r['id']) ? 'پاسارگاد' : 'مرزبان') : (function_exists('ov_is_op') && ov_is_op($r['id']) ? 'Over-Panel' : (!empty($st['v3']) ? '3x-ui نسخه ۳' : 'x-ui / 3x-ui'))) ?></td>
        <td><span class="pill-badge <?= $off ? 'off' : ($okAt ? 'on' : '') ?>"><?= $off ? '● آفلاین' : ($okAt ? '● در دسترس' : 'هنوز تست نشده') ?></span></td>
        <td class="muted small"><?= $okAt ? jd($okAt, 'Y/m/d H:i') : '—' ?></td>
        <td class="muted small"><?= h($st['last_error'] ?? ($off ? 'اتصال برقرار نشد' : '—')) ?></td></tr>
    <?php endforeach; ?></tbody></table><?php else: ?><p class="muted empty">سروری اضافه نشده.</p><?php endif; ?></section>
<?php endif; ?>
</main>
<?php page_foot();
