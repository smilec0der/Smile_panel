<?php
/** v58: resellers of the app — accounts, limits, wallet and credit, prices, fixed plans, notifications. */
require __DIR__ . '/includ/app_ui.php';
$tab = in_array($_GET['tab'] ?? '', ['list', 'plans', 'notes', 'prices'], true) ? $_GET['tab'] : 'list';

function r_post_fields()
{
    $neg = fn($k) => trim((string)($_POST[$k] ?? '')) === '' ? -1 : max(0, post_int($k));
    $exp = post_str('expires_days', 6);
    return [
        'name' => post_str('name', 100), 'tag' => post_str('tag', 40), 'tg_id' => preg_replace('/\D/', '', en_num(post_str('tg_id', 32))),
        'active' => !empty($_POST['active']) ? 1 : 0, 'level' => isset(APP_RLEVELS[$_POST['level'] ?? '']) ? $_POST['level'] : 'full',
        'mode' => isset(APP_RMODES[$_POST['mode'] ?? '']) ? $_POST['mode'] : 'both',
        'max_users' => max(0, post_int('max_users')), 'max_servers' => max(0, post_int('max_servers')), 'max_gb' => max(0, post_int('max_gb')),
        'max_days' => max(0, post_int('max_days')), 'max_dev' => max(0, post_int('max_dev')), 'credit' => max(0, post_int('credit')),
        'discount' => min(100, $neg('discount')), 'price_gb' => $neg('price_gb'), 'price_day' => $neg('price_day'), 'price_extra' => $neg('price_extra'),
        'settle_days' => max(0, post_int('settle_days')), 'plans' => json_encode(array_values(array_map('intval', (array)($_POST['plans'] ?? [])))),
        'expires' => $exp === '' ? -1 : ((int)en_num($exp) > 0 ? time() + (int)en_num($exp) * 86400 : 0),
    ];
}

handle_post(function ($a) {
    $id = post_int('id');
    switch ($a) {
        case 'cfg':
            app_cfg_put(['r_open' => !empty($_POST['r_open']) ? 1 : 0, 'r_discount' => max(0, min(100, post_int('r_discount'))), 'r_price_gb' => max(0, post_int('r_price_gb')),
                'r_price_day' => max(0, post_int('r_price_day')), 'r_price_extra' => max(0, post_int('r_price_extra'))]);
            flash('ok', 'ذخیره شد.'); break;
        case 'open_all': app_cfg_put(['r_open' => 1]); flash('ok', 'دسترسی همه نمایندگان باز شد.'); break;
        case 'close_all': app_cfg_put(['r_open' => 0]); flash('ok', 'دسترسی همه نمایندگان بسته شد.'); break;
        case 'add':
            $u = strtolower(preg_replace('/[^A-Za-z0-9_.\-]/', '', post_str('username', 64)));
            if (strlen($u) < 3) throw new RuntimeException('نام کاربری حداقل ۳ حرف انگلیسی یا عدد باشد.');
            if (q1("SELECT 1 x FROM app_resellers WHERE username=?", 's', $u)) throw new RuntimeException('این نام کاربری قبلاً گرفته شده.');
            $pw = post_str('password', 64); if (strlen($pw) < 6) throw new RuntimeException('رمز حداقل ۶ حرف باشد.');
            $f = r_post_fields(); if ($f['expires'] < 0) $f['expires'] = 0;
            q("INSERT INTO app_resellers (username, pass, name, tag, tg_id, active, expires, level, mode, max_users, max_servers, max_gb, max_days, max_dev, credit, discount,
                price_gb, price_day, price_extra, settle_days, plans, brand, code, created) VALUES (?,?,?,?,?,1,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'{}',?,?)",
                'sssssiss' . str_repeat('i', 11) . 'sii', $u, password_hash($pw, PASSWORD_DEFAULT), $f['name'], $f['tag'], $f['tg_id'], $f['expires'], $f['level'], $f['mode'], $f['max_users'],
                $f['max_servers'], $f['max_gb'], $f['max_days'], $f['max_dev'], $f['credit'], $f['discount'], $f['price_gb'], $f['price_day'], $f['price_extra'], $f['settle_days'],
                $f['plans'], random_int(10000, 99999), time());
            $rid = (int)($GLOBALS['conn']->insert_id);
            if (($w = post_int('wallet')) !== 0) app_r_wallet($rid, $w, 'موجودی اولیه', true);
            flash('ok', 'نماینده ساخته شد.'); break;
        case 'edit':
            $f = r_post_fields();
            q("UPDATE app_resellers SET name=?, tag=?, tg_id=?, active=?, level=?, mode=?, max_users=?, max_servers=?, max_gb=?, max_days=?, max_dev=?, credit=?, discount=?,
                price_gb=?, price_day=?, price_extra=?, settle_days=?, plans=? WHERE id=?", 'sssiss' . str_repeat('i', 11) . 'si', $f['name'], $f['tag'], $f['tg_id'], $f['active'], $f['level'], $f['mode'],
                $f['max_users'], $f['max_servers'], $f['max_gb'], $f['max_days'], $f['max_dev'], $f['credit'], $f['discount'], $f['price_gb'], $f['price_day'], $f['price_extra'],
                $f['settle_days'], $f['plans'], $id);
            if ($f['expires'] >= 0) q("UPDATE app_resellers SET expires=? WHERE id=?", 'ii', $f['expires'], $id);
            if (($pw = post_str('password', 64)) !== '') { if (strlen($pw) < 6) throw new RuntimeException('رمز حداقل ۶ حرف باشد.'); q("UPDATE app_resellers SET pass=? WHERE id=?", 'si', password_hash($pw, PASSWORD_DEFAULT), $id); }
            flash('ok', 'ذخیره شد.'); break;
        case 'wallet':
            $amt = post_int('amount'); if (!$amt) throw new RuntimeException('مبلغ را بنویسید.');
            app_r_wallet($id, $amt, post_str('reason', 150) ?: ($amt > 0 ? 'شارژ توسط مدیر' : 'کسر توسط مدیر'), true);
            if (!empty($_POST['notify'])) { $r = app_reseller($id); app_r_notify($id, $amt > 0 ? 'good' : 'info', $amt > 0 ? 'کیف پول شارژ شد' : 'از کیف پول کسر شد', money(abs($amt)) . ' تومان. موجودی: ' . money($r['wallet']) . ' تومان'); }
            flash('ok', 'کیف پول به‌روز شد.'); break;
        case 'del':
            if (q1("SELECT 1 x FROM app_accounts WHERE reseller_id=?", 'i', $id)) throw new RuntimeException('این نماینده کاربر دارد؛ به‌جای حذف، غیرفعالش کنید.');
            q("DELETE FROM app_resellers WHERE id=?", 'i', $id); flash('ok', 'حذف شد.'); break;
        case 'plan':
            $t = post_str('title', 100);
            $vals = [post_int('reseller_id'), $t, max(0, post_int('price')), max(1, post_int('gb')), max(1, post_int('days')), max(1, post_int('devices', 1)), post_int('sort')];
            if ($id) q("UPDATE app_rplans SET reseller_id=?, title=?, price=?, gb=?, days=?, devices=?, sort=?, active=? WHERE id=?", 'isiiiiiii', ...array_merge($vals, [!empty($_POST['active']) ? 1 : 0, $id]));
            else q("INSERT INTO app_rplans (reseller_id, title, price, gb, days, devices, sort, active) VALUES (?,?,?,?,?,?,?,1)", 'isiiiii', ...$vals);
            flash('ok', 'پلن ذخیره شد.'); break;
        case 'plan_del': q("DELETE FROM app_rplans WHERE id=?", 'i', $id); flash('ok', 'حذف شد.'); break;
        case 'note':
            $kind = isset(APP_NOTE_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'info';
            $title = post_str('title', 190); if ($title === '') throw new RuntimeException('عنوان را بنویسید.');
            $n = app_r_notify(post_int('reseller_id'), $kind, $title, post_str('body', 3000), !empty($_POST['tg']));
            flash('ok', 'اعلان ثبت شد' . (!empty($_POST['tg']) ? ' و برای ' . fa_num($n) . ' نماینده در تلگرام فرستاده شد.' : '.')); break;
        case 'note_del': q("DELETE FROM app_rnotes WHERE id=?", 'i', $id); flash('ok', 'حذف شد.'); break;
    }
}, 'tab=' . $tab);

$c = app_cfg();
$rs = q("SELECT r.*, (SELECT COUNT(*) FROM app_accounts a WHERE a.reseller_id=r.id) users FROM app_resellers r ORDER BY r.active DESC, r.id DESC");
$splans = q("SELECT p.id, p.title, s.title stitle FROM server_plans p LEFT JOIN server_info s ON s.id=p.server_id WHERE p.active=1 ORDER BY p.server_id, p.id");
$panelUrl = app_bot_url() . 'settings/app_reseller.php';
app_head('نمایندگان برنامه');

function r_form($r = null)
{
    global $splans;
    $v = fn($k, $d = '') => $r ? $r[$k] : $d;
    $neg = fn($k) => $r && (int)$r[$k] >= 0 ? (int)$r[$k] : '';
    $pl = $r ? app_r_plans_allowed($r) : [];
    ob_start(); ?>
    <label>نام نماینده<input name="name" maxlength="100" value="<?= h($v('name')) ?>"></label>
    <label>تگ<input name="tag" maxlength="40" value="<?= h($v('tag')) ?>" placeholder="مثلاً VIP"></label>
    <label>آیدی عددی تلگرام<input name="tg_id" dir="ltr" value="<?= h($v('tg_id')) ?>" placeholder="برای اعلان و یادآوری"></label>
    <label>اعتبار حساب (روز از امروز، ۰ = همیشه<?= $r ? '، خالی = بدون تغییر' : '' ?>)<input name="expires_days" inputmode="numeric" value="<?= $r ? '' : '0' ?>"></label>
    <label>سطح دسترسی<select name="level"><?php foreach (APP_RLEVELS as $k => $l): ?><option value="<?= $k ?>" <?= $v('level', 'full') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>روش ساخت کاربر<select name="mode"><?php foreach (APP_RMODES as $k => $l): ?><option value="<?= $k ?>" <?= $v('mode', 'both') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>سقف ساخت کاربر (۰ = بی‌نهایت)<input name="max_users" type="number" min="0" value="<?= (int)$v('max_users', 0) ?>"></label>
    <label>سقف سرور اختصاصی خودش (۰ = نمی‌تواند)<input name="max_servers" type="number" min="0" value="<?= (int)$v('max_servers', 0) ?>"></label>
    <label>حداکثر حجم هر کاربر (گیگ، ۰ = آزاد)<input name="max_gb" type="number" min="0" value="<?= (int)$v('max_gb', 0) ?>"></label>
    <label>حداکثر مدت هر کاربر (روز، ۰ = آزاد)<input name="max_days" type="number" min="0" value="<?= (int)$v('max_days', 0) ?>"></label>
    <label>حداکثر دستگاه هر کاربر (۰ = پیش‌فرض)<input name="max_dev" type="number" min="0" value="<?= (int)$v('max_dev', 0) ?>"></label>
    <label>سقف اعتبار قرضی (تومان)<input name="credit" inputmode="numeric" value="<?= (int)$v('credit', 0) ?>" oninput="fmtMoney(this)"></label>
    <label>مهلت تسویه بدهی (روز، ۰ = بدون مهلت)<input name="settle_days" type="number" min="0" value="<?= (int)$v('settle_days', 0) ?>"></label>
    <label>تخفیف همکاری ٪ (خالی = پیش‌فرض)<input name="discount" inputmode="numeric" value="<?= $neg('discount') ?>"></label>
    <label>قیمت هر گیگ (خالی = پیش‌فرض)<input name="price_gb" inputmode="numeric" value="<?= $neg('price_gb') ?>"></label>
    <label>قیمت هر روز (خالی = پیش‌فرض)<input name="price_day" inputmode="numeric" value="<?= $neg('price_day') ?>"></label>
    <label>قیمت هر گیگ حجم اضافه (خالی = پیش‌فرض)<input name="price_extra" inputmode="numeric" value="<?= $neg('price_extra') ?>"></label>
    <label><?= $r ? 'رمز جدید (خالی = بدون تغییر)' : 'رمز عبور' ?><input name="password" type="text" dir="ltr" autocomplete="new-password" <?= $r ? '' : 'required minlength="6"' ?>></label>
    <div class="full"><div class="muted small" style="margin-bottom:6px">سرورهایی که می‌تواند رویشان کاربر بسازد (پلن‌های ربات)</div>
      <div class="app-row" style="gap:6px"><?php foreach ($splans as $p): ?><label class="app-tag" style="cursor:pointer"><input type="checkbox" name="plans[]" value="<?= (int)$p['id'] ?>" <?= in_array((int)$p['id'], $pl, true) ? 'checked' : '' ?>> <?= h(($p['stitle'] ?: 'سرور') . ' · ' . $p['title']) ?></label><?php endforeach; ?>
      <?php if (!$splans): ?><span class="muted small">پلن فعالی در ربات نیست.</span><?php endif; ?></div></div>
    <?php if ($r): ?><label class="check full"><input type="checkbox" name="active" value="1" <?= (int)$r['active'] ? 'checked' : '' ?>> فعال</label><?php endif; ?>
    <?php return ob_get_clean();
}
$TABS = ['list' => 'نمایندگان', 'plans' => 'پلن‌های ثابت', 'prices' => 'قیمت و تخفیف پیش‌فرض', 'notes' => 'اعلان به نمایندگان'];
?>
<main class="wrap">
<section class="app-hero">
  <div class="app-row" style="justify-content:space-between">
    <div><h2 style="margin:0">نمایندگان برنامه</h2><p class="muted" style="margin:6px 0 0">پنل نمایندگان: <a href="<?= h($panelUrl) ?>" target="_blank" rel="noopener" dir="ltr"><?= h($panelUrl) ?></a></p></div>
    <div class="app-row">
      <span class="app-pill <?= $c['r_open'] ? 'on' : '' ?>"><i></i><?= $c['r_open'] ? 'دسترسی نمایندگان باز' : 'دسترسی نمایندگان بسته' ?></span>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $c['r_open'] ? 'close_all' : 'open_all' ?>"><button class="btn ghost sm"><?= $c['r_open'] ? 'بستن برای همه' : 'باز کردن برای همه' ?></button></form>
    </div>
  </div>
  <div class="app-kpis">
    <?= stat_card('نمایندگان فعال', fa_num(count(array_filter($rs, fn($r) => (int)$r['active']))), 'shield') ?>
    <?= stat_card('کاربران نمایندگان', fa_num(array_sum(array_column($rs, 'users'))), 'users') ?>
    <?= stat_card('جمع بدهی', money(-array_sum(array_map(fn($r) => min(0, (int)$r['wallet']), $rs))) . ' ت', 'wallet', 'warn') ?>
    <?= stat_card('جمع موجودی', money(array_sum(array_map(fn($r) => max(0, (int)$r['wallet']), $rs))) . ' ت', 'coin') ?>
  </div>
</section>
<div class="app-tabs" style="margin-top:16px"><?php foreach ($TABS as $k => $l): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></div>

<?php if ($tab === 'list'): ?>
<section class="card"><details><summary class="section-head" style="cursor:pointer;list-style:none"><h2>+ نماینده جدید</h2></summary>
  <form method="post" class="grid" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <label>نام کاربری ورود<input name="username" required dir="ltr" minlength="3"></label>
    <label>موجودی اولیه کیف پول (تومان)<input name="wallet" inputmode="numeric" value="0" oninput="fmtMoney(this)"></label>
    <?= r_form() ?>
    <div class="full"><button class="btn primary">ساخت نماینده</button></div></form></details></section>
<?php foreach ($rs as $r): $blk = app_r_block($r); $pr = app_r_prices($r);
    $dl = ((int)$r['wallet'] < 0 && (int)$r['settle_days'] && (int)$r['debt_since']) ? (int)$r['debt_since'] + (int)$r['settle_days'] * 86400 : 0; ?>
<section class="card" style="margin-top:12px"><details>
  <summary class="app-row" style="cursor:pointer;list-style:none">
    <span class="dot <?= (int)$r['active'] ? 'on' : '' ?>" style="width:8px;height:8px;border-radius:50%;background:<?= (int)$r['active'] ? '#3DDC97' : 'var(--muted)' ?>"></span>
    <b><?= h($r['name'] ?: $r['username']) ?></b><span class="muted small" dir="ltr">@<?= h($r['username']) ?></span>
    <?php if ($r['tag']): ?><span class="app-tag main"><?= h($r['tag']) ?></span><?php endif; ?>
    <span class="app-tag"><?= fa_num($r['users']) ?><?= (int)$r['max_users'] ? ' / ' . fa_num($r['max_users']) : '' ?> کاربر</span>
    <span class="app-tag <?= (int)$r['wallet'] < 0 ? 'bad' : '' ?>"><?= (int)$r['wallet'] < 0 ? 'بدهی ' . money(-$r['wallet']) : 'موجودی ' . money($r['wallet']) ?> ت</span>
    <?php if ($dl): ?><span class="app-tag <?= $dl < time() ? 'bad' : 'warn' ?>">مهلت تسویه: <?= jd($dl) ?></span><?php endif; ?>
    <?php if ($blk): ?><span class="app-tag bad"><?= h(mb_substr($blk, 0, 40)) ?></span><?php endif; ?>
    <span class="muted small" style="margin-inline-start:auto">تخفیف <?= fa_num($pr['discount']) ?>٪ · ورود <?= app_ago($r['last_login']) ?></span>
  </summary>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;margin-top:14px">
    <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <?= r_form($r) ?>
      <div class="full app-row"><button class="btn primary sm">ذخیره</button><a class="btn ghost sm" href="app_users.php?r=<?= (int)$r['id'] ?>">کاربران این نماینده</a>
        <span class="muted small">اعتبار حساب: <?= (int)$r['expires'] ? jd($r['expires']) : 'همیشه' ?> · کد: <?= fa_num($r['code']) ?></span></div></form>
    <div>
      <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="wallet"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <label>مبلغ (منفی = کسر)<input name="amount" inputmode="numeric" required placeholder="مثلاً 500000 یا -200000"></label>
        <label>بابت<input name="reason" maxlength="150" placeholder="تسویه نقدی، جایزه، …"></label>
        <label class="check full"><input type="checkbox" name="notify" value="1" checked> به نماینده خبر بده</label>
        <div class="full"><button class="btn ghost sm">ثبت در کیف پول</button></div></form>
      <div class="muted small" style="margin:12px 0 6px">آخرین تراکنش‌ها</div>
      <?php foreach (q("SELECT * FROM app_rlog WHERE reseller_id=? ORDER BY id DESC LIMIT 6", 'i', (int)$r['id']) as $l): ?>
        <div class="app-row small" style="justify-content:space-between;border-bottom:1px solid var(--line);padding:5px 0"><span><?= h($l['reason']) ?></span><span dir="ltr" style="color:<?= $l['amount'] < 0 ? '#FF8A8A' : '#3DDC97' ?>"><?= money($l['amount']) ?></span><span class="muted"><?= jd($l['created']) ?></span></div>
      <?php endforeach; ?>
      <form method="post" data-confirm="این نماینده حذف شود؟" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm danger">حذف نماینده</button></form>
    </div>
  </div>
</details></section>
<?php endforeach; ?>
<?php if (!$rs): ?><p class="muted" style="margin-top:12px">هنوز نماینده‌ای نساخته‌اید.</p><?php endif; ?>

<?php elseif ($tab === 'plans'): $pls = q("SELECT * FROM app_rplans ORDER BY reseller_id, sort, id"); ?>
<section class="card"><div class="section-head"><h2>پلن ثابت جدید</h2><span class="muted small">تخفیف همکاری روی قیمت پایه پلن اعمال می‌شود</span></div>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="plan">
    <label>عنوان (اختیاری)<input name="title" maxlength="100" placeholder="مثلاً ۳۰ گیگ یک ماهه"></label>
    <label>برای<select name="reseller_id"><option value="0">همه نمایندگان</option><?php foreach ($rs as $r): ?><option value="<?= (int)$r['id'] ?>"><?= h($r['name'] ?: $r['username']) ?></option><?php endforeach; ?></select></label>
    <label>قیمت پایه (تومان)<input name="price" inputmode="numeric" required oninput="fmtMoney(this)"></label>
    <label>حجم (گیگ)<input name="gb" type="number" min="1" value="30"></label>
    <label>مدت (روز)<input name="days" type="number" min="1" value="30"></label>
    <label>دستگاه<input name="devices" type="number" min="1" value="1"></label>
    <label>ترتیب<input name="sort" type="number" value="<?= count($pls) + 1 ?>"></label>
    <div class="full"><button class="btn primary">افزودن پلن</button></div></form></section>
<section class="card table-card" style="margin-top:12px"><table class="table"><thead><tr><th>پلن</th><th>برای</th><th>قیمت</th><th>حجم / مدت / دستگاه</th><th></th></tr></thead><tbody>
<?php $rn = array_column($rs, null, 'id'); foreach ($pls as $p): ?><tr>
  <td><b><?= h($p['title'] ?: fa_num($p['gb']) . ' گیگ ' . fa_num($p['days']) . ' روزه') ?></b><?= $p['active'] ? '' : ' <span class="app-tag bad">خاموش</span>' ?></td>
  <td><?= (int)$p['reseller_id'] ? h($rn[$p['reseller_id']]['name'] ?? '#' . $p['reseller_id']) : 'همه' ?></td>
  <td><?= money($p['price']) ?></td><td><?= fa_num($p['gb']) ?> گیگ · <?= fa_num($p['days']) ?> روز · <?= fa_num($p['devices']) ?> دستگاه</td>
  <td><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="plan"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <?php foreach (['reseller_id', 'title', 'price', 'gb', 'days', 'devices', 'sort'] as $k): ?><input type="hidden" name="<?= $k ?>" value="<?= h($p[$k]) ?>"><?php endforeach; ?>
      <?php if (!$p['active']): ?><input type="hidden" name="active" value="1"><?php endif; ?><button class="btn ghost sm"><?= $p['active'] ? 'خاموش' : 'روشن' ?></button></form>
    <form method="post" style="display:inline" data-confirm="حذف شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="plan_del"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn ghost sm danger">حذف</button></form></td></tr>
<?php endforeach; ?>
<?php if (!$pls): ?><tr><td colspan="5" class="muted">پلنی ثبت نشده.</td></tr><?php endif; ?>
</tbody></table></section>

<?php elseif ($tab === 'prices'): ?>
<section class="card"><div class="section-head"><h2>قیمت و تخفیف پیش‌فرض همه نمایندگان</h2><span class="muted small">هر نماینده می‌تواند مقدار اختصاصی خودش را داشته باشد</span></div>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="cfg">
    <label>تخفیف همکاری پیش‌فرض ٪<input name="r_discount" type="number" min="0" max="100" value="<?= (int)$c['r_discount'] ?>"></label>
    <label>قیمت هر گیگ (حالت دلخواه)<input name="r_price_gb" inputmode="numeric" value="<?= (int)$c['r_price_gb'] ?>" oninput="fmtMoney(this)"></label>
    <label>قیمت هر روز (حالت دلخواه)<input name="r_price_day" inputmode="numeric" value="<?= (int)$c['r_price_day'] ?>" oninput="fmtMoney(this)"></label>
    <label>قیمت هر گیگ حجم اضافه (۰ = همان قیمت گیگ)<input name="r_price_extra" inputmode="numeric" value="<?= (int)$c['r_price_extra'] ?>" oninput="fmtMoney(this)"></label>
    <label class="check full"><input type="checkbox" name="r_open" value="1" <?= $c['r_open'] ? 'checked' : '' ?>> دسترسی نمایندگان باز باشد</label>
    <div class="full"><button class="btn primary">ذخیره</button></div></form></section>

<?php else: $notes = q("SELECT * FROM app_rnotes ORDER BY id DESC LIMIT 50"); $rn = array_column($rs, null, 'id'); ?>
<section class="card"><div class="section-head"><h2>اعلان جدید</h2></div>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="note">
    <label>برای<select name="reseller_id"><option value="0">همه نمایندگان فعال</option><?php foreach ($rs as $r): ?><option value="<?= (int)$r['id'] ?>"><?= h($r['name'] ?: $r['username']) ?></option><?php endforeach; ?></select></label>
    <label>نوع<select name="kind"><?php foreach (APP_NOTE_KINDS as $k => [$l, $e]): ?><option value="<?= $k ?>"><?= $e ?> <?= $l ?></option><?php endforeach; ?></select></label>
    <label class="full">عنوان<input name="title" required maxlength="190"></label>
    <label class="full">متن<textarea name="body" rows="3"></textarea></label>
    <label class="check full"><input type="checkbox" name="tg" value="1" checked> در تلگرام هم بفرست (برای نمایندگانی که آیدی عددی دارند)</label>
    <div class="full"><button class="btn primary">ارسال</button></div></form></section>
<?php foreach ($notes as $n): $k = APP_NOTE_KINDS[$n['kind']] ?? APP_NOTE_KINDS['info']; ?>
<section class="card" style="margin-top:10px"><div class="app-row"><span><?= $k[1] ?></span><b><?= h($n['title']) ?></b><span class="app-tag"><?= $k[0] ?></span><span class="app-tag"><?= (int)$n['reseller_id'] ? h($rn[$n['reseller_id']]['name'] ?? '#' . $n['reseller_id']) : 'همه' ?></span>
  <span class="muted small" style="margin-inline-start:auto"><?= jd($n['created'], 'Y/m/d H:i') ?></span>
  <form method="post" data-confirm="حذف شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="note_del"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="btn ghost sm danger">حذف</button></form></div>
  <?php if ($n['body']): ?><p class="muted" style="margin:8px 0 0;white-space:pre-line"><?= h($n['body']) ?></p><?php endif; ?></section>
<?php endforeach; ?>
<?php endif; ?>
</main>
<?php app_foot();
