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
        $rule=compact('sid','gb','hours','base','type')+['ids'=>implode(',',$ids),'iid'=>$ids[0],'proto'=>array_key_first(sxProtocols($type)),'title'=>'هدیه · '.$type,'flow'=>in_array('vless',explode(',',$type))&&!empty($_POST['giftVision'])?'xtls-rprx-vision':''];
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
        $new['rules'][$key]=compact('sid','iid','ids','base','gb','hours','title','type','proto','flow')+['plan'=>0,'days'=>$new['days'],'limit'=>$new['limit']];
    }
    setting_set('sx_trials',json_encode($new));flash('ok','پلن‌های تست ذخیره شدند.');
});
page_head('تست رایگان');
$rules=array_filter($cfg['rules']??[],fn($r)=>isset($r['sid']));
?>
<style>.ov-inb-box{grid-column:1/-1;border:1px solid var(--border,rgba(148,163,184,.22));background:var(--surface,rgba(255,255,255,.03));border-radius:14px;padding:12px 13px;display:flex;flex-direction:column;gap:9px;margin:2px 0 4px}
.ov-inb-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.ov-inb-title{font-size:12.5px;font-weight:800}
.ov-inb-acts{display:flex;align-items:center;gap:6px;flex-wrap:nowrap;flex:1 1 240px;max-width:340px}
.ov-inb-search{width:auto !important;flex:1 1 140px;height:32px !important;margin:0 !important;padding:0 10px !important;border-radius:9px;border:1px solid var(--border,rgba(148,163,184,.25));background:var(--input-bg,rgba(0,0,0,.18));color:inherit;font-size:12px}
#ovInbRefresh{white-space:nowrap;flex-shrink:0;margin:0 !important}
.ov-inb-status{font-size:11.5px;line-height:1.5}
.ov-inb-status.is-err{color:#fb7185;font-weight:700}
.ov-inb-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px;max-height:220px;overflow-y:auto;padding:2px}
.ov-inb-card{text-align:start;font-family:inherit;color:inherit;cursor:pointer;border:1px solid var(--border,rgba(148,163,184,.22));background:var(--input-bg,rgba(0,0,0,.16));border-radius:11px;padding:9px 10px;display:flex;flex-direction:column;gap:5px;transition:border-color .15s,background .15s,transform .12s}
.ov-inb-card:hover{border-color:var(--accent,#e2be5b);transform:translateY(-1px)}
.ov-inb-card.is-sel{border-color:var(--accent,#e2be5b);background:rgba(226,190,91,.14);box-shadow:0 0 0 1px rgba(226,190,91,.45) inset}
.ov-inb-card.is-off{opacity:.65}
.ov-inb-top{display:flex;align-items:center;justify-content:space-between;gap:6px}
.ov-inb-rem{font-size:12.5px;font-weight:800;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ov-inb-id{font-size:11px;font-weight:900;padding:1px 7px;border-radius:999px;background:rgba(226,190,91,.18);color:var(--accent,#e2be5b);direction:ltr;flex-shrink:0}
.ov-inb-tags{display:flex;align-items:center;gap:5px;flex-wrap:wrap;font-size:10.5px;direction:ltr}
.ov-inb-tag{padding:1px 6px;border-radius:6px;background:rgba(148,163,184,.14);font-weight:700}
.ov-inb-tag.is-on{color:#34d399;background:rgba(16,185,129,.16)}
.ov-inb-tag.is-off{color:#fb7185;background:rgba(244,63,94,.16)}
.ov-inb-tag.is-rl{color:#38bdf8;background:rgba(56,189,248,.16)}

[data-vision][hidden]{display:none!important}.wrap{max-width:1100px;margin:auto}[data-delete]{color:#ff879c}
</style>
<?php function sxPicker(){ ?>
<div class="ov-inb-box"><div class="ov-inb-head"><span class="ov-inb-title">📡 انتخاب اینباند از روی پنل سرور</span><div class="ov-inb-acts"><input type="search" class="ov-inb-search" placeholder="جستجو، نام، پورت یا آیدی"><button data-reload class="btn" type="button">🔄 بروزرسانی</button></div></div><div class="ov-inb-status" role="status"></div><div class="ov-inb-grid"></div></div>
<?php } ?>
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
<label data-vision hidden><input type="checkbox" name="giftVision"> VLESS Vision</label>
<textarea class="full" rows="4" name="msg" required maxlength="2500">{hours} ساعت اکانت تست {protocol} با حجم {gb} گیگ برای شما فعال شد.</textarea>
<button class="btn primary">پیش‌نمایش هدیه</button></form>
<?php if(setting_get('sx_gifts_enabled','')||!empty($cfg['direct']))foreach(q('SELECT state,COUNT(*) n FROM sx_gifts GROUP BY state') as $x)echo '<p>'.h($x['state']).' · '.(int)$x['n'].'</p>'; ?></section>
</main>
<script>
window.addEventListener('load',()=>{
 const cache=new Map();
 document.querySelectorAll('[data-test-plan]').forEach(card=>{
  const server=card.querySelector('[data-server]'),list=card.querySelector('[data-inbound]'),status=card.querySelector('[role=status]');
  let seq=0,items=[],selected=list.value.split(',').filter(Boolean);
  const grid=card.querySelector('.ov-inb-grid'),search=card.querySelector('[type=search]');
  function render(){
    list.value=selected.join(',');
    grid.replaceChildren();
    card.querySelector('[data-vision]').hidden=!items.some(x=>x.protocol==='vless'&&selected.includes(String(x.id)));
    status.textContent=items.length+' اینباند · انتخاب شده '+(list.value||'هیچ‌کدام');
    for(const it of items){
      if(![it.id,it.remark,it.protocol,it.network,it.port,it.security].join(' ').toLowerCase().includes(search.value.trim().toLowerCase()))continue;
      const id=String(it.id),sel=selected.includes(id),btn=document.createElement('button');
      btn.type='button';btn.className='ov-inb-card'+(sel?' is-sel':'')+(it.enable?'':' is-off');
      btn.disabled=!it.enable&&!sel;btn.setAttribute('aria-pressed',sel);
      const esc=v=>{const el=document.createElement('span');el.textContent=String(v??'');return el.innerHTML.replaceAll('"','&quot;')};
      const net=it.network?'<span class="ov-inb-tag">'+esc(it.network.toUpperCase())+'</span>':'';
      const sec=it.security&&it.security!=='none'?'<span class="ov-inb-tag is-rl">'+esc(it.security.toUpperCase())+'</span>':'';
      btn.innerHTML=`<div class="ov-inb-top"><span class="ov-inb-rem" title="${esc(it.remark)}">${esc(it.remark||('Inbound #'+it.id))}</span><span class="ov-inb-id">#${it.id}</span></div>
        <div class="ov-inb-tags"><span class="ov-inb-tag">${esc((it.protocol||'').toUpperCase())}</span>${net}${sec}<span class="ov-inb-tag">:${it.port}</span><span class="ov-inb-tag">👥 ${it.clients}</span><span class="ov-inb-tag ${it.enable?'is-on':'is-off'}">${it.enable?'فعال':'خاموش'}</span></div>
      `;
      btn.onclick=()=>{selected=sel?selected.filter(v=>v!==id):[...selected,id];render()};
      grid.append(btn);
    }
  }
  async function load(refresh=false){
    const sid=server.value,request=++seq;items=[];render();
    if(!sid){status.textContent='ابتدا سرور را انتخاب کنید.';return;}
    status.textContent='در حال دریافت از پنل…';
    try{
      if(refresh||!cache.has(sid))cache.set(sid,api('inbounds_list',{server_id:sid}));
      const data=await cache.get(sid);
      if(request!==seq)return;
      if(!Array.isArray(data?.inbounds)||data.error)throw Error(data?.error||'دریافت ناموفق بود.');
      items=data.inbounds;render();
    }catch(e){if(request===seq){cache.delete(sid);status.textContent=e.message;}}
  }
  server.onchange=()=>{selected=[];search.value='';load()};
  search.oninput=render;
  card.querySelector('[data-reload]').onclick=()=>load(true);
  const del=card.querySelector('[data-delete]');
  if(del)del.onclick=()=>{if(confirm('این تست پس از ذخیره حذف شود؟')){card.querySelector('[name^=remove]').value='1';card.style.display='none'}};
  load();
 });
});
</script>
<?php page_foot(); ?>
