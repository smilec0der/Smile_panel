<?php
/** v60: in-app support chat — conversations with app users, quick (canned) replies. */
require __DIR__ . '/includ/app_ui.php';

handle_post(function ($a) {
    if ($a === 'reply') {
        $id = post_int('acc'); $t = trim((string)($_POST['text'] ?? ''));
        if ($t === '') throw new RuntimeException('متن پاسخ را بنویسید.');
        q("INSERT INTO app_chat (account_id, admin, text, created) VALUES (?,1,?,?)", 'isi', $id, mb_substr($t, 0, 2000), time());
        q("UPDATE app_chat SET seen=1 WHERE account_id=? AND admin=0", 'i', $id);
    } elseif ($a === 'cfg') {
        app_cfg_put(['chat_on' => !empty($_POST['chat_on']) ? 1 : 0, 'canned' => mb_substr((string)($_POST['canned'] ?? ''), 0, 3000)]);
        flash('ok', 'ذخیره شد.');
    } elseif ($a === 'clear') { q("DELETE FROM app_chat WHERE account_id=?", 'i', post_int('acc')); flash('ok', 'گفتگو پاک شد.'); }
}, http_build_query(array_intersect_key($_GET, ['acc' => 1])));

$c = app_cfg();
$convs = q("SELECT a.id, a.username, a.note, MAX(m.id) last, SUM(m.admin=0 AND m.seen=0) unread, MAX(m.created) t
    FROM app_chat m JOIN app_accounts a ON a.id=m.account_id GROUP BY a.id, a.username, a.note ORDER BY last DESC LIMIT 100");
$cur = (int)($_GET['acc'] ?? ($convs[0]['id'] ?? 0));
$msgs = $cur ? q("SELECT * FROM app_chat WHERE account_id=? ORDER BY id DESC LIMIT 200", 'i', $cur) : [];
$msgs = array_reverse($msgs);
if ($cur) q("UPDATE app_chat SET seen=1 WHERE account_id=? AND admin=0", 'i', $cur);
$acc = $cur ? q1("SELECT a.*, o.remark FROM app_accounts a LEFT JOIN orders_list o ON o.id=a.order_id WHERE a.id=?", 'i', $cur) : null;
$canned = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)$c['canned']))));
app_head('پشتیبانی آنلاین');
?>
<style>
.sp-grid{display:grid;grid-template-columns:280px minmax(0,1fr);gap:16px}@media(max-width:860px){.sp-grid{grid-template-columns:1fr}}
.sp-list a{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:12px;text-decoration:none;color:var(--text);border:1px solid transparent}
.sp-list a.on{border-color:var(--app-a);background:color-mix(in srgb,var(--app-a) 12%,transparent)}
.sp-msgs{display:flex;flex-direction:column;gap:8px;max-height:56vh;overflow:auto;padding:4px}
.sp-m{max-width:78%;padding:10px 13px;border-radius:16px;white-space:pre-wrap;line-height:1.8;font-size:14px}
.sp-m small{display:block;opacity:.6;font-size:11px;margin-top:2px}
.sp-m.u{align-self:flex-start;background:var(--panel2);border-bottom-right-radius:4px}
.sp-m.a{align-self:flex-end;background:linear-gradient(135deg,var(--app-a),color-mix(in srgb,var(--app-a) 60%,var(--app-b)));color:#fff;border-bottom-left-radius:4px}
[dir=ltr] .sp-m.u{align-self:flex-start}
.sp-canned{display:flex;gap:6px;flex-wrap:wrap;margin:10px 0}.sp-canned button{border:1px solid var(--line);background:transparent;color:var(--text);border-radius:99px;padding:5px 11px;cursor:pointer;font:inherit;font-size:12px}
</style>
<main class="wrap">
<div class="sp-grid">
<section class="card sp-list">
  <div class="section-head"><h2>گفتگوها</h2></div>
  <?php foreach ($convs as $v): ?><a class="<?= (int)$v['id'] === $cur ? 'on' : '' ?>" href="?acc=<?= (int)$v['id'] ?>"><span class="app-logo" style="width:34px;height:34px;font-size:14px;border-radius:11px;animation:none"><?= h(mb_strtoupper(mb_substr($v['username'], 0, 1))) ?></span>
    <div style="flex:1;min-width:0"><b dir="ltr"><?= h($v['username']) ?></b><div class="muted small"><?= app_ago($v['t']) ?></div></div><?php if ((int)$v['unread']): ?><span class="app-tag warn"><?= fa_num($v['unread']) ?></span><?php endif; ?></a><?php endforeach; ?>
  <?php if (!$convs): ?><p class="muted small">هنوز پیامی از برنامه نیامده.</p><?php endif; ?>
</section>
<section class="card">
  <?php if ($acc): ?>
  <div class="section-head"><h2 dir="ltr"><?= h($acc['username']) ?></h2><span class="muted small"><?= h($acc['remark'] ?? '') ?></span>
    <form method="post" data-confirm="کل این گفتگو پاک شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="clear"><input type="hidden" name="acc" value="<?= $cur ?>"><button class="btn ghost sm danger">پاک کردن</button></form></div>
  <div class="sp-msgs" id="spM"><?php foreach ($msgs as $m): ?><div class="sp-m <?= $m['admin'] ? 'a' : 'u' ?>"><?= h($m['text']) ?><small><?= jd($m['created'], 'H:i — Y/m/d') ?></small></div><?php endforeach; ?></div>
  <form method="post" id="spF"><?= csrf_field() ?><input type="hidden" name="action" value="reply"><input type="hidden" name="acc" value="<?= $cur ?>">
    <?php if ($canned): ?><div class="sp-canned"><?php foreach ($canned as $cn): ?><button type="button" onclick="var t=document.getElementById('spT');t.value=(t.value?t.value+'\n':'')+this.textContent;t.focus()"><?= h($cn) ?></button><?php endforeach; ?></div><?php endif; ?>
    <div class="app-row"><textarea name="text" id="spT" rows="2" style="flex:1" placeholder="پاسخ…" required></textarea><button class="btn primary">ارسال</button></div></form>
  <script>var m=document.getElementById('spM');m.scrollTop=m.scrollHeight;setTimeout(function(){if(!document.getElementById('spT').value)location.reload()},20000);</script>
  <?php else: ?><p class="muted">گفتگویی انتخاب نشده.</p><?php endif; ?>
</section>
</div>
<section class="card" style="margin-top:16px"><div class="section-head"><h2>تنظیمات پشتیبانی</h2><span class="muted small">پیام اول هر گفتگو در تلگرام هم برای شما فرستاده می‌شود</span></div>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="cfg">
    <label class="check full"><input type="checkbox" name="chat_on" value="1" <?= $c['chat_on'] ? 'checked' : '' ?>> پشتیبانی آنلاین داخل برنامه روشن باشد</label>
    <label class="full">پاسخ‌های آماده (هر خط یکی)<textarea name="canned" rows="4"><?= h($c['canned']) ?></textarea></label>
    <div class="full"><button class="btn primary sm">ذخیره</button></div></form></section>
</main>
<?php app_foot();
