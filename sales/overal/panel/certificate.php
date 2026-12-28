<?php
require __DIR__.'/includ/ui.php';
if(panel_admin_uid() || (int)OVERAL_TENANT_ID!==1){http_response_code(403);exit;}
$domain=parse_url(overal_conf('base_url'), PHP_URL_HOST);
$status=json_decode((string)@file_get_contents('/etc/overal/tls-status.json'),true);
handle_post(function($action) use ($status){
    if(!$status || $action!=='tls') throw new RuntimeException('مدیریت گواهی روی این نصب فعال نیست.');
    $source=(string)($_POST['source']??'');
    if($source!==''){
        if(!isset($status['choices'][$source]))throw new RuntimeException('گواهی معتبر سرور را انتخاب کنید.');
        $data=json_encode(['source'=>$source]);
    }else{
    $get=function($name){
        $f=$_FILES[$name]??[];
        if(($f['error']??1)!==0 || !is_uploaded_file($f['tmp_name']) || $f['size']>65536)throw new RuntimeException('هر دو فایل PEM را انتخاب کنید. حداکثر اندازه هر فایل ۶۴ کیلوبایت است.');
        return file_get_contents($f['tmp_name']);
    };
    $pem=$get('chain');$raw=$get('key');
    $cert=@openssl_x509_read($pem);
    $key=@openssl_pkey_get_private($raw,'');
    if(!$cert || !$key || !openssl_x509_check_private_key($cert,$key))throw new RuntimeException('گواهی و کلید مطابقت ندارند یا کلید رمزگذاری شده است.');
    $data=json_encode([base64_encode($pem),base64_encode($raw)]);
    }
    $dir=tenant_data_dir(1);
    $tmp=tempnam($dir,'tls-');
    if(!$tmp || dirname($tmp)!==$dir)throw new RuntimeException('ذخیرهٔ امن ممکن نشد.');
    try{
        if(file_put_contents($tmp,$data)!==strlen($data) || !rename($tmp,$dir.'/tls-request'))throw new RuntimeException('ثبت درخواست ناموفق بود.');
    }finally{if(is_file($tmp))unlink($tmp);}
    flash('ok','درخواست ثبت شد. تا یک دقیقه دیگر این صفحه را تازه کنید.');
});
page_head('گواهی دامنه');
?>
<main class="wrap"><section class="card" style="overflow-wrap:anywhere;min-width:0">
<h2>گواهی HTTPS فروشگاه و مینی‌اپ</h2>
<p dir="ltr"><?=h($domain)?></p>
<?php if($status): ?>
<p>انقضای گواهی فعلی به وقت UTC · <b dir="ltr"><?=h($status['expiry'])?></b></p>
<p><?=is_file(tenant_data_dir(1).'/tls-request')?'در انتظار بررسی':($status['ok']?'گواهی فعال است.':'گواهی جدید تأیید نشد. دامنه، تاریخ اعتبار، زنجیره و کلید را بررسی کنید. گواهی قبلی حفظ شد.')?></p>
<p>منبع فعلی · <?= $status['manual']?'بارگذاری دستی':'فایل‌های سرور' ?></p>
<h3>انتخاب از سرور</h3>
<?php if(!empty($status['choices'])): ?>
<form method="post" class="grid">
<?=csrf_field()?><input type="hidden" name="action" value="tls">
<label class="full">گواهی‌های معتبر همین دامنه<select required name="source" dir="ltr" style="max-width:100%">
<?php foreach($status['choices'] as $id=>$path): ?><option value="<?=h($id)?>" <?= ($status['source']??'')===$id?'selected':'' ?>><?=h($path)?></option><?php endforeach ?>
</select></label><button class="btn primary">استفاده از گواهی سرور</button></form>
<?php else: ?><p>هنوز گواهی معتبر پیدا نشده است. مسیرهای پنل، اشتراک و Let’s Encrypt هر دقیقه بررسی می‌شوند.</p><?php endif ?>
<h3>بارگذاری دستی</h3>
<p>بارگذاری موفق جایگزین گواهی فروشگاه می‌شود و تمدید از فایل‌های سرور را متوقف می‌کند. گواهی پنل VPN تغییر نمی‌کند.</p>
<form method="post" enctype="multipart/form-data">
<?=csrf_field()?><input type="hidden" name="action" value="tls">
<label>گواهی کامل دامنه (fullchain.pem)<input required type="file" name="chain" accept=".pem,.crt,.cer"></label>
<label>کلید خصوصی بدون رمز (privkey.pem)<input required type="file" name="key" accept=".pem,.key"></label>
<button type="submit" class="btn primary">بررسی و اعمال گواهی</button>
</form>
<?php else: ?><p>این قابلیت به نصب یکپارچهٔ Smile نیاز دارد.</p><?php endif; ?>
</section></main>
<?php page_foot();
