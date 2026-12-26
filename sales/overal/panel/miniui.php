<?php
/** v49: «ظاهر مینی‌اپ» — logo, name, theme, banners, icons, texts, sections and FAQ of the Telegram mini app, with a live preview. */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../settings/ov_miniui.php';

$dir = tenant_data_dir(OVERAL_TENANT_ID) . '/mini';
$cfg = ov_mini_ui(json_decode((string)setting_get('MINI_UI', '{}'), true) ?: []);
$save = function (array $c) { setting_set('MINI_UI', json_encode(ov_mini_ui($c), JSON_UNESCAPED_UNICODE)); };
/** Stores one uploaded picture, returns its file name. */
$upload = function ($field, $prefix) use ($dir) {
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? 4) === 4) throw new RuntimeException('یک عکس انتخاب کنید.');
    if ($f['error'] !== 0 || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('آپلود عکس انجام نشد؛ دوباره امتحان کنید.');
    if ($f['size'] > 3 * 1048576) throw new RuntimeException('حجم عکس باید کمتر از ۳ مگابایت باشد.');
    $info = @getimagesize($f['tmp_name']);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'][$info['mime'] ?? ''] ?? '';
    if ($ext === '') throw new RuntimeException('فقط عکس PNG، JPG، WEBP یا GIF قبول می‌شود.');
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $name = $prefix . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('ذخیره عکس روی سرور انجام نشد.');
    return $name;
};
$drop = function ($name) use ($dir) { if (ov_mini_file_ok($name) && is_file($dir . '/' . $name)) @unlink($dir . '/' . $name); };

handle_post(function ($a) use ($cfg, $save, $upload, $drop) {
    $c = $cfg;
    if ($a === 'save') {
        foreach (['name' => 40, 'tagline' => 80, 'notice' => 160, 'welcome' => 200, 'channel' => 120, 'support' => 120] as $k => $n) $c[$k] = post_str($k, $n);
        // v75: colours live on «تم مینی‌اپ»
        $c['featured'] = post_int('featured', 0);
        foreach (OV_MINI_SHOW as $k => $_) $c['show'][$k] = !empty($_POST['show'][$k]) ? 1 : 0;
        $c['texts'] = [];   // v76: button and title texts
        foreach (OV_MINI_TEXTS as $k => $_) { $v = trim((string)($_POST['tx'][$k] ?? '')); if ($v !== '' && $v !== OV_MINI_TEXTS[$k][2]) $c['texts'][$k] = mb_substr($v, 0, 40); }
        foreach (OV_MINI_ICONS as $k => $_) {
            $v = trim((string)($_POST['icon'][$k] ?? ''));
            if (strpos((string)$c['icons'][$k], 'img:') === 0 && $v === (string)$c['icons'][$k]) continue;    // picture icon kept
            $c['icons'][$k] = mb_substr($v, 0, 16);
        }
        $c['faq'] = [];
        foreach ((array)($_POST['fq'] ?? []) as $i => $q) $c['faq'][] = ['q' => (string)$q, 'a' => (string)($_POST['fa'][$i] ?? '')];
        $save($c);
        flash('ok', 'ظاهر مینی‌اپ ذخیره شد.');
        back();
    }
    if ($a === 'logo') { $n = $upload('file', 'logo'); $drop($c['logo']); $c['logo'] = $n; $save($c); flash('ok', 'لوگو ذخیره شد.'); back('#brand'); }
    if ($a === 'logo_del') { $drop($c['logo']); $c['logo'] = ''; $save($c); flash('ok', 'لوگو حذف شد.'); back('#brand'); }
    if ($a === 'banner_add') {
        if (count($c['banners']) >= 8) throw new RuntimeException('حداکثر ۸ بنر می‌شود گذاشت.');
        $act = post_str('act', 10); $val = post_str('val', 300);
        if ($act === 'url' && !preg_match('~^https?://~i', $val)) throw new RuntimeException('لینک بنر باید با https:// شروع شود.');
        $c['banners'][] = ['img' => $upload('file', 'banner'), 'title' => post_str('title', 60), 'sub' => post_str('sub', 90), 'act' => $act, 'val' => $val];
        $save($c); flash('ok', 'بنر اضافه شد.'); back('#banners');
    }
    $i = post_int('i', -1);
    if ($a === 'banner_del' && isset($c['banners'][$i])) { $drop($c['banners'][$i]['img']); array_splice($c['banners'], $i, 1); $save($c); flash('ok', 'بنر حذف شد.'); back('#banners'); }
    if (($a === 'banner_up' || $a === 'banner_down') && isset($c['banners'][$i])) {
        $j = $a === 'banner_up' ? $i - 1 : $i + 1;
        if (isset($c['banners'][$j])) { [$c['banners'][$i], $c['banners'][$j]] = [$c['banners'][$j], $c['banners'][$i]]; $save($c); }
        back('#banners');
    }
    if ($a === 'icon_img') {
        $k = post_str('k', 20);
        if (!isset(OV_MINI_ICONS[$k])) throw new RuntimeException('آیکن نامعتبر');
        $n = $upload('file', 'icon');
        if (strpos($c['icons'][$k], 'img:') === 0) $drop(substr($c['icons'][$k], 4));
        $c['icons'][$k] = 'img:' . $n; $save($c); flash('ok', 'عکس آیکن ذخیره شد.'); back('#icons');
    }
    if ($a === 'icon_reset') {
        $k = post_str('k', 20);
        if (isset(OV_MINI_ICONS[$k])) { if (strpos($c['icons'][$k], 'img:') === 0) $drop(substr($c['icons'][$k], 4)); $c['icons'][$k] = OV_MINI_ICONS[$k][1]; $save($c); }
        back('#icons');
    }
});

$base = rtrim(tenant_bot_url(OVERAL_TENANT_ID), '/') . '/settings/miniapp.php';
$pv = hash_hmac('sha256', 'mini-preview|' . floor(time() / 86400), (string)($GLOBALS['__overalTenant']['webhook_secret'] ?? ''));
$img = function ($n) use ($base) { return $base . '?img=' . rawurlencode($n); };
$plans = q("SELECT p.id, p.title, s.title st FROM server_plans p LEFT JOIN server_info s ON s.id=p.server_id WHERE p.active=1 AND p.price>0 ORDER BY p.server_id, p.price");
$iconOf = function ($v) use ($img) { return strpos($v, 'img:') === 0 ? '<img src="' . h($img(substr($v, 4))) . '" alt="">' : h($v); };
$on = !empty(bot_states()['miniAppState']) && bot_states()['miniAppState'] === 'on';
page_head('ظاهر مینی‌اپ');
?>
<main class="wrap mu">
<?php if (!tenant_feature('mini')): ?><div class="mu-alert">مینی‌اپ در پلن اشتراک ربات شما نیست؛ تنظیمات این صفحه ذخیره می‌شود ولی کاربرها تا ارتقای پلن مینی‌اپ را نمی‌بینند.</div><?php elseif (!$on): ?><div class="mu-alert">مینی‌اپ ربات الان خاموش است. از <a href="flags.php">وضعیت دکمه‌ها</a> «مینی اپ» را روشن کنید تا کاربرها ببینند.</div><?php endif; ?>
<div class="mu-grid">
<div class="mu-main">

<form method="post" id="muForm">
<?= csrf_field() ?><input type="hidden" name="action" value="save">

<section class="card" id="brand">
  <?= card_h('برند فروشگاه', 'لوگو، اسم و یک جمله کوتاه که بالای صفحه خانه مینی‌اپ می‌آید.') ?>
  <div class="mu-brand">
    <div class="mu-logo"><?= $cfg['logo'] ? '<img src="' . h($img($cfg['logo'])) . '" alt="لوگو">' : svg(ICONS['image'], 26) ?></div>
    <div class="mu-brand-f">
      <label>اسم فروشگاه<input name="name" maxlength="40" value="<?= h($cfg['name']) ?>" placeholder="خالی = اسم ربات"></label>
      <label>جمله زیر اسم<input name="tagline" maxlength="80" value="<?= h($cfg['tagline']) ?>"></label>
    </div>
  </div>
  <div class="btn-row mt">
    <button type="button" class="btn ghost sm" onclick="document.getElementById('logoFile').click()"><?= svg(ICONS['upload'], 15) ?> <?= $cfg['logo'] ? 'عوض کردن لوگو' : 'آپلود لوگو' ?></button>
    <?php if ($cfg['logo']): ?><button type="submit" form="logoDel" class="btn ghost sm danger-t" data-ask="لوگو حذف شود؟">حذف لوگو</button><?php endif; ?>
    <span class="muted small">مربعی، PNG با پس‌زمینه شفاف بهترین است.</span>
  </div>
</section>

<section class="card mt" id="theme">
  <?= card_h('تم و رنگ', 'تم‌های آماده، پس‌زمینه، کارت‌ها و گوشه‌ها حالا صفحه خودشان را دارند — با پیش‌نمایش زنده.') ?>
  <a class="btn primary sm" href="minitheme.php"><?= svg(ICONS['brush'] ?? ICONS['image'], 15) ?> رفتن به «تم مینی‌اپ»</a>
</section>

<section class="card mt">
  <?= card_h('متن‌ها و لینک‌ها') ?>
  <label>اطلاعیه بالای صفحه<input name="notice" maxlength="160" value="<?= h($cfg['notice']) ?>" placeholder="مثلاً 🔥 تخفیف ۲۰٪ همه پلن‌ها تا جمعه"></label>
  <label>پیام خوشامد زیر سلام<input name="welcome" maxlength="200" value="<?= h($cfg['welcome']) ?>" placeholder="خالی = تعداد سرویس‌های فعال"></label>
  <div class="two">
    <label>کانال (آیدی یا لینک)<input name="channel" dir="ltr" maxlength="120" value="<?= h($cfg['channel']) ?>" placeholder="@mychannel"></label>
    <label>پشتیبانی (آیدی یا لینک)<input name="support" dir="ltr" maxlength="120" value="<?= h($cfg['support']) ?>" placeholder="خالی = بخش پشتیبانی ربات"></label>
  </div>
  <label>پیشنهاد ویژه صفحه خانه<select name="featured"><option value="0">خودکار (پرفروش‌ترین پلن ماه)</option>
    <?php foreach ($plans as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $cfg['featured'] === (int)$p['id'] ? 'selected' : '' ?>><?= h(($p['st'] ?? '') . ' · ' . $p['title']) ?></option><?php endforeach; ?></select></label>
</section>

<section class="card mt">
  <?= card_h('بخش‌های صفحه', 'هر بخشی که نمی‌خواهید، خاموش کنید.') ?>
  <div class="mu-toggles"><?php foreach (OV_MINI_SHOW as $k => $l): ?>
    <label class="mu-tg"><input type="checkbox" name="show[<?= $k ?>]" value="1" <?= $cfg['show'][$k] ? 'checked' : '' ?>><span class="sl"></span><?= $l ?></label><?php endforeach; ?></div>
</section>

<section class="card mt" id="texts">
  <?= card_h('متن دکمه‌ها و عنوان‌ها', 'هر متنی را که می‌خواهید عوض کنید؛ خالی بگذارید تا متن پیش‌فرض بماند. حداکثر ۴۰ حرف.') ?>
  <?php $grp = []; foreach (OV_MINI_TEXTS as $k => [$g, $l, $def]) $grp[$g][$k] = [$l, $def]; ?>
  <?php foreach ($grp as $g => $items): ?>
    <details class="mu-tx" <?= $g === 'نوار پایین' ? 'open' : '' ?>><summary><?= h($g) ?> <span class="muted small">(<?= fa_num(count(array_intersect_key($cfg['texts'], $items))) ?> تغییر)</span></summary>
      <div class="mu-txg"><?php foreach ($items as $k => [$l, $def]): ?>
        <label><span><?= h($l) ?></span><input name="tx[<?= $k ?>]" maxlength="40" value="<?= h($cfg['texts'][$k] ?? '') ?>" placeholder="<?= h($def) ?>"></label>
      <?php endforeach; ?></div></details>
  <?php endforeach; ?>
</section>

<section class="card mt" id="icons">
  <?= card_h('ایموجی و آیکن‌ها', 'برای هر بخش یک ایموجی بنویسید، یا با دکمه 🖼 عکس آیکن آپلود کنید.') ?>
  <div class="mu-icons"><?php foreach (OV_MINI_ICONS as $k => [$l, $def]): $v = $cfg['icons'][$k]; $isImg = strpos($v, 'img:') === 0; ?>
    <div class="mu-ic"><span class="pv"><?= $iconOf($v) ?></span><div><b><?= $l ?></b>
      <div class="mu-ic-f"><input name="icon[<?= $k ?>]" value="<?= h($v) ?>" maxlength="16" <?= $isImg ? 'readonly title="عکس آیکن"' : '' ?> class="<?= $isImg ? 'ro' : '' ?>">
        <button type="button" class="ibtn" title="آپلود عکس" onclick="muIcon('<?= $k ?>')">🖼</button>
        <?php if ($v !== $def): ?><button type="submit" form="icR" class="ibtn" title="برگرداندن پیش‌فرض" onclick="document.getElementById('icRk').value='<?= $k ?>'">↺</button><?php endif; ?></div></div></div>
  <?php endforeach; ?></div>
</section>

<section class="card mt" id="faq">
  <?= card_h('سؤال‌های متداول', 'در صفحه پشتیبانی مینی‌اپ نمایش داده می‌شود.') ?>
  <div id="faqList"><?php foreach ($cfg['faq'] ?: [['q' => '', 'a' => '']] as $f): ?>
    <div class="mu-faq"><input name="fq[]" maxlength="120" value="<?= h($f['q']) ?>" placeholder="سؤال، مثلاً: چطور به سرویس وصل بشم؟"><textarea name="fa[]" rows="2" maxlength="1200" placeholder="جواب"><?= h($f['a']) ?></textarea>
      <button type="button" class="ibtn danger" title="حذف" onclick="this.parentNode.remove()"><?= svg(ICONS['trash'], 15) ?></button></div><?php endforeach; ?></div>
  <button type="button" class="btn ghost sm mt" onclick="muFaq()"><?= svg(ICONS['plus'], 15) ?> سؤال جدید</button>
</section>

<div class="mu-save"><button class="btn primary"><?= svg(ICONS['check'], 16) ?> ذخیره تغییرات</button><span class="muted small">بعد از ذخیره، پیش‌نمایش به‌روز می‌شود.</span></div>
</form>

<section class="card mt" id="banners">
  <?= card_h('بنرهای صفحه خانه', 'بنرها هر چند ثانیه عوض می‌شوند. اندازه پیشنهادی ۱۲۰۰×۵۰۰ پیکسل.') ?>
  <div class="mu-banners"><?php foreach ($cfg['banners'] as $i => $b): ?>
    <div class="mu-bn"><img src="<?= h($img($b['img'])) ?>" alt=""><div class="tx"><b><?= h($b['title'] ?: 'بدون عنوان') ?></b><span class="muted small"><?= h($b['sub']) ?></span>
      <span class="chip sm"><?= h(OV_MINI_ACTS[$b['act']]) ?><?= $b['val'] !== '' ? ' · ' . h(mb_strimwidth($b['val'], 0, 30, '…')) : '' ?></span></div>
      <div class="iacts"><?= icon_btn('banner_up', $i, 'up', 'بالا', '', '', ['i' => $i]) ?><?= icon_btn('banner_down', $i, 'down', 'پایین', '', '', ['i' => $i]) ?><?= icon_btn('banner_del', $i, 'trash', 'حذف', 'danger', 'این بنر حذف شود؟', ['i' => $i]) ?></div></div>
  <?php endforeach; ?>
  <?php if (!$cfg['banners']): ?><p class="muted small">هنوز بنری نگذاشته‌اید.</p><?php endif; ?></div>
  <form method="post" enctype="multipart/form-data" class="mu-bn-add mt">
    <?= csrf_field() ?><input type="hidden" name="action" value="banner_add">
    <div class="two"><label>عنوان<input name="title" maxlength="60" placeholder="مثلاً تخفیف ویژه آخر هفته"></label><label>توضیح کوتاه<input name="sub" maxlength="90" placeholder="۲۰٪ تخفیف همه پلن‌ها"></label></div>
    <div class="two"><label>با زدن بنر<select name="act" onchange="this.form.val.placeholder=this.value==='srv'?'آیدی سرور':(this.value==='url'?'https://…':'')"><?php foreach (OV_MINI_ACTS as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></label>
      <label>مقدار (آیدی سرور یا لینک)<input name="val" dir="ltr" maxlength="300"></label></div>
    <label>عکس بنر<input type="file" name="file" accept="image/png,image/jpeg,image/webp,image/gif" required></label>
    <div class="btn-row"><button class="btn primary sm"><?= svg(ICONS['plus'], 15) ?> افزودن بنر</button></div>
  </form>
</section>
</div>

<div class="mu-side">
  <div class="mu-phone"><div class="notch"></div><iframe id="muPv" src="<?= h($base . '?preview=' . $pv) ?>" title="پیش‌نمایش مینی‌اپ" loading="lazy"></iframe></div>
  <div class="btn-row center mt"><button type="button" class="btn ghost sm" onclick="var f=document.getElementById('muPv');f.src=f.src"><?= svg(ICONS['refresh'], 15) ?> تازه کردن پیش‌نمایش</button></div>
  <p class="muted small center">پیش‌نمایش با اطلاعات نمونه نشان داده می‌شود؛ خرید در آن انجام نمی‌شود.</p>
</div>
</div>

<form method="post" id="logoDel"><?= csrf_field() ?><input type="hidden" name="action" value="logo_del"></form>
<form method="post" enctype="multipart/form-data" id="logoForm" hidden><?= csrf_field() ?><input type="hidden" name="action" value="logo"><input type="file" name="file" id="logoFile" accept="image/png,image/jpeg,image/webp,image/gif" onchange="this.form.submit()"></form>
<form method="post" enctype="multipart/form-data" id="icForm" hidden><?= csrf_field() ?><input type="hidden" name="action" value="icon_img"><input type="hidden" name="k" id="icK"><input type="file" name="file" id="icFile" accept="image/png,image/jpeg,image/webp,image/gif" onchange="this.form.submit()"></form>
<form method="post" id="icR" hidden><?= csrf_field() ?><input type="hidden" name="action" value="icon_reset"><input type="hidden" name="k" id="icRk"></form>
</main>
<script>
function muIcon(k){document.getElementById('icK').value=k;document.getElementById('icFile').click();}
function muFaq(){var d=document.createElement('div');d.className='mu-faq';d.innerHTML='<input name="fq[]" maxlength="120" placeholder="سؤال"><textarea name="fa[]" rows="2" maxlength="1200" placeholder="جواب"></textarea><button type="button" class="ibtn danger" title="حذف" onclick="this.parentNode.remove()">✕</button>';document.getElementById('faqList').appendChild(d);d.querySelector('input').focus();}
document.querySelectorAll('.mu-color input').forEach(function(i){i.oninput=function(){i.nextElementSibling.textContent=i.value;var s=document.getElementById('swC');s.style.setProperty(i.name==='c1'?'--c1':'--c2',i.value);document.querySelector('input[name=theme][value=custom]').checked=true;};});
document.querySelectorAll('.mu-ic input:not([readonly])').forEach(function(i){i.oninput=function(){i.closest('.mu-ic').querySelector('.pv').textContent=i.value;};});
</script>
<style>
.mu-tx{border:1px solid var(--line);border-radius:14px;margin-top:10px;background:var(--panel2)}
.mu-tx summary{cursor:pointer;padding:12px 14px;font-weight:700;list-style:none}.mu-tx summary::-webkit-details-marker{display:none}
.mu-tx summary:before{content:"▸ ";color:var(--muted)}.mu-tx[open] summary:before{content:"▾ "}
.mu-txg{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px;padding:0 14px 14px}
.mu-txg label{display:grid;gap:5px;margin:0;font-size:12.5px}.mu-txg label span{color:var(--muted)}
</style>
<?php page_foot();
