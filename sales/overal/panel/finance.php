<?php
/** Wallets of everyone at once, and payments that never finished. */
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    if ($a === 'inc' || $a === 'dec') {
        $amount = post_int('amount');
        if ($amount <= 0) throw new RuntimeException('مبلغ را وارد کنید.');
        $n = $a === 'inc' ? q("UPDATE users SET wallet = wallet + ?", 'i', $amount) : q("UPDATE users SET wallet = GREATEST(wallet - ?, 0) WHERE wallet > 0", 'i', $amount);
        if (!empty($_POST['notify'])) {
            $msg = $a === 'inc' ? "🎁 مبلغ " . number_format($amount) . " تومان به کیف پول شما اضافه شد." : "➖ مبلغ " . number_format($amount) . " تومان از کیف پول شما کسر شد.";
            q("INSERT INTO send_list (type, text, state) VALUES ('text', ?, 1)", 's', $msg);
        }
        flash('ok', ($a === 'inc' ? 'به کیف پول ' : 'از کیف پول ') . fa_num($n) . ' کاربر ' . ($a === 'inc' ? 'اضافه' : 'کم') . ' شد.' . (!empty($_POST['notify']) ? ' پیام اطلاع‌رسانی در صف ارسال است.' : ''));
    } elseif ($a === 'del') {
        q("DELETE FROM pays WHERE id=? AND state IN ('pending','canceled','declined','low_payment','partially_paid')", 'i', post_int('id'));
        flash('ok', 'حذف شد.');
        back('tab=pending');
    } elseif ($a === 'del_old') {
        $n = q("DELETE FROM pays WHERE state IN ('pending','canceled') AND request_date < ?", 'i', time() - 7 * 86400);
        flash('ok', fa_num($n) . ' پرداخت ناتمام قدیمی پاک شد.');
        back('tab=pending');
    }
});

$tab = ($_GET['tab'] ?? '') === 'pending' ? 'pending' : 'wallet';
page_head('بخش مالی');
?>
<main class="wrap">
<?= tabs_bar(['wallet' => 'کیف پول همگانی', 'pending' => 'پرداخت‌های ناقص'], $tab) ?>
<?php if ($tab === 'wallet'):
    $users = (int)qv("SELECT COUNT(*) FROM users"); $sum = (int)qv("SELECT COALESCE(SUM(wallet),0) FROM users"); ?>
<section class="stats">
  <?= stat_card('مجموع کیف پول‌ها', money($sum) . ' تومان', 'wallet') ?>
  <?= stat_card('کیف پول شارژدار', fa_num(qv("SELECT COUNT(*) FROM users WHERE wallet > 0")) . ' از ' . fa_num($users), 'users') ?>
</section>
<section class="two mt">
  <form class="card" method="post" data-confirm="این مبلغ به کیف پول همه <?= fa_num($users) ?> کاربر اضافه شود؟">
    <?= csrf_field() ?><input type="hidden" name="action" value="inc">
    <?= card_h('افزایش اعتبار همگانی', 'به کیف پول همه کاربران اضافه می‌شود.') ?>
    <label>مبلغ (تومان)<input name="amount" required inputmode="numeric" dir="ltr" oninput="fmtMoney(this)"></label>
    <label class="check"><input type="checkbox" name="notify" value="1" checked> به کاربران پیام داده شود</label>
    <div class="btn-row mt"><button class="btn primary">اعمال</button></div>
  </form>
  <form class="card" method="post" data-confirm="این مبلغ از کیف پول همه کاربران کم شود؟">
    <?= csrf_field() ?><input type="hidden" name="action" value="dec">
    <?= card_h('کاهش اعتبار همگانی', 'موجودی هیچ کاربری منفی نمی‌شود.') ?>
    <label>مبلغ (تومان)<input name="amount" required inputmode="numeric" dir="ltr" oninput="fmtMoney(this)"></label>
    <label class="check"><input type="checkbox" name="notify" value="1"> به کاربران پیام داده شود</label>
    <div class="btn-row mt"><button class="btn danger">اعمال</button></div>
  </form>
</section>
<?php else:
    [$lim, $off, $page, $per] = pg_args(50);
    $cond = "p.state IN ('pending','have_sent','send','low_payment','partially_paid') OR p.state REGEXP '^[0-9]+$'";
    $total = (int)qv("SELECT COUNT(*) FROM pays p WHERE $cond");
    $rows = q("SELECT p.*, u.name FROM pays p LEFT JOIN users u ON u.userid=p.user_id WHERE $cond ORDER BY p.id DESC LIMIT $lim OFFSET $off");
    $names = ['pending' => ['warn', 'پرداخت نشده'], 'have_sent' => ['warn', 'رسید ارسال شده'], 'send' => ['warn', 'در انتظار تأیید'], 'low_payment' => ['off', 'کم‌پرداخت'], 'partially_paid' => ['off', 'ناقص']]; ?>
<section class="card table-card">
  <div class="pgbar-top"><?= pager_bar($total, $per, $page, ['tab' => 'pending']) ?>
    <?= row_btn('del_old', 0, 'پاک کردن ناتمام‌های قدیمی‌تر از ۷ روز', 'ghost', 'پرداخت‌های پرداخت‌نشده قدیمی پاک شوند؟') ?></div>
  <?php if ($rows): ?><table class="table"><thead><tr><th>کاربر</th><th>نوع</th><th>مبلغ</th><th>تاریخ</th><th>وضعیت</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $p): $st = $names[$p['state']] ?? ['warn', 'در انتظار ترون']; ?>
    <tr><td><a href="user.php?id=<?= h($p['user_id']) ?>"><?= h($p['name'] ?: $p['user_id']) ?></a></td><td><?= h($p['type']) ?></td><td><b><?= money($p['price']) ?></b></td>
      <td class="muted small"><?= jd($p['request_date'], 'Y/m/d H:i') ?></td><td><span class="pill-badge <?= $st[0] ?>"><?= $st[1] ?></span></td>
      <td><div class="iacts"><?php if (!in_array($p['state'], ['have_sent', 'send'], true)) echo icon_btn('del', $p['id'], 'trash', 'حذف', 'danger', 'حذف شود؟'); ?></div></td></tr>
  <?php endforeach; ?></tbody></table>
  <p class="muted small" style="padding:10px 4px 0">رسیدهای کارت‌به‌کارت را از داخل ربات تأیید یا رد کنید؛ ساخت کانفیگ بعد از تأیید را ربات انجام می‌دهد.</p>
  <?php else: ?><p class="muted empty">پرداخت ناقصی نیست.</p><?php endif; ?>
</section>
<?php endif; ?>
</main>
<?php page_foot();
