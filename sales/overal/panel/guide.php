<?php
/** Connection guide: devices the user picks from "آموزش و نرم‌افزارها", each with steps and a download link. */
require __DIR__ . '/includ/ui.php';

$guide = array_values(json_decode((string)setting_get('CONNECT_GUIDE', '[]'), true) ?: []);
$save = function ($g) { setting_set('CONNECT_GUIDE', json_encode(array_values($g), JSON_UNESCAPED_UNICODE)); };

handle_post(function ($a) use ($guide, $save) {
    $i = post_int('i', -1);
    if ($a === 'save') {
        $name = post_str('name', 40); $text = trim((string)($_POST['text'] ?? '')); $link = post_str('link', 500);
        if ($name === '') throw new RuntimeException('نام دستگاه را بنویسید.');
        if ($link !== '' && !preg_match('~^https?://~i', $link)) throw new RuntimeException('لینک باید با https:// شروع شود.');
        $d = ['name' => $name, 'text' => htmlspecialchars(mb_substr($text, 0, 3500)), 'link' => $link, 'link_title' => post_str('link_title', 40) ?: 'دانلود برنامه'];
        if ($i >= 0 && isset($guide[$i])) $guide[$i] = $d; else $guide[] = $d;
        $save($guide);
        flash('ok', 'ذخیره شد.');
    } elseif ($a === 'del' && isset($guide[$i])) {
        array_splice($guide, $i, 1); $save($guide);
        flash('ok', 'حذف شد.');
    } elseif (($a === 'up' || $a === 'down') && isset($guide[$i])) {
        $j = $a === 'up' ? $i - 1 : $i + 1;
        if (isset($guide[$j])) { [$guide[$i], $guide[$j]] = [$guide[$j], $guide[$i]]; $save($guide); }
    }
});

page_head('آموزش اتصال و دیوایس‌ها');
?>
<main class="wrap">
<p class="muted small">کاربر در ربات با دکمه «آموزش و نرم‌افزارها» اول دستگاه خود را انتخاب می‌کند، بعد آموزش قدم‌به‌قدم و لینک دانلود همان دستگاه را می‌بیند. لینک نرم‌افزارهای بخش <a href="software.php">نرم‌افزارها</a> هم زیر لیست دستگاه‌ها می‌آید.</p>
<div class="toolbar-row"><button class="btn primary" type="button" onclick='editRow("dlgDev",{i:-1,name:"",text:"",link:"",link_title:"دانلود برنامه"})'><?= svg(ICONS['plus'], 16) ?> افزودن دستگاه</button></div>
<?php if ($guide): ?>
<section class="gw-grid">
<?php foreach ($guide as $i => $d): ?>
  <article class="card">
    <div class="bot-head"><div class="who"><span class="avatar"><?= svg(ICONS['app'], 18) ?></span><div><b class="uname"><?= h($d['name']) ?></b>
      <div class="muted small mono"><?= h($d['link'] ? parse_url($d['link'], PHP_URL_HOST) : 'بدون لینک') ?></div></div></div></div>
    <p class="muted small" style="white-space:pre-line;max-height:7.5em;overflow:hidden"><?= $d['text'] ?></p>
    <div class="cfoot">
      <button class="btn primary sm" type="button" onclick='editRow("dlgDev",<?= json_encode(['i' => $i, 'name' => $d['name'], 'text' => html_entity_decode(strip_tags($d['text'])), 'link' => $d['link'], 'link_title' => $d['link_title'] ?? ''], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>)'><?= svg(ICONS['edit'], 15) ?> ویرایش</button>
      <?= icon_btn('up', $i, 'up', 'بالاتر', '', '', ['i' => $i]) ?>
      <?= more_menu([menu_item('down', $i, 'پایین‌تر', '', '', ['i' => $i]), menu_item('del', $i, 'حذف دستگاه', 'danger', 'حذف شود؟', ['i' => $i])]) ?>
    </div>
  </article>
<?php endforeach; ?>
</section>
<?php else: ?>
  <?= empty_state('هنوز دستگاهی تعریف نشده. مثلاً «اندروید»، «آیفون» و «ویندوز» را با آموزش اتصال هرکدام اضافه کنید.', '+ افزودن دستگاه', 'dlgDev') ?>
<?php endif; ?>
</main>
<dialog class="sheet mini" id="dlgDev"><form method="post" class="mini-body">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="i" value="-1">
  <h3>دستگاه</h3>
  <label>نام دستگاه<input name="name" required placeholder="مثلاً اندروید"></label>
  <label>آموزش اتصال (قدم‌به‌قدم)<textarea name="text" rows="7" placeholder="۱. برنامه را نصب کنید&#10;۲. لینک اشتراک را کپی کنید&#10;۳. در برنامه + را بزنید…"></textarea></label>
  <div class="form-grid"><label>لینک دانلود (اختیاری)<input name="link" dir="ltr" placeholder="https://"></label><label>متن دکمه دانلود<input name="link_title" placeholder="دانلود برنامه"></label></div>
  <div class="btn-row"><button class="btn primary">ذخیره</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
</form></dialog>
<?php page_foot();
