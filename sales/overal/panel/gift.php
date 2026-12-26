<?php
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    if ($a === 'add') {
        $sid = post_int('server_id'); $vol = post_int('volume'); $day = post_int('day');
        if (!q1("SELECT id FROM server_info WHERE id=?", 'i', $sid)) throw new RuntimeException('سرور را انتخاب کنید.');
        if ($vol <= 0 && $day <= 0) throw new RuntimeException('حجم یا روز هدیه را وارد کنید.');
        q("INSERT INTO gift_list (server_id, volume, day) VALUES (?,?,?)", 'iii', $sid, $vol, $day);
        flash('ok', 'هدیه ثبت شد و به‌تدریج به همه کانفیگ‌های این سرور اعمال می‌شود.');
    } elseif ($a === 'user') {
        $uid = preg_replace('/\D/', '', en_num(post_str('uid', 20)));
        $amount = post_int('amount');
        $u = q1("SELECT * FROM users WHERE userid=?", 's', $uid);
        if (!$u) throw new RuntimeException('کاربری با این آیدی پیدا نشد.');
        if ($amount <= 0) throw new RuntimeException('مبلغ هدیه را وارد کنید.');
        q("UPDATE users SET wallet = wallet + ? WHERE userid=?", 'is', $amount, $uid);
        $bt = post_str('btn_text', 60); $bu = post_str('btn_url', 500);
        $text = post_str('text', 1000);
        $msg = "🎁 <b>هدیه!</b>\n" . number_format($amount) . " تومان به کیف پول شما اضافه شد." . ($text !== '' ? "\n\n" . htmlspecialchars($text) : '');
        $p = ['chat_id' => $uid, 'text' => $msg, 'parse_mode' => 'HTML'];
        if ($bt !== '' && preg_match('~^https?://~i', $bu)) $p['reply_markup'] = json_encode(['inline_keyboard' => [[['text' => $bt, 'url' => $bu]]]], JSON_UNESCAPED_UNICODE);
        bot_api('sendMessage', $p);
        flash('ok', money($amount) . ' تومان به کیف پول ' . ($u['name'] ?: $uid) . ' اضافه شد.');
    } elseif ($a === 'delete') {
        q("DELETE FROM gift_list WHERE id=?", 'i', post_int('id'));
        flash('ok', 'هدیه لغو شد.');
    }
});

$srvs = q("SELECT i.id, i.title, i.flag, (SELECT COUNT(*) FROM orders_list o WHERE o.server_id=i.id AND o.status=1) cnt FROM server_info i ORDER BY i.id");
$names = []; foreach ($srvs as $s) $names[$s['id']] = [trim($s['flag'] . ' ' . $s['title']), (int)$s['cnt']];
$rows = q("SELECT * FROM gift_list ORDER BY id DESC");
page_head('هدیه');
?>
<main class="wrap">
<section class="two">
<form class="card" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="user">
  <?= card_h('هدیه به یک کاربر', 'مبلغ به کیف پول کاربر اضافه می‌شود و پیام هدیه برایش می‌رود.') ?>
  <div class="form-grid">
    <label>آیدی عددی کاربر<input name="uid" required inputmode="numeric" dir="ltr"></label>
    <label>مبلغ هدیه (تومان)<input name="amount" required inputmode="numeric" dir="ltr" oninput="fmtMoney(this)"></label>
    <label class="full">متن همراه (اختیاری)<input name="text" placeholder="مثلاً بابت همراهی‌تان 🌹"></label>
    <label>متن دکمه (اختیاری)<input name="btn_text"></label>
    <label>لینک دکمه (اختیاری)<input name="btn_url" dir="ltr" placeholder="https://"></label>
  </div>
  <div class="btn-row mt"><button class="btn primary">🎁 ارسال هدیه</button></div>
</form>
<section class="card">
  <?= card_h('هدیه حجم و زمان به یک سرور', 'حجم و/یا روز اضافه به همه کانفیگ‌های فعال سرور انتخابی اضافه می‌شود (در چند دقیقه، خودکار).') ?>
  <?php if ($srvs): ?>
  <form method="post" class="form-grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <label>سرور<select name="server_id"><?php foreach ($srvs as $s) echo '<option value="' . $s['id'] . '">' . h(trim($s['flag'] . ' ' . $s['title'])) . ' — ' . fa_num($s['cnt']) . ' کانفیگ</option>'; ?></select></label>
    <label>حجم هدیه (گیگ)<input name="volume" inputmode="numeric" value="0" dir="ltr"></label>
    <label>روز هدیه<input name="day" inputmode="numeric" value="0" dir="ltr"></label>
    <div class="full btn-row"><button class="btn primary" data-ask="هدیه برای همه کاربران این سرور ارسال شود؟">ارسال هدیه</button></div>
  </form>
  <?php else: ?><p class="muted">اول از بخش <a href="servers.php">سرورها</a> یک سرور اضافه کنید.</p><?php endif; ?>
</section>
</section>

<?php if ($rows): ?>
<section class="card table-card mt">
  <table class="table">
    <thead><tr><th>سرور</th><th>حجم</th><th>روز</th><th>پیشرفت</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $g): [$n, $cnt] = $names[$g['server_id']] ?? ['—', 0]; $done = min($cnt, (int)$g['offset']); ?>
      <tr>
        <td><?= h($n) ?></td><td><?= fa_num($g['volume']) ?> گیگ</td><td><?= fa_num($g['day']) ?> روز</td>
        <td style="min-width:160px"><div class="bar"><i class="ok" style="width:<?= $cnt ? round(100 * $done / $cnt) : 0 ?>%"></i></div><span class="muted small"><?= fa_num($done) ?> از <?= fa_num($cnt) ?></span></td>
        <td><div class="iacts"><?= icon_btn('delete', $g['id'], 'trash', 'لغو هدیه', 'danger', 'هدیه لغو شود؟') ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
</main>
<?php page_foot();
