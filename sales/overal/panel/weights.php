<?php
require __DIR__.'/includ/ui.php';
if(!panel_can('owner')){http_response_code(403);exit;}
require_once __DIR__.'/../settings/smile.php';
require_once __DIR__.'/../settings/xui_compat.php';
$connection=$conn;
header('Cache-Control: private, no-store');
$servers=q("SELECT s.id,s.title FROM server_info s JOIN server_config c ON c.id=s.id WHERE c.username='smile-token' ORDER BY s.id");
$sid=(int)($_GET['sid']??($servers[0]['id']??0));
if(!in_array($sid,array_column($servers,'id')))$sid=0;
function weightVersion($item){
    return hash('sha256',json_encode(array_intersect_key($item,array_flip(['id','protocol','port','remark','trafficMultiplierEnable','trafficMultiplierAfter','trafficMultiplier']))));
}
function findWeighted($sid,$id){
    foreach(smile_panel_list($sid) as $item)if((int)$item['id']===$id&&isset($item['trafficMultiplierEnable'],$item['trafficMultiplierAfter'],$item['trafficMultiplier']))return $item;
    throw new RuntimeException('اینباند پیدا نشد یا پنل از ضریب مصرف پشتیبانی نمی‌کند.');
}
handle_post(function($action)use($sid){
    if(!$sid||$action!=='weight'||post_int('sid')!==$sid)throw new RuntimeException('سرور نامعتبر است.');
    $iid=post_int('iid');
    $v=post_str('rate',30);$after=post_str('after',30);
    if(!is_numeric($v)||$v<1||$v>1000||!is_numeric($after)||$after<0||$after>100000000)
        throw new RuntimeException('ضریب بین ۱ و ۱۰۰۰ و آستانه باید نامنفی باشد.');
    $row=findWeighted($sid,$iid);
    if(weightVersion($row)!==post_str('version',64))throw new RuntimeException('تنظیمات تغییر کرده است. صفحه را تازه کنید.');
    $bytes=(int)round((float)$after*1073741824);
    $enabled=$v>1;
    $body=['trafficMultiplierEnable'=>$enabled?'true':'false','trafficMultiplier'=>(float)$v,'trafficMultiplierAfter'=>$bytes];
    [$status,$response]=xui_call($sid,'POST','/panel/api/inbounds/update/'.$iid,http_build_query($body));
    if($status!==200||empty(json_decode($response,true)['success']))throw new RuntimeException('ذخیره تأیید نشد. دسترسی مدیریت اینباند را بررسی کنید.');
    $saved=findWeighted($sid,$iid);
    if((bool)$saved['trafficMultiplierEnable']!==$enabled||($enabled&&((float)$saved['trafficMultiplier']!==(float)$v||(int)$saved['trafficMultiplierAfter']!==$bytes)))
        throw new RuntimeException('مقدار ثبت‌شده با درخواست برابر نیست. دوباره بررسی کنید.');
    flash('ok','ضریب در پنل اصلی ذخیره شد.');
    back('sid='.$sid);
});
$rows=[];$failed=false;
if($sid)try{$rows=smile_panel_list($sid);}catch(Throwable $e){$failed=true;}
page_head('ضریب مصرف اینباند');
?>
<main class="wrap">
<section class="card"><h3>ضریب مصرف اینباند</h3>
<p>این تغییر روی مصرف بعدی همهٔ مشتریان همان اینباند اثر دارد. برای محاسبهٔ عادی ضریب ۱ و برای دو برابر ضریب ۲ وارد کنید. آستانهٔ صفر یعنی از ابتدا.</p>
<form method="get"><label>سرور<select name="sid" onchange="this.form.submit()"><?php foreach($servers as $s):?><option value="<?=(int)$s['id']?>" <?=$sid==$s['id']?'selected':''?>><?=h($s['title'])?></option><?php endforeach?></select></label></form>
<?php if(!$rows):?><p><?=$failed?'دریافت اینباندها ناموفق بود. اتصال و دسترسی توکن را بررسی کنید.':'اینباندی برای نمایش وجود ندارد.'?></p><?php endif?>
</section>
<?php foreach($rows as $r):?>
<form method="post" class="card" style="display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));align-items:end;margin-top:14px" data-confirm="برای همهٔ کاربران این اینباند اعمال شود؟">
<?=csrf_field()?><input type="hidden" name="action" value="weight"><input type="hidden" name="iid" value="<?=(int)$r['id']?>"><input type="hidden" name="sid" value="<?=$sid?>"><input type="hidden" name="version" value="<?=weightVersion($r)?>">
<strong><?=h($r['remark']??'')?> <bdi>#<?=(int)$r['id']?> · <?=h($r['protocol'])?> :<?=(int)$r['port']?></bdi></strong>
<label>ضریب مصرف<input name="rate" type="number" dir="ltr" min="1" max="1000" step="any" required value="<?=empty($r['trafficMultiplierEnable'])?1:(float)$r['trafficMultiplier']?>"></label>
<label>پس از مصرف (GB)<input name="after" type="number" dir="ltr" min="0" step="any" required value="<?=(int)($r['trafficMultiplierAfter']??0)/1073741824?>"></label>
<button class="btn primary">ذخیره روی سرور</button>
</form>
<?php endforeach?></main>
<?php page_foot(); ?>
