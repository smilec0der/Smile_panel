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
        $rule=$cfg['rules'][post_str('key',20)]??null;
        $msg=trim((string)($_POST['msg']??''));
        if(empty($rule['sid'])||!$msg||mb_strlen($msg)>2500)throw new RuntimeException('پلن و متن پیام را بررسی کنید.');
        $msg=strtr($msg,['{hours}'=>$rule['hours'],'{gb}'=>$rule['gb'],'{protocol}'=>SX_PROTOCOLS[$rule['proto']][0]]);
        $_SESSION['sxGift']=['batch'=>bin2hex(random_bytes(16)),'rule'=>$rule,'msg'=>$msg,'until'=>time()+600];
        return;
    }
    if($a==='cancel'){unset($_SESSION['sxGift']);return;}
    if($a==='send'){
        $p=$_SESSION['sxGift']??[];
        if(empty($p)||$p['until']<time()||$p['batch']!==post_str('batch')||!in_array($p['rule'],$cfg['rules'],true))throw new RuntimeException('پیش‌نمایش را تکرار کنید.');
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
        $sid=(int)$_POST['sid'][$i];$iid=(int)$value;$base=rtrim(trim($_POST['base'][$i]),'/');
        $gb=round((float)$_POST['gb'][$i],3);$hours=(int)$_POST['hours'][$i];$title=mb_substr(trim($_POST['title'][$i]),0,45);
        if(!in_array($sid,array_column($servers,'id'))||!$title||$iid<1||$gb<0.001||$gb>1000||$hours<1||$hours>8760||!filter_var($base,FILTER_VALIDATE_URL)||!preg_match('~^https://[^@?#]+$~D',$base))throw new RuntimeException('مشخصات تست یا نشانی ساب نامعتبر است.');
        $list[$sid]??=smile_panel_list($sid);
        $type=smile_validate([$iid],$list[$sid])[0];$proto=array_key_first(sxProtocols($type));
        $flow=($_POST['flow'][$i]??'')==='vision'?'xtls-rprx-vision':'';
        $key='t'.substr(hash('sha256',"$sid/$iid/$base/$type/$gb/$hours/$flow"),0,15);
        $new['rules'][$key]=compact('sid','iid','base','gb','hours','title','type','proto','flow')+['plan'=>0,'days'=>$new['days'],'limit'=>$new['limit']];
    }
    setting_set('sx_trials',json_encode($new));flash('ok','پلن‌های تست ذخیره شدند.');
});
page_head('تست رایگان');
$rules=array_filter($cfg['rules']??[],fn($r)=>isset($r['sid']));
?>
<main class="wrap">
<?php if($p=$_SESSION['sxGift']??null): ?>
<section class="card"><h3>تأیید هدیه برای <?= (int)qv("SELECT COUNT(*) FROM users WHERE userid>0 AND COALESCE(step,'')<>'banned'") ?> کاربر</h3>
<p><?= h($p['rule']['title']) ?> · <?= h($p['rule']['gb']) ?> گیگ · <?= h($p['rule']['hours']) ?> ساعت</p><pre style="white-space:pre-wrap"><?= h($p['msg']) ?></pre>
<p>برای هر نفر یک حساب جدا ساخته می‌شود و لینک شخصی به پیام اضافه می‌شود. قبل از تأیید ظرفیت سرور را بررسی کنید.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="batch" value="<?=h($p['batch'])?>"><button class="btn primary" name="action" value="send">تأیید ساخت و ارسال برای همه</button><button class="btn" name="action" value="cancel">لغو</button></form></section>
<?php endif ?>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save">
<section class="card"><h3>سهمیه مشترک هر کاربر</h3><label>تعداد دفعات<input type="number" min="1" name="limit" value="<?= (int)($cfg['limit']??1) ?>"></label><label>در چند روز گذشته<input type="number" min="1" name="days" value="<?= (int)($cfg['days']??30) ?>"></label>
<p>هر تست تک‌کاربره و مستقل از پلن فروش است. برای افزودن، ردیف آخر را پر و ذخیره کنید. نوع پروتکل از روی اینباند تعیین می‌شود.</p>
<?php if(!$rules&&!empty($cfg['rules'])): ?><p>تست‌های قبلی تا اولین ذخیره فعال هستند. ذخیره، فهرست قبلی را با ردیف‌های زیر جایگزین می‌کند.</p><?php endif ?></section>
<?php foreach([...array_values($rules),[]] as $i=>$r): ?>
<section class="card grid" data-test-plan><h3 class="full"><?= $r?h(SX_PROTOCOLS[$r['proto']][0]):'افزودن تست' ?></h3>
<label>نام تست<input name="title[<?=$i?>]" value="<?=h($r['title']??'')?>"></label>
<label>سرور<select data-server name="sid[<?=$i?>]"><option value="">انتخاب سرور</option><?php foreach($servers as $s): ?><option value="<?=$s['id']?>" <?= ($r['sid']??0)==$s['id']?'selected':'' ?>><?=h($s['title'])?></option><?php endforeach ?></select></label>
<div class="full">
<label>اینباند تست<select data-inbound name="iid[<?=$i?>]" data-current="<?= (int)($r['iid']??0) ?>" style="width:100%;max-width:100%"></select></label>
<button type="button" class="btn" data-reload>بازخوانی اینباندها</button>
<small role="status"></small></div>
<label>آدرس پایه ساب بدون شناسه<input name="base[<?=$i?>]" dir="ltr" placeholder="https://domain/sub" value="<?=h($r['base']??'')?>"></label>
<label>حجم به گیگ<input type="number" min=".001" step=".001" name="gb[<?=$i?>]" value="<?=h($r['gb']??0.5)?>"></label>
<label>اعتبار به ساعت<input type="number" min="1" name="hours[<?=$i?>]" value="<?=h($r['hours']??2)?>"></label>
<label><input type="checkbox" name="flow[<?=$i?>]" value="vision" <?= !empty($r['flow'])?'checked':'' ?>> VLESS Vision</label>
<?php if($r): ?><label><input type="checkbox" name="remove[<?=$i?>]" value="1"> حذف</label><?php endif ?></section>
<?php endforeach ?><button class="btn primary">ذخیره تنظیمات تست</button></form>
<?php if($rules): ?><section class="card"><h3>هدیه همگانی خارج از سهمیه</h3>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="preview"><select name="key"><?php foreach($rules as $k=>$r): ?><option value="<?=h($k)?>"><?=h($r['title'])?></option><?php endforeach ?></select>
<textarea name="msg" required maxlength="2500">{hours} ساعت اکانت تست {protocol} با حجم {gb} گیگ برای شما فعال شد.</textarea>
<button class="btn primary">پیش‌نمایش هدیه</button></form>
<?php foreach(q('SELECT state,COUNT(*) n FROM sx_gifts GROUP BY state') as $x)echo '<p>'.h($x['state']).' · '.(int)$x['n'].'</p>'; ?></section><?php endif ?>
</main>
<script>
window.addEventListener('load',()=>{
 const cache=new Map();
 document.querySelectorAll('[data-test-plan]').forEach(card=>{
  const server=card.querySelector('[data-server]'),list=card.querySelector('[data-inbound]'),status=card.querySelector('[role=status]');
  let seq=0, selected=Number(list.dataset.current);
  async function load(refresh=false){
   const sid=server.value,request=++seq;
   list.replaceChildren(new Option('انتخاب اینباند',''));
   status.textContent='';
   if(!sid){status.textContent='ابتدا سرور را انتخاب کنید.';return;}
   status.textContent='در حال دریافت از پنل…';
   try{
    if(refresh||!cache.has(sid))cache.set(sid,api('inbounds_list',{server_id:sid}));
    const data=await cache.get(sid);
    if(request!==seq)return;
    if(!Array.isArray(data?.inbounds)||data.error)throw Error(data?.error||'دریافت ناموفق بود.');
    for(const row of data.inbounds){
     const opt=new Option([row.remark||'بدون نام',row.protocol,':'+row.port,'#'+row.id,row.enable?'فعال':'خاموش'].join(' · '),row.id);
     opt.disabled=!row.enable;
     list.add(opt);
     if(row.enable&&Number(row.id)===selected)list.value=row.id;
    }
    status.textContent=selected&&!list.value?'اینباند قبلی در دسترس نیست. دوباره انتخاب کنید.':data.inbounds.length?data.inbounds.length+' اینباند':'اینباندی پیدا نشد.';
   }catch(e){if(request===seq){cache.delete(sid);status.textContent=e.message||'اتصال ناموفق بود.';}}
  }
  server.onchange=()=>{selected=0;load()};
  list.onchange=()=>{selected=Number(list.value);status.textContent=''};
  card.querySelector('[data-reload]').onclick=()=>load(true);
  load();
 });
});
</script><?php page_foot(); ?>
