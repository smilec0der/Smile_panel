<?php
/** v57: extra servers for the app (for every logged-in user, and free ones for guests) and the guest rules. */
require __DIR__ . '/includ/app_ui.php';

handle_post(function ($a) {
    $id = post_int('id');
    if ($a === 'srv') {
        $name = post_str('name', 120); $link = trim((string)($_POST['link'] ?? ''));
        if ($name === '' || $link === '') throw new RuntimeException('نام و لینک کانفیگ را بنویسید.');
        $lines = array_filter(array_map('trim', preg_split('/\r?\n/', $link)));
        foreach ($lines as $l) if (!preg_match('#^(vless|vmess|trojan|ss|socks|hysteria2|hy2|tuic|wireguard|wg)://#i', $l) && !str_starts_with($l, '{')) throw new RuntimeException('هر خط باید یک لینک کانفیگ (vless://، vmess://، trojan://، ss://، …) یا JSON باشد.');
        $kind = ($_POST['kind'] ?? '') === 'free' ? 'free' : 'paid';
        $mult = max(0.1, min(10, post_num('mult', 1)));
        $cc = strtoupper(preg_replace('/[^A-Za-z]/', '', post_str('country', 2)));
        $tag = isset(APP_TAGS[$_POST['tag'] ?? '']) ? (string)$_POST['tag'] : '';
        if ($id) q("UPDATE app_servers SET kind=?, name=?, country=?, link=?, mult=?, active=?, sort=?, tag=? WHERE id=?", 'ssssdiisi', $kind, $name, $cc, implode("\n", $lines), $mult, !empty($_POST['active']) ? 1 : 0, post_int('sort'), $tag, $id);
        else q("INSERT INTO app_servers (kind, name, country, link, mult, active, sort, tag) VALUES (?,?,?,?,?,1,?,?)", 'ssssdis', $kind, $name, $cc, implode("\n", $lines), $mult, post_int('sort'), $tag);
        flash('ok', 'سرور ذخیره شد.');
    } elseif ($a === 'srv_del') { q("DELETE FROM app_servers WHERE id=?", 'i', $id); flash('ok', 'حذف شد.'); }
    elseif ($a === 'srv_tag') { $tag = isset(APP_TAGS[$_POST['tag'] ?? '']) ? (string)$_POST['tag'] : ''; q("UPDATE app_servers SET tag=? WHERE id=?", 'si', $tag, $id); flash('ok', 'برچسب ذخیره شد؛ در برنامه کنار سرور دیده می‌شود.'); }
    elseif ($a === 'srv_tgl') { q("UPDATE app_servers SET active=1-active, fails=0 WHERE id=?", 'i', $id); flash('ok', 'ذخیره شد.'); }
    elseif ($a === 'guest') {
        app_cfg_put(['guest_on' => !empty($_POST['guest_on']) ? 1 : 0, 'guest_minutes' => max(1, min(1440, post_int('guest_minutes', 30))), 'guest_per_day' => max(1, min(50, post_int('guest_per_day', 1))),
            'guest_ip_day' => max(0, post_int('guest_ip_day', 3)), 'guest_net_day' => max(0, post_int('guest_net_day', 10)), 'guest_emu' => !empty($_POST['guest_emu']) ? 1 : 0,
            'auto_switch' => !empty($_POST['auto_switch']) ? 1 : 0, 'happ_on' => !empty($_POST['happ_on']) ? 1 : 0, 'hwid_limit' => !empty($_POST['hwid_limit']) ? 1 : 0, 'report_off' => max(0, min(100, post_int('report_off', 3)))]);
        flash('ok', 'ذخیره شد.');
    }
});
$c = app_cfg();
$rows = q("SELECT * FROM app_servers ORDER BY kind, sort, id");
$errs = q("SELECT server, COUNT(DISTINCT device) n, MAX(created) t FROM app_reports WHERE kind='error' AND created>? GROUP BY server ORDER BY n DESC LIMIT 10", 'i', time() - 86400);
app_head('سرورها و مهمان');
?>
<main class="wrap">
<section class="card">
  <div class="section-head"><h2>سرورهای اختصاصی برنامه</h2><span class="muted small">جدا از سرویس هر کاربر: «همه کاربران» به همه حساب‌ها، «رایگان» فقط به مهمان‌ها نشان داده می‌شود</span></div>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="srv">
    <label>نام<input name="name" required placeholder="آلمان - گیم"></label>
    <label>کد کشور (۲ حرف)<input name="country" maxlength="2" dir="ltr" placeholder="DE"></label>
    <label>برای<select name="kind"><option value="paid">همه کاربران دارای اشتراک</option><option value="free">مهمان (رایگان)</option></select></label>
    <label>ضریب مصرف<input name="mult" value="1" inputmode="decimal" title="فقط برای نمایش ×۲، ×۳ کنار سرور"></label>
    <label>برچسب در برنامه<select name="tag"><?php foreach (APP_TAGS as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></label>
    <label class="full">لینک کانفیگ (هر خط یک لینک؛ vless / vmess / trojan / ss / hysteria2 / wireguard یا JSON)<textarea name="link" rows="3" dir="ltr" required></textarea></label>
    <div class="full"><button class="btn primary">افزودن</button></div></form>
</section>
<section class="card table-card" style="margin-top:12px"><table class="table"><thead><tr><th>سرور</th><th>برای</th><th>برچسب</th><th>لینک</th><th>ضریب</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $n = count(array_filter(preg_split('/\r?\n/', (string)$r['link']))); ?><tr>
  <td><b><?= $r['country'] ? h($r['country']) . ' · ' : '' ?><?= h($r['name']) ?></b><?= $r['active'] ? '' : ' <span class="app-tag bad">' . ($r['fails'] ? 'خاموش خودکار — ' . fa_num($r['fails']) . ' گزارش خطا' : 'خاموش') . '</span>' ?></td>
  <td><?= $r['kind'] === 'free' ? '<span class="app-tag warn">مهمان</span>' : '<span class="app-tag main">همه</span>' ?></td>
  <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="srv_tag"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select name="tag" onchange="this.form.submit()" aria-label="برچسب" style="min-width:130px"><?php foreach (APP_TAGS as $k => $l): ?><option value="<?= $k ?>" <?= ($r['tag'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></form></td>
  <td class="muted small"><?= fa_num($n) ?> کانفیگ</td><td>×<?= fa_num(rtrim(rtrim($r['mult'], '0'), '.')) ?></td>
  <td><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="srv_tgl"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm"><?= $r['active'] ? 'خاموش' : 'روشن' ?></button></form>
    <form method="post" style="display:inline" data-confirm="حذف شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="srv_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm danger">حذف</button></form></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6" class="muted">سرور جداگانه‌ای ثبت نشده؛ کاربرها سرورهای سرویس خودشان را می‌بینند.</td></tr><?php endif; ?>
</tbody></table></section>

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-top:16px">
<section class="card">
  <div class="section-head"><h2>ورود مهمان و ضدسوءاستفاده</h2></div>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="guest">
    <label class="check full"><input type="checkbox" name="guest_on" value="1" <?= $c['guest_on'] ? 'checked' : '' ?>> ورود مهمان روشن باشد (با سرورهای «مهمان»)</label>
    <label>مدت هر نوبت (دقیقه)<input type="number" name="guest_minutes" min="1" value="<?= (int)$c['guest_minutes'] ?>"></label>
    <label>نوبت روزانه هر دستگاه<input type="number" name="guest_per_day" min="1" value="<?= (int)$c['guest_per_day'] ?>"></label>
    <label>سقف روزانه هر IP<input type="number" name="guest_ip_day" min="0" value="<?= (int)$c['guest_ip_day'] ?>"></label>
    <label>سقف روزانه هر شبکه /24<input type="number" name="guest_net_day" min="0" value="<?= (int)$c['guest_net_day'] ?>"></label>
    <label class="check full"><input type="checkbox" name="guest_emu" value="1" <?= $c['guest_emu'] ? 'checked' : '' ?>> شبیه‌سازها (Emulator) مهمان نشوند</label>
    <p class="muted small full" style="margin:0">شناسه دستگاه بعد از حذف و نصب دوباره برنامه هم ثابت می‌ماند، پس نصب مجدد سهم جدید نمی‌دهد.</p>
    <div class="full" style="border-top:1px solid var(--line);padding-top:12px"><b>آیفون و برنامه‌های دیگر</b></div>
    <label class="check full"><input type="checkbox" name="happ_on" value="1" <?= $c['happ_on'] ? 'checked' : '' ?>> دکمه «🍏 آیفون (Happ)» در جزئیات سرویس ربات: لینک رمزنگاری‌شده که فقط در Happ کار می‌کند</label>
    <label class="check full"><input type="checkbox" name="hwid_limit" value="1" <?= $c['hwid_limit'] ? 'checked' : '' ?>> تک‌کاربره واقعی برای Happ و برنامه‌های دارای HWID: لینک ساب فقط روی همان تعداد دستگاه مجاز کار کند</label>
    <div class="full" style="border-top:1px solid var(--line);padding-top:12px"><b>سلامت سرورها</b></div>
    <label class="check full"><input type="checkbox" name="auto_switch" value="1" <?= $c['auto_switch'] ? 'checked' : '' ?>> جابه‌جایی خودکار به سرور سالم وقتی سرور فعلی قطع شد (پیش‌فرض برنامه)</label>
    <label class="full">خاموش شدن خودکار سرور اختصاصی وقتی این تعداد دستگاه مختلف در ۳۰ دقیقه خطا گزارش دادند (۰ = هرگز)<input type="number" name="report_off" min="0" value="<?= (int)$c['report_off'] ?>"></label>
    <div class="full"><button class="btn primary sm">ذخیره</button></div></form>
</section>
<section class="card">
  <div class="section-head"><h2>گزارش خطای سرورها (۲۴ ساعت)</h2></div>
  <?php foreach ($errs as $e): ?><div class="app-dev"><span class="dot"></span><div style="flex:1"><b dir="ltr"><?= h($e['server']) ?></b><div class="muted small">آخرین گزارش <?= app_ago($e['t']) ?></div></div><span class="app-tag bad"><?= fa_num($e['n']) ?> دستگاه</span></div><?php endforeach; ?>
  <?php if (!$errs): ?><p class="muted">گزارش خطایی نیامده. 👌</p><?php endif; ?>
</section>
</div>
</main>
<?php app_foot();
