<?php
/** v52: «فاکتور همکاران» — partners buy on credit; on a schedule each one gets an invoice to pay. */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../settings/ov_invoice.php';
pp_schema();

handle_post(function ($a) {
    $cfg = pp_cfg();
    if ($a === 'cfg') {
        $new = [
            'on' => !empty($_POST['on']) ? 1 : 0, 'who' => ($_POST['who'] ?? '') === 'picked' ? 'picked' : 'agents',
            'cycle' => ($_POST['cycle'] ?? '') === 'days' ? 'days' : 'week', 'wday' => max(0, min(6, post_int('wday', 5))), 'every' => max(1, min(90, post_int('every', 7))),
            'hour' => max(0, min(23, post_int('hour', 12))), 'due' => max(1, min(720, post_int('due', 24))), 'limit' => max(0, post_int('limit', 0)),
            'remind' => max(0, min(240, post_int('remind', 6))), 'over' => ($_POST['over'] ?? '') === 'off' ? 'off' : 'block', 'only' => !empty($_POST['only']) ? 1 : 0,
            'min' => max(0, post_int('min', 1000)),
        ];
        $sched = $new['cycle'] !== $cfg['cycle'] || $new['wday'] !== (int)$cfg['wday'] || $new['every'] !== (int)$cfg['every'] || $new['hour'] !== (int)$cfg['hour'] || ($new['on'] && !$cfg['on']);
        pp_cfg_put($new);
        if ($new['on'] && !$cfg['on'] && !(int)pp_setting('INVOICE_SINCE', '0')) pp_setting_put('INVOICE_SINCE', (string)time());
        if ($sched) { if ($new['cycle'] === 'days' && $new['on'] && !$cfg['on']) pp_setting_put('INVOICE_LAST', (string)time()); pp_setting_put('INVOICE_NEXT', (string)pp_next(pp_cfg())); }
        flash('ok', $new['on'] ? 'ذخیره شد. فاکتور بعدی: ' . fa_num(pp_date(pp_next(pp_cfg()))) : 'ذخیره شد؛ خرید اعتباری خاموش است.');
    } elseif ($a === 'add') {
        $uid = preg_replace('/\D/', '', en_num(post_str('uid', 20)));
        if (!pp_user($uid)) throw new RuntimeException('کاربری با این آیدی ربات را استارت نکرده است.');
        $m = pp_meta($uid); $m['pp'] = 1; if (post_str('limit') !== '') $m['ppLimit'] = max(0, post_int('limit')); pp_meta_put($uid, $m);
        if (!empty($_POST['notify'])) bot_api('sendMessage', ['chat_id' => $uid, 'text' => "🤝 خرید اعتباری برای شما فعال شد.\nاز این پس موقع خرید، «🧾 دریافت اعتباری» را بزنید و هر دوره یک فاکتور برایتان می‌آید."]);
        flash('ok', 'خرید اعتباری برای ' . $uid . ' فعال شد.');
    } elseif ($a === 'user') {
        $uid = post_str('id', 32); $m = pp_meta($uid);
        $st = post_str('st', 5); if ($st === 'on') $m['pp'] = 1; elseif ($st === 'off') $m['pp'] = -1; else unset($m['pp']);
        if (post_str('limit') === '') unset($m['ppLimit']); else $m['ppLimit'] = max(0, post_int('limit'));
        pp_meta_put($uid, $m); flash('ok', 'ذخیره شد.');
    } elseif ($a === 'issue') {
        $u = pp_user(post_str('id', 32)); if (!$u) throw new RuntimeException('کاربر پیدا نشد.');
        $inv = pp_issue_user($u, array_merge($cfg, ['min' => 1]));
        flash($inv ? 'ok' : 'warn', $inv ? 'فاکتور شماره ' . fa_num($inv['id']) . ' (' . money($inv['amount']) . ' تومان) فرستاده شد.' : 'این همکار بدهی ندارد.');
    } elseif ($a === 'issue_all') {
        $n = 0; $s = 0; foreach (pp_partners($cfg) as $u) if ($inv = pp_issue_user($u, $cfg)) { $n++; $s += $inv['amount']; }
        flash($n ? 'ok' : 'warn', $n ? fa_num($n) . ' فاکتور به جمع ' . money($s) . ' تومان فرستاده شد.' : 'هیچ همکاری بدهی ندارد.');
    } elseif ($a === 'cash') {      // paid outside the bot (cash, own card): the wallet is credited and the invoice closes
        $inv = q1("SELECT * FROM ov_invoices WHERE id=? AND state='open'", 'i', post_int('id')); if (!$inv) throw new RuntimeException('فاکتور باز پیدا نشد.');
        $left = pp_left($inv); if ($left <= 0) { pp_mark_paid($inv); flash('ok', 'فاکتور تسویه شده بود.'); return; }
        q("UPDATE users SET wallet = wallet + ? WHERE userid=?", 'is', $left, $inv['userid']);
        if (strpos((string)$inv['flags'], 'off') === false) pp_mark_paid($inv);   // with configs to switch back on, the bot's cron closes it within a minute
        flash('ok', 'پرداخت ' . money($left) . ' تومان ثبت شد و فاکتور تسویه ' . (strpos((string)$inv['flags'], 'off') === false ? 'شد.' : 'و کانفیگ‌ها تا یک دقیقه دیگر وصل می‌شوند.'));
    } elseif ($a === 'remind') {
        $inv = q1("SELECT * FROM ov_invoices WHERE id=? AND state='open'", 'i', post_int('id')); if (!$inv) throw new RuntimeException('فاکتور باز پیدا نشد.');
        pp_send($inv['userid'], "⏰ یادآوری پرداخت فاکتور\n\n" . pp_invoice_text($inv), pp_pay_kb($inv)); flash('ok', 'یادآوری فرستاده شد.');
    }
});

$ivErr = '';
try {
$cfg = pp_cfg();
$partners = pp_partners($cfg);
$agentsAll = $cfg['who'] === 'picked' ? q("SELECT userid FROM users WHERE is_agent=1") : [];
// no JOIN with users: on some MySQL servers the two tables have different collations
$withUser = function (array $rows) { foreach ($rows as &$r) { $u = pp_user($r['userid']); $r['name'] = $u['name'] ?? ''; $r['wallet'] = (int)($u['wallet'] ?? 0); } unset($r); return $rows; };
$open = $withUser(q("SELECT * FROM ov_invoices WHERE state='open' ORDER BY due_at"));
$hist = $withUser(q("SELECT * FROM ov_invoices WHERE state='paid' ORDER BY paid_at DESC LIMIT 15"));
$debtAll = 0; foreach ($partners as $p) $debtAll += max(0, -(int)$p['wallet']);
$openLeft = 0; $late = 0; foreach ($open as &$o) { $o['left'] = pp_left($o, (int)$o['wallet']); $openLeft += $o['left']; if ($o['due_at'] < time() && $o['left'] > 0) $late++; } unset($o);
$paid30 = (int)qv("SELECT COALESCE(SUM(amount),0) FROM ov_invoices WHERE state='paid' AND paid_at > ?", 'i', time() - 30 * 86400);
$next = pp_next($cfg);
} catch (Throwable $e) {
    error_log('invoices page: ' . $e->getMessage());
    $ivErr = $e->getMessage(); $cfg = $cfg ?? pp_cfg(); $partners = $partners ?? []; $open = $open ?? []; $hist = $hist ?? [];
    $debtAll = $debtAll ?? 0; $openLeft = $openLeft ?? 0; $late = $late ?? 0; $paid30 = $paid30 ?? 0; $next = pp_next($cfg);
}
page_head('فاکتور همکاران');
?>
<style>
.iv-flow{display:flex;gap:0;margin:14px 0 4px;overflow-x:auto}
.iv-flow div{flex:1;min-width:110px;padding:12px 10px;border:1px solid var(--line);border-inline-start:none;text-align:center;font-size:12px;color:var(--muted)}
.iv-flow div:first-child{border-inline-start:1px solid var(--line);border-radius:0 14px 14px 0}.iv-flow div:last-child{border-radius:14px 0 0 14px}
.iv-flow b{display:block;font-size:14px;color:var(--text);margin-bottom:3px}
.iv-flow .now{background:rgba(var(--acc,124,92,255),.08)}
.iv-cyc{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.iv-days{display:flex;flex-wrap:wrap;gap:6px}.iv-days label{cursor:pointer}.iv-days input{display:none}
.iv-days span{display:inline-block;padding:7px 12px;border-radius:99px;border:1px solid var(--line);font-size:13px}
.iv-days input:checked+span{background:var(--accent,#7c5cff);border-color:transparent;color:#fff;font-weight:700}
.iv-left{font-weight:800}.iv-late{color:var(--bad)}
.iv-u-form{display:flex;gap:6px;align-items:center;flex-wrap:wrap}.iv-u-form select,.iv-u-form input{width:auto;min-width:0;padding:6px 8px}
.iv-u-form input{width:110px}
@media(max-width:760px){.iv-cyc{grid-template-columns:1fr}}
</style>
<main class="wrap">
<?php if ($ivErr): ?><div class="card" style="border-color:var(--bad);color:var(--bad)">⚠️ بخشی از این صفحه بارگذاری نشد: <span dir="ltr"><?= h($ivErr) ?></span></div><?php endif; ?>
<section class="stats">
  <?= stat_card('همکاران اعتباری', fa_num(count($partners)), 'users') ?>
  <?= stat_card('بدهی فعلی همه', money($debtAll) . ' <small class="muted">تومان</small>', 'wallet', 'warn') ?>
  <?= stat_card('مانده فاکتورهای باز', money($openLeft) . ($late ? ' <small style="color:var(--bad)">· ' . fa_num($late) . ' سررسید گذشته</small>' : ''), 'card') ?>
  <?= stat_card('تسویه‌شده ۳۰ روز', money($paid30) . ' <small class="muted">تومان</small>', 'check', 'ok') ?>
</section>

<form class="card mt" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cfg">
  <?= card_h('خرید اعتباری و فاکتور', 'همکار هر چقدر خواست بدون پرداخت و رسید کانفیگ می‌گیرد؛ سر موعد یک فاکتور از همه خریدهای دوره برایش می‌رود.') ?>
  <div class="iv-flow">
    <div><b>🛒 خرید</b>«دریافت اعتباری» بدون رسید</div>
    <div class="now"><b>🧾 صدور فاکتور</b><?= $cfg['on'] ? h(fa_num(pp_date($next))) : 'خاموش' ?></div>
    <div><b>⏰ یادآوری</b><?= (int)$cfg['remind'] ? fa_num($cfg['remind']) . ' ساعت قبل از مهلت' : 'ندارد' ?></div>
    <div><b>⏳ مهلت پرداخت</b><?= fa_num($cfg['due']) ?> ساعت</div>
    <div><b>⛔️ بعد از مهلت</b><?= $cfg['over'] === 'off' ? 'بسته شدن خرید + قطع کانفیگ‌ها' : 'بسته شدن خرید اعتباری' ?></div>
  </div>
  <div class="tgl-list mt">
    <label class="tgl-row"><span><b>خرید اعتباری با فاکتور</b><small>روشن باشد، همکاران دکمه «🧾 دریافت اعتباری» را موقع خرید می‌بینند</small></span><span class="switch"><input type="checkbox" name="on" value="1" <?= $cfg['on'] ? 'checked' : '' ?>><i></i></span></label>
    <label class="tgl-row val"><span><b>چه کسانی</b><small>«انتخابی» یعنی فقط کسانی که پایین همین صفحه اضافه می‌کنید</small></span>
      <select name="who"><option value="agents" <?= $cfg['who'] === 'agents' ? 'selected' : '' ?>>همه نماینده‌ها</option><option value="picked" <?= $cfg['who'] === 'picked' ? 'selected' : '' ?>>فقط همکاران انتخابی</option></select></label>
    <label class="tgl-row"><span><b>فقط دکمه اعتباری</b><small>بقیه روش‌های پرداخت (کارت به کارت، درگاه…) برای همکاران نشان داده نشود</small></span><span class="switch"><input type="checkbox" name="only" value="1" <?= $cfg['only'] ? 'checked' : '' ?>><i></i></span></label>
  </div>
  <h3 class="mt" style="font-size:15px">زمان تسویه</h3>
  <div class="iv-cyc">
    <div><label class="check"><input type="radio" name="cycle" value="week" <?= $cfg['cycle'] === 'week' ? 'checked' : '' ?> onchange="ivCyc()"> هر هفته یک روز مشخص</label>
      <div class="iv-days mt" id="ivWeek"><?php foreach (PP_WDAYS as $d => $l): ?><label><input type="radio" name="wday" value="<?= $d ?>" <?= (int)$cfg['wday'] === $d ? 'checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></div></div>
    <div><label class="check"><input type="radio" name="cycle" value="days" <?= $cfg['cycle'] === 'days' ? 'checked' : '' ?> onchange="ivCyc()"> هر چند روز یک بار</label>
      <div class="form-grid mt" id="ivDays"><label>هر چند روز<input name="every" type="number" min="1" max="90" value="<?= (int)$cfg['every'] ?>" inputmode="numeric"></label></div></div>
  </div>
  <div class="form-grid mt">
    <label>ساعت صدور فاکتور<select name="hour"><?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>" <?= (int)$cfg['hour'] === $h ? 'selected' : '' ?>><?= fa_num(sprintf('%02d:00', $h)) ?></option><?php endfor; ?></select></label>
    <label>مهلت پرداخت (ساعت)<input name="due" type="number" min="1" max="720" value="<?= (int)$cfg['due'] ?>" inputmode="numeric"></label>
    <label>یادآوری (ساعت قبل از مهلت)<input name="remind" type="number" min="0" max="240" value="<?= (int)$cfg['remind'] ?>" inputmode="numeric"><small class="muted">۰ = بدون یادآوری</small></label>
    <label>سقف بدهی هر همکار (تومان)<input name="limit" inputmode="numeric" dir="ltr" value="<?= (int)$cfg['limit'] ?>"><small class="muted">۰ = بدون سقف · برای هر نفر جدا هم پایین قابل تغییر است</small></label>
    <label>کمترین مبلغ فاکتور (تومان)<input name="min" inputmode="numeric" dir="ltr" value="<?= (int)$cfg['min'] ?>"><small class="muted">بدهی کمتر از این به دوره بعد می‌رود</small></label>
    <label>اگر تا مهلت پرداخت نکرد<select name="over"><option value="block" <?= $cfg['over'] === 'block' ? 'selected' : '' ?>>فقط خرید اعتباری بسته شود</option><option value="off" <?= $cfg['over'] === 'off' ? 'selected' : '' ?>>خرید بسته و کانفیگ‌هایش قطع شود (بعد از پرداخت وصل می‌شود)</option></select></label>
  </div>
  <div class="btn-row mt"><button class="btn primary"><?= svg(ICONS['check'], 16) ?> ذخیره</button>
    <?php if ($cfg['on'] && $partners): ?><button class="btn ghost" name="action" value="issue_all" formnovalidate data-confirm="همین الان برای همه همکارانی که بدهی دارند فاکتور فرستاده شود؟">🧾 صدور فاکتور برای همه همین الان</button><?php endif; ?></div>
</form>

<?php if ($open): ?>
<section class="card table-card mt"><?= card_h('فاکتورهای باز', fa_num(count($open)) . ' فاکتور') ?>
<table class="table"><thead><tr><th>شماره</th><th>همکار</th><th>مبلغ</th><th>مانده</th><th>مهلت</th><th></th></tr></thead><tbody>
<?php foreach ($open as $o): $lateRow = $o['due_at'] < time() && $o['left'] > 0; ?>
  <tr><td class="mono"><?= fa_num($o['id']) ?></td><td><a href="user.php?id=<?= h($o['userid']) ?>"><b><?= h($o['name'] ?: '—') ?></b><div class="muted small mono"><?= h($o['userid']) ?></div></a></td>
    <td><?= money($o['amount']) ?></td><td class="iv-left <?= $lateRow ? 'iv-late' : '' ?>"><?= money($o['left']) ?></td>
    <td class="small <?= $lateRow ? 'iv-late' : 'muted' ?>"><?= h(fa_num(pp_date($o['due_at']))) ?><?= $lateRow ? '<div>سررسید گذشته</div>' : '' ?></td>
    <td><div class="iacts"><?= icon_btn('remind', $o['id'], 'send', 'فرستادن یادآوری') ?><?= icon_btn('cash', $o['id'], 'check', 'ثبت پرداخت دستی (نقدی یا کارت خودتان)', '', 'مانده ' . number_format($o['left']) . ' تومان به‌عنوان پرداخت‌شده ثبت شود؟') ?></div></td></tr>
<?php endforeach; ?>
</tbody></table></section>
<?php endif; ?>

<section class="card table-card mt"><?= card_h('همکاران', $cfg['who'] === 'agents' ? 'همه نماینده‌ها به‌علاوه کسانی که جدا اضافه شده‌اند' : 'فقط کسانی که اضافه کرده‌اید') ?>
<form method="post" class="iv-u-form" style="padding:0 16px 14px"><?= csrf_field() ?><input type="hidden" name="action" value="add">
  <input name="uid" required inputmode="numeric" dir="ltr" placeholder="آیدی عددی کاربر" style="width:170px"><input name="limit" inputmode="numeric" dir="ltr" placeholder="سقف (اختیاری)">
  <label class="check"><input type="checkbox" name="notify" value="1" checked> اطلاع به کاربر</label><button class="btn primary sm"><?= svg(ICONS['plus'], 15) ?> افزودن همکار</button></form>
<?php if ($partners): ?>
<table class="table"><thead><tr><th>همکار</th><th>بدهی فعلی</th><th>سقف</th><th>وضعیت</th><th>تنظیم</th><th></th></tr></thead><tbody>
<?php foreach ($partners as $p): $m = pp_meta($p['userid']); $debt = max(0, -(int)$p['wallet']); $lim = pp_limit($p['userid'], $cfg); $oi = pp_open($p['userid']); ?>
  <tr><td><a href="user.php?id=<?= h($p['userid']) ?>"><b><?= h($p['name'] ?: '—') ?></b><div class="muted small mono"><?= h($p['userid']) ?><?= (int)$p['is_agent'] === 1 ? ' · نماینده' : '' ?></div></a></td>
    <td><b><?= money($debt) ?></b><?php if ($lim > 0): ?><div class="muted small"><?= fa_num(min(100, round($debt / max(1, $lim) * 100))) ?>٪ سقف</div><?php endif; ?></td>
    <td class="small"><?= $lim > 0 ? money($lim) : 'بدون سقف' ?><?= isset($m['ppLimit']) ? ' <span class="muted">(اختصاصی)</span>' : '' ?></td>
    <td><?= $oi ? ($oi['due_at'] < time() ? '<span class="pill-badge off">سررسید گذشته</span>' : '<span class="pill-badge warn">فاکتور باز</span>') : '<span class="pill-badge on">آزاد</span>' ?></td>
    <td><form method="post" class="iv-u-form"><?= csrf_field() ?><input type="hidden" name="action" value="user"><input type="hidden" name="id" value="<?= h($p['userid']) ?>">
      <select name="st"><option value="">طبق تنظیمات</option><option value="on" <?= (int)($m['pp'] ?? 0) === 1 ? 'selected' : '' ?>>همیشه فعال</option><option value="off">غیرفعال</option></select>
      <input name="limit" inputmode="numeric" dir="ltr" placeholder="سقف اختصاصی" value="<?= h($m['ppLimit'] ?? '') ?>"><button class="ibtn" title="ذخیره"><?= svg(ICONS['check'], 15) ?></button></form></td>
    <td><?= $debt > 0 ? icon_btn('issue', $p['userid'], 'send', 'صدور فاکتور همین الان', '', 'برای این همکار همین الان فاکتور ' . number_format($debt) . ' تومانی فرستاده شود؟') : '' ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php else: ?><p class="muted" style="padding:0 16px 16px"><?= $cfg['on'] ? 'هنوز همکاری نیست؛ نماینده تأیید کنید یا با آیدی اضافه کنید.' : 'خرید اعتباری خاموش است.' ?></p><?php endif; ?>
</section>

<?php if ($hist): ?>
<section class="card table-card mt"><?= card_h('فاکتورهای تسویه‌شده') ?>
<table class="table"><thead><tr><th>شماره</th><th>همکار</th><th>مبلغ</th><th>خرید</th><th>تسویه</th></tr></thead><tbody>
<?php foreach ($hist as $o): ?><tr><td class="mono"><?= fa_num($o['id']) ?></td><td><?= h($o['name'] ?: $o['userid']) ?></td><td><?= money($o['amount']) ?></td><td><?= fa_num(count(json_decode((string)$o['items'], true) ?: [])) ?></td><td class="muted small"><?= h(fa_num(pp_date($o['paid_at']))) ?></td></tr><?php endforeach; ?>
</tbody></table></section>
<?php endif; ?>
</main>
<script>function ivCyc(){var w=document.querySelector('[name=cycle][value=week]').checked;document.getElementById('ivWeek').style.opacity=w?1:.4;document.getElementById('ivDays').style.opacity=w?.4:1;}ivCyc();</script>
<?php page_foot();
