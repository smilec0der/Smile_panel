<?php
/**
 * v89: «لوگو و آیکون» in «ظاهر اپ». One main logo for everywhere, and optionally an own one per place; each is tidied
 * for where it is shown (the icon and the app header keep only the mark, the download page can keep the words),
 * with live previews: the phone's home screen, the Windows taskbar, the app header and the download page.
 * Included by app_brand.php inside its form ($c = app_cfg()).
 */
$lgV = function ($f) { return substr(md5((string)$f), 0, 6); };
$hasMain = ($c['logo_raw'] ?: $c['logo']) !== '';
$iconSrc = app_logo_file('icon') !== '' ? 'app_brand.php?logo=icon&v=' . $lgV(app_logo_file('icon')) : '';
$headSrc = $c['logo'] !== '' ? 'app_brand.php?logo=1&v=' . $lgV($c['logo']) : '';
$dlSrc = $c['logo_dl'] !== '' ? 'app_brand.php?logo=dl&v=' . $lgV($c['logo_dl']) : '';
$bgAuto = $c['logo_bg_auto'] ?: '#FFFFFF';
$slots = [
    'icon' => ['آیکون برنامه', 'روی گوشی و ویندوز؛ فقط نماد، بدون نوشته'],
    'head' => ['داخل برنامه', 'لوگوی کوچک کنار اسم برنامه'],
    'dl'   => ['صفحهٔ دانلود', 'لوگوی بزرگ بالای صفحه؛ نوشته می‌ماند'],
];
?>
<section class="card" style="margin-top:16px" id="logoSec">
  <div class="section-head"><h2>لوگو و آیکون</h2><span class="muted small">آیکون در نسخهٔ بعدی برنامه عوض می‌شود؛ بقیه همان لحظه</span></div>

  <div class="lg-up">
    <div class="lg-main">
      <span class="lbl">لوگوی اصلی <small class="muted">(برای همه‌جا)</small></span>
      <label class="lg-drop">
        <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" data-slot="main">
        <span class="lg-th" data-th="main"><?= $hasMain ? '<img alt="" src="app_brand.php?logo=raw&v=' . $lgV($c['logo_raw'] ?: $c['logo']) . '">' : '' ?></span>
        <span><b>انتخاب فایل</b><small>PNG، JPG یا WEBP تا ۳ مگابایت؛ بهتر است PNG با پس‌زمینهٔ شفاف یا ساده باشد</small></span>
      </label>
      <?php if ($hasMain): ?><label class="check"><input type="checkbox" name="nologo" value="1"> حذف لوگو</label><?php endif; ?>
      <label class="check lg-tidy"><input type="checkbox" name="logo_tidy" value="1" <?= (int)$c['logo_tidy'] ? 'checked' : '' ?>><span><b>آماده‌سازی خودکار</b><small class="muted">پس‌زمینهٔ ساده حذف، حاشیه‌ها بریده، نوشتهٔ زیر نماد برای آیکون جدا و نماد وسط قرار می‌گیرد</small></span></label>
    </div>
    <div class="lg-own">
      <span class="lbl">جداگانه برای هر جا <small class="muted">(اختیاری؛ خالی = لوگوی اصلی)</small></span>
      <?php foreach ($slots as $k => [$t, $d]): $has = $c["logo_{$k}_raw"] !== ''; ?>
      <div class="lg-slot">
        <label class="lg-drop sm">
          <input type="file" name="logo_<?= $k ?>" accept="image/png,image/jpeg,image/webp" data-slot="<?= $k ?>">
          <span class="lg-th" data-th="<?= $k ?>"><?= $has ? '<img alt="" src="app_brand.php?logo=raw_' . $k . '&v=' . $lgV($c["logo_{$k}_raw"]) . '">' : '' ?></span>
          <span><b><?= $t ?></b><small><?= $d ?></small></span>
        </label>
        <?php if ($has): ?><label class="check sm"><input type="checkbox" name="nologo_<?= $k ?>" value="1"> برداشتن</label><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="lg-opts">
    <div class="ic-row"><span class="lbl">رنگ پشت نماد</span>
      <label class="check"><input type="checkbox" name="logo_bg_auto" value="1" <?= $c['logo_bg'] === '' ? 'checked' : '' ?>> خودکار <small class="muted">(هم‌خوان با رنگ نماد)</small></label>
      <input type="color" name="logo_bg" value="<?= h($c['logo_bg'] ?: $bgAuto) ?>">
      <span class="sw-pre"><?php foreach (['#FFFFFF', '#0B0D1A', '#F4F6FB', $c['accent'], $c['accent2'], '#111827'] as $sc): ?><button type="button" style="background:<?= h($sc) ?>" data-bg="<?= h($sc) ?>" aria-label="<?= h($sc) ?>"></button><?php endforeach; ?></span></div>
    <div><span class="lbl">شکل آیکون در اندروید</span><div class="seg"><?php foreach (APP_ICON_SHAPES as $k => $l): ?><label><input type="radio" name="icon_shape" value="<?= $k ?>" <?= ($c['icon_shape'] ?: 'squircle') === $k ? 'checked' : '' ?>><span><i class="sh sh-<?= $k ?>"></i><?= $l ?></span></label><?php endforeach; ?></div></div>
    <div class="ic-row"><span class="lbl">نشانهٔ وصل بودن در ویندوز</span><input type="color" name="icon_on" value="<?= h($c['icon_on'] ?: '#20D68C') ?>">
      <span class="sw-pre"><?php foreach (['#20D68C', '#22C55E', '#3B82F6', '#06B6D4', '#A855F7', '#F59E0B'] as $sc): ?><button type="button" style="background:<?= $sc ?>" data-on="<?= $sc ?>" aria-label="<?= $sc ?>"></button><?php endforeach; ?></span></div>
    <input type="hidden" name="icon_fit" value="fill"><input type="hidden" name="icon_style" value="dot">
  </div>

  <p class="lg-busy muted small" hidden>در حال آماده‌سازی پیش‌نمایش…</p>
  <p class="lg-err" hidden></p>

  <div class="lg-pv">
    <figure>
      <div class="pv-phone">
        <div class="pv-grid">
          <div><i class="ph ph1"></i><span>پیام‌ها</span></div>
          <div><i class="ap" data-pv="icon"><img alt=""></i><span data-name></span></div>
          <div><i class="ph ph2"></i><span>دوربین</span></div>
          <div><i class="ph ph3"></i><span>نقشه</span></div>
          <div><i class="ph ph4"></i><span>تنظیمات</span></div>
          <div><i class="ph ph5"></i><span>موسیقی</span></div>
          <div><i class="ph ph6"></i><span>عکس‌ها</span></div>
          <div><i class="ph ph7"></i><span>ساعت</span></div>
        </div>
      </div>
      <figcaption>صفحهٔ گوشی (اندروید)</figcaption>
    </figure>
    <figure>
      <div class="pv-task">
        <i class="tb tb1"></i><i class="tb tb2"></i><i class="tb tb3"></i>
        <i class="wn" data-pv="win"><img alt=""></i>
        <i class="wn on" data-pv="win"><img alt=""><b></b></i>
        <i class="tb tb4"></i>
      </div>
      <figcaption>نوار وظیفهٔ ویندوز <small>(دومی: وقتی وصل است)</small></figcaption>
    </figure>
    <figure>
      <div class="pv-head">
        <i class="hd" data-pv="head"><img alt=""></i>
        <div><b data-name></b><small><?= h($c['slogan'] ?: 'اتصال امن و پرسرعت') ?></small></div>
      </div>
      <figcaption>داخل برنامه</figcaption>
    </figure>
    <figure>
      <div class="pv-dl">
        <i class="dl" data-pv="dl"><img alt=""></i>
        <b data-name></b>
        <span class="btn-mock">دانلود برای اندروید</span>
      </div>
      <figcaption>صفحهٔ دانلود</figcaption>
    </figure>
  </div>
</section>
<style>
#logoSec .lbl{display:block;font-size:13px;font-weight:700;margin-bottom:8px}
.lg-up{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr);gap:20px}@media(max-width:900px){.lg-up{grid-template-columns:1fr}}
.lg-main,.lg-own{display:grid;gap:10px;align-content:start}
.lg-drop{display:flex;align-items:center;gap:14px;padding:14px;border:1.5px dashed var(--line);border-radius:16px;cursor:pointer;margin:0;transition:border-color .2s}
.lg-drop:hover{border-color:var(--accent,#7c5cff)}.lg-drop input{position:absolute;opacity:0;width:1px;height:1px}
.lg-drop b{display:block;font-size:14px}.lg-drop small{display:block;color:var(--muted);font-size:12px;margin-top:3px;line-height:1.7}
.lg-drop.sm{padding:10px}
.lg-th{flex:none;width:64px;height:64px;border-radius:14px;display:grid;place-items:center;overflow:hidden;
  background:repeating-conic-gradient(rgba(127,127,127,.18) 0 25%,transparent 0 50%) 0 0/12px 12px}
.lg-drop.sm .lg-th{width:46px;height:46px;border-radius:11px}
.lg-th img{max-width:100%;max-height:100%;object-fit:contain}
.lg-th:empty::after{content:"+";font-size:22px;color:var(--muted)}
.lg-slot{display:flex;align-items:center;gap:10px}.lg-slot .lg-drop{flex:1}.check.sm{font-size:12px;white-space:nowrap}
.lg-opts{display:grid;gap:14px;margin-top:18px}
.lg-opts .seg{display:flex;flex-wrap:wrap;gap:8px}.lg-opts .seg label{margin:0}.lg-opts .seg input{position:absolute;opacity:0}
.lg-opts .seg span{display:inline-flex;align-items:center;gap:8px;padding:8px 13px;border-radius:12px;border:1px solid var(--line);cursor:pointer;font-size:13px}
.lg-opts .seg input:checked+span{border-color:var(--accent,#7c5cff);background:color-mix(in srgb,var(--accent,#7c5cff) 14%,transparent);font-weight:700}
.sh{width:16px;height:16px;background:currentColor;opacity:.7}.sh-squircle{border-radius:30%}.sh-circle{border-radius:50%}.sh-rounded{border-radius:22%}.sh-square{border-radius:2px}
.ic-row{display:flex;flex-wrap:wrap;align-items:center;gap:10px}.ic-row .lbl{width:100%;margin:0!important}
.ic-row input[type=color]{width:46px;height:34px;border:0;background:none;padding:0;cursor:pointer}
.sw-pre{display:flex;gap:6px}.sw-pre button{width:24px;height:24px;border-radius:50%;border:2px solid color-mix(in srgb,var(--text,#fff) 25%,transparent);cursor:pointer}
.lg-tidy{align-items:flex-start}.lg-tidy b{display:block;font-size:13px}.lg-tidy small{display:block;font-size:12px;line-height:1.8;margin-top:2px}
.lg-err{color:#ef4444;font-size:13px;margin:10px 0 0}
.lg-pv{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;margin-top:20px}
.lg-pv figure{margin:0}.lg-pv figcaption{text-align:center;font-size:12px;color:var(--muted);margin-top:8px}
.lg-pv [data-pv]{--bg:#fff;position:relative;display:grid;place-items:center;overflow:hidden;font-style:normal}
.lg-pv [data-pv] img{display:block;object-fit:contain}
.lg-pv [data-pv].letter img{display:none}.lg-pv [data-pv].letter::after{content:attr(data-l);font-weight:900;color:var(--fg,#111)}
/* android home screen */
.pv-phone{height:230px;border-radius:22px;padding:22px 14px;background:radial-gradient(circle at 20% 15%,#5b7cfa,transparent 55%),radial-gradient(circle at 85% 90%,#f472b6,transparent 50%),#1e1b4b}
.pv-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:18px 6px;text-align:center}
.pv-grid span{display:block;color:#fff;font-size:10px;margin-top:5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-shadow:0 1px 3px rgba(0,0,0,.5)}
.pv-grid i{display:block;width:46px;height:46px;max-width:100%;margin:auto;border-radius:30%;box-shadow:0 3px 8px rgba(0,0,0,.25)}
.pv-grid i.ap{background:var(--bg)}.pv-grid i.ap img{width:72%;height:72%}
.pv-grid i.ap.s-circle{border-radius:50%}.pv-grid i.ap.s-circle img{width:66%;height:66%}.pv-grid i.ap.s-rounded{border-radius:22%}.pv-grid i.ap.s-square{border-radius:8%}
.ph{position:relative}.ph::after{content:"";position:absolute;inset:30%;border-radius:50%;background:rgba(255,255,255,.9)}
.ph1{background:#22c55e}.ph2{background:#334155}.ph2::after{inset:28%;border:4px solid #fff;background:none}.ph3{background:#f59e0b}.ph3::after{border-radius:50% 50% 50% 0;transform:rotate(-45deg)}
.ph4{background:#64748b}.ph4::after{inset:26%;border:5px dotted #fff;background:none}.ph5{background:#ef4444}.ph5::after{inset:32% 34%;border-radius:3px}
.ph6{background:linear-gradient(135deg,#fbbf24,#ec4899,#6366f1)}.ph7{background:#0f172a}.ph7::after{inset:24%;border:3px solid #fff;background:none}
/* windows taskbar */
.pv-task{height:230px;border-radius:18px;display:flex;align-items:flex-end;justify-content:center;gap:12px;padding:14px;
  background:linear-gradient(180deg,#3b82f6 0,#1d4ed8 55%,#0b1020 55.1%) no-repeat,#0b1020;background-size:100% 82%;position:relative}
.pv-task::before{content:"";position:absolute;left:0;right:0;bottom:0;height:56px;border-radius:0 0 18px 18px;background:rgba(20,22,32,.92)}
.pv-task i{position:relative;z-index:1;display:block;flex:none;width:30px;height:30px;margin-bottom:6px}
.tb{border-radius:7px}.tb1{background:linear-gradient(135deg,#60a5fa,#2563eb)}.tb2{background:#facc15;border-radius:4px 4px 7px 7px}.tb3{background:radial-gradient(circle,#fff 30%,#0ea5e9 32%);border-radius:50%}.tb4{background:#e11d48}
.wn img{width:100%;height:100%}.wn b{position:absolute;right:-3px;bottom:-3px;width:12px;height:12px;border-radius:50%;background:var(--on,#20D68C);border:2px solid #14161f}
.wn.letter{background:var(--bg);border-radius:8px}
/* app header */
.pv-head{height:230px;border-radius:18px;padding:18px;display:flex;gap:12px;align-items:flex-start;background:linear-gradient(160deg,#141633,#05061a)}
.pv-head .hd{flex:none;width:46px;height:46px;border-radius:30%;background:var(--bg);box-shadow:0 6px 16px rgba(0,0,0,.35)}.pv-head .hd img{width:78%;height:78%}
.pv-head b{display:block;color:#fff;font-size:15px}.pv-head small{display:block;color:#9aa0c3;font-size:11px;margin-top:3px}
/* download page */
.pv-dl{height:230px;border-radius:18px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;background:radial-gradient(circle at 50% 20%,#23265a,#05061a 70%)}
.pv-dl .dl{width:84px;height:84px;border-radius:28%;background:var(--bg);box-shadow:0 10px 26px rgba(0,0,0,.45)}.pv-dl .dl img{width:78%;height:78%}
.pv-dl .dl.own{background:none;box-shadow:none;width:140px;height:84px;border-radius:0}.pv-dl .dl.own img{width:100%;height:100%}
.pv-dl b{color:#fff;font-size:16px}.btn-mock{font-size:11px;color:#fff;padding:7px 16px;border-radius:12px;background:linear-gradient(90deg,<?= h($c['accent']) ?>,<?= h($c['accent2']) ?>)}
</style>
<script>
(function(){
 var sec=document.getElementById('logoSec'); if(!sec) return;
 var csrf=(document.querySelector('#brF [name=csrf]')||{}).value||'';
 var S={main:<?= json_encode($iconSrc) ?>, head:<?= json_encode($headSrc) ?>, dl:<?= json_encode($dlSrc) ?>, icon:<?= json_encode($iconSrc) ?>,
        own:{icon:<?= json_encode($c['logo_icon_raw'] !== '') ?>, head:<?= json_encode($c['logo_head_raw'] !== '') ?>, dl:<?= json_encode($c['logo_dl_raw'] !== '') ?>},
        bgAuto:<?= json_encode($bgAuto) ?>};
 // the main logo feeds every place that has no logo of its own
 if(!S.own.icon) S.icon=S.main; if(!S.own.head && !S.head) S.head=S.main;
 var f=document.getElementById('brF');
 function val(n){var e=f.querySelector('[name='+n+']:checked')||f.querySelector('[name='+n+']');return e?e.value:'';}
 function bg(){return f.querySelector('[name=logo_bg_auto]').checked?S.bgAuto:f.querySelector('[name=logo_bg]').value;}
 function name(){return (f.querySelector('[name=name]')||{}).value||<?= json_encode(app_brand_name(), JSON_UNESCAPED_UNICODE) ?>;}
 function lum(h){h=h.replace('#','');var r=parseInt(h.substr(0,2),16),g=parseInt(h.substr(2,2),16),b=parseInt(h.substr(4,2),16);return (.2126*r+.7152*g+.0722*b)/255;}
 function put(el,src){var im=el.querySelector('img');var l=(name()||'?').slice(0,1);
   if(src){im.src=src;el.classList.remove('letter');}else{el.classList.add('letter');el.dataset.l=l;}}
 function render(){
   var b=bg(),shape=val('icon_shape')||'squircle',on=f.querySelector('[name=icon_on]').value;
   sec.querySelectorAll('[data-pv]').forEach(function(el){el.style.setProperty('--bg',b);el.style.setProperty('--fg',lum(b)>.6?'#111':'#fff');el.style.setProperty('--on',on);});
   sec.querySelectorAll('[data-pv=icon]').forEach(function(el){el.className='ap s-'+shape;put(el,S.icon);});
   sec.querySelectorAll('[data-pv=win]').forEach(function(el){put(el,S.icon);});
   sec.querySelectorAll('[data-pv=head]').forEach(function(el){put(el,S.head||S.icon);});
   sec.querySelectorAll('[data-pv=dl]').forEach(function(el){el.classList.toggle('own',!!(S.own.dl&&S.dl));put(el,(S.own.dl&&S.dl)?S.dl:(S.head||S.icon));});
   sec.querySelectorAll('[data-name]').forEach(function(e){e.textContent=name();});
   // the small app preview of this page shows the header logo the same way
   document.querySelectorAll('[data-logo]').forEach(function(e){var s=S.head||S.icon;if(s){e.innerHTML='<img alt="" src="'+s+'" style="width:78%;height:78%;object-fit:contain">';e.style.background=b;}});
 }
 var busy=sec.querySelector('.lg-busy'),err=sec.querySelector('.lg-err');
 function preview(slot,file,cb){
   var fd=new FormData();fd.append('action','logo_pv');fd.append('csrf',csrf);fd.append('slot',slot);fd.append('f',file);
   fd.append('tidy',f.querySelector('[name=logo_tidy]').checked?'1':'0');
   busy.hidden=false;err.hidden=true;
   fetch('app_brand.php',{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
     busy.hidden=true; if(!j.ok){err.textContent=j.msg||'خطا';err.hidden=false;return;} cb(j);
   }).catch(function(){busy.hidden=true;err.textContent='پیش‌نمایش ساخته نشد؛ با ذخیره، لوگو اعمال می‌شود.';err.hidden=false;});
 }
 sec.querySelectorAll('input[type=file][data-slot]').forEach(function(inp){
   inp.addEventListener('change',function(){
     var file=inp.files[0],slot=inp.dataset.slot; if(!file) return;
     var th=sec.querySelector('[data-th='+slot+']'); var rd=new FileReader(); rd.onload=function(){th.innerHTML='<img alt="" src="'+rd.result+'">';}; rd.readAsDataURL(file);
     if(slot==='main'){
       preview('icon',file,function(j){S.main=j.src;if(!S.own.icon){S.icon=j.src;S.bgAuto=j.bg||S.bgAuto;}if(!S.own.head)S.head=j.src;render();});
     }else{
       preview(slot,file,function(j){S[slot]=j.src;S.own[slot]=true;if(slot==='icon'&&j.bg)S.bgAuto=j.bg;render();});
     }
   });
 });
 sec.querySelectorAll('[data-bg]').forEach(function(b){b.addEventListener('click',function(){f.querySelector('[name=logo_bg]').value=b.dataset.bg;f.querySelector('[name=logo_bg_auto]').checked=false;render();});});
 sec.querySelectorAll('[data-on]').forEach(function(b){b.addEventListener('click',function(){f.querySelector('[name=icon_on]').value=b.dataset.on;render();});});
 sec.addEventListener('input',render);sec.addEventListener('change',render);
 var nm=f.querySelector('[name=name]'); if(nm) nm.addEventListener('input',render);
 render();
})();
</script>
