<?php
/** Everything about one user: profile, wallet, services, payments, tickets and the actions on them. */
require __DIR__ . '/includ/ui.php';

$key = trim(en_num($_GET['id'] ?? ($_GET['q'] ?? '')));
$key = ltrim($key, '@');
$u = null;
if ($key !== '') {
    $u = ctype_digit($key) ? q1("SELECT * FROM users WHERE userid=?", 's', $key) : null;
    if (!$u) $u = q1("SELECT * FROM users WHERE username=? OR username=?", 'ss', $key, '@' . $key);
}

handle_post(function ($a) {
    $uid = post_str('uid', 32);
    $u = q1("SELECT * FROM users WHERE userid=?", 's', $uid);
    if (!$u) throw new RuntimeException('کاربر پیدا نشد.');
    $notify = !empty($_POST['notify']);
    switch ($a) {
        case 'wallet':
            $amount = post_int('amount');
            if ($amount <= 0) throw new RuntimeException('مبلغ را وارد کنید.');
            $new = ($_POST['mode'] ?? 'add') === 'sub' ? (int)$u['wallet'] - $amount : (int)$u['wallet'] + $amount;
            if ($new < 0) throw new RuntimeException('موجودی کافی نیست؛ موجودی فعلی ' . number_format($u['wallet']) . ' تومان است.');
            q("UPDATE users SET wallet=? WHERE userid=?", 'is', $new, $uid);
            if ($notify) bot_api('sendMessage', ['chat_id' => $uid, 'text' => (($_POST['mode'] ?? 'add') === 'sub' ? '➖ ' : '➕ ') . number_format($amount) . " تومان " . (($_POST['mode'] ?? 'add') === 'sub' ? 'از کیف پول شما کسر شد.' : 'به کیف پول شما اضافه شد.') . "\n💰 موجودی: " . number_format($new) . ' تومان']);
            flash('ok', 'موجودی جدید: ' . money($new) . ' تومان');
            break;
        case 'message':
            $text = post_str('text', 3800);
            if ($text === '') throw new RuntimeException('متن پیام خالی است.');
            $r = bot_api('sendMessage', ['chat_id' => $uid, 'text' => $text, 'parse_mode' => 'HTML']);
            flash(!empty($r['ok']) ? 'ok' : 'error', !empty($r['ok']) ? 'پیام ارسال شد.' : 'ارسال نشد: ' . ($r['description'] ?? 'کاربر ربات را بسته است'));
            break;
        case 'ban':
            q("UPDATE users SET step='banned' WHERE userid=?", 's', $uid);
            flash('ok', 'کاربر مسدود شد.');
            break;
        case 'unban':
            q("UPDATE users SET step='none' WHERE userid=?", 's', $uid);
            flash('ok', 'کاربر آزاد شد.');
            break;
        case 'agent_on':
            $pct = max(0, min(100, post_int('pct')));
            $d = json_decode((string)$u['discount_percent'], true) ?: [];
            $d['normal'] = (string)$pct;
            q("UPDATE users SET is_agent=1, discount_percent=?, agent_date=? WHERE userid=?", 'sis', json_encode($d), time(), $uid);
            if ($notify) bot_api('sendMessage', ['chat_id' => $uid, 'text' => "🤝 شما نماینده شدید و از این پس {$pct}٪ تخفیف روی خریدها دارید."]);
            flash('ok', "کاربر نماینده شد ({$pct}٪ تخفیف).");
            break;
        case 'agent_off':
            q("UPDATE users SET is_agent=0 WHERE userid=?", 's', $uid);
            flash('ok', 'نمایندگی برداشته شد.');
            break;
        case 'reset_test':
            q("UPDATE users SET freetrial=NULL WHERE userid=?", 's', $uid);
            flash('ok', 'کاربر می‌تواند دوباره اکانت تست بگیرد.');
            break;
        case 'admin_on':
            q("UPDATE users SET isAdmin=1 WHERE userid=?", 's', $uid);
            flash('ok', 'کاربر ادمین ربات شد.');
            break;
        case 'admin_off':
            q("UPDATE users SET isAdmin=0 WHERE userid=?", 's', $uid);
            flash('ok', 'ادمین برداشته شد.');
            break;
        case 'order_toggle':
            q("UPDATE orders_list SET status = IF(status=1,0,1) WHERE id=? AND userid=?", 'is', post_int('oid'), $uid);
            flash('ok', 'وضعیت سرویس در ربات تغییر کرد.');
            break;
    }
}, 'id=' . rawurlencode($_POST['uid'] ?? ''));

$tab = $_GET['tab'] ?? 'services';
page_head('جزئیات کاربر');
?>
<main class="wrap">
<form class="toolbar-row" method="get">
  <input class="search" type="search" name="id" value="<?= h($key) ?>" placeholder="آیدی عددی یا یوزرنیم کاربر…" autofocus>
  <button class="btn primary"><?= svg(ICONS['search'], 16) ?> جستجو</button>
</form>
<?php if ($key === ''): ?>
  <div class="card empty-card"><div class="empty-ico"><?= svg(ICONS['search'], 26) ?></div><p>آیدی عددی یا یوزرنیم کاربر را وارد کنید تا همه اطلاعات، سرویس‌ها و پرداخت‌هایش را ببینید.</p></div>
<?php elseif (!$u): ?>
  <div class="card empty-card"><div class="empty-ico"><?= svg(ICONS['search'], 26) ?></div><p>کاربری با «<?= h($key) ?>» پیدا نشد. آیدی عددی را از بخش کاربران کپی کنید.</p></div>
<?php else:
    $uid = $u['userid'];
    $now = time();
    $banned = $u['step'] === 'banned';
    $orders = (int)qv("SELECT COUNT(*) FROM orders_list WHERE userid=?", 's', $uid);
    $active = (int)qv("SELECT COUNT(*) FROM orders_list WHERE userid=? AND status=1 AND expire_date > ?", 'si', $uid, $now);
    $paid = (int)qv("SELECT COALESCE(SUM(amount),0) FROM orders_list WHERE userid=?", 's', $uid) + (int)qv("SELECT COALESCE(SUM(amount),0) FROM increase_order WHERE userid=?", 's', $uid);
    $invites = (int)qv("SELECT COUNT(*) FROM users WHERE refered_by=?", 's', $uid);
    $ref = $u['refered_by'] ? q1("SELECT name, userid FROM users WHERE userid=?", 's', $u['refered_by']) : null;
    $disc = json_decode((string)$u['discount_percent'], true) ?: [];
    $kind = $banned ? ['off', 'مسدود'] : ($u['is_agent'] ? ['warn', 'نماینده · ' . fa_num($disc['normal'] ?? 0) . '٪'] : ((int)$u['isAdmin'] ? ['on', 'ادمین'] : ['', 'کاربر عادی']));
?>
<section class="card uhead">
  <div class="who"><span class="avatar big"><?= h(mb_strtoupper(mb_substr($u['name'] ?: '?', 0, 1))) ?></span>
    <div><b class="uname"><?= h($u['name'] ?: '—') ?></b>
      <div class="muted small"><span class="mono"><?= h($uid) ?></span><?php if ($u['username'] && $u['username'] !== 'ندارد'): ?> · <a class="mono" dir="ltr" href="https://t.me/<?= h(ltrim($u['username'], '@')) ?>" target="_blank" rel="noopener">@<?= h(ltrim($u['username'], '@')) ?></a><?php endif; ?></div></div></div>
  <span class="pill-badge <?= $kind[0] ?>"><?= $kind[1] ?></span>
</section>

<section class="kv mt">
  <div><span>موجودی کیف پول</span><b><?= money($u['wallet']) ?> تومان</b></div>
  <div><span>سرویس فعال</span><b><?= fa_num($active) ?> از <?= fa_num($orders) ?></b></div>
  <div><span>مجموع خرید</span><b><?= money($paid) ?> تومان</b></div>
  <div><span>زیرمجموعه‌ها</span><b><?= fa_num($invites) ?></b></div>
  <div><span>معرف</span><b><?= $ref ? '<a href="?id=' . h($ref['userid']) . '">' . h($ref['name'] ?: $ref['userid']) . '</a>' : '—' ?></b></div>
  <div><span>شماره موبایل</span><b class="mono"><?= h($u['phone'] ?: '—') ?></b></div>
  <div><span>اکانت تست</span><b><?= $u['freetrial'] ? 'استفاده شده' : 'استفاده نشده' ?></b></div>
  <div><span>تاریخ عضویت</span><b><?= jd($u['date'], 'Y/m/d H:i') ?></b></div>
</section>

<section class="card mt">
  <?= card_h('عملیات روی کاربر') ?>
  <div class="uacts">
    <button class="btn primary sm" type="button" onclick="openDlg('dlgWallet')"><?= svg(ICONS['wallet'], 16) ?> کیف پول</button>
    <button class="btn ghost sm" type="button" onclick="openDlg('dlgMsg')"><?= svg(ICONS['send'], 16) ?> ارسال پیام</button>
    <?php if ($u['is_agent']): ?>
      <?= row_btn('agent_off', 0, 'برداشتن نمایندگی', 'ghost', 'نمایندگی این کاربر برداشته شود؟', ['uid' => $uid]) ?>
    <?php else: ?>
      <button class="btn ghost sm" type="button" onclick="openDlg('dlgAgent')"><?= svg(ICONS['shield'], 16) ?> نماینده کردن</button>
    <?php endif; ?>
    <?php if ($u['freetrial']): ?><?= row_btn('reset_test', 0, 'ریست اکانت تست', 'ghost', '', ['uid' => $uid]) ?><?php endif; ?>
    <?= (int)$u['isAdmin'] ? row_btn('admin_off', 0, 'برداشتن ادمین', 'ghost', 'ادمین بودن این کاربر برداشته شود؟', ['uid' => $uid]) : row_btn('admin_on', 0, 'ادمین کردن', 'ghost', 'این کاربر به مدیریت ربات دسترسی پیدا کند؟', ['uid' => $uid]) ?>
    <span class="push"></span>
    <?= $banned ? row_btn('unban', 0, 'آزاد کردن', 'ok', '', ['uid' => $uid]) : row_btn('ban', 0, 'مسدود کردن', 'danger', 'این کاربر مسدود شود؟', ['uid' => $uid]) ?>
  </div>
</section>

<?= tabs_bar(['services' => 'سرویس‌ها', 'pays' => 'پرداخت‌ها', 'tickets' => 'تیکت‌ها', 'invites' => 'زیرمجموعه‌ها'], $tab, 'tab', ['id' => $uid]) ?>
<section class="card table-card">
<?php if ($tab === 'pays'):
    $rows = q("SELECT * FROM pays WHERE user_id=? ORDER BY id DESC LIMIT 200", 's', $uid); ?>
  <?php if ($rows): ?><table class="table"><thead><tr><th>کد</th><th>نوع</th><th>مبلغ</th><th>تاریخ</th><th>وضعیت</th></tr></thead><tbody>
  <?php foreach ($rows as $p): $ok = in_array($p['state'], ['approved', 'paid', 'paid_with_wallet'], true); ?>
    <tr><td class="mono small"><?= h($p['hash_id']) ?></td><td><?= h($p['type']) ?></td><td><b><?= money($p['price']) ?></b></td><td class="muted small"><?= jd($p['request_date'], 'Y/m/d H:i') ?></td>
      <td><span class="pill-badge <?= $ok ? 'on' : (in_array($p['state'], ['declined', 'canceled'], true) ? 'off' : 'warn') ?>"><?= $ok ? 'تأیید شده' : h($p['state']) ?></span></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php else: ?><p class="muted empty">پرداختی ثبت نشده.</p><?php endif; ?>
<?php elseif ($tab === 'tickets'):
    $rows = q("SELECT * FROM chats WHERE user_id=? ORDER BY id DESC LIMIT 100", 's', $uid); ?>
  <?php if ($rows): ?><table class="table"><thead><tr><th>عنوان</th><th>دسته</th><th>تاریخ</th><th>وضعیت</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $c): ?>
    <tr><td><?= h($c['title']) ?></td><td><?= h($c['category']) ?></td><td class="muted small"><?= jd($c['create_date'], 'Y/m/d H:i') ?></td>
      <td><span class="pill-badge <?= (int)$c['state'] === 2 ? '' : 'warn' ?>"><?= (int)$c['state'] === 2 ? 'بسته' : ((int)$c['state'] === 1 ? 'پاسخ داده شده' : 'جدید') ?></span></td>
      <td><a class="ibtn acc" href="tickets.php?t=<?= (int)$c['id'] ?>" title="مشاهده"><?= svg(ICONS['eye'], 17) ?></a></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php else: ?><p class="muted empty">تیکتی ندارد.</p><?php endif; ?>
<?php elseif ($tab === 'invites'):
    $rows = q("SELECT userid, name, username, date FROM users WHERE refered_by=? ORDER BY id DESC LIMIT 200", 's', $uid); ?>
  <?php if ($rows): ?><table class="table"><thead><tr><th>کاربر</th><th>عضویت</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><a href="?id=<?= h($r['userid']) ?>"><b><?= h($r['name']) ?></b> <span class="muted small mono"><?= h($r['userid']) ?></span></a></td><td class="muted small"><?= jd($r['date']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <?php else: ?><p class="muted empty">زیرمجموعه‌ای ندارد.</p><?php endif; ?>
<?php else:
    $srv = [];
    foreach (q("SELECT id, title FROM server_info") as $s) $srv[$s['id']] = $s['title'];
    $rows = q("SELECT * FROM orders_list WHERE userid=? ORDER BY id DESC LIMIT 200", 's', $uid); ?>
  <?php if ($rows): ?><table class="table"><thead><tr><th>ریمارک</th><th>سرور</th><th>پروتکل</th><th>مبلغ</th><th>خرید</th><th>انقضا</th><th>وضعیت</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $o): $exp = $o['expire_date'] && $o['expire_date'] < $now;
      $stt = !$o['status'] ? ['off', 'غیرفعال'] : ($exp ? ['warn', 'منقضی'] : ['on', 'فعال']); ?>
    <tr><td class="mono"><?= h($o['remark']) ?></td><td><?= h($srv[$o['server_id']] ?? '—') ?></td><td><?= proto_badge($o['protocol'], json_decode((string)$o['link'], true)[0] ?? '') ?></td>
      <td><?= money($o['amount']) ?></td><td class="muted small"><?= jd($o['date']) ?></td>
      <td class="muted small"><?= $o['expire_date'] ? jd($o['expire_date']) . ($exp ? '' : '<br>' . fa_num(ceil(($o['expire_date'] - $now) / 86400)) . ' روز') : '—' ?></td>
      <td><span class="pill-badge <?= $stt[0] ?>"><?= $stt[1] ?></span></td>
      <td><div class="iacts">
        <?php if ($o['token']): ?><a class="ibtn" href="../settings/subLink.php?token=<?= h($o['token']) ?>&amp;view=1" target="_blank" rel="noopener" title="صفحه اشتراک"><?= svg(ICONS['eye'], 17) ?></a><?php endif; ?>
        <?= icon_btn('order_toggle', 0, $o['status'] ? 'check' : 'refresh', $o['status'] ? 'غیرفعال کردن در ربات' : 'فعال کردن در ربات', $o['status'] ? 'ok' : '', '', ['uid' => $uid, 'oid' => $o['id']]) ?>
      </div></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php else: ?><p class="muted empty">این کاربر هنوز سرویسی نخریده.</p><?php endif; ?>
<?php endif; ?>
</section>

<dialog class="sheet mini" id="dlgWallet"><form method="post" class="mini-body">
  <?= csrf_field() ?><input type="hidden" name="action" value="wallet"><input type="hidden" name="uid" value="<?= h($uid) ?>">
  <h3>کیف پول — موجودی <?= money($u['wallet']) ?> تومان</h3>
  <div class="seg"><label><input type="radio" name="mode" value="add" checked><span>افزایش</span></label><label><input type="radio" name="mode" value="sub"><span>کاهش</span></label></div>
  <label>مبلغ (تومان)<input name="amount" required inputmode="numeric" dir="ltr" oninput="fmtMoney(this)"></label>
  <label class="check"><input type="checkbox" name="notify" value="1" checked> به کاربر اطلاع داده شود</label>
  <div class="btn-row"><button class="btn primary">ثبت</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
</form></dialog>
<dialog class="sheet mini" id="dlgMsg"><form method="post" class="mini-body">
  <?= csrf_field() ?><input type="hidden" name="action" value="message"><input type="hidden" name="uid" value="<?= h($uid) ?>">
  <h3>پیام به <?= h($u['name']) ?></h3>
  <textarea name="text" rows="6" required placeholder="متن پیام… (تگ‌های HTML مثل &lt;b&gt; مجاز است)"></textarea>
  <div class="btn-row"><button class="btn primary">ارسال</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
</form></dialog>
<dialog class="sheet mini" id="dlgAgent"><form method="post" class="mini-body">
  <?= csrf_field() ?><input type="hidden" name="action" value="agent_on"><input type="hidden" name="uid" value="<?= h($uid) ?>">
  <h3>نماینده کردن کاربر</h3>
  <label>درصد تخفیف روی همه خریدها<input name="pct" required inputmode="numeric" dir="ltr" value="10"></label>
  <label class="check"><input type="checkbox" name="notify" value="1" checked> به کاربر اطلاع داده شود</label>
  <div class="btn-row"><button class="btn primary">تأیید</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
</form></dialog>
<?php endif; ?>
</main>
<?php page_foot();
