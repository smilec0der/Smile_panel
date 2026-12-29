<?php
require __DIR__.'/includ/ui.php';
require_once __DIR__.'/../settings/trials.php';
require_once __DIR__.'/../settings/smile.php';
require_once __DIR__.'/../settings/xui_compat.php';
$connection=$conn;
$cfg=json_decode(setting_get('sx_trials','{}'),true)?:[];
$servers=q("SELECT id,title FROM server_info WHERE active=1 AND state=1");
handle_post(function($a)use($cfg,$servers){
    q(SX_TRIAL_DDL);q(SX_GIFT_DDL);
    if($a==='preview'){
        $sid=post_int('giftServer');$ids=smile_plan_ids((int)post_str('giftIds'),post_str('giftIds'));
        $gb=round((float)$_POST['giftGb'],3);$hours=post_int('giftHours')+24*post_int('giftDays');
        $base=rtrim(post_str('giftBase'),'/');
        if(!in_array($sid,array_column($servers,'id'))||$gb<0.001||$gb>1000||$hours<1||$hours>8760||!filter_var($base,FILTER_VALIDATE_URL)||!preg_match('~^https://[^@?#]+$~D',$base))throw new RuntimeException('مشخصات هدیه را بررسی کنید.');
        $type=implode(',',smile_validate($ids,smile_panel_list($sid)));
        $rule=['rates'=>sxRates($_POST,'Gift')]+compact('sid','gb','hours','base','type')+['ids'=>implode(',',$ids),'iid'=>$ids[0],'proto'=>array_key_first(sxProtocols($type)),'title'=>'هدیه · '.$type,'flow'=>in_array('vless',explode(',',$type))&&!empty($_POST['giftVision'])?'xtls-rprx-vision':''];
        $msg=trim((string)($_POST['msg']??''));
        if(empty($rule['sid'])||!$msg||mb_strlen($msg)>2500)throw new RuntimeException('پلن و متن پیام را بررسی کنید.');
        $msg=strtr($msg,['{hours}'=>$rule['hours'],'{gb}'=>$rule['gb'],'{protocol}'=>implode(' + ',array_column(sxProtocols($type),0))]);
        $_SESSION['sxGift']=['batch'=>bin2hex(random_bytes(16)),'rule'=>$rule,'msg'=>$msg,'until'=>time()+600];
        return;
    }
    if($a==='cancel'){unset($_SESSION['sxGift']);return;}
    if($a==='send'){
        $p=$_SESSION['sxGift']??[];
        if(empty($p)||$p['until']<time()||$p['batch']!==post_str('batch'))throw new RuntimeException('پیش‌نمایش را تکرار کنید.');
        setting_set("sx_gifts_enabled","1");
        $n=q("INSERT INTO sx_gifts(batch,uid,uuid,rule,message) SELECT ?,userid,NULL,?,? FROM users WHERE userid>0 AND COALESCE(step,'')<>'banned'",'sss',$p['batch'],json_encode($p['rule']),$p['msg']);
        unset($_SESSION['sxGift']);flash('ok',"تعداد $n هدیه در صف قرار گرفت.");return;
    }
    if($a!=='save')return;
    $new=['direct'=>true,'days'=>post_int('days'),'limit'=>post_int('limit'),'rules'=>[]];
    if($new['days']<1||$new['days']>3650||$new['limit']<1||$new['limit']>100)throw new RuntimeException('بازه نامعتبر است.');
    foreach($_POST['iid']??[] as $i=>$value){
        if(!empty($_POST['remove'][$i]))continue;
        if(trim($value)===''){
            if(!empty($_POST['sid'][$i])||trim($_POST['title'][$i])!==''||$i<count(array_filter($cfg['rules']??[],fn($r)=>isset($r['sid']))))throw new RuntimeException('برای هر تست یک اینباند فعال انتخاب کنید.');
            continue;
        }
        $sid=(int)$_POST['sid'][$i];$selected=smile_plan_ids((int)$value,$value);$ids=implode(',',$selected);$iid=$selected[0];$base=rtrim(trim($_POST['base'][$i]),'/');
        $gb=round((float)$_POST['gb'][$i],3);$hours=(int)$_POST['hours'][$i];$title=mb_substr(trim($_POST['title'][$i]),0,45);
        if(!in_array($sid,array_column($servers,'id'))||!$title||$iid<1||$gb<0.001||$gb>1000||$hours<1||$hours>8760||!filter_var($base,FILTER_VALIDATE_URL)||!preg_match('~^https://[^@?#]+$~D',$base))throw new RuntimeException('مشخصات تست یا نشانی ساب نامعتبر است.');
        $list[$sid]??=smile_panel_list($sid);
        $type=implode(',',smile_validate($selected,$list[$sid]));$proto=array_key_first(sxProtocols($type));
        $flow=in_array('vless',explode(',',$type))&&($_POST['flow'][$i]??'')==='vision'?'xtls-rprx-vision':'';
        $old=array_values(array_filter($cfg['rules']??[],fn($r)=>isset($r['sid'])))[$i]??null;
        $key=(string)($_POST['ruleKey'][$i]??'');
        if(!$old || !isset($cfg['rules'][$key]) || $cfg['rules'][$key]!==$old || isset($new['rules'][$key])){
            if($old)throw new RuntimeException('فهرست تست تغییر کرده است. صفحه را تازه کنید.');
            $key='t'.bin2hex(random_bytes(8));
        }
        $new['rules'][$key]=['rates'=>sxRates($_POST,'',$i)]+compact('sid','iid','ids','base','gb','hours','title','type','proto','flow')+['plan'=>0,'days'=>$new['days'],'limit'=>$new['limit']];
    }
    setting_set('sx_trials',json_encode($new));flash('ok','پلن‌های تست ذخیره شدند.');
});
page_head('تست رایگان');
$rules=array_filter($cfg['rules']??[],fn($r)=>isset($r['sid']));
?>
<?php require __DIR__.'/includ/sxPicker.php'; ?>
<main class="wrap">
<?php if($p=$_SESSION['sxGift']??null): ?>
<section class="card"><h3>تأیید هدیه برای <?= (int)qv("SELECT COUNT(*) FROM users WHERE userid>0 AND COALESCE(step,'')<>'banned'") ?> کاربر</h3>
<p><?= h($p['rule']['title']) ?> · سرور <?= (int)$p['rule']['sid'] ?> · اینباند <?= h($p['rule']['ids']??$p['rule']['iid']) ?> · <?= h($p['rule']['gb']) ?> گیگ · <?= h($p['rule']['hours']) ?> ساعت</p><pre style="white-space:pre-wrap"><?= h($p['msg']) ?></pre>
<p>برای هر نفر یک حساب جدا ساخته می‌شود و لینک شخصی به پیام اضافه می‌شود. قبل از تأیید ظرفیت سرور را بررسی کنید.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="batch" value="<?=h($p['batch'])?>"><button class="btn primary" name="action" value="send">تأیید ساخت و ارسال برای همه</button><button class="btn" name="action" value="cancel">لغو</button></form></section>
<?php endif ?>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save">
<section class="card"><h3>سهمیه هر کاربر برای هر پلن به‌صورت مستقل</h3><label>تعداد دفعات<input type="number" min="1" name="limit" value="<?= (int)($cfg['limit']??1) ?>"></label><label>در چند روز گذشته<input type="number" min="1" name="days" value="<?= (int)($cfg['days']??30) ?>"></label>
<p>هر تست تک‌کاربره است. مثلاً با سهمیهٔ ۱ بار در ۳۰ روز، دریافت تست وایرگارد مانع دریافت تست V2Ray نمی‌شود. برای افزودن، ردیف آخر را پر و ذخیره کنید. نوع پروتکل از روی اینباند تعیین می‌شود.</p>
<?php if(!$rules&&!empty($cfg['rules'])): ?><p>تست‌های قبلی تا اولین ذخیره فعال هستند. ذخیره، فهرست قبلی را با ردیف‌های زیر جایگزین می‌کند.</p><?php endif ?></section>
<?php foreach([...array_values($rules),[]] as $i=>$r): ?>
<section class="card grid" data-test-plan><h3 class="full"><?= $r?h(implode(' + ',array_column(sxProtocols($r['type']),0))):'افزودن تست' ?></h3>
<input type="hidden" name="ruleKey[<?=$i?>]" value="<?=h(array_keys($rules)[$i]??'')?>">
<label>نام تست<input name="title[<?=$i?>]" value="<?=h($r['title']??'')?>"></label>
<label>سرور<select data-server name="sid[<?=$i?>]"><option value="">انتخاب سرور</option><?php foreach($servers as $s): ?><option value="<?=$s['id']?>" <?= ($r['sid']??0)==$s['id']?'selected':'' ?>><?=h($s['title'])?></option><?php endforeach ?></select></label>
<input type="hidden" data-inbound name="iid[<?=$i?>]" value="<?=h($r['ids']??$r['iid']??'')?>">
<?php sxPicker() ?>
<label>آدرس ساب پنل مبدأ بدون شناسه (نه مسیر /s/ ربات)<input name="base[<?=$i?>]" dir="ltr" placeholder="https://domain/sub" value="<?=h($r['base']??'')?>"></label>
<label>حجم به گیگ<input type="number" min=".001" step=".001" name="gb[<?=$i?>]" value="<?=h($r['gb']??0.5)?>"></label>
<label>اعتبار به ساعت<input type="number" min="1" name="hours[<?=$i?>]" value="<?=h($r['hours']??2)?>"></label>
<?php sxRateForm($r['rates']??[],'['.$i.']') ?>
<label data-vision hidden><input type="checkbox" name="flow[<?=$i?>]" value="vision" <?= !empty($r['flow'])?'checked':'' ?>> VLESS Vision</label>
<?php if($r): ?><button type="button" class="btn" data-delete>حذف تست</button><input type="hidden" name="remove[<?=$i?>]" value="0"><?php endif ?></section>
<?php endforeach ?><button class="btn primary">ذخیره تنظیمات تست</button></form>
<section class="card"><h3>هدیه همگانی خارج از سهمیه</h3>
<form method="post" class="grid" data-test-plan><?=csrf_field()?><input type="hidden" name="action" value="preview">
<label>سرور<select name="giftServer" data-server required><option value="">انتخاب سرور</option><?php foreach($servers as $srv): ?><option value="<?=$srv['id']?>"><?=h($srv['title'])?></option><?php endforeach ?></select></label>
<label>آدرس پایه ساب<input name="giftBase" type="url" required dir="ltr"></label>
<label>روز<input type="number" min="0" name="giftDays" value="0" required></label>
<label>ساعت اضافه<input type="number" min="0" name="giftHours" value="2" required></label>
<label>حجم مشترک به گیگ<input name="giftGb" type="number" min=".001" step=".001" value="1" required></label>
<input type="hidden" data-inbound name="giftIds"><?php sxPicker() ?>
<?php sxRateForm([],'Gift') ?>
<label data-vision hidden><input type="checkbox" name="giftVision"> VLESS Vision</label>
<textarea class="full" rows="4" name="msg" required maxlength="2500">{hours} ساعت اکانت تست {protocol} با حجم {gb} گیگ برای شما فعال شد.</textarea>
<button class="btn primary">پیش‌نمایش هدیه</button></form>
<?php if(setting_get('sx_gifts_enabled','')||!empty($cfg['direct']))foreach(q('SELECT state,COUNT(*) n FROM sx_gifts GROUP BY state') as $x)echo '<p>'.h($x['state']).' · '.(int)$x['n'].'</p>'; ?></section>
</main>

<?php page_foot(); ?>
