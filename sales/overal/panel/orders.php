<?php
require __DIR__ . '/includ/ui.php';

$tab = ($_GET['tab'] ?? '') === 'volume' ? 'volume' : 'configs';
handle_post(function ($a) {
    $id = post_int('id');
    if ($a === 'toggle') {
        q("UPDATE orders_list SET status = IF(status=1,0,1) WHERE id=?", 'i', $id);
        flash('ok', 'وضعیت سفارش تغییر کرد.');
    } elseif ($a === 'delete') {
        q("DELETE FROM orders_list WHERE id=?", 'i', $id);
        flash('ok', 'سفارش از لیست حذف شد. (کانفیگ روی پنل x-ui تغییری نمی‌کند)');
    } elseif ($a === 'delete_inc') {
        q("DELETE FROM increase_order WHERE id=?", 'i', $id);
        flash('ok', 'سفارش حذف شد.');
    }
}, 'tab=' . $tab);

$now = time();
$servers = [];
foreach (q("SELECT id, title FROM server_info") as $s) $servers[$s['id']] = $s['title'];
$search = trim($_GET['s'] ?? '');
[$lim, $off, $page, $per] = pg_args(50);
$keep = ['tab' => $tab, 's' => $search];
$tbl = $tab === 'configs' ? 'orders_list' : 'increase_order';
$where = '1'; $types = ''; $args = [];
if ($search !== '') { $where = "(o.remark LIKE ? OR o.userid LIKE ? OR u.name LIKE ? OR u.username LIKE ?)"; $lk = "%$search%"; $args = [$lk, $lk, $lk, $lk]; $types = 'ssss'; }
$total = (int)qv("SELECT COUNT(*) FROM $tbl o LEFT JOIN users u ON u.userid=o.userid WHERE $where", $types, ...$args);
$rows = q("SELECT o.*, u.name, u.username FROM $tbl o LEFT JOIN users u ON u.userid=o.userid WHERE $where ORDER BY o.id DESC LIMIT $lim OFFSET $off", $types, ...$args);
if ($tab === 'configs') {
    $cnt = (int)qv("SELECT COUNT(*) FROM orders_list");
    $act = (int)qv("SELECT COUNT(*) FROM orders_list WHERE status=1 AND expire_date > ?", 'i', $now);
    $sum = (int)qv("SELECT COALESCE(SUM(amount),0) FROM orders_list");
    $month = (int)qv("SELECT COALESCE(SUM(amount),0) FROM orders_list WHERE date >= ?", 's', (string)strtotime('-30 days'));
}

page_head('سفارش‌ها');
?>
<main class="wrap">
<nav class="tabs">
  <a href="?tab=configs" class="<?= $tab === 'configs' ? 'active' : '' ?>">کانفیگ‌ها</a>
  <a href="?tab=volume" class="<?= $tab === 'volume' ? 'active' : '' ?>">سفارش‌های حجم و زمان</a>
</nav>

<?php if ($tab === 'configs'): ?>
<section class="stats">
  <?= stat_card('کل سفارش‌ها', fa_num($cnt), 'orders') ?>
  <?= stat_card('کانفیگ فعال', fa_num($act), 'check', 'ok') ?>
  <?= stat_card('فروش ۳۰ روز', money($month), 'coin') ?>
  <?= stat_card('فروش کل', money($sum), 'coin') ?>
</section>
<?php endif; ?>

<form class="toolbar-row" method="get"><input type="hidden" name="tab" value="<?= h($tab) ?>"><input type="hidden" name="n" value="<?= h($_GET['n'] ?? '') ?>">
  <input class="search" type="search" name="s" value="<?= h($search) ?>" placeholder="جستجو: ریمارک، نام، یوزرنیم، آیدی عددی…"><button class="btn primary">جستجو</button></form>
<?php if ($rows): ?>
<section class="card table-card">
  <?= pager_bar($total, $per, $page, $keep) ?>
  <table class="table">
  <?php if ($tab === 'configs'): ?>
    <thead><tr><th>کاربر</th><th>ریمارک</th><th>سرور</th><th>پروتکل</th><th>مبلغ</th><th>تاریخ خرید</th><th>انقضا</th><th>وضعیت</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $o):
        $expired = $o['expire_date'] && $o['expire_date'] < $now;
        $state = !$o['status'] ? ['off', 'غیرفعال'] : ($expired ? ['warn', 'منقضی'] : ['on', 'فعال']); ?>
      <tr>
        <td><a href="user.php?id=<?= h($o['userid']) ?>"><b><?= h($o['name'] ?: '—') ?></b><div class="muted small mono"><?= h($o['userid']) ?></div></a></td>
        <td class="mono"><?= h($o['remark']) ?></td>
        <td><?= h($servers[$o['server_id']] ?? '—') ?></td>
        <td><?= proto_badge($o['protocol'], json_decode((string)$o['link'], true)[0] ?? '') ?></td>
        <td><b><?= money($o['amount']) ?></b></td>
        <td class="muted small"><?= jd($o['date']) ?></td>
        <td class="muted small"><?= $o['expire_date'] ? jd($o['expire_date']) : '—' ?></td>
        <td><span class="pill-badge <?= $state[0] ?>"><?= $state[1] ?></span></td>
        <td><div class="iacts">
          <a class="ibtn acc" href="user.php?id=<?= h($o['userid']) ?>" title="مشاهده کاربر"><?= svg(ICONS['eye'], 17) ?></a>
          <?= icon_btn('toggle', $o['id'], $o['status'] ? 'check' : 'refresh', $o['status'] ? 'غیرفعال کردن در ربات' : 'فعال کردن در ربات', $o['status'] ? 'ok' : '') ?>
          <?= icon_btn('delete', $o['id'], 'trash', 'حذف از لیست', 'danger', 'این سفارش از لیست ربات حذف شود؟ (کانفیگ روی پنل می‌ماند)') ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  <?php else: ?>
    <thead><tr><th>کاربر</th><th>ریمارک</th><th>سرور</th><th>مبلغ</th><th>تاریخ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $o): ?>
      <tr>
        <td><a href="user.php?id=<?= h($o['userid']) ?>"><b><?= h($o['name'] ?: '—') ?></b><div class="muted small mono"><?= h($o['userid']) ?></div></a></td>
        <td class="mono"><?= h($o['remark']) ?></td>
        <td><?= h($servers[$o['server_id']] ?? '—') ?></td>
        <td><b><?= money($o['amount']) ?></b></td>
        <td class="muted small"><?= jd($o['date']) ?></td>
        <td><div class="iacts"><?= icon_btn('delete_inc', $o['id'], 'trash', 'حذف', 'danger', 'حذف شود؟') ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  <?php endif; ?>
  </table>
</section>
<?php else: ?>
  <?= empty_state($search !== '' ? 'سفارشی با این مشخصات پیدا نشد.' : 'هنوز سفارشی در این بخش ثبت نشده. سفارش‌ها بعد از خرید کاربران در ربات اینجا نمایش داده می‌شوند.') ?>
<?php endif; ?>
</main>
<?php page_foot();
