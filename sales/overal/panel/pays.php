<?php
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    if ($a === 'delete') {
        q("DELETE FROM pays WHERE id=? AND state IN ('pending','canceled','declined','low_payment')", 'i', post_int('id'));
        flash('ok', 'پرداخت حذف شد.');
    }
});

const PAY_STATE = [
    'pending' => ['warn', 'در انتظار پرداخت'], 'have_sent' => ['warn', 'رسید ارسال شده'], 'send' => ['warn', 'در حال بررسی'],
    'approved' => ['on', 'تایید شده'], 'paid' => ['on', 'پرداخت شده'], 'paid_with_wallet' => ['on', 'پرداخت با کیف پول'],
    'declined' => ['off', 'رد شده'], 'canceled' => ['off', 'لغو شده'], 'low_payment' => ['off', 'مبلغ ناقص'],
];
const PAY_TYPE = [
    'BUY_SUB' => 'خرید اشتراک', 'RENEW_ACCOUNT' => 'تمدید اشتراک', 'RENEW_SCONFIG' => 'تمدید', 'INCREASE_WALLET' => 'شارژ کیف پول',
    'INCREASE' => 'افزایش حجم/زمان', 'INCREASE_VOLUME' => 'افزایش حجم', 'INCREASE_DAY' => 'افزایش زمان',
];

$rows = q("SELECT p.*, u.name FROM pays p LEFT JOIN users u ON u.userid=p.user_id ORDER BY p.id DESC LIMIT 500");
$ok = (int)qv("SELECT COALESCE(SUM(price),0) FROM pays WHERE state IN ('approved','paid','paid_with_wallet')");
$okCount = (int)qv("SELECT COUNT(*) FROM pays WHERE state IN ('approved','paid','paid_with_wallet')");
$pending = (int)qv("SELECT COUNT(*) FROM pays WHERE state IN ('pending','have_sent','send')");

page_head('پرداخت‌ها');
?>
<main class="wrap">
<section class="stats three">
  <?= stat_card('پرداخت موفق', fa_num($okCount), 'check', 'ok') ?>
  <?= stat_card('جمع پرداخت‌های موفق', money($ok), 'coin') ?>
  <?= stat_card('در انتظار بررسی', fa_num($pending), 'pay', $pending ? 'warn' : '') ?>
</section>

<?php if ($rows): ?>
<div class="toolbar-row"><input class="search" type="search" placeholder="جستجو در پرداخت‌ها…" oninput="filterRows(this,'tbody tr')"></div>
<section class="card table-card">
  <table class="table">
    <thead><tr><th>کاربر</th><th>نوع</th><th>مبلغ</th><th>روش / توضیح</th><th>تاریخ</th><th>وضعیت</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): $st = PAY_STATE[$p['state']] ?? (is_numeric($p['state']) ? ['warn', 'در انتظار ترون'] : ['', $p['state']]); ?>
      <tr>
        <td><b><?= h($p['name'] ?: '—') ?></b><div class="muted small mono"><?= h($p['user_id']) ?></div></td>
        <td><?= h(PAY_TYPE[$p['type']] ?? $p['type']) ?></td>
        <td><b><?= money($p['price']) ?></b></td>
        <td class="muted small"><?= h(mb_strimwidth((string)$p['description'], 0, 40, '…')) ?></td>
        <td class="muted small"><?= jd($p['request_date'], 'Y/m/d H:i') ?></td>
        <td><span class="pill-badge <?= $st[0] ?>"><?= h($st[1]) ?></span></td>
        <td><div class="actions"><?php if (in_array($p['state'], ['pending', 'canceled', 'declined', 'low_payment'], true)) echo icon_btn('delete', $p['id'], 'trash', 'حذف', 'danger', 'حذف شود؟'); ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php else: ?>
  <?= empty_state('هنوز پرداختی ثبت نشده.') ?>
<?php endif; ?>
</main>
<?php page_foot();
