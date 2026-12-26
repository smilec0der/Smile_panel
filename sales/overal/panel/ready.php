<?php
/** Ready configs: plans with a stock of pre-made configs; the bot sells one per purchase from the wallet. */
require __DIR__ . '/includ/ui.php';

q("CREATE TABLE IF NOT EXISTS `ov_ready_plans` (`id` int NOT NULL AUTO_INCREMENT, `title` varchar(100) NOT NULL, `price` int NOT NULL DEFAULT 0, `note` varchar(500) NOT NULL DEFAULT '', `active` tinyint NOT NULL DEFAULT 1, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4");
q("CREATE TABLE IF NOT EXISTS `ov_ready_items` (`id` int NOT NULL AUTO_INCREMENT, `plan_id` int NOT NULL, `config` text NOT NULL, `sold_to` varchar(32) DEFAULT NULL, `sold_at` int DEFAULT NULL, PRIMARY KEY (`id`), KEY `plan` (`plan_id`, `sold_to`)) DEFAULT CHARSET=utf8mb4");

$view = (int)($_GET['id'] ?? 0);
handle_post(function ($a) use ($view) {
    $id = post_int('id');
    if ($a === 'save') {
        $title = post_str('title', 100); $price = post_int('price'); $note = post_str('note', 500);
        if ($title === '') throw new RuntimeException('نام پلن را بنویسید.');
        if ($price < 0) throw new RuntimeException('قیمت درست نیست.');
        if ($id > 0) q("UPDATE ov_ready_plans SET title=?, price=?, note=? WHERE id=?", 'sisi', $title, $price, $note, $id);
        else q("INSERT INTO ov_ready_plans (title, price, note) VALUES (?, ?, ?)", 'sis', $title, $price, $note);
        flash('ok', 'پلن ذخیره شد.');
    } elseif ($a === 'toggle') {
        q("UPDATE ov_ready_plans SET active=1-active WHERE id=?", 'i', $id);
    } elseif ($a === 'del') {
        q("DELETE FROM ov_ready_items WHERE plan_id=? AND sold_to IS NULL", 'i', $id);
        q("DELETE FROM ov_ready_plans WHERE id=?", 'i', $id);
        flash('ok', 'پلن و موجودی فروخته‌نشده‌اش حذف شد.');
    } elseif ($a === 'add') {
        $text = (string)($_POST['configs'] ?? '');
        if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            if ($_FILES['file']['size'] > 2 * 1048576) throw new RuntimeException('فایل حداکثر ۲ مگابایت.');
            $text .= "\n" . file_get_contents($_FILES['file']['tmp_name']);
        }
        if (!q1("SELECT id FROM ov_ready_plans WHERE id=?", 'i', $id)) throw new RuntimeException('پلن پیدا نشد.');
        $n = 0;
        foreach (preg_split('/\R/u', $text) as $ln) {
            $ln = trim($ln, " \t\xEF\xBB\xBF");
            if ($ln === '' || mb_strlen($ln) > 6000) continue;
            q("INSERT INTO ov_ready_items (plan_id, config) VALUES (?, ?)", 'is', $id, $ln); $n++;
        }
        if (!$n) throw new RuntimeException('کانفیگی پیدا نشد. هر کانفیگ را در یک خط بنویسید.');
        flash('ok', fa_num($n) . ' کانفیگ به موجودی اضافه شد.');
    } elseif ($a === 'delitem') {
        q("DELETE FROM ov_ready_items WHERE id=? AND sold_to IS NULL", 'i', $id);
        flash('ok', 'کانفیگ حذف شد.');
    }
}, $view ? 'id=' . $view : '');

$plans = q("SELECT p.*, (SELECT COUNT(*) FROM ov_ready_items i WHERE i.plan_id=p.id AND i.sold_to IS NULL) stock,
                  (SELECT COUNT(*) FROM ov_ready_items i WHERE i.plan_id=p.id AND i.sold_to IS NOT NULL) sold FROM ov_ready_plans p ORDER BY p.id");
$on = (bot_states()['readyState'] ?? 'off') === 'on';
page_head('کانفیگ آماده');
?>
<main class="wrap">
<?php if (!$on): ?><div class="flash error">فروش کانفیگ آماده در ربات خاموش است. از <a href="flags.php?tab=4">وضعیت دکمه‌ها</a> روشنش کنید تا دکمه «⚡️ کانفیگ آماده» در منو بیاید.</div><?php endif; ?>
<p class="muted small">کانفیگ‌هایی را که از قبل ساخته‌اید (از هر پنل یا سروری) اینجا بارگذاری کنید. کاربر با کیف پول می‌خرد و یکی از موجودی، فوراً برایش ارسال می‌شود.</p>
<div class="toolbar-row"><button class="btn primary" type="button" onclick='editRow("dlgPlan",{id:0,title:"",price:"",note:""})'><?= svg(ICONS['plus'], 16) ?> پلن جدید</button></div>
<?php if ($plans): ?>
<section class="gw-grid">
<?php foreach ($plans as $p): ?>
  <article class="card">
    <div class="bot-head"><div class="who"><span class="avatar"><?= svg(ICONS['box'], 18) ?></span><div><b class="uname"><?= h($p['title']) ?></b>
      <div class="muted small"><?= money($p['price']) ?> تومان</div></div></div>
      <div class="tgl-mini"><?= toggle_form('toggle', $p['id'], $p['active'], 'فروش') ?></div></div>
    <div class="srv-pills"><span class="pill-badge <?= $p['stock'] ? 'on' : 'off' ?>">موجودی: <?= fa_num($p['stock']) ?></span><span class="pill-badge">فروخته: <?= fa_num($p['sold']) ?></span></div>
    <?php if ($p['note'] !== ''): ?><p class="muted small"><?= h($p['note']) ?></p><?php endif; ?>
    <div class="cfoot">
      <button class="btn primary sm" type="button" onclick='editRow("dlgAdd",{id:<?= (int)$p['id'] ?>,configs:""})'><?= svg(ICONS['plus'], 15) ?> افزودن کانفیگ</button>
      <a class="btn ghost sm" href="?id=<?= (int)$p['id'] ?>"><?= svg(ICONS['eye'], 15) ?> لیست</a>
      <?= more_menu([
          '<button type="button" onclick=\'editRow("dlgPlan",' . h(json_encode(['id' => (int)$p['id'], 'title' => $p['title'], 'price' => (int)$p['price'], 'note' => $p['note']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS)) . ')\'>ویرایش پلن</button>',
          menu_item('del', $p['id'], 'حذف پلن', 'danger', 'پلن و کانفیگ‌های فروخته‌نشده حذف شود؟')]) ?>
    </div>
  </article>
<?php endforeach; ?>
</section>
<?php else: ?>
  <?= empty_state('هنوز پلنی برای کانفیگ آماده نساخته‌اید. یک پلن بسازید، بعد کانفیگ‌ها را خط به خط اضافه کنید.', '+ پلن جدید', 'dlgPlan') ?>
<?php endif; ?>

<?php if ($view && ($vp = q1("SELECT * FROM ov_ready_plans WHERE id=?", 'i', $view))):
    $items = q("SELECT * FROM ov_ready_items WHERE plan_id=? ORDER BY sold_to IS NULL DESC, id DESC LIMIT 300", 'i', $view); ?>
<section class="card mt">
  <?= card_h('کانفیگ‌های «' . h($vp['title']) . '»', 'حداکثر ۳۰۰ مورد آخر') ?>
  <div class="list-rows">
  <?php foreach ($items as $it): ?>
    <div class="lrow"><div class="mono small" style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;direction:ltr"><?= h(mb_substr($it['config'], 0, 90)) ?></div>
      <div class="iacts"><?php if ($it['sold_to']): ?><a class="pill-badge" href="user.php?id=<?= h($it['sold_to']) ?>">فروخته به <?= h($it['sold_to']) ?></a>
        <?php else: ?><span class="pill-badge on">موجود</span><?= icon_btn('delitem', $it['id'], 'trash', 'حذف', 'danger', 'این کانفیگ حذف شود؟') ?><?php endif; ?></div></div>
  <?php endforeach; ?>
  <?php if (!$items): ?><p class="muted small">خالی است.</p><?php endif; ?>
  </div>
</section>
<?php endif; ?>
</main>
<dialog class="sheet mini" id="dlgPlan"><form method="post" class="mini-body">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0">
  <h3>پلن کانفیگ آماده</h3>
  <label>نام پلن<input name="title" required placeholder="مثلاً ۳۰ گیگ یک‌ماهه"></label>
  <label>قیمت (تومان)<input name="price" required inputmode="numeric" dir="ltr"></label>
  <label>توضیح برای کاربر (اختیاری)<textarea name="note" rows="3"></textarea></label>
  <div class="btn-row"><button class="btn primary">ذخیره</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
</form></dialog>
<dialog class="sheet mini" id="dlgAdd"><form method="post" class="mini-body" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="id" value="0">
  <h3>افزودن کانفیگ</h3>
  <label>هر کانفیگ در یک خط<textarea name="configs" rows="8" dir="ltr" placeholder="vless://...&#10;vmess://..."></textarea></label>
  <label>یا فایل txt (هر خط یک کانفیگ)<input type="file" name="file" accept=".txt,text/plain"></label>
  <div class="btn-row"><button class="btn primary">افزودن به موجودی</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
</form></dialog>
<?php page_foot();
