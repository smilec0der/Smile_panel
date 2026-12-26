<?php
/** Resellers: add one with a discount, change or remove it, and draw a random winner among them. */
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    if ($a === 'add') {
        $uid = preg_replace('/\D/', '', en_num(post_str('uid', 20)));
        $pct = max(0, min(100, post_int('pct')));
        $u = q1("SELECT * FROM users WHERE userid=?", 's', $uid);
        if (!$u) throw new RuntimeException('کاربری با این آیدی ربات را استارت نکرده است.');
        $d = json_decode((string)$u['discount_percent'], true) ?: [];
        $d['normal'] = (string)$pct;
        q("UPDATE users SET is_agent=1, discount_percent=?, agent_date=? WHERE userid=?", 'sis', json_encode($d), time(), $uid);
        if (!empty($_POST['notify'])) bot_api('sendMessage', ['chat_id' => $uid, 'text' => "🤝 شما نماینده شدید و از این پس {$pct}٪ تخفیف روی خریدها دارید."]);
        flash('ok', ($u['name'] ?: $uid) . " نماینده شد ({$pct}٪ تخفیف).");
    } elseif ($a === 'pct') {
        $uid = post_str('id', 20);
        $pct = max(0, min(100, post_int('pct')));
        $u = q1("SELECT discount_percent FROM users WHERE userid=?", 's', $uid);
        $d = json_decode((string)($u['discount_percent'] ?? ''), true) ?: [];
        $d['normal'] = (string)$pct;
        q("UPDATE users SET discount_percent=? WHERE userid=?", 'ss', json_encode($d), $uid);
        flash('ok', 'درصد تخفیف ذخیره شد.');
    } elseif ($a === 'remove') {
        q("UPDATE users SET is_agent=0 WHERE userid=?", 's', post_str('id', 20));
        flash('ok', 'نمایندگی برداشته شد.');
    } elseif ($a === 'draw') {
        $w = q1("SELECT userid, name, username FROM users WHERE is_agent=1 ORDER BY RAND() LIMIT 1");
        if (!$w) throw new RuntimeException('نماینده‌ای برای قرعه‌کشی نیست.');
        $_SESSION['agent_draw'] = $w;
        if (!empty($_POST['notify'])) bot_api('sendMessage', ['chat_id' => $w['userid'], 'text' => "🎉 تبریک! شما برنده قرعه‌کشی نمایندگان شدید.\nبه‌زودی با شما تماس می‌گیریم."]);
        flash('ok', 'برنده قرعه‌کشی: ' . ($w['name'] ?: $w['userid']));
    }
});

$rows = q("SELECT u.*, (SELECT COUNT(*) FROM orders_list o WHERE o.userid=u.userid AND o.agent_bought=1) bought,
                  (SELECT COALESCE(SUM(amount),0) FROM orders_list o WHERE o.userid=u.userid) spent
           FROM users u WHERE u.is_agent=1 ORDER BY spent DESC");
$winner = $_SESSION['agent_draw'] ?? null; unset($_SESSION['agent_draw']);
page_head('نمایندگی‌ها');
?>
<main class="wrap">
<section class="two">
  <form class="card" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <?= card_h('افزودن نماینده', 'کاربر باید قبلاً ربات را استارت کرده باشد.') ?>
    <div class="form-grid">
      <label>آیدی عددی کاربر<input name="uid" required inputmode="numeric" dir="ltr" placeholder="مثلاً 123456789"></label>
      <label>درصد تخفیف<input name="pct" required inputmode="numeric" dir="ltr" value="10"></label>
      <label class="check full"><input type="checkbox" name="notify" value="1" checked> به کاربر اطلاع داده شود</label>
    </div>
    <div class="btn-row mt"><button class="btn primary"><?= svg(ICONS['plus'], 16) ?> تأیید نماینده</button></div>
  </form>
  <form class="card" method="post" data-confirm="قرعه‌کشی انجام شود؟">
    <?= csrf_field() ?><input type="hidden" name="action" value="draw">
    <?= card_h('قرعه‌کشی نمایندگان', 'یک نماینده فعال به‌صورت تصادفی انتخاب می‌شود.') ?>
    <?php if ($winner): ?>
      <div class="draw-win"><span>🎉 برنده</span><b><?= h($winner['name'] ?: '—') ?></b><a class="mono small" href="user.php?id=<?= h($winner['userid']) ?>"><?= h($winner['userid']) ?></a></div>
    <?php else: ?><p class="muted small"><?= fa_num(count($rows)) ?> نماینده در قرعه‌کشی شرکت می‌کنند.</p><?php endif; ?>
    <label class="check"><input type="checkbox" name="notify" value="1" checked> به برنده پیام تبریک فرستاده شود</label>
    <div class="btn-row mt"><button class="btn primary" <?= $rows ? '' : 'disabled' ?>>🎲 انجام قرعه‌کشی</button></div>
  </form>
</section>

<section class="card table-card mt">
  <?= card_h('نمایندگان فعال', 'تعداد: ' . fa_num(count($rows))) ?>
  <?php if ($rows): ?>
  <table class="table"><thead><tr><th>نماینده</th><th>کیف پول</th><th>خرید نمایندگی</th><th>مجموع خرید</th><th>از تاریخ</th><th>درصد تخفیف</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $d = json_decode((string)$r['discount_percent'], true) ?: []; ?>
    <tr>
      <td><a href="user.php?id=<?= h($r['userid']) ?>"><b><?= h($r['name'] ?: '—') ?></b><div class="muted small mono"><?= h($r['userid']) ?></div></a></td>
      <td><?= money($r['wallet']) ?></td>
      <td><?= fa_num($r['bought']) ?></td>
      <td><b><?= money($r['spent']) ?></b></td>
      <td class="muted small"><?= $r['agent_date'] ? jd($r['agent_date']) : '—' ?></td>
      <td><form method="post" class="inline-pct"><?= csrf_field() ?><input type="hidden" name="action" value="pct"><input type="hidden" name="id" value="<?= h($r['userid']) ?>">
        <input name="pct" value="<?= h($d['normal'] ?? 0) ?>" inputmode="numeric" dir="ltr"><span>٪</span><button class="ibtn" title="ذخیره"><?= svg(ICONS['check'], 15) ?></button>
        <?php if (!empty($d['servers']) || !empty($d['plans'])): ?><small class="muted" title="تخفیف جدا برای برخی سرورها یا پلن‌ها هم دارد (از داخل ربات قابل ویرایش است)">+ اختصاصی</small><?php endif; ?></form></td>
      <td><div class="iacts"><?= icon_btn('remove', $r['userid'], 'trash', 'برداشتن نمایندگی', 'danger', 'نمایندگی این کاربر برداشته شود؟') ?></div></td>
    </tr>
  <?php endforeach; ?></tbody></table>
  <?php else: ?><p class="muted empty">نماینده‌ای ثبت نشده است.</p><?php endif; ?>
</section>
</main>
<?php page_foot();
