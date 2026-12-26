<?php
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    $id = post_int('id');
    if ($a === 'save') {
        $title = post_str('title', 50);
        if ($title === '') throw new RuntimeException('نام دسته را وارد کنید.');
        if ($id) q("UPDATE server_categories SET title=? WHERE id=?", 'si', $title, $id);
        else q("INSERT INTO server_categories (server_id, title, parent, step, active) VALUES ('0', ?, 0, 4, 1)", 's', $title);
        flash('ok', 'دسته ذخیره شد.');
    } elseif ($a === 'toggle') {
        q("UPDATE server_categories SET active = IF(active=1,0,1) WHERE id=?", 'i', $id);
        flash('ok', 'وضعیت دسته تغییر کرد.');
    } elseif ($a === 'delete') {
        $n = (int)qv("SELECT COUNT(*) FROM server_plans WHERE catid=? AND active=1", 'i', $id);
        if ($n) throw new RuntimeException("این دسته {$n} پلن فعال دارد؛ اول پلن‌هایش را حذف یا جابه‌جا کنید.");
        q("DELETE FROM server_categories WHERE id=?", 'i', $id);
        flash('ok', 'دسته حذف شد.');
    }
});

$rows = q("SELECT c.*, (SELECT COUNT(*) FROM server_plans p WHERE p.catid=c.id AND p.active=1) plans FROM server_categories c WHERE c.parent=0 AND c.title<>'' ORDER BY c.id");

page_head('دسته‌بندی‌ها');
?>
<main class="wrap">
<div class="toolbar-row">
  <span class="muted">دسته‌ها در منوی خرید ربات به کاربران نمایش داده می‌شوند.</span>
  <span class="push"></span>
  <button class="btn primary" type="button" onclick='editRow("dlgCat",{"id":0,"title":""})'>+ دسته جدید</button>
</div>
<?php if ($rows): ?>
<section class="bot-grid">
  <?php foreach ($rows as $c): ?>
  <article class="card">
    <div class="bot-head">
      <div class="who"><span class="avatar"><?= svg(ICONS['cat'], 18) ?></span><div><b class="uname"><?= h($c['title']) ?></b><div class="muted small"><?= fa_num($c['plans']) ?> پلن فعال</div></div></div>
      <span class="pill-badge <?= $c['active'] ? 'on' : 'off' ?>"><?= $c['active'] ? 'فعال' : 'غیرفعال' ?></span>
    </div>
    <div class="cfoot">
      <button class="btn primary sm" type="button" onclick='editRow("dlgCat",<?= json_encode(['id' => $c['id'], 'title' => $c['title']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>)'><?= svg(ICONS['edit'], 15) ?> ویرایش</button>
      <a class="btn ghost sm" href="plans.php?cat=<?= $c['id'] ?>">پلن‌ها</a>
      <div class="tgl-mini"><?= toggle_form('toggle', $c['id'], $c['active'], 'فعال') ?></div>
      <?= more_menu([menu_item('delete', $c['id'], 'حذف دسته', 'danger', 'دسته حذف شود؟')]) ?>
    </div>
  </article>
  <?php endforeach; ?>
</section>
<?php else: ?>
  <?= empty_state('هنوز دسته‌ای نساخته‌اید. مثلاً «ماهانه»، «سه ماهه» یا «نامحدود».', '+ دسته جدید', 'dlgCat') ?>
<?php endif; ?>
</main>
<dialog class="sheet mini" id="dlgCat">
  <form method="post" class="mini-body">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0">
    <h3>دسته‌بندی</h3>
    <label>نام دسته<input name="title" required maxlength="50" placeholder="مثلاً ماهانه"></label>
    <div class="btn-row"><button class="btn primary">ذخیره</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<?php page_foot();
