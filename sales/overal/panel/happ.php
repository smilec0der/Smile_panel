<?php
/**
 * v84: «اتصال آیفون (Happ)» — iPhone users connect with Happ (App Store). The subscription link tells Happ the shop's
 * name, a notice, the support link, data left and the end date; the bot and mini app show an «افزودن به Happ» button.
 */
require __DIR__ . '/includ/ui.php';

$c = json_decode((string)setting_get('HAPP', '{}'), true) ?: [];
$c += ['btn' => 1, 'announce' => '', 'provider' => ''];

handle_post(function ($a) use ($c) {
    if ($a !== 'save') return;
    $pid = trim(post_str('provider', 64));
    if ($pid !== '' && !preg_match('/^[A-Za-z0-9_-]{4,64}$/', $pid)) throw new RuntimeException('Provider ID فقط حروف و اعداد انگلیسی است؛ آن را از سایت happ-proxy.com کپی کنید.');
    setting_set('HAPP', json_encode([
        'btn' => !empty($_POST['btn']) ? 1 : 0,
        'announce' => post_str('announce', 200),
        'provider' => $pid,
    ], JSON_UNESCAPED_UNICODE));
    flash('ok', 'ذخیره شد؛ از به‌روزرسانی بعدی اشتراک در Happ دیده می‌شود.');
});

$bot = ltrim(tenant_display_name(OVERAL_TENANT), '@') ?: 'Overal';
page_head('اتصال آیفون (Happ)');
?>
<main class="wrap">
<p class="muted" style="margin-bottom:14px;line-height:2">کاربران آیفون برنامهٔ Happ را از App Store نصب می‌کنند و با یک دکمه، اشتراکشان مستقیم داخلش اضافه می‌شود. Happ برای اندروید و ویندوز هم هست. اسم ربات، حجم باقی‌مانده، تاریخ پایان و لینک پشتیبانی خودکار داخل Happ نشان داده می‌شود.</p>
<div class="dash-grid">
<section class="card">
  <?= card_h('تنظیمات') ?>
  <form method="post" class="grid" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="save">
    <label class="switch-row full"><span><b>دکمهٔ «افزودن به Happ»</b><small>زیر کانفیگ‌ها در ربات و در مینی‌اپ</small></span><span class="switch"><input type="checkbox" name="btn" value="1" <?= $c['btn'] ? 'checked' : '' ?>><i></i></span></label>
    <label class="full">اطلاعیه داخل Happ <span class="muted small">(اختیاری؛ حداکثر ۲۰۰ حرف)</span>
      <textarea name="announce" rows="3" maxlength="200" placeholder="مثلاً: برای تمدید از داخل ربات اقدام کنید 🌟"><?= h($c['announce']) ?></textarea></label>
    <label class="full">Provider ID <span class="muted small">(اختیاری)</span>
      <input name="provider" dir="ltr" value="<?= h($c['provider']) ?>" placeholder="happ-proxy.com">
      <small class="muted">با ثبت‌نام رایگان در happ-proxy.com این شناسه را می‌گیرید و آمار دستگاه‌های فعال را آنجا می‌بینید.</small></label>
    <div class="btn-row full"><button class="btn primary">ذخیره</button></div>
  </form>
</section>
<section class="card">
  <?= card_h('در Happ این‌طور دیده می‌شود') ?>
  <ul class="list">
    <li><b>نام اشتراک</b><span class="muted small push"><?= h(mb_substr($bot, 0, 25)) ?></span></li>
    <li><b>حجم و تاریخ پایان</b><span class="muted small push">خودکار</span></li>
    <li><b>پشتیبانی</b><span class="muted small push">لینک ربات</span></li>
    <li><b>اطلاعیه</b><span class="muted small push"><?= $c['announce'] !== '' ? h(mb_substr($c['announce'], 0, 40)) . (mb_strlen($c['announce']) > 40 ? '…' : '') : '—' ?></span></li>
  </ul>
  <p class="muted small" style="margin-top:12px;line-height:2">دانلود Happ:
    <a href="https://apps.apple.com/app/happ-proxy-utility/id6504287215" target="_blank" rel="noopener">App Store</a> ·
    <a href="https://play.google.com/store/apps/details?id=com.happproxy" target="_blank" rel="noopener">Google Play</a> ·
    <a href="https://github.com/Happ-proxy/happ-desktop/releases/latest" target="_blank" rel="noopener">Windows</a></p>
</section>
</div>
</main>
<?php page_foot();
