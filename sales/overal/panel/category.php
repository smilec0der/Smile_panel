<?php
require __DIR__ . '/includ/ui.php';

require_once __DIR__.'/../settings/catalog.php';
handle_post(function ($a) {
    $id = post_int('id');
    if ($a === 'save') {
        $title = post_str('title', 50);
        if ($title === '') throw new RuntimeException('نام دسته را وارد کنید.');
        $proto=implode(',',array_intersect(array_keys(SX_PROTOCOLS),(array)($_POST['protocols']??[])));$days=post_int('days',0);
        if($days<0||$days>3650)throw new RuntimeException('مدت یا پروتکل نامعتبر است.');
        $meta=compact('proto','days')+['exact'=>true];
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
  <button class="btn primary" type="button" onclick='sxEdit({"id":0,"title":"","days":30,"proto":"wg-c"})'>+ دسته جدید</button>
</div>
<?php if ($rows): ?>
<section class="bot-grid">
  <?php foreach ($rows as $c): $m=json_decode(setting_get('sxcat_'.$c['id'],'{}'),true)?:['days'=>0,'proto'=>''];$info=sxProtocols($m['proto']??''); ?>
  <article class="card">
    <div class="bot-head">
      <div class="who"><span style="display:flex;flex-wrap:wrap;gap:3px;max-width:62px"><?= implode('',array_map('sxMark',$info)) ?></span><div><b class="uname"><?= h($c['title']) ?></b><div class="muted small"><?= h(sxNames($m['proto'])?:'خودکار') ?> · <?= $m['days']?fa_num($m['days']).' روز':'طبق پلن' ?> · <?= fa_num($c['plans']) ?> پلن فعال</div></div></div>
      <span class="pill-badge <?= $c['active'] ? 'on' : 'off' ?>"><?= $c['active'] ? 'فعال' : 'غیرفعال' ?></span>
    </div>
    <div class="cfoot">
      <button class="btn primary sm" type="button" onclick='sxEdit(<?= json_encode($m+['id' => $c['id'], 'title' => $c['title']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>)'><?= svg(ICONS['edit'], 15) ?> ویرایش</button>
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
    <fieldset style="border:0;padding:0;min-width:0"><legend>پروتکل‌ها · بدون انتخاب یعنی طبق پلن</legend>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(126px,1fr));gap:7px;max-height:32vh;overflow:auto">
    <?php foreach(SX_PROTOCOLS as $k=>$v): ?><label style="display:flex;flex-direction:row;align-items:center;gap:6px;cursor:pointer"><input style="width:auto" type="checkbox" name="protocols[]" value="<?= h($k) ?>"><?= sxMark($v) ?><?= $v[1]?h($v[0]):'' ?></label><?php endforeach ?>
    </div></fieldset>
    <label>مدت به روز (صفر یعنی طبق پلن)<input name="days" type="number" min="0" max="3650" list="sxperiods" required></label>
    <datalist id="sxperiods"><option value="7">هفتگی</option><option value="30">ماهانه</option><option value="90">سه ماهه</option></datalist>
    <div class="btn-row"><button class="btn primary">ذخیره</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<script>function sxEdit(row){editRow('dlgCat',row);const selected=(row.proto||'').split(',');document.querySelectorAll('#dlgCat input[type=checkbox]').forEach(el=>el.checked=selected.includes(el.value))}</script>
<?php page_foot();
