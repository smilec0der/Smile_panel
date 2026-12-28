<?php
require __DIR__.'/includ/ui.php';
if(panel_admin_uid()){http_response_code(403);exit;}
handle_post(function($a){
    if($a!=='save')return;
    setting_set('sx_sub_host',($_POST['host']??'')==='shop'?'shop':'panel');
    flash('ok','تنظیمات لینک اشتراک ذخیره شد.');
});
$shop=setting_get('sx_sub_host','panel')==='shop';
page_head('لینک سابسکریپشن');
?>
<main class="wrap"><section class="card" style="overflow-wrap:anywhere">
<h2>آدرس لینک تحویل سرویس</h2>
<form method="post" class="grid">
<?= csrf_field() ?><input type="hidden" name="action" value="save">
<label class="full"><input type="radio" name="host" value="panel" <?= !$shop?'checked':'' ?>> دامنه اصلی ساب هر پلن</label>
<label class="full"><input type="radio" name="host" value="shop" <?= $shop?'checked':'' ?>> دامنه ربات فروش</label>
<code dir="ltr" class="full"><?= h(sx_public_sub_base(OVERAL_TENANT_ID)) ?>…</code>
<p class="full">انتخاب دامنه ربات، لینک خرید، تست، کپی و QR را تغییر می‌دهد. در این حالت صفحه و فایل‌های اشتراک از طریق سرور فروشگاه دریافت می‌شوند. هر پلن همچنان به نشانی HTTPS معتبر ساب پنل نیاز دارد. لینک‌های قبلی تا زمانی که دامنه و سرویسشان برقرار است معتبر می‌مانند.</p>
<button class="btn primary">ذخیره تنظیمات</button></form></section></main>
<?php page_foot(); ?>
