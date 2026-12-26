<?php
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    $id = post_int('id');
    if ($a === 'save') {
        $title = post_str('title', 100); $link = post_str('link', 250);
        if ($title === '' || !preg_match('#^https?://#i', $link)) throw new RuntimeException('نام و لینک کامل (با https) را وارد کنید.');
        if ($id) q("UPDATE needed_sofwares SET title=?, link=? WHERE id=?", 'ssi', $title, $link, $id);
        else q("INSERT INTO needed_sofwares (title, link, status) VALUES (?,?,1)", 'ss', $title, $link);
        flash('ok', 'ذخیره شد.');
    } elseif ($a === 'toggle') {
        q("UPDATE needed_sofwares SET status = IF(status=1,0,1) WHERE id=?", 'i', $id);
        flash('ok', 'وضعیت تغییر کرد.');
    } elseif ($a === 'delete') {
        q("DELETE FROM needed_sofwares WHERE id=?", 'i', $id);
        flash('ok', 'حذف شد.');
    }
});

$rows = q("SELECT * FROM needed_sofwares ORDER BY id");
page_head('نرم‌افزارها');
?>
<main class="wrap">
<div class="toolbar-row">
  <span class="muted">لینک برنامه‌های اتصال که در ربات به کاربران نمایش داده می‌شود.</span>
  <span class="push"></span>
  <button class="btn primary" type="button" onclick='editRow("dlgApp",{"id":0,"title":"","link":""})'>+ افزودن</button>
</div>
<?php if ($rows): ?>
<section class="bot-grid">
  <?php foreach ($rows as $r): ?>
  <article class="card">
    <div class="bot-head">
      <div class="who"><span class="avatar"><?= svg(ICONS['app'], 18) ?></span><div><b class="uname"><?= h($r['title']) ?></b><div class="muted small mono" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= h($r['link']) ?></div></div></div>
      <span class="pill-badge <?= $r['status'] ? 'on' : 'off' ?>"><?= $r['status'] ? 'نمایش' : 'مخفی' ?></span>
    </div>
    <div class="cfoot">
      <button class="btn primary sm" type="button" onclick='editRow("dlgApp",<?= json_encode(['id' => $r['id'], 'title' => $r['title'], 'link' => $r['link']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>)'><?= svg(ICONS['edit'], 15) ?> ویرایش</button>
      <div class="tgl-mini"><?= toggle_form('toggle', $r['id'], $r['status'], 'نمایش') ?></div>
      <?= more_menu([menu_item('delete', $r['id'], 'حذف نرم‌افزار', 'danger', 'حذف شود؟')]) ?>
    </div>
  </article>
  <?php endforeach; ?>
</section>
<?php else: ?>
  <?= empty_state('هنوز برنامه‌ای اضافه نکرده‌اید؛ مثلاً v2rayNG برای اندروید یا Streisand برای آیفون.', '+ افزودن', 'dlgApp') ?>
<?php endif; ?>
</main>
<dialog class="sheet mini" id="dlgApp">
  <form method="post" class="mini-body">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0">
    <h3>نرم‌افزار</h3>
    <label>نام<input name="title" required placeholder="v2rayNG (اندروید)"></label>
    <label>لینک دانلود<input name="link" required dir="ltr" placeholder="https://…"></label>
    <div class="btn-row"><button class="btn primary">ذخیره</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<?php page_foot();
