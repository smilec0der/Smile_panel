<?php
require __DIR__ . '/includ/ui.php';

require_once __DIR__.'/../settings/catalog.php';
handle_post(function ($a) {
    $id = post_int('id');
    if ($a === 'save') {
        $title = post_str('title', 50);
        if ($title === '') throw new RuntimeException('نام دسته را وارد کنید.');
        $proto=post_str('proto',24);$days=post_int('days',0);
        if(($proto!=='' && !isset(SX_PROTOCOLS[$proto]))||$days<0||$days>3650)throw new RuntimeException('مدت یا پروتکل نامعتبر است.');
        $meta=compact('proto','days');
        if($id)foreach(q("SELECT days,smile_protocols,protocol FROM server_plans WHERE catid=? AND active=1",'i',$id) as $p)
            if(!sxValidPlan($meta,$p['smile_protocols']?:$p['protocol'],$p['days']))throw new RuntimeException('ابتدا پلن‌های ناسازگار با این مدت یا پروتکل را منتقل کنید.');
        if ($id) q("UPDATE server_categories SET title=? WHERE id=?", 'si', $title, $id);
        else q("INSERT INTO server_categories (server_id, title, parent, step, active) VALUES ('0', ?, 0, 4, 1)", 's', $title);
        if(!$id)$id=(int)$GLOBALS['conn']->insert_id;
        setting_set('sxcat_'.$id,json_encode($meta));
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
  <button class="btn primary" type="button" onclick='editRow("dlgCat",{"id":0,"title":"","days":30,"proto":"wg-c"})'>+ دسته جدید</button>
</div>
<?php if ($rows): ?>
<section class="bot-grid">
  <?php foreach ($rows as $c): $m=json_decode(setting_get('sxcat_'.$c['id'],'{}'),true)?:['days'=>0,'proto'=>''];$info=SX_PROTOCOLS[$m['proto']]??['خودکار','']; ?>
  <article class="card">
    <div class="bot-head">
      <div class="who"><span class="avatar"><?php if($info[1]): ?><img style="width:28px;height:28px;object-fit:contain" src="../assets/smile/<?= h($info[1]) ?>" alt=""><?php else: ?><?= svg(ICONS['cat'],18) ?><?php endif ?></span><div><b class="uname"><?= h($c['title']) ?></b><div class="muted small"><?= h($info[0]) ?> · <?= $m['days']?fa_num($m['days']).' روز':'طبق پلن' ?> · <?= fa_num($c['plans']) ?> پلن فعال</div></div></div>
      <span class="pill-badge <?= $c['active'] ? 'on' : 'off' ?>"><?= $c['active'] ? 'فعال' : 'غیرفعال' ?></span>
    </div>
    <div class="cfoot">
      <button class="btn primary sm" type="button" onclick='editRow("dlgCat",<?= json_encode($m+['id' => $c['id'], 'title' => $c['title']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>)'><?= svg(ICONS['edit'], 15) ?> ویرایش</button>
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
    <label>پروتکل اصلی<select name="proto" onchange="const pic=this.form.querySelector('img');pic.hidden=!this.selectedOptions[0].dataset.icon;if(!pic.hidden)pic.src='../assets/smile/'+this.selectedOptions[0].dataset.icon"><option value="">از روی پلن</option><?php foreach(SX_PROTOCOLS as $k=>$v): ?><option data-icon="<?= h($v[1]) ?>" value="<?= h($k) ?>"><?= h($v[0]) ?></option><?php endforeach ?></select><img hidden width="32" height="32" alt=""></label>
    <label>مدت به روز (صفر یعنی طبق پلن)<input name="days" type="number" min="0" max="3650" list="sxperiods" required></label>
    <datalist id="sxperiods"><option value="7">هفتگی</option><option value="30">ماهانه</option><option value="90">سه ماهه</option></datalist>
    <div class="btn-row"><button class="btn primary">ذخیره</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<?php page_foot();
