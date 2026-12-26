<?php
/** Support tickets: read the conversation, answer it from the web, close it; ticket categories. */
require __DIR__ . '/includ/ui.php';

const TK_STATE = [0 => ['warn', 'جدید'], 1 => ['on', 'پاسخ داده شده'], 2 => ['', 'بسته']];

handle_post(function ($a) {
    if ($a === 'reply' || $a === 'close' || $a === 'reopen') {
        $id = post_int('id');
        $t = q1("SELECT * FROM chats WHERE id=?", 'i', $id);
        if (!$t) throw new RuntimeException('تیکت پیدا نشد.');
        if ($a === 'reply') {
            $text = post_str('text', 3500);
            if ($text === '') throw new RuntimeException('متن پاسخ خالی است.');
            $kb = json_encode(['inline_keyboard' => [[['text' => 'پاسخ به تیکت 📝', 'callback_data' => "replySupport_$id"], ['text' => 'بستن تیکت 🗳', 'callback_data' => "closeTicket_$id"]]]], JSON_UNESCAPED_UNICODE);
            $r = bot_api('sendMessage', ['chat_id' => $t['user_id'], 'text' => '📩 <b>' . htmlspecialchars($t['title']) . '</b> · <i>' . htmlspecialchars($t['category']) . "</i>\n\n" . htmlspecialchars($text), 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
            if (empty($r['ok'])) throw new RuntimeException('پاسخ به کاربر نرسید: ' . ($r['description'] ?? 'کاربر ربات را بسته است'));
            q("INSERT INTO chats_info (chat_id, sent_date, msg_type, text) VALUES (?, ?, 'ADMIN', ?)", 'iis', $id, time(), $text);
            q("UPDATE chats SET state=1 WHERE id=?", 'i', $id);
            if (!empty($_POST['close'])) q("UPDATE chats SET state=2 WHERE id=?", 'i', $id);
            flash('ok', 'پاسخ برای کاربر ارسال شد.');
        } elseif ($a === 'close') {
            q("UPDATE chats SET state=2 WHERE id=?", 'i', $id);
            bot_api('sendMessage', ['chat_id' => $t['user_id'], 'text' => '🗳 تیکت «' . $t['title'] . '» بسته شد.']);
            flash('ok', 'تیکت بسته شد.');
        } else {
            q("UPDATE chats SET state=1 WHERE id=?", 'i', $id);
            flash('ok', 'تیکت دوباره باز شد.');
        }
        back('t=' . $id);
    } elseif ($a === 'cat_add') {
        $n = post_str('name', 60);
        if ($n === '') throw new RuntimeException('نام دسته را بنویسید.');
        q("INSERT INTO setting (type, value) VALUES ('TICKETS_CATEGORY', ?)", 's', $n);
        flash('ok', 'دسته اضافه شد.');
        back('tab=cats');
    } elseif ($a === 'cat_del') {
        q("DELETE FROM setting WHERE id=? AND type='TICKETS_CATEGORY'", 'i', post_int('id'));
        flash('ok', 'دسته حذف شد.');
        back('tab=cats');
    }
});

$tab = $_GET['tab'] ?? 'list';
$f = $_GET['f'] ?? 'open';
$tid = (int)($_GET['t'] ?? 0);
page_head('تیکت‌ها');
?>
<main class="wrap">
<?= tabs_bar(['list' => 'لیست تیکت‌ها', 'cats' => 'دسته‌بندی‌ها'], $tab === 'cats' ? 'cats' : 'list') ?>
<?php if ($tab === 'cats'):
    $cats = q("SELECT id, value FROM setting WHERE type='TICKETS_CATEGORY' ORDER BY id"); ?>
<section class="two">
  <form class="card" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cat_add">
    <?= card_h('دسته جدید', 'کاربر هنگام ثبت تیکت یکی از این دسته‌ها را انتخاب می‌کند.') ?>
    <label>نام دسته<input name="name" required placeholder="مثلاً مشکل اتصال"></label>
    <div class="btn-row mt"><button class="btn primary"><?= svg(ICONS['plus'], 16) ?> افزودن</button></div>
  </form>
  <section class="card">
    <?= card_h('دسته‌های فعلی') ?>
    <?php if ($cats): ?><div class="list-rows"><?php foreach ($cats as $c): ?>
      <div class="lrow"><b><?= h($c['value']) ?></b><?= icon_btn('cat_del', $c['id'], 'trash', 'حذف', 'danger', 'این دسته حذف شود؟') ?></div>
    <?php endforeach; ?></div><?php else: ?><p class="muted">هنوز دسته‌ای نساخته‌اید.</p><?php endif; ?>
  </section>
</section>
<?php elseif ($tid && ($t = q1("SELECT c.*, u.name, u.username FROM chats c LEFT JOIN users u ON u.userid=c.user_id WHERE c.id=?", 'i', $tid))):
    $msgs = q("SELECT * FROM chats_info WHERE chat_id=? ORDER BY id", 'i', $tid);
    [$tone, $label] = TK_STATE[(int)$t['state']] ?? TK_STATE[0]; ?>
<a class="btn ghost sm" href="tickets.php?f=<?= h($f) ?>">→ بازگشت به لیست</a>
<section class="card mt">
  <div class="tk-head">
    <div><b class="tk-title"><?= h($t['title']) ?></b>
      <div class="muted small"><?= h($t['category']) ?> · <a href="user.php?id=<?= h($t['user_id']) ?>"><?= h($t['name'] ?: $t['user_id']) ?></a> · <?= jd($t['create_date'], 'Y/m/d H:i') ?></div></div>
    <span class="pill-badge <?= $tone ?>"><?= $label ?></span>
  </div>
  <div class="tk-thread">
  <?php foreach ($msgs as $m): $isAdm = $m['msg_type'] === 'ADMIN'; $j = json_decode($m['text'], true);
      $txt = is_array($j) ? (($j['caption'] ?? '') !== '' ? $j['caption'] : '') : stripslashes($m['text']); ?>
    <div class="tk-msg <?= $isAdm ? 'adm' : 'usr' ?>">
      <div class="tk-bub"><?php if (is_array($j)): ?><span class="pill-badge">📷 عکس (در ربات قابل مشاهده است)</span><br><?php endif; ?><?= nl2br(h($txt)) ?></div>
      <small><?= $isAdm ? 'پشتیبانی' : 'کاربر' ?> · <?= jd($m['sent_date'], 'Y/m/d H:i') ?></small>
    </div>
  <?php endforeach; ?>
  </div>
  <?php if ((int)$t['state'] !== 2): ?>
  <form method="post" class="tk-reply"><?= csrf_field() ?><input type="hidden" name="action" value="reply"><input type="hidden" name="id" value="<?= $tid ?>">
    <textarea name="text" rows="3" required placeholder="پاسخ خود را بنویسید…"></textarea>
    <div class="btn-row">
      <button class="btn primary"><?= svg(ICONS['send'], 16) ?> ارسال پاسخ</button>
      <button class="btn ghost" name="close" value="1">ارسال و بستن تیکت</button>
    </div>
  </form>
  <div class="iacts mt" style="justify-content:flex-start"><?= row_btn('close', $tid, 'بستن تیکت بدون پاسخ', 'danger', 'تیکت بسته شود؟') ?></div>
  <?php else: ?>
  <div class="iacts mt" style="justify-content:flex-start"><?= row_btn('reopen', $tid, 'باز کردن دوباره', 'ghost') ?></div>
  <?php endif; ?>
</section>
<?php else:
    $cond = ['open' => 'c.state IN (0,1)', 'new' => 'c.state=0', 'closed' => 'c.state=2', 'all' => '1'][$f] ?? 'c.state IN (0,1)';
    [$lim, $off, $page, $per] = pg_args(50);
    $total = (int)qv("SELECT COUNT(*) FROM chats c WHERE $cond");
    $rows = q("SELECT c.*, u.name, (SELECT text FROM chats_info i WHERE i.chat_id=c.id ORDER BY i.id DESC LIMIT 1) last, (SELECT COUNT(*) FROM chats_info i WHERE i.chat_id=c.id) cnt
               FROM chats c LEFT JOIN users u ON u.userid=c.user_id WHERE $cond ORDER BY c.state=0 DESC, c.id DESC LIMIT $lim OFFSET $off");
    $newN = (int)qv("SELECT COUNT(*) FROM chats WHERE state=0"); ?>
<nav class="chips-f">
  <?php foreach (['open' => 'باز', 'new' => 'جدید' . ($newN ? ' (' . fa_num($newN) . ')' : ''), 'closed' => 'بسته', 'all' => 'همه'] as $k => $l): ?>
    <a class="<?= $f === $k ? 'on' : '' ?>" href="?f=<?= $k ?>"><?= $l ?></a>
  <?php endforeach; ?>
</nav>
<section class="card table-card">
  <?= pager_bar($total, $per, $page, ['f' => $f]) ?>
  <?php if ($rows): ?><div class="tk-list">
  <?php foreach ($rows as $r): [$tone, $label] = TK_STATE[(int)$r['state']] ?? TK_STATE[0];
      $last = json_decode((string)$r['last'], true); $last = is_array($last) ? '📷 عکس' : stripslashes((string)$r['last']); ?>
    <a class="tk-item" href="?t=<?= (int)$r['id'] ?>&amp;f=<?= h($f) ?>">
      <span class="pill-badge <?= $tone ?>"><?= $label ?></span>
      <div class="tk-b"><b><?= h($r['title']) ?></b> <span class="muted small"><?= h($r['category']) ?></span>
        <p class="muted small"><?= h(mb_strimwidth($last, 0, 140, '…')) ?></p></div>
      <div class="tk-m"><span><?= h($r['name'] ?: $r['user_id']) ?></span><small class="muted"><?= jd($r['create_date'], 'Y/m/d H:i') ?> · <?= fa_num($r['cnt']) ?> پیام</small></div>
    </a>
  <?php endforeach; ?></div>
  <?php else: ?><p class="muted empty">تیکتی در این بخش نیست.</p><?php endif; ?>
</section>
<?php endif; ?>
</main>
<?php page_foot();
