<?php
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    $table = ($_POST['kind'] ?? '') === 'day' ? 'increase_day' : 'increase_plan';
    if ($a === 'add') {
        $v = post_num('volume'); $price = post_int('price');
        if ($v <= 0) throw new RuntimeException($table === 'increase_day' ? 'تعداد روز را وارد کنید.' : 'حجم را وارد کنید.');
        q("INSERT INTO `$table` (volume, price) VALUES (?, ?)", 'di', $v, $price);
        flash('ok', 'ذخیره شد.');
    } elseif ($a === 'delete') {
        q("DELETE FROM `$table` WHERE id=?", 'i', post_int('id'));
        flash('ok', 'حذف شد.');
    }
});

$vol = q("SELECT * FROM increase_plan ORDER BY volume");
$day = q("SELECT * FROM increase_day ORDER BY volume");

page_head('حجم و زمان اضافه');
?>
<main class="wrap">
<p class="muted" style="margin-bottom:14px">این بسته‌ها را کاربران برای افزایش حجم یا تمدید زمان کانفیگ فعلی خود از ربات می‌خرند.</p>
<div class="dash-grid">
  <?php foreach ([['volume', 'بسته‌های افزایش حجم', $vol, 'گیگ', 'حجم (گیگ)'], ['day', 'بسته‌های افزایش زمان', $day, 'روز', 'تعداد روز']] as [$kind, $title, $list, $unit, $lbl]): ?>
  <section class="card">
    <div class="section-head"><h2><?= $title ?></h2></div>
    <?php if ($list): ?>
      <ul class="list">
      <?php foreach ($list as $r): ?>
        <li><b><?= fa_num($r['volume'] + 0) ?> <?= $unit ?></b><span class="muted small push"><?= money($r['price']) ?> تومان</span>
          <?= icon_btn('delete', $r['id'], 'trash', 'حذف', 'danger', 'حذف شود؟', ['kind' => $kind === 'day' ? 'day' : 'vol']) ?></li>
      <?php endforeach; ?>
      </ul>
    <?php else: ?><p class="muted">هنوز بسته‌ای تعریف نشده.</p><?php endif; ?>
    <form method="post" class="inline-form" style="margin-top:12px">
      <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="kind" value="<?= $kind === 'day' ? 'day' : 'vol' ?>">
      <input name="volume" required inputmode="decimal" placeholder="<?= $lbl ?>" class="w-sm" style="flex:0 0 120px">
      <input name="price" required inputmode="numeric" dir="ltr" placeholder="قیمت (تومان)" oninput="fmtMoney(this)">
      <button class="btn primary">افزودن</button>
    </form>
  </section>
  <?php endforeach; ?>
</div>
</main>
<?php page_foot();
