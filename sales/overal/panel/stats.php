<?php
/** Pro stats: today, this month against last month, renewals, plans, growth, tests and payments. */
require __DIR__ . '/includ/ui.php';

$tabs = ['sum' => 'خلاصه', 'users' => 'کاربران', 'sales' => 'فروش و درآمد', 'renew' => 'تمدید اشتراک', 'plans' => 'پلن‌ها', 'growth' => 'رشد', 'tests' => 'تست‌ها', 'pays' => 'پرداخت‌ها'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'sum';
$OK = "('approved','paid','paid_with_wallet')";
$tz = 12600;
$now = time();
$today = (int)(floor(($now + $tz) / 86400) * 86400 - $tz);
$m0 = $now - 30 * 86400; $m1 = $now - 60 * 86400;

$cnt = function ($table, $ts, $from, $to, $where = '1', $val = 'COUNT(*)') { return (float)qv("SELECT COALESCE($val,0) FROM $table WHERE $where AND CAST($ts AS SIGNED) >= ? AND CAST($ts AS SIGNED) < ?", 'ii', $from, $to); };
$card = function ($label, $value, $delta = '', $note = '') {
    return '<div class="card mcard"><small>' . $label . '</small><b class="big-n">' . $value . '</b><div>' . $delta . ($note !== '' ? ' <small>' . $note . '</small>' : '') . '</div></div>';
};
page_head('آمار حرفه‌ای');
?>
<main class="wrap">
<?= tabs_bar($tabs, $tab) ?>
<?php if ($tab === 'sum'):
    $incToday = sales_sum($today);
    $ordToday = $cnt('orders_list', 'date', $today, $now + 1);
    $newToday = $cnt('users', 'date', $today, $now + 1);
    $inc0 = sales_sum($m0); $inc1 = sales_sum($m1, $m0);
    $ord0 = $cnt('orders_list', 'date', $m0, $now + 1); $ord1 = $cnt('orders_list', 'date', $m1, $m0);
    $usr0 = $cnt('users', 'date', $m0, $now + 1); $usr1 = $cnt('users', 'date', $m1, $m0); ?>
  <section class="mcards">
    <?= $card('درآمد امروز', money($incToday) . ' <small>تومان</small>') ?>
    <?= $card('فروش امروز', fa_num($ordToday) . ' <small>سفارش</small>') ?>
    <?= $card('کاربر جدید امروز', fa_num($newToday)) ?>
    <?= $card('درآمد ۳۰ روز', money($inc0) . ' <small>تومان</small>', delta_badge($inc0, $inc1), 'نسبت به ۳۰ روز قبل') ?>
    <?= $card('فروش ۳۰ روز', fa_num($ord0), delta_badge($ord0, $ord1), 'نسبت به ۳۰ روز قبل') ?>
    <?= $card('کاربران ۳۰ روز', fa_num($usr0), delta_badge($usr0, $usr1), 'نسبت به ۳۰ روز قبل') ?>
  </section>
<?php elseif ($tab === 'users'):
    $total = (int)qv("SELECT COUNT(*) FROM users");
    $buyers = (int)qv("SELECT COUNT(DISTINCT userid) FROM orders_list");
    $activeBuyers = (int)qv("SELECT COUNT(DISTINCT userid) FROM orders_list WHERE status=1 AND expire_date > ?", 'i', $now);
    $withWallet = (int)qv("SELECT COUNT(*) FROM users WHERE wallet > 0");
    $refd = (int)qv("SELECT COUNT(*) FROM users WHERE refered_by IS NOT NULL AND refered_by <> 0"); ?>
  <section class="mcards">
    <?= $card('کل کاربران', fa_num($total)) ?>
    <?= $card('خریدار شده‌اند', fa_num($buyers), '', fa_num($total ? round(100 * $buyers / $total, 1) : 0) . '٪ نرخ تبدیل') ?>
    <?= $card('سرویس فعال دارند', fa_num($activeBuyers)) ?>
    <?= $card('کیف پول شارژدار', fa_num($withWallet), '', 'مجموع ' . money(qv("SELECT COALESCE(SUM(wallet),0) FROM users")) . ' تومان') ?>
    <?= $card('آمده از زیرمجموعه‌گیری', fa_num($refd)) ?>
    <?= $card('نماینده', fa_num(qv("SELECT COUNT(*) FROM users WHERE is_agent=1"))) ?>
  </section>
<?php elseif ($tab === 'sales'):
    $s = sales_series(30);
    $avg = (float)qv("SELECT COALESCE(AVG(amount),0) FROM orders_list WHERE amount > 0");
    $inc0 = sales_sum($m0); $inc1 = sales_sum($m1, $m0); ?>
  <section class="mcards">
    <?= $card('درآمد ۳۰ روز', money($inc0) . ' <small>تومان</small>', delta_badge($inc0, $inc1)) ?>
    <?= $card('میانگین روزانه', money($inc0 / 30) . ' <small>تومان</small>') ?>
    <?= $card('میانگین هر سفارش', money($avg) . ' <small>تومان</small>') ?>
    <?= $card('درآمد کل', money(sales_sum(0)) . ' <small>تومان</small>') ?>
  </section>
  <section class="card mt"><?= card_h('درآمد روزانه', 'مبلغ فروش کانفیگ‌ها و حجم/زمان اضافه') ?><?= bars_svg($s, true) ?></section>
<?php elseif ($tab === 'renew'):
    // services that ended in the last 30 days, and how many of their owners bought again
    $ended = q("SELECT userid, expire_date FROM orders_list WHERE expire_date BETWEEN ? AND ?", 'ii', $m0, $now);
    $renewed = 0;
    foreach ($ended as $e) if (qv("SELECT COUNT(*) FROM orders_list WHERE userid=? AND CAST(date AS SIGNED) >= ?", 'si', $e['userid'], $e['expire_date'] - 7 * 86400) > 1 || qv("SELECT COUNT(*) FROM increase_order WHERE userid=? AND CAST(date AS SIGNED) >= ?", 'si', $e['userid'], $e['expire_date'] - 7 * 86400)) $renewed++;
    $rate = count($ended) ? round(100 * $renewed / count($ended), 1) : 0;
    $incs = (int)qv("SELECT COUNT(*) FROM increase_order WHERE CAST(date AS SIGNED) >= ?", 'i', $m0); ?>
  <section class="mcards">
    <?= $card('نرخ تمدید (۳۰ روز)', fa_num($rate) . '٪', '', 'از ' . fa_num(count($ended)) . ' سرویس تمام‌شده') ?>
    <?= $card('دوباره خرید کردند', fa_num($renewed)) ?>
    <?= $card('خرید حجم/زمان اضافه (۳۰ روز)', fa_num($incs)) ?>
    <?= $card('تا ۷ روز دیگر تمام می‌شوند', fa_num(qv("SELECT COUNT(*) FROM orders_list WHERE status=1 AND expire_date BETWEEN ? AND ?", 'ii', $now, $now + 7 * 86400))) ?>
  </section>
<?php elseif ($tab === 'plans'):
    $rows = q("SELECT MAX(p.title) title, MAX(p.price) price, COUNT(o.id) n, COALESCE(SUM(o.amount),0) s, SUM(CAST(o.date AS SIGNED) >= ?) n30 FROM server_plans p LEFT JOIN orders_list o ON o.fileid=p.id GROUP BY p.id ORDER BY n DESC LIMIT 30", 'i', $m0); ?>
  <section class="card table-card"><?= card_h('پرفروش‌ترین پلن‌ها') ?>
    <?php if ($rows): ?><table class="table"><thead><tr><th>#</th><th>پلن</th><th>قیمت</th><th>فروش کل</th><th>۳۰ روز اخیر</th><th>مبلغ</th></tr></thead><tbody>
    <?php foreach ($rows as $i => $r): ?><tr><td><span class="rank r<?= $i + 1 ?>"><?= fa_num($i + 1) ?></span></td><td><b><?= h($r['title']) ?></b></td><td><?= money($r['price']) ?></td><td><?= fa_num($r['n']) ?></td><td><?= fa_num((int)$r['n30']) ?></td><td><?= money($r['s']) ?></td></tr><?php endforeach; ?>
    </tbody></table><?php else: ?><p class="muted empty">پلنی نیست.</p><?php endif; ?></section>
<?php elseif ($tab === 'growth'):
    $s = day_series('users', 'date', 30);
    $cum = []; $base = (int)qv("SELECT COUNT(*) FROM users WHERE CAST(date AS SIGNED) < ?", 'i', array_key_first($s));
    foreach ($s as $k => $v) { $base += $v; $cum[$k] = $base; } ?>
  <section class="card"><?= card_h('رشد تعداد کاربران (۳۰ روز)', 'از ' . fa_num(reset($cum)) . ' به ' . fa_num(end($cum)) . ' کاربر') ?><?= bars_svg($cum) ?></section>
<?php elseif ($tab === 'tests'):
    $testers = (int)qv("SELECT COUNT(*) FROM users WHERE freetrial IS NOT NULL AND freetrial<>''");
    $conv = (int)qv("SELECT COUNT(*) FROM users u WHERE u.freetrial IS NOT NULL AND u.freetrial<>'' AND EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=u.userid AND o.amount > 0)"); ?>
  <section class="mcards">
    <?= $card('تست گرفته‌اند', fa_num($testers)) ?>
    <?= $card('بعد از تست خرید کردند', fa_num($conv), '', fa_num($testers ? round(100 * $conv / $testers, 1) : 0) . '٪ تبدیل') ?>
    <?= $card('تست وضعیت', (bot_states()['testAccount'] ?? '') === 'on' ? 'روشن' : 'خاموش') ?>
  </section>
<?php else:
    $rows = q("SELECT state, COUNT(*) n, COALESCE(SUM(price),0) s FROM pays GROUP BY state ORDER BY n DESC");
    $types = q("SELECT type, COUNT(*) n, COALESCE(SUM(price),0) s FROM pays WHERE state IN $OK GROUP BY type ORDER BY s DESC");
    $names = ['approved' => 'تأیید شده', 'paid' => 'پرداخت شده', 'paid_with_wallet' => 'از کیف پول', 'pending' => 'در انتظار', 'have_sent' => 'رسید ارسال شده', 'send' => 'ارسال شده', 'declined' => 'رد شده', 'canceled' => 'لغو شده', 'low_payment' => 'کم‌پرداخت', 'partially_paid' => 'ناقص']; ?>
  <section class="two">
    <section class="card table-card"><?= card_h('پرداخت‌ها بر اساس وضعیت') ?><table class="table"><tbody>
      <?php foreach ($rows as $r): ?><tr><td><?= h($names[$r['state']] ?? $r['state']) ?></td><td><?= fa_num($r['n']) ?></td><td><?= money($r['s']) ?></td></tr><?php endforeach; ?></tbody></table></section>
    <section class="card table-card"><?= card_h('پرداخت موفق بر اساس نوع') ?><table class="table"><tbody>
      <?php foreach ($types as $r): ?><tr><td><?= h($r['type'] ?: '—') ?></td><td><?= fa_num($r['n']) ?></td><td><?= money($r['s']) ?></td></tr><?php endforeach; ?></tbody></table></section>
  </section>
<?php endif; ?>
</main>
<?php page_foot();
