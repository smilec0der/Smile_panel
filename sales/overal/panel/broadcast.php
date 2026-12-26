<?php
/** Message to every user (sent in the background by the bot), optional link button and pin; remove pins from everyone. */
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    if ($a === 'send') {
        $html = trim((string)($_POST['html'] ?? ''));
        if ($html === '') throw new RuntimeException('متن پیام خالی است.');
        if (mb_strlen($html) > 4000) throw new RuntimeException('متن پیام حداکثر ۴۰۰۰ حرف می‌تواند باشد.');
        $bt = post_str('btn_text', 60); $bu = post_str('btn_url', 500);
        if (($bt === '') !== ($bu === '')) throw new RuntimeException('برای دکمه هم متن و هم لینک را وارد کنید (یا هر دو را خالی بگذارید).');
        if ($bu !== '' && !preg_match('~^(https?://|tg://)~i', $bu)) throw new RuntimeException('لینک دکمه باید با https:// شروع شود.');
        // check the HTML once on the owner before queueing
        global $admin;
        $test = bot_api('sendMessage', ['chat_id' => $admin, 'text' => "👁 پیش‌نمایش پیام همگانی:\n\n" . $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]);
        if (empty($test['ok'])) throw new RuntimeException('متن HTML معتبر نیست: ' . ($test['description'] ?? '') . ' — تگ‌ها را بررسی کنید.');
        $payload = json_encode(['html' => $html, 'btn_text' => $bt, 'btn_url' => $bu, 'pin' => !empty($_POST['pin'])], JSON_UNESCAPED_UNICODE);
        q("INSERT INTO send_list (type, text, state) VALUES ('webhtml', ?, 1)", 's', $payload);
        flash('ok', 'پیام در صف ارسال قرار گرفت. ربات هر دقیقه به چند ده نفر می‌فرستد و پایانش را به شما اطلاع می‌دهد.');
    } elseif ($a === 'unpin') {
        q("INSERT INTO send_list (type, state) VALUES ('unpinall', 1)");
        flash('ok', 'برداشتن پین برای همه کاربران در صف قرار گرفت.');
    } elseif ($a === 'cancel') {
        q("DELETE FROM send_list WHERE id=?", 'i', post_int('id'));
        flash('ok', 'ارسال متوقف شد.');
    }
});

$users = (int)qv("SELECT COUNT(*) FROM users WHERE step <> 'banned' OR step IS NULL");
$all = (int)qv("SELECT COUNT(*) FROM users");
$queue = q("SELECT id, type, offset, state, text FROM send_list ORDER BY id");
$names = ['webhtml' => 'پیام همگانی (وب)', 'text' => 'پیام متنی', 'unpinall' => 'برداشتن پین', 'forwardall' => 'فوروارد همگانی', 'photo' => 'عکس', 'video' => 'ویدیو', 'document' => 'فایل', 'music' => 'موزیک', 'voice' => 'ویس'];
page_head('پیام همگانی');
?>
<main class="wrap">
<?php if ($queue): ?>
<section class="card">
  <?= card_h('در حال ارسال', 'صفحه را می‌توانید ببندید؛ ارسال در پس‌زمینه ادامه دارد.') ?>
  <div class="list-rows">
  <?php foreach ($queue as $qq): $pc = $all ? min(100, round(100 * $qq['offset'] / $all)) : 0; ?>
    <div class="lrow"><div style="flex:1;min-width:0"><b><?= h($names[$qq['type']] ?? $qq['type']) ?></b>
      <div class="hbar" style="margin-top:6px"><div class="bar"><i class="ok" style="width:<?= $pc ?>%"></i></div></div>
      <small class="muted"><?= fa_num($qq['offset']) ?> از <?= fa_num($all) ?> نفر · <?= (int)$qq['state'] ? 'در صف' : 'منتظر تأیید در ربات' ?></small></div>
      <?= icon_btn('cancel', $qq['id'], 'trash', 'توقف ارسال', 'danger', 'ارسال متوقف شود؟') ?></div>
  <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<form class="card<?= $queue ? ' mt' : '' ?>" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="send">
  <?= card_h('پیام همگانی', 'گیرندگان: ' . fa_num($users) . ' کاربر (بدون مسدودها). یک نسخه پیش‌نمایش اول برای خود شما فرستاده می‌شود.') ?>
  <label>متن پیام (HTML مجاز است)
    <div class="bc-tools"><?php foreach (['b' => 'پررنگ', 'i' => 'کج', 'u' => 'زیرخط', 'code' => 'کد', 'tg-spoiler' => 'اسپویلر'] as $t => $l): ?><button type="button" class="chip-btn" onclick="wrapTag('<?= $t ?>')"><?= $l ?></button><?php endforeach; ?>
      <button type="button" class="chip-btn" onclick="wrapLink()">لینک</button></div>
    <textarea name="html" id="bcText" rows="8" required placeholder="سلام 👋&#10;<b>تخفیف ویژه</b> فقط امروز…"></textarea></label>
  <div class="form-grid mt">
    <label>متن دکمه (اختیاری)<input name="btn_text" placeholder="مثلاً ورود به کانال"></label>
    <label>لینک دکمه (اختیاری)<input name="btn_url" dir="ltr" placeholder="https://t.me/…"></label>
  </div>
  <label class="check mt"><input type="checkbox" name="pin" value="1"> 📌 بعد از ارسال، پیام برای همه پین شود</label>
  <div class="btn-row mt">
    <button class="btn primary" data-ask="پیام برای <?= fa_num($users) ?> کاربر فرستاده شود؟"><?= svg(ICONS['send'], 16) ?> ارسال همگانی</button>
  </div>
</form>
<form class="card mt" method="post" data-confirm="پین همه پیام‌های ربات برای همه کاربران برداشته شود؟">
  <?= csrf_field() ?><input type="hidden" name="action" value="unpin">
  <div class="lrow"><div><b>برداشتن پین از همه</b><p class="muted small">پیام‌های پین‌شده ربات در چت همه کاربران از حالت پین خارج می‌شوند.</p></div><button class="btn ghost">🔓 برداشتن پین</button></div>
</form>
</main>
<script>
function wrapTag(t){var a=document.getElementById('bcText'),s=a.selectionStart,e=a.selectionEnd,v=a.value;a.value=v.slice(0,s)+'<'+t+'>'+v.slice(s,e)+'</'+t+'>'+v.slice(e);a.focus();}
function wrapLink(){var u=prompt('آدرس لینک:','https://');if(!u)return;var a=document.getElementById('bcText'),s=a.selectionStart,e=a.selectionEnd,v=a.value;a.value=v.slice(0,s)+'<a href="'+u.replace(/"/g,'')+'">'+(v.slice(s,e)||'لینک')+'</a>'+v.slice(e);a.focus();}
</script>
<?php page_foot();
