<?php
require __DIR__.'/includ/ui.php';
if(panel_admin_uid() || (int)OVERAL_TENANT_ID!==1){http_response_code(403);exit;}
handle_post(function($action){
    if($action!=='save')return;
    $cfg=sxTransport();
    $value=trim((string)($_POST['proxy']??''));
    if(!empty($_POST['clear']))$cfg['proxy']='';
    elseif($value!=='')$cfg['proxy']=sxParseProxy($value);
    sxSetTransport($cfg,tenant_get(1));
    flash('ok','ارتباط با تلگرام تأیید و تنظیمات ذخیره شد.');
});
$cfg=sxTransport();
page_head('اتصال تلگرام و پروکسی');
?>
<main class="wrap"><form method="post" class="card">
<?= csrf_field() ?><input type="hidden" name="action" value="save">
<h3>ارتباط ربات با تلگرام</h3>
<p>پروکسی فعلی <?= $cfg['proxy']?'فعال است':'تنظیم نشده است' ?>. برای حفظ آن کادر را خالی بگذارید.</p>
<label>آدرس پروکسی HTTP، HTTPS یا SOCKS5 همراه پورت<input name="proxy" type="password" dir="ltr" autocomplete="new-password" placeholder="socks5h://user:password@host:1080"></label>
<label><input type="checkbox" name="clear" value="1"> حذف پروکسی و اتصال مستقیم</label>
<p>فقط درخواست‌های خروجی به تلگرام از این پروکسی عبور می‌کنند. آدرس وب‌هوک و روش دریافت فعلی پیام‌ها تغییر نمی‌کنند. برای دریافت از طریق وب‌هوک، تلگرام باید به دامنهٔ عمومی شما دسترسی داشته باشد.</p>
<button class="btn primary">تست اتصال و ذخیره</button></form></main>
<?php page_foot(); ?>
