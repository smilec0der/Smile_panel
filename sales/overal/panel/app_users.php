<?php
/** v57: app accounts (one per bought config) and their devices. */
require __DIR__ . '/includ/app_ui.php';

handle_post(function ($a) {
    $id = post_int('id');
    if ($a === 'make') {          // account for one config: order id, config name or Telegram id
        $k = post_str('key', 80); $n = 0;
        $orders = ctype_digit(en_num($k)) ? q("SELECT id FROM orders_list WHERE id=? OR userid=?", 'is', (int)en_num($k), en_num($k)) : q("SELECT id FROM orders_list WHERE remark=?", 's', $k);
        foreach ($orders as $o) if (!app_account_for_order($o['id'], false) && app_account_for_order($o['id'])) $n++;
        if (!$orders) throw new RuntimeException('سرویسی با این مشخصات پیدا نشد.');
        flash('ok', $n ? fa_num($n) . ' حساب ساخته شد.' : 'این سرویس‌ها قبلاً حساب برنامه داشتند.');
    } elseif ($a === 'bulk') {    // every active config
        $n = 0; foreach (q("SELECT id FROM orders_list WHERE status=1 AND expire_date>?", 'i', time()) as $o) if (!app_account_for_order($o['id'], false) && app_account_for_order($o['id'])) $n++;
        flash('ok', fa_num($n) . ' حساب جدید ساخته شد.');
    } elseif ($a === 'pass') {
        q("UPDATE app_accounts SET pass=? WHERE id=?", 'si', app_rand(8), $id); q("DELETE FROM app_devices WHERE account_id=? AND status<>'banned'", 'i', $id);
        flash('ok', 'رمز جدید ساخته شد و همه دستگاه‌های این حساب خارج شدند.');
    } elseif ($a === 'edit') {
        q("UPDATE app_accounts SET max_dev=?, note=?, status=? WHERE id=?", 'isii', max(0, min(50, post_int('max_dev'))), post_str('note', 190), !empty($_POST['status']) ? 1 : 0, $id);
        flash('ok', 'ذخیره شد.');
    } elseif ($a === 'del') {
        q("DELETE FROM app_devices WHERE account_id=?", 'i', $id); q("DELETE FROM app_accounts WHERE id=?", 'i', $id); flash('ok', 'حساب برنامه حذف شد.');
    } elseif ($a === 'dev_ban') {  // kicked by support: may not log in again on this account
        q("UPDATE app_devices SET status='banned', token=CONCAT('x', SUBSTRING(MD5(RAND()),1,30), id) WHERE id=?", 'i', $id); flash('ok', 'دستگاه خارج شد و دیگر نمی‌تواند با این حساب وارد شود.');
    } elseif ($a === 'dev_out') {
        q("DELETE FROM app_devices WHERE id=?", 'i', $id); flash('ok', 'دستگاه خارج شد.');
    } elseif ($a === 'dev_ok') {
        q("UPDATE app_devices SET status='ok' WHERE id=?", 'i', $id); flash('ok', 'دستگاه تأیید شد.');
    } elseif ($a === 'dev_main') {
        $d = q1("SELECT account_id FROM app_devices WHERE id=?", 'i', $id);
        if ($d) { q("UPDATE app_devices SET is_main=0 WHERE account_id=?", 'i', (int)$d['account_id']); q("UPDATE app_devices SET is_main=1 WHERE id=?", 'i', $id); }
        flash('ok', 'دستگاه اصلی عوض شد.');
    } elseif ($a === 'bulk_ext') {   // v60: extra GB / days for many users at once
        $gb = max(0, post_int('gb')); $days = max(0, post_int('days'));
        if (!$gb && !$days) throw new RuntimeException('حجم یا روز را وارد کنید.');
        $scope = $_POST['scope'] ?? 'active'; $w = 'o.expire_date>?'; $t = 'i'; $args = [time()];
        if ($scope === 'all') { $w = '1'; $t = ''; $args = []; }
        if ($scope === 'seen') { $w .= ' AND EXISTS (SELECT 1 FROM app_devices d WHERE d.account_id=a.id AND d.last_seen>?)'; $t .= 'i'; $args[] = time() - 7 * 86400; }
        if ($scope === 'reseller') { $w .= ' AND a.reseller_id=?'; $t .= 'i'; $args[] = post_int('rid'); }
        if ($scope === 'direct') $w .= ' AND a.reseller_id=0';
        $ids = array_map(fn($x) => [(int)$x['id'], (int)$x['order_id']], q("SELECT a.id, a.order_id FROM app_accounts a JOIN orders_list o ON o.id=a.order_id WHERE $w ORDER BY a.id LIMIT 2000", $t, ...$args));
        if (!$ids) throw new RuntimeException('کاربری با این شرط پیدا نشد.');
        app_job_kick(['type' => 'bulk_ext', 'gb' => $gb, 'days' => $days, 'ids' => $ids]);
        flash('ok', 'افزودن برای ' . fa_num(count($ids)) . ' کاربر در پس‌زمینه شروع شد؛ نتیجه در تلگرام و همین صفحه می‌آید.');
    } elseif ($a === 'devcfg') {
        app_cfg_put(['dev_default' => max(1, min(50, post_int('dev_default', 2))), 'dev_approve' => !empty($_POST['dev_approve']) ? 1 : 0, 'dev_protect' => !empty($_POST['dev_protect']) ? 1 : 0]);
        flash('ok', 'ذخیره شد.');
    }
}, http_build_query(array_intersect_key($_GET, ['q' => 1, 'f' => 1, 'p' => 1, 'r' => 1])));

$c = app_cfg();
$qs = trim((string)($_GET['q'] ?? '')); $f = $_GET['f'] ?? ''; $page = max(1, (int)($_GET['p'] ?? 1)); $per = 30;
$where = '1'; $types = ''; $args = [];
if ($qs !== '') { $where .= " AND (a.username LIKE ? OR a.userid=? OR o.remark LIKE ? OR a.note LIKE ?)"; $types .= 'ssss'; $like = '%' . $qs . '%'; array_push($args, $like, en_num($qs), $like, $like); }
if ($f === 'online') { $where .= " AND EXISTS (SELECT 1 FROM app_devices d WHERE d.account_id=a.id AND d.last_seen>?)"; $types .= 'i'; $args[] = time() - 180; }
if ($f === 'pending') { $where .= " AND EXISTS (SELECT 1 FROM app_devices d WHERE d.account_id=a.id AND d.status='pending')"; }
if ($f === 'never') { $where .= " AND a.last_login=0"; }
if ($f === 'expired') { $where .= " AND (o.id IS NULL OR o.expire_date<?)"; $types .= 'i'; $args[] = time(); }
if ($f === 'off') { $where .= " AND a.status=0"; }
$rf = (int)($_GET['r'] ?? 0); if ($rf) { $where .= " AND a.reseller_id=?"; $types .= 'i'; $args[] = $rf; }
$total = (int)(q1("SELECT COUNT(*) n FROM app_accounts a LEFT JOIN orders_list o ON o.id=a.order_id WHERE $where", $types, ...$args)['n'] ?? 0);
$rows = q("SELECT a.*, o.remark, o.expire_date, o.status ost FROM app_accounts a LEFT JOIN orders_list o ON o.id=a.order_id WHERE $where ORDER BY a.last_login DESC, a.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $types, ...$args);
$devs = [];
if ($rows) { $ids = implode(',', array_map(fn($r) => (int)$r['id'], $rows)); foreach (q("SELECT * FROM app_devices WHERE account_id IN ($ids) ORDER BY is_main DESC, id") as $d) $devs[(int)$d['account_id']][] = $d; }
$cnt = fn($sql, ...$x) => (int)(q1($sql, ...$x)['n'] ?? 0);
$tabs = ['' => ['همه', $cnt("SELECT COUNT(*) n FROM app_accounts")], 'online' => ['آنلاین', $cnt("SELECT COUNT(DISTINCT account_id) n FROM app_devices WHERE last_seen>? AND guest=0", 'i', time() - 180)],
    'pending' => ['منتظر تأیید', $cnt("SELECT COUNT(DISTINCT account_id) n FROM app_devices WHERE status='pending'")], 'never' => ['هرگز وارد نشده', $cnt("SELECT COUNT(*) n FROM app_accounts WHERE last_login=0")],
    'expired' => ['منقضی', $cnt("SELECT COUNT(*) n FROM app_accounts a LEFT JOIN orders_list o ON o.id=a.order_id WHERE o.id IS NULL OR o.expire_date<?", 'i', time())], 'off' => ['غیرفعال', $cnt("SELECT COUNT(*) n FROM app_accounts WHERE status=0")]];
app_head('کاربران و دستگاه‌ها');
?>
<main class="wrap">
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px">
<section class="card">
  <div class="section-head"><h2>ساخت حساب برنامه</h2></div>
  <p class="muted small" style="margin-top:0">کاربرها با دکمه «📱 ورود به برنامه» در ربات خودشان حساب می‌گیرند. اینجا می‌توانید دستی هم بسازید.</p>
  <form method="post" class="app-row"><?= csrf_field() ?><input type="hidden" name="action" value="make">
    <input name="key" required placeholder="شماره سفارش، نام کانفیگ یا آیدی تلگرام" style="flex:1;min-width:200px"><button class="btn primary">ساخت</button></form>
  <form method="post" style="margin-top:10px" data-confirm="برای همه سرویس‌های فعال حساب برنامه ساخته شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="bulk"><button class="btn ghost sm">ساخت گروهی برای همه سرویس‌های فعال</button></form>
</section>
<section class="card">
  <div class="section-head"><h2>قوانین دستگاه</h2></div>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="devcfg">
    <label>تعداد دستگاه پیش‌فرض هر حساب<input type="number" name="dev_default" min="1" max="50" value="<?= (int)$c['dev_default'] ?>"></label>
    <label class="check full"><input type="checkbox" name="dev_approve" value="1" <?= $c['dev_approve'] ? 'checked' : '' ?>> دستگاه جدید تا تأیید دستگاه اصلی یا پشتیبانی وصل نشود</label>
    <label class="check full"><input type="checkbox" name="dev_protect" value="1" <?= $c['dev_protect'] ? 'checked' : '' ?>> فقط دستگاه اصلی بتواند دستگاه‌های دیگر را خارج کند (دستگاه جدید نمی‌تواند اصلی را بیرون کند)</label>
    <div class="full"><button class="btn primary sm">ذخیره</button></div></form>
</section>
</div>

<section class="card" style="margin-top:16px"><details><summary class="section-head" style="cursor:pointer;list-style:none"><h2>➕ افزودن گروهی حجم و زمان</h2><span class="muted small">مثلاً جبران قطعی برای همه</span></summary>
  <form method="post" class="grid" style="margin-top:12px" data-confirm="به همه کاربران انتخاب‌شده اضافه شود؟ ممکن است چند دقیقه طول بکشد."><?= csrf_field() ?><input type="hidden" name="action" value="bulk_ext">
    <label>گیگ اضافه<input name="gb" type="number" min="0" value="0"></label><label>روز اضافه<input name="days" type="number" min="0" value="1"></label>
    <label>برای<select name="scope"><option value="active">همه سرویس‌های فعال</option><option value="seen">فعال‌هایی که ۷ روز اخیر وصل شده‌اند</option><option value="direct">فقط کاربران مستقیم (بدون نماینده)</option><option value="reseller">کاربران یک نماینده</option><option value="all">همه حساب‌ها حتی منقضی</option></select></label>
    <label>نماینده<select name="rid"><option value="0">—</option><?php foreach (q("SELECT id, name, username FROM app_resellers ORDER BY id") as $rr): ?><option value="<?= (int)$rr['id'] ?>"><?= h($rr['name'] ?: $rr['username']) ?></option><?php endforeach; ?></select></label>
    <?php $jl = json_decode(app_setting('APP_JOB_LAST', ''), true); if ($jl): ?><p class="muted small full" style="margin:0">آخرین اجرا (<?= app_ago($jl['at']) ?>): <?= h($jl['msg']) ?></p><?php endif; ?>
    <div class="full"><button class="btn primary sm">اعمال</button></div></form></details></section>

<section class="card" style="margin-top:16px">
  <div class="app-tabs"><?php foreach ($tabs as $k => [$l, $n]): ?><a class="<?= $f === $k ? 'on' : '' ?>" href="?f=<?= $k ?>&q=<?= urlencode($qs) ?>"><?= $l ?> (<?= fa_num($n) ?>)</a><?php endforeach; ?></div>
  <form class="app-row" method="get"><input type="hidden" name="f" value="<?= h($f) ?>"><input name="q" value="<?= h($qs) ?>" placeholder="جستجوی نام کاربری، کانفیگ، آیدی یا یادداشت" style="flex:1;min-width:220px"><button class="btn ghost">جستجو</button></form>
  <?php foreach ($rows as $r): $ds = $devs[(int)$r['id']] ?? []; $ok = array_filter($ds, fn($d) => $d['status'] !== 'banned'); $exp = (int)$r['expire_date']; ?>
  <details class="app-dev" style="display:block">
    <summary class="app-row" style="cursor:pointer;list-style:none">
      <span class="dot <?= array_filter($ds, fn($d) => time() - (int)$d['last_seen'] < 180) ? 'on' : '' ?>"></span>
      <b dir="ltr"><?= h($r['username']) ?></b>
      <span class="muted small"><?= h($r['remark'] ?? 'سرویس حذف شده') ?></span>
      <span class="app-tag"><?= fa_num(count($ok)) ?> / <?= fa_num(app_max_dev($r)) ?> دستگاه</span>
      <?php if (!(int)$r['status']): ?><span class="app-tag bad">غیرفعال</span><?php endif; ?>
      <?php if ($exp && $exp < time()): ?><span class="app-tag bad">منقضی</span><?php elseif ($exp): ?><span class="app-tag"><?= fa_num(max(0, ceil(($exp - time()) / 86400))) ?> روز</span><?php endif; ?>
      <span class="muted small" style="margin-inline-start:auto">ورود: <?= app_ago($r['last_login']) ?></span>
    </summary>
    <div style="padding:10px 0 4px">
      <div class="app-row"><span class="muted small">رمز:</span> <code class="app-code"><?= h($r['pass']) ?></code><span class="muted small">آیدی کاربر: <?= h($r['userid']) ?></span></div>
      <?php foreach ($ds as $d): $on = time() - (int)$d['last_seen'] < 180; ?>
        <div class="app-dev"><span class="dot <?= $on ? 'on' : '' ?>"></span>
          <?php $lat = (int)app_cfg()['latest_version']; $dv = (int)$d['app_ver']; $pl = app_place($d['cc'] ?? '', $d['city'] ?? ''); ?>
          <div style="flex:1;min-width:0"><b><?= h($d['name'] ?: $d['model'] ?: 'دستگاه') ?></b> <span class="muted small" dir="ltr"><?= h($d['model'] !== $d['name'] ? $d['model'] : '') ?></span>
            <span class="muted small"> · <?= h(app_os_label($d['platform'], $d['osver'] ?? '')) ?> · برنامه نسخه <?= $dv ? fa_num($dv) : '—' ?></span><?php if ($lat && $dv && $dv < $lat): ?> <span class="app-tag bad">قدیمی</span><?php endif; ?>
            <div class="muted small"><?php if ($on && (int)$d['connected']): ?><b style="color:var(--ok,#16a34a)">وصل<?= $d['server'] !== '' ? ' — ' . h($d['server']) : '' ?><?= (int)$d['since'] ? ' · از ' . app_ago($d['since']) : '' ?></b> · <?php elseif ($on): ?>برنامه باز است · <?php endif; ?>آخرین بازدید: <?= app_ago($d['last_seen']) ?> · مصرف گزارش‌شده: <?= app_bytes($d['used']) ?><?= $pl !== '' ? ' · 📍 ' . h($pl) : '' ?></div><div class="small" style="margin-top:3px">🌐 IP: <code dir="ltr" style="cursor:pointer" title="کپی" onclick="navigator.clipboard&&navigator.clipboard.writeText(this.textContent)"><?= h($d['ip'] ?: '—') ?></code></div></div>
          <?php if ((int)$d['is_main']): ?><span class="app-tag main">اصلی</span><?php endif; ?>
          <?php if ($d['status'] === 'pending'): ?><span class="app-tag warn">منتظر تأیید</span><?php elseif ($d['status'] === 'banned'): ?><span class="app-tag bad">اخراج‌شده</span><?php endif; ?>
          <details class="more"><summary class="btn ghost sm" aria-label="عملیات"><?= svg(ICONS['more'], 16) ?></summary><div class="more-pop">
            <?php if ($d['status'] === 'pending'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="dev_ok"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button>تأیید دستگاه</button></form><?php endif; ?>
            <?php if (!(int)$d['is_main'] && $d['status'] === 'ok'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="dev_main"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button>دستگاه اصلی شود</button></form><?php endif; ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="dev_out"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button><?= $d['status'] === 'banned' ? 'رفع اخراج' : 'خروج (می‌تواند دوباره وارد شود)' ?></button></form>
            <?php if ($d['status'] !== 'banned'): ?><form method="post" data-confirm="این دستگاه خارج شود و دیگر نتواند با این حساب وارد شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="dev_ban"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="mi-danger">اخراج همیشگی</button></form><?php endif; ?>
          </div></details>
        </div>
      <?php endforeach; ?>
      <?php if (!$ds): ?><p class="muted small">هنوز دستگاهی وارد نشده.</p><?php endif; ?>
      <form method="post" class="app-row" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <label class="app-row small">دستگاه مجاز <input type="number" name="max_dev" min="0" max="50" value="<?= (int)$r['max_dev'] ?>" style="width:80px" title="۰ = پیش‌فرض"></label>
        <input name="note" value="<?= h($r['note']) ?>" placeholder="یادداشت" style="flex:1;min-width:140px">
        <label class="check"><input type="checkbox" name="status" value="1" <?= (int)$r['status'] ? 'checked' : '' ?>> فعال</label>
        <button class="btn primary sm">ذخیره</button></form>
      <div class="app-row" style="margin-top:8px">
        <form method="post" data-confirm="رمز جدید ساخته شود؟ همه دستگاه‌ها خارج می‌شوند."><?= csrf_field() ?><input type="hidden" name="action" value="pass"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm">رمز جدید</button></form>
        <form method="post" data-confirm="حساب برنامه حذف شود؟ سرویس کاربر دست نمی‌خورد."><?= csrf_field() ?><input type="hidden" name="action" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm danger">حذف حساب برنامه</button></form>
      </div>
    </div>
  </details>
  <?php endforeach; ?>
  <?php if (!$rows): ?><p class="muted" style="margin-top:14px">حسابی پیدا نشد.</p><?php endif; ?>
  <?php if ($total > $per): $pages = (int)ceil($total / $per); ?><div class="app-row" style="margin-top:14px;justify-content:center">
    <?php for ($i = 1; $i <= min($pages, 20); $i++): ?><a class="btn <?= $i === $page ? 'primary' : 'ghost' ?> sm" href="?f=<?= h($f) ?>&q=<?= urlencode($qs) ?>&p=<?= $i ?>"><?= fa_num($i) ?></a><?php endfor; ?></div><?php endif; ?>
</section>
</main>
<?php app_foot();
