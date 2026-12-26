<?php
/**
 * «چیدمان کلیدهای اصلی» mini app: the admin drags the main-menu buttons into rows, hides or renames them.
 * Saves the same MENU_LAYOUT setting the web panel uses. Access: Telegram initData of the owner
 * or an admin with the «مدیریت دکمه ها» permission.
 */
include "../baseInfo.php";
include "../config.php";
require_once __DIR__ . '/miniapp_auth.php';
require_once __DIR__ . '/../core/buttons.php';

function la_items()
{
    global $buttonValues;
    $items = [];
    foreach (BTN_MENU_DEF as $cb => [$vk, $fallback, $cond]) {
        if ($cond === 'agent') continue;
        $items[$cb] = trim($buttonValues[$vk] ?? $fallback);
    }
    foreach (ov_q("SELECT id, type FROM setting WHERE type LIKE '%MAIN_BUTTONS%' ORDER BY id") as $r) $items['showMainButtonAns' . $r['id']] = str_replace('MAIN_BUTTONS', '', $r['type']);
    if (ov_flag('wheelState')) $items['ovWheel'] = trim($buttonValues['lucky_spin'] ?? '🎡 گردونه شانس');
    if (ov_flag('readyState')) $items['ovReady'] = trim($buttonValues['ready_plans'] ?? '⚡️ کانفیگ آماده');
    return $items;
}

if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $out = function ($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $u = ov_webapp_user((string)($_POST['initData'] ?? ''), $botToken);
    if (!$u) $out(['error' => 'ورود تأیید نشد. از داخل ربات باز کنید.'], 401);
    $GLOBALS['from_id'] = $u['id'];
    $row = ov_q("SELECT isAdmin FROM users WHERE userid=?", 's', (string)$u['id']);
    $isAdm = $u['id'] == $admin || !empty($row[0]['isAdmin']);
    if (!$isAdm || !ov_perm2('buttons', $u['id'])) $out(['error' => 'به این بخش دسترسی ندارید.'], 403);
    $items = la_items();
    if (($_GET['api'] ?? '') === 'save') {
        $lay = json_decode((string)($_POST['layout'] ?? ''), true);
        if (!is_array($lay) || !is_array($lay['rows'] ?? null)) $out(['error' => 'داده نامعتبر'], 400);
        $rows = []; $hidden = []; $labels = []; $seen = [];
        foreach ($lay['rows'] as $r) {
            $line = [];
            foreach ((array)$r as $it) {
                $cb = (string)($it['cb'] ?? '');
                if (!isset($items[$cb]) || isset($seen[$cb])) continue;
                $seen[$cb] = true;
                $lbl = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($it['label'] ?? '')), 0, 60));
                if ($lbl !== '' && $lbl !== $items[$cb]) $labels[$cb] = $lbl;
                if (!empty($it['hidden'])) $hidden[] = $cb;
                if (count($line) < 3) $line[] = $cb; else { $rows[] = $line; $line = [$cb]; }
            }
            if ($line) $rows[] = $line;
        }
        ov_setting_put('MENU_LAYOUT', json_encode(['rows' => $rows, 'hidden' => $hidden, 'labels' => $labels], JSON_UNESCAPED_UNICODE));
        $out(['ok' => true]);
    }
    if (($_GET['api'] ?? '') === 'reset') { ov_q("DELETE FROM setting WHERE type='MENU_LAYOUT'"); $out(['ok' => true]); }
    // load: saved rows first, then the rest in the default order
    $lay = json_decode((string)ov_setting('MENU_LAYOUT', '{}'), true) ?: [];
    $hid = array_flip((array)($lay['hidden'] ?? [])); $lab = (array)($lay['labels'] ?? []);
    $rows = []; $placed = [];
    $mk = function ($cb) use ($items, $hid, $lab) { return ['cb' => $cb, 'def' => $items[$cb], 'label' => $lab[$cb] ?? '', 'hidden' => isset($hid[$cb])]; };
    foreach ((array)($lay['rows'] ?? []) as $r) {
        $line = [];
        foreach ((array)$r as $cb) if (isset($items[$cb]) && !isset($placed[$cb])) { $placed[$cb] = 1; $line[] = $mk($cb); }
        if ($line) $rows[] = $line;
    }
    $def = BTN_MENU_ROWS;
    $extra = array_values(array_filter(array_keys($items), fn($cb) => !in_array($cb, array_merge(...BTN_MENU_ROWS), true)));
    foreach (array_chunk($extra, 2) as $p) $def[] = $p;
    foreach ($def as $r) {
        $line = [];
        foreach ($r as $cb) if (isset($items[$cb]) && !isset($placed[$cb])) { $placed[$cb] = 1; $line[] = $mk($cb); }
        if ($line) $rows[] = $line;
    }
    $out(['rows' => $rows]);
}
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>چیدمان کلیدها</title>
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<style>
@font-face{font-family:IRANSans;src:url(../assets/IRANSans.ttf) format("truetype");font-display:swap}
:root{--bg:var(--tg-theme-secondary-bg-color,#eef1f5);--card:var(--tg-theme-bg-color,#fff);--tx:var(--tg-theme-text-color,#14181f);--mut:var(--tg-theme-hint-color,#7b8794);
  --acc:var(--tg-theme-button-color,#2481cc);--acc-tx:var(--tg-theme-button-text-color,#fff);--line:color-mix(in srgb,var(--mut) 25%,transparent)}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:IRANSans,Tahoma,system-ui,sans-serif;background:var(--bg);color:var(--tx);padding:14px 16px 90px;line-height:1.7;-webkit-tap-highlight-color:transparent;user-select:none}
button{font:inherit;color:inherit;background:none;border:0;cursor:pointer}
p.hint{font-size:12.5px;color:var(--mut);margin:0 4px 12px}
.kb{display:flex;flex-direction:column;gap:6px}
.row{display:flex;gap:6px;min-height:46px;padding:4px;border-radius:12px;border:1.5px dashed transparent;transition:border-color .15s}
.row.over{border-color:var(--acc)}
.btn{flex:1 1 0;min-width:0;background:var(--card);border-radius:10px;padding:9px 8px;text-align:center;font-size:13px;position:relative;touch-action:none;box-shadow:0 1px 0 var(--line)}
.btn.off{opacity:.38;text-decoration:line-through}
.btn.drag{opacity:.25}
.btn .t{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ghost{position:fixed;pointer-events:none;z-index:9;background:var(--acc);color:var(--acc-tx);border-radius:10px;padding:9px 12px;font-size:13px;opacity:.95;transform:translate(-50%,-50%)}
.newrow{margin-top:8px;border:1.5px dashed var(--line);border-radius:12px;padding:10px;text-align:center;color:var(--mut);font-size:12.5px}
.newrow.over{border-color:var(--acc);color:var(--acc)}
.sheet{position:fixed;inset:auto 0 0 0;background:var(--card);border-radius:16px 16px 0 0;padding:16px 16px calc(16px + env(safe-area-inset-bottom));box-shadow:0 -6px 24px rgba(0,0,0,.18);transform:translateY(110%);transition:transform .2s;z-index:10}
.sheet.on{transform:none}
.sheet h3{font-size:14px;margin-bottom:8px}
.sheet input{width:100%;font:inherit;padding:9px 10px;border-radius:10px;border:1px solid var(--line);background:var(--bg);color:var(--tx);margin-bottom:10px}
.sheet .acts{display:flex;gap:8px}
.sheet .acts button{flex:1;padding:10px;border-radius:10px;background:var(--bg);font-size:13.5px}
.sheet .acts .pri{background:var(--acc);color:var(--acc-tx)}
.bar{position:fixed;inset:auto 16px calc(14px + env(safe-area-inset-bottom)) 16px;display:flex;gap:8px}
.bar button{flex:1;padding:12px;border-radius:12px;background:var(--card);font-weight:600}
.bar .save{background:var(--acc);color:var(--acc-tx);flex:2}
.msg{color:var(--mut);text-align:center;padding:40px 8px}
@media (prefers-reduced-motion:reduce){.sheet,.row{transition:none}}
</style>
</head>
<body>
<p class="hint">دکمه‌ها را بکشید و جابه‌جا کنید؛ روی یک دکمه رها کنید تا کنارش بنشیند یا روی «ردیف جدید». روی هر دکمه بزنید تا اسمش را عوض کنید یا مخفی‌اش کنید. هر ردیف حداکثر ۳ دکمه.</p>
<div id="kb" class="kb"><p class="msg">در حال دریافت…</p></div>
<div id="newrow" class="newrow">+ رها کنید تا در ردیف جدید قرار بگیرد</div>
<div class="bar"><button id="reset">پیش‌فرض</button><button id="save" class="save">ذخیره چیدمان</button></div>
<div id="sheet" class="sheet"><h3 id="shT"></h3><input id="shL" placeholder="اسم دکمه"><div class="acts"><button id="shH"></button><button id="shOk" class="pri">تأیید</button></div></div>
<script>
var tg=window.Telegram&&Telegram.WebApp; if(tg){tg.ready();tg.expand();}
var R=[],cur=null;
function post(api,extra){var fd=new FormData();fd.append('initData',tg?tg.initData:'');for(var k in (extra||{}))fd.append(k,extra[k]);return fetch('layoutapp.php?api='+api,{method:'POST',body:fd}).then(function(r){return r.json();});}
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function render(){
  var h='';R.forEach(function(r,ri){h+='<div class="row" data-r="'+ri+'">'+r.map(function(b,bi){return '<div class="btn'+(b.hidden?' off':'')+'" data-r="'+ri+'" data-b="'+bi+'"><span class="t">'+esc(b.label||b.def)+'</span></div>';}).join('')+'</div>';});
  document.getElementById('kb').innerHTML=h||'<p class="msg">دکمه‌ای نیست</p>';
}
function haptic(){if(tg&&tg.HapticFeedback)tg.HapticFeedback.selectionChanged();}
// drag with pointer events (touch + mouse)
var st=null;
document.addEventListener('pointerdown',function(e){var el=e.target.closest('.btn');if(!el)return;
  st={el:el,r:+el.dataset.r,b:+el.dataset.b,x:e.clientX,y:e.clientY,moved:false,g:null};});
document.addEventListener('pointermove',function(e){if(!st)return;
  if(!st.moved&&Math.hypot(e.clientX-st.x,e.clientY-st.y)<8)return;
  if(!st.moved){st.moved=true;st.el.classList.add('drag');st.g=document.createElement('div');st.g.className='ghost';st.g.textContent=st.el.textContent;document.body.appendChild(st.g);haptic();}
  e.preventDefault();st.g.style.left=e.clientX+'px';st.g.style.top=e.clientY+'px';
  document.querySelectorAll('.over').forEach(function(x){x.classList.remove('over');});
  var t=document.elementFromPoint(e.clientX,e.clientY);var row=t&&t.closest('.row'),nr=t&&t.closest('#newrow');
  if(row)row.classList.add('over');else if(nr)nr.classList.add('over');},{passive:false});
document.addEventListener('pointerup',function(e){if(!st)return;var s=st;st=null;
  document.querySelectorAll('.over').forEach(function(x){x.classList.remove('over');});
  if(s.g)s.g.remove();s.el.classList.remove('drag');
  if(!s.moved){openSheet(s.r,s.b);return;}
  var t=document.elementFromPoint(e.clientX,e.clientY);var btn=t&&t.closest('.btn'),row=t&&t.closest('.row'),nr=t&&t.closest('#newrow');
  var item=R[s.r][s.b];
  if(nr){R[s.r].splice(s.b,1);R.push([item]);}
  else if(row){var tr=+row.dataset.r;if(tr===s.r&&btn){var tb=+btn.dataset.b;R[s.r].splice(s.b,1);R[s.r].splice(tb,0,item);}
    else if(tr!==s.r){if(R[tr].length>=3){if(tg)tg.showAlert('هر ردیف حداکثر ۳ دکمه دارد');render();return;}
      R[s.r].splice(s.b,1);var pos=btn?(+btn.dataset.b):R[tr].length;R[tr].splice(pos,0,item);}}
  R=R.filter(function(r){return r.length;});haptic();render();});
function openSheet(r,b){cur=[r,b];var it=R[r][b];document.getElementById('shT').textContent=it.def;
  document.getElementById('shL').value=it.label||it.def;document.getElementById('shH').textContent=it.hidden?'نمایش دکمه':'مخفی کردن';
  document.getElementById('sheet').classList.add('on');}
document.getElementById('shH').onclick=function(){var it=R[cur[0]][cur[1]];it.hidden=!it.hidden;document.getElementById('sheet').classList.remove('on');render();};
document.getElementById('shOk').onclick=function(){var it=R[cur[0]][cur[1]];var v=document.getElementById('shL').value.trim();it.label=(v===it.def)?'':v;document.getElementById('sheet').classList.remove('on');render();};
document.getElementById('save').onclick=function(){var b=this;b.disabled=true;post('save',{layout:JSON.stringify({rows:R})}).then(function(d){b.disabled=false;
  if(d.ok){if(tg){tg.HapticFeedback&&tg.HapticFeedback.notificationOccurred('success');tg.showAlert('چیدمان ذخیره شد ✅',function(){tg.close();});}}else if(tg)tg.showAlert(d.error||'خطا');});};
document.getElementById('reset').onclick=function(){var go=function(ok){if(!ok)return;post('reset').then(load);};if(tg&&tg.showConfirm)tg.showConfirm('چیدمان به حالت پیش‌فرض برگردد؟',go);else go(true);};
function load(){post('load').then(function(d){if(d.error){document.getElementById('kb').innerHTML='<p class="msg">'+esc(d.error)+'</p>';return;}R=d.rows;render();})
  .catch(function(){document.getElementById('kb').innerHTML='<p class="msg">اتصال برقرار نشد.</p>';});}
load();
</script>
<!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body>
</html>
