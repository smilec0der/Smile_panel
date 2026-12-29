<?php
require __DIR__.'/includ/ui.php';
if(!panel_can('owner')){http_response_code(403);exit;}
require_once __DIR__.'/../settings/smile.php';
require_once __DIR__.'/../settings/xui_compat.php';
$connection=$conn;
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
q(SX_JOB_DDL);
$kinds=['trial'=>'تست رایگان','order'=>'اشتراک خریداری‌شده','gift'=>'هدیه'];
$servers=q("SELECT s.id,s.title FROM server_info s JOIN server_config c ON c.id=s.id WHERE s.active=1 AND s.state=1 AND c.username='smile-token'");
handle_post(function($action)use($kinds,$servers){
    if($action==='cleanup'){
        $cfg=[];
        foreach($kinds as $kind=>$label){
            $r=$_POST[$kind]??[];
            $cfg[$kind]=['enabled'=>!empty($r['enabled'])];
            foreach(['time','traffic'] as $k){
                $cfg[$kind][$k]=sxWhole($r[$k]??'',87600);
                $cfg[$kind][$k.'Unit']=($r[$k.'Unit']??'')==='hours'?'hours':'days';
            }
        }
        setting_set('sx_cleanup',json_encode($cfg));
        flash('ok','زمان‌بندی حذف ذخیره شد.');return;
    }
    if($action==='retry'||$action==='cancel'){
        $id=post_int('job');
        if($action==='retry')q("UPDATE sx_jobs SET state='queued',issue='' WHERE state='failed' AND id=?",'i',$id);
        else q("UPDATE sx_jobs SET state='cancelled' WHERE state IN ('queued','failed') AND id=?",'i',$id);
        flash('ok','وضعیت صف ذخیره شد.');return;
    }
    if($action!=='bulk')throw new RuntimeException('عملیات نامعتبر است.');
    $nonce=post_str('nonce',32);
    if(!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new RuntimeException('صفحه را تازه کنید.');
    $sid=post_int('sid');$total=sxWhole($_POST['count']??'',1000);
    $hours=sxWhole($_POST['duration']??'',3650)*(post_str('unit')==='days'?24:1);
    $first=!empty($_POST['first']);$limitip=sxWhole($_POST['limitip']??'',3);
    $prefix=post_str('prefix',36);$gb=$_POST['gb']??'';
    $smile_base=rtrim(post_str('base',500),'/');
    if(!$total||!$limitip||!in_array($sid,array_column($servers,'id'))||!preg_match('/^[A-Za-z0-9_-]{1,32}$/D',$prefix)
        ||!is_numeric($gb)||$gb<0||$gb>1000000||($gb>0&&$gb<0.001)||($first&&!$hours))
        throw new RuntimeException('تعداد، سرور، پیشوند، حجم و مدت را بررسی کنید.');
    if(!filter_var($smile_base,FILTER_VALIDATE_URL)||!preg_match('~^https://[^@?#]+$~D',$smile_base))throw new RuntimeException('آدرس HTTPS ساب پنل را بدون شناسه وارد کنید.');
    $ids=smile_plan_ids((int)post_str('ids'),post_str('ids'));
    $types=smile_validate($ids,smile_panel_list($sid));
    $cfg=compact('sid','prefix','hours','gb','first','limitip','smile_base')+['inbound_id'=>$ids[0],'smile_ids'=>implode(',',$ids),
        'smile_protocols'=>implode(',',$types),'rates'=>sxRates($_POST),'flow'=>!empty($_POST['vision'])&&in_array('vless',$types)?'xtls-rprx-vision':''];
    q("INSERT INTO sx_jobs(nonce,kind,plan,cfg,total,created) VALUES(?,'bulk',0,?,?,?) ON DUPLICATE KEY UPDATE nonce=nonce",'ssii',$nonce,json_encode($cfg),$total,time());
    flash('ok','ساخت حساب‌ها در صف قرار گرفت. خروجی در پایین صفحه به‌روز می‌شود.');
    back('job='.(int)qv('SELECT id FROM sx_jobs WHERE nonce=?','s',$nonce));
});
$cfg=json_decode(setting_get('sx_cleanup','{}'),true)?:[];
$jobs=q("SELECT * FROM sx_jobs ORDER BY id DESC LIMIT 30");
$selected=isset($_GET['job'])?q1('SELECT * FROM sx_jobs WHERE id=?','i',(int)$_GET['job']):($jobs[0]??null);
$links=[];
if($selected&&$selected['kind']==='bulk'){
    $data=json_decode($selected['cfg'],true);
    $keys=[];
    for($i=1;$i<=$selected['done'];$i++)$keys[]=hash('sha256',sxJobKey($selected['nonce'],$i));
    foreach(array_chunk($keys,100) as $part){
        $rows=q("SELECT order_key,url,sub_id FROM smile_sales WHERE sid=? AND ready=1 AND order_key IN (".implode(',',array_fill(0,count($part),'?')).")",'i'.str_repeat('s',count($part)),$data['sid'],...$part);
        $map=array_column($rows,'url','order_key');
        foreach($part as $key)if(isset($map[$key])&&!preg_match('/[\r\n]/',$map[$key]))$links[]=$map[$key];
    }
}
if(isset($_GET['txt'])&&$links){
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="Smile-links-'.(int)$selected['id'].'.txt"');
    echo implode("\n",$links)."\n";exit;
}
page_head('ساخت انبوه و حذف خودکار');
require __DIR__.'/includ/sxPicker.php';
?>
<style>
.sxops{display:grid;gap:18px}.sxops h3{margin:0 0 12px}.sxops .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(210px,100%),1fr));gap:14px}
.sxops .full{grid-column:1/-1}.sxops .period{display:grid;grid-template-columns:1fr 90px;gap:6px;margin-bottom:12px}
.sxops .policy{border:1px solid #9777e14a;border-radius:16px;padding:14px;background:linear-gradient(130deg,#8755bd12,#ff963008)}
.sxops .job{display:flex;flex-wrap:wrap;gap:10px;align-items:center;padding:12px 0;border-bottom:1px solid #9182bd28}
.sxops .job a{flex:1;min-width:145px}.sxops progress{accent-color:#bb79ff}.sxops textarea{font:13px/1.85 monospace;white-space:pre}
</style>
<main class="wrap sxops">
<section class="card"><h3>حذف خودکار کلاینت‌ها</h3>
<p class="muted">صفر یعنی حذف در اولین بررسی. اگر هر دو محدودیت تمام شوند، مهلتی که زودتر به پایان می‌رسد ملاک است. تغییرات شامل سرویس‌های قبلی هم می‌شود.</p>
<form method="post" data-confirm="زمان‌های جدید برای سرویس‌های قبلی هم اعمال می‌شوند. ذخیره شود؟"><?=csrf_field()?><input type="hidden" name="action" value="cleanup"><div class="grid">
<?php foreach($kinds as $k=>$label):$r=sxCleanupPolicy($cfg,$k);?>
<div class="policy"><h3><?=h($label)?></h3>
<label class="check"><input type="checkbox" name="<?=$k?>[enabled]" value="1" <?= $r['enabled']?'checked':'' ?>> حذف خودکار فعال باشد</label>
<?php foreach(['time'=>'پس از پایان اعتبار','traffic'=>'پس از اتمام حجم'] as $key=>$name):?>
<label><?=h($name)?></label><div class="period"><input aria-label="<?=h($label.' '.$name)?>" name="<?=$k?>[<?=$key?>]" type="number" min="0" max="87600" required value="<?=(int)$r[$key]?>">
<select aria-label="واحد <?=h($name)?>" name="<?=$k?>[<?=$key?>Unit]"><option value="hours" <?=$r[$key.'Unit']==='hours'?'selected':''?>>ساعت</option><option value="days" <?=$r[$key.'Unit']==='days'?'selected':''?>>روز</option></select></div>
<?php endforeach ?></div><?php endforeach ?></div>
<button class="btn primary mt">ذخیره تنظیمات حذف</button></form></section>
<section class="card"><h3>ساخت گروهی حساب</h3>
<form class="grid" method="post" data-test-plan data-confirm="حساب‌ها روی سرور انتخاب‌شده ساخته شوند؟">
<?=csrf_field()?><input name="action" value="bulk" type="hidden"><input name="nonce" type="hidden" value="<?=bin2hex(random_bytes(16))?>">
<label>سرور<select name="sid" required data-server><option value="">انتخاب سرور</option><?php foreach($servers as $s):?><option value="<?=$s['id']?>"><?=h($s['title'])?></option><?php endforeach ?></select></label>
<label>آدرس پایه ساب پنل<input type="url" dir="ltr" name="base" required placeholder="https://sub.example.com/sub"></label>
<label>پیشوند نام حساب<input name="prefix" dir="ltr" value="Smile" pattern="[A-Za-z0-9_\-]{1,32}" required></label>
<label>تعداد حساب<input type="number" name="count" min="1" max="1000" value="10" required></label>
<label>حجم هر حساب به گیگابایت<input name="gb" type="number" min="0" step=".001" value="50" required></label>
<label>مدت اعتبار<input name="duration" type="number" min="0" max="3650" required value="30"></label>
<label>واحد زمان<select name="unit"><option value="days">روز</option><option value="hours">ساعت</option></select></label>
<label>کاربر همزمان<input name="limitip" type="number" min="1" max="3" value="1" required></label>
<label class="check"><input type="checkbox" name="first" value="1"> شروع اعتبار از اولین استفاده</label>
<small class="full muted">حجم یا مدت صفر یعنی نامحدود. این حساب‌ها به کاربر تلگرام وصل نمی‌شوند و در حذف خودکار فروشگاه قرار نمی‌گیرند.</small>
<?php sxRateForm() ?>
<input type="hidden" name="ids" data-inbound><?php sxPicker() ?>
<label data-vision hidden><input type="checkbox" name="vision" value="1"> VLESS Vision</label>
<button class="btn primary full">ساخت و دریافت لینک‌ها</button></form></section>
<section class="card" id="results"><h3>خروجی و وضعیت عملیات</h3>
<?php if(!$jobs):?><p class="muted">هنوز عملیاتی ثبت نشده است.</p><?php endif ?>
<?php if($selected&&$selected['kind']==='bulk'):?>
<p>گروه شماره <?= (int)$selected['id']?> · <?=count($links)?> لینک خصوصی، هر حساب در یک خط</p>
<textarea dir="ltr" readonly rows="7" id="links"><?=h(implode("\n",$links))?></textarea>
<button type="button" class="btn primary" onclick="navigator.clipboard.writeText(document.getElementById('links').value).then(()=>this.textContent='کپی شد')">کپی همه لینک‌ها</button>
<?php if($links):?><a class="btn" href="?job=<?=(int)$selected['id']?>&amp;txt=1">دانلود TXT</a><?php endif;endif ?>
<?php foreach($jobs as $j):$meta=json_decode($j['cfg'],true); ?>
<div class="job"><a href="?job=<?=(int)$j['id']?>#results">#<?=(int)$j['id']?> · <?=$j['kind']==='bulk'?'ساخت انبوه':'همگام‌سازی پلن'?> · <?=h($meta['prefix'])?></a>
<progress max="<?=max(1,$j['total'])?>" value="<?=(int)$j['done']?>"></progress><b><?=(int)$j['done']?> از <?=(int)$j['total']?></b>
<span><?=h(['queued'=>'در صف','failed'=>'نیاز به بررسی','done'=>'کامل','cancelled'=>'متوقف'][$j['state']]??'')?> <?=h($j['issue'])?></span>
<?php if(in_array($j['state'],['queued','failed'])):?><form method="post"><?=csrf_field()?><input type="hidden" name="job" value="<?=(int)$j['id']?>">
<?php if($j['state']==='failed'):?><button class="btn" name="action" value="retry">تلاش مجدد</button><?php endif ?>
<button class="btn" name="action" value="cancel" data-ask="باقی عملیات متوقف شود؟">توقف</button></form><?php endif ?></div>
<?php endforeach ?>
<p class="muted">صف هر دقیقه بررسی می‌شود. با توقف، حساب‌های ساخته‌شده باقی می‌مانند.</p></section>
</main>
<script>
if(document.querySelector('.job form'))setInterval(async()=>{
 if(document.hidden||document.activeElement?.closest('#results')||window.getSelection().toString())return;
 try{const res=await fetch(location.href,{cache:'no-store'});if(!res.ok)return;
 const el=new DOMParser().parseFromString(await res.text(),'text/html').getElementById('results');
 if(el)document.getElementById('results').replaceWith(el)}catch{}
},15000);
</script>
<?php page_foot(); ?>
